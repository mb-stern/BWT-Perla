<?php
declare(strict_types=1);
require_once __DIR__.'/EspApi.php';
require_once __DIR__.'/Pi.php';

final class PerlaEsp
{
    private const SERVICE='d973f2e0b19e11e29e960800200c9a66';
    private const SIZE=2880;
    private BwtEspApi $api;
    private int $mac=0;
    private array $handles=[];
    private array $packets=[];

    public function __construct(private string $host,private string $key) {}

    // Die API kann während einer Antwort auch Pings, Werbung oder E1-Pakete liefern.
    private function wait(array $types,float $end,int $handle=0): array
    {
        while (($message=$this->api->receive($end))!==null) {
            [$type,$f]=$message;
            if ($type===7) { $this->api->send(8); continue; }
            if ($type===5) throw new RuntimeException('ESPHome hat die Verbindung beendet');
            if ($type===4 && !empty($f[1][0])) throw new RuntimeException('ESPHome · Anmeldung abgelehnt');
            if ($this->mac && $type>=67 && $type<=84 && ($f[1][0] ?? 0)!==$this->mac) continue;
            if ($type===82) throw new RuntimeException('ESP32 · GATT-Fehler '.(int)($f[3][0] ?? 0));
            if ($type===69 && empty($f[2][0]) && !in_array(69,$types,true)) {
                throw new RuntimeException('ESP32 · Bluetooth getrennt');
            }
            if ($type===79 && ($f[2][0] ?? 0)===($this->handles[1] ?? -1)) {
                if (count($this->packets)>=16) throw new RuntimeException('Zu viele E1-Pakete');
                $this->packets[]=$f[3][0] ?? '';
            }
            if (in_array($type,$types,true) && (!$handle || ($f[2][0] ?? 0)===$handle)) return $message;
        }
        if ($types===[67,93]) return [0,[]];
        throw new RuntimeException('ESPHome · Zeitüberschreitung bei Antwort '.implode('/',$types));
    }

    private function setup(): void
    {
        $this->mac=0;
        $this->api=new BwtEspApi($this->host,$this->key);
        $this->handles=$this->packets=[];
        $end=microtime(true)+4;
        $this->api->send(1,[1=>'IP-Symcon BWT Perla',2=>1,3=>12]);
        $this->api->send(3); // Leere Anmeldung für ältere ESPHome-Versionen.
        [, $hello]=$this->wait([2],$end);
        if (($hello[1][0] ?? 0)!==1) throw new RuntimeException('ESPHome · unbekannte API-Version');
        $this->api->send(9);
        [, $info]=$this->wait([10],$end);
        if ((($info[15][0] ?? 0)&6)!==6) {
            throw new RuntimeException('ESPHome · aktiven Bluetooth-Proxy mit GATT-Cache einrichten');
        }
        $this->api->send(66,($info[15][0]&32) ? [1=>1] : []);
    }

    // Aktuelle Proxys bündeln mehrere BLE-Pakete in BluetoothLERawAdvertisementsResponse.
    private static function rawAdvertisement(string $bytes): array
    {
        $ad=BwtProto::decode($bytes);
        $data=$ad[4][0] ?? '';
        $result=[1=>$ad[1] ?? [],3=>$ad[2] ?? [],7=>$ad[3] ?? []];
        for ($i=0;$i<strlen($data);$i+=$len+1) {
            $len=ord($data[$i]);
            if (!$len || $i+$len>=strlen($data)) break;
            $kind=ord($data[$i+1]);
            $value=substr($data,$i+2,$len-1);
            if ($kind===8 || $kind===9) $result[2]=[rtrim($value,chr(0))];
            if ($kind===6 || $kind===7) {
                foreach (str_split($value,16) as $uuid) $result[4][]=bin2hex(strrev($uuid));
            }
        }
        return $result;
    }

    private function advertisements(?string $target): array
    {
        $end=microtime(true)+($target===null ? 5 : 8);
        $found=[];
        while (true) {
            [$type,$msg]=$this->wait([67,93],$end);
            if (!$type) break;
            $batch=$type===67 ? [$msg] : array_map([self::class,'rawAdvertisement'],$msg[1] ?? []);
            foreach ($batch as $f) {
                $id=$f[1][0] ?? 0;
                if (!is_int($id) || $id<=0 || $id>0xffffffffffff) continue;
                $address=implode(':',str_split(sprintf('%012x',$id),2));
                if ($target!==null && $target!==$address) continue;
                $name=$f[2][0] ?? '';
                if (!is_string($name) || !preg_match('//u',$name)) $name='';
                $services=array_map(static fn($u)=>strtolower(str_replace('-','',$u)),$f[4] ?? []);
                if ($target===null && !preg_match('/bwt|perla/i',$name) && !in_array(self::SERVICE,$services,true)) continue;
                $r=$f[3][0] ?? 0;
                $found[$address]=['local_name'=>$name ?: ($found[$address]['local_name'] ?? 'BWT'),
                    'rssi'=>($r>>1)^(-($r&1)), 'address_type'=>$f[7][0] ?? 0];
                if ($target!==null) break 2;
            }
        }
        if (!$found) throw new RuntimeException('ESP32 · keine passende Perla gefunden. Reichweite und BWT-App prüfen.');
        return $found;
    }

    public function scan(): array
    {
        try {
            $this->setup();
            return $this->advertisements(null);
        } finally {
            if (isset($this->api)) $this->api->close();
        }
    }

    private function discover(): void
    {
        $this->api->send(70,[1=>$this->mac]);
        $end=microtime(true)+6;
        do {
            [$type,$f]=$this->wait([71,72],$end);
            if ($type===72) break;
            foreach ($f[2] ?? [] as $bytes) {
                $service=BwtProto::decode($bytes);
                $bwt=BwtProto::uuid($service)===self::SERVICE;
                foreach ($service[3] ?? [] as $raw) {
                    $ch=BwtProto::decode($raw);
                    $uuid=BwtProto::uuid($ch);
                    $handle=$ch[2][0] ?? 0;
                    $props=$ch[3][0] ?? 0;
                    if (!$handle) continue;
                    if ($bwt) foreach ([1=>16,2=>8,3=>2,4=>2] as $n=>$mask) {
                        if ($uuid===substr_replace(self::SERVICE,(string)$n,7,1) && ($props&$mask)) {
                            $this->handles[$n]=$handle;
                        }
                    }
                    if (($props&2) && preg_match('/^2724(0201|0401|0402)677e44da8438233d35c42735$/D',$uuid,$m)) {
                        $this->handles[$m[1]]=$handle;
                    }
                }
            }
        } while (true);
        if (!isset($this->handles[1],$this->handles[2],$this->handles[3],$this->handles[4]) ||
            count(array_unique($this->handles))!==count($this->handles)) {
            throw new RuntimeException('ESP32 · BWT-GATT-Merkmale fehlen oder sind mehrdeutig');
        }
    }

    private function characteristic(int|string $id): string
    {
        $h=$this->handles[$id];
        $this->api->send(73,[1=>$this->mac,2=>$h]);
        [, $reply]=$this->wait([74],microtime(true)+4,$h);
        return $reply[3][0] ?? '';
    }

    private function quarters(int $start,int $count): array
    {
        $rows=[];
        while ($count>0) {
            $size=min(90,$count,self::SIZE-$start);
            if ($this->packets) throw new RuntimeException('Unerwartete E1-Antwort');
            // Einzige zulässige E2-Nachricht: READ_BUFFER für abgeschlossene Viertelstunden.
            $cmd=pack('Cvvv',2,$start*2,$size*2,20);
            $h=$this->handles[2];
            $this->api->send(75,[1=>$this->mac,2=>$h,3=>1,4=>$cmd]);
            $end=microtime(true)+6;
            $this->wait([83],$end,$h);
            for ($i=0;$i<$size;$i+=9) {
                if (!$this->packets) $this->wait([79],$end,$this->handles[1]);
                $packet=array_shift($this->packets);
                if (strlen($packet)!==20 || unpack('v',$packet)[1]!==intdiv($i,9)) {
                    throw new RuntimeException('ESP32 · ungültige E1-Paketfolge');
                }
                foreach (unpack('n'.min(9,$size-$i),$packet,2) as $word) {
                    if ($word&0x8000) throw new RuntimeException('Unvollständige Viertelstunde');
                    $rows[]=$word;
                }
            }
            $count-=$size;
            $start=($start+$size)%self::SIZE;
        }
        return $rows;
    }

    private function snapshot(string $address,int $rssi,array $old): array
    {
        $this->characteristic(4);
        $raw=$this->characteristic(3);
        $status=bin2hex($raw);
        $v=PerlaClient::decode($raw);
        $head=$v['QuarterIndex'];
        if (strlen($raw)!==20 || $v['Firmware']!=='2.21' || $v['Capacity']!==52 ||
            $v['RawSalt']>210000 || $head>=self::SIZE) {
            throw new RuntimeException('ESP32 · E2 nur für die geprüfte Perla 2.21 mit 52 kg freigegeben');
        }
        $wrapped=(bool)(ord($raw[12])&2);
        $available=$wrapped ? self::SIZE : $head;
        $age=time()-($old['time'] ?? 0);
        $since=$old['head'] ?? null;
        $count=($head-($since ?? $head)+self::SIZE)%self::SIZE;
        $reset=$age<0 || $age>86400 || $since===null || $count>96 || (!$wrapped && $since>$head);
        if ($reset) $count=min(9,$available);
        $start=($head-$count+self::SIZE)%self::SIZE;
        $words=$this->quarters($start,$count);
        $have=min($available,$count+($reset ? 0 : count($old['samples'] ?? [])));
        $extra=min(450-$count,$available-$have);
        $first=($head-$have-$extra+self::SIZE)%self::SIZE;
        $older=$this->quarters($first,$extra);
        if ($extra && substr($this->characteristic(3),4,2)!==substr($raw,4,2)) {
            throw new RuntimeException('Viertelstundenwechsel beim Einlesen. Bitte erneut abrufen.');
        }
        $info=[];
        foreach (['0201','0401','0402'] as $key) {
            if (isset($this->handles[$key])) $info[$key]=json_decode($this->characteristic($key),true,16,JSON_THROW_ON_ERROR);
        }
        return compact('address','status','rssi','start','words','reset','first','older','available','info');
    }

    public function read(string $address,array $previous): array
    {
        if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D',$address)) throw new InvalidArgumentException('AQA auswählen');
        $notify=false;
        $complete=false;
        try {
            $this->setup();
            $device=$this->advertisements($address)[$address];
            $this->mac=(int)hexdec(str_replace(':','',$address));
            // CONNECT_V3_WITHOUT_CACHE: bei jedem Abruf die tatsächlichen Handles ermitteln.
            $this->api->send(68,[1=>$this->mac,2=>5,3=>1,4=>$device['address_type']]);
            [, $response]=$this->wait([69],microtime(true)+9);
            if (empty($response[2][0])) throw new RuntimeException('ESP32 · BLE-Verbindung fehlgeschlagen');
            $this->discover();
            $notify=true;
            $this->api->send(78,[1=>$this->mac,2=>$this->handles[1],3=>1]);
            $this->wait([84],microtime(true)+4,$this->handles[1]);
            $reply=$this->snapshot($address,$device['rssi'],$previous);
            $complete=true;
        } finally {
            try {
                if ($this->mac) {
                    if ($notify) $this->api->send(78,[1=>$this->mac,2=>$this->handles[1],3=>0]);
                    $this->api->send(68,[1=>$this->mac,2=>1]);
                    [, $state]=$this->wait([69],microtime(true)+2);
                    if (!empty($state[2][0])) throw new RuntimeException('ESP32 · Trennung nicht bestätigt');
                }
            } catch (Throwable $failure) {
                if ($complete) throw $failure;
            } finally {
                if (isset($this->api)) $this->api->close();
            }
        }
        return PerlaPi::parse($address,$previous,$reply,time());
    }
}
