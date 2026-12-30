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
/** Top-level section of a category: shop-paint-varnish belongs to shop-paint. */
function public_catalog_section(string $category): string {
    return preg_match('/^shop-[a-z0-9]+/',$category,$match)?$match[0]:$category;
}
/** Takes one product from every section in turn; the order inside a section stays the same. */
function mix_products_by_section(array $products): array {
    $sections=[];foreach($products as $product)$sections[public_catalog_section((string)($product['cat']??''))][]=$product;
    $other=array_merge($sections['shop-other']??[],$sections['']??[]);unset($sections['shop-other'],$sections['']);
    $mixed=[];
    for($i=0;$sections;$i++)foreach($sections as $key=>$items){
        if(isset($items[$i]))$mixed[]=$items[$i];else unset($sections[$key]);
    }
    return array_merge($mixed,$other);
}
/** True only when 1C reported a balance and nothing is left; an unknown balance is not "out of stock". */
function public_product_sold_out(array $product): bool {
    $stocks=$product['warehouseStocks']??[];
    if(!is_array($stocks)||!$stocks)return false;
    foreach($stocks as $stock)if(!is_numeric($stock['quantity']??null)||(float)$stock['quantity']>0)return false;
    return true;
}
/** Sections alternate among available products first, then among the sold out ones. */
function order_public_products(array $products): array {
    $available=[];$soldOut=[];
    foreach($products as $product){if(public_product_sold_out($product))$soldOut[]=$product;else $available[]=$product;}
    return array_merge(mix_products_by_section($available),mix_products_by_section($soldOut));
}
function public_products_read(): array {
    $select='id,category_id,name,brand,sku,image_path,badge,is_active,metadata';
    $rows=[];$size=500;
    for($offset=0;;$offset+=$size){
        $page=supabase_json('GET',rest_path('products','?select='.$select.'&is_active=eq.true&order=sort_order.asc,created_at.desc,id.asc&limit='.$size.'&offset='.$offset));
        $rows=array_merge($rows,$page);if(count($page)<$size)break;
    }
    return order_public_products(array_map('public_product_summary',$rows));
}
