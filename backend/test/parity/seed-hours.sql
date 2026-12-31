-- Timesheets and roadmaps. Runs on the data of projects and tasks, after seed-work.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,manager_id,notification_preferences,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.boss,x.prefs::json,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (261,'planner','manager',null::bigint,null,'["dashboard.view","notifications.view","work.timesheets.view","work.timesheets.create","work.timesheets.edit","work.timesheets.delete","work.timesheets.approve","work.roadmap.view","work.roadmap.create","work.roadmap.edit","work.roadmap.delete"]'),
 (262,'boss','manager',null,'{"mute":["roadmap_task_completed"]}','["dashboard.view","notifications.view","work.timesheets.view","work.timesheets.edit","work.timesheets.delete","work.roadmap.view","work.roadmap.edit"]'),
 (263,'hand','employee',262,null,'["dashboard.view","notifications.view","work.timesheets.view","work.timesheets.create","work.timesheets.edit","work.timesheets.delete","work.roadmap.view","work.roadmap.edit"]'),
 (264,'idler','employee',261,'{"mute_in_app":["roadmap"]}','["dashboard.view","work.timesheets.view","work.roadmap.view"]'),
 (265,'maker','manager',null,null,'["dashboard.view","work.roadmap.create"]')) x(id,name,role,boss,prefs,perms);
insert into salaries (id,user_id,year,month,base_salary,net_salary,status,tenant_id,created_at,updated_at) select 501,263,2026,11,1000,1000,'paid',1,t,t from d;

insert into timesheets (id,tenant_id,user_id,project_id,task_id,date,due_date,start_time,end_time,hours,description,progress_percentage,status,is_delayed,delay_notes,approved_by,approved_at,deleted_at,created_at,updated_at)
select x.id,x.te,x.u,x.p,x.ta,x.d::date,x.due::date,x.s::time,x.e::time,x.h,x.txt,x.pct,x.st,x.late,x.why,x.ap,case when x.ap is not null then t-interval '1 day' end,case when x.id=512 then t end,t-(x.id||' minutes')::interval,t from d, (values
 (501,1,263,401,401,'2026-12-05','2026-12-10','09:00','17:30',8.5,'كهرباء',60,'pending',false,null,null::bigint),
 (502,1,263,402,null,'2026-12-06',null,'22:00','06:00',8,null,null,'draft',false,null,null),
 (503,1,263,401,402,'2026-11-10',null,null,null,7,'راتبه اتصرف',100,'approved',false,null,261),
 (504,1,263,401,null,'2026-11-11',null,'08:00',null,4,'راتبه اتصرف ولسه معلق',null,'pending',true,'المواد اتأخرت',null),
 (505,1,262,401,null,'2026-12-07',null,'10:00','12:00',2,'ساعات المدير',null,'pending',false,null,null),
 (506,1,261,null,null,'2026-12-08',null,null,null,3.25,'بلا مشروع',0,'pending',false,null,null),
 (507,1,264,402,404,'2026-12-09','2026-12-01',null,null,6,null,30,'rejected',true,'مطر',null),
 (508,1,264,401,null,'2026-12-10',null,null,null,5,null,null,'approved',false,null,261),
 (509,1,263,405,null,'2026-12-11',null,'09:15','10:00',0.75,'معتمد قابل للتعديل',null,'approved',false,null,261),
 (510,2,10,408,407,'2026-12-12',null,null,null,9,'أجنبي',null,'pending',false,null,null),
 (511,1,263,null,null,'2026-12-13',null,null,null,1,'للحذف',null,'pending',false,null,null),
 (512,1,263,null,null,'2026-12-14',null,null,null,1,'محذوف',null,'pending',false,null,null)) x(id,te,u,p,ta,d,due,s,e,h,txt,pct,st,late,why,ap);

-- Laravel writes no company on these.
insert into roadmaps (id,name,description,type,project_id,status,progress,start_date,end_date,created_by,deleted_at,created_at,updated_at) select x.id,x.n,x.de,x.ty,x.p,x.s,x.pr,x.a::date,x.b::date,x.by,case when x.id=506 then t end,t-(x.id||' minutes')::interval,t-interval '1 day' from d, (values
 (501,'خارطة الفيلا','تنفيذ الفيلا','project',401,'active',40,'2026-07-01','2027-03-01',262),(502,'خطة الشركة',null,'company',null::bigint,'draft',0,'2026-01-01',null,261),(503,'تقدم قديم','رقمها غلط','project',402,'draft',90,'2026-12-01','2027-01-01',264),
 (504,'خارطة خلصت',null,'company',null,'completed',100,'2025-01-01','2025-12-31',null),(505,'للحذف',null,'company',null,'cancelled',10,'2026-02-01',null,261),(506,'محذوفة',null,'company',null,'draft',0,'2026-02-01',null,261)) x(id,n,de,ty,p,s,pr,a,b,by);
update roadmaps set tenant_id=1 where id=504;
insert into roadmap_milestones (id,roadmap_id,name,description,target_date,progress,status,"order",created_at,updated_at) select x.*,t,t from d, (values (501,501,'تسليم المباني','أول محطة','2026-10-01'::date,100,'completed',2),(502,501,'البداية',null,'2026-07-05',0,'pending',1)) x;
insert into roadmap_phases (id,roadmap_id,name,description,target_date,progress,status,"order",created_at,updated_at) select x.*,t,t-interval '1 day' from d, (values
 (501,501,'التأسيس','وصف المرحلة','2026-09-01'::date,55,'in_progress',2),(502,501,'التشطيب',null,'2027-01-15',25,'pending',1),(503,503,'مرحلة فاضية',null,'2026-12-15',30,'pending',1),(504,501,'للحذف',null,'2027-02-01',40,'cancelled',3)) x;
insert into roadmap_tasks (id,roadmap_id,phase_id,parent_task_id,task_id,name,description,progress,status,start_date,due_date,priority,"order",created_by,created_at,updated_at) select x.*,261,t,t-interval '1 day' from d, (values
 (501,501,501::bigint,null::bigint,401::bigint,'حفر','حفر الأساسات',100,'completed','2026-07-01'::date,'2026-07-20'::date,'high',2),(502,501,501,null,null,'صب خرسانة',null,10,'in_progress','2026-08-01','2026-08-30','urgent',1),
 (503,501,501,502,null,'حدادة',null,50,'in_progress',null,null,'medium',1),(504,501,501,502,null,'نجارة',null,0,'todo',null,'2027-01-10','low',2),(505,501,501,503,null,'تقطيع حديد',null,75,'review',null,null,'medium',1),
 (506,501,502,null,null,'محارة',null,50,'in_progress',null,'2027-01-05','medium',1),(507,501,null,null,null,'مهمة بلا مرحلة',null,0,'cancelled',null,'2026-01-01','low',1),
 (508,502,null,null,null,'تعيين مهندسين',null,0,'todo',null,'2026-12-01','medium',1),(509,502,null,null,null,'شراء معدات',null,0,'todo',null,null,'medium',2),(510,501,504,null,null,'تروح مع المرحلة',null,0,'todo',null,null,'low',1),(511,502,null,509,null,'عروض أسعار',null,0,'todo',null,null,'low',1)) x;
insert into roadmap_task_assignees (id,roadmap_task_id,user_id,assigned_by,role,assigned_at,created_at,updated_at) select x.*,t,t,t from d, (values (501,502,263,261,'primary'),(502,502,264,261,'secondary'),(503,508,262,261,'primary'),(504,508,264,261,'primary'),(505,503,263,null,'primary'),(506,508,263,261,'primary')) x;
select setval(pg_get_serial_sequence(x,'id'), 20000) from unnest(array['users','timesheets','roadmaps','roadmap_phases','roadmap_tasks','roadmap_task_assignees','roadmap_milestones']) x;
commit;
