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
        return elements[id] ??= node();
    },
    createElement: node
};
const render = new Function('document','requestAction',code+';return handleMessage;')(
    document,()=>assert.fail('unexpected action'));
const data = {Salt:5.25,Level:10.1,Capacity:52,Annual:0,QuarterRegen:1,QuarterWater:9,
    WaterToday:37,PowerCutsToday:1,LastCycleSalt:0.495,WaterMeter:728,WaterSinceCycle:9,
    SaltChanges:JSON.stringify([{to:1798275087,kg:5.25,correction:true}]),Pi:true};
render(data);
assert.equal(elements.pi.hidden,false);
assert.equal(elements.pct.textContent,'10.1 %');
assert.ok(JSON.stringify(elements.quarters).includes('37 l'));
assert.ok(JSON.stringify(elements.statistics).includes('0.495 kg'));
assert.ok(JSON.stringify(elements.changes).includes('kein Verbrauch'));
render({...data, Pi:false});
assert.equal(elements.pi.hidden,true);
assert.equal(elements.refill.hidden,true);
console.log('Kachel OK');
