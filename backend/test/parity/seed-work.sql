-- Projects and tasks. Runs on the finance data, after seed-finance.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.branch,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (241,'director','manager',null::bigint,'["dashboard.view","work.projects.view","work.projects.create","work.projects.edit","work.projects.delete","work.projects.export","work.projects.boq_freeze","work.tasks.view","work.tasks.create","work.tasks.edit","work.tasks.delete","work.contracts.view","work.contracts.create","work.contracts.edit","work.contracts.export","clients.view","clients.edit","finance.dashboard.view","finance.expenses.view","finance.expenses.create","finance.expenses.approve","finance.price_quotes.view","finance.progress_claims.view","finance.progress_claims.create","warehouses.main.view","warehouses.movements.view","warehouses.movements.create","warehouses.suppliers.view","warehouses.suppliers.create","assets.main.view","assets.main.assign","assets.main.edit"]'),
 (242,'pm','employee',null,'["dashboard.view","work.projects.view","work.projects.create","work.projects.edit","work.projects.delete","work.projects.optional_honorarium","work.tasks.view","work.tasks.create","work.tasks.edit","work.tasks.delete","assets.main.view","warehouses.movements.view","warehouses.suppliers.view"]'),
 (243,'crew','employee',null,'["dashboard.view","work.projects.view","work.tasks.view","work.tasks.edit","work.tasks.create","work.tasks.delete"]'),
 (244,'blindpm','manager',null,'["dashboard.view","finance.figures.hidden","work.projects.view","work.projects.create","work.projects.edit","work.projects.delete","work.projects.boq_freeze","work.tasks.view","work.tasks.create","work.contracts.view","clients.view","finance.expenses.view","finance.progress_claims.view","warehouses.movements.view","assets.main.view"]'),
 (245,'looker','manager',null,'["dashboard.view","work.projects.view"]'),
 (246,'lead1','branch_manager',1,'["dashboard.view","work.projects.view","work.projects.edit","work.tasks.view","work.tasks.edit","work.tasks.delete","clients.view","work.contracts.view","finance.expenses.view"]'),
 (247,'tasker','manager',null,'["dashboard.view","work.tasks.view","work.tasks.edit"]')) x(id,name,role,branch,perms);

update projects set updated_at=t-(id||' minutes')::interval, created_at=t-(id||' minutes')::interval from d;
update projects set budget='{"honorarium":5000,"fees":250.5,"total":5250.5}', government_entity='جهاز المدينة', city='الشيخ زايد', work_type='تشطيب', end_date='2026-10-01' where id=201;
insert into projects (id,code,name,description,client_id,status,progress,start_date,end_date,budget,currency,project_manager_id,created_by,tenant_id,branch_id,government_entity,city,work_type,unit_type,unit_area,site_address,custom_fields,stage_states,renewal_reminder_date,renewal_note,consumed_budget_amount,created_at,updated_at)
select x.*,t-(x.column1||' minutes')::interval,t-((x.column1*7)%100||' hours')::interval from d, (values
 (401,'W-401','فيلا التجمع','وصف الأعمال',201,'in_progress',10,'2026-07-01'::date,'2026-11-15'::date,'{"honorarium":100000,"fees":2000,"total":102000}'::json,'EGP',242,241,1,1,'جهاز القاهرة الجديدة','التجمع','تشطيب','فيلا','320','https://maps.example/x',null::json,'{"drawings":"current","visit":"done"}'::json,'2027-03-01'::date,'تجديد الرخصة',1500.5),
 (402,'W-402','شقة المعادي',null,204,'planning',35,'2026-12-01',null,'{"honorarium":5000,"total":5000}','USD',242,241,1,null,null,'المعادي',null,null,null,null,null,null,null,null,0),
 (403,'W-403','مكتب بلا عميل',null,null,'on_hold',20,'2026-03-01','2026-06-30',null,'EGP',null,241,1,null,'جهاز المدينة',null,'مقاولات وإنشاءات',null,null,null,null,null,null,null,0),
 (404,'W-404','ملغي قديم',null,216,'cancelled',15,'2025-01-01','2025-06-30','{"total":0}','EGP',111,241,1,1,null,null,null,null,null,null,null,null,null,null,0),
 (405,'W-405','خلصان بمهام ناقصة',null,211,'completed',100,'2025-02-01','2025-12-31','{"total":700}','EGP',242,241,1,null,null,null,null,null,null,null,null,null,null,null,0),
 (406,'W-406','للحذف','يتحذف',216,'planning',0,'2026-12-20','2027-02-01',null,'EGP',242,241,1,null,null,null,null,null,null,null,null,null,null,null,0),
 (407,'W-407','للحذف ٢',null,null,'planning',0,'2026-12-21','2027-02-01',null,'EGP',242,241,1,null,null,null,null,null,null,null,null,null,null,null,0),
 (408,'F-408','مشروع أجنبي',null,218,'in_progress',0,'2026-12-01','2027-02-01','{"total":99}','EGP',10,10,2,null,'جهاز أجنبي','بلد أجنبي',null,null,null,null,null,null,null,null,0)) x;
update projects set custom_fields='{"cf_1":"قيمة"}' where id=201;
insert into project_user (id,project_id,user_id,role,created_at,updated_at) select x.*,t,t from d, (values (401,401,243,'engineer'),(402,401,241,null),(403,403,242,'member'),(404,402,246,'member'),(405,401,242,'member')) x;
update clients set unit_type='فيلا', unit_area='300', unit_location='أكتوبر', visit_location='شارع ١' where id=201;

-- Contracts: one of a visible value, one still a draft, two on one project.
update contracts set project_id=201 where id=201;
insert into contracts (id,contract_number,subject,title,client_id,project_id,type,value,currency,start_date,end_date,status,execution_type,fee_percent,created_by,tenant_id,created_at,updated_at) select x.*,t-(x.column1||' minutes')::interval,t from d, (values
 (401,'C-401','عقد الفيلا',null,201,401,'service',100000.75,'EGP','2026-07-01'::date,'2026-12-31'::date,'active','cost_plus',12.5,241,1),(402,'C-402','','ملحق الفيلا',201,401,'service',5000,'EGP','2026-08-01',null,'draft','boq',null,241,1),
 (403,'C-403','عقد الشقة',null,204,402,'service',0,'USD','2026-12-01','2027-06-01','draft','boq',null,241,1)) x;
insert into contract_payment_schedules (id,tenant_id,contract_id,title,percentage,amount,due_date,status,sort_order,deleted_at,created_at,updated_at) select x.id,1,x.c,x.n,x.p,x.a,x.d::date,x.s,x.o,case when x.gone then t end,t,t from d, (values
 (401,402,'دفعة تانية',50,2500.5,null,'pending',2,false),(402,402,'مقدم',50,2499.5,'2026-08-01','paid',1,false),(403,402,'محذوفة',0,1,null,'due',3,true),(404,201,'مقدم',10,null,'2026-01-05','due',1,false)) x(id,c,n,p,a,d,s,o,gone);
insert into client_boqs (id,tenant_id,client_id,number,issued_at,status,admin_pct,vat_pct,discount,created_at,updated_at) select x.*,t,t from d, (values (401,1,201,'Q-401','2026-07-05'::date,'draft',10,14,100),(402,1,204,'Q-402',null,'draft',0,0,0)) x;
insert into client_boq_items (id,client_boq_id,group_no,group_name,code,sub_statement,description,unit,qty,unit_price,sort,notes,extra,created_at,updated_at) select x.*,t,t from d, (values
 (401,401,2,'كهرباء','E1',null,'أسلاك','م',10.5,20.25,1,null,null::json),(402,401,1,'أعمال مدنية','C2','بياض','بياض محارة','م2',100,55.5,2,'ملاحظة','{"cost":30}'),(403,401,1,'أعمال مدنية','C1',null,'هدم','م3',3,100,1,null,null)) x;
insert into project_boqs (id,tenant_id,project_id,number,issued_at,admin_pct,vat_pct,discount,total,items,estimated_cost,frozen_by,frozen_at,created_at,updated_at) select x.*,t-interval '3 days',t,t from d, (values
 (401,1,401,'Q-1','2026-07-01'::date,10,14,0,60000,'[{"group_no":1,"group_name":"قديم","code":"A","sub_statement":null,"description":"قديم","unit":"م","qty":"1.000","unit_price":"60000.00","notes":null,"extra":null}]'::json,30000,241),
 (402,1,401,'Q-2',null,10,14,0,80000.5,'[{"group_no":1,"group_name":"أعمال","code":"A","sub_statement":"فرعي","description":"وصف","unit":"م","qty":"2.000","unit_price":"40000.25","notes":"ن","extra":{"cost":"9"}}]',40000,241)) x;

-- Files, design cards and stages.
insert into project_attachments (id,project_id,filename,original_filename,file_path,file_size,mime_type,uploaded_by,design_type,created_at,updated_at) select x.*,t-(x.column1||' minutes')::interval,t from d, (values
 (401,401,'a.pdf','رخصة.pdf','projects/401/a.pdf',1024,'application/pdf',241,null),(402,401,'b.png','صورة.png','projects/401/b.png',2500000,'image/png',null,null),(403,401,'c.pdf','مخطط 2D.pdf','projects/401/c.pdf',500,'application/pdf',242,'design_2d'),
 (404,401,'e.dwg','لوحة.dwg','projects/401/e.dwg',3000,'application/x',242,'technical_drawings'),(405,201,'f.pdf','عقد قديم.pdf','projects/201/f.pdf',99999,'application/pdf',111,null),(406,408,'g.pdf','أجنبي.pdf','projects/408/g.pdf',10,'application/pdf',10,null)) x;
insert into project_design_stages (id,tenant_id,project_id,type,status,assignee_id,due_date,created_at,updated_at) select x.*,t,t from d, (values (401,1,401,'design_2d','in_progress',243,'2026-12-20'::date),(402,1,402,'technical_drawings',null,null,'2027-01-10')) x;
update client_documents set file_size=(id-200)*1024 where id between 201 and 207;
insert into client_documents (id,client_id,file_type,name,original_filename,filename,file_path,file_size,mime_type,uploaded_by,created_at,updated_at) select x.*,t-(x.column1||' minutes')::interval,t from d, (values
 (401,201,'2d','مخطط العميل','p.pdf','p.pdf','clients/201/p.pdf',4096,'application/pdf',241),(402,201,'بطاقة معاينة','','card.pdf','card.pdf','clients/201/card.pdf',1024,'application/pdf',241),(403,204,'تصميم 2D','تاني','q.pdf','q.pdf','clients/204/q.pdf',700,'application/pdf',206),(404,201,null,'بلا نوع','z.pdf','z.pdf','clients/201/z.pdf',10,'application/pdf',241)) x;
insert into client_assignments (id,tenant_id,client_id,stage,user_id,assigned_at,completed_at,created_at,updated_at) select x.id,1,201,x.s,206,t-interval '9 days',case when x.done then t-interval '2 days' end,t,t from d, (values (401,'design2d',true),(402,'design3d',false)) x(id,s,done);
insert into module_settings (key,value,created_at,updated_at) select k,v::json,t,t from d, (values
 ('projects.stages.1','[{"key":"visit","title":"المعاينة","visible":true},{"key":"data","title":"بيانات العميل","visible":true},{"key":"extra","title":"مرحلة خاصة","visible":true},{"key":"design3d","title":"3D","visible":false},{"key":"drawings","title":"اللوحات","visible":true}]'),
 ('projects.project_form.1','{"steps":[{"key":"project","title":"المشروع"},{"key":"more","title":"أكتر"}],"review":true,"fields":[{"key":"name","label":"الاسم","visible":true,"required":true,"step":"project"},{"key":"budget.honorarium","label":"الأتعاب المتفق عليها","visible":true,"required":true,"step":"project"},{"key":"work_type","label":"الأعمال","type":"select","options":["أ","ب"],"visible":true,"required":false,"step":"more"},{"key":"cf_1","label":"حقل خاص","type":"text","visible":true,"required":false,"step":"more"}]}')) x(k,v);

-- Tasks.
update tasks set updated_at=t-(id||' minutes')::interval, created_at=t-(id||' minutes')::interval from d;
insert into tasks (id,name,description,government_entity,city,project_id,assigned_to,priority,status,progress,start_date,due_date,completed_at,created_by,tenant_id,created_at,updated_at) select x.*,t-(x.column1||' minutes')::interval,t-((x.column1*7)%100||' hours')::interval from d, (values
 (401,'تأسيس كهرباء','وصف المهمة','جهاز القاهرة الجديدة','التجمع',401,243,'high','in_progress',50,'2026-12-01'::date,'2026-12-20'::date,null::date,241,1),
 (402,'تشطيب حوائط',null,null,'المعادي',401,242,'medium','completed',100,'2026-08-01','2026-08-20','2026-08-18',242,1),
 (403,'معاينة الموقع',null,'جهاز المدينة',null,401,null,'urgent','todo',0,null,null,null,241,1),
 (404,'مراجعة اللوحات',null,null,null,402,246,'low','review',75,'2026-12-10','2027-01-20',null,241,1),
 (405,'مهمة ملغاة',null,null,null,401,243,'low','cancelled',0,null,'2026-01-01',null,241,1),
 (406,'ناقصة على خلصان',null,null,null,405,242,'medium','completed',100,null,'2025-10-10','2025-10-09',241,1),
 (407,'أجنبية',null,'جهاز أجنبي','بلد أجنبي',408,10,'medium','todo',0,null,'2026-01-01',null,10,2),
 (408,'متأخرة بلا مشروع',null,null,null,302,111,'medium','todo',0,null,'2026-11-01',null,241,1),
 (409,'خلصت الشهر ده',null,null,null,403,242,'medium','completed',100,null,null,'2026-12-05',241,1),
 (410,'للحذف',null,null,null,401,243,'medium','todo',0,null,'2027-01-01',null,241,1),
 (411,'للحذف ٢',null,null,null,402,246,'medium','todo',0,null,null,null,241,1)) x;
insert into task_subtasks (id,task_id,title,government_entity,city,is_completed,assigned_to,order_index,created_by,created_at,updated_at) select x.*,t,t from d, (values
 (401,401,'شد أسلاك',null,'التجمع',true,243,1,241),(402,401,'تركيب لوحة','جهاز',null,false,242,2,241),(403,401,'اختبار',null,null,false,null,3,241),(404,403,'تصوير',null,null,false,243,1,241),(405,407,'أجنبي',null,null,false,10,1,10)) x;
insert into tags (id,name,color,icon,tenant_id,created_at,updated_at) select x.*,t,t from d, (values (401,'عاجل','#DC2626','bug',1),(402,'موقع','#10B981',null,1),(403,'أجنبي','#000000',null,2)) x;
insert into task_tag (id,task_id,tag_id,created_at,updated_at) select x.*,t,t from d, (values (401,401,401),(402,401,402),(403,404,402)) x;
insert into task_attachments (id,task_id,filename,original_filename,file_path,file_size,mime_type,uploaded_by,view_count,is_completed,created_at,updated_at) select x.*,t-(x.column1||' minutes')::interval,t from d, (values (401,401,'a.pdf','كراسة.pdf','task-attachments/401/a.pdf',2048,'application/pdf',241,3,false),(402,401,'b.png','صورة.png','task-attachments/401/b.png',10,'image/png',243,0,true),(403,407,'c.png','أجنبي.png','task-attachments/407/c.png',10,'image/png',10,0,false)) x;
insert into task_subtask_attachments (id,task_subtask_id,filename,original_filename,file_path,file_size,mime_type,uploaded_by,view_count,created_at,updated_at) select 401,401,'s.pdf','فرعي.pdf','x/s.pdf',1024,'application/pdf',243,1,t,t from d;
insert into task_comments (id,task_id,user_id,content,type,is_edited,read_at,location_lat,location_lng,location_label,created_at,updated_at) select x.id,401,x.u,x.c,x.ty,x.e,case when x.r then t-interval '1 hour' end,x.la,x.ln,x.lb,t-(x.ago||' minutes')::interval,t from d, (values
 (401,241,'ابدأوا','text',false,true,null::numeric,null::numeric,null,900),(402,243,'','location',false,false,30.0444196,31.2357116,'الموقع',400),(403,242,'تمام','text',true,false,null,null,null,100),(404,241,'صورة','image',false,false,null,null,null,50)) x(id,u,c,ty,e,r,la,ln,lb,ago);
insert into task_comment_attachments (id,task_comment_id,file_path,original_filename,mime_type,file_size,type,created_at,updated_at) select 401,404,'x/i.png','i.png','image/png',55,'image',t,t from d;
insert into task_activities (id,task_id,user_id,action,field_name,old_value,new_value,description,created_at) select x.*,t-(x.column1||' minutes')::interval from d, (values
 (401,401,241,'created',null,null,null,null),(402,401,241,'status_changed','status','todo','in_progress',null),(403,401,243,'subtask_added',null,null,'شد أسلاك',null),(404,401,243,'updated','name','أ','ب',null),(405,401,242,'subtask_completed',null,null,null,null),(406,401,242,'custom',null,null,null,'وصف جاهز'),(407,401,242,'something',null,null,null,null),(408,401,242,'attachment_added',null,null,'ملف',null),(409,401,242,'updated',null,null,null,null),(410,401,242,'tag_detached',null,null,'عاجل',null)) x;
insert into task_dependencies (id,task_id,depends_on_task_id,created_by,created_at,updated_at) select x.*,241,t,t from d, (values (401,410,401),(402,403,410)) x;

insert into tenant_work_counters (tenant_id,projects_total,projects_in_progress,projects_planning,tasks_total,tasks_todo,tasks_completed,created_at,updated_at) select 1,9,4,3,11,2,4,t,t from d;

-- Money and materials of the villa.
insert into cost_centers (id,code,name,project_id,is_active,tenant_id,created_at,updated_at) select 401,'CC-401','مركز الفيلا',401,true,1,t,t from d;
insert into expenses (id,tenant_id,expense_number,project_id,cost_center_id,category,description,amount,currency,exchange_rate,expense_date,status,created_by,created_at,updated_at) select x.id,1,'E-'||x.id,x.p,x.c,(select category from expenses limit 1),x.n,x.a,'EGP',x.r,x.d::date,x.s,241,t,t from d, (values
 (401,401,null::bigint,'أسمنت',1000.25,1,'2026-12-01','approved'),(402,null,401,'نقل',50,2,'2026-12-03','paid'),(403,401,null,'مرفوض',999,1,'2026-12-03','rejected')) x(id,p,c,n,a,r,d,s);
insert into warehouses (id,name,code,type,project_id,is_active,tenant_id,created_at,updated_at) select 401,'مخزن الفيلا','W401','site',401,true,1,t,t from d;
insert into stock_movements (id,tenant_id,item_id,warehouse_id,project_id,client_id,type,quantity,previous_quantity,new_quantity,movement_date,reference_type,reference_id,user_id,created_at,updated_at) select x.id,1,x.i,x.w,x.p,x.c,x.ty,x.q,50,50+x.q,x.d::date,x.rt,x.ri,241,t,t from d, (values
 (401,201,201,401,null::bigint,'out',-5,'2026-12-01',null,null::bigint),(402,202,201,401,null,'out',-2,'2026-12-02',null,null),(403,201,401,null,null,'in',8,'2026-12-03',null,null),(404,201,401,null,null,'transfer',4,'2026-12-04',null,null),(405,201,201,null,201,'out',-1,'2026-12-05',null,null)) x(id,i,w,p,c,ty,q,d,rt,ri);
update assets set assigned_to=243, assigned_at='2026-12-01 10:00' where id=203;
insert into supply_orders (id,tenant_id,number,client_id,supplier_id,status,requested_by,requested_at,created_at,updated_at) select 401,1,'SO-401',201,(select min(id) from suppliers where tenant_id=1 and deleted_at is null),'ordered',241,t,t,t from d;
select setval(pg_get_serial_sequence(x,'id'), 10000) from unnest(array['users','projects','project_user','contracts','contract_payment_schedules','client_boqs','client_boq_items','project_boqs','project_attachments','project_design_stages','client_documents','client_assignments','tasks','task_subtasks','tags','task_tag','task_attachments','task_comments','task_activities','task_dependencies','cost_centers','expenses','warehouses','stock_movements','supply_orders','client_activities','audit_logs']) x where to_regclass(x) is not null;
commit;
