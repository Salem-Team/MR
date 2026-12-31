-- Tickets, indicators and notifications. Runs on the data of projects and tasks, after seed-work.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,department_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.dep,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (301,'desk','manager',101,'["dashboard.view","notifications.view","tickets.view","tickets.view_all","tickets.create","tickets.edit","tickets.delete","tickets.export","kpis.view","kpis.create","kpis.edit","kpis.delete","kpis.manage"]'),
 (302,'asker','employee',102,'["dashboard.view","notifications.view","tickets.view","tickets.create","tickets.edit","kpis.view"]'),
 (303,'helper','staff',101,'["dashboard.view","tickets.view","kpis.view","kpis.manage"]'),
 (304,'outsider','accountant',null::bigint,'["dashboard.view","notifications.view","tickets.view","kpis.view","kpis.edit"]')) x(id,name,role,dep,perms);

insert into tickets (id,ticket_number,subject,description,requester_id,assigned_to,client_id,status,priority,type,category,last_response_at,resolved_at,closed_at,resolution_notes,tenant_id,deleted_at,created_at,updated_at)
select x.id,x.n,x.s,x.de,x.r,x.a,x.c,x.st,x.p,x.ty,x.cat,t-x.last::interval,t-x.res::interval,t-x.clo::interval,x.notes,x.te,case when x.id=510 then t end,t-(x.id-500||' days')::interval,t-interval '1 hour' from d, (values
 (501,'TKT202601010001','الطابعة عطلانة','مش بتطبع',302,303::bigint,201::bigint,'open','high','support','أجهزة','2 hours',null,null,null,1),
 (502,'TKT202601010002','ميزة جديدة','عايز تقرير',302,null,null,'pending','low','feature',null,null,null,null,null,1),
 (503,'TKT202601010003','شكوى عميل','تأخير',301,302,202,'resolved','urgent','complaint',null,'1 day','3 hours',null,'اتحلت',1),
 (504,'TKT202601010004','سؤال','فين الملف',302,303,null,'closed','medium',null,'عام',null,null,'5 hours',null,1),
 (505,'TKT202601010005','Bug','screen',304,301,205,'open','medium','bug',null,'1 hour',null,null,null,1),
 (506,'TKT202601010006','نوع غريب','x',303,null,null,'open','medium','نوع قديم',null,null,null,null,null,1),
 (507,'TKT202601010007','أجنبي','سر',10,10,null,'open','high','support',null,null,null,null,null,2),
 (508,'TKT202601010008','للحذف','x',301,null,null,'open','low','general',null,null,null,null,null,1),
 (509,'TKT202601010009','محلولة للرد','x',302,303,null,'resolved','low','general',null,'4 days','2 days',null,'خلاص',1),
 (510,'TKT202601010010','محذوفة','x',302,303,null,'open','low','general',null,null,null,null,null,1)) x(id,n,s,de,r,a,c,st,p,ty,cat,last,res,clo,notes,te);
insert into ticket_messages (id,ticket_id,user_id,message,is_internal,attachments,created_at,updated_at) select x.id,x.tk,x.u,x.m,x.i,x.at::json,t-x.ago::interval,t from d, (values
 (501,501,302,'مش بتطبع',false,null,'3 hours'),(502,501,303,'هنشوفها',true,'[{"name":"a.png","path":"tickets/a.png"}]','2 hours'),(503,503,302,'اتأخرتوا',false,null,'2 days'),(504,503,301,'تمام',false,null,'1 day'),(505,505,304,'<b>شاشة</b>',false,null,'1 hour'),(506,509,302,'شكرا',false,null,'4 days')) x(id,tk,u,m,i,at,ago);

insert into employee_performance (id,user_id,year,month,performance_score,attendance_percentage,tenant_id,created_at,updated_at) select x.*,t,t from d, (values (501,101,extract(year from now())::int,extract(month from now())::int,82.55,91,1),(502,104,extract(year from now())::int,extract(month from now())::int,70.1,60,1),(503,102,extract(year from now())::int-1,1,10,10,1),(504,10,extract(year from now())::int,extract(month from now())::int,1,1,2)) x;
insert into kpis (id,name,description,department_id,calculation_type,calculation_rule,target_value,unit,is_active,created_by,tenant_id,deleted_at,created_at,updated_at)
select x.id,x.n,x.de,x.dep,x.ty,x.r::json,x.tg,x.u,x.act,301,x.te,case when x.id=517 then t end,t-(x.id||' minutes')::interval,t from d, (values
 (501,'إتمام المهام','كل المهام',null::bigint,'dynamic','{"type":"task_completion_percentage","performance_direction":"higher_is_better","project_id":null,"metric":"performance_score","count_incomplete_as_present":true,"status_filter":["todo","in_progress","review","completed"]}',90,'percentage',true,1),
 (502,'عدد المهام',null,null,'dynamic','{"type":"task_count","project_id":401}',3,'number',true,1),
 (503,'الحضور',null,null,'dynamic','{"type":"hr_attendance_rate","count_incomplete_as_present":false}',100,'percentage',true,1),
 (504,'حضور الهندسة',null,101,'dynamic','{"type":"hr_attendance_rate"}',50,'percentage',false,1),
 (505,'الأداء',null,null,'dynamic','{"type":"hr_employee_performance_avg","metric":"performance_score"}',80,'percentage',true,1),
 (506,'أداء المالية','حضور',102,'dynamic','{"type":"hr_employee_performance_avg","metric":"attendance_percentage"}',81,'percentage',true,1),
 (507,'الفواتير',null,null,'dynamic','{"type":"finance_invoice_total"}',100000,'currency',true,1),
 (508,'فواتير مدفوعة',null,null,'dynamic','{"type":"finance_invoice_total","invoice_statuses":["paid"]}',10000,'currency',true,1),
 (509,'المصروفات',null,null,'dynamic','{"type":"finance_expense_total","performance_direction":"lower_is_better"}',5000,'currency',true,1),
 (510,'الربح',null,null,'dynamic','{"type":"finance_net_profit","expense_statuses":[]}',1000,'currency',true,1),
 (511,'تقدم المشاريع',null,null,'dynamic','{"type":"project_avg_progress"}',30,'percentage',true,1),
 (512,'مشاريع خلصت',null,null,'dynamic','{"type":"project_completion_rate"}',50,'percentage',true,1),
 (513,'مشاريع متأخرة',null,null,'dynamic','{"type":"project_delayed_count","performance_direction":"lower_is_better"}',1,'number',true,1),
 (514,'رضا العملاء','يدوي',101,'manual',null,10,'number',true,1),(515,'يدوي فاضي',null,103,'manual',null,0,'number',true,1),(516,'أجنبي',null,null,'manual',null,5,'number',true,2),(517,'محذوف',null,null,'manual',null,5,'number',true,1),
 (518,'نوع قديم',null,null,'dynamic','{"type":"old_type"}',5,'number',true,1),(519,'مهام المالية',null,102,'dynamic','{"type":"task_count","status_filter":[]}',2,'number',true,1)) x(id,n,de,dep,ty,r,tg,u,act,te);
insert into kpi_periods (id,kpi_id,name,period_type,start_date,end_date,target_value,"order",tenant_id,created_at,updated_at) select x.*,t,t from d, (values
 (501,514,'الربع الأول','quarter','2026-01-01'::date,'2026-03-31'::date,8,1,1),(502,514,'الربع التاني','quarter','2026-04-01','2026-06-30',0,0,1),(503,507,'ديسمبر','month','2026-12-01','2026-12-31',5000,0,1),(504,501,'النصف','custom','2026-07-01','2026-12-31',50,0,1),(505,516,'سر','month','2026-01-01','2026-12-31',50,0,2),(506,513,'السنة','year','2026-01-01','2026-12-31',2,0,1)) x;
insert into kpi_measurements (id,kpi_id,kpi_period_id,measured_value,measured_at,calculation_method,notes,created_by,tenant_id,created_at,updated_at) select x.id,x.k,x.p,x.v,x.at::date,x.m,x.n,x.u,x.te,t,t from d, (values
 (501,514,501::bigint,6.5,'2026-02-01','manual','أول قياس',301,1),(502,514,502,9,'2026-05-01','manual',null,null,1),(503,514,null,8.25,(now()-interval '5 days')::date::text,'manual','الأخير',303,1),(504,507,503,4000,'2026-12-20','auto',null,301,1),(505,516,505,1,(now()-interval '5 days')::date::text,'manual','سر',10,2)) x(id,k,p,v,at,m,n,u,te);
insert into kpi_tasks (id,kpi_id,task_id,task_name,is_completed,completed_at,notes,created_by,tenant_id,created_at,updated_at) select x.id,x.k,x.ta,x.n,x.c,x.at::date,x.no,301,1,t,t from d, (values
 (501,514,401::bigint,'اسم قديم',false,null,null),(502,514,null,'مكالمة العملاء',true,'2026-12-01','تمت'),(503,507,null,'تحصيل',false,null,null)) x(id,k,ta,n,c,at,no);

delete from notifications where notifiable_id in (301,302,304);
insert into notifications (id,type,notifiable_type,notifiable_id,data,read_at,created_at,updated_at)
select ('00000000-0000-4000-8000-'||lpad(n::text,12,'0'))::uuid,'App\Notifications\SystemNotification','App\Models\User',case when n<=45 then 302 else 301 end,
 json_build_object('type',(array['info','warning','activity','weird'])[1+n%4],'title','إشعار <b>'||n||'</b>','message',repeat('نص ',n%5),'action_url',(array['/clients/1','https://evil.test/x','javascript:alert(1)',null])[1+n%4],'action_label','عرض','meta',json_build_array(),'priority',(array['high','x'])[1+n%2],'icon',(array['tabler-bell','<i>'])[1+n%2])::jsonb,
 case when n%3=0 then t-interval '1 hour' end,t-(n*7||' hours')::interval,t from d, generate_series(1,50) n;
select setval(pg_get_serial_sequence('tickets','id'),5000),setval(pg_get_serial_sequence('ticket_messages','id'),5000),setval(pg_get_serial_sequence('kpis','id'),5000),setval(pg_get_serial_sequence('kpi_periods','id'),5000),setval(pg_get_serial_sequence('kpi_measurements','id'),5000),setval(pg_get_serial_sequence('kpi_tasks','id'),5000);
commit;
