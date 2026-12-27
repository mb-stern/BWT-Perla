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
const sample={...data,Firmware:'2.21',Salt:26.25,Capacity:52.5,Level:50,ScaleHeight:60,ScaleMax:30,Casa22:true};
assert.equal(e.refill.hidden,true);
render(sample);
assert.equal(e.refill.hidden,false);
e.refill.onclick();
assert.equal(e.panel.hidden,false);
assert.equal(e.scale.hidden,false);
assert.doesNotMatch(page,/Lokale Salzverwaltung|id="booking"|Lokal buchen|d\.Manage|d\.Local/);
assert.match(e.scaleTitle.textContent,/Casa 22L · 52.5 kg · Stufen 0–30/);
assert.deepEqual(e.levels.children.at(-1).children.map(c=>c.textContent),['52.5 kg','60 cm','30']);
for(const [kg,l,h] of [[0,0,0],[5.25,3,6],[26.25,15,30],[52.5,30,60]]){
 e.total.valueAsNumber=kg;e.total.oninput();
 assert.equal(e.setting.textContent,'≈ Stufe '+l+' · ca. '+h+' cm');
}
for(const kg of [-1,52.501,NaN]){
 e.total.valueAsNumber=kg;e.total.oninput();
 assert.ok(!e.setting.textContent.includes('Stufe'));
}
for(const [h,max,cm,expected] of [[60,30,35,18],[60,30,30,15],[60,30,60,30],[60,30,0,0],[60,20,30,10],[40,16,30,12]]){
 render({...data,ScaleHeight:h,ScaleMax:max,Capacity:32});
 e.heightCm.valueAsNumber=cm;e.heightCm.oninput();
 assert.equal(e.fromHeight.textContent,'≈ Stufe '+expected);
 e.heightCm.valueAsNumber=h+1;e.heightCm.oninput();
 assert.equal(e.fromHeight.textContent,'0 bis '+h+' cm eingeben');
}
e.total.valueAsNumber=16;e.total.oninput();
assert.equal(e.setting.textContent,'≈ Stufe 8 · ca. 20 cm');
render({...data,ScaleMax:20});
assert.equal(e.heightInput.hidden,true);
render({...data,ScaleHeight:60});
assert.equal(e.scale.hidden,true);
assert.equal(e.panel.hidden,true);
render({...sample,Manage:true,Local:5});
assert.equal(e.levels.children.length,11);
assert.equal(e.pct.textContent,'50 %');
assert.equal(e.kg.textContent,'26.25 von 52.5 kg');
for (const [level,limit,low] of [[50,10,false],[11,10,false],[10,10,true],[5,10,true],[25,25,true],[100,100,true],[0,0,true],[-1,10,false]]) {
    render({...sample,Level:level,MinPercent:limit,Low:low});
    assert.equal(e.fill.style.transform,'translateY('+(100-Math.max(0,level))+'%)');
    assert.equal(e.fill.className==='low',low);
    assert.equal(e.mark.style.bottom,(9.5+limit*0.644)+'%');
}
assert.deepEqual(actions,[]);
e.refresh.onclick();
assert.deepEqual(actions,[['Refresh',0]]);
console.log('Kachel OK');
