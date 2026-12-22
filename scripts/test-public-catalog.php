<?php
require dirname(__DIR__).'/api/public-catalog.php';
$source=bin2hex(random_bytes(8));$calls=[];
function supabase_url():string{global $source;return 'https://test-'.$source.'.invalid';}
function rest_path($table,$query){return $table.$query;}
function product_client(array $row):array{return array_merge($row['metadata'],$row);}
function supabase_json($method,$path){global $calls;$calls[]=$path;parse_str(parse_url($path,PHP_URL_QUERY),$query);$rows=[];for($i=0;$i<min(73,(int)$query['limit']);$i++)$rows[]=['id'=>'item-'.$i,'name'=>'Товар '.$i,'image'=>'test.jpg','metadata'=>['warehouseStocks'=>[['name'=>'Склад','quantity'=>7]],'unit'=>'шт.','photo_source'=>['page'=>'large-metadata']],'description'=>'Long description','specifications'=>['Large specs']];return $rows;}
function check_public(bool $ok):void{if(!$ok)throw new RuntimeException('Public cache check failed');}
try{
    $first=public_catalog_cached('home',fn()=>public_products_read(16));
    check_public(count($first)===16&&count($calls)===1);check_public(str_contains($calls[0],'limit=16'));
    check_public(!isset($first[0]['description'],$first[0]['specifications'],$first[0]['photo_source']));check_public($first[0]['warehouseStocks'][0]['quantity']===7);
    check_public(public_catalog_cached('home',fn()=>throw new Exception('Unexpected database request'))===$first);
    invalidate_public_catalog();check_public(!is_file(public_catalog_cache_path('home')));
    public_catalog_cached('home',fn()=>public_products_read(16));check_public(count($calls)===2);
    echo "PASS: homepage limited to 16 items, compact payload keeps stock, server cache avoids database requests, invalidation works.\n";
}finally{invalidate_public_catalog();}
