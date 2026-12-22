const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
async function scenario(offline=false){
 const saved=new Map();const initial=[{id:'item-real',name:'Реальный товар',cat:'shop-power',active:true}];
 if(offline)saved.set('777-home-products-v1',JSON.stringify({time:Date.now(),products:initial}));
 const grid={innerHTML:'',querySelectorAll:()=>[]};const search={value:'',addEventListener(){}};const calls=[];
 const context={products:[],activeFilter:'all',lang:'ru',renderProducts(){},CustomEvent:class{},
  document:{querySelector:()=>null,getElementById:id=>id==='productGrid'?grid:id==='searchInput'?search:null,querySelectorAll:()=>[],dispatchEvent(){}},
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
async function showMoreScenario(){
 const items=Array.from({length:20},(_,i)=>({id:'p'+i,name:'Товар '+i,cat:'x',active:true}));
 const grid={innerHTML:'',querySelectorAll:()=>[]},button={hidden:false,disabled:false,setAttribute(){},removeAttribute(){}};let fail=true;
 const context={products:[],activeFilter:'all',lang:'ru',renderProducts(){},CustomEvent:class{},localStorage:{getItem:()=>null,setItem(){}},
  document:{querySelector:()=>button,getElementById:id=>id==='productGrid'?grid:null,querySelectorAll:()=>[],dispatchEvent(){}},
  window:{StoreCategoryCache:{data:[],ready:new Promise(()=>{}),subscribe(){}}},
  fetch:async url=>{if(url==='/api/products'&&fail)throw Error('offline');return {ok:true,json:async()=>({products:url==='/api/products'?items:items.slice(0,16)})};}};
 const cards=()=>grid.innerHTML.split('<article').length-1;
 vm.createContext(context);vm.runInContext(fs.readFileSync('home-catalog.js','utf8'),context);await new Promise(resolve=>setImmediate(resolve));
 assert.equal(cards(),8);
 await button.onclick();assert.equal(cards(),8,'Failed load keeps the cards');assert.equal(button.disabled,false,'Retry stays possible');
 fail=false;await button.onclick();assert.equal(cards(),16);assert.equal(button.hidden,false);
 await button.onclick();assert.equal(cards(),20);assert.equal(button.hidden,true,'Hidden when everything is shown');
}
(async()=>{await showMoreScenario();await scenario();await scenario(true);console.log('PASS: initial small request, independent categories, immediate cached render, lazy full search.');})().catch(e=>{console.error(e);process.exitCode=1});
