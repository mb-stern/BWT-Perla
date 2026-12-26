<?php
declare(strict_types=1);

final class PerlaPi
{
    public function __construct(private string $host, private string $token)
    {
        $this->host=trim($host);
        $this->token=trim($token);
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD',$this->host)) {
            throw new InvalidArgumentException('Pi-Hostname oder IPv4 ohne Port angeben');
        }
        if (!preg_match('/^[0-9a-f]{64}$/D',$this->token)) throw new InvalidArgumentException('Pi-Zugangsschlüssel prüfen');
    }

    private function request(string $action,array $body): array
    {
        $ctx=stream_context_create(['http'=>[
            'method'=>'POST','header'=>"Content-Type: application/json\r\nAuthorization: Bearer $this->token\r\nConnection: close",
            'content'=>json_encode((object)$body,JSON_THROW_ON_ERROR),'timeout'=>29,'follow_location'=>0,'ignore_errors'=>true
        ]]);
        $raw=@file_get_contents("http://$this->host:8765/v1/$action",false,$ctx,0,65536);
        if ($raw===false) throw new RuntimeException('Pi-Dienst nicht erreichbar · Host und Port 8765 prüfen');
        $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($data) || !preg_match('~^HTTP/\S+ 200 ~',$http_response_header[0] ?? '')) {
            throw new RuntimeException('Pi · '.($data['error'] ?? 'Ungültige Antwort'));
        }
        return $data;
    }

    public function scan(): array
    {
        $devices=$this->request('scan',[])['devices'] ?? [];
        if (!$devices) throw new RuntimeException('Keine Perla in Bluetooth-Reichweite des Pi');
        return $devices;
    }

    public function read(string $address,array $previous): array
    {
        $now=time();
        $age=$now-($previous['time'] ?? 0);
        if ($age<0 || $age>86400) $previous=[];
        $reply=$this->request('read',['address'=>$address,'since'=>$previous['head'] ?? null]);
        return self::parse($address,$previous,$reply,time());
    }

    public static function parse(string $address,array $old,array $reply,int $now): array
    {
        if (($reply['address'] ?? '')!==$address ||
            !preg_match('/^[a-f0-9]{40}$/D',$reply['status'] ?? '')) throw new RuntimeException('Pi · Gerät oder E3-Status ungültig');
        $v=PerlaClient::decode(hex2bin($reply['status']));
        $head=$v['QuarterIndex'];
        $start=$reply['start'] ?? null;
        $words=$reply['words'] ?? null;
        $reset=$reply['reset'] ?? null;
        if (!is_int($start) || $start<0 || $start>=2880 || $head>=2880 || !is_bool($reset) ||
            !is_array($words) || !array_is_list($words) || count($words)>96 ||
            ($start+count($words))%2880!==$head || (!$reset && ($old['head'] ?? null)!==$start)) {
            throw new RuntimeException('Pi · Viertelstunden nicht lückenlos');
        }
        $state=$reset ? ['count'=>0,'litres'=>0,'sinceCycle'=>-1,'lastStart'=>-1,'flag'=>null] : $old;
        $priorCount=$state['count'];
        $previousFlag=$state['flag'];
        foreach ($words as $i=>$word) {
            if (!is_int($word) || $word<0 || $word>32767) throw new RuntimeException('Pi · Ungültige Viertelstunde');
            $flag=(bool)($word & 0x0800);
            if ($flag && $state['flag']===false) {
                ++$state['count'];
                $state['lastStart']=($start+$i)%2880;
                $state['sinceCycle']=0;
            }
            $state['flag']=$flag;
            $state['lastLitres']=$word & 0x03ff;
            $state['litres']+=$state['lastLitres'];
            if ($state['sinceCycle']>=0) $state['sinceCycle']+=$state['lastLitres'];
        }
        // Das E1-Bit beschreibt ein abgeschlossenes Intervall. Der Salzstand ist
        // eine Momentaufnahme und lässt sich nur zwischen Abrufen vergleichen.
        if ($state['count']>$priorCount) {
            $state['startRaw']=$state['count']===$priorCount+1 ? ($state['raw'] ?? null) : null;
        }
        if ($previousFlag===true || $state['count']>$priorCount || $state['flag']===true) {
            $state['summary']=sprintf('E1 · %s · Rohwert %s → %d',
                $state['flag'] ? 'letztes Intervall markiert' : 'Markierung beendet',
                $state['startRaw'] ?? 'unbekannt',$v['RawSalt']);
        }
        $state['raw']=$v['RawSalt'];
        $state['head']=$head;
        $state['time']=$now;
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
