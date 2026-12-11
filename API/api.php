<?php
require_once 'session.php';
require_once 'recipe_images.php';
require_once 'meal_planner.php';
require_once 'recipe_edit.php';
$uid=require_login();$method=$_SERVER['REQUEST_METHOD'];
ensure_recipe_image_column($conn);
ff_ensure_schema($conn);
function inp(){ $x=json_decode(file_get_contents('php://input'),true);return is_array($x)?$x:[]; }
function recipeRow($c,$id){$st=$c->prepare("SELECT * FROM recipes WHERE id=? AND hidden_at IS NULL LIMIT 1");$st->bind_param("i",$id);$st->execute();$r=$st->get_result()->fetch_assoc();$st->close();return$r?:null;}
function recipesFor($c,$uid){$fid=family_id_for_user($c,$uid);if($fid){$st=$c->prepare("SELECT r.* FROM recipes r LEFT JOIN family_members fm ON fm.user_id=r.user_id AND fm.family_id=? WHERE r.hidden_at IS NULL AND (r.user_id IS NULL OR fm.family_id=?) ORDER BY r.recipe_name");$st->bind_param("ii",$fid,$fid);}else{$st=$c->prepare("SELECT * FROM recipes WHERE hidden_at IS NULL AND (user_id IS NULL OR user_id=?) ORDER BY recipe_name");$st->bind_param("i",$uid);}$st->execute();$a=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();foreach($a as&$r)$r['ingredients']=json_decode($r['ingredients']??'[]',true)?:preg_split('/\r\n|\r|\n/',$r['ingredients']??'',-1,PREG_SPLIT_NO_EMPTY);return$a;}
if($method==='GET'){
$action=$_GET['action']??'bootstrap';
if($action==='dashboard'){
$date=$_GET['date']??date('Y-m-d');$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
if(!$parsed||$parsed->format('Y-m-d')!==$date)json_response(['success'=>false,'message'=>'Invalid dashboard date.'],400);
$weekStart=$parsed->modify('-'.((int)$parsed->format('N')-1).' days');$end=$weekStart->modify('+6 days')->format('Y-m-d');
$st=$conn->prepare("SELECT food_date AS date,COUNT(*) AS entries,COALESCE(SUM(calories*servings),0) AS cal,COALESCE(SUM(protein_g*servings),0) AS pro,COALESCE(SUM(carbs_g*servings),0) AS carb,COALESCE(SUM(fat_g*servings),0) AS fat,COALESCE(SUM(fiber_g*servings),0) AS fiber FROM food_logs WHERE user_id=? AND food_date<=? GROUP BY food_date ORDER BY food_date");
$st->bind_param("is",$uid,$end);$st->execute();$days=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
$st=$conn->prepare("SELECT COALESCE(SUM(ounces),0) total FROM water_logs WHERE user_id=? AND log_date=?");$st->bind_param("is",$uid,$date);$st->execute();$water=(float)($st->get_result()->fetch_assoc()['total']??0);$st->close();
json_response(['success'=>true,'date'=>$date,'days'=>$days,'water'=>$water]);
}
if($action==='bootstrap'){
$u=current_user($conn,$uid);$profile=ff_profile($conn,$uid);$date=$_GET['date']??date('Y-m-d');
$st=$conn->prepare("SELECT id,meal_type,food_name,servings,calories,protein_g,carbs_g,fat_g,fiber_g,notes,recipe_id,barcode,brand,serving_size,serving_unit,source,created_at FROM food_logs WHERE user_id=? AND food_date=? ORDER BY id DESC");$st->bind_param("is",$uid,$date);$st->execute();$food=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
$st=$conn->prepare("SELECT COALESCE(SUM(ounces),0) total FROM water_logs WHERE user_id=? AND log_date=?");$st->bind_param("is",$uid,$date);$st->execute();$water=(float)($st->get_result()->fetch_assoc()['total']??0);$st->close();
$st=$conn->prepare("SELECT log_date,weight,body_fat_percent,waist_inches,chest_inches,hips_inches,arm_inches,thigh_inches,notes FROM progress_logs WHERE user_id=? ORDER BY log_date DESC");$st->bind_param("i",$uid);$st->execute();$progress=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
$st=$conn->prepare("SELECT workout_date,workout_name,duration_minutes,notes,completed FROM workout_logs WHERE user_id=? AND completed=1 ORDER BY workout_date DESC,id DESC LIMIT 50");$st->bind_param("i",$uid);$st->execute();$workouts=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
$plans=ff_plan_read($conn,$uid,ff_date((string)($_GET['plan_start']??$date)));
$fid=family_id_for_user($conn,$uid);$family=[];$fi=null;if($fid){$st=$conn->prepare("SELECT id,name,invite_code,created_by FROM families WHERE id=?");$st->bind_param("i",$fid);$st->execute();$fi=$st->get_result()->fetch_assoc();$st->close();$st=$conn->prepare("SELECT u.id,u.first_name,u.last_name,u.email,fm.member_role FROM family_members fm JOIN users u ON u.id=fm.user_id WHERE fm.family_id=? ORDER BY u.first_name");$st->bind_param("i",$fid);$st->execute();$family=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();}
json_response(['success'=>true,'user'=>$u,'profile'=>$profile,'date'=>$date,'food'=>$food,'water'=>$water,'progress'=>$progress,'workouts'=>$workouts,'plans'=>$plans,'recipes'=>recipesFor($conn,$uid),'family'=>$family,'family_info'=>$fi]);
}
if($action==='recipes')json_response(['success'=>true,'recipes'=>recipesFor($conn,$uid)]);
json_response(['success'=>false,'message'=>'Unknown action.'],400);
}
$in=inp();$action=$in['action']??'';
ff_planner_action($conn,$uid,$in);
if($action==='food_add'){$meal=$in['meal_type']??'snack';$name=trim($in['food_name']??'');if($name==='')json_response(['success'=>false,'message'=>'Food name is required.'],400);$date=$in['food_date']??date('Y-m-d');$serv=(float)($in['servings']??1);$cal=(float)($in['calories']??0);$pro=(float)($in['protein_g']??0);$cb=(float)($in['carbs_g']??0);$fat=(float)($in['fat_g']??0);$fiber=(float)($in['fiber_g']??0);$notes=$in['notes']??null;$rid=isset($in['recipe_id'])?(int)$in['recipe_id']:null;$bc=$in['barcode']??null;$brand=$in['brand']??null;$ss=$in['serving_size']??null;$su=$in['serving_unit']??null;$source=$in['source']??'manual';$st=$conn->prepare("INSERT INTO food_logs(user_id,food_date,meal_type,food_name,servings,calories,protein_g,carbs_g,fat_g,fiber_g,notes,recipe_id,barcode,brand,serving_size,serving_unit,source) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");$st->bind_param("isssddddddsisssss",$uid,$date,$meal,$name,$serv,$cal,$pro,$cb,$fat,$fiber,$notes,$rid,$bc,$brand,$ss,$su,$source);if(!$st->execute())json_response(['success'=>false,'message'=>'Unable to add food.'],500);$id=$conn->insert_id;$st->close();json_response(['success'=>true,'id'=>$id]);}
if($action==='food_delete'){$id=(int)($in['id']??0);$st=$conn->prepare("DELETE FROM food_logs WHERE id=? AND user_id=?");$st->bind_param("ii",$id,$uid);$st->execute();$st->close();json_response(['success'=>true]);}
if($action==='water_add'){$oz=(float)($in['ounces']??0);if($oz<=0)json_response(['success'=>false,'message'=>'Amount must be positive.'],400);$date=$in['log_date']??date('Y-m-d');$st=$conn->prepare("INSERT INTO water_logs(user_id,log_date,ounces) VALUES(?,?,?)");$st->bind_param("isd",$uid,$date,$oz);$st->execute();$st->close();json_response(['success'=>true]);}
if($action==='progress_add'){
try{$date=ff_date((string)($in['log_date']??date('Y-m-d')));$w=$in['weight']??null;if($w!==null&&$w!==''&&(!is_numeric($w)||(float)$w<50||(float)$w>1000))throw new InvalidArgumentException('Weight must be 50–1000 lb.');$w=$w===''?null:$w;
$conn->begin_transaction();$st=$conn->prepare('SELECT user_id FROM user_profiles WHERE user_id=? FOR UPDATE');$st->bind_param('i',$uid);$st->execute();$st->get_result();$st->close();
$bf=$in['body_fat_percent']??null;$wa=$in['waist_inches']??null;$ch=$in['chest_inches']??null;$hi=$in['hips_inches']??null;$ar=$in['arm_inches']??null;$th=$in['thigh_inches']??null;$notes=$in['notes']??null;
$st=$conn->prepare("INSERT INTO progress_logs(user_id,log_date,weight,body_fat_percent,waist_inches,chest_inches,hips_inches,arm_inches,thigh_inches,notes) VALUES(?,?,?,?,?,?,?,?,?,?)");$st->bind_param('isddddddds',$uid,$date,$w,$bf,$wa,$ch,$hi,$ar,$th,$notes);$st->execute();$st->close();
$updated=false;$p=ff_profile($conn,$uid);
// Historical measurements remain history; only the latest non-future check-in updates current weight.
$st=$conn->prepare('SELECT MAX(log_date) latest FROM progress_logs WHERE user_id=? AND weight IS NOT NULL AND log_date<=CURDATE()');$st->bind_param('i',$uid);$st->execute();$latest=$st->get_result()->fetch_assoc()['latest'];$st->close();
if($w!==null&&$date<=date('Y-m-d')&&$date===$latest){$st=$conn->prepare('UPDATE user_profiles SET current_weight=? WHERE user_id=?');$st->bind_param('di',$w,$uid);$st->execute();$st->close();$p['current_weight']=$w;if($p['auto_targets']){ff_update_targets($conn,$uid,$p);$updated=true;}}
$conn->commit();json_response(['success'=>true,'targets_updated'=>$updated]);
}catch(InvalidArgumentException $e){$conn->rollback();json_response(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){$conn->rollback();error_log($e->getMessage());json_response(['success'=>false,'message'=>'Unable to save check-in. Check your profile settings.'],500);}}
if($action==='workout_add'){$date=$in['workout_date']??date('Y-m-d');$name=trim($in['workout_name']??'Workout');$dur=(int)($in['duration_minutes']??0);$notes=$in['notes']??null;$done=(int)($in['completed']??1);$st=$conn->prepare("INSERT INTO workout_logs(user_id,workout_date,workout_name,duration_minutes,notes,completed) VALUES(?,?,?,?,?,?)");$st->bind_param("isissi",$uid,$date,$name,$dur,$notes,$done);$st->execute();$st->close();json_response(['success'=>true]);}
if($action==='plan_save'){try{$date=ff_date((string)($in['plan_date']??''));$ids=is_array($in['recipe_ids']??null)?$in['recipe_ids']:[];$allowed=[];foreach(recipesFor($conn,$uid) as $r)$allowed[(int)$r['id']]=$r;$meals=[];foreach($ids as $id){$id=(int)$id;if(!isset($allowed[$id]))throw new InvalidArgumentException('Recipe unavailable.');$meals[]=$allowed[$id];}$conn->begin_transaction();ff_plan_write($conn,$uid,$date,$meals);$conn->commit();json_response(['success'=>true]);}catch(InvalidArgumentException $e){$conn->rollback();json_response(['success'=>false,'message'=>$e->getMessage()],422);}}
if($action==='recipe_add'){try{$weight=ff_cooked_weight($in['total_cooked_weight_g']??null);}catch(InvalidArgumentException $e){json_response(['success'=>false,'message'=>$e->getMessage()],422);}$in=ff_enrich_recipe($in);$name=trim($in['recipe_name']??'');if($name==='')json_response(['success'=>false,'message'=>'Recipe name is required.'],400);$ingredients=json_encode(array_values(array_filter($in['ingredients']??[])),JSON_UNESCAPED_UNICODE);$desc=$in['description']??null;$url=$in['source_url']??null;$image=clean_recipe_image_url($in['image_url']??'');$image=$image!==''?$image:null;$type=$in['source_type']??'manual';$inst=$in['instructions']??null;$serv=(float)($in['servings']??1);$prep=$in['prep_time_minutes']??null;$cook=$in['cook_time_minutes']??null;$cal=(float)($in['calories_per_serving']??0);$pro=(float)($in['protein_per_serving']??0);$cb=(float)($in['carbs_per_serving']??0);$fat=(float)($in['fat_per_serving']??0);$fiber=(float)($in['fiber_per_serving']??0);$fav=(int)($in['is_favorite']??0);$st=$conn->prepare("INSERT INTO recipes(user_id,recipe_name,description,source_url,image_url,source_type,ingredients,instructions,servings,prep_time_minutes,cook_time_minutes,calories_per_serving,protein_per_serving,carbs_per_serving,fat_per_serving,fiber_per_serving,is_favorite) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");$st->bind_param("isssssssdiidddddi",$uid,$name,$desc,$url,$image,$type,$ingredients,$inst,$serv,$prep,$cook,$cal,$pro,$cb,$fat,$fiber,$fav);if(!$st->execute())json_response(['success'=>false,'message'=>'Unable to save recipe.'],500);$id=$conn->insert_id;$st->close();$category=$in['meal_category']??'any';if(!in_array($category,['any','breakfast','lunch','dinner','snack'],true))$category='any';$types=ff_meal_types_clean($in['meal_types']??[]);if($types)$category=$types[0];$typeList=$types?implode(',',$types):null;$status=$in['nutrition_status']??'provided';if(!in_array($status,['provided','estimated','incomplete'],true))$status='incomplete';$notes=$in['nutrition_notes']??'';$st=$conn->prepare('UPDATE recipes SET meal_category=?,meal_types=?,nutrition_status=?,nutrition_notes=?,total_cooked_weight_g=? WHERE id=? AND user_id=?');$st->bind_param('ssssdii',$category,$typeList,$status,$notes,$weight,$id,$uid);$st->execute();$st->close();if($image)ff_cache_recipe_image($conn,$id,$image);json_response(['success'=>true,'id'=>$id]);}
if($action==='recipe_update'){
    current_user($conn,$uid);
    if($method!=='POST')json_response(['success'=>false,'message'=>'POST required.'],405);
    $id=filter_var($in['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $recipe=$id?recipeRow($conn,$id):null;
    if(!$recipe || (int)$recipe['user_id']!==$uid)json_response(['success'=>false,'message'=>'Only the recipe owner can edit this recipe.'],404);
    try{
        $edits=ff_recipe_edits($in,$recipe);
        ff_recipe_update($conn,$uid,$id,$edits);
    }catch(InvalidArgumentException $e){json_response(['success'=>false,'message'=>$e->getMessage()],422);}
    catch(Throwable $e){error_log('FitFuel recipe edit: '.$e->getMessage());json_response(['success'=>false,'message'=>'Unable to save changes.'],500);}
    $recipe=recipeRow($conn,$id);
    if(!$recipe)json_response(['success'=>false,'message'=>'Recipe unavailable.'],404);
    $recipe['ingredients']=json_decode($recipe['ingredients']??'[]',true)?:preg_split('/\r\n|\r|\n/',$recipe['ingredients']??'',-1,PREG_SPLIT_NO_EMPTY);
    json_response(['success'=>true,'recipe'=>$recipe]);
}
// Meal types: the recipe owner, or the family owner for recipes in their family. Starters are shared by every family.
if($action==='recipe_meal_types_save'){$id=(int)($in['id']??0);$r=recipeRow($conn,$id);if(!$r)json_response(['success'=>false,'message'=>'Recipe unavailable.'],404);
if($r['user_id']===null)json_response(['success'=>false,'message'=>'Starter recipes are shared by every family, so their meal types can’t be changed here.'],403);
$owner=(int)$r['user_id']===$uid;if(!$owner){$fid=family_id_for_user($conn,$uid);$st=$conn->prepare("SELECT 1 FROM family_members a JOIN family_members b ON b.family_id=a.family_id WHERE a.family_id=? AND a.user_id=? AND a.member_role='owner' AND b.user_id=?");$f=$fid??0;$ru=(int)$r['user_id'];$st->bind_param('iii',$f,$uid,$ru);$st->execute();$st->store_result();$owner=$st->num_rows>0;$st->close();}
if(!$owner)json_response(['success'=>false,'message'=>'Only the recipe owner or the family owner can change meal types.'],403);
$types=ff_meal_types_clean($in['meal_types']??[]);$category=$types?$types[0]:'any';$typeList=$types?implode(',',$types):null;
$st=$conn->prepare('UPDATE recipes SET meal_types=?,meal_category=? WHERE id=?');$st->bind_param('ssi',$typeList,$category,$id);$st->execute();$st->close();json_response(['success'=>true,'meal_types'=>ff_recipe_meal_types(['meal_types'=>$typeList,'meal_category'=>$category])]);}
if($action==='recipe_delete'){$id=(int)($in['id']??0);$st=$conn->prepare("DELETE FROM recipes WHERE id=? AND user_id=?");$st->bind_param("ii",$id,$uid);$st->execute();$st->close();json_response(['success'=>true]);}
if($action==='join_family'){$code=strtoupper(trim($in['invite_code']??''));if($code==='')json_response(['success'=>false,'message'=>'Enter a family code.'],400);$st=$conn->prepare("SELECT id FROM families WHERE invite_code=? LIMIT 1");$st->bind_param("s",$code);$st->execute();$f=$st->get_result()->fetch_assoc();$st->close();if(!$f)json_response(['success'=>false,'message'=>'Family code not found.'],404);$fid=(int)$f['id'];$st=$conn->prepare("SELECT 1 FROM family_members WHERE family_id=? AND user_id=?");$st->bind_param("ii",$fid,$uid);$st->execute();$st->store_result();$has=$st->num_rows>0;$st->close();$conn->begin_transaction();try{if(!$has){$role='member';$st=$conn->prepare("INSERT INTO family_members(family_id,user_id,member_role) VALUES(?,?,?)");$st->bind_param("iis",$fid,$uid,$role);$st->execute();$st->close();}
// Remove the empty solo family created at sign-up: no other members and no family meals.
$st=$conn->prepare("SELECT f.id FROM families f WHERE f.created_by=? AND f.id<>? AND NOT EXISTS(SELECT 1 FROM family_members m WHERE m.family_id=f.id AND m.user_id<>?) AND NOT EXISTS(SELECT 1 FROM family_meal_plans p WHERE p.family_id=f.id)");$st->bind_param("iii",$uid,$fid,$uid);$st->execute();$solo=array_column($st->get_result()->fetch_all(MYSQLI_ASSOC),'id');$st->close();
foreach($solo as $old){$old=(int)$old;$st=$conn->prepare("DELETE FROM family_members WHERE family_id=? AND user_id=?");$st->bind_param("ii",$old,$uid);$st->execute();$st->close();$st=$conn->prepare("DELETE FROM families WHERE id=? AND created_by=?");$st->bind_param("ii",$old,$uid);$st->execute();$st->close();}
$conn->commit();}catch(Throwable $e){$conn->rollback();error_log('FitFuel join: '.$e->getMessage());json_response(['success'=>false,'message'=>'Unable to join family.'],500);}json_response(['success'=>true,'message'=>'Joined family successfully.']);}
json_response(['success'=>false,'message'=>'Unknown action.'],400);
?>
