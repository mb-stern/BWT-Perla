<?php
declare(strict_types=1);
require __DIR__.'/pi.php';

$objects=[];
function IPS_GetObjectIDByIdent($id,$parent){global $objects;return $objects[$id] ?? false;}
function IPS_GetName($id){return 'Eigener Name';}
function IPS_SetName($id,$name){throw new RuntimeException('Eigener Name überschrieben');}

class SwitchFixture extends TestPiModule
{
    public function GetIDForIdent($id){global $objects;return $objects[$id] ??= count($objects)+1;}
    public function ReadAttributeInteger($id){return $this->attr[$id] ?? 0;}
    public function WriteAttributeInteger($id,$value){$this->attr[$id]=$value;}
    public function SetStatus($status){verify($status===102 || $status===104);}
    public function RegisterVariableString(...$args){}
    public function RegisterVariableFloat(...$args){}
    public function RegisterVariableBoolean(...$args){}
}
$fixture=new SwitchFixture();
$fixture->attr['Names']='{}';
$fixture->pi=false;
$fixture->ApplyChanges();
verify(!isset($objects['WaterMeter']));
$fixture->pi=true;
$fixture->ApplyChanges();
verify($fixture->vars['Regenerating']===false && $fixture->vars['LastRegenAt']===0);
verify($fixture->vars['WaterToday']===-1 && $fixture->vars['LastCycleSalt']===-1.0);
$fixture->vars['WaterMeter']=234;
$fixture->vars['Updated']=time();
$fixture->vars['Regenerating']=true;
$ids=$objects;
$fixture->pi=false;
$fixture->ApplyChanges();
verify($fixture->vars['Regenerating']===false && $fixture->vars['WaterMeter']===234);
$fixture->pi=true;
$fixture->ApplyChanges();
verify($objects===$ids && $fixture->vars['WaterMeter']===234);
echo "Wechsel und IDs OK\n";
