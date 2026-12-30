<?php

// Rows for web.mjs. Run after seed.php, on the same throwaway database:
//   WEB_PASSWORD=... php artisan tinker --execute="$(tail -n +2 backend/test/parity/seed-web.php)"
use App\Models\{Designation,Permission,Role,User}; use App\Services\PermissionRegistryService; use Illuminate\Support\Facades\DB; use Laravel\Fortify\Fortify;
$t=DB::table('tenants')->where('slug','!=','other')->orderBy('id')->value('id'); $n=now(); $ts=['created_at'=>$n,'updated_at'=>$n];
$perm=PermissionRegistryService::syncDefinitionsToPermissions();
$super=Role::firstOrCreate(['slug'=>'superadmin'],['name'=>'Super Admin','name_ar'=>'المدير العام','is_system'=>true,'is_active'=>true]);
PermissionRegistryService::grantSuperAdminAllActivePermissions();
foreach(['admin'=>'مدير','employee'=>'موظف','accountant'=>'محاسب'] as $slug=>$ar) Role::firstOrCreate(['slug'=>$slug],['name'=>ucfirst($slug),'name_ar'=>$ar,'is_system'=>$slug!=='accountant','is_active'=>true]);
$mk=fn($name,$role,$x=[])=>User::createTrusted(['name'=>$name,'email'=>"$name@parity.test",'password'=>'temporary','role'=>$role,'status'=>'active','tenant_id'=>$t]+$x);
$hr=$mk('rolesadmin','staff',['first_name'=>'Roles','last_name'=>'Admin','phone'=>'01000000001']); $look=$mk('rolesviewer','staff'); $two=$mk('twofactor','admin'); $worker=$mk('worker','employee'); $first=$mk('firstlogin','client'); $mk('target','employee'); $mk('lockme','employee');
DB::table('users')->where('id',$first->id)->update(['must_change_password'=>true]);
$grant=function($user,$slug,$slugs) use($ts){ $r=Role::create(['name'=>$slug,'name_ar'=>"دور $slug",'slug'=>$slug,'is_system'=>false,'is_active'=>true]); $r->assignPermissions(Permission::whereIn('slug',$slugs)->pluck('id')->all()); DB::table('user_role')->insert(['user_id'=>$user->id,'role_id'=>$r->id]+$ts); };
$grant($hr,'access_desk',['settings.roles.view','settings.roles.edit','settings.permissions.view','audit_logs.view','notifications.view','hr.attendance.checkin','work.projects.view','dashboard.view']);
$grant($look,'access_reader',['settings.roles.view']);
DB::table('user_permission_overrides')->insert(['user_id'=>$look->id,'permission_id'=>Permission::where('slug','tickets.view')->value('id'),'granted'=>true]+$ts);
DB::table('users')->where('id',$look->id)->update(['permissions'=>json_encode(['calendar.view','!tickets.create'])]);
$two->forceFill(['two_factor_secret'=>Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXP'),'two_factor_recovery_codes'=>Fortify::currentEncrypter()->encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb','cccccccccc-dddddddddd'])),'two_factor_confirmed_at'=>$n])->save();
DB::table('users')->update(['password'=>bcrypt(getenv('WEB_PASSWORD'))]);
foreach([[-1,['type'=>'info','title'=>'<b>طلب</b>  جديد','message'=>"سطر\nثاني",'action_url'=>'/roles','meta'=>['a'=>1]],null],[-200,['title'=>'قديم','action_url'=>'javascript:alert(1)','icon'=>'tabler-key','priority'=>'high'],$n],[-3000,['type'=>'x','title'=>'أقدم'],null]] as [$m,$d,$read])
 foreach([$hr->id,User::where('name','super')->value('id')] as $uid) DB::table('notifications')->insert(['id'=>(string)Str::uuid(),'type'=>'x','notifiable_type'=>User::class,'notifiable_id'=>$uid,'data'=>json_encode($d),'read_at'=>$read,'created_at'=>now()->addMinutes($m),'updated_at'=>$n]);
DB::table('attendance_logs')->insert(['user_id'=>$hr->id,'date'=>today(),'check_in_at'=>today()->addMinute(),'check_out_at'=>today()->addMinutes(31),'tenant_id'=>$t]+$ts);
$job=Designation::withoutGlobalScopes()->whereNotNull('role_id')->orderBy('id')->first(); if($job) DB::table('users')->where('name','target')->update(['designation_id'=>$job->id]);
echo 'users '.User::count().' roles '.Role::count().' permissions '.Permission::count().' designations '.Designation::withoutGlobalScopes()->count();
