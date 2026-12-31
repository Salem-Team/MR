-- Events of the calendar and the days other parts of the system put on it. Runs on the data of projects and tasks.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t, current_date today, date_trunc('month', current_date)::date m;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,null,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (501,'planner','manager','["dashboard.view","calendar.view","calendar.create","calendar.edit","calendar.delete","hr.leaves.view_all","hr.attendance.view","hr.attendance.view_all","hr.shifts.view","hr.employees.view","work.projects.view","work.tasks.view","work.contracts.view","finance.invoices.view","finance.payments.view","finance.price_quotes.view","leads.view","clients.view"]'),
 (502,'guest1','employee','["calendar.view","calendar.create","calendar.edit","calendar.delete","hr.attendance.view","hr.shifts.view","hr.leaves.view","work.projects.view","work.tasks.view","work.contracts.view","finance.invoices.view","finance.price_quotes.view"]'),
 (503,'reader','manager','["calendar.view"]'),
 (504,'nocal','staff','["!calendar.view","dashboard.view"]'),
 (505,'partner1','partner','["calendar.view"]')) x(id,name,role,perms);
insert into calendar_events (id,tenant_id,title,description,type,meeting_type,start_date,end_date,color,all_day,location,user_id,attendees,notes,is_recurring,recurrence_pattern,recurrence_end_date,is_public,client_document_id,deleted_at,created_at,updated_at)
select x.id,x.te,x.ti,x.de,x.ty,x.mt,today+x.s::interval,today+x.e::interval,x.c,x.al,x.lo,x.u,x.at::json,x.no,x.rec,case when x.rec then 'weekly' end,case when x.rec then today+30 end,x.pub,x.doc::bigint,case when x.id=512 then t end,t,t from d, (values
 (501,1,'اجتماع عام','وصف','meeting','معاينة موقع','10 hours','11 hours','#123456',false,'المكتب',501,'[502,503]','ملاحظة',false,true,null),
 (502,1,'متعارض','', 'meeting',null,'10 hours 30 minutes','12 hours','#997B1B',false,null,501,'[]',null,false,true,null),
 (503,1,'خاص بالضيف',null,'task',null,'1 day 9 hours','1 day 10 hours','#997B1B',false,null,502,null,null,false,false,null),
 (504,1,'خاص بالمخطط',null,'reminder',null,'1 day 9 hours','1 day 12 hours','#ff0000',false,null,501,'["client_211",502]',null,true,false,null),
 (505,1,'سري',null,'other',null,'2 days 9 hours','2 days 10 hours','#997B1B',false,null,501,'[]',null,false,false,null),
 (506,1,'عطلة طويلة',null,'holiday',null,'-3 days','4 days','#00ff00',true,null,1,'[99999,7]',null,false,true,null),
 (507,1,'قديم',null,'project',null,'-40 days','-40 days 1 hour','#997B1B',false,null,501,'[502]',null,false,true,null),
 (508,2,'شركة تانية','سر','meeting',null,'10 hours','11 hours','#997B1B',false,null,10,'[501]',null,false,true,null),
 (510,1,'للحذف',null,'other',null,'3 days','3 days 1 hour','#997B1B',false,null,501,'[]',null,false,true,null),
 (511,1,'للحذف ٢',null,'other',null,'3 days','3 days 1 hour','#997B1B',false,null,502,'[]',null,false,true,null),
 (512,1,'محذوف',null,'other',null,'10 hours','11 hours','#997B1B',false,null,501,'[]',null,false,true,null),
 (513,1,'آخر الليل',null,'other',null,'23 hours','23 hours 30 minutes','#997B1B',false,null,501,'[]',null,false,true,null)) x(id,te,ti,de,ty,mt,s,e,c,al,lo,u,at,no,rec,pub,doc);
insert into leaves (id,tenant_id,user_id,leave_type_id,start_date,end_date,total_days,reason,status,created_at,updated_at) select x.id,1,x.u,(select min(id) from leave_types),today+x.s,today+x.e,1,x.r,x.st,t,t from d, (values (501,502,0,2,'سفر','pending'),(502,501,-1,60,null,'approved'),(503,502,4,4,'مرض','rejected'),(504,503,1,1,'x','cancelled'),(505,503,-60,60,'طويلة','approved')) x(id,u,s,e,r,st);
insert into attendances (id,tenant_id,user_id,date,check_in,check_out,status,created_at,updated_at) select x.id,1,x.u,today-x.ago,x.i::time,x.o::time,x.s,t,t from d, (values (501,502,0,'09:15','17:00','present'),(502,502,1,null,null,'absent'),(503,501,0,'18:00',null,'late'),(504,503,2,'08:00:30','08:00:10','present')) x(id,u,ago,i,o,s);
insert into employee_shifts (id,tenant_id,user_id,shift_id,effective_from,effective_to,is_active,created_at,updated_at) select x.id,1,x.u,(select min(id) from shifts where tenant_id=1 and deleted_at is null),today+x.s,today+x.e::int,x.a,t,t from d, (values (501,502,-90,null,true),(502,501,1,5,true),(503,503,-5,-1,true),(504,502,0,1,false)) x(id,u,s,e,a);
update projects set renewal_reminder_date=(select today from d)+1, renewal_note=case when id=401 then 'راجع العقد' end where id in (401,402);
update projects set start_date=(select today from d), end_date=(select today from d)+1 where id=401;
insert into roadmaps (id,tenant_id,name,project_id,status,progress,start_date,created_by,created_at,updated_at) select x.id,1,x.n,x.p::bigint,'active',0,today,501,t,t from d, (values (501,'خارطة الفيلا',401),(502,'بلا مشروع',null)) x(id,n,p);
insert into roadmap_milestones (id,tenant_id,roadmap_id,name,target_date,progress,status,"order",created_at,updated_at) select x.id,1,x.r,x.n,today+x.a,0,'pending',1,t,t from d, (values (501,501,'أول معلم',0),(502,502,'معلم بلا مشروع',1),(503,501,'بعيد',400)) x(id,r,n,a);
insert into roadmap_tasks (id,tenant_id,roadmap_id,name,status,due_date,"order",created_by,created_at,updated_at) select x.id,1,x.r,x.n,x.s,today+x.a,1,x.u,t,t from d, (values (501,501,'مهمة الخارطة','todo',0,501),(502,501,'خلصانة','completed',0,501),(503,501,'متأخرة','in_progress',-2,502),(504,502,'بلا مشروع','todo',1,501)) x(id,r,n,s,a,u);
insert into roadmap_task_assignees (roadmap_task_id,user_id,tenant_id,assigned_at,created_at,updated_at) select 501,242,1,t,t,t from d;
update invoices set due_date=(select today from d)-1, status='sent' where id=(select min(id) from invoices where tenant_id=1 and deleted_at is null);
do $$ declare r text; begin foreach r in array array['users','calendar_events','leaves','attendances','employee_shifts','roadmaps','roadmap_milestones','roadmap_tasks'] loop execute format('select setval(pg_get_serial_sequence(%L,%L),5000)',r,'id'); end loop; end $$;
commit;
