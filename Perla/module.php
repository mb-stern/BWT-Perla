<?php
declare(strict_types=1);
require_once __DIR__.'/Client.php';
require_once __DIR__.'/Archive.php';

class BWTPerla extends IPSModuleStrict
{
    private const PREVIOUS_NAMES = [
        'Regenerationen aktueller Gerätetag'=>'Regenerationen im undatierten Eintrag',
        'Stromausfallkennzeichen aktueller Gerätetag'=>'Stromausfall im undatierten Eintrag',
        'Stand der Gerätehistorie'=>'Stand der importierten Historie',
        'Regenerationen in der Historie'=>'Regenerationen im Importzeitraum',
        'Letzter Regenerationstag geschätzt'=>'Letzte Regeneration im Importzeitraum',
        'Regenerationen im gespeicherten Verlauf'=>'Regenerationen geschätzt seit Einrichtung',
        'Letzte Regeneration (Tag geschätzt)'=>'Letzte Regeneration erkannt',
        'Gerätetage mit Stromunterbrechung'=>'Stromunterbrechungen',
        'Wasser aktueller Gerätetag'=>'Wasser heute',
        'Wasser vorheriger Gerätetag'=>'Wasser gestern',
    ];
    private const FIELDS = [
        'Salt'=>['Float','Salzvorrat Gerät'], 'Level'=>['Float','Füllstand berechnet'],
        'RawSalt'=>['Integer','Salzrohwert'],
        'CycleSalt'=>['String','Salzvergleich bei erkannter Regeneration'],
        'SaltChanges'=>['String','Salzverlauf Gerät'],
        'MinSalt'=>['Float','Niedrigster beobachteter Salzvorrat'],
        'LastRise'=>['Float','Letzte Zunahme des Salzvorrats'],
        'LastDrop'=>['Float','Letzte Abnahme des Salzvorrats'],
        'Loaded'=>['Integer','Gespeicherte Gerätetage'], 'TotalWater'=>['Integer','Wasser im gespeicherten Verlauf'],
        'ArchiveStatus'=>['String','Archivimport'],
        'HistoryStatus'=>['String','Historienstatus'],
        'Entries'=>['Integer','Historieneinträge Gerät'], 'EntryOffset'=>['Integer','Historie Offset'],
        'EntryCycles'=>['Integer','Regenerationen aktueller Gerätetag'],
        'EntryCut'=>['Integer','Stromausfallkennzeichen aktueller Gerätetag'],
        'EntryCons'=>['Integer','Verbrauch im undatierten Eintrag (Rohwert)'],
        'HistoryAt'=>['Integer','Stand der Gerätehistorie'],
        'HistoryCycles'=>['Integer','Regenerationen in der Historie'],
        'HistoryLast'=>['Integer','Letzter Regenerationstag geschätzt'],
        'Capacity'=>['Integer','Maximale Kapazität'], 'Dose'=>['Float','Salz je Regeneration'],
        'Alarm'=>['Boolean','Salzalarm Gerät'], 'Low'=>['Boolean','Salzmangel berechnet'],
        'Days'=>['Integer','Reichweite geschätzt'], 'Short'=>['Boolean','Geringe Reichweite berechnet'],
        'Today'=>['Integer','Wasser aktueller Gerätetag'], 'Yesterday'=>['Integer','Wasser vorheriger Gerätetag'],
        'Week'=>['Integer','Wasser letzte sieben Tage'], 'Average'=>['Float','Tagesmittel'],
        'Cycles'=>['Integer','Regenerationen im gespeicherten Verlauf'],
        'LastCycle'=>['Integer','Letzte Regeneration (Tag geschätzt)'],
        'Cuts'=>['Integer','Gerätetage mit Stromunterbrechung'],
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
        'TotalWater'=>['l',0,-1], 'Loaded'=>['',0,-1],
        'Today'=>['l',0,-1],
        'Yesterday'=>['l',0,-1],
        'Week'=>['l',0,-1],
        'Average'=>['l',1,-1],
        'RSSI'=>['dBm',0,0],
        'Local'=>['kg',3,-1],
        'Annual'=>['kg',3,-1],
        'MinSalt'=>['kg',3,-1], 'LastRise'=>['kg',3,-1],
        'LastDrop'=>['kg',3,-1], 'RawSalt'=>['',0,-1], 'Entries'=>['',0,-1], 'EntryOffset'=>['',0,-1],
        'EntryCycles'=>['',0,-1], 'EntryCut'=>['',0,-1], 'EntryCons'=>['',0,-1],
        'HistoryCycles'=>['',0,-1], 'Cuts'=>['',0,-1],
    ];

    private static function presentation(string $id,bool $known=true): array
    {
        if (in_array($id,['LastCycle','Updated','HistoryLast','HistoryAt'],true)) {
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
        $this->RegisterPropertyInteger('Shelly',0);
        $this->RegisterPropertyString('Host','');
        $this->RegisterPropertyString('Address','');
        $this->RegisterPropertyInteger('Minutes',15);
        $this->RegisterPropertyBoolean('Manage',false);
        $this->RegisterPropertyInteger('MinPercent',20);
        $this->RegisterPropertyInteger('MinDays',14);
        $this->RegisterAttributeString('Names','{}');
        $this->RegisterAttributeString('ArchiveRequest','');
        $this->RegisterAttributeString('Pending','{}');
        $this->RegisterAttributeString('Backfill','');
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
        if (@IPS_GetObjectIDByIdent('DevicePercent',$this->InstanceID)!==false) {
            $this->UnregisterVariable('DevicePercent');
        }
        $pos=0;
        foreach (self::FIELDS as $id=>[$type,$name]) {
            $this->{'RegisterVariable'.$type}($id,$name,self::presentation($id),++$pos);
            $variable=$this->GetIDForIdent($id);
            // Nur frühere Standardnamen anpassen. Eigene Namen bleiben erhalten.
            $unit=$id==='Years' ? 'kg' : (self::UNITS[$id][0] ?? '');
            if ((isset(self::PREVIOUS_NAMES[$name]) && IPS_GetName($variable)===self::PREVIOUS_NAMES[$name]) ||
                ($unit!=='' && IPS_GetName($variable)===$name.' ('.$unit.')')) {
                IPS_SetName($variable,$name);
            }
        }
        if ($this->GetValue('HistoryStatus')==='') {
            $this->SetValue('MinSalt',-1.0);
            $this->SetValue('LastRise',-1.0);
            $this->SetValue('TotalWater',-1);
            $this->SetValue('Loaded',0);
        }
        if ($this->GetValue('SaltChanges')==='') {
            foreach (['RawSalt','Entries','EntryOffset','EntryCycles','EntryCut','EntryCons','HistoryCycles'] as $id) $this->SetValue($id,-1);
            $this->SetValue('LastDrop',-1.0);
        }
        $addr = $this->address();
        if ($this->ReadAttributeString('Device')!==$addr || !$this->GetValue('Updated')) {
            if ($this->ReadAttributeString('Device')!==$addr) {
                $this->WriteAttributeString('Backfill','');
                $this->WriteAttributeString('ArchiveRequest','');
                $saved=json_decode($this->ReadAttributeString('Saved'),true);
                $saved[$this->ReadAttributeString('Device')]=$this->ReadAttributeString('Ledger');
                $this->WriteAttributeString('Saved',json_encode($saved));
                $this->WriteAttributeString('Ledger',$saved[$addr] ?? '{}');
                $this->WriteAttributeString('Device',$addr);
            }
            foreach (self::FIELDS as $id=>[$type]) {
                $this->SetValue($id,match($type){'String'=>'','Boolean'=>false,'Float'=>-1.0,default=>-1});
            }
            foreach (['Updated','LastCycle','Cycles','RSSI','HistoryLast','HistoryAt'] as $id) $this->SetValue($id,0);
            $this->SetValue('Offline',true);
            $this->SetValue('Status','Noch keine Messung');
        }
        foreach (['LastCycle','Updated','HistoryLast','HistoryAt'] as $id) {
            if (!$this->GetValue($id)) $this->dateView($id,false);
        }
        $ready = $addr!=='' && ($this->ReadPropertyInteger('Shelly') || $this->ReadPropertyString('Host')!=='');
        if ($this->GetValue("Updated") > 0 && $this->ledger()) $this->balance($this->ledger());
        $this->SetStatus($ready ? 102 : 104);
        $this->SetTimerInterval('Poll',$ready && ($this->interval() || $this->loading()) ? 5000 : 0);
        $this->publish();
    }

    private function dateView(string $id,bool $known): void
    {
        $position=array_search($id,array_keys(self::FIELDS),true)+1;
        $this->RegisterVariableInteger($id,self::FIELDS[$id][1],self::presentation($id,$known),$position);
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
        $items=[
            ['type'=>'Label','caption'=>'Auf dem Shelly ist kein Skript nötig. Die Firmware muss BLE.Client (GATT) unterstützen.'],
            ['type'=>'Label','caption'=>'Eine Instanz pro AQA. Bei mehreren Treffern zuerst den Shelly und dann die AQA auswählen.'],
            ['type'=>'Button','name'=>'Discover','caption'=>'Geräte suchen','onClick'=>'BWTP_Discover($id, $Shelly, $Host, $Address);'],
            ['type'=>'Label','name'=>'GatewayName','caption'=>'Shelly · '.($host ?: ($gateways[1]['caption'] ?? 'Noch nicht gewählt'))],
            ['type'=>'Select','name'=>'Shelly','caption'=>'Shelly','width'=>'100%','visible'=>false,'options'=>$gateways,
                'onChange'=>'if ($Shelly > 0) BWTP_ChooseShelly($id, $Shelly, $Host, $Address);'],
            ['type'=>'Label','name'=>'DeviceName','caption'=>'AQA · '.($devices[1]['caption'] ?? 'Noch nicht gewählt')],
            ['type'=>'Select','name'=>'Address','caption'=>'AQA-Gerät','width'=>'100%','visible'=>false,'options'=>$devices],
            ['type'=>'Label','name'=>'Result','caption'=>$this->GetValue('Status')],
            ['type'=>'ExpansionPanel','caption'=>'Erweitert','expanded'=>$this->ReadPropertyString('Host')!=='','items'=>[
                ['type'=>'ValidationTextBox','name'=>'Host','caption'=>'Host oder IPv4 (hat Vorrang)'],
            ]],
            ['type'=>'NumberSpinner','name'=>'Minutes','caption'=>'Minuten (0 = manuell)','minimum'=>0,'maximum'=>1440],
            ['type'=>'NumberSpinner','name'=>'MinPercent','caption'=>'Salzwarnung ab (%)','minimum'=>0,'maximum'=>100],
            ['type'=>'NumberSpinner','name'=>'MinDays','caption'=>'Reichweitenwarnung ab (Tage)','minimum'=>0],
            ['type'=>'CheckBox','name'=>'Manage','caption'=>'Lokale Salzverwaltung aktivieren']
        ];
        $actions=[['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'BWTP_UpdateNow($id);']];
        $actions[]=['type'=>'Label','name'=>'Progress','caption'=>$this->GetValue('HistoryStatus') ?: 'Die letzten 14 Gerätetage werden automatisch geladen.'];
        $actions[]=['type'=>'Button','name'=>'ArchiveDays','enabled'=>!$this->loading() && $this->address()!=='',
            'caption'=>'Historie laden und archivieren',
            'confirm'=>'Wasser als Zähler mit Nullständen archivieren, Regenerationen und Stromausfallkennzeichen als Standard aufzeichnen? Fehlende Tage und Nullstände vor passenden importierten Wasserwerten werden ergänzt. Datum geschätzt. Vorhandene Werte bleiben erhalten.',
            'onClick'=>'BWTP_ArchiveHistory($id);'];
        $actions[]=['type'=>'Label','name'=>'ArchiveResult','caption'=>$this->GetValue('ArchiveStatus') ?: 'Ohne Bestätigung bleibt das Archiv unverändert.'];
        $actions[]=['type'=>'Button','name'=>'FetchOlder','enabled'=>$this->canFetchOlder(),'caption'=>'Ältere Historie nachladen','onClick'=>'BWTP_LoadHistory($id, true);'];
        $actions[]=['type'=>'Button','name'=>'PauseOlder','visible'=>$this->loading(),'caption'=>'Nachladen anhalten','onClick'=>'BWTP_LoadHistory($id, false);'];
        $actions[]=['type'=>'ExpansionPanel','name'=>'OptionalImport','visible'=>empty($this->ledger()['daily']),'caption'=>'Optionaler Viertelstunden-Import','items'=>[
            ['type'=>'Label','caption'=>'Nur Daten der angezeigten AQA aus Historie.html einfügen. Der Import ersetzt den bisherigen Zeitraum.'],
            ['type'=>'ValidationTextBox','name'=>'Snapshot','caption'=>'Historie (JSON)','width'=>'100%'],
            ['type'=>'Button','caption'=>'Historie übernehmen','onClick'=>'BWTP_ImportHistory($id, $Snapshot);']
        ]];
        return json_encode(['elements'=>$items,'actions'=>$actions],JSON_THROW_ON_ERROR);
    }

    public function UpdateNow(): void
    {
        $this->Refresh();
        $this->UpdateFormField('Result','caption',$this->GetValue('Status'));
    }

    public function Discover(int $selected,string $host,string $address): void
    {
        $lock='BWTPDiscover'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,0)) return;
        $this->UpdateFormField('Discover','enabled',false);
        try {
            if (trim($host)!=='') {
                $this->UpdateFormField('GatewayName','caption','Shelly · '.trim($host));
                $this->UpdateFormField('GatewayName','visible',true);
                $this->UpdateFormField('Shelly','visible',false);
                $this->FindDevices($selected,$host,$address);
                return;
            }
            $this->UpdateFormField('Result','caption','Prüfe erreichbare Shellys …');
            $hosts=$this->candidates();
            $found=array_intersect($hosts,PerlaClient::reachable($hosts));
            if (!$found) {
                $this->UpdateFormField('Result','caption','Kein Shelly mit GATT erreichbar. Host unter Erweitert prüfen.');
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
            uasort($found,fn($a,$b)=>$b['rssi']<=>$a['rssi']);
            $options=$this->devices($found,$address);
            $single=count($found)===1;
            $addr=$single ? array_key_first($found) : (isset($found[strtolower($address)]) ? strtolower($address) : '');
            $this->UpdateFormField('Address','options',json_encode($options));
            $this->UpdateFormField('Address','value',$addr);
            $this->UpdateFormField('Address','visible',!$single);
            $this->UpdateFormField('DeviceName','visible',$single);
            if ($single) {
                $this->UpdateFormField('DeviceName','caption','AQA · '.$options[1]['caption']);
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
        try { $msg=$this->client()->check().' · GATT verfügbar'; }
        catch (Throwable $e) { $msg=$e->getMessage(); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    public function Scan(): void
    {
        $this->FindDevices($this->ReadPropertyInteger('Shelly'),$this->ReadPropertyString('Host'),$this->address());
    }

    // Die letzten 810 Viertelstunden decken auch die Zeitumstellung ab.
    private static function totals(array $snapshot,int $now,array &$events=[]): array
    {
        $raw=base64_decode($snapshot['data'] ?? '',true);
        $at=$snapshot['at'] ?? 0;
        if (!is_string($raw) || strlen($raw)!==1620 || !is_int($at) || $at>$now+60 || $at<max(strtotime('today',$now),$now-3600)) {
            throw new InvalidArgumentException('Historie unvollständig oder nicht aus der letzten Stunde des heutigen Tages');
        }
        $end=intdiv($at,900)*900;
        $start=strtotime('today',$now);
        $yesterday=strtotime('-1 day',$start);
        $week=strtotime('-7 days',$start);
        $values=['Today'=>0,'Yesterday'=>0,'Week'=>0,'Cuts'=>0,'HistoryCycles'=>0,'HistoryLast'=>0];
        $prev=null;
        foreach (unpack('n*',$raw) as $i=>$word) {
            $t=$end-(811-$i)*900;
            if ($t>=$week) {
                if (($word&0x8000) || $prev===null || ($prev&0x8000)) throw new InvalidArgumentException('Lücke in der BWT-Historie');
                $litres=$word&1023;
                if ($t>=$start) $values['Today']+=$litres;
                else {
                    if ($t>=$yesterday) $values['Yesterday']+=$litres;
                    $values['Week']+=$litres;
                }
                $edges=$word & ~$prev;
                if ($edges&1024) ++$values['Cuts'];
                if ($edges&2048) {
                    $events[]=$t;
                    ++$values['HistoryCycles'];
                    $values['HistoryLast']=$t;
                }
            }
            $prev=$word;
        }
        if ($end<=$start) $values['Today']=-1;
        $values['Average']=$values['Week']<0 ? -1.0 : round($values['Week']/7,1);
        return $values;
    }

    public function ImportHistory(string $input): void
    {
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,0)) {
            $this->UpdateFormField('Result','caption','Abfrage läuft. Bitte erneut importieren.');
            return;
        }
        try {
            if (!empty($this->ledger()['daily'])) throw new RuntimeException('Automatische Gerätehistorie aktiv');
            $snapshot=json_decode(trim($input),true,8,JSON_THROW_ON_ERROR);
            $now=time();
            $events=[];
            $values=self::totals($snapshot,$now,$events);
            $age=$snapshot['at']-$this->GetValue('Updated');
            $index=$snapshot['index'] ?? -1;
            $diff=($index-$this->GetValue('QuarterIndex')+4320)%2880-1440;
            $names=json_decode($this->ReadAttributeString('Names'),true);
            $name=$names[$this->address()] ?? '';
            if (!$this->address() || !is_int($index) || $index<0 || $index>=2880 ||
                abs($age)>3600 || abs($diff-$age/900)>1.1 ||
                ($name!=='' && $name!=='BWT' && !empty($snapshot['name']) && $name!==$snapshot['name'])) {
                throw new InvalidArgumentException('Gerät oder Zeitindex abweichend. AQA prüfen und aktuell abfragen.');
            }
            if ($snapshot['at']<$this->GetValue('HistoryAt')) throw new InvalidArgumentException('Älter als letzter Import');
            $a=$this->ledger();
            if (isset($a['changes'])) {
                $a['changes']=self::matchCycles($a['changes'],$events,$snapshot['at']);
                $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
                $this->SetValue('SaltChanges',json_encode($a['changes']));
            }
            $this->SetValue('HistoryAt',$snapshot['at']);
            $this->dateView('HistoryAt',true);
            $this->dateView('HistoryLast',$values['HistoryLast']>0);
            foreach ($values as $id=>$value) $this->SetValue($id,$value);
            if ($values['HistoryLast']>$this->GetValue('LastCycle')) {
                $this->dateView('LastCycle',true);
                $this->SetValue('LastCycle',$values['HistoryLast']);
            }
            $this->publish();
            $msg='Historie übernommen · '.date('d.m.Y H:i',$snapshot['at']);
        } catch (Throwable $e) {
            $msg='Import fehlgeschlagen · '.$e->getMessage();
        } finally { IPS_SemaphoreLeave($key); }
        $this->UpdateFormField('Result','caption',$msg);
    }

    private static function matchCycles(array $changes,array $events,int $at): array
    {
        $used=[];
        foreach ($changes as $change) {
            if (isset($change['cycle'])) $used[$change['cycle']]=true;
        }
        foreach ($changes as &$change) {
            if (isset($change['cycle']) || ($change['delta'] ?? 0)>=0) continue;
            $from=$change['from'];
            $to=$change['to'];
            if ($from<strtotime('-7 days midnight',$at) || $to>intdiv($at,900)*900 || $to-$from>3600) continue;
            $matches=array_values(array_filter($events,fn($t)=>$t<$to && $t+900>$from));
            if (count($matches)===1 && !isset($used[$matches[0]])) {
                $change['cycle']=$matches[0];
                $used[$matches[0]]=true;
            }
        }
        return $changes;
    }

    private function canFetchOlder(): bool
    {
        $count=$this->GetValue('Entries');
        return $this->address()!=='' && !$this->loading() && ($count<=0 || $this->GetValue('Loaded')<$count);
    }

    private function showProgress(): void
    {
        $this->UpdateFormField('Progress','caption',$this->GetValue('HistoryStatus'));
        $this->UpdateFormField('ArchiveDays','enabled',!$this->loading() && $this->address()!=='');
        $this->UpdateFormField('ArchiveResult','caption',$this->GetValue('ArchiveStatus'));
        $this->UpdateFormField('FetchOlder','enabled',$this->canFetchOlder());
        $this->UpdateFormField('PauseOlder','visible',$this->loading());
        $this->UpdateFormField('OptionalImport','visible',empty($this->ledger()['daily']));
    }

    public function ArchiveHistory(): void
    {
        if (!$this->address() || $this->address()!==$this->ReadAttributeString('Device')) {
            $this->UpdateFormField('Result','caption','AQA zuerst auswählen und übernehmen.');
            return;
        }
        $this->WriteAttributeString('ArchiveRequest',$this->address());
        $this->SetValue('ArchiveStatus','Archivimport nach vollständigem Abruf vorgemerkt');
        $this->LoadHistory(true);
    }

    private function archiveDays(?array $daily): void
    {
        if ($this->ReadAttributeString('ArchiveRequest')!==$this->address() || !$this->address()) return;
        if ($daily!==null && $daily['more']) return;
        $this->WriteAttributeString('ArchiveRequest','');
        try {
            if ($daily===null) throw new RuntimeException('Keine kompatible Gerätehistorie');
            $ids=[];
            foreach (PerlaArchive::FIELDS as $ident) $ids[$ident]=$this->GetIDForIdent($ident);
            $msg=PerlaArchive::add($daily,$ids);
        } catch (Throwable $e) {
            $msg='Archivimport prüfen · '.$e->getMessage();
        }
        $this->SetValue('ArchiveStatus',$msg);
    }

    public function LoadHistory(bool $start): void
    {
        $address=$this->address();
        if ($address==='' || $address!==$this->ReadAttributeString('Device')) {
            $this->UpdateFormField('Result','caption','AQA zuerst auswählen und übernehmen.');
            return;
        }
        if (!$start && $this->ReadAttributeString('ArchiveRequest')!=='') {
            $this->WriteAttributeString('ArchiveRequest','');
            $this->SetValue('ArchiveStatus','Archivauftrag abgebrochen');
        }
        $this->WriteAttributeString('Backfill',$start ? $address : '');
        $this->SetTimerInterval('Poll',$start ? 1000 : $this->interval());
        $msg=$start ? 'Nachladen startet …' : 'Nachladen angehalten. Gespeicherte Tage bleiben erhalten.';
        $this->SetValue('HistoryStatus',$msg);
        $this->showProgress();
        $this->publish();
    }

    public function GetDailyHistory(): string
    {
        $d=$this->ledger()['daily'] ?? [];
        $export=[];
        foreach ($d['rows'] ?? [] as $age=>$row) {
            if ($row===null) continue;
            $export[]=['position'=>($d['head']-$age+PerlaDaily::SIZE)%PerlaDaily::SIZE,
                'estimatedDate'=>date('Y-m-d',strtotime('-'.$age.' days',$d['day'])),
                'Cons'=>$row[0],'NbReg'=>$row[1],'PwCut'=>$row[2]];
        }
        return json_encode($export,JSON_THROW_ON_ERROR);
    }

    private function loading(): bool
    {
        return $this->address()!=='' && $this->ReadAttributeString('Backfill')===$this->address();
    }

    private function dailyValues(array $d): void
    {
        $values=PerlaDaily::values($d);
        foreach (['HistoryAt','HistoryLast','LastCycle'] as $id) {
            if ((bool)$values[$id] !== (bool)$this->GetValue($id)) $this->dateView($id,$values[$id]>0);
        }
        foreach ($values as $id=>$value) $this->SetValue($id,$value);
        $msg=$values['Loaded'].' von '.$d['count'].' Gerätetagen · ';
        if ($this->loading() && $values['Loaded']===$d['count']) $this->WriteAttributeString('Backfill','');
        $msg.=$this->loading() ? 'Nachladen läuft' : ($values['Loaded']===$d['count'] ? 'vollständig' : 'aktuell');
        $this->SetValue('HistoryStatus',$msg);
    }

    private function ledger(): array
    {
        return json_decode($this->ReadAttributeString('Ledger'),true,512,JSON_THROW_ON_ERROR);
    }

    private function account(array $v,?array $daily=null): void
    {
        $a=$this->ledger();
        $now=time();
        $detected=$daily!==null ? PerlaDaily::detected($a['daily'] ?? [],$daily) : 0;
        if ($daily!==null) $a['daily']=$daily;
        $a+=['start'=>$now,'used'=>0.0,'years'=>[],'cycles'=>0,'local'=>$v['Salt'],'last'=>$v['Salt'],'log'=>[]];
        if ($detected || ($a['raw'] ?? null)!==$v['RawSalt']) {
            $change=['to'=>$now,'raw'=>$v['RawSalt'],'kg'=>$v['Salt']];
            if (isset($a['sample'])) {
                $change+=['from'=>$a['sample'],'before'=>$a['last'],'delta'=>round($v['Salt']-$a['last'],5)];
            }
            if ($detected && isset($a['raw'],$a['sample'])) {
                $change+=['regenerations'=>$detected,'previousRaw'=>$a['raw']];
                $a['comparison']=sprintf('%s · %d Reg. · Rohwert %d → %d · %+.3f kg',
                    date('d.m.Y H:i',$now),$detected,$a['raw'],$v['RawSalt'],$change['delta']);
            }
            if (($change['delta'] ?? 0)<0) {
                $a['lastDrop']=-$change['delta'];
                if ($v['Dose']>0 && abs($a['lastDrop']-$v['Dose'])<0.02) $change['doseMatch']=true;
            }
            $a['changes'][]=$change;
            $a['changes']=array_slice($a['changes'],-100);
            $a['raw']=$v['RawSalt'];
        }
        if (!isset($a['minSalt'])) {
            foreach ($a['changes'] as $r) {
                $a['minSalt']=min($a['minSalt'] ?? $r['kg'],$r['kg']);
                if (($r['delta'] ?? 0)>0) $a['lastRise']=$r['delta'];
            }
        }
        $a['minSalt']=min($v['Salt'],$a['minSalt']);
        if (($change['delta'] ?? 0)>0) $a['lastRise']=$change['delta'];
        $this->SetValue('CycleSalt',$a['comparison'] ?? 'Noch keine neue Regeneration beobachtet');
        $this->SetValue('MinSalt',(float)$a['minSalt']);
        $this->SetValue('LastRise',(float)($a['lastRise'] ?? -1));
        $this->SetValue('LastDrop',(float)($a['lastDrop'] ?? -1));
        $a['sample']=$now;
        $this->SetValue('SaltChanges',json_encode($a['changes'],JSON_THROW_ON_ERROR));
        $drop=round($a['last']-$v['Salt'],4);
        $year=date('Y');
        $a['years'][$year] ??= 0.0;
        if ($drop>0) {
            $a['used']+=$drop;
            $a['years'][$year]=round($a['years'][$year]+$drop,4);
            $a['local']=max(0,$a['local']-$drop);
            $n=$v['Dose']>0 ? round($drop/$v['Dose']) : 0;
            if ($daily===null && $n>=1 && abs($drop-$n*$v['Dose'])<0.02) {
                $a['cycles']+=(int)$n;
                if (!$this->GetValue('LastCycle')) $this->dateView('LastCycle',true);
                $this->SetValue('LastCycle',$now);
            }
        }
        $a['last']=$v['Salt'];
        $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
        $this->SetValue('Annual',(float)$a['years'][$year]);
        $this->SetValue('Years',json_encode($a['years']));
        if ($daily===null) $this->SetValue('Cycles',$a['cycles']);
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
        $gateway='BWTP.GATT.'.strtolower(trim($this->ReadPropertyString('Host')) ?: (string)$this->ReadPropertyInteger('Shelly'));
        if (!IPS_SemaphoreEnter($gateway,0)) {
            IPS_SemaphoreLeave($key);
            $this->UpdateFormField('Result','caption','Shelly belegt. Bitte kurz warten.');
            if ($this->interval() || $this->loading()) $this->SetTimerInterval('Poll',20000+random_int(0,10000));
            return;
        }
        try {
            $c=$this->client();
            $addr=$this->address();
            $all=$this->loading();
            if (!$all) {
                try { $r=$c->scan($addr); if (isset($r[$addr])) $this->SetValue('RSSI',$r[$addr]['rssi']); }
                catch (Throwable $e) { $this->SendDebug('Scan',$e->getMessage(),0); }
            }
            $pending=json_decode($this->ReadAttributeString('Pending'),true,16,JSON_THROW_ON_ERROR);
            $checkpoint=function(?array $cursor) use (&$pending,$addr): void {
                if ($cursor===null) unset($pending[$addr]);
                else $pending[$addr]=$cursor;
                $this->WriteAttributeString('Pending',json_encode($pending,JSON_THROW_ON_ERROR));
            };
            $prior=$this->ledger()['daily'] ?? [];
            $v=$c->read($addr,$prior,$all,$checkpoint,$pending[$addr] ?? null);
            if ($addr!==$this->address()) throw new RuntimeException('Gerät gewechselt');
            $daily=$v['_daily'] ?? null;
            unset($v['_daily']);
            foreach ($v as $id=>$value) $this->SetValue($id,$value);
            $this->account($v,$daily);
            if ($daily!==null) {
                // Zwischen zwei Abrufen kann am neuen Gerätetag bereits Wasser geflossen sein.
                if (isset($prior['head']) && $daily['head']!==$prior['head'] &&
                    $this->GetValue('Today')>0 && ($daily['rows'][0][0] ?? 0)>0) {
                    $this->SetValue('Today',0);
                    IPS_Sleep(1000); // getrennte Sekunden für Nullstand und ersten Zählerstand
                }
                $this->dailyValues($daily);
            } else {
                if ($all) $this->WriteAttributeString('Backfill','');
                $this->SetValue('HistoryStatus','Automatische Tageshistorie nicht verfügbar');
                if ($this->GetValue('HistoryAt') && $this->GetValue('HistoryAt')<strtotime('today')) {
                    foreach (['Today','Yesterday','Week'] as $id) $this->SetValue($id,-1);
                    $this->SetValue('Average',-1.0);
                }
            }
            $this->archiveDays($daily);
            if (!$this->GetValue('Updated')) $this->dateView('Updated',true);
            $this->SetValue('Updated',time());
            $this->SetValue('Offline',false);
            $this->SetValue('Status','Abfrage erfolgreich · BLE getrennt');
            $this->WriteAttributeInteger('Failures',0);
            $next=$this->loading() || (!$all && ($daily['more'] ?? false)) ? 4000 : $this->interval();
            $this->SetTimerInterval('Poll',$next);
        } catch (Throwable $e) {
            $this->SetValue('Offline',true);
            $this->SetValue('Status',$e->getMessage());
            $n=min(3,$this->ReadAttributeInteger('Failures')+1);
            $this->WriteAttributeInteger('Failures',$n);
            if ($this->loading()) $this->SetValue('HistoryStatus','Nachladen unterbrochen · erneuter Versuch folgt');
            $this->SetTimerInterval('Poll',min($this->loading() ? 900000 : $this->interval(),[0,60000,180000,900000][$n]));
        } finally {
            IPS_SemaphoreLeave($gateway);
            IPS_SemaphoreLeave($key);
            $this->publish();
            $this->showProgress();
            $this->UpdateFormField('Result','caption',$this->GetValue('Status'));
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
        $d=$this->ledger()['daily'] ?? [];
        $data['Daily']=array_slice($d['rows'] ?? [],0,30);
        $data['DayAnchor']=$d['day'] ?? 0;
        $data['Manage']=$this->ReadPropertyBoolean('Manage');
        return json_encode($data,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function publish(): void { $this->UpdateVisualizationValue($this->payload()); }

    public function GetVisualizationTile(): string
    {
        return str_replace('/*INITIAL*/[]',$this->payload(),file_get_contents(__DIR__.'/module.html'));
    }
}
