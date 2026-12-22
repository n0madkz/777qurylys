<?php
declare(strict_types=1);

/** Colour stems: a page about another colour describes another product. */
function specs_colours(string $text): array {
    $text=mb_strtolower(str_replace('ё','е',$text),'UTF-8');$found=[];
    foreach(['бел','черн','красн','син','голуб','желт','зелен','коричнев','серый','сера','серо','серебр','оранж','бежев','вишнев','шоколад','розов','фиолет','бесцвет','прозрачн','золот'] as $stem)
        if(preg_match('/(?<!\pL)'.$stem.'/u',$text))$found[]=in_array($stem,['серый','сера','серо'],true)?'сер':$stem;
    return array_values(array_unique($found));
}

function specs_numbers(string $text): array {
    preg_match_all('/\d+(?:[.,]\d+)?/u',$text,$matches);
    return array_values(array_unique(array_map(fn($value)=>(string)(float)str_replace(',','.',$value),$matches[0])));
}

/** Does this page heading describe exactly the product from the catalogue name? */
function specs_page_matches(string $heading,string $brand,string $name): bool {
    $compact=fn($value)=>mb_strtolower(preg_replace('/[^\pL\pN]/u','',$value),'UTF-8');
    if($heading==='')return false;
    foreach(array_diff(specs_colours($name),specs_colours($heading)) as $missing)return false;
    // The same unit with another value means another size or pack.
    $unit=fn($measure)=>preg_replace('/^[\d.]+/','',$measure);$other=bulk_photo_measures($heading);
    foreach(bulk_photo_measures($name) as $measure)
        if(!in_array($measure,$other,true) && in_array($unit($measure),array_map($unit,$other),true))return false;
    // A full manufacturer article such as 01-7-520 identifies the product.
    if(preg_match('/(?<![\d-])\d{1,3}-\d{1,3}-\d{2,4}(?![\d-])/',$name,$article))
        return (bool)preg_match('/(?<![\d-])'.preg_quote($article[0],'/').'(?![\d-])/',$heading);
    if($brand!=='' && !str_contains($compact($heading),$compact($brand)))return false;
    if(array_diff(specs_numbers($name),specs_numbers($heading)))return false;
    $words=array_values(array_diff(bulk_photo_name_words($name),bulk_photo_name_words($brand)));
    if(count($words)<2 || ($brand==='' && count($words)<3))return false;
    $common=count(array_intersect($words,bulk_photo_name_words($heading)));
    return $common>=2 && $common/count($words)>=($brand===''?1:0.6);
}

function specs_clean(string $text): string {
    $text=html_entity_decode($text,ENT_QUOTES|ENT_HTML5,'UTF-8');
    return trim(preg_replace('/[\s\x{00a0}]+/u',' ',$text)??'');
}

/** Only product properties pass: no prices, delivery, schedules or shop details. */
function specs_row(string $label,string $value): ?array {
    $label=rtrim(specs_clean($label),' :?');$value=trim(specs_clean($value),' ;:');
    $length=mb_strlen($label,'UTF-8');
    if($length<3||$length>50||$value===''||mb_strlen($value,'UTF-8')>80)return null;
    if(!preg_match('/^(?:материал|цвет|размер|габарит|длин|ширин|высот|глубин|диаметр|толщин|вес|масса|об[ъь]?ем|емкост|мощност|(?:номинальн|рабоч|максимальн|минимальн|входн)\pL* (?:напряж|ток|мощност|давлен|температур|частот)|напряжен|ток(?: |$|,)|частот|расход|время высых|время полн|разбав|растворит|способ нанес|назначен|(?:область|место|сфера) применен|применен|тип|вид|марка|комплект|страна|производител|бренд|торговая марка|серия|модель|степень|класс|цокол|(?:диапазон|температур)|количеств|кол-во|число|обор|скорост|давлен|резьб|зернист|срок годн|состав|основа|щетин|ворс|рукоят|ручк|покрыти|глян|блеск|поверхност|фасовк|форма|сечени|световой|цветовая|адгез|прочност|удлинен|плотност|теплопровод|хвостовик|посадочн|монтаж|установк|подключ|изоляц|укрывист|основание|связующ|шаг|угол|крепеж|кабел|патрон|энерги|разрешен|ral)/iu',$label))return null;
    // Packaging sizes and glued cells are not properties of the product itself.
    if(preg_match('/упаков|объ?[её]мный вес|\d{3}|[;=]|^размер \d|^(?:бренд|производитель) (?!товара)/iu',$label))return null;
    if(preg_match('/достав|оплат|цен[аыу]|скидк|магазин|склад|налич|продав|заказ|отзыв|рейтинг|гарант|возврат|товар|раздел|категор/iu',$label))return null;
    if(preg_match('/₽|₸|руб|(?<!\pL)тг(?!\pL)|тенге|достав|самовывоз|уточн|налич|https?:|www\.|@|\d{1,2}:\d{2}|\+7|заказ|подробн|^(?:-|—|нет данных|не указан\pL*)$/iu',$value))return null;
    if(!preg_match('/[\pL\pN]/u',$value)||mb_strtolower($label,'UTF-8')===mb_strtolower($value,'UTF-8'))return null;
    return ['label'=>mb_strtoupper(mb_substr($label,0,1,'UTF-8'),'UTF-8').mb_substr($label,1,null,'UTF-8'),'value'=>$value];
}

function specs_utf8(string $html,string $contentType=''): string {
    if(preg_match('/charset=["\']?\s*([a-z0-9-]+)/i',$contentType.' '.substr($html,0,4000),$match) && preg_match('/^(?:windows-1251|cp1251|koi8-r)$/i',$match[1])){
        $converted=@iconv($match[1],'UTF-8//IGNORE',$html);if($converted!==false)$html=$converted;
    }
    return mb_check_encoding($html,'UTF-8')?$html:(string)@iconv('UTF-8','UTF-8//IGNORE',$html);
}

/** @return array{headings:array<int,string>,specs:array<int,array{label:string,value:string}>} */
function specs_from_html(string $html): array {
    $empty=['headings'=>[],'specs'=>[]];
    if($html===''||!class_exists('DOMDocument'))return $empty;
    $document=new DOMDocument();$previous=libxml_use_internal_errors(true);
    $loaded=$document->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_COMPACT);
    libxml_clear_errors();libxml_use_internal_errors($previous);
    if(!$loaded)return $empty;
    $xpath=new DOMXPath($document);$rows=[];
    $add=function(string $label,string $value) use(&$rows):void{
        $row=specs_row($label,$value);if(!$row)return;
        $key=mb_strtolower($row['label'],'UTF-8');if(!isset($rows[$key]))$rows[$key]=$row;
    };
    $h1=$xpath->query('//h1');$headings=[];
    if($h1->length===1)$headings[]=specs_clean($h1->item(0)->textContent);
    $title=$xpath->query('//title')->item(0);if($title)$headings[]=specs_clean($title->textContent);
    foreach($xpath->query('//script[contains(@type,"ld+json")]') as $script){
        $data=json_decode($script->textContent,true);if(!is_array($data))continue;
        foreach(array_merge([$data],array_is_list($data)?$data:[],is_array($data['@graph']??null)?$data['@graph']:[]) as $node)
            if(is_array($node) && ($node['@type']??'')==='Product')
                foreach((array)($node['additionalProperty']??[]) as $property)
                    if(is_array($property)&&is_scalar($property['name']??null)&&is_scalar($property['value']??null))$add((string)$property['name'],(string)$property['value']);
    }
    foreach(iterator_to_array($xpath->query('//script|//style|//noscript|//nav|//footer|//select')) as $node)$node->parentNode?->removeChild($node);
    foreach($xpath->query('//tr[count(td|th)=2]') as $row){$cells=$xpath->query('td|th',$row);$add($cells->item(0)->textContent,$cells->item(1)->textContent);}
    foreach($xpath->query('//dt') as $term){$value=$xpath->query('following-sibling::*[1][self::dd]',$term)->item(0);if($value)$add($term->textContent,$value->textContent);}
    $lower='translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")';$classes=[];
    foreach(['charact','propert','prop','spec','param','attr','feature','harakter','option'] as $word)$classes[]='contains('.$lower.',"'.$word.'")';
    foreach($xpath->query('//*[self::li or self::div][count(*)=2]['.implode(' or ',$classes).' or ../@class['.str_replace('@class','.',implode(' or ',$classes)).']]') as $row){
        $cells=$xpath->query('*',$row);$add($cells->item(0)->textContent,$cells->item(1)->textContent);
    }
    return ['headings'=>array_values(array_filter($headings)),'specs'=>array_slice(array_values($rows),0,14)];
}

/** Public HTTPS pages only, with the same address checks as the photo loader. */
function specs_fetch_page(string $url,int $timeout=8): string {
    if(!function_exists('curl_init'))return '';
    $deadline=time()+$timeout;
    for($hop=0;$hop<3;$hop++){
        $timeout=$deadline-time();if($timeout<1)return '';
        if(!photo_public_url($url))return '';
        $host=(string)parse_url($url,PHP_URL_HOST);
        $addresses=filter_var($host,FILTER_VALIDATE_IP)?[$host]:(gethostbynamel($host)?:[]);
        if(!$addresses)return '';
        foreach($addresses as $address)if(!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return '';
        $bytes='';$curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>$timeout,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',
            CURLOPT_RESOLVE=>[$host.':443:'.$addresses[0]],CURLOPT_ENCODING=>'',CURLOPT_HTTPHEADER=>['Accept: text/html','Accept-Language: ru'],
            CURLOPT_USERAGENT=>'777qurylys product photo importer',
            CURLOPT_WRITEFUNCTION=>function($handle,string $chunk) use(&$bytes):int{if(strlen($bytes)+strlen($chunk)>2*1024*1024)return 0;$bytes.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$type=(string)curl_getinfo($curl,CURLINFO_CONTENT_TYPE);$next=(string)curl_getinfo($curl,CURLINFO_REDIRECT_URL);curl_close($curl);
        if(in_array($status,[301,302,303,307,308],true)&&$next!==''){$url=$next;continue;}
        return $ok!==false&&$status===200&&($type===''||stripos($type,'html')!==false)?specs_utf8($bytes,$type):'';
    }
    return '';
}

/** Reads pages in order and returns the first one that is certainly this product. */
function specs_find(array $pages,string $brand,string $name,?callable $fetch=null,?int $deadline=null): ?array {
    $fetch??=specs_fetch_page(...);$deadline=min($deadline??PHP_INT_MAX,time()+18);
    foreach(array_slice(array_values(array_unique($pages)),0,4) as $url){
        if(time()>=$deadline)break;
        // A malformed foreign page must never stop the whole catalogue.
        try{$page=specs_from_html($fetch($url));}catch(Throwable $error){error_log('[777 specs] '.$url.' '.$error->getMessage());continue;}
        $colours=specs_colours($name);
        if(count($page['specs'])<2)continue;
        // The visible heading is decisive; the browser title is used without it.
        if(!specs_page_matches($page['headings'][0]??'',$brand,$name))continue;
        foreach($page['specs'] as $row)
            if($colours && preg_match('/^цвет(?!ов)/iu',$row['label']) && specs_colours($row['value']) && !array_intersect($colours,specs_colours($row['value'])))continue 2;
        // Shops copy cards between sizes: a size absent from our name is not trusted.
        $numbers=specs_numbers($name);
        $specs=array_values(array_filter($page['specs'],fn($row)=>!$numbers||!preg_match('/^размер/iu',$row['label'])||!array_diff(specs_numbers($row['value']),$numbers)));
        if(count($specs)>=2)return ['page'=>$url,'specs'=>$specs];
    }
    return null;
}
