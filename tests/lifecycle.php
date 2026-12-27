<?php
declare(strict_types=1);
require __DIR__.'/pi.php';

$objects=[];
function IPS_VariableExists($id){global $conflicts;return ($conflicts[$id] ?? 0)!==-1;}
function IPS_GetVariable($id){
    global $objects,$conflicts;
    $class=new ReflectionClass(BWTPerla::class);
    $fields=$class->getConstant('FIELDS')+$class->getConstant('PI_FIELDS');
    $type=$fields[array_search($id,$objects,true)][0];
    return ['VariableType'=>$conflicts[$id] ?? array_search($type,['Boolean','Integer','Float','String'],true)];
}
function IPS_SetName($id,$name){throw new RuntimeException('Unerlaubte Umbenennung');}

class SwitchFixture extends TestPiModule
{
    public string $config='[]';
    public array $formUpdates=[];
    public function ReadPropertyString($id){return $id==='Variables' ? $this->config : parent::ReadPropertyString($id);}
    public function UpdateFormField($name,$field,$value){$this->formUpdates[$name][$field]=$value;}
    private function register($id,$name){
        global $objects,$names,$conflicts;
        if (!isset($objects[$id])) {
            $objects[$id]=max([0,...array_values($objects)])+1;
            $names[$objects[$id]]=$name;
        }
        verify(!isset($conflicts[$objects[$id]]));
    }
    public function RegisterVariableInteger($id,$name,$view,$position){
        $this->register($id,$name);
        parent::RegisterVariableInteger($id,$name,$view,$position);
    }
    public function ReadAttributeInteger($id){return $this->attr[$id] ?? 0;}
    public function WriteAttributeInteger($id,$value){$this->attr[$id]=$value;}
    public int $status=0;
    public function SetStatus($status){verify($status===102 || $status===104);$this->status=$status;}
    public function RegisterVariableString(...$args){$this->register($args[0],$args[1]);}
    public function RegisterVariableFloat(...$args){$this->register($args[0],$args[1]);}
    public function RegisterVariableBoolean(...$args){$this->register($args[0],$args[1]);}
}
$fixture=new SwitchFixture();
$fixture->attr['Names']='{}';
$fixture->pi=false;
$fixture->config=json_encode(array_map(fn($id)=>['Ident'=>$id,'Active'=>true],
    ['WaterMeter','Regenerating','LastCycleSalt']));
$fixture->ApplyChanges();
verify(isset($objects['WaterMeter']));
verify($fixture->status===104); // Kein Zugriff mit den bisherigen Pi-Zugangsdaten im ESP-Modus.
$fixture->pi=true;
$fixture->ApplyChanges();
verify($fixture->status===102);
verify($fixture->vars['Regenerating']===false && $fixture->vars['LastRegenAt']===0);
verify($fixture->vars['WaterToday']===-1 && $fixture->vars['LastCycleSalt']===-1.0);
$fixture->vars['WaterMeter']=234;
$fixture->vars['Updated']=time();
$fixture->vars['Regenerating']=true;
$ids=$objects;
$fixture->pi=false;
$fixture->ApplyChanges();
verify($fixture->vars['Regenerating']===true && $fixture->vars['WaterMeter']===234);
$fixture->pi=true;
$fixture->ApplyChanges();
verify($objects===$ids && $fixture->vars['WaterMeter']===234);
echo "Wechsel und IDs OK\n";

// Neue Installationen erzeugen nur die Standardauswahl.
$objects=[];
$f=new SwitchFixture();
$f->pi=false;
$f->ApplyChanges();
verify(count($objects)===22 && isset($objects['Capacity']) && !isset($objects['Status']));
$f->pi=true;
$f->ApplyChanges();
verify(count($objects)===22 && isset($objects['WaterSinceCycle']) && !isset($objects['RefillAt']));
$expectedNames=[
    'Salt'=>'Salzvorrat laut Gerät',
    'Level'=>'Salzfüllstand berechnet',
    'Capacity'=>'Salzkapazität laut Gerät',
    'Dose'=>'Salzbedarf je voller Regeneration',
    'Alarm'=>'Salzalarm laut Gerät',
    'Updated'=>'Letzte erfolgreiche Aktualisierung',
    'Annual'=>'Salzverbrauch laufendes Jahr (geschätzt)',
    'LastRegenAt'=>'Letzte Regeneration (geschätzt)',
    'Regenerating'=>'Regeneration letzte Viertelstunde',
    'QuarterPower'=>'Stromunterbrechung letzte Viertelstunde',
];
foreach ($expectedNames as $id=>$label) verify($names[$objects[$id]]===$label);
$names=[$objects['WaterSinceCycle']=>'Wasser ab markiertem Intervall',$objects['LastRegenAt']=>'Letzte Regeneration (markiertes Intervall ab)'];
$names[$objects['Capacity']]='Kapazität laut Gerät (ganze kg)';
$f->ApplyChanges();
verify($names[$objects['Capacity']]==='Kapazität laut Gerät (ganze kg)');
$names[$objects['Capacity']]='Mein Salzbehälter';
$f->ApplyChanges();
verify($names[$objects['Capacity']]==='Mein Salzbehälter');
verify($names[$objects['WaterSinceCycle']]==='Wasser ab markiertem Intervall');
verify($names[$objects['LastRegenAt']]==='Letzte Regeneration (markiertes Intervall ab)');
$names=[];
$form=json_decode($f->GetConfigurationForm(),true);
$panel=array_values(array_filter($form['elements'],fn($item)=>($item['caption'] ?? '')==='Variablen'))[0];
$list=$panel['items'][2];
verify($list['name']==='Variables' && count($list['values'])===28);
verify(!array_intersect(['ObservedWater','ObservedCycles','NextRegenAt','RemainingSoftWater'],array_column($list['values'],'Ident')));
verify(count(array_filter($list['values'],fn($r)=>$r['Active']))===22);
$standard=['Salt','Level','Low','Alarm','Annual','LastCycleSalt','WaterToday','WaterYesterday','LastRegenAt','WaterSinceCycle','Offline','Updated','RawSalt','Capacity','Dose','Firmware','Radio','DayIndex','QuarterIndex','QuarterWater','Regenerating','QuarterPower'];
verify(!array_diff($standard,array_keys($objects)));
$selectable=[...$standard,'Days','Short','WaterMeter','WaterWeek','DailyMean','RSSI'];
verify(array_column($list['values'],'Ident')===$selectable);
$before=$objects;
$f->vars['Salt']=5.25;
$f->vars['Updated']=time();
$f->config=json_encode(array_map(fn($r)=>['Ident'=>$r['Ident'],'Active'=>false],array_reverse($list['values'])));
$f->ApplyChanges();
verify($objects===$before && json_decode($f->attr['Selected'],true)===[]);
$write=new ReflectionMethod(BWTPerla::class,'record');
$publish=new ReflectionMethod(BWTPerla::class,'publish');
$payload=new ReflectionMethod(BWTPerla::class,'payload');
$measurements=PerlaClient::decode(hex2bin('08520000fe020106bc0734001202155400000000'));
foreach ($measurements as $id=>$value) $write->invoke($f,$id,$value);
$write->invoke($f,'Salt',4.25);
$write->invoke($f,'WaterMeter',172);
$write->invoke($f,'WaterSinceCycle',83);
$publish->invoke($f);
verify($f->vars['Salt']===5.25 && !isset($f->vars['WaterMeter']));
$copy=new SwitchFixture();
$copy->attr=$f->attr;
$copy->config=$f->config;
$copy->vars=$f->vars;
$tile=json_decode($payload->invoke($copy),true);
verify($tile['ScaleHeight']===0 && $tile['ScaleMax']===0);
verify($tile['Capacity']===52 && $tile['Salt']===4.25 && $tile['WaterMeter']===172);
$copy->StandardVariables();
$defaults=json_decode($copy->formUpdates['Variables']['values'],true);
verify(count(array_filter($defaults,fn($r)=>$r['Active']))===22);
foreach ($defaults as &$row) if ($row['Ident']==='WaterMeter') $row['Active']=true;
unset($row);
$copy->config=json_encode($defaults);
$copy->ApplyChanges();
verify($copy->vars['Salt']===4.25 && $copy->vars['WaterMeter']===172 && $copy->vars['WaterSinceCycle']===83);
verify(count($objects)===23 && $objects['Salt']===$before['Salt']);
// Eine alte Vollauswahl behält alle Objekte, aktualisiert aber nur die 28 auswählbaren Variablen.
$upgraded=new SwitchFixture();
$fields=(new ReflectionMethod(BWTPerla::class,'fields'))->invoke($upgraded);
$all=array_keys($fields);
verify(count($all)===54 && !array_intersect(['Local','History'], $all));
verify(!str_contains($f->GetConfigurationForm(),'"Manage"'));
$previous=[...$all,'Local','History'];
$old=new SwitchFixture();
$old->config=json_encode(array_map(fn($id)=>['Ident'=>$id,'Active'=>true],$previous));
$old->attr['Selected']=json_encode(array_fill_keys($previous,true));
$objects=array_combine($previous,range(1,56));
$oldNames=$names=array_combine(array_values($objects),array_map(fn($n)=>'Eigener Name '.$n,$objects));
$before=$objects;
$old->vars['Local']=42.0;
$old->vars['History']='[{"kg":42}]';
$old->vars['SampleCount']=120;
$old->vars['Updated']=time();
$old->attr['Device']=$old->ReadPropertyString('Address');
$old->ApplyChanges();
verify(count(json_decode($old->attr['Selected'],true))===28);
$write->invoke($old,'SampleCount',2880);
$publish->invoke($old);
$old->ApplyChanges();
$tile=json_decode($payload->invoke($old),true);
verify(!array_diff($all,array_keys($tile)) && $tile['SampleCount']===2880);
verify(!array_intersect(['Local','History','Manage'],array_keys($tile)));
verify($old->vars['Local']===42.0 && $old->vars['History']==='[{"kg":42}]');
verify($objects===$before && $names===$oldNames && $old->vars['SampleCount']===120);
verify(count(array_intersect_key(json_decode($old->attr['InternalValues'],true),array_flip($selectable)))===0);
// Ohne gespeicherte Auswahl übernimmt eine Altinstanz mit 53 Objekten den Standard.
$legacy=array_values(array_diff($all,['QuarterPower']));
$objects=array_combine($legacy,range(1,count($legacy)));
$allIDs=$objects;
$upgraded->attr['Selected']=json_encode(array_fill_keys($legacy,true));
$upgraded->attr['Device']=$upgraded->ReadPropertyString('Address');
$upgraded->attr['LastTransport']=1;
$upgraded->vars=['Updated'=>time(),'WaterMeter'=>123,'Radio'=>'1.03','Capacity'=>52,'Dose'=>1.98,'Firmware'=>'2.21','Days'=>14];
$upgraded->ApplyChanges();
verify(array_intersect_key($objects,$allIDs)===$allIDs && isset($objects['QuarterPower']) && array_keys(json_decode($upgraded->attr['Selected'],true))===$standard);
$write->invoke($upgraded,'WaterMeter',145);
$publish->invoke($upgraded);
verify($upgraded->vars['WaterMeter']===123);
foreach (array_diff($all,$standard) as $id) unset($objects[$id],$upgraded->vars[$id]);
$upgraded->ApplyChanges();
verify(count($objects)===22 && !array_diff($standard,array_keys($objects)));
$tile=json_decode($payload->invoke($upgraded),true);
verify(count(array_intersect_key($tile,$allIDs))===53 && $tile['WaterMeter']===145 && $tile['Radio']==='1.03' && $tile['Days']===14);
// Vor dem Update wurde die volle Dosis statt der Vorratsabnahme gebucht.
$mark=strtotime('2026-12-26 13:54:32');
$upgraded->vars['Updated']=$mark+954;
$upgraded->vars['Firmware']='2.21';
$upgraded->vars['Capacity']=52;
$upgraded->vars['Dose']=1.98;
$upgraded->attr['InternalValues']=json_encode(['Firmware'=>'2.21','Capacity'=>52,'Dose'=>1.98]);
$upgraded->attr['Ledger']=json_encode(['balanceVersion'=>2,'last'=>4.755,'local'=>3.27,'log'=>[],
    'firmware'=>'2.21','dose'=>1980,'used'=>1.98,'years'=>['2026'=>1.98],'lastDrop'=>0.495,
    'changes'=>[['to'=>$mark+711,'from'=>$mark+174,'raw'=>19020,'kg'=>4.755,'before'=>5.25,'delta'=>-0.495,'matchedAt'=>$mark,'dose'=>1980]],
    'pi'=>['lastTime'=>$mark,'matchedAt'=>$mark,'lastCycleSalt'=>1.98]]);
$upgraded->config=json_encode(array_map(fn($id)=>['Ident'=>$id,'Active'=>true],
    ['LastCycleSalt','CycleSalt','Local','Years','LastDrop']));
$later=clone $upgraded;
$ledger=json_decode($later->attr['Ledger'],true);
$ledger['years']['2025']=2.0;
$ledger['years']['2026']=3.96;
$ledger['used']=5.96;
$ledger['local']=10.0;
$ledger['log']=[['date'=>date('c',$mark+1800)]];
$ledger['changes'][]=['matchedAt'=>$mark-86400,'to'=>$mark-86300,'delta'=>-1.98,'dose'=>1980];
$later->attr['Ledger']=json_encode($ledger);
$later->ApplyChanges();
$after=json_decode($later->attr['Ledger'],true);
verify($after['years']['2025']===2 && $after['years']['2026']===2.475);
verify($after['used']===4.475 && $after['local']===10);
foreach ([1,2] as $_) {
    $upgraded->ApplyChanges();
    verify(!isset($objects['Local']) && !isset($objects['Years']) && !isset($objects['CycleSalt']));
    verify($upgraded->vars['LastCycleSalt']===0.495 && $upgraded->readingForTest('LastDrop')===0.495);
    verify(json_decode($upgraded->readingForTest('Years'),true)['2026']===0.495);
    verify(str_contains($upgraded->readingForTest('CycleSalt'),'21000 → 19020'));
    verify(json_decode($upgraded->attr['Ledger'],true)['used']===0.495);
    verify(str_contains($upgraded->readingForTest('CycleSalt'),'Solldosis 1.980 kg'));
    verify($upgraded->vars['Low']===true);
}
echo "Variablenauswahl und Übernahme OK\n";

// Kalibrierung gehört zur ausgewählten Bluetooth-Adresse, auch ohne aktive Einzelvariablen.
$model=new class extends SwitchFixture {
    public array $settings=['MinPercent'=>10];
    public function ReadPropertyInteger($key){return $this->settings[$key] ?? parent::ReadPropertyInteger($key);}
    public function ReadPropertyString($key){return $this->settings[$key] ?? parent::ReadPropertyString($key);}
};
$model->attr['Names']=json_encode([$mac=>'BWT Casa 22L 0000-0001']);
$model->attr['Selected']='[]';
$model->ApplyChanges();
$account=new ReflectionMethod(BWTPerla::class,'account');
foreach ([[210000,100.0,false],[105000,50.0,false],[21001,10.0,false],[21000,10.0,true]] as [$raw,$pct,$low]) {
    $reading=PerlaClient::decode(pack('VvvvvCCCxxxxx',$raw,770,1538,1980,52,18,2,21));
    foreach ($reading as $id=>$value) $write->invoke($model,$id,$value);
    $account->invoke($model,$reading);
    $tile=json_decode($payload->invoke($model),true);
    verify($tile['Casa22'] && $tile['Capacity']===52.5 && $tile['ScaleHeight']===60 && $tile['ScaleMax']===30);
    verify((float)$tile['Level']===$pct && $tile['Low']===$low && $model->vars['Capacity']===52);
    verify($tile['MinPercent']===10);
}
$model->settings['MinPercent']=25;
$html=$model->GetVisualizationTile();
verify(str_contains($html,'"MinPercent":25') && str_contains($html,'data:image/webp;base64,UklGR'));
verify(!str_contains($html,'__PERLA_WEBP__'));
$model->settings['MinPercent']=10;
$model->settings+=['ScaleHeight'=>56,'ScaleMax'=>16,'ScaleCapacity'=>'32,5'];
$scale=new ReflectionMethod(BWTPerla::class,'saltScale');
verify($scale->invoke($model)===['ScaleHeight'=>56,'ScaleMax'=>30,'Capacity'=>52.5,'Casa22'=>true]);
$model->attr['Names']=json_encode([$mac=>'BWT Casa 12L','other'=>'BWT Casa 22L']);
verify($scale->invoke($model)===['ScaleHeight'=>56,'ScaleMax'=>16,'Capacity'=>32.5,'Casa22'=>false]);
$model->settings=[];
verify($scale->invoke($model)===['ScaleHeight'=>0,'ScaleMax'=>0,'Capacity'=>52,'Casa22'=>false]);
echo "Salzskala und Warnschwelle OK\n";

// Weder ein fremder Variablentyp noch eine belegte Ident darf ersetzt werden.
$before=$objects;
$conflicts=[$objects['LastRegenAt']=>3,$objects['Low']=>-1];
$model->vars['LastRegenAt']='Bestand';
$model->ApplyChanges();
$selected=json_decode($model->attr['Selected'],true);
verify(!isset($selected['LastRegenAt']) && !isset($selected['Low']) && isset($selected['Salt']));
verify($before===$objects && $model->vars['LastRegenAt']==='Bestand');
$conflicts=[];
$model->ApplyChanges();
$conflicts=[$objects['Updated']=>3];
(new ReflectionMethod(BWTPerla::class,'dateView'))->invoke($model,'Updated',true);
verify($before===$objects);
echo "Bestandsschutz OK\n";
