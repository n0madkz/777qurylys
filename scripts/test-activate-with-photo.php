<?php
declare(strict_types=1);
class ApiError extends RuntimeException{public function __construct(string $m,public int $httpStatus=400){parent::__construct($m);}}
require dirname(__DIR__).'/api/activate-with-photo.php';
$products=[];for($i=0;$i<1300;$i++)$products[]=['id'=>'item-'.$i,'image_path'=>[null,'','auto/a.jpg'][$i%3],'is_active'=>[true,false,null][intdiv($i,3)%3]];
$before=$products;
function rest_path(string $t,string $q):string{return $t.$q;}
function supabase_json(string $m,string $p,mixed $body=null,array $h=[]):array{
    global $products;
    // PostgREST combines repeated filters on one column with AND.
    foreach(['image_path=not.is.null','image_path=neq.&','is_active=not.is.true'] as $f)if(!str_contains($p,$f))throw new Exception('Missing filter '.$f);
    parse_str(parse_url($p,PHP_URL_QUERY),$q);
    $hit=array_filter($products,fn($r)=>(string)$r['image_path']!==''&&$r['is_active']!==true);
    if($m==='GET')return array_values(array_map(fn($r)=>['id'=>$r['id']],array_slice($hit,(int)($q['offset']??0),(int)$q['limit'])));
    if($m!=='PATCH'||$body!==['is_active'=>true])throw new Exception('Only is_active may change');
    $ids=json_decode('['.substr($q['id'],4,-1).']',true);$changed=[];
    foreach($hit as $i=>$r)if(in_array($r['id'],$ids,true)){$products[$i]['is_active']=true;$changed[]=['id'=>$r['id']];}
    return $changed;
}
$expected=count(array_filter($before,fn($r)=>(string)$r['image_path']!==''&&$r['is_active']!==true));
if(hidden_with_photo_count()!==$expected)throw new Exception('count');
$total=0;$steps=0;do{$s=activate_with_photo_step();$total+=$s['updated'];}while(!$s['done']&&++$steps<100);
if($total!==$expected||hidden_with_photo_count()!==0)throw new Exception('total');
foreach($products as $i=>$r){$photo=(string)$before[$i]['image_path']!=='';if($r['is_active']!==($photo?true:$before[$i]['is_active']))throw new Exception('Product without photo changed');}
if(activate_with_photo_step()!==['done'=>true,'updated'=>0])throw new Exception('repeat');
echo "PASS: $expected hidden products with photos activated, products without photos untouched.\n";
