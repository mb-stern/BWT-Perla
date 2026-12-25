<?php
declare(strict_types=1);
require_once __DIR__.'/Client.php';

class BWTPerla extends IPSModuleStrict
{
    private const FIELDS = [
        'Salt'=>['Float','Salzvorrat Gerät (kg)'], 'Level'=>['Float','Füllstand berechnet (%)'],
        'Capacity'=>['Integer','Maximale Kapazität (kg)'], 'Dose'=>['Float','Salz je Regeneration (kg)'],
        'Alarm'=>['Boolean','Salzalarm Gerät'], 'Low'=>['Boolean','Salzmangel berechnet'],
        'Days'=>['Integer','Reichweite geschätzt (Tage)'], 'Short'=>['Boolean','Geringe Reichweite berechnet'],
        'Today'=>['Integer','Wasser heute (l)'], 'Yesterday'=>['Integer','Wasser gestern (l)'],
        'Week'=>['Integer','Wasser letzte sieben Tage (l)'], 'Average'=>['Float','Tagesmittel (l)'],
        'Cycles'=>['Integer','Regenerationen geschätzt seit Einrichtung'],
        'LastCycle'=>['Integer','Letzte Regeneration erkannt','~UnixTimestamp'],
        'Cuts'=>['Integer','Stromunterbrechungen'],
        'Firmware'=>['String','Firmware'], 'Radio'=>['String','Bluetooth-Firmware'],
        'RSSI'=>['Integer','Letztes Bluetooth-Signal (dBm)'], 'Status'=>['String','Kommunikationsstatus'],
        'Offline'=>['Boolean','Kommunikation gestört'], 'Updated'=>['Integer','Letzter Erfolg','~UnixTimestamp'],
        'Local'=>['Float','Lokaler Salzvorrat berechnet (kg)'], 'History'=>['String','Lokales Salzprotokoll'],
        'Annual'=>['Float','Salzverbrauch laufendes Jahr geschätzt (kg)'],
        'Years'=>['String','Jahresverbrauch geschätzt (kg)'], 'DayIndex'=>['Integer','Tagesindex'],
        'QuarterIndex'=>['Integer','Viertelstundenindex'], 'Details'=>['String','Bluetooth-JSON']
    ];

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
            $this->{'RegisterVariable'.$type}($id,$name,self::FIELDS[$id][2] ?? '',++$pos);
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

    public function GetConfigurationForm(): string
    {
        $choices=[['caption'=>'Manuelle Adresse','value'=>0]];
        foreach (IPS_GetInstanceList() as $id) {
            $info=IPS_GetInstance($id)['ModuleInfo'];
            if (!str_contains(strtolower($info['ModuleName']),'shelly')) continue;
            $host=$this->host($id);
            $choices[]=['caption'=>IPS_GetLocation($id).' · '.($host ?: 'Host ergänzen').' (#'.$id.')','value'=>$id];
        }
        $items=[
            ['type'=>'Select','name'=>'Shelly','caption'=>'Eingerichteter Shelly','options'=>$choices],
            ['type'=>'ValidationTextBox','name'=>'Host','caption'=>'Optionaler Host oder IPv4 (hat Vorrang)'],
            ['type'=>'Label','caption'=>'Shelly übernehmen, dann unten prüfen und suchen.'],
            ['type'=>'ValidationTextBox','name'=>'Address','caption'=>'Bluetooth-Adresse (je Gerät eigenes Protokoll)'],
            ['type'=>'NumberSpinner','name'=>'Minutes','caption'=>'Minuten (0 = manuell)','minimum'=>0,'maximum'=>1440],
            ['type'=>'NumberSpinner','name'=>'MinPercent','caption'=>'Salzwarnung ab (%)','minimum'=>0,'maximum'=>100],
            ['type'=>'NumberSpinner','name'=>'MinDays','caption'=>'Reichweitenwarnung ab (Tage)','minimum'=>0],
            ['type'=>'CheckBox','name'=>'Manage','caption'=>'Lokale Salzverwaltung aktivieren']
        ];
        $actions=[];
        foreach (['Check'=>'Shelly prüfen','Scan'=>'BWT suchen','Refresh'=>'Jetzt aktualisieren'] as $op=>$label) {
            $actions[]=['type'=>'Button','caption'=>$label,'onClick'=>'BWTP_'.$op.'($id);'];
        }
        $actions[]=['type'=>'Label','name'=>'Result','caption'=>$this->GetValue('Status')];
        return json_encode(['elements'=>$items,'actions'=>$actions],JSON_THROW_ON_ERROR);
    }

    public function Check(): void
    {
        try { $msg=$this->client()->check().' · GATT verfügbar'; }
        catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Scan(): void
    {
        try {
            $found=$this->client()->scan();
            $lines=[];
            foreach ($found as $addr=>$r) $lines[]=($r['local_name'] ?? 'BWT').' · '.$addr.' · '.$r['rssi'].' dBm';
            if (count($found)===1 && !$this->address()) $this->UpdateFormField('Address','value',array_key_first($found));
            $msg=$lines ? implode("\n",$lines)."\nAdresse prüfen und übernehmen." : 'Keine BWT gefunden';
        } catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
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

