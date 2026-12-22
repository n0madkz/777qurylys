<?php
declare(strict_types=1);
function promo_defaults(): array {
    return ['version'=>0,'interval'=>6,'autoplay'=>true,'top'=>[
        ['id'=>'top-request','title'=>'Соберём заказ по вашей смете','text'=>'Пришлите список материалов, менеджер подготовит расчёт','button'=>'Отправить список','theme'=>'yellow','href'=>'request.html','image'=>'assets/building-materials-hero.webp','alt'=>'','active'=>true,'imageOnly'=>false],
        ['id'=>'top-paint','title'=>'Краски и эмали','text'=>'Для металла, дерева и стен','button'=>'Смотреть краски','theme'=>'dark','href'=>'catalog.html?category=shop-paint','image'=>'assets/banner-paint.webp','alt'=>'','active'=>true,'imageOnly'=>false]
    ],'main'=>[
        ['id'=>'main-store','title'=>'Всё для стройки в одном месте','text'=>'Материалы, инструмент и крепёж в Атырау','button'=>'Открыть каталог','theme'=>'orange','href'=>'catalog.html','image'=>'assets/building-materials-hero.webp','alt'=>'','active'=>true,'imageOnly'=>false],
        ['id'=>'main-tools','title'=>'Инструмент для ремонта','text'=>'Для дома и работы на объекте','button'=>'Выбрать инструмент','theme'=>'dark','href'=>'catalog.html?category=shop-power','image'=>'assets/product-drill.jpg','alt'=>'','active'=>true,'imageOnly'=>false]
    ]];
}
function promo_path(): string { return config_value('BANNERS_DATA_PATH') ?: dirname(__DIR__,2).'/.777-banners.json'; }
function promo_read(): array {
    $path=promo_path();if(!is_file($path))return promo_defaults();
    $handle=fopen($path,'r');if(!$handle)throw new ApiError('Не удалось прочитать баннеры',500);
    try{flock($handle,LOCK_SH);$data=json_decode(stream_get_contents($handle),true);if(!is_array($data))throw new ApiError('Не удалось прочитать баннеры',500);return $data;}
    finally{flock($handle,LOCK_UN);fclose($handle);}
}
function promo_link(string $link): bool {
    return $link==='' || (bool)preg_match('#^(?:https://[a-z0-9][^\s\\\\]*|(?:/)?[a-z0-9][a-z0-9_./?=&%+\#-]*)$#i',$link) && !str_starts_with($link,'//') && !str_contains($link,'..');
}
function promo_validate(array $input): array {
    $result=['version'=>max(0,(int)($input['version']??0)),'interval'=>max(4,min(30,(int)($input['interval']??6))),'autoplay'=>bool_value($input['autoplay']??true,true)];
    foreach(['top','main'] as $slot){
        if(!isset($input[$slot]) || !is_array($input[$slot]) || count($input[$slot])>8)throw new ApiError('Можно добавить до 8 слайдов в каждый баннер',400);
        $result[$slot]=[];
        foreach($input[$slot] as $slide){
            if(!is_array($slide))throw new ApiError('Некорректный слайд',400);
            $image=internal_storage_path(text_value($slide['image']??'',3000),'hero-images');
            if($image!=='' && (str_starts_with($image,'data:') || (!preg_match('#^(https://|assets/)#',$image)&&!storage_path_valid($image))))throw new ApiError('Загрузите изображение баннера или укажите HTTPS-ссылку',400);
            $href=text_value($slide['href']??'',1000);if(!promo_link($href))throw new ApiError('Ссылка должна вести на страницу сайта или начинаться с https://',400);
            if($image==='' && bool_value($slide['active']??true,true))throw new ApiError('Загрузите изображение для каждого включённого слайда',400);
            $title=text_value($slide['title']??'',80);$theme=(string)($slide['theme']??'');
            $result[$slot][]=['id'=>text_value($slide['id']??bin2hex(random_bytes(6)),80),'image'=>$image,'alt'=>text_value($slide['alt']??'',300),'href'=>$href,'active'=>bool_value($slide['active']??true,true),'imageOnly'=>$title==='','title'=>$title,'text'=>text_value($slide['text']??'',160),'button'=>text_value($slide['button']??'',40),'theme'=>in_array($theme,['orange','dark','yellow','light'],true)?$theme:'orange'];
        }
    }return $result;
}
function promo_client(array $data,bool $public=true): array {
    foreach(['top','main'] as $slot){if($public)$data[$slot]=array_values(array_filter($data[$slot],fn($s)=>$s['active']));foreach($data[$slot] as &$slide){$source=$slide['image']==='assets/building-materials-hero.png'?'assets/building-materials-hero.webp':$slide['image'];$slide['image']=storage_source($source,'hero-images');}unset($slide);}return $data;
}
function promo_admin(string $method): array {
    admin_required();if($method==='GET')return ['banners'=>promo_client(promo_read(),false)];
    require_method('POST');$body=request_json();
    if(($body['action']??'')==='upload'){
        $source=(string)($body['image']??'');if(!str_starts_with($source,'data:image/'))throw new ApiError('Нужно изображение',400);
        $path=persist_image_source($source,'hero-images','promo/'.bin2hex(random_bytes(12)));return ['image'=>storage_source($path,'hero-images')];
    }
    return promo_save($body);
}
function promo_save(array $body): array {
    $data=promo_validate($body);$path=promo_path();$handle=fopen($path,'c+');if(!$handle)throw new ApiError('Нет прав на сохранение баннеров',500);
    try{
        flock($handle,LOCK_EX);$current=json_decode(stream_get_contents($handle),true)?:promo_defaults();
        if($data['version']!==($current['version']??0))throw new ApiError('Баннеры изменены в другой вкладке. Обновите редактор.',409);
        $data['version']++;$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);rewind($handle);ftruncate($handle,0);if(fwrite($handle,$json)!==strlen($json))throw new ApiError('Не удалось сохранить баннеры',500);fflush($handle);@chmod($path,0600);
    }finally{flock($handle,LOCK_UN);fclose($handle);}
    return ['ok'=>true,'banners'=>promo_client($data,false)];
}
