(() => {
  const search=document.querySelector('[data-panel="products"] .admin-table-tools');if(!search)return;
  const button=document.createElement('button');button.type='button';button.className='table-action';button.textContent='Включить все товары с фото';
  const status=document.createElement('div');status.className='form-status';status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  search.append(button);search.after(status);
  async function call(method){
    const response=await fetch('/api/admin/activate-with-photo',{method,credentials:'same-origin',cache:'no-store'});
    const data=await response.json().catch(()=>null);
    if(!response.ok||!data)throw Error(data?.error||'Сервер не ответил. Попробуйте ещё раз.');
    return data;
  }
  button.addEventListener('click',async()=>{
    button.disabled=true;status.className='form-status';let total=0;
    try{
      status.textContent='Считаем скрытые товары с фото…';
      const {count}=await call('GET');
      if(!count){status.textContent='Все товары с фото уже включены.';return;}
      if(!confirm('Показать покупателям скрытые товары с фото: '+count+' шт.?')){status.textContent='';return;}
      while(true){
        const step=await call('POST');total+=step.updated;
        status.textContent='Включено товаров: '+total+' из '+count+'.';
        if(step.done)break;
      }
      // The table still holds the old list, and saving it would undo this change.
      status.textContent='Готово, включено товаров: '+total+'. Обновляем страницу…';
      setTimeout(()=>location.reload(),1500);
    }catch(error){status.className='form-status is-error';status.textContent=(total?'Включено товаров: '+total+'. ':'')+error.message;}
    finally{button.disabled=false;}
  });
})();
