<?php
declare(strict_types=1);
require_once __DIR__.'/Client.php';

class BWTPerla extends IPSModuleStrict
{
    private const FIELDS = [
        'Salt'=>['Float','Salzvorrat Gerät'], 'Level'=>['Float','Füllstand berechnet'],
        'Capacity'=>['Integer','Maximale Kapazität'], 'Dose'=>['Float','Salz je Regeneration'],
        'Alarm'=>['Boolean','Salzalarm Gerät'], 'Low'=>['Boolean','Salzmangel berechnet'],
        'Days'=>['Integer','Reichweite geschätzt'], 'Short'=>['Boolean','Geringe Reichweite berechnet'],
        'Today'=>['Integer','Wasser heute'], 'Yesterday'=>['Integer','Wasser gestern'],
        'Week'=>['Integer','Wasser letzte sieben Tage'], 'Average'=>['Float','Tagesmittel'],
        'Cycles'=>['Integer','Regenerationen geschätzt seit Einrichtung'],
        'LastCycle'=>['Integer','Letzte Regeneration erkannt'],
        'Cuts'=>['Integer','Stromunterbrechungen'],
        'Firmware'=>['String','Firmware'], 'Radio'=>['String','Bluetooth-Firmware'],
        'RSSI'=>['Integer','Letztes Bluetooth-Signal'], 'Status'=>['String','Kommunikationsstatus'],
        'Offline'=>['Boolean','Kommunikation gestört'], 'Updated'=>['Integer','Letzter Erfolg'],
        'Local'=>['Float','Lokaler Salzvorrat berechnet'], 'History'=>['String','Lokales Salzprotokoll'],
        'Annual'=>['Float','Salzverbrauch laufendes Jahr geschätzt'],
        'Years'=>['String','Jahresverbrauch geschätzt'], 'DayIndex'=>['Integer','Tagesindex'],
        'QuarterIndex'=>['Integer','Viertelstundenindex'], 'Details'=>['String','Bluetooth-JSON']
    ];

    // Einheit, Nachkommastellen und Rohwert für fehlende Messungen.
    private const UNITS = [
        'Salt'=>['kg',3,-1],
        'Level'=>['%',1,-1],
        'Capacity'=>['kg',0,-1],
        'Dose'=>['kg',3,-1],
        'Days'=>['Tage',0,-1],
        'Today'=>['l',0,-1],
        'Yesterday'=>['l',0,-1],
        'Week'=>['l',0,-1],
        'Average'=>['l',1,-1],
        'RSSI'=>['dBm',0,0],
        'Local'=>['kg',3,-1],
        'Annual'=>['kg',3,-1],
        'Cuts'=>['',0,-1],
    ];

    private static function presentation(string $id): array
    {
        if (in_array($id,['LastCycle','Updated'],true)) {
            return ['PRESENTATION'=>VARIABLE_PRESENTATION_DATE_TIME,
                    'TEMPLATE'=>VARIABLE_TEMPLATE_DATE_TIME_WITH_SECONDS];
        }
        $view=['PRESENTATION'=>VARIABLE_PRESENTATION_VALUE_PRESENTATION];
        if (!isset(self::UNITS[$id])) return $view;
        [$unit,$digits,$missing]=self::UNITS[$id];
        return $view+[
            'SUFFIX'=>$unit==='' ? '' : ' '.$unit,
            'DIGITS'=>$digits,
            'INTERVALS_ACTIVE'=>true,
            'INTERVALS'=>json_encode([[
                'IntervalMinValue'=>$missing,'IntervalMaxValue'=>$missing,
                'ConstantActive'=>true,'ConstantValue'=>'–',
                'SuffixActive'=>true,'SuffixValue'=>'','ConversionFactor'=>1
            ]],JSON_THROW_ON_ERROR)
        ];
    }

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger('Shelly',0);
        $this->RegisterPropertyString('Host','');
        $this->RegisterPropertyString('Address','');
        $this->RegisterPropertyInteger('Minutes',15);
        $this->RegisterPropertyBoolean('Manage',false);
        $this->RegisterPropertyInteger('MinPercent',20);
        $this->RegisterPropertyInteger('MinDays',14);
        $this->RegisterAttributeString('Names','{}');
        $this->RegisterAttributeString('Ledger','{}');
        $this->RegisterAttributeString('Device','');
        $this->RegisterAttributeString('Saved','{}');
        $this->RegisterAttributeInteger('Failures',0);
        $this->RegisterTimer('Poll',0,'BWTP_Refresh($_IPS["TARGET"]);');
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $pos=0;
        foreach (self::FIELDS as $id=>[$type,$name]) {
            $this->{'RegisterVariable'.$type}($id,$name,self::presentation($id),++$pos);
            $variable=$this->GetIDForIdent($id);
            // Nur frühere Standardnamen anpassen. Eigene Namen bleiben erhalten.
            $unit=$id==='Years' ? 'kg' : (self::UNITS[$id][0] ?? '');
            if ($unit!=='' && IPS_GetName($variable)===$name.' ('.$unit.')') {
                IPS_SetName($variable,$name);
            }
        }
        $addr = $this->address();
        if ($this->ReadAttributeString('Device')!==$addr || !$this->GetValue('Updated')) {
            if ($this->ReadAttributeString('Device')!==$addr) {
                $saved=json_decode($this->ReadAttributeString('Saved'),true);
                $saved[$this->ReadAttributeString('Device')]=$this->ReadAttributeString('Ledger');
                $this->WriteAttributeString('Saved',json_encode($saved));
                $this->WriteAttributeString('Ledger',$saved[$addr] ?? '{}');
                $this->WriteAttributeString('Device',$addr);
            }
            foreach (self::FIELDS as $id=>[$type]) {
                $this->SetValue($id,match($type){'String'=>'','Boolean'=>false,'Float'=>-1.0,default=>-1});
            }
            foreach (['Updated','LastCycle','Cycles','RSSI'] as $id) $this->SetValue($id,0);
            $this->SetValue('Offline',true);
            $this->SetValue('Status','Noch keine Messung');
        }
        $ready = $addr!=='' && ($this->ReadPropertyInteger('Shelly') || $this->ReadPropertyString('Host')!=='');
        if ($this->GetValue("Updated") > 0 && $this->ledger()) $this->balance($this->ledger());
        $this->SetStatus($ready ? 102 : 104);
        $this->SetTimerInterval('Poll',$ready && $this->interval() ? 5000 : 0);
        $this->publish();
    }

    private function address(): string { return strtolower(trim($this->ReadPropertyString('Address'))); }
    private function interval(): int { return max(0,min(1440,$this->ReadPropertyInteger('Minutes')))*60000; }

    private function host(int $id): string
    {
        if (!$id || !IPS_InstanceExists($id)) return '';
        $cfg=json_decode(IPS_GetConfiguration($id),true);
        foreach (['Host','IPAddress','IP','Address','MQTTTopic','DeviceID'] as $key) {
            $v=$cfg[$key] ?? '';
            if (is_string($v) && preg_match('/^(?:shelly[\w.-]+|\d+\.\d+\.\d+\.\d+)$/iD',$v)) return $v;
        }
        return '';
    }

    private function client(): PerlaClient
    {
        $host=trim($this->ReadPropertyString('Host')) ?: $this->host($this->ReadPropertyInteger('Shelly'));
        return new PerlaClient($host);
    }

    private function candidates(): array
    {
        $hosts=[];
        foreach (IPS_GetInstanceList() as $id) {
            $info=IPS_GetInstance($id)['ModuleInfo'];
            if (!str_contains(strtolower($info['ModuleName']),'shelly')) continue;
            $host=$this->host($id);
            if ($host!=='') $hosts[$id]=$host;
        }
        return $hosts;
    }

    private function gateways(array $hosts): array
    {
        $options=[['caption'=>'Shelly auswählen','value'=>0]];
        
        foreach ($hosts as $id=>$host) {
            $name=IPS_InstanceExists($id) ? IPS_GetName($id) : 'Unbekannt';
            $options[]=['caption'=>$name.' (#'.$id.')'.($host==='' ? ' · ungeprüft' : ''),'value'=>$id];
        }
        return $options;
    }

    private function devices(array $found,string $selected): array
    {
        $names=json_decode($this->ReadAttributeString('Names'),true);
        $options=[['caption'=>'AQA auswählen','value'=>'']];
        foreach ($found as $addr=>$r) {
            $names[$addr]=($r['local_name'] ?? '') ?: ($names[$addr] ?? 'BWT');
            $options[]=['caption'=>$names[$addr].' · '.$r['rssi'].' dBm · '.$addr,'value'=>$addr];
        }
        if ($selected!=='' && !$found) {
            $options[]=['caption'=>($names[strtolower($selected)] ?? 'BWT').' · '.$selected.' (gespeichert)','value'=>$selected];
        }
        if ($found) $this->WriteAttributeString('Names',json_encode($names,JSON_INVALID_UTF8_SUBSTITUTE));
        return $options;
    }

    public function GetConfigurationForm(): string
    {
        $id=$this->ReadPropertyInteger('Shelly');
        $items=[
            ['type'=>'Button','caption'=>'Erreichbare Shellys suchen','onClick'=>'BWTP_FindShellys($id, $Shelly);'],
            ['type'=>'Select','name'=>'Shelly','caption'=>'Shelly','width'=>'100%','options'=>$this->gateways($id ? [$id=>$this->host($id)] : [])],
            ['type'=>'Button','caption'=>'AQA-Geräte suchen','onClick'=>'BWTP_FindDevices($id, $Shelly, $Host, $Address);'],
            ['type'=>'Select','name'=>'Address','caption'=>'AQA-Gerät','width'=>'100%','options'=>$this->devices([],$this->ReadPropertyString('Address'))],
            ['type'=>'Label','name'=>'Result','caption'=>$this->GetValue('Status')],
            ['type'=>'ExpansionPanel','caption'=>'Erweitert','expanded'=>$this->ReadPropertyString('Host')!=='','items'=>[
                ['type'=>'ValidationTextBox','name'=>'Host','caption'=>'Host oder IPv4 (hat Vorrang)'],
            ]],
            ['type'=>'NumberSpinner','name'=>'Minutes','caption'=>'Minuten (0 = manuell)','minimum'=>0,'maximum'=>1440],
            ['type'=>'NumberSpinner','name'=>'MinPercent','caption'=>'Salzwarnung ab','minimum'=>0,'maximum'=>100],
            ['type'=>'NumberSpinner','name'=>'MinDays','caption'=>'Reichweitenwarnung ab','minimum'=>0],
            ['type'=>'CheckBox','name'=>'Manage','caption'=>'Lokale Salzverwaltung aktivieren']
        ];
        $actions=[['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'BWTP_UpdateNow($id);']];
        return json_encode(['elements'=>$items,'actions'=>$actions],JSON_THROW_ON_ERROR);
    }

    public function UpdateNow(): void
    {
        $this->Refresh();
        $this->UpdateFormField('Result','caption',$this->GetValue('Status'));
    }

    public function FindShellys(int $selected): void
    {
        try {
            $hosts=$this->candidates();
            $found=array_intersect($hosts,PerlaClient::reachable($hosts));
            $this->UpdateFormField('Shelly','options',json_encode($this->gateways($found)));
            if (!isset($found[$selected]) && $selected) $this->UpdateFormField('Shelly','value',0);
            if (!$selected && count($found)===1) $this->UpdateFormField('Shelly','value',array_key_first($found));
            $msg=count($found).' erreichbare Shellys mit GATT'.($found ? ' · Shelly wählen und BWT-Geräte suchen' : ' · Host unter Erweitert prüfen');
        } catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function FindDevices(int $selected,string $host,string $address): void
    {
        try {
            $target=trim($host) ?: $this->host($selected);
            if (!$target) throw new RuntimeException('Bitte zuerst einen Shelly auswählen');
            $client=new PerlaClient($target);
            $client->check();
            $found=$client->scan();
            uasort($found,fn($a,$b)=>$b['rssi']<=>$a['rssi']);
            $this->UpdateFormField('Address','options',json_encode($this->devices($found,$address)));
            if ($found && $address && !isset($found[strtolower($address)])) $this->UpdateFormField('Address','value','');
            if (count($found)===1 && !$address) $this->UpdateFormField('Address','value',array_key_first($found));
            $msg=$found ? count($found).' BWT-Gerät(e) gefunden · Auswahl prüfen und übernehmen' : 'Keine AQA gefunden';
        } catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Check(): void
    {
        try { $msg=$this->client()->check().' · GATT verfügbar'; }
        catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Scan(): void
    {
        $this->FindDevices($this->ReadPropertyInteger('Shelly'),$this->ReadPropertyString('Host'),$this->address());
    }

    private function ledger(): array
    {
        return json_decode($this->ReadAttributeString('Ledger'),true,512,JSON_THROW_ON_ERROR);
    }

    private function account(array $v): void
    {
        $a=$this->ledger();
        $now=time();
        $a+=['start'=>$now,'used'=>0.0,'years'=>[],'cycles'=>0,'local'=>$v['Salt'],'last'=>$v['Salt'],'log'=>[]];
        $drop=round($a['last']-$v['Salt'],4);
        $year=date('Y');
        $a['years'][$year] ??= 0.0;
        if ($drop>0) {
            $a['used']+=$drop;
            $a['years'][$year]=round($a['years'][$year]+$drop,4);
            $a['local']=max(0,$a['local']-$drop);
            $n=$v['Dose']>0 ? round($drop/$v['Dose']) : 0;
            if ($n>=1 && abs($drop-$n*$v['Dose'])<0.02) {
                $a['cycles']+=(int)$n;
                $this->SetValue('LastCycle',$now);
            }
        }
        $a['last']=$v['Salt'];
        $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
        $this->SetValue('Annual',(float)$a['years'][$year]);
        $this->SetValue('Years',json_encode($a['years']));
        $this->SetValue('Cycles',$a['cycles']);
        $this->balance($a);
    }

    private function balance(array $a): void
    {
        $local=$this->ReadPropertyBoolean('Manage');
        $kg=$local ? $a['local'] : $a['last'];
        $days=$kg<=0 ? 0 : -1;
        if ($a['used']>0 && time()-$a['start']>=86400) {
            $days=(int)floor($kg*(time()-$a['start'])/86400/$a['used']);
        }
        $this->SetValue('Days',$days);
        $this->SetValue('Short',$days>=0 && $days<=$this->ReadPropertyInteger('MinDays'));
        $this->SetValue('Low',$kg*100<=$this->GetValue('Capacity')*$this->ReadPropertyInteger('MinPercent'));
        $this->SetValue('Local',$local ? (float)$a['local'] : -1.0);
        $this->SetValue('History',json_encode($a['log'],JSON_UNESCAPED_UNICODE));
    }

    public function Refresh(): void
    {
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,0)) return;
        try {
            $c=$this->client();
            $addr=$this->address();
            try { $r=$c->scan($addr); if (isset($r[$addr])) $this->SetValue('RSSI',$r[$addr]['rssi']); }
            catch (Throwable $e) { $this->SendDebug('Scan',$e->getMessage(),0); }
            $v=$c->read($addr);
            foreach ($v as $id=>$value) $this->SetValue($id,$value);
            $this->account($v);
            $this->SetValue('Updated',time());
            $this->SetValue('Offline',false);
            $this->SetValue('Status','Abfrage erfolgreich · BLE getrennt');
            $this->WriteAttributeInteger('Failures',0);
            $this->SetTimerInterval('Poll',$this->interval());
        } catch (Throwable $e) {
            $this->SetValue('Offline',true);
            $this->SetValue('Status',$e->getMessage());
            $n=min(3,$this->ReadAttributeInteger('Failures')+1);
            $this->WriteAttributeInteger('Failures',$n);
            $this->SetTimerInterval('Poll',min($this->interval(),[0,60000,180000,900000][$n]));
        } finally {
            IPS_SemaphoreLeave($key);
            $this->publish();

        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident==='Refresh') { $this->Refresh(); return; }
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,1000)) throw new RuntimeException('Abfrage läuft');
        try {
            $a=$this->ledger();
            if (!$this->ReadPropertyBoolean('Manage') || !isset($a['local'])) throw new RuntimeException('Lokale Verwaltung inaktiv');
            $old=$a['local'];
            $max=$this->GetValue('Capacity');
            if (!is_numeric($Value)) throw new InvalidArgumentException('Menge fehlt');
            $new=round(match($Ident) {
                'Full'=>$max, 'Correct'=>(float)$Value, 'Add'=>$old+(float)$Value,
                default=>throw new InvalidArgumentException('Aktion unbekannt')
            },3);
            if (!is_finite($new) || $new<0 || $new>$max || ($Ident==='Add' && $new<=$old)) throw new InvalidArgumentException('Menge außerhalb der Kapazität');
            $a['local']=$new;
            $a['log'][]=['date'=>date('c'),'action'=>$Ident,'kg'=>round($new-$old,3),'stock'=>$new];
            $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
            $this->balance($a);
            $this->publish();
        } finally { IPS_SemaphoreLeave($key); }
    }

    private function payload(): string
    {
        $data=[];
        foreach (self::FIELDS as $id=>$_) $data[$id]=$this->GetValue($id);
        $data['Manage']=$this->ReadPropertyBoolean('Manage');
        return json_encode($data,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function publish(): void { $this->UpdateVisualizationValue($this->payload()); }

    public function GetVisualizationTile(): string
    {
        return str_replace('/*INITIAL*/[]',$this->payload(),file_get_contents(__DIR__.'/module.html'));
    }
}
