<?php
declare(strict_types=1);
require_once __DIR__.'/Client.php';
require_once __DIR__.'/Pi.php';

class BWTPerla extends IPSModuleStrict
{
    private const OLD_NAMES = [
        'QuarterRegen'=>'Regenerationsbit letzte Viertelstunde',
        'CycleSalt'=>['Letzter Hinweis auf Regeneration (geschätzt)','Salzvergleich zur E1-Markierung'],
        'Regenerating'=>['Regeneration im letzten Intervall','Regeneration im letzten Intervall markiert'],
        'LastRegenAt'=>['Letzte Regeneration (Beginn geschätzt)','Letzte Regeneration (markiertes Intervall ab)'],
        'LastCycleSalt'=>'Salzabnahme letzte Regeneration',
        'CycleWindow'=>'Regenerationsstarts im Zeitfenster',
        'CycleQuarter'=>['Letzter Regenerationsstart (Viertelstundenindex)','Letzte Regenerationsmarkierung (Viertelstundenindex)'],
        'WaterSinceCycle'=>['Wasser seit Regenerationsbeginn','Wasser ab markiertem Intervall'],
        'Capacity'=>['Maximale Kapazität','Maximale Kapazität (kg)','Kapazität laut Gerät (ganze kg)'],
        'Dose'=>'Salz je Regeneration',
    ];

    private const FIELDS = [
        'Salt'=>['Float','Salzvorrat Gerät'], 'Level'=>['Float','Füllstand berechnet'],
        'RawSalt'=>['Integer','Salzrohwert'],
        'CycleSalt'=>['String','Salzvergleich bei letzter Regeneration'],
        'SaltEvent'=>['String','Letzte Änderung des Salzvorrats'],
        'SaltChanges'=>['String','Salzverlauf Gerät'],
        'MinSalt'=>['Float','Niedrigster beobachteter Salzvorrat'],
        'LastRise'=>['Float','Letzte Zunahme des Salzvorrats'],
        'LastDrop'=>['Float','Letzte Abnahme des Salzvorrats'],
        'Capacity'=>['Integer','Kapazität laut Gerät'], 'Dose'=>['Float','Solldosis je voller Regeneration'],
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
        'Regenerating'=>['Boolean','Regeneration in der letzten Viertelstunde erkannt'],
        'CyclesToday'=>['Integer','Regenerationen heute'],
        'QuarterPower'=>['Boolean','Stromunterbrechung in der letzten Viertelstunde erkannt'],
        'PowerCutsToday'=>['Integer','Stromunterbrechungen heute'],
        'LastRegenAt'=>['Integer','Letzte Regeneration (Zeitpunkt ca.)'],
        'LastCycleSalt'=>['Float','Salzverbrauch letzte Regeneration (geschätzt)'],
        'CycleAverage'=>['Float','Mittlerer Wasserverbrauch zwischen Regenerationen'],
        'CycleWindow'=>['Integer','Regenerationen im Zeitfenster'],
        'Weeks'=>['Integer','Reichweite in Wochen geschätzt'],
        'RefillAt'=>['Integer','Voraussichtliches Nachfülldatum'],
        'QuarterPhase'=>['Integer','Schreibzeit innerhalb der Viertelstunde geschätzt'],
        'DayRollover'=>['String','Tageswechsel der Perla geschätzt'],
        'SampleCount'=>['Integer','Viertelstunden im Zeitfenster'],
        'PeriodStatus'=>['String','Viertelstundenstatus'],
        'QuarterRegen'=>['Integer','Regeneration in der letzten Viertelstunde (Rohwert)'],
        'QuarterWater'=>['Integer','Wasser letzte Viertelstunde'],
        'CycleQuarter'=>['Integer','Letzte Regeneration (Speicherindex)'],
        'WaterSinceCycle'=>['Integer','Wasser seit letzter Regeneration']
    ];

    private const STANDARD = [
        'Salt','Level','Low','Alarm','Annual','LastCycleSalt',
        'WaterToday','WaterYesterday','LastRegenAt','WaterSinceCycle','Offline','Updated',
        'RawSalt','Capacity','Dose','Firmware','Radio','DayIndex','QuarterIndex','QuarterWater','Regenerating','QuarterPower'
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
        // Ohne explizite Auswahl gilt der aktuelle Standard, unabhängig vom Objektbestand.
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
            $rows[]=['Ident'=>$id,'Active'=>isset($enabled[$id]),'Label'=>$label];
        }
        return $rows;
    }

    public function StandardVariables(): void
    {
        $this->UpdateFormField('Variables','values',json_encode($this->rowsFor(array_fill_keys(self::STANDARD,true)),JSON_THROW_ON_ERROR));
    }

    private function esp(): bool { return $this->ReadPropertyInteger('Receiver')===2; }
    private function fields(): array { return self::FIELDS+self::PI_FIELDS; }

    // Einheit, Nachkommastellen und Rohwert für fehlende Messungen.
    private const UNITS = [
        'WaterMeter'=>['l',0,-1], 'WaterToday'=>['l',0,-1], 'WaterYesterday'=>['l',0,-1],
        'SaltPerM3'=>['kg/m³',3,-1],
        'NightWater'=>['l',0,-1], 'NightMedian'=>['l',1,-1],
        'WaterWeek'=>['l',0,-1], 'DailyMean'=>['l',1,-1], 'CyclesToday'=>['',0,-1],
        'PowerCutsToday'=>['',0,-1], 'LastCycleSalt'=>['kg',3,-1], 'CycleAverage'=>['l',1,-1],
        'CycleWindow'=>['',0,-1], 'Weeks'=>['Wochen',0,-1], 'QuarterPhase'=>['min',0,-1],
        'SampleCount'=>['',0,-1],
        'QuarterRegen'=>['',0,-1], 'QuarterWater'=>['l',0,-1],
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
        if (in_array($id,['Alarm','Low'],true)) {
            return [
                'PRESENTATION'=>VARIABLE_PRESENTATION_ENUMERATION,
                'DISPLAY'=>0,
                'OPTIONS'=>json_encode([
                    ['Value'=>false,'Caption'=>'Salz OK','Color'=>-1],
                    ['Value'=>true,'Caption'=>'Salz nachfüllen','Color'=>-1]
                ],JSON_THROW_ON_ERROR)
            ];
        }
        if (in_array($id,['Updated','RefillAt','LastRegenAt'],true)) {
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
        $this->RegisterPropertyInteger('Receiver',1);
        $this->RegisterPropertyString('PiHost','');
        $this->RegisterPropertyString('PiToken','');
        $this->RegisterAttributeInteger('LastTransport',0);
        $this->RegisterPropertyString('Address','');
        $this->RegisterPropertyInteger('Minutes',15);
        $this->RegisterPropertyBoolean('Manage',false);
        $this->RegisterPropertyInteger('MinPercent',10);
        $this->RegisterPropertyInteger('ScaleHeight',0);
        $this->RegisterPropertyInteger('ScaleMax',0);
        $this->RegisterPropertyString('ScaleCapacity','');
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
        $this->internal=array_intersect_key($this->internalValues(),$this->fields());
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
            if ((isset(self::OLD_NAMES[$id]) && in_array(IPS_GetName($variable),(array)self::OLD_NAMES[$id],true)) ||
                ($unit!=='' && IPS_GetName($variable)===$name.' ('.$unit.')') ||
                ($id==='CycleSalt' && IPS_GetName($variable)==='Salzvergleich bei erkannter Regeneration')) {
                IPS_SetName($variable,$name);
            }
        }
        if ($this->ReadAttributeInteger('LastTransport')!==$this->ReadPropertyInteger('Receiver')) {
            $this->WriteAttributeInteger('LastTransport',$this->ReadPropertyInteger('Receiver'));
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
        foreach (['RefillAt','LastRegenAt'] as $id) $this->dateView($id,$this->reading($id)>0);
        $ready=$addr!=='' && trim($this->ReadPropertyString('PiHost'))!=='' && trim($this->ReadPropertyString('PiToken'))!=='';
        if (!$ready) {
            $this->record('Status','BWT-Dienst und Anlage einrichten');
            $this->record('Offline',true);
        }
        if ($this->reading('Updated')>0 && $this->ledger()) {
            $a=$this->migrateBalance($this->ledger(),$this->reading('Firmware'),$this->reading('Capacity'));
            self::matchCycle($a);
            $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
            $this->balance($a);
        }
        $this->SetStatus($ready ? 102 : 104);
        $this->SetTimerInterval('Poll',$ready && $this->interval() ? 5000 : 0);
        $this->publish();
    }

    private static function emptyValue(string $id,string $type): mixed
    {
        if (in_array($id,['LastRegenAt','RefillAt','WaterMeter','Updated','RSSI'],true)) return 0;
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

    // Der BLE-Name gehört zur ausgewählten Adresse. 52 kg allein identifizieren kein Modell.
    private function saltScale(): array
    {
        $names=json_decode($this->ReadAttributeString('Names'),true) ?? [];
        $name=$names[$this->address()] ?? '';
        $raw=(int)$this->reading('Capacity');
        $casa=preg_match('/\bCasa\s*22\s*L\b/i',$name)===1 && ($raw<=0 || $raw===52);
        $height=$this->ReadPropertyInteger('ScaleHeight');
        $steps=$this->ReadPropertyInteger('ScaleMax');
        $configured=str_replace(',','.',trim($this->ReadPropertyString('ScaleCapacity')));
        $manual=preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,3})?$/D',$configured) ? (float)$configured : 0;
        return [
            'ScaleHeight'=>$height ?: ($casa ? 60 : 0),
            'ScaleMax'=>$casa ? 30 : $steps,
            'Capacity'=>$casa ? 52.5 : ($manual>0 ? $manual : $raw),
            'Casa22'=>$casa
        ];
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
        $devices=$this->devices([],$this->ReadPropertyString('Address'));
        $scale=$this->saltScale();
        $items=[
            ['type'=>'Select','name'=>'Receiver','caption'=>'Bluetooth-Verbindung','width'=>'260px',
                'options'=>[['caption'=>'Raspberry Pi','value'=>1],['caption'=>'ESP32 (ESPHome)','value'=>2]]],
            ['type'=>'ValidationTextBox','name'=>'PiHost','caption'=>'BWT-Dienst · Hostname oder IPv4','width'=>'300px'],
            ['type'=>'PasswordTextBox','name'=>'PiToken','caption'=>'Zugangsschlüssel des BWT-Dienstes','width'=>'300px'],
            ['type'=>'Button','name'=>'PiScan','caption'=>'AQA suchen','onClick'=>'BWTP_FindPi($id, $PiHost, $PiToken, $Address, $Receiver);'],
            ['type'=>'Label','name'=>'DeviceName','caption'=>'AQA · '.($devices[1]['caption'] ?? 'Noch nicht gewählt')],
            ['type'=>'Select','name'=>'Address','caption'=>'AQA-Gerät','width'=>'400px','visible'=>false,'options'=>$devices],
            ['type'=>'Label','name'=>'Result','caption'=>$this->reading('Status')],
            ['type'=>'NumberSpinner','name'=>'Minutes','caption'=>'Minuten (0 = manuell)','minimum'=>0,'maximum'=>1440],
            ['type'=>'NumberSpinner','name'=>'MinPercent','caption'=>'Salzwarnung bei oder unter (%)','minimum'=>0,'maximum'=>100],
            ['type'=>'NumberSpinner','name'=>'MinDays','caption'=>'Reichweitenwarnung ab (Tage)','minimum'=>0],
            ['type'=>'CheckBox','name'=>'Manage','caption'=>'Lokale Salzverwaltung aktivieren'],
            ['type'=>'ExpansionPanel','caption'=>'Salzskala für die Kachel','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>($scale['Casa22'] ? 'Casa 22L · 30 Stufen · 52,5 kg · 0 cm verwendet den Richtwert 60 cm.' : 'Höchste Stufe am Gerät ablesen. Kapazität leer lassen für den Gerätewert. Ohne Stufenangabe entfällt die Tabelle.')],
                ['type'=>'NumberSpinner','name'=>'ScaleHeight','caption'=>'Innenhöhe bis zur höchsten Stufe (cm)','minimum'=>0],
                ['type'=>'NumberSpinner','name'=>'ScaleMax','caption'=>'Höchste Stufe am Gerät','minimum'=>0,'visible'=>!$scale['Casa22']],
                ['type'=>'ValidationTextBox','name'=>'ScaleCapacity','caption'=>'Salzkapazität in kg (optional)','visible'=>!$scale['Casa22'],'regExp'=>'^([0-9]{1,4}([.,][0-9]{1,3})?)?$'],
                ['type'=>'Label','caption'=>'Vom Boden bis zur höchsten Stufe messen. Die Höhe ist eine Schätzung und keine Füllvorgabe.']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Variablen','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Standardauswahl mit 12 Basiswerten und 10 weiteren Gerätewerten. Abgewählte Werte bleiben in der Kachel verfügbar. Abgewählte Objekte erhalten keine neuen Werte.'],
                ['type'=>'Button','caption'=>'Standardauswahl','onClick'=>'BWTP_StandardVariables($id);'],
                ['type'=>'List','name'=>'Variables','rowCount'=>12,'add'=>false,'delete'=>false,
                    'loadValuesFromConfiguration'=>false,'values'=>$this->rowsFor($this->selected()),
                    'columns'=>[
                        ['name'=>'Ident','caption'=>'Ident','width'=>'100px','visible'=>false,'save'=>true],
                        ['name'=>'Active','caption'=>'Aktiv','width'=>'80px','edit'=>['type'=>'CheckBox'],'save'=>true],
                        ['name'=>'Label','caption'=>'Variable','width'=>'auto','quickFilter'=>true],
                    ]]
            ]]
        ];
        $actions=[['type'=>'Button','caption'=>'Jetzt aktualisieren','onClick'=>'BWTP_UpdateNow($id);']];
        return json_encode(['elements'=>$items,'actions'=>$actions],JSON_THROW_ON_ERROR);
    }

    public function FindPi(string $host,string $token,string $address,int $receiver=1): void
    {
        try {
            $this->UpdateFormField('PiScan','enabled',false);
            $found=(new PerlaPi($host,$token,$receiver===2))->scan();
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

    public function Scan(): void
    {
        $this->FindPi($this->ReadPropertyString('PiHost'),$this->ReadPropertyString('PiToken'),$this->address(),$this->ReadPropertyInteger('Receiver'));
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
        if (($a['balanceVersion'] ?? 0)===2) {
            // Version 2 hat bei bestimmten E1-Treffern auf eine volle Dosis aufgerundet.
            $booking=!empty($a['log']) ? end($a['log']) : false;
            foreach ($a['changes'] ?? [] as $row) {
                if (!isset($row['matchedAt'],$row['dose'],$row['delta'],$row['to']) ||
                    !empty($row['correction']) || $row['delta']>=0 ||
                    (int)round(-$row['delta']*4000)!==$row['dose']) continue;
                $year=date('Y',$row['to']);
                $full=$row['dose']/1000.0;
                if (($a['years'][$year] ?? 0)<$full || ($a['used'] ?? 0)<$full) continue;
                $extra=round($full+$row['delta'],5);
                $a['years'][$year]=round($a['years'][$year]-$extra,4);
                $a['used']=round($a['used']-$extra,4);
                if (isset($a['local']) && (!$booking || strtotime($booking['date'])<$row['to'])) {
                    $a['local']=round($a['local']+$extra,4);
                }
            }
            unset($a['pi']['matchedAt']);
            $a['balanceVersion']=3;
        }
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
        $a['balanceVersion']=3;
        return $a;
    }

    // E1 datiert das markierte Intervall. Der E3-Abfall kann bereits vor dessen
    // Übertragung sichtbar sein. Deshalb die gespeicherten Messpaare verwenden.
    private static function matchCycle(array &$a): void
    {
        if (!isset($a['pi'])) return;
        $pi=&$a['pi'];
        $at=$pi['lastTime'] ?? 0;
        if (!$at) return;
        if (isset($pi['matchedAt']) && abs($pi['matchedAt']-$at)<900) return;
        unset($pi['matchedAt'],$pi['startRaw'],$pi['interrupted']);
        $pi['lastCycleSalt']=-1.0;
        $pi['summary']='Regeneration erkannt · keine eindeutige Salzabnahme';
        $hits=[];
        foreach ($a['changes'] ?? [] as $i=>$row) {
            // Höchstens eine weitere Viertelstunde bis zur nächsten Statusabfrage.
            if (isset($row['from'],$row['to'],$row['delta']) && $row['to']>=$at &&
                $row['to']<=$at+1800 && $row['from']<=$at+900) $hits[]=$i;
        }
        if (count($hits)!==1) return;
        $i=$hits[0];
        $row=&$a['changes'][$i];
        $gap=$row['to']-$row['from'];
        if ($gap<0 || $gap>1800 || !empty($row['correction']) || $row['delta']>=0 ||
            !isset($row['raw'],$row['before']) || $row['raw']<=0 ||
            ($a['firmware'] ?? '')!=='2.21' || $row['raw']%7000===0) return;
        $before=(int)round($row['before']*4000);
        $diff=$before-$row['raw'];
        $dose=$row['dose'] ?? $a['dose'] ?? 0;
        if ($dose<=0 || $diff<=0 || $diff>4*$dose ||
            abs($row['delta']+$diff/4000)>0.00001) return;
        // account() hat die Vorratsabnahme bereits gebucht. E1 ordnet sie nur zu.
        $estimate=-$row['delta'];
        if (isset($row['matchedAt']) && abs($row['matchedAt']-$at)>=900) return;
        $row['matchedAt'] ??= $at;
        $row['dose']=$dose;
        $pi['matchedAt']=$at;
        $pi['lastCycleSalt']=$estimate;
        $pi['summary']=sprintf('E1 · Rohwert %d → %d · Verbrauch aus Vorratsabnahme ≈ %.3f kg · Solldosis %.3f kg',
            $before,$row['raw'],$estimate,$dose/1000.0);
    }

    private function account(array $v,?array $quarters=null): void
    {
        $a=$this->migrateBalance($this->ledger(),$v['Firmware'],$v['Capacity']);
        $a+=['balanceVersion'=>3,'start'=>time(),'used'=>0.0,'years'=>[],'local'=>$v['Salt'],'last'=>$v['Salt'],'log'=>[]];
        $now=$quarters['time'] ?? time();
        if ($quarters!==null) $a['pi']=$quarters;
        $correction=self::levelSetting($v['RawSalt'],$v['Firmware'],$v['Capacity']);
        if (($a['raw'] ?? null)!==$v['RawSalt']) {
            $dose=(int)round($v['Dose']*1000);
            $change=['to'=>$now,'raw'=>$v['RawSalt'],'kg'=>$v['Salt'],
                'dose'=>($a['dose'] ?? $dose)===$dose ? $dose : 0];
            if (isset($a['sample'])) {
                $change+=['from'=>$a['sample'],'before'=>$a['last'],'delta'=>round($v['Salt']-$a['last'],5)];
            }
            if (($change['delta'] ?? 0)<0 && $correction) $change['correction']=true;
            elseif (($change['delta'] ?? 0)<0) $a['lastDrop']=-$change['delta'];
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
        $year=date('Y',$now);
        $a['years'][$year] ??= 0.0;
        if ($drop>0 && !$correction) {
            $a['used']=round($a['used']+$drop,4);
            $a['years'][$year]=round($a['years'][$year]+$drop,4);
            $a['local']=max(0,$a['local']-$drop);
        }
        $a['last']=$v['Salt'];
        self::matchCycle($a);
        $this->WriteAttributeString('Ledger',json_encode($a,JSON_THROW_ON_ERROR));
        $this->balance($a);
    }

    private function balance(array $a): void
    {
        $hint=$a['pi']['summary'] ?? 'Noch kein E1-Vergleich';
        $this->record('CycleSalt',$hint);
        $this->record('LastCycleSalt',(float)($a['pi']['lastCycleSalt'] ?? -1));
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
        $this->record('Days',$days);
        $this->record('Short',$days>=0 && $days<=$this->ReadPropertyInteger('MinDays'));
        $capacity=$this->saltScale()['Capacity'];
        if ($capacity>0) $this->record('Level',min(100.0,round(100*$a['last']/$capacity,1)));
        $this->record('Low',$kg*100<=$capacity*$this->ReadPropertyInteger('MinPercent'));
        $this->record('Local',$local ? (float)$a['local'] : -1.0);
        $this->record('History',json_encode($a['log'],JSON_UNESCAPED_UNICODE));
    }

    public function Refresh(): void
    {
        $key='BWTP'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($key,0)) return;
        $esp=$this->esp();
        $source=$esp ? 'ESP32' : 'Raspberry Pi';
        $gateway='BWTP.Pi.'.strtolower(trim($this->ReadPropertyString('PiHost')));
        if (!IPS_SemaphoreEnter($gateway,0)) {
            IPS_SemaphoreLeave($key);
            $this->UpdateFormField('Result','caption',$source.' belegt. Bitte kurz warten.');
            if ($this->interval()) $this->SetTimerInterval('Poll',20000+random_int(0,10000));
            return;
        }
        try {
            $addr=$this->address();
            $bridge=new PerlaPi($this->ReadPropertyString('PiHost'),$this->ReadPropertyString('PiToken'),$esp);
            [$v,$quarters]=$bridge->read($addr,$this->ledger()['pi'] ?? []);
            if ($addr!==$this->address() || $esp!==$this->esp()) throw new RuntimeException('Gerät gewechselt');
            foreach ($v as $id=>$value) {
                if ($id==='Level') continue; // Erst mit der wirksamen Kapazität in balance() berechnen.
                if ($id==='LastRegenAt') $this->setDate($id,$value);
                else $this->record($id,$value);
            }
            $this->SendDebug('E3',$quarters['debug'] ?? '',0);
            $this->account($v,$quarters);
            if (!$this->reading('Updated')) $this->dateView('Updated',true);
            $this->record('Updated',time());
            $this->record('Offline',false);
            $this->record('Status',$source.' · Abfrage erfolgreich · BLE getrennt · '.$v['PeriodStatus']);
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
            $max=$this->saltScale()['Capacity'];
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
        $data['Pi']=true;
        $data=array_replace($data,$this->saltScale());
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
