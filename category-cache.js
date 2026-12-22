(() => {
  const key = '777-public-categories-v4';
  let data = Array.isArray(window.StoreCategorySeed) ? window.StoreCategorySeed : null;
  const listeners = new Set();
  const normalize = value => {
    if (!Array.isArray(value)) throw new Error('Invalid categories');
    return value.filter(item => item && typeof item.id === 'string' && typeof item.name === 'string' &&
      item.id !== 'shop-other' && item.active !== false && !item.id.startsWith('onec-')).map(item => ({id:item.id,name:item.name,parent:String(item.parent || '')})).sort((a,b)=>a.name.localeCompare(b.name,'ru',{numeric:true,sensitivity:'base'}));
  };
  try {
    const saved = JSON.parse(localStorage.getItem(key) || 'null');
    if (saved && Date.now() - saved.time < 86400000 && saved.time <= Date.now()) data = normalize(saved.data);
  } catch (_) {}
  if(data)try{data=normalize(data);}catch(_){data=null;}
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 10000);
  // Runs in <head>: do not wait for a user click or the product catalogue.
  const ready = fetch('/api/categories', {credentials:'same-origin',signal:controller.signal})
    .then(response => { if (!response.ok) throw new Error('Categories unavailable'); return response.json(); })
    .then(result => {
      const next = normalize(result.categories);
      const changed = JSON.stringify(next)!==JSON.stringify(data);
      data = next;
      try { localStorage.setItem(key,JSON.stringify({time:Date.now(),data})); } catch (_) {}
      if(changed)listeners.forEach(listener => listener(data)); return data;
    }).catch(() => data).finally(() => clearTimeout(timer));
  window.StoreCategoryCache = {get data(){return data;},ready,subscribe(listener){listeners.add(listener);}};
})();
