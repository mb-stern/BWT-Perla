<?php
declare(strict_types=1);

require_once __DIR__.'/Statistics.php';

final class PerlaPi
{
    public function __construct(private string $host, private string $token, private bool $esp=false)
    {
        $this->host=trim($host);
        $this->token=trim($token);
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD',$this->host)) {
            throw new InvalidArgumentException('Dienst-Hostname oder IPv4 ohne Port angeben');
        }
        if (!preg_match('/^[0-9a-f]{64}$/D',$this->token)) throw new InvalidArgumentException('Dienstschlüssel prüfen');
    }

    private function request(string $action,array $body): array
    {
        if ($this->esp) $action='esp32/'.$action;
        $ctx=stream_context_create(['http'=>[
            'method'=>'POST','header'=>"Content-Type: application/json\r\nAuthorization: Bearer $this->token\r\nConnection: close",
            'content'=>json_encode((object)$body,JSON_THROW_ON_ERROR),'timeout'=>29,'follow_location'=>0,'ignore_errors'=>true
        ]]);
        $raw=@file_get_contents("http://$this->host:8765/v1/$action",false,$ctx,0,65536);
        if ($raw===false) throw new RuntimeException('BWT-Dienst nicht erreichbar · Host und Port 8765 prüfen');
        $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($data) || !preg_match('~^HTTP/\S+ 200 ~',$http_response_header[0] ?? '')) {
            throw new RuntimeException('BWT-Dienst · '.($data['error'] ?? 'Ungültige Antwort'));
        }
        return $data;
    }

    public function scan(): array
    {
        $devices=$this->request('scan',[])['devices'] ?? [];
        if (!$devices) throw new RuntimeException('Keine Perla in Bluetooth-Reichweite des Empfängers');
        return $devices;
    }

    public function read(string $address,array $previous): array
    {
        $now=time();
        $age=$now-($previous['time'] ?? 0);
        $since=$age<0 || $age>86400 ? null : ($previous['head'] ?? null);
        $reply=$this->request('read',['address'=>$address,'since'=>$since,'depth'=>count($previous['samples'] ?? [])]);
        return self::parse($address,$previous,$reply,time());
    }

    public static function parse(string $address,array $old,array $reply,int $now): array
    {
        if (($reply['address'] ?? '')!==$address ||
            !preg_match('/^[a-f0-9]{40}$/D',$reply['status'] ?? '')) throw new RuntimeException('BWT-Dienst · Gerät oder E3-Status ungültig');
        $v=PerlaClient::decode(hex2bin($reply['status']));
        $head=$v['QuarterIndex'];
        $start=$reply['start'] ?? null;
        $words=$reply['words'] ?? null;
        $reset=$reply['reset'] ?? null;
        if (!is_int($start) || $start<0 || $start>=2880 || $head>=2880 || !is_bool($reset) ||
            !is_array($words) || !array_is_list($words) || count($words)>96 ||
            ($start+count($words))%2880!==$head || (!$reset && ($old['head'] ?? null)!==$start)) {
            throw new RuntimeException('BWT-Dienst · Viertelstunden nicht lückenlos');
        }
        $state=$reset ? ['count'=>0,'litres'=>0,'sinceCycle'=>-1,'lastStart'=>-1,'flag'=>null] : $old;
        if ($reset && isset($old['head'])) {
            $state['litres']=$old['litres'];
            $state['count']=$old['count'];
        }
        $priorCount=$state['count'];
        $previousFlag=$state['flag'];
        foreach ($words as $i=>$word) {
            if (!is_int($word) || $word<0 || $word>32767) throw new RuntimeException('BWT-Dienst · Ungültige Viertelstunde');
            $flag=(bool)($word & 0x0800);
            if ($flag && $state['flag']===false) {
                ++$state['count'];
                $state['lastStart']=($start+$i)%2880;
                $state['sinceCycle']=0;
            }
            $state['flag']=$flag;
            $state['lastLitres']=$word & 0x03ff;
            if (!$reset || !isset($old['head'])) $state['litres']+=$state['lastLitres'];
            if ($state['sinceCycle']>=0) $state['sinceCycle']+=$state['lastLitres'];
        }
        // Keine Verbrauchsmessung aus alten E1-Paketen rekonstruieren.
        $raw=$v['RawSalt'];
        $before=$old['raw'] ?? null;
        $change=$before!==null && $before!==$raw;
        $manual=$change && ($raw>$before || ($raw>0 && $raw%7000===0));
        $began=$state['count']>$priorCount;
        if ($began) {
            $state['startRaw']=!$reset && $state['count']===$priorCount+1 &&
                $now-($old['time'] ?? 0)<=1800 ? $before : null;
            $state['interrupted']=$state['startRaw']===null;
        }
        if ($previousFlag===true || $began || $state['flag']===true) {
            if ($manual || $now-($old['time'] ?? 0)>1800) $state['interrupted']=true;
            $valid=isset($state['startRaw']) && empty($state['interrupted']) && $state['startRaw']>=$raw;
            if (!$state['flag']) {
                $state['lastCycleSalt']=$valid ? ($state['startRaw']-$raw)/4000.0 : -1.0;
            }
            $diff=$valid ? ($state['startRaw']-$raw)/4000 : null;
            $state['summary']=sprintf('E1 · %s · Rohwert %s → %d · %s',
                $state['flag'] ? 'letztes Intervall markiert' : 'Markierung beendet',
                $state['startRaw'] ?? 'unbekannt',$raw,
                $valid ? sprintf('Abnahme %.3f kg, Soll %.3f kg',$diff,$v['Dose']) : 'kein sicherer Vergleich');
        }
        $v['LastCycleSalt']=(float)($state['lastCycleSalt'] ?? -1);
        $state['debug']=$reply['status'];
        $state['raw']=$v['RawSalt'];
        $state['head']=$head;
        $state['time']=$now;
        PerlaStatistics::update($state,$old,$reply,$v,$now);
        $info=$reply['info'] ?? [];
        $v['Details']=json_encode($info,JSON_THROW_ON_ERROR);
        $v['Radio']=(string)($info['0201']['fwRev'] ?? '');
        $v['RSSI']=(int)($reply['rssi'] ?? 0);
        $v['QuarterRegen']=$state['flag']===null ? -1 : (int)$state['flag'];
        $v['QuarterWater']=$state['lastLitres'] ?? -1;
        $v['ObservedWater']=$state['litres'];
        $v['WaterSinceCycle']=$state['sinceCycle'];
        $v['ObservedCycles']=$state['count'];
        $v['CycleQuarter']=$state['lastStart'];
        return [$v,$state];
    }
}
