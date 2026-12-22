<?php
declare(strict_types=1);
function public_catalog_cache_path(string $key): string {
    return rtrim(sys_get_temp_dir(),'/\\').'/777-public-v1-'.$key.'-'.hash('sha256',supabase_url()).'.json';
}
function public_catalog_cached(string $key,callable $read): array {
    $path=public_catalog_cache_path($key);
    if(is_file($path)&&filemtime($path)>time()-30){$cached=json_decode((string)file_get_contents($path),true);if(is_array($cached))return $cached;}
    $data=$read();$json=json_encode($data,JSON_UNESCAPED_UNICODE);
    if($json!==false){$temporary=$path.'.'.bin2hex(random_bytes(4)).'.tmp';if(@file_put_contents($temporary,$json,LOCK_EX)!==false){if(!@rename($temporary,$path))@unlink($temporary);}}
    return $data;
}
function invalidate_public_catalog(): void {
    foreach(['home','products','settings'] as $key){$path=public_catalog_cache_path($key);if(is_file($path))@unlink($path);}
}
function public_product_summary(array $row): array {
    $product=product_client($row+['description'=>'','specifications'=>[]]);
    return array_intersect_key($product,array_flip(['id','cat','name','brand','sku','image','thumbnail','badge','active','warehouseStocks','unit','stockUpdatedAt','code','barcode']));
}
function public_products_read(int $limit=0): array {
    $select='id,category_id,name,brand,sku,image_path,badge,is_active,metadata';
    $rows=[];$size=$limit?:500;
    for($offset=0;;$offset+=$size){
        $page=supabase_json('GET',rest_path('products','?select='.$select.'&is_active=eq.true&order=sort_order.asc,created_at.desc,id.asc&limit='.$size.'&offset='.$offset));
        $rows=array_merge($rows,$page);if($limit||count($page)<$size)break;
    }
    return array_map('public_product_summary',$rows);
}
