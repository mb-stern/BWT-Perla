<?php
declare(strict_types=1);

final class PerlaClient
{
    public function __construct(private string $host)
    {
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $host)) {
            throw new RuntimeException('Shelly-Hostname oder IPv4-Adresse prüfen');
        }
        $this->host = gethostbyname($host);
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

    public function check(): string
    {
        $list = $this->rpc('Shelly.ListMethods')['methods'];
        foreach (['Connect','Disconnect','ListConnections','Read','Discover','Scan'] as $name) {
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
            $end = microtime(true)+5;
            while (microtime(true)<$end) {
                $h = self::bytes($s,2);
                $len = ord($h[1]) & 127;
                if ($len===126) $len = unpack('n',self::bytes($s,2))[1];
                if ($len===127) throw new RuntimeException('Scanpaket zu groß');
                $packet = json_decode(self::bytes($s,$len),true);
                if (isset($packet['error'])) throw new RuntimeException($packet['error']['message']);
                foreach ($packet['params']['events'] ?? [] as $e) {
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
        } finally {
            fclose($s);
        }
    }

    public static function decode(string $data): array
    {
        if (strlen($data)<15) throw new RuntimeException('Status unvollständig');
        $v = unpack('Vraw/vquarter/vday/vdose/vcapacity/Cflags/Cmajor/Cminor',$data);
        $kg = (float)$v['raw']/($v['major']===2 ? 4000 : 1000);
        if (!$v['capacity'] || $kg>$v['capacity']) throw new RuntimeException('Unplausibler Salzstand');
        return ['Salt'=>$kg,'Capacity'=>$v['capacity'],'Level'=>round(100*$kg/$v['capacity'],1),
            'Dose'=>$v['dose']/1000.0,'Alarm'=>(bool)($v['flags']&1),'Firmware'=>$v['major'].'.'.$v['minor'],
            'DayIndex'=>$v['day'],'QuarterIndex'=>$v['quarter']];
    }

    public function read(string $addr): array
    {
        if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D',$addr)) throw new RuntimeException('Bluetooth-Adresse prüfen');
        $p = ['addr'=>$addr];
        foreach ($this->rpc('BLE.Client.ListConnections')['conns'] as $conn) {
            if (strtolower($conn['addr'])===$addr) throw new RuntimeException('BWT bereits verbunden');
        }
        $this->rpc('BLE.Client.Connect',$p);
        try {
            $handles = [];
            foreach ($this->rpc('BLE.Client.Discover',$p)['results'] as $item) {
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
            foreach (['0201','0401','0402','0601','0602','0603','0604'] as $key) {
                $id = '2724'.$key.'-677e-44da-8438-233d35c42735';
                if (isset($handles[$id])) $json[$key]=json_decode($read($id),true,16,JSON_THROW_ON_ERROR);
            }
            $out['Details']=json_encode($json,JSON_THROW_ON_ERROR);
            if (isset($json['0201']['fwRev'])) $out['Radio']=(string)$json['0201']['fwRev'];
            return $out;
        } finally {
            $this->rpc('BLE.Client.Disconnect',$p);
        }
    }
}



