((root)=>{
  const escape=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  // 1C sends full unit names, which read badly after a number.
  const units={'метр':'м','квадратный метр':'м²'};
  // 1 штука, 2 штуки, 5 штук, 21 штука, 0,5 штуки.
  const pieces={one:'штука',few:'штуки',many:'штук',other:'штуки'};
  const plural=new Intl.PluralRules('ru');
  const unitFor=(source,number)=>/^(штука|шт\.?)$/iu.test(source)?pieces[plural.select(number)]:escape(units[source.toLowerCase()]||source);
  function markup(product){
    const stocks=product?.warehouseStocks??product?.metadata?.warehouseStocks;
    if(!Array.isArray(stocks)||!stocks.length)return '<p class="product-stock">Наличие уточняется</p>';
    const visible=stocks.filter(s=>s && s.id!=='8dbb6398-5f47-11f1-aee3-a0ad9f27f6e2' && !/^магазин\s*склад\s*1$/iu.test(String(s.name||'').trim()));
    if(!visible.length)return '<p class="product-stock">Наличие уточняется</p>';
    const source=String(product.unit??product.metadata?.unit??'шт.').trim();
    return '<div class="product-stock">'+visible.map(s=>{
      // "Магазин склад" is the internal 1C name of the only store; customers just see availability.
      const main=/^магазин\s*склад$/iu.test(String(s.name||'').trim());
      const number=Number(s.quantity);
      if(s.quantity===null||s.quantity===''||!Number.isFinite(number))return '<p>'+(main?'Наличие уточняется':escape(s.name)+': наличие уточняется')+'</p>';
      if(main&&number<=0)return '<p class="product-stock--empty"><strong>Нет в наличии</strong></p>';
      return '<p class="'+(number>0?'product-stock--available':'product-stock--empty')+'">'+(main?'В наличии':escape(s.name))+': <strong>'+(number>0?new Intl.NumberFormat('ru-RU',{maximumFractionDigits:3}).format(number)+' '+unitFor(source,number):'Нет в наличии')+'</strong></p>';
    }).join('')+'</div>';
  }
  root.ProductStock={markup};
})(typeof window!=='undefined'?window:globalThis);
