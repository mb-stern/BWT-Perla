const fs = require('node:fs');
const assert = require('node:assert/strict');
const page = fs.readFileSync(__dirname+'/../Perla/module.html','utf8');
const code = page.split('<script>')[1].split('</script>')[0];
const elements = {};
function node(){
    return {style:{setProperty(){}},children:[],append(...items){this.children.push(...items)},
            replaceChildren(...items){this.children=items}};
}
const document = {
    getElementById(id){
        assert.ok(page.includes('id="'+id+'"'));
        return elements[id] ??= {...node(),hidden:page.includes('id="'+id+'" hidden'),selectedIndex:0};
    },
    createElement: node
};
const actions=[];
const render = new Function('document','requestAction',code+';return handleMessage;')(
    document,(...args)=>actions.push(args));
const data = {Salt:5.25,Level:10.1,Capacity:52,Annual:0,QuarterRegen:1,QuarterWater:9,
    SaltPerM3:1.345,HighNightWater:true,NightMedian:4,WaterToday:37,PowerCutsToday:1,LastDrop:0.495,LastCycleSalt:1.98,WaterMeter:728,WaterSinceCycle:9,
    SaltChanges:JSON.stringify([{to:1798275087,kg:5.25,correction:true}]),Pi:true};
render(data);
assert.equal(elements.pi.hidden,false);
assert.ok(JSON.stringify(elements.quarters).includes('9 l'));
assert.doesNotMatch(page,/RemainingSoftWater|NextRegenAt|Letztes Intervall|Keine Markierung/);
assert.match(JSON.stringify(elements.quarters),/Wasser seit letzter Regeneration/);
assert.ok(JSON.stringify(elements.statistics).includes('1.345 kg/m³'));
assert.ok(JSON.stringify(elements.statistics).includes('Erhöht'));
assert.equal(elements.pct.textContent,'10.1 %');
assert.ok(JSON.stringify(elements.quarters).includes('37 l'));
assert.ok(JSON.stringify(elements.statistics).includes('1.98 kg'));
assert.ok(JSON.stringify(elements.more).includes('0.495 kg'));
assert.ok(!JSON.stringify(elements.statistics).includes('Regenerationsbeginn'));
assert.ok(JSON.stringify(elements.changes).includes('kein Verbrauch'));
render({...data, Pi:false});
assert.equal(elements.pi.hidden,true);
const e=elements;
render({...data,Low:true,Radio:'1.03',QuarterRegen:1,Regenerating:true,Years:'{"2026":0.495}',Details:'{"test":42}',Short:true});
assert.match(elements.state.textContent,/Salzmangel/);
assert.match(JSON.stringify(elements.diagnostics),/1\.03/);
assert.match(JSON.stringify(elements.annualTotals),/0\.495 kg/);
assert.equal(elements.rawData.textContent,'{"test":42}');
assert.match(JSON.stringify(elements.more),/Geringe Reichweite/);
const sample={...data,Firmware:'2.21',Salt:4.755};
assert.equal(e.refill.hidden,true);
render(sample);
assert.equal(e.refill.hidden,false);
e.refill.onclick();
assert.equal(e.panel.hidden,false);
assert.equal(e.scale.hidden,false);
assert.equal(e.booking.hidden,true);
assert.deepEqual(e.levels.children.map(row=>row.children.map(c=>c.textContent)),
 [[5,3],[10,6],[15,9],[20,11],[25,14],[30,17],[35,20],[40,23],[45,26],[50,29],[52,30]].map(([kg,l],i)=>[kg+' kg',['6 cm','13 cm','19 cm','26 cm','32 cm','38 cm','45 cm','51 cm','58 cm','–','–'][i],String(l)]));
for(const [kg,l] of [[0,0],[5.25,3],[22,13],[24.755,14],[29.755,17],[52,30]]){
 e.total.valueAsNumber=kg;e.total.oninput();
 assert.equal(e.setting.textContent.split(' · ')[0],'≈ Stufe '+l);
}
assert.equal(e.setting.textContent,'≈ Stufe 30 · Höhe unbekannt');
e.total.valueAsNumber=46.5;e.total.oninput();
assert.match(e.setting.textContent,/Höhe unbekannt/);
e.total.valueAsNumber=25;e.total.oninput();
assert.equal(e.setting.textContent,'≈ Stufe 14 · ca. 32 cm');
for(const [cm,label] of [[3,'≈ 2.3 kg · Stufe 1'],[32,'≈ 25 kg · Stufe 14'],[35,'≈ 27.3 kg · Stufe 16'],[0,'≈ 0 kg · Stufe 0'],[2,'≈ 1.6 kg · Stufe 1'],[36,'≈ 28.1 kg · Stufe 16'],[59.9,'≈ 46.8 kg · Stufe 27'],[60,'0 bis 59,9 cm eingeben'],[67,'0 bis 59,9 cm eingeben'],[-1,'0 bis 59,9 cm eingeben'],[NaN,'']]){
 e.heightCm.valueAsNumber=cm;e.heightCm.oninput();
 assert.equal(e.fromHeight.textContent,label);
 assert.equal(e.setting.textContent,'');
}
for(const kg of [-1,53,NaN]){
 e.total.valueAsNumber=kg;e.total.oninput();
 assert.ok(!e.setting.textContent.includes('Stufe'));
}
for(const [h,max,cm,expected] of [[60,30,35,18],[60,30,30,15],[60,30,60,30],[60,30,0,0],[60,20,30,10],[40,16,30,12]]){
 render({...sample,ScaleHeight:h,ScaleMax:max});
 assert.equal(e.kgScale.hidden,max!==30);
 assert.equal(e.levels.children.length,max===30?11:0);
 e.heightCm.valueAsNumber=cm;e.heightCm.oninput();
 assert.equal(e.fromHeight.textContent,'≈ Stufe '+expected);
 e.heightCm.valueAsNumber=h+1;e.heightCm.oninput();
 assert.equal(e.fromHeight.textContent,'0 bis '+h+' cm eingeben');
}
render({...sample,ScaleHeight:60,ScaleMax:30});
e.total.valueAsNumber=26.25;e.total.oninput();
assert.equal(e.setting.textContent,'≈ Stufe 15 · ca. 30 cm');
render({...sample,ScaleHeight:60,ScaleMax:30,Capacity:30});
assert.equal(e.kgScale.hidden,true);
for(const config of [{ScaleMax:20},{ScaleHeight:60}]){
 render({...sample,...config});
 assert.equal(e.scale.hidden,true);
}
render({...sample,Capacity:30});
assert.equal(e.scale.hidden,true);
assert.equal(e.panel.hidden,true);
render({...sample,Firmware:'2.20'});
assert.equal(e.refill.hidden,true);
render({...sample,Manage:true,Local:5});
assert.equal(e.levels.children.length,11);
assert.equal(e.booking.hidden,false);
e.refill.onclick();
e.mode.selectedIndex=1;e.mode.onchange();e.book.onclick();
assert.equal(e.confirm.hidden,false);
assert.deepEqual(actions,[]);
e.yes.onclick();
assert.deepEqual(actions,[['Add',20]]);
console.log('Kachel OK');
