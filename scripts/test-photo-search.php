<?php
require __DIR__ . '/../api/_bootstrap.php';
require __DIR__ . '/../api/photo-search.php';
foreach (['http://example.com/a.jpg', 'file:///tmp/a', 'https://u:p@example.com/a', 'https://example.com:8443/a', "https://example.com/\n"] as $url) {
    if (photo_public_url($url)) throw new Exception('Unsafe URL accepted');
}
if (!photo_public_url('https://example.com/photo.jpg?a=1')) throw new Exception('Valid HTTPS rejected');
foreach (['SERPER_API_KEY','BRAVE_SEARCH_API_KEY','GOOGLE_SEARCH_API_KEY','GOOGLE_SEARCH_ENGINE_ID'] as $key) putenv($key.'=');
if (photo_search_configured()) throw new Exception('Empty configuration accepted');
try { photo_search('Test product'); throw new Exception('Missing configuration accepted'); }
catch (ApiError $error) { if ($error->httpStatus !== 503) throw $error; }
try { photo_download(['url'=>'http://127.0.0.1/a']); throw new Exception('Unsigned URL accepted'); }
catch (ApiError $error) { if ($error->httpStatus !== 400) throw $error; }
putenv('SUPABASE_SERVICE_ROLE_KEY=test-signing-key');
putenv('SERPER_API_KEY=test');
if (!photo_search_configured()) throw new Exception('Serper key ignored');
$sent='';
$found=serper_photo_search('Кисть 01-7-520',function($body) use(&$sent){$sent=$body;return [200,json_encode(['images'=>[
    ['title'=>'Кисть','imageUrl'=>'https://a.kz/1.jpg','thumbnailUrl'=>'https://t.kz/1.jpg','link'=>'https://a.kz/p'],
    ['title'=>'Небезопасная','imageUrl'=>'http://a.kz/2.jpg','thumbnailUrl'=>'https://t.kz/2.jpg','link'=>'https://a.kz/p'],'x']])];})['results'];
if (count($found)!==1 || $found[0]['page']!=='https://a.kz/p' || $found[0]['source']!=='a.kz' || !hash_equals(photo_signature('https://a.kz/1.jpg',$found[0]['expires']),$found[0]['signature'])) throw new Exception('Serper results wrong');
if (json_decode($sent,true)['q']!=='Кисть 01-7-520') throw new Exception('Search must use the product name only');
foreach ([[400,'{"message":"Not enough credits"}',429],[403,'{"message":"Unauthorized."}',503],[429,'',429],[500,'',502],[200,'<html>',502]] as [$status,$body,$expected]) {
    try { serper_photo_search('x',fn()=>[$status,$body]); throw new Exception('Serper failure accepted'); }
    catch (ApiError $error) { if ($error->httpStatus!==$expected) throw $error; }
}
$expires = time() + 60;
$signature = photo_signature('https://example.com/photo.jpg', $expires);
if (hash_equals($signature, photo_signature('https://example.com/other.jpg', $expires))) throw new Exception('Signature not bound to image');
try { photo_download(['url'=>'https://example.com/photo.jpg','expires'=>$expires,'signature'=>'invalid']); throw new Exception('Invalid signature accepted'); }
catch (ApiError $error) { if ($error->httpStatus !== 400) throw $error; }
echo "PASS: URL scheme, credentials and port restrictions; missing API key; Serper results, credits and errors; signed image selection\n";
