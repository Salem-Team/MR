<?php

// Demo rows for the parity test. Run only against an empty throwaway database:
//   OUT=parity.json php artisan tinker --execute="$(tail -n +2 backend/test/parity/seed.php)"
use App\Models\{User,Branch,Client,Permission,Role}; use Illuminate\Support\Facades\DB; use Illuminate\Support\Str;
$t=DB::table('tenants')->value('id'); $t2=DB::table('tenants')->insertGetId(['name'=>'Other','slug'=>'other','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
foreach(['view','create','edit','delete'] as $a) Permission::firstOrCreate(['slug'=>"branches.$a"],['name'=>"branches.$a",'module'=>'branches','is_active'=>true]);
$mk=fn($n,$role,$tid,$x=[])=>User::createTrusted(['name'=>$n,'email'=>"$n@parity.test",'password'=>Str::random(20),'role'=>$role,'status'=>'active','tenant_id'=>$tid]+$x);
$b1=Branch::create(['tenant_id'=>$t,'name'=>'Main القاهرة','code'=>'MAIN','address'=>'Nasr City','is_active'=>true]);
$b2=Branch::create(['tenant_id'=>$t,'name'=>'Alex','code'=>'ALX','is_active'=>false,'phone'=>'010']);
$b3=Branch::create(['tenant_id'=>$t2,'name'=>'Foreign','code'=>'FRN','is_active'=>true]);
$u=['super'=>$mk('super','superadmin',$t),'admin'=>$mk('admin','admin',$t),'viewer'=>$mk('viewer','employee',$t),'none'=>$mk('none','employee',$t),'denied'=>$mk('denied','employee',$t),
 'manager'=>$mk('manager','branch_manager',$t,['branch_id'=>$b1->id]),'client'=>$mk('client','client',$t),'leave'=>$mk('leave','employee',$t),'gone'=>$mk('gone','employee',$t),'other'=>$mk('other','admin',$t2)];
DB::table('users')->where('id',$u['leave']->id)->update(['status'=>'on_leave']); DB::table('users')->where('id',$u['gone']->id)->update(['status'=>'terminated']);
$r=Role::create(['name'=>'BV','slug'=>'bv','is_active'=>true]); $ids=Permission::whereIn('slug',['branches.view','branches.edit','branches.delete'])->pluck('id','slug');
DB::table('role_permission')->insert($ids->map(fn($i)=>['role_id'=>$r->id,'permission_id'=>$i,'created_at'=>now(),'updated_at'=>now()])->values()->all());
foreach(['viewer','denied','manager','leave','gone','client'] as $k) DB::table('user_role')->insert(['user_id'=>$u[$k]->id,'role_id'=>$r->id,'created_at'=>now(),'updated_at'=>now()]);
DB::table('user_permission_overrides')->insert(['user_id'=>$u['denied']->id,'permission_id'=>$ids['branches.view'],'granted'=>false,'created_at'=>now(),'updated_at'=>now()]);
DB::table('branches')->where('id',$b1->id)->update(['manager_id'=>$u['manager']->id,'created_at'=>'2026-12-01 09:05:00','updated_at'=>'2026-12-02 21:15:00']); DB::table('branches')->where('id',$b2->id)->update(['created_at'=>'2026-12-03 00:30:00','updated_at'=>'2026-12-03 12:00:00']);
Client::withoutEvents(fn()=>Client::forceCreate(['tenant_id'=>$t,'name'=>'عميل','email'=>'c@parity.test','phone'=>'0100','status'=>'active','branch_id'=>$b1->id]));
$tok=collect($u)->map(fn($x)=>$x->createToken('parity',['*'],now()->addDay())->plainTextToken)->all(); $tok['expired']=$u['admin']->createToken('old',['*'],now()->subHour())->plainTextToken;
file_put_contents(getenv('OUT'),json_encode(['tokens'=>$tok,'branches'=>['main'=>$b1->id,'alex'=>$b2->id,'foreign'=>$b3->id]])); echo 'seeded';

// Enough pages for the "..." links
foreach (range(1, 40) as $i) DB::table('branches')->insert(['tenant_id' => $t2, 'name' => "Page $i", 'is_active' => true, 'created_at' => sprintf("2026-11-01 10:00:%02d", $i), 'updated_at' => now()]);
