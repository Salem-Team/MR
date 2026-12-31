-- People and rows for the HR request suites (attendance, leaves, pay). Run once, after seed-hr.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) as t, now()::date as today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at,department_id,manager_id,employee_code,salary,pay_type,joining_date,work_site_id)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,1,x.perms::json,'active',d.t-(x.id||' minutes')::interval,d.t,101,x.mgr::bigint,x.code,x.salary,x.pay,'2024-02-01',x.site::bigint from d, (values
 (121,'chief','staff',(select json_agg(slug)::text from permissions where slug like 'hr.%' or slug in ('dashboard.view','settings.system.view','settings.system.edit')),null,'EMP-C1',9000,'monthly',null),
 (122,'lead','employee','["hr.attendance.view","hr.attendance.checkin","hr.leaves.view","hr.overtime.view","hr.salary_adjustment.view","hr.requests.approve_as_manager"]',null,'EMP-C2',7000,'monthly',null),
 (123,'mona','employee','["hr.attendance.view","hr.attendance.checkin","hr.leaves.view","hr.leaves.create","hr.leaves.edit","hr.permission_requests.view","hr.short_leave.view","hr.salary_advance.view","hr.overtime.view","hr.salary_adjustment.view","hr.salaries.view","hr.training.view"]','122','EMP-C3',6000,'monthly','105'),
 (124,'watcher','employee','["hr.attendance.view","hr.leaves.view"]',null,'EMP-C4',5000,'monthly',null)
) x(id,name,role,perms,mgr,code,salary,pay,site);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select u.id, r.id, t,t,t from d, users u join roles r on r.slug = 'employee' where u.id between 121 and 124;
insert into projects (id,code,name,start_date,status,tenant_id,created_at,updated_at) select 901,'PRJ-901','مشروع الموقع','2026-01-01','in_progress',1,t,t from d;
insert into work_sites (id,name,lat,lng,radius,project_id,tenant_id,created_at,updated_at) select 105,'موقع المشروع',30.10,31.30,150,901,1,t,t from d;
insert into employee_shifts (id,user_id,shift_id,effective_from,is_active,created_at,updated_at) select x.*, true, t, t from d, (values (121,123,101,'2024-02-01'::date),(122,122,102,'2024-02-01')) x;
update shifts set created_at = d.t - (id||' minutes')::interval from d;
-- Lists sort by day and time in, so no two people share both.
update attendances set check_in = check_in + ((user_id % 60)||' minutes')::interval;
insert into attendances (id,user_id,date,check_in,check_out,total_hours,status,work_from,notes,tenant_id,created_at,updated_at) select x.id,x.u,today-x.back,x.i::time,x.o::time,x.h,x.s,'office',x.n,1,t,t from d, (values
 (9001,123,1,'08:20','16:30',490,'present',null),(9002,123,2,'09:05',null,0,'incomplete','نسي الانصراف'),(9003,123,3,null,null,0,'absent',null),(9004,123,20,'08:31','15:00',389,'present',null),(9005,122,1,'20:10','23:30',200,'present',null),(9006,124,2,'08:11',null,0,'incomplete',null)) x(id,u,back,i,o,h,s,n);
insert into attendance_logs (user_id,date,check_in_at,check_in_lat,check_in_lng,check_in_accuracy,work_from,created_at,updated_at) select 123,today-2,(today-2)+'09:05'::time,30.1001,31.3001,12,'office',t,t from d;
insert into attendance_requests (id,user_id,attendance_id,date,requested_check_in,requested_check_out,reason,request_type,status,created_at,updated_at) select x.id,x.u,x.a,today-x.back,x.i::time,x.o::time,'سبب '||x.id,x.k,x.s,t-(x.id||' minutes')::interval,t from d, (values
 (501,123,9002,2,null,'17:00','correction','pending'),(502,123,null,4,'08:30','16:00','missing_entry','pending'),(503,123,9003,3,'09:00',null,'correction','pending'),(504,122,9005,1,null,null,'correction','pending'),(505,124,null,5,'10:00',null,'missing_entry','rejected'),(506,124,null,6,null,'12:00','missing_entry','pending')) x(id,u,a,back,i,o,k,s);
select setval(pg_get_serial_sequence(t,'id'), 10000) from unnest(array['attendances','attendance_requests','projects','work_sites','employee_shifts','users']) t;
commit;
