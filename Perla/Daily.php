<?php
declare(strict_types=1);

/** Gerätetage, neuester zuerst. Ein Datensatz enthält Cons, NbReg und PwCut. */
final class PerlaDaily
{
    public const SIZE=1825;
    public const BATCH=48;

    public static function cursor(array $v): array
    {
        if (count($v)!==2 || !is_int($v['offset'] ?? null) || $v['offset']<0 ||
            $v['offset']>=self::SIZE || !is_bool($v['autoIncrement'] ?? null)) {
            throw new RuntimeException('Unbekannter BWT-Lesezeiger');
        }
        return ['offset'=>$v['offset'],'autoIncrement'=>$v['autoIncrement']];
    }

    private static function restore(array $original,callable $get,callable $set): void
    {
        for ($n=0;$n<3;$n++) {
            try {
                $set($original);
                if (self::cursor($get(3))===$original) return;
            } catch (Throwable $e) {
                $reason=$e->getMessage();
            }
        }
        throw new RuntimeException('BWT-Lesezeiger nicht zurückgestellt · '.($reason ?? 'Kontrolle abweichend'));
    }

    private static function record(array $row,int $index): array
    {
        // 0604 liefert nur das untere Byte. 0603 führt den vollständigen Index.
        if (($row['offset'] ?? -1)!==($index%256)) throw new RuntimeException('Historie versetzt bei '.$index);
        $data=[];
        foreach (['Cons'=>20470,'NbReg'=>3,'PwCut'=>1] as $key=>$max) {
            $value=filter_var($row[$key] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$max]]);
            if ($value===false) throw new RuntimeException('Ungültiger Historienwert '.$key);
            $data[]=$value;
        }
        return $data;
    }

    // Gerätezugriffe sind austauschbar, damit auch Abbrüche und Überläufe testbar sind.
    public static function sync(array $cache,int $head,int $count,bool $all,callable $get,callable $set,
                                callable $checkpoint,?array $pending=null): array
    {
        if ($pending!==null) {
            self::restore(self::cursor($pending),$get,$set);
            $checkpoint(null);
        }
        if ($count<1 || $count>self::SIZE || $head<0 || $head>=$count ||
            ($count<self::SIZE && $head!==$count-1)) throw new RuntimeException('Tagesindex und Speicherbelegung prüfen');
        $original=self::cursor($get(3));
        $now=time();
        if ($count<($cache['count'] ?? 0) || $now-($cache['at'] ?? $now)>=self::SIZE*86400) $cache=[];
        $advance=($head-($cache['head'] ?? $head)+self::SIZE)%self::SIZE;
        $rows=$cache['rows'] ?? [];
        while ($rows && $rows[count($rows)-1]===null) array_pop($rows);
        $depth=count($rows);
        if ($advance) {
            // Der bis dahin offene Tag ist erst nach dem Wechsel abgeschlossen.
            $rows=array_slice(array_merge(array_fill(0,$advance,null),$rows),0,$count);
            if ($depth && $advance<$count) $rows[$advance]=null;
        }
        $target=min($count,max(14,$depth+$advance));
        if ($all) $target=$count;
        $rows=array_pad($rows,$target,null);
        $missing=array_search(null,$rows,true);
        // Bei unverändertem Tagesindex nur den offenen Tag prüfen. Während des
        // Nachladens bleiben bereits gelesene Blöcke unangetastet.
        if (!$all || $missing===false || $advance || !$depth) $rows[0]=null;
        $left=$depth ? self::BATCH : 14;
        $deadline=microtime(true)+11;
        $checkpoint($original);
        try {
            while ($left>0 && ($age=array_search(null,$rows,true))!==false) {
                $end=($head-$age+self::SIZE)%self::SIZE;
                $len=1;
                while ($len<$left && $len<=$end && $age+$len<$target && $rows[$age+$len]===null) ++$len;
                $start=$end-$len+1;
                $request=['offset'=>$start,'autoIncrement'=>$len>1];
                $set($request);
                if (self::cursor($get(3))!==$request) throw new RuntimeException('BWT-Lesezeiger nicht übernommen');
                for ($i=0;$i<$len;$i++) {
                    $rows[$age+$len-1-$i]=self::record($get(4),$start+$i);
                    --$left;
                    if (microtime(true)>$deadline) break;
                }
                if ($len>1 && $end+1<$count && $i===$len &&
                    self::cursor($get(3))!==['offset'=>$end+1,'autoIncrement'=>true]) {
                    throw new RuntimeException('BWT-Blockende abweichend');
                }
                if (microtime(true)>$deadline) break;
            }
            if (($get(2)['entryCount'] ?? -1)!==$count) throw new RuntimeException('Tageswechsel beim Lesen');
        } finally {
            self::restore($original,$get,$set);
            $checkpoint(null);
        }
        $day=($advance || !$cache) ? strtotime('today',$now) : $cache['day'];
        return compact('rows','head','count','day')+['at'=>$now,'more'=>in_array(null,$rows,true)];
    }

    public static function detected(array $old,array $new): int
    {
        if (!isset($old['rows'][0],$new['rows'][0]) || $new['count']<$old['count']) return 0;
        $diff=($new['head']-$old['head']+self::SIZE)%self::SIZE;
        if ($diff>1 || !isset($new['rows'][$diff])) return 0;
        $sameDay=max(0,$new['rows'][$diff][1]-$old['rows'][0][1]);
        return $sameDay+($diff===1 ? $new['rows'][0][1] : 0);
    }

    public static function values(array $cache): array
    {
        $rows=$cache['rows'];
        $cycles=$water=$cuts=$last=$loaded=0;
        $seen=false;
        foreach (array_reverse($rows,true) as $age=>$row) {
            if ($row===null) continue;
            [$litres,$rege,$flag]=$row;
            ++$loaded;
            $water+=$litres;
            $cycles+=$rege;
            if ($rege) $last=strtotime('-'.$age.' days',$cache['day']);
            // Vor Inbetriebnahme stehen im leeren Speicher oft durchgehend PwCut-Flags.
            if ($litres || $rege) $seen=true;
            if ($seen) $cuts+=$flag;
        }
        $week=array_slice($rows,1,7);
        $sum=count($week)===7 && !in_array(null,$week,true) ? array_sum(array_column($week,0)) : -1;
        return ['Today'=>$rows[0][0] ?? -1,'Yesterday'=>$rows[1][0] ?? -1,'Week'=>$sum,
            'Average'=>$sum<0 ? -1.0 : round($sum/7,1),'Cycles'=>$cycles,'Cuts'=>$seen ? $cuts : -1,
            'LastCycle'=>$last,'HistoryLast'=>$last,'HistoryCycles'=>$cycles,'HistoryAt'=>$cache['at'],
            'Loaded'=>$loaded,'TotalWater'=>$water];
    }
}
