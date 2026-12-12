<?php
require __DIR__.'/../API/nutrition_core.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$p=['daily_calorie_goal'=>1900,'daily_protein_goal'=>160,'daily_carbs_goal'=>190,'daily_fat_goal'=>55,'meals_per_day'=>4];
$recipes=[];
foreach(['breakfast','snack','any','lunch','dinner','lunch','dinner','dinner','dinner'] as $i=>$tag)
    $recipes[]=['id'=>$i+1,'recipe_name'=>'Dish '.($i+1),'meal_category'=>$tag,'ingredients'=>[$i===8?'excluded':'chicken'],'servings'=>4,'calories_per_serving'=>430,'protein_per_serving'=>40,'carbs_per_serving'=>43,'fat_per_serving'=>12];
$p['excluded_foods']='excluded';
$rotation=ff_personal_rotation($recipes,$p);
check(count($rotation)===4,'four eligible mains');
$daysByRecipe=[];$bySlot=['lunch'=>[],'dinner'=>[]];
for($i=0;$i<7;$i++){
    $meals=array_column(ff_plan_day($recipes,$p,$i,$rotation),null,'meal_type');
    check(count($meals)===4&&$meals['breakfast']['id']===1,'only tagged breakfast; no fallback to any');
    check($meals['snack']['id']===2,'only explicitly tagged snacks');
    check($meals['lunch']['id']!==$meals['dinner']['id'],'do not serve the same recipe twice in one day when there are alternatives');
    foreach(['lunch','dinner'] as $slot){
        $r=$meals[$slot];check($r['id']>=4&&$r['id']<9,'no snack, breakfast, untagged or excluded mains');
        $bySlot[$slot][$r['id']]=true;$daysByRecipe[$r['id']][$i]=true;
    }
}
check(count($daysByRecipe)===4&&!array_filter($daysByRecipe,fn($days)=>count($days)<2),'every prep recipe gets used on multiple days');
check(array_keys($bySlot['lunch'])&&count(array_intersect_key($bySlot['lunch'],$bySlot['dinner']))===4,'main recipes work in both slots');
$noBreakfast=array_slice($recipes,1);
check(!in_array('breakfast',array_column(ff_plan_day($noBreakfast,$p),'meal_type'),true),'no breakfast recipe leaves breakfast empty');
$dual=array_merge($recipes[4],['meal_types'=>'snack,dinner']);
$noSnacks=array_merge(array_filter($recipes,fn($r)=>$r['id']!==2),[$dual]);
check(!in_array('snack',array_column(ff_plan_day($noSnacks,$p),'meal_type'),true),'leave snacks empty instead of using untagged or dual-tagged mains');
$snackGroup=[['profile'=>$p,'target'=>ff_member_meal_target($p,'snack')]];
check(ff_family_pick($noSnacks,$snackGroup,'snack')===null,'family planner also rejects non-snacks');
check(ff_family_pick($recipes,$snackGroup,'snack')['id']===2,'family planner uses explicitly tagged snacks');
check(ff_family_fit_score($dual,$snackGroup,'snack')===INF,'dual-tagged main rejected for family swaps');
check(ff_planner_fits(['meal_types'=>'breakfast,snack'],'snack'),'breakfast snacks remain eligible');
$three=array_slice($recipes,0,6);check(count(ff_personal_rotation($three,$p))===3,'three recipes when only three qualify');
$one=[$recipes[4]];check(array_column(ff_plan_day($one,$p),'meal_type')===['lunch','dinner'],'one eligible dinner recipe can fill both main slots');
$twoGroups=[
    'lunch'=>[['profile'=>array_merge($p,['excluded_foods'=>'chicken']),'target'=>ff_member_meal_target($p,'lunch')]],
    'dinner'=>[['profile'=>$p,'target'=>ff_member_meal_target($p,'dinner')]]
];
$family=ff_prep_rotation($recipes,$twoGroups);
check(count($family)===4&&in_array(9,array_column($family,'id'),true),'include a recipe for a separate group with unique exclusions');
check(ff_rotation_pick($family,0,'lunch',fn($r)=>ff_family_fit_score($r,$twoGroups['lunch'],'lunch')!==INF)['id']===9,'respect meal-specific family exclusions');
echo "Meal prep: breakfast tags, shared rotation, repeated days, small pools, and family exclusions passed.\n";
