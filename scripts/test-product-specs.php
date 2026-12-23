<?php
declare(strict_types=1);
class ApiError extends RuntimeException{public function __construct(string $m,public int $httpStatus=400){parent::__construct($m);}}
require dirname(__DIR__).'/api/product-brands.php';require dirname(__DIR__).'/api/photo-search.php';require dirname(__DIR__).'/api/bulk-photos.php';require dirname(__DIR__).'/api/product-specs.php';
function check_specs(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$brush='Кисть малярная филеночная дерев.ручка 10мм Ремоколор 01-8-910';
check_specs(specs_page_matches('Кисть филеночная 10 мм РемоКолор 01-8-910','Ремоколор',$brush),'article');
check_specs(!specs_page_matches('Кисть филеночная 5мм РемоКолор 01-8-910','Ремоколор',$brush),'size conflict');
check_specs(!specs_page_matches('Кисть 10мм РемоКолор 01-8-9100','Ремоколор',$brush),'longer article');
$paint='Эмаль ПФ-115 STATUS красная 0,8кг';
check_specs(specs_page_matches('Эмаль ПФ-115 РАДУГА STATUS красная 0,8 кг','STATUS',$paint),'paint');
foreach(['Эмаль ПФ-115 STATUS желтая 0,8кг','Эмаль ПФ-115 STATUS красная 1,8кг','Эмаль ПФ-115 красная 0,8кг','Эмали STATUS'] as $h)check_specs(!specs_page_matches($h,'STATUS',$paint),$h);
check_specs(!specs_page_matches('Автоматический выключатель 2P 63A BA47-63 EKF','EKF','Автоматический выключатель 2P 40A BA47-63 EKF'),'rating');
$html='<title>x</title><h1>'.$paint.'</h1><script type="application/ld+json">{"@type":"Product","additionalProperty":[{"name":"Тип","value":"Эмаль"}]}</script><table><tr><td>Цвет:</td><td>Красный</td></tr><tr><td>Понедельник</td><td>09:00 - 18:00</td></tr><tr><td>Тип доставки</td><td>курьер</td></tr><tr><td>Вес</td><td>450 руб.</td></tr></table><dl><dt>Расход</dt><dd>100&ndash;180 г/м2</dd></dl><ul class="product-props"><li><span>Объем</span><span>0,8 л</span></li></ul>';
$page=specs_from_html($html);
check_specs(array_column($page['specs'],'value','label')===['Тип'=>'Эмаль','Цвет'=>'Красный','Расход'=>'100–180 г/м2','Объем'=>'0,8 л'],json_encode($page,JSON_UNESCAPED_UNICODE));
check_specs(specs_find(['https://a/'],'STATUS',$paint,fn()=>$html)['page']==='https://a/','found');
check_specs(specs_find(['https://a/'],'STATUS',$paint,fn()=>str_replace('Красный','Синий',$html))===null,'colour conflict');

$wrench='Ключ рожковый 19*22мм CrV Сибртех 14329';
$found=specs_find(['https://a/'],'Сибртех',$wrench,fn()=>'<h1>'.$wrench.'</h1><table><tr><td>Размер 1, мм</td><td>17</td></tr><tr><td>Размер 2, мм</td><td>19</td></tr><tr><td>Размер</td><td>19х22</td></tr><tr><td>Форма</td><td>прямой</td></tr><tr><td>Длина в упаковке, мм</td><td>180</td></tr><tr><td>Бренд РАДУГА</td><td>6 шт</td></tr></table>');
check_specs(array_column($found['specs'],'label')===['Размер','Форма'],'foreign size and packaging');

check_specs(specs_search_name('2289 Алмазный диск TDCB-150 C/2 IVT')==='Алмазный диск TDCB-150 C/2 IVT','inner code');
check_specs(specs_search_name('Бита Е 1/4, длина 48мм,8мм (50/500ш)')==='Бита Е 1/4, длина 48мм,8мм','carton');
check_specs(specs_search_name('Плинтус GPX-14 Glanzepol 48шт в уп')==='Плинтус GPX-14 Glanzepol','pack');
check_specs(specs_search_name('Эмаль 1,8кг')==='Эмаль 1,8кг','plain name');
foreach([
    ['Диск алмазный IVT TDCB-150 C/2','IVT','2289 Алмазный диск TDCB-150 C/2 IVT',true],
    ['Диск алмазный IVT TDCB-150 C/3','IVT','2289 Алмазный диск TDCB-150 C/2 IVT',false],
    ['Диск алмазный IVT TDCB-180 C/2','IVT','2289 Алмазный диск TDCB-150 C/2 IVT',false],
    ['Сумка на пояс MATRIX 90241','Matrix','Сумка-пояс одинарная, 7 карманов Matrix 90241',true],
    ['Сумка на пояс MATRIX 90240','Matrix','Сумка-пояс одинарная, 7 карманов Matrix 90241',false],
    ['Сумка на пояс ЗУБР 90241','Matrix','Сумка-пояс одинарная, 7 карманов Matrix 90241',false],
    ['Валик RemoColor Велюр 180 мм','Ремоколор','Валик велюр 180мм Ремоколор',true],
    ['Плинтус Glanzepol GP-91','Glanzepol','Потолочный плинтус Glanzepol GP-9',false],
    ['Выключатель автоматический EKF BA47-63 2P 63A','EKF','Автоматический выключатель 2P 40A BA47-63 EKF',false],
    ['Краска резиновая Dali белая 6кг','Dali','Краска резиновая серый Dali 6кг',false],
    ['Лак акриловый для мебели 2л','','Лак акриловый для мебели и паркета 2л',false],
] as [$h,$b,$n,$ok])check_specs(specs_page_matches($h,$b,$n)===$ok,'match: '.$h);

// The whole step against an in-memory product.
function config_value(string $k):string{return $k==='BRAVE_SEARCH_API_KEY'?'test':'';}
function text_value(mixed $v,int $l=3000):string{return mb_substr(trim((string)$v),0,$l);}
function json_value(mixed $v,array $f=[]):array{return is_array($v)?$v:$f;}
function json_object_value(mixed $v):object{return (object)$v;}
function rest_path(string $t,string $q=''):string{return $t.$q;}
function supabase_json(string $m,string $p,mixed $body=null,array $h=[]):mixed{global $row,$patches;if($m==='GET')return [$row];$patches[]=[$p,$body];return [];}
$patches=[];$row=['id'=>'1','name'=>$paint,'brand'=>'STATUS','sku'=>'','image_path'=>'own.jpg','specifications'=>[['label'=>'Вес','value'=>'1']],'metadata'=>[]];
check_specs(bulk_photo_step(0)['status']==='skipped'&&!$patches,'filled product untouched');
$row['specifications']=[];$row['metadata']=['auto_specs_check'=>['identity'=>'v2:'.hash('sha256',$paint),'at'=>gmdate('c')]];
check_specs(bulk_photo_step(0)['reason']==='Уже проверен недавно'&&!$patches,'recent check must not spend a search');
check_specs(specs_from_html('<script type="application/ld+json">{"@graph":"x"}</script><h1>a</h1>')['specs']===[],'odd JSON-LD');
check_specs(specs_find(['https://bad/','https://a/'],'STATUS',$paint,fn($u)=>$u==='https://bad/'?throw new RuntimeException('x'):$html)['page']==='https://a/','broken page skipped');
echo "PASS: page identity, property filtering, conflicts, and preservation of filled products.\n";
