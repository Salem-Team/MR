-- The technical office: who studies materials, clients at each point of a study, their stock and orders. Runs on the data of projects and tasks.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t, current_date today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,x.te,null,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (701,'surveyor','technical_office',1,'["workflow.materials.manage","clients.boq.view"]'),
 (702,'matview','staff',1,'["workflow.materials.view","clients.view","leads.view","finance.figures.hidden"]'),
 (703,'matafter','manager',1,'["workflow.materials.manage","workflow.materials.edit_approved","clients.view","leads.view"]'),
 (704,'mathead','staff',1,'["workflow.materials.view","workflow.materials.add","workflow.manager.technical_office","clients.view","leads.view"]'),
 (705,'mathelp','staff',1,'["workflow.materials.manage","workflow.helpers.act","finance.figures.hidden"]'),
 (706,'matother','admin',2,'[]'),
 (707,'buyer2','accountant',1,'["finance.view","finance.supplier_invoices.view","finance.supplier_invoices.edit","workflow.materials.view"]')) x(id,name,role,te,perms);
insert into user_role (user_id,role_id) select 701, id from roles where slug='technical_office' and deleted_at is null;
update workflow_stages set department='technical_office', config='{"fields":[{"id":"f_1","label":"نص","type":"text","state":"optional"},{"id":"f_2","label":"مبلغ","type":"money","state":"optional"},{"id":"f_3","label":"صور","type":"files","state":"optional"},{"id":"f_4","label":"مخفي","type":"text","state":"hidden"}]}' where tenant_id=1 and key='materials';
insert into clients (id,tenant_id,name,phone,status,unit_type,unit_area,created_at,updated_at) select x.id,x.te,x.n,'0100'||x.id,'active',x.ut,x.ua,t-(x.id||' minutes')::interval,t from d, (values
 (701,1,'عميل دراسة','شقة',120),(702,1,'عميل جديد بلا خامات',null,null),(703,1,'عميل معتمد','فيلا',300),(704,1,'عميل راجع',null,null),(705,1,'عميل مساعد',null,null),(706,2,'Foreign study',null,null),(707,1,'عميل أول دراسة',null,null)) x(id,te,n,ut,ua);
insert into client_helpers (client_id,user_id) values (705,705);
insert into client_documents (id,tenant_id,client_id,name,file_path,file_type,review_status,filename,original_filename,file_size,mime_type,uploaded_by,created_at,updated_at) select x.*,'f','f',1,'x',1,t,t from d, (values
 (701,1,701,'قديم','clients/a.pdf','2d',null),(702,1,701,'معتمد','clients/b.pdf','2d','approved'),(703,1,701,'سعر','clients/c.pdf','عرض سعر',null),(704,1,701,'معاينة','clients/d.pdf','site_visit',null),(705,1,701,'حصر','clients/e.pdf','حصر الخامات',null),(706,1,701,'صورة','clients/f.png','drawings',null),(707,1,703,'2d','clients/g.pdf','2d',null)) x;
insert into client_assignments (id,tenant_id,client_id,stage,user_id,assigned_at,completed_at,meta,created_at,updated_at) select x.id,x.te,x.c,x.s,x.u::bigint,t-(x.h||' hours')::interval,case when x.done then t-((x.h-1)||' hours')::interval end,x.m::json,t,t from d, (values
 (701,1,701,'data',204,90,true,'{"returned":false}'),(702,1,701,'visit',205,80,true,'{"returned":false}'),(703,1,701,'meeting',210,70,true,'{"cost_type":"cost_plus"}'),(704,1,701,'materials',701,60,false,'{"fields":{"f_1":"قيمة","f_2":500,"f_3":[706,999]}}'),
 (705,1,702,'materials',701,50,false,null),(706,1,703,'materials',701,45,true,'{"returned":false}'),(707,1,703,'offer',209,44,false,null),(708,1,704,'materials',701,43,true,'{"returned":true}'),(709,1,704,'design2d',206,42,false,null),
 (710,1,705,'materials',208,41,false,null),(711,2,706,'materials',706,40,false,null),(712,1,209,'materials',208,39,false,null),(713,1,707,'materials',null,38,false,null)) x(id,te,c,s,u,h,done,m);
insert into client_activities (id,client_id,user_id,action,description,old_value,new_value,created_at) select x.*, t-(x.column1||' minutes')::interval from d, (values
 (701,701,701,'workflow_updated','فتح مرحلة «الخامات»',null,null),(702,701,701,'workflow_updated','فتح مرحلة «'||'العرض المالي'||'»',null,null),(703,701,701,'stage_note','ملاحظة','نص الملاحظة','materials'),(704,701,701,'stage_note','ملاحظة','ملاحظة عرض','offer'),(705,701,701,'invoice_created','فاتورة 500',null,null),(706,701,1,'client_created','إنشاء',null,null)) x;
insert into inventory_items (id,tenant_id,warehouse_id,name,category,quantity,reserved_quantity,unit,purchase_price,brand,created_at,updated_at) select x.*,t,t from d, (values
 (701,1,201,'جبس','مواد',50,20,'م2',10.00,'ب'),(702,1,202,'جبس','مواد',30,0,'م2',12.00,null),(703,1,201,'بلاط','مواد',5,0,null::text,null::numeric,null),(704,1,206,'خشب زان','مواد',10,0,'متر',100.00,null)) x;
insert into supply_orders (id,tenant_id,client_id,number,status,requested_by,requested_at,supplier_id,notes,created_at,updated_at) select x.id,1,x.c,x.nu,x.s,x.u,t-(x.d||' days')::interval,x.su::bigint,null,t,t from d, (values
 (701,701,'SO-701','requested',701,10,null),(702,703,'SO-702','requested',701,3,202),(703,703,'SO-703','ordered',1,3,202),(704,705,'SO-704','ordered',705,1,201),(705,701,'SO-705','requested',1,1,201)) x(id,c,nu,s,u,d,su);
insert into client_materials (id,tenant_id,client_id,name,spec,quantity,unit,availability,available_qty,reserved_qty,warehouse_id,ordered_qty,supply_order_id,note,created_at,updated_at) select x.id,1,x.c,x.n,null,x.q,x.u,x.av,x.aq,x.r,x.w::bigint,x.oq::numeric,x.so::bigint,x.no,t,t from d, (values
 (701,701,'جبس',20,'م2','available',20,20,201,null,null,'م'),(702,701,'رخام',12,'م2','unavailable',0,0,null,12,701,null),(703,701,'بلاط',8,'م2','unavailable',0,0,null,null,null,null),(704,701,'سلك',7.5,'متر','unavailable',0,0,null,null,null,null),(705,703,'باب',2,'قطعة','unavailable',0,0,null,2,702,null),
 (706,703,'شباك',3,'قطعة','unavailable',0,0,202,3,703,null),(707,705,'رخام',4,'م2','partial',1,0,null,3,704,null),(708,701,'باب',5,'قطعة','unavailable',0,0,203,5,705,null),(709,704,'سقف',1,'م2','unavailable',0,0,null,null,null,null),(710,703,'بلاط',4,'م2','unavailable',0,0,null,null,null,null)) x(id,c,n,q,u,av,aq,r,w,oq,so,no);
select setval(pg_get_serial_sequence(x,'id'), 5000) from unnest(array['users','clients','client_documents','client_assignments','client_activities','inventory_items','supply_orders','client_materials','journal_entries','journal_entry_lines','stock_movements']) x;
commit;
