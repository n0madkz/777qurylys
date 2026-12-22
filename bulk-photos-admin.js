(() => {
  const panel=document.querySelector('[data-panel="products"]');if(!panel)return;
  const box=document.createElement('section');box.className='admin-form';
  const title=document.createElement('h3');title.textContent='Автозаполнение: бренды, фото и характеристики';
  const status=document.createElement('p');status.setAttribute('role','status');
  const info=document.createElement('p');info.textContent='Фото и характеристики ищутся в интернете по названию товара. Размер, цвет, фасовка и артикул должны совпасть, иначе товар пропускается. Заполненные вами фото и характеристики не меняются. Оставьте админку открытой.';
  box.append(title,info,status);panel.append(box);
  const key='777-bulk-photos-offset-v5-specs';
  let offset=Number(sessionStorage.getItem(key))||0, failures=0, failedRow=0;
  let brandOffset=0, brandUpdated=0, brandUnknown=0, brandSummary='', photosSaved=0, specsSaved=0, photosSkipped=0;
  const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
  // Repeats a failed step three times, then reports why it failed.
  async function request(route,body){
    while(true){
      const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),75000);
      try{
        const response=await fetch('/api/admin/'+route,{method:'POST',credentials:'same-origin',signal:controller.signal,headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});
        const data=await response.json().catch(()=>null);
        if(!response.ok){
          if([429,500,502,503,504].includes(response.status)&&!(response.status===503&&data?.error)){const failure=new TypeError((data?.error||'Сервер не ответил вовремя')+' [код '+response.status+']');failure.status=response.status;throw failure;}
          throw Error(data?.error||(response.status===401?'Войдите в админку заново.':'Ошибка обработки'));
        }
        if(!data)throw new TypeError('Сервер вернул неполный ответ');
        failures=0;status.className='';return data;
      }catch(error){
        if(!(error instanceof TypeError)&&error.name!=='AbortError')throw error;
        const reason=error.name==='AbortError'?'Сервер не ответил за 75 секунд':error.message==='Failed to fetch'?'Нет связи с сайтом':error.message;
        failures++;
        if(error.status===429&&failures>=3){failures=0;throw Error(reason+' Автозаполнение остановлено, найденное сохранено. Когда лимит восстановится, обновите страницу.');}
        // A dead connection keeps waiting; a product the server cannot process is skipped.
        if(reason!=='Нет связи с сайтом'&&failures>=3&&route==='bulk-photos'){failures=0;return {failed:true,reason};}const delay=Math.min(60000,5000*2**Math.min(failures-1,4));
        status.textContent=reason+'. Повторим через '+delay/1000+' сек. ('+(route==='bulk-photos'?'товар '+(offset+1):'бренды')+', попытка '+failures+'). Начинать заново не нужно.';
        status.className='form-status is-error';await pause(delay);
      }finally{clearTimeout(timer);}
    }
  }
  async function run(){
    try{
      while(true){
        status.textContent='Этап 1 из 2 — бренды. Проверено товаров: '+brandOffset+'. Заполнено полей бренда: '+brandUpdated+'. Фотографии пока не загружаются.';
        const data=await request('fill-brands',{offset:brandOffset});
        brandOffset=data.next;brandUpdated+=data.updated;brandUnknown+=data.unknown;
        if(data.done)break;
        await pause(300);
      }
      brandSummary='Бренды: проверено товаров '+brandOffset+', заполнено полей бренда '+brandUpdated+', не распознано '+brandUnknown+'. ';
      document.dispatchEvent(new CustomEvent('product-brands-updated'));
      while(true){
        const data=await request('bulk-photos',{offset});
        if(data.failed){
          failedRow++;photosSkipped++;offset++;sessionStorage.setItem(key,String(offset));
          if(failedRow>=5)throw Error('Пять товаров подряд не обработались. Причина: '+data.reason+'. Автозаполнение остановлено, найденное сохранено.');
          continue;
        }
        failedRow=0;
        if(data.done){sessionStorage.removeItem(key);status.textContent=brandSummary+'За этот запуск: фото '+photosSaved+', характеристики у '+specsSaved+' товаров, пропущено '+photosSkipped+'. Проверка завершена. Обновите таблицу товаров.';return;}
        offset=data.next;sessionStorage.setItem(key,String(offset));
        if(data.photo)photosSaved++;if(data.specs)specsSaved++;if(data.status!=='saved')photosSkipped++;
        status.textContent='Этап 2 из 2 — фото и характеристики. Проверено товаров: '+offset+'. За этот запуск: фото '+photosSaved+', характеристики у '+specsSaved+' товаров. Пропущено: '+photosSkipped+'. '+data.name+' — '+data.reason;
        await pause(data.status==='saved'?1500:700);
      }
    }catch(error){status.textContent=brandSummary+error.message;status.className='form-status is-error';}
  }
  fetch('/api/admin/session',{credentials:'same-origin'}).then(response=>{if(response.ok)run();}).catch(()=>{status.textContent='Не удалось проверить вход. Обновите страницу после восстановления соединения.';});
})();
