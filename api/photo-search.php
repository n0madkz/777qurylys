<?php
declare(strict_types=1);

function photo_public_url(string $url): bool {
    $parts = parse_url($url);
    return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
        && !isset($parts['user']) && !isset($parts['pass'])
        && (!isset($parts['port']) || $parts['port'] === 443)
        && !preg_match('/[\x00-\x20\x7f]/', $url);
}
function photo_signature(string $url, int $expires): string {
    return hash_hmac('sha256', $expires . "\n" . $url, supabase_key());
}
function photo_search_configured(): bool {
    return config_value('SERPER_API_KEY')!=='' || config_value('BRAVE_SEARCH_API_KEY')!==''
        || (config_value('GOOGLE_SEARCH_API_KEY')!=='' && config_value('GOOGLE_SEARCH_ENGINE_ID')!=='');
}
/** Serper is used first; Brave or Google takes over when its credits run out. */
function photo_search(string $query, ?callable $serper=null): array {
    if (config_value('SERPER_API_KEY')==='') return photo_search_fallback($query);
    try { return serper_photo_search($query,$serper); }
    catch (ApiError $error) {
        $hasFallback=config_value('BRAVE_SEARCH_API_KEY')!=='' || (config_value('GOOGLE_SEARCH_API_KEY')!=='' && config_value('GOOGLE_SEARCH_ENGINE_ID')!=='');
        if ($error->httpStatus!==429 || !$hasFallback) throw $error;
        try { return photo_search_fallback($query); }
        catch (ApiError $second) { throw new ApiError($error->getMessage().' Запасной поиск: '.$second->getMessage(),$second->httpStatus); }
    }
}

function serper_photo_search(string $query, ?callable $send=null): array {
    $query=text_value($query,350);
    if ($query==='') throw new ApiError('Введите название товара',400);
    $send??=function(string $body): array {
        if (!function_exists('curl_init')) throw new ApiError('Для поиска требуется PHP cURL.',503);
        $curl=curl_init('https://google.serper.dev/images');
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-KEY: '.config_value('SERPER_API_KEY')]]);
        $answer=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
        return [$status,(string)$answer];
    };
    // Ten results cost one credit.
    [$status,$answer]=$send(json_encode(['q'=>$query,'gl'=>'kz','hl'=>'ru','num'=>10],JSON_UNESCAPED_UNICODE));
    $data=json_decode($answer,true);$message=is_array($data)&&is_string($data['message']??null)?$data['message']:'';
    if ($status===402 || stripos($message,'credit')!==false) throw new ApiError('Запросы Serper закончились. Пополните их в кабинете serper.dev.',429);
    if (in_array($status,[401,403],true)) throw new ApiError('Serper не принял ключ. Проверьте SERPER_API_KEY на сервере.',503);
    if ($status===429) throw new ApiError('Serper ограничил частоту запросов (код 429).',429);
    if ($status!==200) throw new ApiError('Поиск Serper не ответил (код '.$status.').',502);
    if (!is_array($data) || !is_array($data['images']??null)) throw new ApiError('Некорректный ответ Serper',502);
    $results=[];$expires=time()+900;
    foreach (array_slice($data['images'],0,12) as $item) {
        if (!is_array($item)) continue;
        $url=(string)($item['imageUrl']??'');$page=(string)($item['link']??'');$thumbnail=(string)($item['thumbnailUrl']??'');
        if (!photo_public_url($url) || !photo_public_url($page) || !photo_public_url($thumbnail)) continue;
        $results[]=['url'=>$url,'page'=>$page,'thumbnail'=>$thumbnail,'title'=>text_value($item['title']??'Фото товара',200),
            'source'=>(string)parse_url($page,PHP_URL_HOST),'expires'=>$expires,'signature'=>photo_signature($url,$expires)];
    }
    return ['results'=>$results];
}

function photo_search_fallback(string $query): array {
    if (config_value('BRAVE_SEARCH_API_KEY')==='' && config_value('GOOGLE_SEARCH_API_KEY')!=='' && config_value('GOOGLE_SEARCH_ENGINE_ID')!=='') return google_photo_search($query);
    $key = config_value('BRAVE_SEARCH_API_KEY');
    if ($key === '') throw new ApiError('Поиск внутри админки пока не подключён. Можно открыть поиск в интернете ниже.', 503);
    $query = text_value($query, 350);
    if ($query === '') throw new ApiError('Введите название товара', 400);
    if (count(preg_split('/\s+/u', $query) ?: []) > 50) throw new ApiError('Сократите запрос до 50 слов', 400);
    $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 15, 'ignore_errors' => true,
        'header' => "Accept: application/json\r\nX-Subscription-Token: " . $key]]);
    $url = 'https://api.search.brave.com/res/v1/images/search?' . http_build_query([
        'q' => $query, 'count' => 12, 'safesearch' => 'strict', 'search_lang' => 'ru', 'spellcheck' => 'false'
    ]);
    if (function_exists('curl_init')) {
        $curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Accept: application/json','X-Subscription-Token: '.$key]]);
        $body=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    } else {
        $body=@file_get_contents($url,false,$context);
        $status=response_status($http_response_header ?? []);
    }
    if ($status === 402) throw new ApiError('Brave сообщает, что оплаченные запросы закончились (код 402). Пополните баланс или тариф в кабинете Brave.', 429);
    if (in_array($status,[401,403,422],true)) throw new ApiError('Brave не принял ключ или Images Search недоступен в вашем тарифе. Проверьте BRAVE_SEARCH_API_KEY на сервере.',503);
    if ($status === 429) throw new ApiError('Brave ограничил поиск (код 429): закончился лимит запросов тарифа или запросы идут слишком часто.', 429);
    if ($status !== 200 || $body === false) throw new ApiError('Поиск Brave не ответил (код '.(int)$status.'). Проверьте подключение и тариф API.', 502);
    $data = json_decode($body, true);
    if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) throw new ApiError('Некорректный ответ поиска', 502);
    $results = []; $expires = time() + 900;
    foreach (array_slice($data['results'], 0, 12) as $item) {
        $url = (string)($item['properties']['url'] ?? '');
        $page = (string)($item['url'] ?? '');
        $thumbnail = (string)($item['thumbnail']['src'] ?? '');
        if (!photo_public_url($url) || !photo_public_url($page) || !photo_public_url($thumbnail)) continue;
        $results[] = ['url' => $url, 'page' => $page, 'thumbnail' => $thumbnail,
            'title' => text_value($item['title'] ?? 'Фото товара', 200),
            'source' => (string)parse_url($page, PHP_URL_HOST), 'expires' => $expires,
            'signature' => photo_signature($url, $expires)];
    }
    return ['results' => $results];
}

function google_photo_search(string $query): array {
    $key=config_value('GOOGLE_SEARCH_API_KEY');$engine=config_value('GOOGLE_SEARCH_ENGINE_ID');
    if ($key==='' || $engine==='') throw new ApiError('Не настроен действующий доступ Google Custom Search API.',503);
    $url='https://customsearch.googleapis.com/customsearch/v1?'.http_build_query(['key'=>$key,'cx'=>$engine,'q'=>text_value($query,350),'searchType'=>'image','num'=>10,'safe'=>'active']);
    if (!function_exists('curl_init')) throw new ApiError('Для поиска требуется PHP cURL.',503);
    $curl=curl_init($url);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15]);
    $body=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    if ($status===403) throw new ApiError('Google отказал в доступе. Custom Search JSON API закрыт для новых клиентов; проверьте действующий проект и разрешения.',503);
    if ($status===429) throw new ApiError('Лимит Google Search API исчерпан. Автозагрузка остановлена.',429);
    if ($status!==200 || !$body) throw new ApiError('Google Search API недоступен. Автозагрузка остановлена.',502);
    $data=json_decode($body,true);$results=[];$expires=time()+900;
    if (!is_array($data)) throw new ApiError('Некорректный ответ Google.',502);
    foreach($data['items']??[] as $item){
        $url=(string)($item['link']??'');$page=(string)($item['image']['contextLink']??'');$thumbnail=(string)($item['image']['thumbnailLink']??'');
        if (!photo_public_url($url)||!photo_public_url($page)||!photo_public_url($thumbnail))continue;
        $results[]=['url'=>$url,'page'=>$page,'thumbnail'=>$thumbnail,'title'=>text_value($item['title']??'',200),'source'=>(string)parse_url($page,PHP_URL_HOST),'expires'=>$expires,'signature'=>photo_signature($url,$expires)];
    }
    return ['results'=>$results];
}

function photo_download(array $body): never {
    $url = (string)($body['url'] ?? ''); $expires = (int)($body['expires'] ?? 0);
    if (!photo_public_url($url) || $expires < time() || $expires > time() + 900
        || !hash_equals(photo_signature($url, $expires), (string)($body['signature'] ?? ''))) {
        throw new ApiError('Результат устарел. Повторите поиск.', 400);
    }
    $photo = photo_fetch_image($url);
    header('Content-Type: ' . $photo['mime']); header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff'); echo $photo['bytes']; exit;
}

function photo_fetch_image(string $url, int $timeout = 20): array {
    if (!photo_public_url($url)) throw new ApiError('Некорректный адрес фото',422);
    if (!function_exists('curl_init')) throw new ApiError('На сервере требуется PHP cURL', 503);
    $host = (string)parse_url($url, PHP_URL_HOST);
    // Resolve first, reject private/reserved addresses, then pin cURL to that IP.
    // Redirects are disabled, preventing downloads from reaching internal services.
    if (filter_var($host, FILTER_VALIDATE_IP)) $addresses = [$host];
    else $addresses = gethostbynamel($host) ?: [];
    if (!$addresses) throw new ApiError('Не удалось найти сервер изображения', 422);
    foreach ($addresses as $address) if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        throw new ApiError('Адрес изображения недоступен для загрузки', 422);
    }
    $bytes = ''; $tooLarge = false; $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_PROXY => '',
        CURLOPT_RESOLVE => [$host . ':443:' . $addresses[0]],
        CURLOPT_USERAGENT => '777qurylys product photo importer',
        CURLOPT_WRITEFUNCTION => function($handle, string $chunk) use (&$bytes, &$tooLarge): int {
            if (strlen($bytes) + strlen($chunk) > 10 * 1024 * 1024) { $tooLarge = true; return 0; }
            $bytes .= $chunk; return strlen($chunk);
        }]);
    $ok = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); curl_close($curl);
    if ($tooLarge) throw new ApiError('Фото больше 10 МБ. Выберите другое.', 422);
    if ($ok === false || $status !== 200) throw new ApiError('Источник не разрешил загрузку. Выберите другое фото или загрузите файл вручную.', 422);
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)
        || $info[0] * $info[1] > 40000000) throw new ApiError('Нужен JPG, PNG или WebP до 40 мегапикселей', 422);
    return ['bytes'=>$bytes,'mime'=>$info['mime']];
}
