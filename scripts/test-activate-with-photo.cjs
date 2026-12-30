const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
async function run(replies,agree=true){
  const nodes=[],calls=[];let click,reloaded=false,asked='';
  const node=()=>{const n={append(){},after(){},setAttribute(){},textContent:'',addEventListener:(_,f)=>{click=f;}};nodes.push(n);return n;};
  vm.runInNewContext(fs.readFileSync('activate-with-photo-admin.js','utf8'),{Error,document:{querySelector:node,createElement:node},confirm:t=>{asked=t;return agree;},
    setTimeout:f=>f(),location:{reload(){reloaded=true;}},fetch:async(url,o)=>{assert.ok(url.endsWith('/activate-with-photo'));calls.push(o.method);const [ok,data]=replies.shift();return {ok,json:async()=>data};}});
  await click();return {calls,reloaded,asked,text:nodes[2].textContent,button:nodes[1]};
}
(async()=>{
  const ok=await run([[true,{count:70}],[true,{done:false,updated:50}],[true,{done:true,updated:20}]]);
  assert.deepEqual(ok.calls,['GET','POST','POST']);assert.ok(ok.reloaded&&ok.asked.includes('70')&&ok.text.includes('70'));
  const no=await run([[true,{count:70}]],false);assert.deepEqual(no.calls,['GET']);assert.ok(!no.reloaded);
  const none=await run([[true,{count:0}]]);assert.equal(none.asked,'');
  const bad=await run([[true,{count:70}],[true,{done:false,updated:50}],[false,{error:'Сбой'}]]);assert.ok(bad.text.includes('50')&&bad.text.includes('Сбой')&&!bad.reloaded&&!bad.button.disabled);
  console.log('PASS: confirmation, batches, reload, cancel and error handling.');
})().catch(e=>{console.error(e);process.exitCode=1});
