const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const ctx={};vm.runInNewContext(fs.readFileSync('meal-core.js','utf8')+';this.core=MealCore',ctx);const c=ctx.core;
const recipe={id:1,recipe_name:'Chicken bowl',ingredients:['800 g chicken breast'],servings:4,calories_per_serving:500,protein_per_serving:40,carbs_per_serving:60,fat_per_serving:12};
test('Sunday weeks and shifts handle year and daylight-saving boundaries',()=>{assert.equal(c.weekStart('2026-10-14'),'2026-10-11');assert.equal(c.shift('2026-03-08',1),'2026-03-09');assert.equal(c.shift('2026-12-31',1),'2027-01-01');});
test('high-protein filter requires both protein amount and energy share',()=>{assert(c.highProtein(recipe));assert(!c.highProtein({...recipe,protein_per_serving:24}));assert(!c.highProtein({...recipe,calories_per_serving:1000}));});
test('incomplete recipes and food exclusions cannot enter planner',()=>{assert(!c.eligible({...recipe,nutrition_status:'incomplete'},{}));assert(!c.eligible(recipe,{excluded_foods:'shrimp, chicken'}));assert(!c.complete({...recipe,carbs_per_serving:undefined}));assert(c.eligible(recipe,{excluded_foods:'shrimp'}));});
test('daily totals use fractional portions and display unattainable target gaps',()=>{const t=c.totals([{...recipe,portion_servings:1.5}]);assert.equal(t.calories,750);assert.equal(t.protein,60);assert.equal(c.warning([{...recipe,portion_servings:1.5}],{daily_calorie_goal:750,daily_protein_goal:100})[0],'protein');});
test('prep groups meals and scales full batches using recipe yield',()=>{const r=c.prep({'2026-10-11':[{...recipe,recipe_id:1,portion_servings:.7}], '2026-10-12':[{...recipe,recipe_id:1,portion_servings:1.3}]} )[0];assert.equal(r.portions,2);assert.equal(r.meals,2);assert.equal(r.batches,.5);});

test('planner uses explicit snack tags and rejects any lunch or dinner tag for snack swaps',()=>{
 for(const tags of ['', 'lunch', 'dinner', 'snack,lunch', 'dinner,snack', 'breakfast']){
  assert.equal(c.plannerFits({meal_types:tags,meal_category:'any'},'snack'),false,tags);
 }
 for(const r of [{meal_types:'snack'},{meal_types:['breakfast','snack']},{meal_category:'snack'}]){
  assert.equal(c.plannerFits(r,'snack'),true);
 }
 assert.equal(c.plannerFits({meal_types:'snack,dinner'},'lunch'),true);
 assert.equal(c.plannerFits({meal_types:'lunch'},'dinner'),true);
});
