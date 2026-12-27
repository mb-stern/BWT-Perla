<?php
declare(strict_types=1);
require __DIR__.'/pi.php';

class DirectFixture extends TestPiModule
{
    public bool $pi=false;
    public array $form=[];
    public function ReadPropertyString($id) {
        return match ($id) {
            'EspHost'=>'127.0.0.1','EspKey'=>getenv('TEST_KEY'),
            'PiHost'=>'','PiToken'=>'',default=>parent::ReadPropertyString($id)
        };
    }
    public function UpdateFormField($id,$field,$value){$this->form[$id][$field]=$value;}
}
$device=new DirectFixture();
try {
    (new PerlaEsp('127.0.0.1',str_repeat('a',64)))->scan();
    verify(false);
} catch (InvalidArgumentException $e) {
    verify(str_contains($e->getMessage(),'Base64'));
}
$device->ReceiverChanged(2);
verify($device->form['EspKey']['visible'] && !$device->form['PiToken']['visible']);
$device->Scan();
verify(str_contains($device->form['Result']['caption'],'gefunden'));
verify($device->form['Address']['value']===$mac);
for ($i=1;$i<=9;$i++) {
    $device->Refresh();
    if ($device->vars['Offline']) throw new RuntimeException($device->readingForTest('Status'));
    verify($device->readingForTest('SampleCount')===min(450*$i,2880));
    verify($device->readingForTest('WaterMeter')===($i===9 ? 42 : 37));
    verify($device->vars['Radio']==='1.03' && $device->vars['Salt']===5.25);
    verify($device->readingForTest('RSSI')===-51 && $device->vars['Level']===10.0);
}
verify($device->vars['Regenerating']===true);
verify(!$device->vars['Offline'] && str_starts_with($device->readingForTest('Status'),'ESP32'));
verify($device->vars['QuarterWater']===5);
verify(!str_contains($device->GetVisualizationTile(),getenv('TEST_KEY')));
$before=$device->attr['Ledger'];
foreach (['Paketfolge','2.21','GATT-Fehler','verschlüsselte Verbindung','aktiven Bluetooth-Proxy'] as $error) {
    $device->Refresh();
    verify($device->vars['Offline'] && str_contains($device->readingForTest('Status'),$error));
    verify($device->attr['Ledger']===$before);
}
echo "ESPHome direkt OK\n";
