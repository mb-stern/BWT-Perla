<?php
declare(strict_types=1);
// Standalone PHP test. No Symcon installation or network required.
class IPSModuleStrict {
    public int $InstanceID=1;
    public array $vars=[], $attr=['Ledger'=>'{}'];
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
function IPS_SemaphoreEnter($id,$t){return true;}
function IPS_SemaphoreLeave($id){}
require dirname(__DIR__).'/Perla/module.php';
function verify($ok){if (!$ok) throw new RuntimeException('Test fehlgeschlagen');}
$v=PerlaClient::decode(hex2bin('84560200bd020106bc0734001202155400000000'));
verify($v['Salt']===38.305 && $v['Level']===73.7 && $v['Capacity']===52 && !$v['Alarm']);
verify($v['Firmware']==='2.21' && $v['Dose']===1.98);
try { PerlaClient::decode(''); verify(false); } catch(RuntimeException $e) {verify(str_contains($e->getMessage(),'Status'));}
const VARIABLE_PRESENTATION_VALUE_PRESENTATION='value';
const VARIABLE_PRESENTATION_DATE_TIME='date';
const VARIABLE_TEMPLATE_DATE_TIME_WITH_SECONDS='timestamp';
$view=new ReflectionMethod(BWTPerla::class,'presentation');
foreach (['Salt'=>' kg','Level'=>' %','Today'=>' l','RSSI'=>' dBm','Days'=>' Tage'] as $ident=>$unit) {
    $config=$view->invoke(null,$ident);
    verify($config['PRESENTATION']==='value' && $config['SUFFIX']===$unit);
    verify(json_decode($config['INTERVALS'],true)[0]['ConstantValue']==='–');
}
verify($view->invoke(null,'Updated')['PRESENTATION']==='date');
verify($view->invoke(null,'LastCycle',false)['PRESENTATION']==='value');
$m=new BWTPerla();
$m->vars=$v;
$method=new ReflectionMethod($m,'account');
$method->invoke($m,$v);
$m->RequestAction('Add',10);
verify($m->vars['Salt']===38.305 && $m->vars['Local']===48.305);
try {$m->RequestAction('Add',25);verify(false);} catch(InvalidArgumentException $e){}
$m->RequestAction('Full',0);
verify($m->vars['Local']===52.0);
$m->RequestAction('Correct',20);
$v['Salt']-=1.98;
$method->invoke($m,$v);
$method->invoke($m,$v);
verify($m->vars['Annual']===1.98 && $m->vars['Cycles']===1 && $m->vars['Local']===18.02);
verify(count(json_decode($m->vars['History']))===3);
verify($m->views['LastCycle']['PRESENTATION']==='date');
echo "OK\n";
if (in_array('--live',$argv,true)) {
    $live=new BWTPerla();
    $live->Refresh();
    echo json_encode($live->vars,JSON_UNESCAPED_UNICODE);
    verify(!$live->vars['Offline']);
}
