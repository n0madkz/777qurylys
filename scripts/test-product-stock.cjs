const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const context={Intl};vm.createContext(context);vm.runInContext(fs.readFileSync('product-stock.js','utf8'),context);
const render=context.ProductStock.markup;
assert.match(render({}),/Наличие уточняется/);
assert.match(render({warehouseStocks:[{name:'Магазин склад',quantity:0}]}),/Нет в наличии/);
assert.match(render({unit:'м',warehouseStocks:[{name:'Склад',quantity:12.5}]}),/12,5 м/);
for(const quantity of [5,0,null]){const html=render({unit:'шт.',warehouseStocks:[{name:'Магазин склад',quantity}]});assert.doesNotMatch(html,/склад/i);assert.match(html,quantity?/В наличии: <strong>5 штук</:quantity===0?/<strong>Нет в наличии/:/>Наличие уточняется</);}
for(const unit of ['Штука','шт.','шт',undefined])for(const [quantity,text] of [[1,'1 штука'],[2,'2 штуки'],[4,'4 штуки'],[5,'5 штук'],[11,'11 штук'],[12,'12 штук'],[21,'21 штука'],[22,'22 штуки'],[100,'100 штук'],[111,'111 штук'],[0.5,'0,5 штуки']])assert.ok(render({unit,warehouseStocks:[{name:'Магазин склад',quantity}]}).includes('>'+text+'<'),text);
for(const [unit,short] of [['Метр','м'],['Квадратный метр','м²'],['рулон','рулон']])assert.ok(render({unit,warehouseStocks:[{name:'Магазин склад',quantity:7}]}).includes('7 '+short+'<'));
assert.doesNotMatch(render({warehouseStocks:[{name:'Магазин склад1',quantity:99}]}),/99/);
assert.match(render({warehouseStocks:[{name:'<script>',quantity:1}]}),/&lt;script&gt;/);
assert.match(render({warehouseStocks:[{name:'Склад',quantity:null}]}),/наличие уточняется/);
console.log('Client stock: warehouse quantities, zero, unknown and escaping passed.');
