<?php
declare(strict_types=1);

const HIDDEN_WITH_PHOTO='&image_path=not.is.null&image_path=neq.&is_active=not.is.true';

function hidden_with_photo_count(): int {
    for($count=0,$offset=0;;$offset+=500){
        $rows=supabase_json('GET',rest_path('products','?select=id'.HIDDEN_WITH_PHOTO.'&order=id.asc&limit=500&offset='.$offset));
        $count+=count($rows);if(count($rows)<500)return $count;
    }
}

/** Publishes up to 50 hidden products that have a photo; nothing but is_active is written. */
function activate_with_photo_step(): array {
    $rows=supabase_json('GET',rest_path('products','?select=id'.HIDDEN_WITH_PHOTO.'&order=id.asc&limit=50'));
    if(!$rows)return ['done'=>true,'updated'=>0];
    $ids=array_map(fn($row)=>'"'.str_replace(['\\','"'],['\\\\','\\"'],(string)$row['id']).'"',$rows);
    $changed=supabase_json('PATCH',rest_path('products','?id=in.'.rawurlencode('('.implode(',',$ids).')').HIDDEN_WITH_PHOTO.'&select=id'),['is_active'=>true],['Prefer: return=representation']);
    if(!$changed)throw new ApiError('Не удалось включить товары. Обновите страницу и попробуйте снова.',502);
    return ['done'=>count($rows)<50,'updated'=>count($changed)];
}
