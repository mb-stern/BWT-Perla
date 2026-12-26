<?php
declare(strict_types=1);
require __DIR__.'/test.php';
date_default_timezone_set('Europe/Zurich');
function IPS_GetInstanceListByModuleID($guid){return [1];}
function AC_GetLoggingStatus($ac,$id){return $GLOBALS['logging'][$id]??false;}
function AC_SetLoggingStatus($ac,$id,$active){$GLOBALS['logging'][$id]=$active;return true;}
function AC_GetAggregationType($ac,$id){return $GLOBALS['types'][$id]??0;}
function AC_SetAggregationType($ac,$id,$type){$GLOBALS['types'][$id]=$type;return true;}
function AC_GetCounterIgnoreZeros($ac,$id){return $GLOBALS['ignore'][$id]??false;}
function AC_SetCounterIgnoreZeros($ac,$id,$flag){$GLOBALS['ignore'][$id]=$flag;return true;}
function AC_GetLoggedValues($ac,$id,$from,$to,$limit){return $GLOBALS['logged'][$id]??[];}
function AC_AddLoggedValues($ac,$id,$data){
    foreach ($data as $row) {
        verify(array_keys($row)===['TimeStamp','Value'] && is_int($row['Value']));
        verify(date('H:i:s',$row['TimeStamp'])==='00:00:00' ||
            ($id===1 && date('H:i:s',$row['TimeStamp'])==='23:59:59' && $row['Value']===0));
        $GLOBALS['logged'][$id][]=$row;
    }
    return true;
}
function AC_ReAggregateVariable($ac,$id){$GLOBALS['agg'][]=$id;return true;}
class ArchiveTestModule extends BWTPerla {
    public function ReadPropertyString($id){return 'test';}
    public function GetIDForIdent($id){return array_search($id,PerlaArchive::FIELDS,true)+1;}
}
$module=new ArchiveTestModule();
$module->attr['Device']='test';
$module->attr['ArchiveRequest']='';
$hook=new ReflectionMethod($module,'archiveDays');
$daily=['day'=>strtotime('2026-04-01'),'count'=>6,'more'=>false,
        'rows'=>[[500,1,0],[210,1,0],[0,0,0],[150,0,1],[90,0,0],[0,0,1]]];
$logged=[1=>[['TimeStamp'=>strtotime('2026-03-29 17:00'),'Value'=>777]]];
$logging=[];$agg=[];
$hook->invoke($module,$daily);
verify(!$logging && !$agg);
$module->ArchiveHistory();
$module->LoadHistory(false);
$hook->invoke($module,$daily);
verify(!$logging);
$module->ArchiveHistory();
$hook->invoke($module,['more'=>true]);
verify(!$logging);
$hook->invoke($module,$daily);
verify(count($logging)===3 && $agg===[1,2,3]);
verify(array_column($logged[1],'Value')===[777,0,90,0,0,210]);
verify(array_column($logged[2],'Value')===[0,0,0,1]);
verify(array_column($logged[3],'Value')===[0,1,0,0]);
verify(str_contains($module->vars['ArchiveStatus'],'13 Archivwerte'));
$module->ArchiveHistory();
$hook->invoke($module,$daily);
verify(count($logged[1])===6 && count($agg)===3 && str_contains($module->vars['ArchiveStatus'],'0 Archivwerte'));
verify($types===[1=>1]);
$logged=[1=>[]];
foreach(PerlaArchive::days($daily) as $ts=>$row) $logged[1][]=['TimeStamp'=>$ts,'Value'=>$row[0]];
$ignore=[1=>true];
$agg=[];
$module->ArchiveHistory();
$hook->invoke($module,$daily);
verify(count($logged[1])===8 && !$ignore[1]);
$sum=0;$previous=0;
usort($logged[1],fn($a,$b)=>$a['TimeStamp']<=>$b['TimeStamp']);
foreach ($logged[1] as $item) {
    $sum+=max(0,$item['Value']-$previous);
    $previous=$item['Value'];
}
verify($sum===450);
$module->ArchiveHistory();
$hook->invoke($module,$daily);
verify(count($logged[1])===8 && count($agg)===3);
echo "Archiv · Bestätigung, Abbruch, Sommerzeit, Bestandsschutz und Wiederholung OK\n";
