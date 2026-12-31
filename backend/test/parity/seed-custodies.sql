-- Money given to employees. Runs on the data of projects and tasks, which has the finance data under it.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t, current_date today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.b,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (401,'treasurer','staff',null::bigint,'["dashboard.view","finance.custodies.view","finance.custodies.create","finance.custodies.edit","finance.custodies.delete","finance.custodies.approve"]'),
 (402,'clerk','staff',null,'["dashboard.view","finance.custodies.view","finance.custodies.create","finance.custodies.edit"]'),
 (403,'instant','staff',null,'["finance.custodies.view","finance.custodies.create","finance.custodies.activate_on_create"]'),
 (404,'holder','employee',1,'["dashboard.view","notifications.view"]'),
 (405,'custbranch','branch_manager',1,'["finance.custodies.view","finance.custodies.create","finance.custodies.edit","finance.custodies.delete","finance.custodies.approve"]'),
 (406,'cosigner','staff',2,'["finance.custodies.view","finance.custodies.approve"]')) x(id,name,role,b,perms);
insert into custodies (id,tenant_id,code,amount,employee_id,branch_id,status,total_expenses,remaining_amount,collected_amount,payment_method,bank_account_id,cost_center_id,client_id,client_file_id,company_percentage,purpose,created_by,given_at,settled_by_accountant,accountant_approved_by,admin_approved_by,admin_approved_at,deleted_at,created_at,updated_at)
select x.id,x.te,'CUST-'||extract(year from today)||'-'||lpad((x.id-400)::text,4,'0'),x.a,x.e,x.b::bigint,x.s,x.sp,x.a+x.col-x.sp,x.col,x.m,x.bank::bigint,x.cc::bigint,x.cl::bigint,x.f::bigint,x.pc,x.p,x.cb,t-(x.id-400||' days')::interval,x.sa::bigint,case when x.s in ('approved','closed','settled') then 401 end,case when x.s in ('approved','closed','settled') then 1 end,case when x.s in ('approved','closed','settled') then t-interval '1 day' end,case when x.id=412 then t end,t-(x.id-400||' days')::interval,t from d, (values
 (401,1,1000,404,1,'pending_accountant_approval',0,0,'cash',null,201,211,301,10,'مواد',401,null),
 (402,1,500,404,1,'pending_admin_approval',0,0,null,null,null,null,null,0,null,402,null),
 (403,1,2000,404,1,'approved',300,100,'cash',null,201,211,301,12.5,'موقع العميل',401,null),
 (404,1,800,231,null,'approved',0,0,'bank_transfer',302,null,null,null,0,'سفر',402,null),
 (405,1,600,404,1,'closed',250,0,'cash',null,202,216,null,0,null,401,null),
 (406,1,400,404,1,'settled',400,0,'cash',null,null,null,null,0,null,401,401),
 (407,1,90,404,1,'rejected',0,0,'cash',null,null,null,null,0,'مرفوضة',401,null),
 (408,1,700,112,2,'pending_admin_approval',0,0,'bank_transfer',302,103,null,null,0,'فرع تاني',402,null),
 (409,2,5000,10,null,'approved',0,0,'cash',null,null,null,null,0,'شركة تانية',10,null),
 (410,1,300,404,1,'closed',0,50,'cash',null,null,null,null,0,'رد كامل',402,401),
 (411,1,150,112,2,'approved',0,0,'cash',null,null,null,null,0,'للحذف',401,null),
 (412,1,10,404,1,'approved',0,0,'cash',null,null,null,null,0,'محذوفة',401,null)) x(id,te,a,e,b,s,sp,col,m,bank,cc,cl,f,pc,p,cb,sa);
insert into custody_expenses (id,tenant_id,custody_id,amount,description,expense_date,type,expense_category,status,payment_method,cost_center_id,account_id,analysis_id,created_by,deleted_at,created_at,updated_at)
select x.id,x.te,x.c,x.a,x.de,today-x.ago,x.ty,x.k,x.s,'cash',x.cc::bigint,x.ac::bigint,x.an::bigint,x.u,case when x.id=409 then t end,t-(x.ago||' days')::interval,t from d, (values
 (401,1,403,300,'خامات قديمة',5,'expenses','other','approved',null,null,null,404),(402,1,403,120.5,'مواصلات',3,'expenses','transportation','pending',202,313,302,404),(403,1,403,75,'رسوم',2,'fees','fees','pending',null,314,null,401),(404,1,403,60,'مرفوض',4,'fees','fees','rejected',null,null,null,404),
 (405,1,405,150,'بند',9,'expenses','other','approved',201,313,302,404),(406,1,405,100,'بند تاني',8,'fees','fees','approved',null,null,null,404),(407,1,404,40,'تذكرة',1,'expenses','transportation','pending',null,312,null,231),(408,2,409,1,'سر',1,'expenses','other','pending',null,null,null,10),(409,1,403,5,'محذوف',1,'expenses','other','pending',null,null,null,404),
 (410,1,403,44,'للرفض',1,'fees','fees','pending',null,null,null,404),(411,1,404,11,'للحذف',1,'fees','fees','pending',null,null,null,231)) x(id,te,c,a,de,ago,ty,k,s,cc,ac,an,u);
insert into custody_documents (id,tenant_id,custody_id,custody_expense_id,type,file_path,file_name,mime_type,file_size,uploaded_by,created_at,updated_at) select x.*,t,t from d, (values (401,1,403,401,'invoice','custodies/a.pdf','a.pdf','application/pdf',10,404),(402,1,403,null::bigint,'other','custodies/b.png','b.png','image/png',20,401),(403,1,403,402,'receipt','custodies/c.png','c.png','image/png',30,404)) x(id,te,c,e,ty,p,n,m,z,u);
insert into custody_renewals (id,tenant_id,custody_id,renewed_at,amount_added,renewed_by,notes,created_at,updated_at) select x.id,1,403,t-(x.ago||' days')::interval,x.a,x.u,x.n,t,t from d, (values (401,2,500,401,'زيادة'),(402,1,0,402,null)) x(id,ago,a,u,n);
insert into payments (id,tenant_id,payment_number,client_id,client_name,amount,currency,payment_method,status,payment_date,custody_id,created_at,updated_at) select 401,1,'PAY-C401',211,'عميل العهدة',100,'EGP','custody','completed',today-1,403,t,t from d;
do $$ declare r text; begin foreach r in array array['users','custodies','custody_expenses','custody_documents','custody_renewals','payments'] loop execute format('select setval(pg_get_serial_sequence(%L,%L),5000)',r,'id'); end loop; end $$;
insert into journal_entries (id,tenant_id,entry_number,entry_date,description,narration,entry_type,reference_type,reference_id,status,total_debit,total_credit,created_by,posted_by,posted_at,created_at,updated_at) select 4000+x.c,1,'JE-C'||x.c,today-1,'عهدة','قيد تلقائي من اعتماد العهدة','Adjustment','App\Models\Custody',x.c,'posted',x.a,x.a,1,1,t,t,t from d, (values (403,2000),(404,800),(405,600),(410,300)) x(c,a);
insert into journal_entry_lines (journal_entry_id,account_id,description,debit_amount,credit_amount,line_order,created_at,updated_at) select 4000+x.c,317,'عهدة',x.a,0,1,t,t from d, (values (403,2000),(404,800),(405,600),(410,300)) x(c,a) union all select 4000+x.c,x.k,'صرف',0,x.a,2,t,t from d, (values (403,2000,101),(404,800,320),(405,600,101),(410,300,321)) x(c,a,k);
select setval('journal_entries_id_seq',5000), setval('journal_entry_lines_id_seq',greatest((select max(id) from journal_entry_lines),5000));
commit;
