<?php
declare(strict_types=1);

/** Einmaliger, ausdrücklich bestätigter Import. Bestehende Archivtage bleiben unverändert. */
final class PerlaArchive
{
    private const MODULE_ID='{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    public const FIELDS=['Today','EntryCycles','EntryCut'];

    public static function days(array $daily): array
    {
        if (empty($daily['rows'][0]) || $daily['more'] || count($daily['rows'])!==$daily['count']) {
            throw new RuntimeException('Gerätehistorie noch unvollständig');
        }
        $days=[];
        $started=false;
        $date=new DateTimeImmutable(date('Y-m-d',$daily['day']));
        foreach (array_reverse($daily['rows'],true) as $age=>$row) {
            if ($row===null) throw new RuntimeException('Gerätehistorie enthält eine Lücke');
            if ($age===0) continue;
            if ($row[0] || $row[1]) $started=true;
            if (!$started) continue; // mögliche Platzhalter vor Inbetriebnahme
            $timestamp=$date->modify('-'.$age.' days')->getTimestamp();
            $days[$timestamp]=$row;
        }
        return $days;
    }

    private static function occupied(int $ac,int $id,int $from,int $to,array &$seen): void
    {
        $raw=AC_GetLoggedValues($ac,$id,$from,$to,0);
        if (!is_array($raw)) throw new RuntimeException('Archiv nicht lesbar');
        if (count($raw)>=10000 && $from<$to) {
            $mid=intdiv($from+$to,2);
            self::occupied($ac,$id,$from,$mid,$seen);
            self::occupied($ac,$id,$mid+1,$to,$seen);
            return;
        }
        foreach ($raw as $item) {
            if (!isset($item['TimeStamp'])) throw new RuntimeException('Archivzeit fehlt');
            $seen[strtotime('today',(int)$item['TimeStamp'])]=true;
        }
    }

    public static function add(array $daily,array $ids): string
    {
        $archives=IPS_GetInstanceListByModuleID(self::MODULE_ID);
        if (count($archives)!==1) throw new RuntimeException('Kein eindeutiges Archiv gefunden');
        $ac=$archives[0];
        $days=self::days($daily);
        foreach ($ids as $id) {
            if (AC_GetLoggingStatus($ac,$id) && AC_GetAggregationType($ac,$id)!==0) {
                throw new RuntimeException('Zählerarchiv nicht geeignet · Variable #'.$id);
            }
        }
        $added=0;
        foreach (self::FIELDS as $column=>$ident) {
            $id=$ids[$ident];
            if (!AC_GetLoggingStatus($ac,$id) && !AC_SetLoggingStatus($ac,$id,true)) {
                throw new RuntimeException('Archivierung nicht aktiviert · #'.$id);
            }
            if (!$days) continue;
            $seen=[];
            self::occupied($ac,$id,array_key_first($days),$daily['day']-1,$seen);
            $insert=[];
            foreach ($days as $ts=>$row) {
                if (!isset($seen[$ts])) $insert[]=['TimeStamp'=>$ts,'Value'=>$row[$column]];
            }
            if (!$insert) continue;
            if (!AC_AddLoggedValues($ac,$id,$insert)) throw new RuntimeException('Import fehlgeschlagen · #'.$id);
            $added+=count($insert);
            if (!AC_ReAggregateVariable($ac,$id)) throw new RuntimeException('Neuaggregation für #'.$id.' im Archiv prüfen');
        }
        return 'Archiv aktiv · '.$added.' Tageswerte ergänzt · bestehende Tage übersprungen';
    }
}
