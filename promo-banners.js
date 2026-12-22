(() => {
  const safeLink=value=>typeof value==='string' && /^(https:\/\/|\/?[a-z0-9])/i.test(value) && !value.startsWith('//') ? value : 'catalog.html';
  const icon=path=>'<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'+path+'"/></svg>';
  const icons={prev:icon('m15 5-7 7 7 7'),next:icon('m9 5 7 7-7 7'),pause:icon('M9 6v12M15 6v12'),play:icon('M8 5.5v13l10.5-6.5z')};
  const themes=['orange','dark','yellow','light'];
  function carousel(root,slides,settings){
    if(!slides.length){root.hidden=true;return;}
    root.hidden=false;root.replaceChildren();root.setAttribute('role','region');root.setAttribute('aria-roledescription','карусель');
    const viewport=document.createElement('div');viewport.className='promo-viewport';
    const track=document.createElement('div');track.className='promo-track';viewport.append(track);
    const panels=slides.map((slide,i)=>{
      const panel=document.createElement('article');panel.setAttribute('role','group');panel.setAttribute('aria-label',(i+1)+' из '+slides.length);
      const image=document.createElement('img');image.src=slide.image;image.alt=slide.alt||'';image.decoding='async';image.loading=i?'lazy':'eager';image.width=root.dataset.promo==='top'?1600:1440;image.height=root.dataset.promo==='top'?200:600;
      if(slide.title){
        panel.className='promo-slide promo-slide--split';panel.dataset.theme=themes.includes(slide.theme)?slide.theme:'orange';
        const copy=document.createElement('div');copy.className='promo-copy';
        const title=document.createElement('p');title.className='promo-title';title.textContent=slide.title;copy.append(title);
        if(slide.text){const text=document.createElement('p');text.className='promo-text';text.textContent=slide.text;copy.append(text);}
        if(slide.href){const link=document.createElement('a');link.className='promo-cta';link.href=safeLink(slide.href);link.textContent=slide.button||'Подробнее';copy.append(link);}
        const photo=document.createElement('div');photo.className='promo-photo';
        // Square product shots are shown whole on grey; landscape photos fill the area.
        const fit=()=>photo.classList.toggle('promo-photo--object',slide.image==='assets/banner-paint.webp'||image.naturalWidth<image.naturalHeight*1.25);if(image.complete&&image.naturalWidth)fit();else image.addEventListener('load',fit);
        photo.append(image);panel.append(copy,photo);
      }else{
        panel.className='promo-slide promo-slide--image';
        if(slide.href){const link=document.createElement('a');link.href=safeLink(slide.href);link.append(image);panel.append(link);}else panel.append(image);
      }
      track.append(panel);return panel;
    });
    const controls=document.createElement('div');controls.className='promo-controls';controls.hidden=slides.length<2;
    function button(label,name){const b=document.createElement('button');b.type='button';b.setAttribute('aria-label',label);b.innerHTML=icons[name];controls.append(b);return b;}
    const pause=button('Остановить перелистывание','pause');pause.className='promo-pause';const prev=button('Предыдущий баннер','prev');const counter=document.createElement('span');controls.append(counter);
    const next=button('Следующий баннер','next');
    root.append(viewport,controls);
    // On wide screens the next main slide peeks in from the right edge.
    const wide=matchMedia('(min-width:761px)');const peeks=root.dataset.promo==='main'&&slides.length>1;root.classList.toggle('promo-banner--peek',peeks);
    function place(){const step=peeks&&wide.matches?88:100;track.style.transform='translateX(-'+Math.min(index*step,slides.length*step-100)+'%)';}
    let index=0,timer=null,paused=false,hover=false,focused=false,touchX=null;
    const motion=matchMedia('(prefers-reduced-motion: reduce)');
    function stop(){clearInterval(timer);timer=null;}
    function start(){stop();if(slides.length>1 && settings.autoplay && !paused && !hover && !focused && !document.hidden && !motion.matches)timer=setInterval(()=>show(index+1),settings.interval*1000);}
    function show(value){index=(value+slides.length)%slides.length;place();counter.textContent=(index+1)+'/'+slides.length;panels.forEach((panel,i)=>{panel.inert=i!==index;panel.setAttribute('aria-hidden',String(i!==index));});}
    prev.onclick=()=>{show(index-1);start();};next.onclick=()=>{show(index+1);start();};
    pause.onclick=()=>{paused=!paused;pause.innerHTML=paused?icons.play:icons.pause;pause.setAttribute('aria-label',paused?'Продолжить перелистывание':'Остановить перелистывание');pause.setAttribute('aria-pressed',String(paused));start();};
    root.addEventListener('mouseenter',()=>{hover=true;stop();});root.addEventListener('mouseleave',()=>{hover=false;start();});
    root.addEventListener('focusin',()=>{focused=true;stop();});root.addEventListener('focusout',e=>{focused=root.contains(e.relatedTarget);start();});
    viewport.addEventListener('touchstart',e=>{touchX=e.touches[0].clientX;stop();},{passive:true});
    viewport.addEventListener('touchend',e=>{if(touchX!==null){const delta=e.changedTouches[0].clientX-touchX;if(Math.abs(delta)>40)show(index+(delta<0?1:-1));}touchX=null;start();},{passive:true});
    document.addEventListener('visibilitychange',start);motion.addEventListener('change',start);wide.addEventListener('change',place);
    show(0);start();
  }
  const roots=[...document.querySelectorAll('[data-promo]')];
  if(roots.length)fetch('/api/banners',{cache:'no-store'}).then(r=>{if(!r.ok)throw Error();return r.json();}).then(data=>{
    for(const root of roots)carousel(root,data.banners[root.dataset.promo]||[],data.banners);
  }).catch(()=>{}); // Static first slides remain usable during an API outage.
  const navigation=document.getElementById('merchCategories');
  if(navigation){
    const signature=categories=>JSON.stringify(categories.slice().sort((a,b)=>a.name.localeCompare(b.name,'ru',{numeric:true,sensitivity:'base'})).map(c=>[c.id,c.name,c.parent||'']));
    let rendered=Array.isArray(window.StoreCategorySeed)&&navigation.children.length?signature(window.StoreCategorySeed):'';
    function render(categories){
      if(!Array.isArray(categories))return;
      const nextSignature=signature(categories);if(nextSignature===rendered)return;rendered=nextSignature;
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
