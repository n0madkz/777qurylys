const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
async function scenario(offline=false){
 const saved=new Map();const initial=[{id:'item-real',name:'Реальный товар',cat:'shop-power',active:true}];
 if(offline)saved.set('777-home-products-v1',JSON.stringify({time:Date.now(),products:initial}));
 const grid={innerHTML:'',querySelectorAll:()=>[]};const search={value:'',addEventListener(){}};const calls=[];
 const context={products:[],activeFilter:'all',lang:'ru',renderProducts(){},CustomEvent:class{},
  document:{getElementById:id=>id==='productGrid'?grid:id==='searchInput'?search:null,querySelectorAll:()=>[],dispatchEvent(){}},
  localStorage:{getItem:key=>saved.get(key)||null,setItem:(key,value)=>saved.set(key,value)},
  window:{StoreCategoryCache:{data:[],ready:new Promise(()=>{}),subscribe(){}}},
  fetch:async url=>{calls.push(url);if(offline)throw Error('offline');return {ok:true,json:async()=>({products:initial})};}
 };
 vm.createContext(context);vm.runInContext(fs.readFileSync('home-catalog.js','utf8'),context);
 if(offline)assert.match(grid.innerHTML,/Реальный товар/,'Cached cards render synchronously');
 await new Promise(resolve=>setImmediate(resolve));
 assert.match(grid.innerHTML,/Реальный товар/,'Do not wait for unresolved category request');
 assert.deepEqual(calls,['/api/home-products'],'Only a small product request on initial load');
 if(!offline){search.value='Реальный';context.renderProducts();await new Promise(resolve=>setImmediate(resolve));assert.deepEqual(calls,['/api/home-products','/api/products'],'Full catalogue loads only after search interaction');}
}
(async()=>{await scenario();await scenario(true);console.log('PASS: initial small request, independent categories, immediate cached render, lazy full search.');})().catch(e=>{console.error(e);process.exitCode=1});
