<?php
declare(strict_types=1);
require __DIR__.'/test.php';
class DailyFixture
{
    public int $head=1537,$count=1538,$reads=0,$failRestore=0,$reg=0;
    public array $original=['offset'=>8,'autoIncrement'=>true],$cursor;
    public ?array $pending=null;
    public bool $broken=false;
    function __construct(){ $this->cursor=$this->original; }
    function get(int $key): array {
        if ($key===3) return $this->cursor;
        if ($key===2) return ['entryCount'=>$this->count];
        $i=$this->cursor['offset'];
        ++$this->reads;
        if ($this->cursor['autoIncrement']) $this->cursor['offset']=($i+1)%1825;
        return ['offset'=>($i+($this->broken?1:0))%256,'Cons'=>(string)($i*10),
            'NbReg'=>$i===$this->head ? $this->reg : ($i%7===0 ? 1 : 0),'PwCut'=>(int)($i===1000)];
    }
    function set(array $cursor): void {
        if ($cursor===$this->original && $this->failRestore>0) {
            --$this->failRestore;
            throw new RuntimeException('Timeout');
        }
        $this->cursor=$cursor;
    }
    function sync(array $cache=[],bool $all=false): array {
        $this->reads=0;
        $d=PerlaDaily::sync($cache,$this->head,$this->count,$all,[$this,'get'],[$this,'set'],
            function($p){$this->pending=$p;},$this->pending);
        verify($this->pending===null && $this->cursor===$this->original);
        return $d;
    }
}
$f=new DailyFixture();
$d=$f->sync();
verify($f->reads===14 && count($d['rows'])===14);
$stats=PerlaDaily::values($d);
verify($stats['Today']===15370 && $stats['Yesterday']===15360 && $stats['Week']===107310 && $stats['Average']===15330.0);
$repeat=$f->sync($d);
verify($f->reads===1 && $repeat['rows']===$d['rows']);
$f->reg=1;
$new=$f->sync($d);
verify(PerlaDaily::detected($d,$new)===1 && PerlaDaily::detected($new,$new)===0);
$mod=new BWTPerla();
$mod->vars=$v;
$method->invoke($mod,$v,$d);
$method->invoke($mod,$v,$new);
verify(str_contains($mod->vars['CycleSalt'],'+0.000 kg'));
$log=json_decode($mod->vars['SaltChanges'],true);
verify(count($log)===2 && $log[1]['regenerations']===1 && $log[1]['delta']==0);
$method->invoke($mod,$v,$new);
verify(count(json_decode($mod->vars['SaltChanges']))===2);
$up=$v;
$up['RawSalt']+=4000;
$up['Salt']+=1;
$method->invoke($mod,$up,$new);
verify($mod->vars['LastRise']===1.0 && $mod->vars['MinSalt']===$v['Salt']);
$loaded=14;
do {
    $d=$f->sync($d,true);
    $loaded+=$f->reads;
    verify($f->reads<=PerlaDaily::BATCH && PerlaDaily::values($d)['Loaded']===$loaded);
} while($d['more']);
verify($loaded===1538 && $d['rows'][1537][0]===0 && PerlaDaily::values($d)['Cuts']===1);
$d=$f->sync($d);
verify($f->reads===1);
++$f->head;++$f->count;
$next=$f->sync($d);
verify($f->reads===2 && PerlaDaily::values($next)['Loaded']===1539);
verify(PerlaDaily::detected($d,$next)===1);
$f->broken=true;
try{$f->sync($next);verify(false);}catch(RuntimeException $e){verify(str_contains($e->getMessage(),'versetzt'));}
verify($f->pending===null && $f->cursor===$f->original);
$f->broken=false;$f->failRestore=3;
try{$f->sync($next);verify(false);}catch(RuntimeException $e){verify(str_contains($e->getMessage(),'zurückgestellt'));}
verify($f->pending===$f->original);
$f->sync($next);
$f->head=1824;$f->count=1825;
$before=$f->sync();
$f->head=0;
$after=$f->sync($before);
verify($f->reads===2 && $after['rows'][1][0]===18240 && $after['rows'][2][0]===18230);
$f->head=2;$f->count=3;
$reset=$f->sync($after);
verify(count($reset['rows'])===3 && PerlaDaily::values($reset)['Week']===-1);
// Ein angehaltener Auftrag darf bei der nächsten normalen Abfrage nicht
// selbständig alte Tage laden. Eine Fortsetzung überspringt geladene Positionen.
$f=new DailyFixture();
$first=$f->sync([],true);
verify($f->reads===14 && $first['more']);
$partial=$f->sync($first,true);
verify($f->reads===PerlaDaily::BATCH);
$paused=$f->sync($partial,false);
verify(!$paused['more'] && $f->reads===1 && count($paused['rows'])===14+PerlaDaily::BATCH);
$resumed=$f->sync($paused,true);
verify(PerlaDaily::values($resumed)['Loaded']===14+2*PerlaDaily::BATCH);
verify(PerlaDaily::detected($paused,$resumed)===0);
$f->head+=3;
$f->count+=3;
$catchUp=$f->sync($paused,false);
verify($f->reads===4 && !$catchUp['more']);
verify(PerlaDaily::detected($paused,$catchUp)===0);
verify($catchUp['rows'][4]===$paused['rows'][1]);
echo "Gerätetage, Lücken, Überlauf, Salzvergleich und Rückstellung OK\n";
