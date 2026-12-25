<?php
declare(strict_types=1);
require_once __DIR__.'/Daily.php';

final class PerlaClient
{
    public function __construct(private string $host)
    {
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $host)) {
            throw new RuntimeException('Shelly-Hostname oder IPv4-Adresse prüfen');
        }
        $this->host = gethostbyname($host);
        if ($this->host===$host && self::shortName($host)) $this->host=$host.'.local';
    }

    private static function shortName(string $host): bool
    {
        return (bool)preg_match('/^shelly[a-z0-9-]+$/iD',$host);
    }

    private function rpc(string $method, array $params = []): mixed
    {
        $ctx = stream_context_create(['http' => [
            'method'=>'POST', 'header'=>"Content-Type: application/json\r\nConnection: close",
            'content'=>json_encode((object)$params), 'timeout'=>9, 'follow_location'=>0, 'ignore_errors'=>true
        ]]);
        $body = @file_get_contents("http://$this->host/rpc/$method", false, $ctx);
        if ($body === false || !preg_match('~^HTTP/\S+ 200 ~', $http_response_header[0] ?? '')) {
            throw new RuntimeException("$method – ".($http_response_header[0] ?? 'Shelly nicht erreichbar'));
        }
        $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        if (isset($data['code'])) {
            throw new RuntimeException("$method – ".$data['message']);
        }
        return $data;
    }

    private const REQUIRED = ['Connect','Disconnect','ListConnections','Read','Discover','Scan','Write'];

    public static function reachable(array $hosts): array
    {
        $multi=curl_multi_init();
        $requests=[];
        $aliases=[];
        foreach ($hosts as $host) {
            if (self::shortName($host)) $aliases[$host.'.local']=$host;
        }
        foreach (array_unique(array_merge($hosts,array_keys($aliases))) as $host) {
            if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD',$host)) continue;
            $ch=curl_init("http://$host/rpc/Shelly.ListMethods");
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT_MS=>4000,
                CURLOPT_CONNECTTIMEOUT_MS=>2500,CURLOPT_NOSIGNAL=>true,CURLOPT_PROXY=>'']);
            curl_multi_add_handle($multi,$ch);
            $requests[$host]=$ch;
        }
        do {
            $status=curl_multi_exec($multi,$running);
            if ($running && curl_multi_select($multi,0.2)===-1) usleep(10000);
        } while ($running && $status===CURLM_OK);
        $ok=[];
        $required=array_map(fn($name)=>'BLE.Client.'.$name,self::REQUIRED);
        foreach ($requests as $host=>$ch) {
            $methods=json_decode((string)curl_multi_getcontent($ch),true)['methods'] ?? [];
            if (curl_getinfo($ch,CURLINFO_HTTP_CODE)===200 && is_array($methods) && !array_diff($required,$methods)) {
                $ok[]=$host;
                if (isset($aliases[$host])) $ok[]=$aliases[$host];
            }
            curl_multi_remove_handle($multi,$ch);
        }
        return array_values(array_intersect(array_unique($hosts),$ok));
    }

    public function check(): string
    {
        $list = $this->rpc('Shelly.ListMethods')['methods'];
        foreach (self::REQUIRED as $name) {
            if (!in_array('BLE.Client.'.$name, $list, true)) {
                throw new RuntimeException('GATT fehlt – BLE.Client.'.$name);
            }
        }
        $device = $this->rpc('Shelly.GetDeviceInfo');
        return $device['id'].' · '.$device['ver'];
    }

    private static function bytes($socket, int $n): string
    {
        $data = '';
        while (strlen($data) < $n) {
            $next = fread($socket, $n - strlen($data));
            if ($next === false || $next === "") {
                throw new RuntimeException('Scan unterbrochen');
            }
            $data .= $next;
        }
        return $data;
    }

    // Scan results arrive asynchronously on the originating WebSocket.
    public function scan(string $target = ''): array
    {
        $s = @stream_socket_client("tcp://$this->host:80", $errno, $err, 3);
        if (!$s) throw new RuntimeException('Shelly nicht erreichbar');
        try {
            stream_set_timeout($s, 6);
            $key = base64_encode(random_bytes(16));
            fwrite($s, "GET /rpc HTTP/1.1\r\nHost: $this->host\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n\r\n");
            $headers = '';
            while (($line = fgets($s)) !== false && trim($line) !== '') $headers .= $line;
            if (!str_contains($headers, ' 101 ') || !str_contains($headers, base64_encode(sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11',true)))) {
                throw new RuntimeException('WebSocket abgelehnt');
            }
            $msg = json_encode(['id'=>1,'src'=>'perla'.bin2hex(random_bytes(3)),'method'=>'BLE.Client.Scan','params'=>['duration_ms'=>3500,'active'=>true]]);
            $mask = random_bytes(4);
            $len = strlen($msg);
            fwrite($s, "\x81".($len<126 ? chr(128+$len) : "\xfe".pack('n',$len)).$mask.($msg ^ str_repeat($mask, 40)));
            $found = [];
            $scanId = null;
            $end = microtime(true)+5;
            while (microtime(true)<$end) {
                $read=[$s];
                $write=$except=null;
                $remaining=max(1,(int)(($end-microtime(true))*1000000));
                if (!stream_select($read,$write,$except,intdiv($remaining,1000000),$remaining%1000000)) break;
                $h = self::bytes($s,2);
                $len = ord($h[1]) & 127;
                if ($len===126) $len = unpack('n',self::bytes($s,2))[1];
                if ($len===127) throw new RuntimeException('Scanpaket zu groß');
                $packet = json_decode(self::bytes($s,$len),true);
                $scanId=$packet['result']['scan_id'] ?? $scanId;
                if (isset($packet['error'])) throw new RuntimeException($packet['error']['message']);
                foreach ($packet['params']['events'] ?? [] as $e) {
                    if ($scanId!==null && ($e['scan_id'] ?? null)!==$scanId) continue;
                    if ($e['event']==='client_scan_ended') return $found;
                    if ($e['event']!=='client_scan_result') continue;
                    $r = $e['result'];
                    $addr = strtolower($r['addr']);
                    if ($addr===$target || preg_match('/BWT|Perla/i',$r['local_name'] ?? '') ||
                        str_contains(strtolower($r['adv_data'] ?? ''),'3527c4353d233884da447e6700012427')) {
                        $found[$addr] = $r;
                    }
                }
            }
            return $found;
        } catch (RuntimeException $e) {
            if (!empty($found) && $e->getMessage()==='Scan unterbrochen') return $found;
            throw $e;
        } finally {
            fclose($s);
        }
    }

    public static function decode(string $data): array
    {
        if (strlen($data)<15) throw new RuntimeException('Status unvollständig');
        $v = unpack('Vraw/vquarter/vday/vdose/vcapacity/Cflags/Cmajor/Cminor',$data);
        $kg = (float)$v['raw']/($v['major']===2 ? 4000 : 1000);
        // Casa 22L 2.21 übermittelt bei Stufe 30/30 bis 52,5 kg, das Kapazitätsfeld nur ganze kg.
        $limit=$v['major']===2 && $v['minor']===21 && $v['capacity']===52 ? 52.5 : $v['capacity'];
        if (!$v['capacity'] || $kg>$limit) throw new RuntimeException('Unplausibler Salzstand');
        return ['RawSalt'=>$v['raw'],'Salt'=>$kg,'Capacity'=>$v['capacity'],'Level'=>min(100.0,round(100*$kg/$v['capacity'],1)),
            'Dose'=>$v['dose']/1000.0,'Alarm'=>(bool)($v['flags']&1),'Firmware'=>$v['major'].'.'.$v['minor'],
            'DayIndex'=>$v['day'],'QuarterIndex'=>$v['quarter']];
    }

    private static function number(mixed $value): int
    {
        return filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false ? -1 : (int)$value;
    }

    public function read(string $addr,array $cache=[],bool $all=false,?callable $checkpoint=null,?array $pending=null): array
    {
        if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D',$addr)) throw new RuntimeException('Bluetooth-Adresse prüfen');
        $p = ['addr'=>$addr];
        foreach ($this->rpc('BLE.Client.ListConnections')['conns'] as $conn) {
            if (strtolower($conn['addr'])===$addr) throw new RuntimeException('BWT bereits verbunden');
        }
        $this->rpc('BLE.Client.Connect',$p);
        try {
            $handles = [];
            $cursorHandle=null;
            foreach ($this->rpc('BLE.Client.Discover',$p)['results'] as $item) {
                if (strtolower($item['svc'] ?? '')==='27240600-677e-44da-8438-233d35c42735' &&
                    strtolower($item['chr'] ?? '')==='27240603-677e-44da-8438-233d35c42735' &&
                    !isset($item['dsc']) && (($item['props'] ?? 0)&10)===10) $cursorHandle=$item['handle'];
                if (($item['props'] ?? 0)&2) $handles[strtolower($item['chr'])]=$item['handle'];
            }
            $read = function(string $id) use ($handles,$p): string {
                if (!isset($handles[$id])) throw new RuntimeException('BWT-Merkmal fehlt – '.$id);
                $hex = $this->rpc('BLE.Client.Read',$p+['handle'=>$handles[$id]])['data'] ?? '';
                if (!$hex || strlen($hex)%2 || !preg_match('/^[a-f0-9]+$/iD',$hex)) throw new RuntimeException('Ungültige GATT-Antwort');
                return hex2bin($hex);
            };
            $suffix = '-b19e-11e2-9e96-0800200c9a66';
            $read('d973f2e4'.$suffix);
            $out = self::decode($read('d973f2e3'.$suffix));
            $json = [];
            foreach (['0201','0401','0402','0601','0602','0603'] as $key) {
                $id = '2724'.$key.'-677e-44da-8438-233d35c42735';
                if (isset($handles[$id])) $json[$key]=json_decode($read($id),true,16,JSON_THROW_ON_ERROR);
            }
            $pct=$json['0402'][1]['remCapacityPct'] ?? null;
            $out['DevicePercent']=is_numeric($pct) && $pct>=0 && $pct<=100 ? (float)$pct : -1.0;
            $out['Entries']=self::number($json['0602']['entryCount'] ?? null);
            $base='-677e-44da-8438-233d35c42735';
            $get=static fn(int $n)=>json_decode($read('2724060'.$n.$base),true,16,JSON_THROW_ON_ERROR);
            if ($cursorHandle!==null && isset($handles['27240604'.$base]) &&
                ($json['0601']['entrySize'] ?? 0)===2 && ($json['0601']['maxEntryCount'] ?? 0)===PerlaDaily::SIZE &&
                $out['Firmware']==='2.21' && $checkpoint!==null && ($out['Entries']>0 || $pending!==null)) {
                $set=function(array $cursor) use ($p,$cursorHandle): void {
                    $data=json_encode(PerlaDaily::cursor($cursor),JSON_THROW_ON_ERROR);
                    $this->rpc('BLE.Client.Write',$p+['handle'=>$cursorHandle,'data'=>bin2hex($data)]);
                };
                $out['_daily']=PerlaDaily::sync($cache,$out['DayIndex'],$out['Entries'],$all,$get,$set,$checkpoint,$pending);
                $json['0603']=$get(3);
                $current=$out['_daily']['rows'][0] ?? null;
                if ($current!==null) $json['0604']=['offset'=>$out['DayIndex']%256,'NbReg'=>(string)$current[1],
                    'PwCut'=>(string)$current[2],'Cons'=>(string)$current[0]];
            } elseif ($pending!==null) {
                throw new RuntimeException('Wiederherstellung des Lesezeigers ausstehend');
            } elseif (isset($handles['27240604'.$base]) && ($json['0603']['autoIncrement'] ?? true)===false) {
                $json['0604']=$get(4);
            }
            foreach (['offset'=>'EntryOffset','NbReg'=>'EntryCycles','PwCut'=>'EntryCut','Cons'=>'EntryCons'] as $key=>$ident) {
                $out[$ident]=self::number($json['0604'][$key] ?? null);
            }
            $out['Details']=json_encode($json,JSON_THROW_ON_ERROR);
            if (isset($json['0201']['fwRev'])) $out['Radio']=(string)$json['0201']['fwRev'];
            return $out;
        } finally {
            $this->rpc('BLE.Client.Disconnect',$p);
        }
    }
}
