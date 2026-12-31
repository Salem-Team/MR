-- Contracts. Runs on the data of projects and tasks, after seed-work.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.branch,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (251,'signer','manager',null::bigint,'["dashboard.view","work.contracts.view","work.contracts.create","work.contracts.edit","work.contracts.delete","work.projects.view","work.projects.create","clients.view","clients.edit","finance.dashboard.view","finance.payments.create","finance.price_quotes.view","finance.price_quotes.create","finance.price_quotes.edit","settings.system.edit"]'),
 (252,'drafter','manager',null,'["dashboard.view","clients.view","work.contracts.view","work.contracts.create","work.contracts.edit"]'),
 (253,'reader','employee',null,'["dashboard.view","work.contracts.view"]'),
 (254,'blindsign','manager',null,'["dashboard.view","finance.figures.hidden","clients.view","work.contracts.view","work.contracts.create","work.contracts.edit","work.contracts.delete","work.projects.create","finance.price_quotes.view"]'),
 (255,'branchsign','branch_manager',1,'["dashboard.view","clients.view","work.contracts.view","work.contracts.edit","work.contracts.create"]')) x(id,name,role,branch,perms);
insert into site_contact_infos (id,type,label,value,value_extra,sort_order,is_active,slug,locality,telephone,created_at,updated_at) select x.*,t,t from d, (values
 (401,'branch','الفرع الرئيسي','شارع ٩ المقطم','https://maps.example/a',2,true,'a','المقطم','0100'),(402,'branch','المعادي','شارع ١٠',' not a link ',1,true,'b','المعادي',null),(403,'branch',null,'بلا اسم',null,3,true,'c',null,null),
 (404,'branch','مقفول','x',null,0,false,'d',null,null),(405,'phone','خط','0123',null,0,true,'e',null,null)) x;
update clients set email='client208@parity.test', phone='01000000208', address='عنوان ٢٠٨', unit_type='شقة', unit_area='150', visit_location='شارع الحصر' where id=208;
insert into price_quotes (id,tenant_id,quote_number,client_id,client_name,status,offer,subtotal,tax_amount,total,currency,quote_date,expiry_date,description,items,created_by,created_at,updated_at) select x.id,x.te,'Q-'||x.id,x.c,x.n,x.s,x.o::json,x.v,0,x.v,x.cur,'2026-12-01',x.e::date,x.d,'[]',241,t-(x.id||' minutes')::interval,t from d, (values
 (421,1,209,'عميل تسعير','accepted',null,45000.5,'EGP',null,'وصف العرض'),(422,1,null,'زائر','accepted',null,10,'EGP',null,null),(423,1,206,'عميل سعر','accepted','{"project":"فيلا ثلاثية","area":"200"}',7000,'USD','2027-01-01','تصميم'),
 (424,1,207,'عميل ثلاثي','rejected','{"area":"1"}',900,'EGP',null,'وصف 3D'),(425,1,207,'عميل ثلاثي','expired','{"project":""}',800,'EGP',null,null),(426,2,218,'أجنبي','accepted','{"project":"أجنبي"}',5,'EGP',null,null),(427,1,217,'محذوف','accepted',null,30,'EGP',null,null)) x(id,te,c,n,s,o,v,cur,e,d);

update contracts set updated_at=t-(id||' minutes')::interval, created_at=t-(id||' minutes')::interval from d;
insert into contracts (id,contract_number,subject,title,client_id,project_id,price_quote_id,party_type,party_id,party_name,location_type,location_id,location_link,type,value,currency,start_date,end_date,status,execution_type,fee_percent,description,terms,boq_document,created_by,tenant_id,created_at,updated_at)
select x.*,t-(x.column1||' minutes')::interval,t from d, (values
 (421,'C-421','عقد حصر','مشروع الحصر',208,null::bigint,null::bigint,'client',208,null,'branch',1,null,'service',0,'EGP','2026-11-01'::date,'2027-05-01'::date,'draft','boq',null::numeric,'وصف','شروط',null::json,241,1),
 (422,'C-422','عقد اشراف',null,209,null,null,'client',null,null,'site',401,'https://maps.example/a','other',null,'EGP',null,null,'draft','cost_plus',17.5,null,null,null,241,1),
 (423,'C-423','بلا قيمة',null,204,null,null,'client',204,null,null,null,null,'service',null,'EGP','2026-12-01',null,'draft',null,null,null,null,null,241,1),
 (424,'C-424','عقد السعر',null,206,null,301,'client',206,null,'manual',null,'أي مكان','service',5000,'EGP','2026-12-01','2027-01-01','draft','boq',null,null,null,null,241,1),
 (425,'C-425','قالب',null,null,null,null,'template',null,null,null,null,null,'other',500,'EGP',null,null,'draft',null,null,null,null,null,241,1),
 (426,'C-426','عقد موظف',null,null,null,null,'employee',243,null,null,null,null,'other',3000,'EGP','2026-01-01',null,'active',null,null,null,null,null,241,1),
 (427,'C-427','عقد طرف',null,null,null,null,'other',null,'شركة خارجية',null,null,null,'other',800,'USD','2026-01-01','2026-06-01','expired',null,null,null,null,null,241,1),
 (428,'C-428','عميل محذوف',null,217,null,null,'client',217,null,null,null,null,'service',10,'EGP',null,null,'completed','boq',null,null,null,null,241,1),
 (429,'C-429','أجنبي',null,218,null,null,'client',218,null,null,null,null,'service',10,'EGP',null,null,'draft','boq',null,null,null,null,10,2),
 (430,'C-430','مشروع مفتوح',null,213,null,null,'client',213,null,null,null,null,'service',60000,'','2026-10-01',null,'active','boq',null,null,null,null,241,1),
 (431,'C-431','مشروع تاني','عنوان المشروع التاني',201,null,null,'client',201,null,null,null,null,'service',1000,'EGP',null,'2027-03-01','active','cost_plus',10,null,null,null,241,1),
 (432,'C-432','للحذف',null,216,null,302,'client',216,null,null,null,null,'service',700.5,'EGP',null,null,'active','boq',null,null,null,null,241,1),
 (433,'C-433','للحذف ٢',null,null,null,null,null,null,null,null,null,null,'service',null,'EGP',null,null,'draft',null,null,null,null,null,241,1),
 (434,'C-434','عقد الدفعات',null,202,null,null,'client',202,null,null,null,null,'service',10000,'EGP','2026-12-01',null,'draft','cost_plus',5,null,null,null,241,1),
 (435,'C-435','عقد بالدولار',null,205,null,null,'client',205,null,null,null,null,'service',900,'USD',null,null,'draft','boq',null,null,null,null,241,1),
 (436,'C-436','بمستند محفوظ',null,210,null,null,'client',210,null,null,null,null,'service',100,'EGP','2026-09-09',null,'draft','boq',null,null,null,'{"title":"عقد خاص","basmala":"","fields":{"client_name":"اسم مكتوب","pct1":"40"},"sections":[{"heading":"أ","body":"ب"}],"kind":"boq"}',241,1),
 (437,'C-437','بمستند نوع تاني',null,210,null,null,'client',210,null,null,null,null,'service',333.33,'EGP',null,null,'cancelled','cost_plus',20,null,null,'{"title":"قديم","fields":{},"sections":[]}',241,1)) x;
insert into contract_payment_schedules (id,tenant_id,contract_id,title,percentage,amount,due_date,milestone,status,sort_order,created_at,updated_at) select x.id,1,x.c,x.n,x.p,x.a,x.d::date,x.m,x.s,x.o,t,t from d, (values
 (421,434,'مقدم',30,3000,'2026-12-01',null,'pending',0),(422,434,'تسليم',70,7000,null,'عند التسليم','due',1),(423,421,'أ',50,2000,'2026-12-01',null,'pending',0),(424,432,'مدفوعة',100,700.5,'2026-12-01',null,'paid',0)) x(id,c,n,p,a,d,m,s,o);
insert into contract_attachments (id,tenant_id,contract_id,filename,original_filename,file_path,file_size,mime_type,uploaded_by,created_at,updated_at) select x.*,241,t,t from d, (values (421,1,421,'a.pdf','عقد.pdf','contracts/421/a.pdf',2048,'application/pdf'),(422,1,421,'b.png','ختم.png','contracts/421/b.png',5000000,'image/png')) x;
insert into client_boqs (id,tenant_id,client_id,number,issued_at,status,admin_pct,vat_pct,discount,created_at,updated_at) select x.*,t,t from d, (values (421,1,208,'Q-421','2026-12-05'::date,'draft',10,14,50.25),(422,1,213,'Q-422',null,'draft',0,0,0)) x;
insert into client_boq_items (id,client_boq_id,group_no,group_name,code,description,unit,qty,unit_price,sort,extra,created_at,updated_at) select x.*,t,t from d, (values (421,421,2,'نجارة','B1','أبواب','عدد',4,2500.5,1,null::json),(422,421,1,'محارة','A1','حوائط','م2',120.5,85.75,1,'{"cost":50}'),(423,422,1,'بلا سعر','X','x','م',5,0,1,null)) x;
insert into client_activities (id,client_id,user_id,action,description,old_value,new_value,subject_type,subject_id,created_at) select x.*,'Contract',421,t-(x.column1||' minutes')::interval from d, (values
 (421,208,241,'contract_created','تم إنشاء عقد: C-421',null,null),(422,208,null,'contract_updated','تم تحديث عقد','أ','ب')) x;
insert into invoices (id,tenant_id,invoice_number,client_id,client_name,contract_id,subtotal,tax_rate,tax_amount,total,currency,status,invoice_date,items,created_by,created_at,updated_at) select 421,1,'INV-421',213,'عميل بلا رحلة',430,100,0,0,100,'EGP','sent','2026-12-01','[]',241,t,t from d;
update tenant_work_counters c set contracts_total=n.total, contracts_draft=n.draft, contracts_active=n.active, contracts_completed=n.completed, contracts_active_value_sum=n.worth from (select count(*) total, count(*) filter (where status='draft') draft, count(*) filter (where status='active') active, count(*) filter (where status='completed') completed, sum(value) filter (where status='active') worth from contracts where tenant_id=1 and deleted_at is null) n where c.tenant_id=1;
select setval(pg_get_serial_sequence(x,'id'), 20000) from unnest(array['users','contracts','contract_payment_schedules','contract_attachments','site_contact_infos','price_quotes','invoices','payments','client_boqs','client_boq_items','client_activities','client_assignments','projects','cost_centers','project_boqs','journal_entries']) x;
commit;
