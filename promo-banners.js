(() => {
  const safeLink=value=>typeof value==='string' && /^(https:\/\/|\/?[a-z0-9])/i.test(value) && !value.startsWith('//') ? value : 'catalog.html';
  function carousel(root,slides,settings){
    if(!slides.length){root.hidden=true;return;}
    root.hidden=false;root.replaceChildren();root.setAttribute('role','region');root.setAttribute('aria-roledescription','карусель');
    const viewport=document.createElement('div');viewport.className='promo-viewport';
    const track=document.createElement('div');track.className='promo-track';viewport.append(track);
    const panels=slides.map((slide,i)=>{
      const panel=document.createElement('article');panel.className='promo-slide promo-slide--image';panel.setAttribute('role','group');panel.setAttribute('aria-label',(i+1)+' из '+slides.length);
      const image=document.createElement('img');image.src=slide.image;image.alt=slide.alt||slide.title||'';image.decoding='async';image.loading=i?'lazy':'eager';image.width=root.dataset.promo==='top'?1600:1440;image.height=root.dataset.promo==='top'?200:600;
      if(slide.href){const link=document.createElement('a');link.href=safeLink(slide.href);link.append(image);panel.append(link);}else panel.append(image);
      track.append(panel);return panel;
    });
    const controls=document.createElement('div');controls.className='promo-controls';controls.hidden=slides.length<2;
    function button(label,text){const b=document.createElement('button');b.type='button';b.setAttribute('aria-label',label);b.textContent=text;controls.append(b);return b;}
    const prev=button('Предыдущий баннер','←');const counter=document.createElement('span');controls.append(counter);
    const next=button('Следующий баннер','→');const pause=button('Остановить перелистывание','Ⅱ');
    root.append(viewport,controls);
    let index=0,timer=null,paused=false,hover=false,focused=false,touchX=null;
    const motion=matchMedia('(prefers-reduced-motion: reduce)');
    function stop(){clearInterval(timer);timer=null;}
    function start(){stop();if(slides.length>1 && settings.autoplay && !paused && !hover && !focused && !document.hidden && !motion.matches)timer=setInterval(()=>show(index+1),settings.interval*1000);}
    function show(value){index=(value+slides.length)%slides.length;track.style.transform='translateX(-'+index*100+'%)';counter.textContent=(index+1)+' / '+slides.length;panels.forEach((panel,i)=>{panel.inert=i!==index;panel.setAttribute('aria-hidden',String(i!==index));});}
    prev.onclick=()=>{show(index-1);start();};next.onclick=()=>{show(index+1);start();};
    pause.onclick=()=>{paused=!paused;pause.textContent=paused?'▶':'Ⅱ';pause.setAttribute('aria-label',paused?'Продолжить перелистывание':'Остановить перелистывание');pause.setAttribute('aria-pressed',String(paused));start();};
    root.addEventListener('mouseenter',()=>{hover=true;stop();});root.addEventListener('mouseleave',()=>{hover=false;start();});
    root.addEventListener('focusin',()=>{focused=true;stop();});root.addEventListener('focusout',e=>{focused=root.contains(e.relatedTarget);start();});
    viewport.addEventListener('touchstart',e=>{touchX=e.touches[0].clientX;stop();},{passive:true});
    viewport.addEventListener('touchend',e=>{if(touchX!==null){const delta=e.changedTouches[0].clientX-touchX;if(Math.abs(delta)>40)show(index+(delta<0?1:-1));}touchX=null;start();},{passive:true});
    document.addEventListener('visibilitychange',start);motion.addEventListener('change',start);
    show(0);start();
  }
  const roots=[...document.querySelectorAll('[data-promo]')];
  if(roots.length)fetch('/api/banners',{cache:'no-store'}).then(r=>{if(!r.ok)throw Error();return r.json();}).then(data=>{
    for(const root of roots)carousel(root,data.banners[root.dataset.promo]||[],data.banners);
  }).catch(()=>{}); // Static first slides remain usable during an API outage.
  const navigation=document.getElementById('merchCategories');
  if(navigation){
    function render(categories){
      if(!Array.isArray(categories))return;
      const sorted=categories.slice().sort((a,b)=>a.name.localeCompare(b.name,'ru',{numeric:true,sensitivity:'base'}));
      const ids=new Set(sorted.map(c=>c.id));navigation.replaceChildren();
      function link(item){const a=document.createElement('a');a.href='catalog.html?category='+encodeURIComponent(item.id);a.textContent=item.name;return a;}
      function branch(item,seen=new Set()){
        if(seen.has(item.id))return document.createTextNode('');const next=new Set(seen);next.add(item.id);
        const children=sorted.filter(c=>c.parent===item.id);if(!children.length)return link(item);
        const details=document.createElement('details');const summary=document.createElement('summary');summary.textContent=item.name;
        const nested=document.createElement('div');const all=link(item);all.textContent='Все товары раздела';nested.append(all);for(const child of children)nested.append(branch(child,next));details.append(summary,nested);return details;
      }
      for(const item of sorted.filter(c=>!c.parent||!ids.has(c.parent)))navigation.append(branch(item));
    }
    const cache=window.StoreCategoryCache;if(cache?.data)render(cache.data);cache?.ready.then(render);cache?.subscribe(render);
  }
})();
