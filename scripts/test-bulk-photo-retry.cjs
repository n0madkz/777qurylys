const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
(async()=>{
  const nodes=[];const calls=[];let offline=true;
  const node=()=>({append(){},setAttribute(){},className:'',textContent:''});
  const context={AbortController,TypeError,Error,CustomEvent:class{},
    document:{querySelector:()=>node(),createElement:()=>{const n=node();nodes.push(n);return n;},dispatchEvent(){}},
    sessionStorage:{getItem:()=>null,setItem(){},removeItem(){}},
    setTimeout:(fn,delay)=>{if(delay<60000)queueMicrotask(fn);return 1;},clearTimeout(){},
    fetch:async(url,options)=>{
      if(url.endsWith('session'))return {ok:true};
      calls.push({url,body:JSON.parse(options.body)});
      if(offline){offline=false;throw new TypeError('Failed to fetch');}
      return {ok:true,json:async()=>url.endsWith('fill-brands')?{done:true,next:3954,updated:1852,unknown:2102}:{done:true}};
    }
  };
  vm.runInNewContext(fs.readFileSync('bulk-photos-admin.js','utf8'),context);
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal(calls.length,3);
  assert.deepEqual(calls[0],calls[1],'Network failure must retry same brand offset');
  assert.ok(calls[2].url.endsWith('bulk-photos'),'Brand scan must precede photo search');
  assert.ok(nodes.some(n=>n.textContent.includes('проверено товаров 3954')),'Show full-catalog count');
  console.log('PASS: network retry resumes same offset, full brand scan precedes photos.');
})().catch(error=>{console.error(error);process.exitCode=1});

// Server-side failures: a stuck product is skipped, an exhausted quota stops the run.
async function run(reply){
  const nodes=[],offsets=[];const node=()=>({append(){},setAttribute(){},className:'',textContent:''});
  vm.runInNewContext(fs.readFileSync('bulk-photos-admin.js','utf8'),{AbortController,TypeError,Error,CustomEvent:class{},
    document:{querySelector:()=>node(),createElement:()=>{const n=node();nodes.push(n);return n;},dispatchEvent(){}},
    sessionStorage:{getItem:()=>null,setItem(){},removeItem(){}},setTimeout:(fn,delay)=>{if(delay<70000)queueMicrotask(fn);return 1;},clearTimeout(){},
    fetch:async(url,options)=>{if(url.endsWith('session'))return {ok:true};if(url.endsWith('fill-brands'))return {ok:true,json:async()=>({done:true,next:1,updated:0,unknown:0})};
      const {offset}=JSON.parse(options.body);offsets.push(offset);const [status,data]=reply(offset);return {ok:status===200,status,json:async()=>data};}});
  await new Promise(resolve=>setTimeout(resolve,50));return {offsets,text:nodes.map(n=>n.textContent).join(' ')};
}
(async()=>{
  const stuck=await run(offset=>offset===0?[504,null]:offset===1?[200,{done:false,next:2,status:'saved',photo:true,specs:4,name:'x',reason:''}]:[200,{done:true}]);
  assert.deepEqual(stuck.offsets,[0,0,0,1,2]);assert.ok(stuck.text.includes('Проверка завершена'));
  const quota=await run(()=>[429,{error:'Brave ограничил поиск'}]);
  assert.deepEqual(quota.offsets,[0,0,0]);assert.ok(quota.text.includes('Brave ограничил поиск')&&quota.text.includes('остановлено'));
  const broken=await run(()=>[500,{error:'Внутренняя ошибка сервера'}]);
  assert.equal(broken.offsets.length,15);assert.ok(broken.text.includes('Пять товаров подряд'));
  console.log('PASS: stuck product skipped, quota and repeated server errors stop with the real reason.');
})().catch(error=>{console.error(error);process.exitCode=1});
