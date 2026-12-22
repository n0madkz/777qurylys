<?php
require dirname(__DIR__).'/api/_bootstrap.php';
require dirname(__DIR__).'/api/promo-banners.php';
function internal_storage_path(string $source,string $bucket):string{return $source;}
function check_promo(bool $ok):void{if(!$ok)throw new RuntimeException('Banner test failed');}
check_promo(promo_link('catalog.html?category=shop-power'));
check_promo(promo_link('https://example.com/offer'));
foreach(['javascript:alert(1)','//evil.com','data:text/html,test','../private','https://example.com/\\evil'] as $url)check_promo(!promo_link($url));
$data=promo_validate(promo_defaults());
$data['top'][0]['active']=false;
check_promo(count(promo_client($data)['top'])===1);
check_promo(count(promo_client($data,false)['top'])===2);
$data['interval']=1;check_promo(promo_validate($data)['interval']===4);
$data['main']=array_fill(0,9,$data['main'][0]);
try{promo_validate($data);throw new RuntimeException('Too many slides accepted');}catch(ApiError $error){check_promo($error->httpStatus===400);}
$data=promo_defaults();$data['main'][0]['href']='javascript:alert(1)';
try{promo_validate($data);throw new RuntimeException('Script URL accepted');}catch(ApiError $error){check_promo($error->httpStatus===400);}
$data=promo_defaults();$data['main'][0]['image']='data:text/html,bad';
try{promo_validate($data);throw new RuntimeException('Unsafe image accepted');}catch(ApiError $error){check_promo($error->httpStatus===400);}
$path=sys_get_temp_dir().'/777-banner-test-'.bin2hex(random_bytes(8)).'.json';putenv('BANNERS_DATA_PATH='.$path);
try{
    check_promo(promo_read()['version']===0);$data=promo_defaults();$data['version']=4;file_put_contents($path,json_encode($data));check_promo(promo_read()['version']===4);
    $data['main'][0]['alt']='Новый основной баннер';$data['top'][0]['active']=false;
    $saved=promo_save($data)['banners'];check_promo($saved['version']===5);check_promo(promo_read()['main'][0]['alt']==='Новый основной баннер');
    check_promo($saved['main'][0]['imageOnly']===false&&$saved['main'][0]['title']!==''&&$saved['main'][0]['theme']==='orange');
    $plain=promo_defaults();$plain['main'][0]=['image'=>'assets/logo.png','theme'=>'"><script>'];$plain=promo_validate($plain)['main'][0];
    check_promo($plain['imageOnly']===true&&$plain['title']===''&&$plain['theme']==='orange');
    check_promo(count(promo_client(promo_read())['top'])===1);
    try{promo_save($data);throw new RuntimeException('Stale edit accepted');}catch(ApiError $error){check_promo($error->httpStatus===409);}
}finally{if(is_file($path))unlink($path);}
echo "PASS: banner defaults, formats, inactive slides, URL safety, interval limits and persistence reads.\n";
