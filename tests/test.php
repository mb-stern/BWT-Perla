<?php
declare(strict_types=1);
// Standalone PHP test. No Symcon installation or network required.
class IPSModuleStrict {
    public function ApplyChanges(): void {}
    public function readingForTest($id){return (new ReflectionMethod(BWTPerla::class,'reading'))->invoke($this,$id);}
    public int $InstanceID=1;
    public array $vars=[], $attr=['Selected'=>'null','InternalValues'=>'{}','Ledger'=>'{}','Saved'=>'{}','Names'=>'{}','Device'=>''];
    public function ReadPropertyBoolean($id){return true;}
    public function ReadPropertyInteger($id){return 15;}
    public function ReadPropertyString($id){return getenv($id) ?: '';}
    public function ReadAttributeString($id){return $this->attr[$id];}
    public function WriteAttributeString($id,$v){$this->attr[$id]=$v;}
    public function SetValue($id,$v){$this->vars[$id]=$v;}
    public function GetValue($id){return $this->vars[$id] ?? null;}
    public function UpdateVisualizationValue($data){}
    public function UpdateFormField($name,$field,$value){}
    public function RegisterVariableInteger($id,$name,$view,$position){$this->views[$id]=$view;}
    public array $views=[];
    public function WriteAttributeInteger($id,$v){}
    public function SetTimerInterval($id,$v){}
    public function SendDebug($a,$b,$c){echo $b;}
    public function ReadAttributeInteger($id){return 0;}
}
function IPS_GetObjectIDByIdent($id,$parent){global $objects;return $objects[$id] ?? false;}
function IPS_SemaphoreEnter($id,$t){return true;}
function IPS_SemaphoreLeave($id){}
require dirname(__DIR__).'/Perla/module.php';
function verify($ok){if (!$ok) throw new RuntimeException('Test fehlgeschlagen');}
$v=PerlaClient::decode(hex2bin('84560200bd020106bc0734001202155400000000'));
verify($v['Salt']===38.305 && $v['Level']===73.7 && $v['Capacity']===52 && !$v['Alarm']);
$low=PerlaClient::decode(hex2bin('08520000fe020106bc0734001202155400000000'));
verify($low['Salt']===5.25 && $low['Level']===10.1);
verify(!isset((new ReflectionClass(BWTPerla::class))->getConstant('FIELDS')['DevicePercent']));
$full=PerlaClient::decode(hex2bin('50340300bd020106bc0734001202155400000000'));
verify($full['Salt']===52.5 && $full['Level']===100.0);
verify($v['Firmware']==='2.21' && $v['Dose']===1.98);
try { PerlaClient::decode(''); verify(false); } catch(RuntimeException $e) {verify(str_contains($e->getMessage(),'Status'));}
const VARIABLE_PRESENTATION_VALUE_PRESENTATION='value';
const VARIABLE_PRESENTATION_ENUMERATION='enumeration';
const VARIABLE_PRESENTATION_DATE_TIME='date';
const VARIABLE_TEMPLATE_DATE_TIME_WITH_SECONDS='timestamp';
$view=new ReflectionMethod(BWTPerla::class,'presentation');
foreach (['Alarm','Low'] as $ident) {
    $config=$view->invoke(null,$ident);
    verify($config['PRESENTATION']==='enumeration' && $config['DISPLAY']===0);
    $options=json_decode($config['OPTIONS'],true,512,JSON_THROW_ON_ERROR);
    verify(array_column($options,'Value')===[false,true]);
    verify(array_column($options,'Caption')===['Salz OK','Salz nachfüllen']);
}
verify($view->invoke(null,'Offline')['PRESENTATION']==='value');
foreach (['Salt'=>' kg','Level'=>' %','RSSI'=>' dBm','Days'=>' Tage'] as $ident=>$unit) {
    $config=$view->invoke(null,$ident);
    verify($config['PRESENTATION']==='value' && $config['SUFFIX']===$unit);
    verify(json_decode($config['INTERVALS'],true)[0]['ConstantValue']==='–');
}
verify($view->invoke(null,'Updated')['PRESENTATION']==='date');
verify($view->invoke(null,'Updated',false)['PRESENTATION']==='value');
$warning=new class extends BWTPerla {
    public int $threshold=10;
    public function ReadPropertyInteger($id){return $id==='MinPercent' ? $this->threshold : 14;}
    public function ReadPropertyBoolean($id){return false;}
};
$warning->vars=$low;
$checkLevel=new ReflectionMethod(BWTPerla::class,'account');
foreach ([[10,5.25,false],[10,5.2,true],[10,3.5,true],[20,5.25,true]] as [$limit,$kg,$expected]) {
    $warning->threshold=$limit;
    $checkLevel->invoke($warning,array_replace($low,['Salt'=>$kg,'RawSalt'=>(int)round($kg*4000)]));
    verify($warning->vars['Low']===$expected);
}
$m=new BWTPerla();
$m->vars=$v;
$method=new ReflectionMethod($m,'account');
$method->invoke($m,$v);
$m->RequestAction('Add',10);
verify($m->vars['Salt']===38.305 && $m->readingForTest('Local')===48.305);
try {$m->RequestAction('Add',25);verify(false);} catch(InvalidArgumentException $e){}
$m->RequestAction('Full',0);
verify($m->readingForTest('Local')===52.0);
$m->RequestAction('Correct',20);
$v['Salt']-=1.98;
$v['RawSalt']-=7920;
$method->invoke($m,$v);
$method->invoke($m,$v);
verify($m->vars['Annual']===1.98 && $m->readingForTest('Local')===18.02);
verify(count(json_decode($m->readingForTest('History')))===3);
$changes=json_decode($m->readingForTest('SaltChanges'),true);
verify(count($changes)===2 && $changes[1]['delta']===-1.98 && $changes[1]['before']===38.305);

// Vor dem Update wurde der Wechsel auf Stufe 3 als Verbrauch gezählt.
$year=date('Y');
$legacy=['last'=>5.25,'raw'=>21000,'local'=>5.25,'log'=>[],'start'=>time()-90000,
    'comparison'=>'1 Reg.', 'daily'=>['rows'=>[[60,1,0]]],
    'used'=>33.055,'years'=>[$year=>33.055],'lastDrop'=>33.055,'changes'=>[
        ['to'=>time(),'raw'=>21000,'before'=>38.305,'kg'=>5.25,'delta'=>-33.055]]];
$old=new BWTPerla();
$old->vars=$low;
$old->attr['Ledger']=json_encode($legacy);
foreach ([1,2] as $pass) {
    $method->invoke($old,$low);
    verify(str_starts_with($old->readingForTest('CycleSalt'),'Noch kein E1-Vergleich'));
    verify($old->vars['Annual']===0.0 && $old->readingForTest('Days')===-1 && $old->readingForTest('LastDrop')===-1.0);
    verify($old->readingForTest('Local')===38.305 && $old->vars['Salt']===5.25);
    verify(json_decode($old->readingForTest('SaltChanges'),true)[0]['correction']===true);
}
$legacy['years'][$year]=$legacy['used']=35.035;
$legacy['local']=20;
$legacy['log'][]=['date'=>date('c',time()+10),'action'=>'Correct'];
$old->attr['Ledger']=json_encode($legacy);
$method->invoke($old,$low);
verify($old->vars['Annual']===1.98 && $old->readingForTest('Local')===20.0);
$method->invoke($m,$low);
verify($m->vars['Annual']===1.98 && $m->readingForTest('Local')===18.02);
$method->invoke($m,array_replace($low,['Salt'=>3.27,'RawSalt'=>13080]));
verify($m->vars['Annual']===3.96 && abs($m->readingForTest('Local')-16.04)<0.0001);
verify($m->readingForTest('CycleSalt')==='Noch kein E1-Vergleich');
verify(!str_contains(file_get_contents(dirname(__DIR__).'/Perla/Client.php'),'BLE.Client.Write'));
foreach (['UnregisterVariable','IPS_Delete','IPS_SetName','MaintainVariable'] as $forbidden) {
    verify(!str_contains(file_get_contents(dirname(__DIR__).'/Perla/module.php'),$forbidden));
}
echo "OK\n";
if (in_array('--live',$argv,true)) {
    $live=new BWTPerla();
    $live->Refresh();
    echo json_encode($live->vars,JSON_UNESCAPED_UNICODE);
    verify(!$live->vars['Offline']);
}
