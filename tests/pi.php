<?php
declare(strict_types=1);
require __DIR__.'/test.php';

$mac='aa:bb:cc:dd:ee:ff';
$sample=['address'=>$mac,'status'=>'0852000002030206bc0734001202155400000000',
    'start'=>761,'words'=>[10,1,15,0,0,0,2,9,0],'reset'=>true];
[$v,$last]=PerlaPi::parse($mac,[],$sample,time());
verify($v['QuarterIndex']===770 && $v['WaterMeter']===37 && $v['CycleWindow']===0);
verify(!array_key_exists('ObservedWater',$v) && !array_key_exists('ObservedCycles',$v));
verify($v['WaterSinceCycle']===-1 && $v['Salt']===5.25);
function advancePi(array $last,array $words): array
{
    global $mac,$sample;
    $head=($last['head']+count($words))%2880;
    $sample['status']=substr_replace($sample['status'],bin2hex(pack('v',$head)),8,4);
    return PerlaPi::parse($mac,$last,['start'=>$last['head'],'words'=>$words,'reset'=>false]+$sample,time());
}
[$v,$last]=advancePi($last,[0x0802,0x0803]);
verify($v['QuarterRegen']===1 && $v['CycleWindow']===1 && $v['CycleQuarter']===770);
[$v,$last]=advancePi($last,[]);
verify($v['WaterMeter']===42 && $v['CycleWindow']===1);
[$v,$last]=advancePi($last,[0x0801,4]);
verify($v['CycleWindow']===1 && $v['QuarterRegen']===0 && $v['WaterSinceCycle']===10);
$last['head']=2879;
[$v,$last]=advancePi($last,[0x0802,0x0803]);
verify($v['QuarterIndex']===1 && $v['CycleWindow']===2 && $v['WaterSinceCycle']===5);
try {advancePi($last,[65535]);verify(false);} catch(RuntimeException $e){verify(str_contains($e->getMessage(),'Ungültige'));}
try {PerlaPi::parse('other',[],$sample,time());verify(false);} catch(RuntimeException $e){verify(str_contains($e->getMessage(),'Gerät'));}

class TestPiModule extends BWTPerla {
    public bool $pi=true;
    public function ReadPropertyInteger($id){return match($id){'Receiver'=>$this->pi ? 1 : 2,'MinPercent'=>20,default=>0};}
    public function ReadPropertyString($id){
        return ['Address'=>'aa:bb:cc:dd:ee:ff','PiHost'=>'127.0.0.1','PiToken'=>str_repeat('a',64)][$id] ?? '';
    }
}
$instance=new TestPiModule();
$instance->attr['Names']='{}';
foreach ([true,false] as $pi) {
    $instance->pi=$pi;
    $form=json_decode($instance->GetConfigurationForm(),true,32,JSON_THROW_ON_ERROR);
    $controls=array_column($form['elements'],null,'name');
    verify(isset($controls['PiScan']) && !isset($controls['Discover']) && !isset($controls['Shelly']));
    $scalePanel=array_values(array_filter($form['elements'],fn($item)=>($item['caption']??'')==='Salzskala für die Kachel'))[0];
    verify(array_column($scalePanel['items'],'name')===['ScaleHeight','ScaleMax','ScaleCapacity']);
    verify($controls['Receiver']['width']==='260px');
    verify(array_column($controls['Receiver']['options'],'value')===[1,2]);
    verify($controls['Receiver']['options'][1]['caption']==='ESP32 (ESPHome)');
    verify($controls['PiToken']['type']==='PasswordTextBox');
}
if (in_array('--mock-http',$argv,true)) {
    $instance=new TestPiModule();
    $instance->attr['Selected']=json_encode(array_fill_keys((new ReflectionClass(BWTPerla::class))->getConstant('SELECTABLE'),true));
    $client=new PerlaPi('127.0.0.1',str_repeat('a',64));
    verify(isset($client->scan()[$mac]));
    $instance->Refresh();
    verify($instance->vars['Offline']===false && $instance->vars['WaterMeter']===37);
    $instance->Refresh();
    verify($instance->vars['Offline']===false && $instance->vars['WaterMeter']===37);
    for ($step=3;$step<=8;$step++) {
        $instance->Refresh();
        verify(!$instance->vars['Offline'] && $instance->vars['WaterMeter']===37);
        verify($instance->readingForTest('SampleCount')===min($step*450,2880));
    }
    verify($instance->vars['DailyMean']===1.2 && $instance->vars['WaterWeek']>=0);
    verify(!$instance->vars['Regenerating'] && $instance->readingForTest('CyclesToday')===0);
    verify($instance->vars['LastRegenAt']===0 && $instance->readingForTest('RefillAt')===0);
    verify(!str_contains($instance->GetVisualizationTile(),str_repeat('a',64)));
    // Auch ohne eine einzige Ausgabe muss der nächste Abruf die Kachel versorgen.
    $silent=new TestPiModule();
    $silent->attr=$instance->attr;
    $silent->attr['Selected']='[]';
    $silent->Refresh();
    $current=json_decode($silent->attr['InternalValues'],true);
    verify(!$silent->vars && !$silent->views && !$current['Offline']);
    verify($current['Salt']===5.25 && $current['SampleCount']===2880 && $current['WaterMeter']===37);
    verify($current['Updated']>0 && $current['Low']===true);
    $esp=new TestPiModule();
    $esp->pi=false;
    $esp->attr=$instance->attr;
    $proxy=new PerlaPi('127.0.0.1',str_repeat('a',64),true);
    verify(isset($proxy->scan()[$mac]));
    $esp->Refresh();
    verify(!$esp->vars['Offline'] && str_starts_with($esp->readingForTest('Status'),'ESP32'));
    verify($esp->readingForTest('SampleCount')===2880 && $esp->vars['WaterMeter']===37);
    echo "HTTP OK\n";
}
echo "Pi OK\n";
