<?php
declare(strict_types=1);
require_once __DIR__.'/Client.php';
require_once __DIR__.'/Pi.php';

class BWTPerla extends IPSModuleStrict
{
    private const FIELDS = [
        'Salt'=>['Float','Salzvorrat Gerät'], 'Level'=>['Float','Füllstand berechnet'],
        'RawSalt'=>['Integer','Salzrohwert'],
        'CycleSalt'=>['String','Letzter Hinweis auf Regeneration (geschätzt)'],
        'SaltEvent'=>['String','Letzte Änderung des Salzvorrats'],
        'SaltChanges'=>['String','Salzverlauf Gerät'],
        'MinSalt'=>['Float','Niedrigster beobachteter Salzvorrat'],
        'LastRise'=>['Float','Letzte Zunahme des Salzvorrats'],
        'LastDrop'=>['Float','Letzte Abnahme des Salzvorrats'],
        'Capacity'=>['Integer','Maximale Kapazität'], 'Dose'=>['Float','Salz je Regeneration'],
        'Alarm'=>['Boolean','Salzalarm Gerät'], 'Low'=>['Boolean','Salzmangel berechnet'],
        'Days'=>['Integer','Reichweite geschätzt'], 'Short'=>['Boolean','Geringe Reichweite berechnet'],
        'Firmware'=>['String','Firmware'], 'Radio'=>['String','Bluetooth-Firmware'],
        'RSSI'=>['Integer','Letztes Bluetooth-Signal'], 'Status'=>['String','Kommunikationsstatus'],
        'Offline'=>['Boolean','Kommunikation gestört'], 'Updated'=>['Integer','Letzter Erfolg'],
        'Local'=>['Float','Lokaler Salzvorrat berechnet'], 'History'=>['String','Lokales Salzprotokoll'],
        'Annual'=>['Float','Salzverbrauch laufendes Jahr geschätzt'],
        'Years'=>['String','Jahresverbrauch geschätzt'], 'DayIndex'=>['Integer','Tagesindex'],
        'QuarterIndex'=>['Integer','Viertelstundenindex'], 'Details'=>['String','Bluetooth-JSON']
    ];

    private const PI_FIELDS = [
        'NextRegenAt'=>['Integer','Nächste Regeneration (geschätzt)'],
        'RemainingSoftWater'=>['Integer','Verbleibende Weichwassermenge (geschätzt)'],
        'SaltPerM3'=>['Float','Salzverbrauch pro Kubikmeter (geschätzt)'],
        'FrequentRegen'=>['Boolean','Ungewöhnlich kurzer Regenerationsabstand'],
        'NightWater'=>['Integer','Wasser letzte Nacht (0 bis 5 Uhr)'],
        'NightMedian'=>['Float','Nächtlicher Wasserverbrauch (Median der Vornächte)'],
        'HighNightWater'=>['Boolean','Ungewöhnlich hoher Nachtverbrauch'],
        'WaterMeter'=>['Integer','Wasserzähler fortlaufend'],
        'WaterToday'=>['Integer','Wasser heute'],
        'WaterYesterday'=>['Integer','Wasser gestern'],
        'WaterWeek'=>['Integer','Wasser letzte sieben abgeschlossene Tage'],
        'DailyMean'=>['Float','Tagesmittel Wasser (bis 30 Tage)'],
        'Regenerating'=>['Boolean','Regeneration im letzten Intervall'],
        'CyclesToday'=>['Integer','Regenerationen heute'],
        'PowerCutsToday'=>['Integer','Stromunterbrechungen heute'],
        'LastRegenAt'=>['Integer','Letzte Regeneration (Beginn geschätzt)'],
        'LastCycleSalt'=>['Float','Salzabnahme letzte Regeneration'],
        'CycleAverage'=>['Float','Mittlerer Wasserverbrauch zwischen Regenerationen'],
        'CycleWindow'=>['Integer','Regenerationsstarts im Zeitfenster'],
        'Weeks'=>['Integer','Reichweite in Wochen geschätzt'],
        'RefillAt'=>['Integer','Voraussichtliches Nachfülldatum'],
        'QuarterPhase'=>['Integer','Schreibzeit innerhalb der Viertelstunde geschätzt'],
        'DayRollover'=>['String','Tageswechsel der Perla geschätzt'],
        'SampleCount'=>['Integer','Viertelstunden im Zeitfenster'],
        'PeriodStatus'=>['String','Viertelstundenstatus'],
        'QuarterRegen'=>['Integer','Regenerationsbit letzte Viertelstunde'],
        'QuarterWater'=>['Integer','Wasser letzte Viertelstunde'],
        'ObservedWater'=>['Integer','Wasser im Beobachtungszeitraum'],
        'ObservedCycles'=>['Integer','Regenerationsstarts im Beobachtungszeitraum'],
        'CycleQuarter'=>['Integer','Letzter Regenerationsstart (Viertelstundenindex)'],
        'WaterSinceCycle'=>['Integer','Wasser seit Regenerationsbeginn']
    ];

    private const STANDARD = [
        'Salt','Level','Days','Alarm','Low','Short','Offline','Updated',
        'WaterToday','LastRegenAt','NextRegenAt','RemainingSoftWater'
    ];

    private ?array $selection=null;
    private ?array $internal=null;

    private function selected(): array
    {
        return $this->selection ??= json_decode($this->ReadAttributeString('Selected'),true)
            ?? array_fill_keys(array_keys(self::FIELDS+self::PI_FIELDS),true);
    }

    private function internalValues(): array
    {
        return $this->internal ??= json_decode($this->ReadAttributeString('InternalValues'),true) ?? [];
    }

    private function reading(string $id): mixed
    {
        if (isset($this->selected()[$id])) return $this->GetValue($id);
        return $this->internalValues()[$id] ?? self::emptyValue($id,(self::FIELDS+self::PI_FIELDS)[$id][0]);
    }

    private function record(string $id,mixed $value): void
    {
        if (isset($this->selected()[$id])) {
            $this->SetValue($id,$value);
        } else {
            $this->internalValues();
            $this->internal[$id]=$value;
        }
    }

    private function choices(): array
    {
        $stored=json_decode($this->ReadPropertyString('Variables'),true) ?? [];
        $enabled=array_fill_keys(self::STANDARD,true);
        // Beim ersten Update laufende Aufzeichnungen erhalten.
        if (!$stored) {
            $previous=json_decode($this->ReadAttributeString('Selected'),true);
            if ($previous!==null) return $previous;
            foreach (self::FIELDS+self::PI_FIELDS as $id=>$_) {
                if (@IPS_GetObjectIDByIdent($id,$this->InstanceID)!==false) $enabled[$id]=true;
            }
        }
        foreach ($stored as $row) {
            $id=$row['Ident'] ?? '';
            if (!isset(self::FIELDS[$id]) && !isset(self::PI_FIELDS[$id])) continue;
            if (!empty($row['Active'])) $enabled[$id]=true;
            else unset($enabled[$id]);
        }
        return $enabled;
    }

    private function rowsFor(array $enabled): array
    {
        $rows=[];
        foreach (self::FIELDS+self::PI_FIELDS as $id=>[$type,$label]) {
            $rows[]=['Ident'=>$id,'Active'=>isset($enabled[$id]),'Label'=>$label,
                'Source'=>isset(self::PI_FIELDS[$id]) ? 'Nur Pi' : 'Beide'];
        }
        return $rows;
    }

    public function StandardVariables(): void
    {
        $this->UpdateFormField('Variables','values',json_encode($this->rowsFor(array_fill_keys(self::STANDARD,true)),JSON_THROW_ON_ERROR));
    }

    private function usePi(): bool { return $this->ReadPropertyInteger('Transport')===1; }
    private function fields(): array { return self::FIELDS+($this->usePi() ? self::PI_FIELDS : []); }

    // Einheit, Nachkommastellen und Rohwert für fehlende Messungen.
    private const UNITS = [
        'WaterMeter'=>['l',0,-1], 'WaterToday'=>['l',0,-1], 'WaterYesterday'=>['l',0,-1],
        'RemainingSoftWater'=>['l',0,-1], 'SaltPerM3'=>['kg/m³',3,-1],
        'NightWater'=>['l',0,-1], 'NightMedian'=>['l',1,-1],
        'WaterWeek'=>['l',0,-1], 'DailyMean'=>['l',1,-1], 'CyclesToday'=>['',0,-1],
        'PowerCutsToday'=>['',0,-1], 'LastCycleSalt'=>['kg',3,-1], 'CycleAverage'=>['l',1,-1],
        'CycleWindow'=>['',0,-1], 'Weeks'=>['Wochen',0,-1], 'QuarterPhase'=>['min',0,-1],
        'SampleCount'=>['',0,-1],
        'QuarterRegen'=>['',0,-1], 'QuarterWater'=>['l',0,-1],
        'ObservedWater'=>['l',0,-1], 'ObservedCycles'=>['',0,-1],
        'CycleQuarter'=>['',0,-1], 'WaterSinceCycle'=>['l',0,-1],
        'Salt'=>['kg',3,-1],
        'Level'=>['%',1,-1],
        'Capacity'=>['kg',0,-1],
        'Dose'=>['kg',3,-1],
        'Days'=>['Tage',0,-1],
        'RSSI'=>['dBm',0,0],
        'Local'=>['kg',3,-1],
        'Annual'=>['kg',3,-1],
        'MinSalt'=>['kg',3,-1], 'LastRise'=>['kg',3,-1],
        'LastDrop'=>['kg',3,-1], 'RawSalt'=>['',0,-1],
    ];

    private static function presentation(string $id,bool $known=true): array
    {
        if (in_array($id,['Updated','RefillAt','LastRegenAt','NextRegenAt'],true)) {
            if (!$known) return [
                'PRESENTATION'=>VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                'INTERVALS_ACTIVE'=>true,
                'INTERVALS'=>json_encode([['IntervalMinValue'=>0,'IntervalMaxValue'=>0,
                    'ConstantActive'=>true,'ConstantValue'=>'–','ConversionFactor'=>1]])
            ];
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
        $this->RegisterPropertyString('Variables','[]');
        $this->RegisterAttributeString('Selected','null');
        $this->RegisterAttributeString('InternalValues','{}');
        $this->RegisterPropertyInteger('Transport',0);
        $this->RegisterPropertyString('PiHost','');
        $this->RegisterPropertyString('PiToken','');
        $this->RegisterAttributeInteger('LastTransport',0);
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
        $this->internal=null;
        $this->internalValues();
        $this->selection=$this->choices();
        $this->WriteAttributeString('Selected',json_encode($this->selection,JSON_THROW_ON_ERROR));
        $pos=0;
        foreach ($this->fields() as $id=>[$type,$name]) {
            ++$pos;
            $new=@IPS_GetObjectIDByIdent($id,$this->InstanceID)===false;
            if (!isset($this->selection[$id])) {
                if (!$new && !isset($this->internal[$id])) $this->internal[$id]=$this->GetValue($id);
                continue;
            }
            $this->{'RegisterVariable'.$type}($id,$name,self::presentation($id),$pos);
            if (isset($this->internal[$id]) || $new) {
                $this->record($id,$this->internal[$id] ?? self::emptyValue($id,$type));
                unset($this->internal[$id]);
            }
            $variable=$this->GetIDForIdent($id);
            // Nur frühere Standardnamen anpassen. Eigene Namen bleiben erhalten.
            $unit=$id==='Years' ? 'kg' : (self::UNITS[$id][0] ?? '');
            if (($unit!=='' && IPS_GetName($variable)===$name.' ('.$unit.')') ||
                ($id==='CycleSalt' && IPS_GetName($variable)==='Salzvergleich bei erkannter Regeneration')) {
                IPS_SetName($variable,$name);
            }
        }
        if ($this->ReadAttributeInteger('LastTransport')!==$this->ReadPropertyInteger('Transport')) {
            foreach (self::PI_FIELDS as $id=>[$type]) {
                if ($id==='WaterMeter') continue;
                if ($this->usePi() || @IPS_GetObjectIDByIdent($id,$this->InstanceID)!==false) {
                    $this->record($id,self::emptyValue($id,$type));
                }
            }
            $this->WriteAttributeInteger('LastTransport',$this->ReadPropertyInteger('Transport'));
            $this->record('Status','Übertragungsweg gewechselt · Abruf ausstehend');
            $this->record('Offline',true);
        }
        $addr = $this->address();
        if ($this->ReadAttributeString('Device')!==$addr || !$this->reading('Updated')) {
            if ($this->ReadAttributeString('Device')!==$addr) {
                $saved=json_decode($this->ReadAttributeString('Saved'),true);
                $saved[$this->ReadAttributeString('Device')]=$this->ReadAttributeString('Ledger');
                $this->WriteAttributeString('Saved',json_encode($saved));
                $this->WriteAttributeString('Ledger',$saved[$addr] ?? '{}');
                $this->WriteAttributeString('Device',$addr);
            }
            foreach ($this->fields() as $id=>[$type]) {
                $this->record($id,self::emptyValue($id,$type));
            }
            foreach (['Updated','RSSI'] as $id) $this->record($id,0);
            $this->record('Offline',true);
            $this->record('Status','Noch keine Messung');
        }
        if (!$this->reading('Updated')) $this->dateView('Updated',false);
        if ($this->usePi()) {
            foreach (['RefillAt','LastRegenAt','NextRegenAt'] as $id) $this->dateView($id,$this->reading($id)>0);
        }
        $ready=$addr!=='' && ($this->usePi()
            ? trim($this->ReadPropertyString('PiHost'))!=='' && trim($this->ReadPropertyString('PiToken'))!==''
            : $this->ReadPropertyInteger('Shelly') || $this->ReadPropertyString('Host')!=='');
        if ($this->reading('Updated')>0 && $this->ledger()) {
            $a=$this->migrateBalance($this->ledger(),$this->reading('Firmware'),$this->reading('Capacity'));
            $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
            $this->balance($a);
        }
        $this->SetStatus($ready ? 102 : 104);
        $this->SetTimerInterval('Poll',$ready && $this->interval() ? 5000 : 0);
        $this->publish();
    }

    private static function emptyValue(string $id,string $type): mixed
    {
        if (in_array($id,['NextRegenAt','LastRegenAt','RefillAt','WaterMeter','Updated','RSSI'],true)) return 0;
        return match($type){'String'=>'','Boolean'=>false,'Float'=>-1.0,default=>-1};
    }

    private function setDate(string $id,int $stamp): void
    {
        if (($this->reading($id)>0)!==($stamp>0)) $this->dateView($id,$stamp>0);
        $this->record($id,$stamp);
    }

    private function dateView(string $id,bool $known): void
    {
        if (!isset($this->selected()[$id])) return;
        $fields=$this->fields();
        $position=array_search($id,array_keys($fields),true)+1;
        $this->RegisterVariableInteger($id,$fields[$id][1],self::presentation($id,$known),$position);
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
        $address=$this->ReadPropertyString('Address');
        $host=trim($this->ReadPropertyString('Host'));
        $gateways=$this->gateways($id ? [$id=>$this->host($id)] : []);
        $devices=$this->devices([],$address);
        $pi=$this->usePi();
        $items=[
            ['type'=>'Select','name'=>'Transport','caption'=>'Bluetooth-Verbindung','width'=>'260px',
                'options'=>[['caption'=>'Shelly','value'=>0],['caption'=>'Raspberry Pi','value'=>1]],
                'onChange'=>'BWTP_ChangeTransport($id, $Transport);'],
            ['type'=>'ValidationTextBox','name'=>'PiHost','visible'=>$pi,'caption'=>'Pi-Hostname oder IPv4','width'=>'300px'],
            ['type'=>'PasswordTextBox','name'=>'PiToken','visible'=>$pi,'caption'=>'Pi-Zugangsschlüssel','width'=>'300px'],
            ['type'=>'Button','name'=>'PiScan','visible'=>$pi,'caption'=>'AQA über Pi suchen','onClick'=>'BWTP_FindPi($id, $PiHost, $PiToken, $Address);'],
            ['type'=>'Button','name'=>'Discover','visible'=>!$pi,'caption'=>'Geräte suchen','onClick'=>'BWTP_Discover($id, $Shelly, $Host, $Address);'],
            ['type'=>'Label','name'=>'GatewayName','visible'=>!$pi,'caption'=>$host!=='' ? 'Shelly (manuell) · '.$host : 'Shelly · '.($gateways[1]['caption'] ?? 'Noch nicht gewählt')],
            ['type'=>'Select','name'=>'Shelly','caption'=>'Shelly','width'=>'320px','visible'=>false,'options'=>$gateways,
                'onChange'=>'if ($Shelly > 0) BWTP_ChooseShelly($id, $Shelly, $Host, $Address);'],
            ['type'=>'Label','name'=>'DeviceName','caption'=>'AQA · '.($devices[1]['caption'] ?? 'Noch nicht gewählt')],
            ['type'=>'Select','name'=>'Address','caption'=>'AQA-Gerät','width'=>'400px','visible'=>false,'options'=>$devices],
            ['type'=>'Label','name'=>'Result','caption'=>$this->reading('Status')],
            ['type'=>'ExpansionPanel','name'=>'ShellyAdvanced','visible'=>!$pi,'caption'=>'Manuelle Shelly-Adresse','expanded'=>false,'items'=>[
                ['type'=>'ValidationTextBox','name'=>'Host','caption'=>'Hostname oder IPv4 (leer für automatische Suche)'],
            ]],
            ['type'=>'NumberSpinner','name'=>'Minutes','caption'=>'Minuten (0 = manuell)','minimum'=>0,'maximum'=>1440],
            ['type'=>'NumberSpinner','name'=>'MinPercent','caption'=>'Salzwarnung ab (%)','minimum'=>0,'maximum'=>100],
            ['type'=>'NumberSpinner','name'=>'MinDays','caption'=>'Reichweitenwarnung ab (Tage)','minimum'=>0],
            ['type'=>'CheckBox','name'=>'Manage','caption'=>'Lokale Salzverwaltung aktivieren'],
            ['type'=>'ExpansionPanel','caption'=>'Variablen','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Abgewählte Variablen bleiben bestehen und erhalten keine neuen Werte.'],
                ['type'=>'Button','caption'=>'Standardauswahl','onClick'=>'BWTP_StandardVariables($id);'],
                ['type'=>'List','name'=>'Variables','rowCount'=>12,'add'=>false,'delete'=>false,
                    'loadValuesFromConfiguration'=>false,'values'=>$this->rowsFor($this->selected()),
                    'columns'=>[
                        ['name'=>'Ident','caption'=>'Ident','width'=>'100px','visible'=>false,'save'=>true],
                        ['name'=>'Active','caption'=>'Aktiv','width'=>'80px','edit'=>['type'=>'CheckBox'],'save'=>true],
                        ['name'=>'Label','caption'=>'Variable','width'=>'auto','quickFilter'=>true],
                        ['name'=>'Source','caption'=>'Verbindung','width'=>'105px','quickFilter'=>true]
                    ]]
            ]]
        ];
        $actions=[['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'BWTP_UpdateNow($id);']];
        return json_encode(['elements'=>$items,'actions'=>$actions],JSON_THROW_ON_ERROR);
    }

    public function ChangeTransport(int $transport): void
    {
        foreach (['PiHost','PiToken','PiScan'] as $name) $this->UpdateFormField($name,'visible',$transport===1);
        foreach (['Discover','GatewayName','ShellyAdvanced'] as $name) {
            $this->UpdateFormField($name,'visible',$transport===0);
        }
        $this->UpdateFormField('Shelly','visible',false);
        $this->UpdateFormField('Result','caption',$transport===(int)$this->usePi() ? $this->reading('Status') : 'Änderung noch nicht übernommen.');
    }

    public function FindPi(string $host,string $token,string $address): void
    {
        try {
            $this->UpdateFormField('PiScan','enabled',false);
            $found=(new PerlaPi($host,$token))->scan();
            $this->showDevices($found,$address);
            $msg=count($found)===1 ? 'Perla gefunden. Bitte übernehmen.' : 'AQA auswählen und übernehmen.';
        } catch (Throwable $e) {
            $msg=$e->getMessage();
        } finally {
            $this->UpdateFormField('PiScan','enabled',true);
        }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function UpdateNow(): void
    {
        $this->Refresh();
        $this->UpdateFormField('Result','caption',$this->reading('Status'));
    }

    public function Discover(int $selected,string $host,string $address): void
    {
        $lock='BWTPDiscover'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,0)) return;
        $this->UpdateFormField('Discover','enabled',false);
        try {
            if (trim($host)!=='') {
                $this->UpdateFormField('GatewayName','caption','Shelly (manuell) · '.trim($host));
                $this->UpdateFormField('GatewayName','visible',true);
                $this->UpdateFormField('Shelly','visible',false);
                $this->FindDevices($selected,$host,$address);
                return;
            }
            $this->UpdateFormField('Result','caption','Prüfe erreichbare Shellys …');
            $hosts=$this->candidates();
            $found=array_intersect($hosts,PerlaClient::reachable($hosts));
            if (!$found) {
                $this->UpdateFormField('Result','caption','Kein Shelly mit GATT erreichbar. Manuelle Shelly-Adresse prüfen.');
                return;
            }
            $options=$this->gateways($found);
            $single=count($found)===1;
            $id=$single ? array_key_first($found) : (isset($found[$selected]) ? $selected : 0);
            $this->UpdateFormField('Shelly','options',json_encode($options));
            $this->UpdateFormField('Shelly','value',$id);
            $this->UpdateFormField('Shelly','visible',!$single);
            $this->UpdateFormField('GatewayName','visible',$single);
            if (!$single && !$id) {
                $this->UpdateFormField('Result','caption','Shelly auswählen. Die AQA-Suche startet anschließend automatisch.');
                return;
            }
            if ($single) $this->UpdateFormField('GatewayName','caption','Shelly · '.$options[1]['caption']);
            $this->FindDevices($id,'',$address);
        } catch (Throwable $e) {
            $this->UpdateFormField('Result','caption',$e->getMessage());
        } finally {
            IPS_SemaphoreLeave($lock);
            $this->UpdateFormField('Discover','enabled',true);
        }
    }

    public function ChooseShelly(int $selected,string $host,string $address): void
    {
        $lock='BWTPDiscover'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,0)) return;
        try {
            $this->FindDevices($selected,$host,$address);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function searchAqa(PerlaClient $client): array
    {
        $reason='Keine AQA in Reichweite';
        for ($attempt=1;$attempt<=3;$attempt++) {
            if ($attempt>1) {
                $this->UpdateFormField('Result','caption',"Suche AQA-Geräte · Versuch $attempt von 3 …");
                usleep(750000*$attempt);
            }
            try {
                $devices=$client->scan();
                if ($devices) return $devices;
                $reason='Keine AQA in Reichweite';
            } catch (RuntimeException $e) {
                $reason=$e->getMessage();
                if ($reason==='WebSocket abgelehnt') throw $e;
            }
            $this->SendDebug('AQA-Suche',"Versuch $attempt – $reason",0);
        }
        throw new RuntimeException($reason.' (3 Versuche). Bluetooth-Verbindung der App und Reichweite prüfen.');
    }

    private function showDevices(array $found,string $address): string
    {
        uasort($found,fn($a,$b)=>$b['rssi']<=>$a['rssi']);
        $options=$this->devices($found,$address);
        $single=count($found)===1;
        $addr=$single ? array_key_first($found) : (isset($found[strtolower($address)]) ? strtolower($address) : '');
        $this->UpdateFormField('Address','options',json_encode($options));
        $this->UpdateFormField('Address','value',$addr);
        $this->UpdateFormField('Address','visible',!$single);
        $this->UpdateFormField('DeviceName','visible',$single);
        if ($single) $this->UpdateFormField('DeviceName','caption','AQA · '.$options[1]['caption']);
        return $addr;
    }

    public function FindDevices(int $selected,string $host,string $address): void
    {
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,5000)) {
            $this->UpdateFormField('Result','caption','Abfrage läuft. Bitte gleich erneut suchen.');
            return;
        }
        try {
            $target=trim($host) ?: $this->host($selected);
            if (!$target) throw new RuntimeException('Bitte zuerst einen Shelly auswählen');
            $this->UpdateFormField('Result','caption','Suche AQA-Geräte …');
            $client=new PerlaClient($target);
            if (trim($host)!=='') $client->check();
            $found=$this->searchAqa($client);
            $addr=$this->showDevices($found,$address);
            if (count($found)===1) {
                $msg=$addr===$this->address() && $selected===$this->ReadPropertyInteger('Shelly') && $host===$this->ReadPropertyString('Host')
                    ? 'Gespeicherte Geräte gefunden.' : 'Geräte gefunden. Bitte übernehmen.';
            } else {
                $msg='AQA-Gerät auswählen und übernehmen.';
            }
        } catch (Throwable $e) {
            $msg=$e->getMessage();
        } finally {
            IPS_SemaphoreLeave($key);
        }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Check(): void
    {
        if ($this->usePi()) { $this->Scan(); return; }
        try { $msg=$this->client()->check().' · GATT verfügbar'; }
        catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Scan(): void
    {
        if ($this->usePi()) {
            $this->FindPi($this->ReadPropertyString('PiHost'),$this->ReadPropertyString('PiToken'),$this->address());
            return;
        }
        $this->FindDevices($this->ReadPropertyInteger('Shelly'),$this->ReadPropertyString('Host'),$this->address());
    }

    private function ledger(): array
    {
        return json_decode($this->ReadAttributeString('Ledger'),true,512,JSON_THROW_ON_ERROR);
    }

    // Bei der Casa 22L entsprechen die 30 Eingabestufen je 1,75 kg.
    // Ein Sprung auf eine solche Stufe ist kein belastbarer Verbrauchsnachweis.
    private static function levelSetting(int $raw, string $firmware, int $capacity): bool
    {
        return $firmware==='2.21' && $capacity===52 && $raw>0 && $raw<=210000 && $raw%7000===0;
    }

    private function migrateBalance(array $a,string $firmware,int $capacity): array
    {
        if (!$a || isset($a['balanceVersion']) || !$capacity || $firmware==='') return $a;
        foreach ($a['changes'] ?? [] as $index=>$change) {
            $drop=round(-($change['delta'] ?? 0),4);
            if ($drop<=0 || !isset($change['to'],$change['raw']) ||
                !self::levelSetting($change['raw'],$firmware,$capacity)) continue;
            $year=date('Y',$change['to']);
            if (($a['years'][$year] ?? 0)<$drop || round($a['used'] ?? 0,4)<$drop) continue;
            $a['changes'][$index]['correction']=true;
            $a['years'][$year]=round($a['years'][$year]-$drop,4);
            $a['used']=round($a['used']-$drop,4);
            // Eine spätere explizite lokale Buchung hat Vorrang.
            $lastBooking=!empty($a['log']) ? end($a['log']) : false;
            if (!$lastBooking || strtotime($lastBooking['date'])<$change['to']) {
                $a['local']=min($capacity,round($a['local']+$drop,4));
            }
        }
        unset($a['daily'],$a['comparison'],$a['cycles'],$a['lastDrop']);
        foreach ($a['changes'] ?? [] as $change) {
            if (($change['delta'] ?? 0)<0 && empty($change['correction'])) $a['lastDrop']=-$change['delta'];
        }
        // Ein veränderter Tageszähler ohne Salzabnahme belegt keinen Zyklus.
        $a['changes']=array_values(array_filter($a['changes'] ?? [],
            static fn(array $row): bool=>!isset($row['delta']) || $row['delta']!=0));
        foreach ($a['changes'] as $key=>$row) {
            unset($a['changes'][$key]['regenerations'],$a['changes'][$key]['cycle']);
        }
        $a['balanceVersion']=2;
        return $a;
    }

    private function account(array $v,?array $quarters=null): void
    {
        $a=$this->migrateBalance($this->ledger(),$v['Firmware'],$v['Capacity']);
        $a+=['balanceVersion'=>2,'start'=>time(),'used'=>0.0,'years'=>[],'local'=>$v['Salt'],'last'=>$v['Salt'],'log'=>[]];
        $now=time();
        if ($quarters!==null) $a['pi']=$quarters;
        $correction=self::levelSetting($v['RawSalt'],$v['Firmware'],$v['Capacity']);
        if (($a['raw'] ?? null)!==$v['RawSalt']) {
            $change=['to'=>$now,'raw'=>$v['RawSalt'],'kg'=>$v['Salt']];
            if (isset($a['sample'])) {
                $change+=['from'=>$a['sample'],'before'=>$a['last'],'delta'=>round($v['Salt']-$a['last'],5)];
            }
            if (($change['delta'] ?? 0)<0 && $correction) $change['correction']=true;
            elseif (($change['delta'] ?? 0)<0) $a['lastDrop']=-$change['delta'];
            // Nur direkt aufeinanderfolgende Messungen mit unveränderter Dosis vergleichen.
            $dose=(int)round($v['Dose']*1000);
            $diff=($a['raw'] ?? $v['RawSalt'])-$v['RawSalt'];
            $gap=$now-($a['sample'] ?? $now);
            if ($quarters===null && !$correction && $v['RawSalt']>0 && $dose>0 && ($a['dose'] ?? null)===$dose &&
                ($a['firmware'] ?? '')===$v['Firmware'] && $gap>=0 && $gap<=1800 &&
                ($diff===$dose || (str_starts_with($v['Firmware'],'2.') && $diff===4*$dose))) {
                $change['possibleCycle']=true;
                $a['hint']=sprintf('Mögliche Regeneration · %s bis %s · Rohwert %d → %d',
                    date('d.m.Y H:i',$a['sample']),date('d.m.Y H:i',$now),$a['raw'],$v['RawSalt']);
            }
            if (($change['delta'] ?? 0)>0) {
                $a['lastRise']=$change['delta'];
                $change['possibleRefill']=true;
            }
            $a['changes'][]=$change;
            $a['changes']=array_slice($a['changes'],-100);
            $a['raw']=$v['RawSalt'];
        }
        $a['minSalt']=min($v['Salt'],$a['minSalt'] ?? $v['Salt']);
        $a['sample']=$now;
        $a['dose']=(int)round($v['Dose']*1000);
        $a['firmware']=$v['Firmware'];
        $drop=round($a['last']-$v['Salt'],4);
        $year=date('Y');
        $a['years'][$year] ??= 0.0;
        if ($drop>0 && !$correction) {
            $a['used']=round($a['used']+$drop,4);
            $a['years'][$year]=round($a['years'][$year]+$drop,4);
            $a['local']=max(0,$a['local']-$drop);
        }
        $a['last']=$v['Salt'];
        $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
        $this->balance($a);
    }

    private function balance(array $a): void
    {
        $hint=$this->usePi() ? ($a['pi']['summary'] ?? 'Noch kein E1-Vergleich') :
            ($a['hint'] ?? 'Kein Hinweis aus dem Salzverlauf');
        $this->record('CycleSalt',$hint);
        $this->record('MinSalt',(float)($a['minSalt'] ?? -1));
        $this->record('LastRise',(float)($a['lastRise'] ?? -1));
        $this->record('LastDrop',(float)($a['lastDrop'] ?? -1));
        $event='Noch keine Änderung beobachtet';
        foreach (array_reverse($a['changes'] ?? []) as $row) {
            if (empty($row['delta'])) continue;
            $action=$row['delta']>0 ? 'Nachfüllung oder Korrektur' : (!empty($row['correction']) ? 'Korrektur' : 'Abnahme');
            $event=sprintf('%s · %s · %+.3f kg',date('d.m.Y H:i',$row['to']),$action,$row['delta']);
            break;
        }
        $this->record('SaltEvent',$event);
        $this->record('SaltChanges',json_encode($a['changes'] ?? [],JSON_THROW_ON_ERROR));
        $this->record('Annual',(float)($a['years'][date('Y')] ?? 0));
        $this->record('Years',json_encode($a['years'],JSON_THROW_ON_ERROR));
        $local=$this->ReadPropertyBoolean('Manage');
        $kg=$local ? $a['local'] : $a['last'];
        $days=$kg<=0 ? 0 : -1;
        if ($this->usePi()) {
            $pi=$a['pi'] ?? [];
            $forecast=PerlaStatistics::forecast($pi,(float)$kg,(float)$this->reading('Dose'),time());
            [$days,$end]=$forecast;
            if (!empty($pi['more'])) $forecast[2]=null;
            $this->record('Weeks',$days<0 ? -1 : intdiv($days,7));
            $this->setDate('RefillAt',$end);
            if ($pi && (($pi['prediction'] ?? null)!==$end || ($pi['predictionKey'] ?? null)!==($forecast[2] ?? null))) {
                $a['pi']['prediction']=$end;
                $a['pi']['predictionKey']=$forecast[2] ?? null;
                $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
            }
        } elseif ($a['used']>0 && time()-$a['start']>=86400) {
            $days=(int)floor($kg*(time()-$a['start'])/86400/$a['used']);
        }
        $this->record('Days',$days);
        $this->record('Short',$days>=0 && $days<=$this->ReadPropertyInteger('MinDays'));
        $this->record('Low',$kg*100<=$this->reading('Capacity')*$this->ReadPropertyInteger('MinPercent'));
        $this->record('Local',$local ? (float)$a['local'] : -1.0);
        $this->record('History',json_encode($a['log'],JSON_UNESCAPED_UNICODE));
    }

    public function Refresh(): void
    {
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,0)) return;
        $pi=$this->usePi();
        $gateway=$pi ? 'BWTP.Pi.'.strtolower(trim($this->ReadPropertyString('PiHost'))) : 'BWTP.GATT.'.strtolower(trim($this->ReadPropertyString('Host')) ?: (string)$this->ReadPropertyInteger('Shelly'));
        if (!IPS_SemaphoreEnter($gateway,0)) {
            IPS_SemaphoreLeave($key);
            $this->UpdateFormField('Result','caption',($pi ? 'Pi' : 'Shelly').' belegt. Bitte kurz warten.');
            if ($this->interval()) $this->SetTimerInterval('Poll',20000+random_int(0,10000));
            return;
        }
        try {
            $addr=$this->address();
            $quarters=null;
            if ($pi) {
                $bridge=new PerlaPi($this->ReadPropertyString('PiHost'),$this->ReadPropertyString('PiToken'));
                [$v,$quarters]=$bridge->read($addr,$this->ledger()['pi'] ?? []);
            } else {
                $c=$this->client();
                try { $r=$c->scan($addr); if (isset($r[$addr])) $this->record('RSSI',$r[$addr]['rssi']); }
                catch (Throwable $e) { $this->SendDebug('Scan',$e->getMessage(),0); }
                $v=$c->read($addr);
            }
            if ($addr!==$this->address() || $pi!==$this->usePi()) throw new RuntimeException('Gerät gewechselt');
            foreach ($v as $id=>$value) {
                if ($id==='LastRegenAt' || $id==='NextRegenAt') $this->setDate($id,$value);
                else $this->record($id,$value);
            }
            if ($pi) $this->SendDebug('E3',$quarters['debug'] ?? '',0);
            $this->account($v,$quarters);
            if (!$this->reading('Updated')) $this->dateView('Updated',true);
            $this->record('Updated',time());
            $this->record('Offline',false);
            $this->record('Status',($pi ? 'Raspberry Pi' : 'Shelly').' · Abfrage erfolgreich · BLE getrennt'.
                ($pi ? ' · '.$v['PeriodStatus'] : ''));
            $this->WriteAttributeInteger('Failures',0);
            $next=$this->interval();
            if ($next && !empty($quarters['more'])) $next=5000;
            $this->SetTimerInterval('Poll',$next);
        } catch (Throwable $e) {
            $this->record('Offline',true);
            $this->record('Status',$e->getMessage());
            $n=min(3,$this->ReadAttributeInteger('Failures')+1);
            $this->WriteAttributeInteger('Failures',$n);
            $this->SetTimerInterval('Poll',min($this->interval(),[0,60000,180000,900000][$n]));
        } finally {
            IPS_SemaphoreLeave($gateway);
            IPS_SemaphoreLeave($key);
            $this->publish();
            $this->UpdateFormField('Result','caption',$this->reading('Status'));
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
            $max=$this->reading('Capacity');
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
        foreach ($this->fields() as $id=>$_) $data[$id]=$this->reading($id);
        $data['Pi']=$this->usePi();
        $data['Manage']=$this->ReadPropertyBoolean('Manage');
        return json_encode($data,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function publish(): void
    {
        if ($this->internal!==null) {
            $this->WriteAttributeString('InternalValues',json_encode($this->internal,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
        }
        $this->UpdateVisualizationValue($this->payload());
    }

    public function GetVisualizationTile(): string
    {
        return str_replace('/*INITIAL*/[]',$this->payload(),file_get_contents(__DIR__.'/module.html'));
    }
}
