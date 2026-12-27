<?php
declare(strict_types=1);
require __DIR__.'/pi.php';
date_default_timezone_set('Europe/Zurich');

function frame(array $state, int $at, array $added, array $older=[], int $raw=21000,
               int $day=100, bool $reset=false, int $available=2880): array
{
    global $mac;
    $reset=$reset || !$state;
    $head=(($state['head'] ?? 761)+count($added)+($reset && $state ? 111 : 0))%2880;
    $depth=$reset ? 0 : count($state['samples'] ?? []);
    $reply=['address'=>$mac,'reset'=>$reset,'words'=>$added,'older'=>$older,
        'status'=>bin2hex(pack('VvvvvCCCxxxxx',$raw,$head,$day,1980,52,18,2,21)),
        'start'=>($head+2880-count($added))%2880,
        'first'=>($head+2880-min(2880,$depth+count($added)+count($older)))%2880,
        'available'=>$available];
    return PerlaPi::parse($mac,$state,$reply,$at);
}

function bootstrap(int $at,array $data): array
{
    $previous=[];
    while ($data) {
        $new=$previous ? [] : array_splice($data,-9);
        $older=array_splice($data,-(450-count($new)));
        [$values,$previous]=frame($previous,$at,$new,$older);
        verify($values['WaterMeter']===array_sum(array_map(fn($q)=>$q&1023,array_slice($previous['samples'],-9))));
        verify($previous['more']===(count($data)>0));
        $previous=json_decode(json_encode($previous),true);
    }
    return [$values,$previous];
}

$noon=strtotime('2026-12-26 12:00:00');
$data=array_fill(0,2880,1);
foreach ([96,192,287,288,289,2880-40,2880-39] as $i) $data[$i]|=0x0800;
foreach ([2880-30,2880-29,2880-10] as $i) $data[$i]|=0x0400;
[$values,$s]=bootstrap($noon,$data);
verify($values['WaterToday']===48 && $values['WaterYesterday']===96 && $values['WaterWeek']===672);
verify($values['DailyMean']===96.0 && $values['CycleWindow']===4 && $values['CyclesToday']===1);
verify($values['PowerCutsToday']===2 && !$values['Regenerating']);
verify($values['WaterSinceCycle']===40 && $values['LastRegenAt']===$noon-40*900);
verify($values['CycleAverage']===round((2840-96)/3,1));
[$days,$end,$key]=PerlaStatistics::forecast($s,5.25,1.98,$noon);
verify($days===20 && $end===strtotime('2027-01-15'));
$s['prediction']=$end;
$s['predictionKey']=$key;
verify(PerlaStatistics::forecast($s,5.25,1.98,$noon+86400)[1]===$end);
verify(PerlaStatistics::forecast($s,30,1.98,$noon+86400)[1]!==$end);
verify(PerlaStatistics::forecast([],5,1.98,$noon)===[-1,0]);


// E3 fällt vor der E1-Markierung. Auch bei mehrfachen Abrufen die Abnahme nur einmal buchen.
$start=strtotime('2026-12-26 13:54:32');
$cycleDevice=new TestPiModule();
$book=new ReflectionMethod(BWTPerla::class,'account');
$readCycle=function(array $state,int $at,array $words,int $raw) use ($cycleDevice,$book): array {
    [$result,$state]=frame($state,$at,$words,[],$raw,100,false,
        min(2880,count($state['samples'] ?? [])+count($words)));
    $record=new ReflectionMethod(BWTPerla::class,'record');
    foreach ($result as $id=>$value) $record->invoke($cycleDevice,$id,$value);
    $book->invoke($cycleDevice,$result,$state);
    $ledger=json_decode($cycleDevice->attr['Ledger'],true);
    $fields=(new ReflectionMethod(BWTPerla::class,'fields'))->invoke($cycleDevice);
    foreach ($fields as $id=>$_) $fields[$id]=$cycleDevice->readingForTest($id);
    return [$fields,$ledger['pi']];
};
[$r,$cycle]=$readCycle([],$start+174,[81,30,17],21000);
[$r,$cycle]=$readCycle($cycle,$start+711,[],19020);
verify($r['LastDrop']===0.495 && $r['LastCycleSalt']===-1.0 && $r['Salt']===4.755);
[$r,$cycle]=$readCycle($cycle,$start+846,[],19020);
[$r,$cycle]=$readCycle($cycle,$start+954,[0x0800|70],19020);
verify($r['LastCycleSalt']===0.495 && $r['LastDrop']===0.495 && $r['CycleWindow']===1);
verify($r['WaterSinceCycle']===70 && $r['WaterMeter']===198);
verify(str_contains($r['CycleSalt'],'21000 → 19020'));
foreach ([[$start+970,[]],[$start+1854,[0]],[$start+2754,[0]]] as [$at,$words]) {
    [$r,$cycle]=$readCycle($cycle,$at,$words,19020);
    verify($r['LastCycleSalt']===0.495 && $r['Local']===4.755 && json_decode($r['Years'],true)['2026']===0.495);
}
// Bereits von der vorherigen Version erfasster Fall, auch nach Jahreswechsel.
$repair=new ReflectionMethod(BWTPerla::class,'matchCycle');
$existing=['firmware'=>'2.21','dose'=>1980,'used'=>0.495,'years'=>['2026'=>0.495],'local'=>4.755,
    'changes'=>[['from'=>$start+174,'to'=>$start+711,'raw'=>19020,'before'=>5.25,'delta'=>-0.495]],
    'pi'=>['lastTime'=>$start,'lastCycleSalt'=>0,'startRaw'=>19020]];
$fixed=$existing;
foreach ([1,2] as $_) {
    $repair->invokeArgs(null,[&$fixed]);
    verify($fixed['pi']['lastCycleSalt']===0.495 && $fixed['years']['2026']===0.495 && $fixed['local']===4.755);
}
foreach ([18624,13080,12000] as $raw) {
    $case=$existing;
    $case['changes'][0]['raw']=$raw;
    $case['changes'][0]['delta']=($raw-21000)/4000;
    $repair->invokeArgs(null,[&$case]);
    verify($case['pi']['lastCycleSalt']===match($raw) {18624=>0.594,13080=>1.98,default=>-1.0});
}
$late=$existing;
$late['log']=[['date'=>date('c',$start+800)]];
$repair->invokeArgs(null,[&$late]);
verify($late['local']===4.755 && $late['used']===0.495);
foreach ([['correction'=>true],['from'=>$start-1900],['to'=>$start-1],['raw'=>7000],['raw'=>20000],['dose'=>0]] as $patch) {
    $bad=$existing;
    $bad['changes'][0]=$patch+$bad['changes'][0];
    $repair->invokeArgs(null,[&$bad]);
    verify($bad['used']===0.495 && $bad['pi']['lastCycleSalt']===-1.0);
}
$ambiguous=$existing;
$ambiguous['changes'][]=$existing['changes'][0];
$repair->invokeArgs(null,[&$ambiguous]);
verify($ambiguous['pi']['lastCycleSalt']===-1.0);

$cycleDevice->attr['Ledger']='{}';
[$values,$s]=$readCycle($s,$noon+900,[0x0805],21000);
verify($values['Regenerating'] && $values['WaterMeter']===14 && $values['CyclesToday']===2);
[$values,$s]=$readCycle($s,$noon+1800,[0x0801],19020);
[$values,$s]=$readCycle($s,$noon+2700,[2],19020);
verify(!$values['Regenerating'] && $values['LastCycleSalt']===0.495 && $values['WaterSinceCycle']===8);
verify($values['CyclesToday']===2 && $values['WaterMeter']===17);
[$values,$s]=$readCycle($s,$noon+2800,[],19020);
verify($values['WaterMeter']===17 && $values['CyclesToday']===2);
[$values,$s]=$readCycle($s,$noon+3600,[0x0800],19020);
[$values,$s]=$readCycle($s,$noon+4500,[0],7000);
verify($values['LastCycleSalt']===-1.0);
[$values,$s]=$readCycle($s,$noon+5400,[0x0800],7000);
[$values,$s]=$readCycle($s,$noon+6300,[0],21000);
verify($values['LastCycleSalt']===-1.0);

// Verpasste Intervalle nur einmal nachholen. Ein echter Pufferverlust darf den Zähler nicht senken.
$before=$s['meter'];

[$values,$s]=frame($s,$noon+6300+120*900,array_fill(0,9,1),array_fill(0,441,1),21000,101,true);
verify($values['WaterMeter']===$before+120);
[$values,$s]=frame($s,$noon+40*86400,array_fill(0,9,1),array_fill(0,441,1),21000,102,true);
verify($values['WaterMeter']===$before+120 && $s['gap']);

// Mitternacht, Sommerzeit und Winterzeit.
foreach (['2026-03-30'=>92,'2026-10-26'=>100,'2026-12-26'=>96] as $date=>$expected) {
    $data=array_fill(0,2880,1);
    $data[2879]|=0x0c00;
    [$values,$s]=bootstrap(strtotime($date),$data);
    verify($values['WaterYesterday']===$expected && $values['WaterToday']===0);
    [$values,$s]=frame($s,strtotime($date)+900,[0x0c01],[],21000,101);
    verify($values['CyclesToday']===0 && $values['PowerCutsToday']===0 && $values['WaterToday']===1);
    verify($values['DayRollover']==='00:07');
}
[$values,$s]=frame([], $noon, [1], [],21000,100,false,1);
verify($values['WaterWeek']===-1 && $values['WaterToday']===-1 && $values['DailyMean']===-1.0);
verify($values['QuarterPhase']===-1);
[$values,$s]=frame($s,$noon+120,[1],[],21000,100,false,2);
verify($values['QuarterPhase']===1);
try {frame($s,$noon+150,[],[65535]); verify(false);} catch(RuntimeException $e){verify(str_contains($e->getMessage(),'Rückblick'));}
// Betrieb mit altem Dienst und ein unvollständiger Zyklus.
[$v,$s]=PerlaPi::parse($mac,[],[
    'address'=>$mac,'start'=>769,'words'=>[2048],'reset'=>true,
    'status'=>'0852000002030206bc0734001202155400000000'
],$noon);
verify($v['Regenerating'] && $v['LastRegenAt']===0 && $v['CycleWindow']===0);
verify($s['legacy'] && !$s['more'] && $v['WaterSinceCycle']===-1);
$device=new TestPiModule();
$device->vars=$v;
$account=new ReflectionMethod(BWTPerla::class,'account');
$account->invoke($device,$v,$s);
$account->invoke($device,array_replace($v,['Salt'=>22.75,'RawSalt'=>91000]),$s);
verify(str_contains($device->readingForTest('SaltEvent'),'Nachfüllung'));
$account->invoke($device,$v,$s);
verify(str_contains($device->readingForTest('SaltEvent'),'Korrektur') && $device->vars['Annual']===0.0);
// Gleichmässige Zyklen, dann ein kurzer Abstand und eine auffällige Nacht.
$data=array_fill(0,2880,1);
foreach ([2160,2448,2736] as $i) $data[$i]|=0x0800;
[$v,$s]=bootstrap($noon,$data);
verify(!array_key_exists('RemainingSoftWater',$v) && !array_key_exists('NextRegenAt',$v));
verify($v['SaltPerM3']===6.875 && !$v['FrequentRegen']);
verify($v['NightWater']===20 && $v['NightMedian']===20.0 && !$v['HighNightWater']);
$data[2832]+=21;
$data[2840]|=0x0800;
[$v,$s]=bootstrap($noon,$data);
verify($v['FrequentRegen'] && $v['NightWater']===41 && $v['HighNightWater']);
[$v,$s]=frame($s,$noon+900,[2048]);
verify($v['Regenerating']);
$data=array_fill(0,2880,0);
$data[200]=$data[300]=2048;
[$v,$s]=bootstrap($noon,$data);
verify($v['SaltPerM3']===-1.0);
$data[210]=10;
$data[420]=11;
[$v,$s]=bootstrap($noon,$data);
verify($v['WaterSinceCycle']===11);
foreach (['2026-03-29'=>16,'2026-10-25'=>24] as $date=>$litres) {
    [$v,$s]=bootstrap(strtotime($date.' 05:00'),array_fill(0,2880,1));
    verify($v['NightWater']===$litres);
}
[$v,$s]=frame([], $noon, [1], [],21000,100,false,1);
verify($v['NightWater']===-1 && !$v['HighNightWater'] && !$v['FrequentRegen']);
[$power,$state]=frame([], $noon,[0x0407],available:1);
verify($power['QuarterPower'] && !$power['Regenerating'] && $power['QuarterWater']===7);
[$normal,$state]=frame($state,$noon+900,[0x0802],available:2);
verify(!$normal['QuarterPower'] && $normal['Regenerating'] && $normal['QuarterWater']===2);
echo "Statistik OK\n";
