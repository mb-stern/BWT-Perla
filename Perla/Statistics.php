<?php
declare(strict_types=1);

/** Eine Zeile ist ein abgeschlossenes 15-Minuten-Intervall. Die Indizes laufen modulo 2880. */
final class PerlaStatistics
{
    private const SIZE=2880;
    private const STEP=900;

    private static function timing(array $old,array &$s,array $v,int $added,int $now,bool $reset): int
    {
        $elapsed=$now-($old['time'] ?? $now);
        // Nur beobachtete Übergänge eingrenzen. Bei einem langen Abrufintervall
        // bleibt die Phase unbekannt. Datierung dann wie bei der ersten Abfrage.
        if (!$reset && $elapsed>=0 && $elapsed<=1800 && isset($old['dayIndex']) &&
            ($old['dayIndex']+1)%1825===$v['DayIndex']) {
            $s['rollover']=date('H:i',$now-intdiv($elapsed,2));
        }
        $s['dayIndex']=$v['DayIndex'];
        if ($reset || !isset($old['head'])) unset($s['lo'],$s['hi']);
        $lo=$now-self::STEP+1;
        $hi=$now;
        if (!$reset && isset($old['lo'],$old['hi'])) {
            $priorLo=$old['lo']+$added*self::STEP;
            $priorHi=$old['hi']+$added*self::STEP;
            if ($priorHi>=$lo && $priorLo<=$hi) {
                $lo=max($lo,$priorLo);
                $hi=min($hi,$priorHi);
            }
        }
        $s['lo']=$lo;
        $s['hi']=$hi;
        $s['phase']=$hi-$lo<=300 ? intdiv(($lo+intdiv($hi-$lo,2))%900,60) : -1;
        $end=$s['phase']>=0 ? $lo+intdiv($hi-$lo,2) : intdiv($now,900)*900;
        if (!$reset && isset($old['end']) && $s['phase']<0) {
            $expected=$old['end']+$added*self::STEP;
            if ($expected<=$now && $expected>$now-self::STEP) $end=$expected;
        }
        return $end;
    }

    private static function meter(array $old,array &$s,array $words,array $older,bool $reset,int $now): void
    {
        $s['meter']=$old['meter'] ?? $old['litres'] ?? 0;
        $missing=$old['missing'] ?? 0;
        $s['gap']=$old['gap'] ?? false;
        if ($reset) {
            $missing=0;
            if (isset($old['head'])) {
                $age=$now-$old['time'];
                $distance=($s['head']-$old['head']+self::SIZE)%self::SIZE;
                if ($age<0 || $age>=self::SIZE*self::STEP || $distance>intdiv($age,900)+3) {
                    // Kein sicherer Anschluss mehr. Zähler erhalten, keine alten Liter doppelt addieren.
                    $s['gap']=true;
                    return;
                }
                $missing=max(0,$distance-count($words));
                $words=$distance ? array_slice($words,-$distance) : [];
            }
        }
        // Der Erstabruf zählt nur das aktuelle Fenster. Ein Rückblick erhöht den
        // Zähler ausschliesslich um seit dem letzten Stand noch fehlende Intervalle.
        if ($missing) {
            $take=min(count($older),$missing);
            if ($take) $words=array_merge(array_slice($older,-$take),$words);
            $missing-=$take;
        }
        foreach ($words as $word) $s['meter']+=$word & 0x03ff;
        $s['missing']=$missing;
    }

    public static function update(array &$s,array $old,array $reply,array &$v,int $now): void
    {
        $words=$reply['words'];
        $reset=$reply['reset'];
        $older=$reply['older'] ?? [];
        $s['legacy']=!array_key_exists('older',$reply);
        $previous=$reset ? [] : ($old['samples'] ?? []);
        $available=$reply['available'] ?? self::SIZE;
        if (!is_int($available) || $available<0 || $available>self::SIZE ||
            !is_array($older) || !array_is_list($older) || count($older)+count($words)>450) {
            throw new RuntimeException('BWT-Dienst · ungültige Blockgrösse');
        }
        foreach ($older as $word) {
            if (!is_int($word) || $word<0 || $word>=32768) throw new RuntimeException('BWT-Dienst · ungültiger Rückblick');
        }
        $samples=array_slice(array_merge($older,$previous,$words),-self::SIZE);
        $length=count($samples);
        if (!$s['legacy'] && (($reply['first'] ?? null)!==($s['head']-$length+self::SIZE)%self::SIZE ||
            $length>$available || ($length<$available && !$older))) {
            throw new RuntimeException('BWT-Dienst · Lücke im Viertelstundenblock');
        }
        $s['samples']=$samples;
        $s['more']=!$s['legacy'] && $length<$available;
        $s['available']=$available;
        self::meter($old,$s,$words,$older,$reset,$now);
        $end=self::timing($old,$s,$v,count($words),$now,$reset);
        $s['end']=$end;
        $first=$end-$length*self::STEP;
        $today=strtotime('today',$now);
        $yesterday=strtotime('-1 day',$today);
        $week=strtotime('-7 days',$today);
        $litres=$waterToday=$waterYesterday=$waterWeek=$cycles=$cuts=$starts=0;
        $last=null;
        $cut=null;
        $lastStart=-1;
        $lastTime=0;
        $since=-1;
        $between=0;
        $times=[];
        $night=strtotime('today',$end);
        if ($end<strtotime('05:00',$night)) $night=strtotime('-1 day',$night);
        $nights=[];
        for ($day=$night; $day>=$first && count($nights)<8; $day=strtotime('-1 day',$day)) {
            $until=strtotime('05:00',$day);
            $total=0;
            // Zuordnung nach Intervallbeginn in lokaler Zeit, auch bei Zeitumstellung.
            for ($j=(int)ceil(($day-$first)/self::STEP); $j<$length && $first+$j*self::STEP<$until; ++$j) {
                $total+=$samples[$j] & 0x03ff;
            }
            $nights[]=$total;
        }
        foreach ($samples as $i=>$word) {
            $t=$first+$i*self::STEP;
            $amount=$word & 0x03ff;
            $litres+=$amount;
            if ($t>=$today) $waterToday+=$amount;
            elseif ($t>=$week) {
                $waterWeek+=$amount;
                if ($t>=$yesterday) $waterYesterday+=$amount;
            }
            $active=(bool)($word & 0x0800);
            $power=(bool)($word & 0x0400);
            if ($active && $last===false) {
                if ($since>=0) $between+=$since;
                $times[]=$t;
                ++$starts;
                if ($t>=$today) ++$cycles;
                $lastStart=($s['head']-$length+$i+self::SIZE)%self::SIZE;
                $lastTime=$t;
                $since=0;
            }
            if ($power && $cut===false && $t>=$today) ++$cuts;
            if ($since>=0) $since+=$amount;
            $last=$active;
            $cut=$power;
        }
        if ($lastTime>0) {
            $s['lastTime']=$lastTime;
            $s['lastStart']=$lastStart;
            $s['sinceCycle']=$since;
        }
        $s['rate']=$length>=192 && $starts>0 ? $starts*96/$length : 0;
        $s['starts']=$starts;
        $v['WaterMeter']=$s['meter'];
        $v['WaterToday']=$first<=$today ? $waterToday : -1;
        $v['WaterYesterday']=$first<=$yesterday && $end>=$today ? $waterYesterday : -1;
        $v['WaterWeek']=$first<=$week && $end>=$today ? $waterWeek : -1;
        $v['DailyMean']=$length>=96 ? round($litres*96/$length,1) : -1.0;
        $v['Regenerating']=$last===true;
        $v['CyclesToday']=$first<$today ? $cycles : -1;
        $v['PowerCutsToday']=$first<$today ? $cuts : -1;
        $v['LastRegenAt']=$s['lastTime'] ?? 0;
        $v['CycleAverage']=$starts>1 ? round($between/($starts-1),1) : -1.0;
        $v['CycleWindow']=$starts;
        self::estimates($v,$times,$nights,$since,$end);
        $v['QuarterPhase']=$s['phase'];
        $v['DayRollover']=$s['rollover'] ?? 'Noch unbekannt';
        $v['SampleCount']=$length;
        $v['PeriodStatus']=$s['legacy'] ? 'BWT-Dienst aktualisieren · verkürzter Zeitraum' :
            ($length.' von '.$available.' Intervallen'.($s['more'] ? ' · Aufbau' : ' · aktuell'));
        if ($s['gap']) $v['PeriodStatus'].=' · Zähler mit Messlücke';
    }

    private static function median(array $values): float
    {
        sort($values,SORT_NUMERIC);
        $n=count($values);
        return ($values[intdiv($n-1,2)]+$values[intdiv($n,2)])/2;
    }

    private static function estimates(array &$v,array $times,array $nights,int $since,int $end): void
    {
        $volume=$v['CycleAverage'];
        $v['SaltPerM3']=$volume>0 && $v['Dose']>0 ? round(1000*$v['Dose']/$volume,3) : -1.0;
        $left=$volume>0 && $since>=0 && !$v['Regenerating'] ? max(0,(int)round($volume-$since)) : -1;
        $v['RemainingSoftWater']=$left;
        $v['NextRegenAt']=$left>0 && $v['DailyMean']>0
            ? (int)ceil(($end+$left*86400/$v['DailyMean'])/3600)*3600 : 0;

        $gaps=[];
        for ($i=1; $i<count($times); ++$i) $gaps[]=$times[$i]-$times[$i-1];
        $latest=array_pop($gaps);
        $v['FrequentRegen']=count($gaps)>=2 && $latest<self::median($gaps)/2;
        $v['NightWater']=array_shift($nights) ?? -1;
        $v['NightMedian']=count($nights)>=3 ? self::median($nights) : -1.0;
        $v['HighNightWater']=$v['NightMedian']>=0 && $v['NightWater']>=20 &&
            $v['NightWater']>2*$v['NightMedian'];
    }

    public static function forecast(array $s,float $kg,float $dose,int $now): array
    {
        $rate=$s['rate'] ?? 0;
        if ($kg<=0) return [0,strtotime('today',$now)];
        if ($rate<=0 || $dose<=0) return [-1,0];
        $days=(int)round($kg/($rate*$dose));
        $key=[$s['lastTime'] ?? 0,(int)round($kg*4000),(int)round($dose*1000)];
        $end=($s['predictionKey'] ?? null)===$key && !($s['more'] ?? false) && !empty($s['prediction'])
            ? $s['prediction'] : strtotime("+$days days",strtotime('today',$now));
        return [$days,$end,$key];
    }
}
