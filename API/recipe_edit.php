<?php

// Only fields in this allowlist can be changed. Missing fields are never overwritten.
function ff_recipe_edits(array $input, array $recipe): array {
    $edits = [];
    foreach (['recipe_name'=>255, 'description'=>16000, 'instructions'=>60000, 'nutrition_notes'=>16000] as $key=>$max) {
        if (!array_key_exists($key,$input)) continue;
        if (!is_string($input[$key]) || strlen($input[$key])>$max) throw new InvalidArgumentException('Check the length of the recipe fields.');
        $value = trim($input[$key]);
        if ($key==='recipe_name' && $value==='') throw new InvalidArgumentException('Enter a recipe name.');
        $edits[$key] = $value;
    }
    if (array_key_exists('ingredients',$input)) {
        if (!is_array($input['ingredients'])) throw new InvalidArgumentException('Enter one ingredient per line.');
        $ingredients=[];
        foreach ($input['ingredients'] as $line) {
            if (!is_string($line)) throw new InvalidArgumentException('Enter one ingredient per line.');
            if (trim($line)!=='') $ingredients[]=trim($line);
        }
        $json=json_encode($ingredients,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($json)>60000) throw new InvalidArgumentException('The ingredient list is too long.');
        $edits['ingredients']=$json;
    }
    foreach (['servings','calories_per_serving','protein_per_serving','carbs_per_serving','fat_per_serving','fiber_per_serving','prep_time_minutes','cook_time_minutes'] as $key) {
        if (!array_key_exists($key,$input)) continue;
        $value=$input[$key];
        $minutes=str_ends_with($key,'_minutes');
        if ($minutes && ($value===null || $value==='')) { $edits[$key]=null; continue; }
        $min=$key==='servings'?0.01:0;
        $max=$minutes?10080:($key==='servings'?9999.99:999999.99);
        if (!is_numeric($value) || !is_finite((float)$value) || $value<$min || $value>$max || ($minutes && (float)$value!==floor((float)$value))) {
            throw new InvalidArgumentException('Check the value for '.str_replace('_',' ',$key).'.');
        }
        $edits[$key]=round((float)$value,2);
    }
    if (array_key_exists('total_cooked_weight_g',$input)) $edits['total_cooked_weight_g']=ff_cooked_weight($input['total_cooked_weight_g']);
    foreach (['source_url','image_url'] as $key) {
        if (!array_key_exists($key,$input)) continue;
        if (!is_string($input[$key])) throw new InvalidArgumentException('Enter a valid recipe link.');
        $url=trim($input[$key]);
        if ($url!=='' && $url!==($recipe[$key]??'')) {
            $parts=parse_url($url);
            if (clean_recipe_image_url($url)==='' || isset($parts['user']) || isset($parts['pass']) ||
                ($key==='image_url' && strtolower($parts['scheme']??'')!=='https')) {
                throw new InvalidArgumentException($key==='image_url'?'Enter a direct HTTPS photo URL.':'Enter a valid source URL.');
            }
        }
        $edits[$key]=$url!==''?$url:null;
    }
    if (array_key_exists('meal_types',$input)) {
        if (!is_array($input['meal_types'])) throw new InvalidArgumentException('Choose valid meal types.');
        foreach ($input['meal_types'] as $type) {
            if (!in_array($type,['breakfast','lunch','dinner','snack'],true)) throw new InvalidArgumentException('Choose valid meal types.');
        }
        $types=ff_meal_types_clean($input['meal_types']);
        $edits['meal_types']=$types?implode(',',$types):null;
        $edits['meal_category']=$types[0]??'any';
    }
    if (array_key_exists('nutrition_status',$input)) {
        if (!in_array($input['nutrition_status'],['provided','estimated','incomplete'],true)) throw new InvalidArgumentException('Choose a valid nutrition status.');
        $edits['nutrition_status']=$input['nutrition_status'];
    } elseif (isset($edits['ingredients']) || isset($edits['servings'])) {
        $edits['nutrition_status']='incomplete';
    }
    return $edits;
}

function ff_recipe_update(mysqli $conn, int $uid, int $id, array $edits): void {
    if (!$edits) return;
    $set=implode(',',array_map(static fn($column)=>"$column=?",array_keys($edits)));
    $stmt=$conn->prepare("UPDATE recipes SET $set WHERE id=? AND user_id=? AND hidden_at IS NULL");
    $stmt->execute([...array_values($edits),$id,$uid]);
    $stmt->close();
}
