(() => {
  const panel=document.querySelector('[data-panel="settings"]');if(!panel)return;
  const form=document.createElement('form');form.className='admin-form promo-admin';
  const heading=document.createElement('h2');heading.textContent='Верхний и главный баннеры';
  const hint=document.createElement('p');hint.className='promo-admin-hint';hint.textContent='Заполните заголовок, и сайт сам соберёт баннер: текст и кнопка слева, фото справа. Если у вас готовая картинка с текстом внутри, оставьте заголовок пустым, и она покажется целиком (верхний баннер 1600 × 200 px, главный 1440 × 600 px). До 8 слайдов в каждом баннере. Изменения появятся на сайте после сохранения.';
  const options=document.createElement('div');options.className='promo-admin-options';
  const autoplay=document.createElement('input');autoplay.type='checkbox';const autoLabel=document.createElement('label');autoLabel.append(autoplay,' Автоматическое перелистывание');
  const interval=document.createElement('input');interval.type='number';interval.min=4;interval.max=30;const intervalLabel=document.createElement('label');intervalLabel.append('Интервал, секунд: ',interval);options.append(autoLabel,intervalLabel);
  const slots=document.createElement('div');slots.className='promo-admin-slots';
  const save=document.createElement('button');save.type='submit';save.className='button button--primary promo-admin-save';save.textContent='Сохранить баннеры';save.disabled=true;
  const status=document.createElement('p');status.setAttribute('role','status');
  form.append(heading,hint,options,slots,save,status);panel.append(form);
  const old=panel.querySelector('.hero-slides-admin');if(old)old.style.display='none';
  let data=null,uploads=0;
  async function request(options={}){const response=await fetch('/api/admin/banners',{credentials:'same-origin',cache:'no-store',...options});const result=await response.json().catch(()=>null);if(!response.ok)throw Error(result?.error||(response.status===413?'Хостинг отклонил размер изображения. Увеличьте лимит запроса в Plesk.':'Не удалось загрузить или сохранить баннеры.'));if(!result)throw Error('Сервер вернул неполный ответ. Повторите попытку.');return result;}
  function message(text,error=false){status.textContent=text;status.className='form-status '+(error?'is-error':'is-success');}
  async function compress(file){
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>15*1024*1024)throw Error('Выберите JPG, PNG или WebP до 15 МБ.');
    const bitmap=await createImageBitmap(file);
    try{
      const canvas=document.createElement('canvas');const scale=Math.min(1,1800/bitmap.width,1200/bitmap.height);canvas.width=Math.round(bitmap.width*scale);canvas.height=Math.round(bitmap.height*scale);canvas.getContext('2d').drawImage(bitmap,0,0,canvas.width,canvas.height);
      let source='';for(let quality=.88;quality>=.4;quality-=.08){source=canvas.toDataURL('image/webp',quality);if(source.length<600000)return source;}
      throw Error('Изображение слишком большое после сжатия. Уменьшите разрешение.');
    }finally{bitmap.close();}
  }
  function render(){
    slots.replaceChildren();autoplay.checked=data.autoplay;interval.value=data.interval;
    for(const slot of ['top','main']){
      const column=document.createElement('section');const title=document.createElement('h3');title.textContent=slot==='top'?'Верхний баннер · 8:1':'Главный баннер · 12:5';column.append(title);
      data[slot].forEach((slide,index)=>{
        const card=document.createElement('article');card.className='promo-admin-card';card.dataset.slot=slot;
        const preview=document.createElement('img');preview.src=slide.image;preview.alt=slide.alt||'Предпросмотр слайда';card.append(preview);
        function field(key,label,type='text'){
          const row=document.createElement('label');row.textContent=label;const input=document.createElement(type==='textarea'?'textarea':'input');if(type!=='textarea')input.type=type;
          if(type==='checkbox')input.checked=slide[key];else input.value=slide[key]||'';
          input.addEventListener('input',()=>{slide[key]=type==='checkbox'?input.checked:input.value;if(key==='image')preview.src=input.value;});row.append(input);card.append(row);return input;
        }
        field('active','Показывать на сайте','checkbox');
        field('title','Заголовок (до 80 символов)').maxLength=80;field('text','Текст под заголовком').maxLength=160;field('button','Надпись на кнопке').maxLength=40;
        const themeRow=document.createElement('label');themeRow.textContent='Цвет баннера';const theme=document.createElement('select');for(const [value,name] of [['orange','Оранжевый'],['dark','Тёмный'],['yellow','Жёлтый'],['light','Светлый']])theme.add(new Option(name,value));theme.value=slide.theme||'orange';theme.onchange=()=>{slide.theme=theme.value;};themeRow.append(theme);card.append(themeRow);
        const imageInput=field('image','Адрес изображения');
        const uploadLabel=document.createElement('label');uploadLabel.textContent='Или загрузить изображение';const upload=document.createElement('input');upload.type='file';upload.accept='image/jpeg,image/png,image/webp';uploadLabel.append(upload);card.append(uploadLabel);
        upload.onchange=async()=>{if(!upload.files[0])return;uploads++;save.disabled=true;upload.disabled=true;try{message('Загружаем изображение…');const image=await compress(upload.files[0]);const result=await request({method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'upload',image})});slide.image=result.image;imageInput.value=result.image;preview.src=result.image;message('Фото загружено. Нажмите «Сохранить баннеры».');}catch(error){message(error.message,true);}finally{uploads--;save.disabled=uploads>0;upload.disabled=false;}};
        field('alt','Описание для незрячих пользователей (на баннере не отображается)');field('href','Ссылка (например catalog.html?category=shop-power)');
        const actions=document.createElement('div');actions.className='promo-admin-actions';
        for(const [label,delta] of [['Выше',-1],['Ниже',1],['Удалить',0]]){const button=document.createElement('button');button.type='button';button.textContent=label;button.disabled=delta!==0&&(index+delta<0||index+delta>=data[slot].length);button.onclick=()=>{if(uploads)return;if(delta===0)data[slot].splice(index,1);else [data[slot][index],data[slot][index+delta]]=[data[slot][index+delta],data[slot][index]];render();};actions.append(button);}
        card.append(actions);column.append(card);
      });
      const add=document.createElement('button');add.type='button';add.className='button button--outline';add.textContent='Добавить слайд';add.disabled=data[slot].length>=8;
      add.onclick=()=>{if(uploads)return;data[slot].push({id:'slide-'+Date.now()+'-'+Math.random().toString(36).slice(2,7),title:'',text:'',button:'Подробнее',theme:'orange',image:'',alt:'',href:'catalog.html',active:true});render();};column.append(add);slots.append(column);
    }
  }
  autoplay.onchange=()=>{if(data)data.autoplay=autoplay.checked;};interval.oninput=()=>{if(data)data.interval=Number(interval.value);};
  form.onsubmit=async event=>{event.preventDefault();if(!data||uploads)return;save.disabled=true;try{const result=await request({method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});data=result.banners;render();message('Баннеры сохранены. Изменения видны после обновления страницы сайта.');}catch(error){message(error.message,true);}finally{save.disabled=false;}};
  request().then(result=>{data=result.banners;render();save.disabled=false;}).catch(error=>message(error.message,true));
})();
