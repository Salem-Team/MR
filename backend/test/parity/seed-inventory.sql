-- Stock, supply and ledger rows for inventory.mjs. Run once on the template database, after seed-hr.sql and seed-crm.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) as t, now()::date as today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at,employee_code)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,x.tenant,x.branch::bigint,x.perms::json,'active',d.t - (x.id||' minutes')::interval,d.t,'EMP-S'||x.id
from d, (values
 (220,'stockboss','staff',1,null,(select json_agg(slug)::text from permissions where slug ~ '^(warehouses\.|workflow\.materials\.|projects\.view|projects\.all)')),
 (221,'stockview','staff',1,null,'["warehouses.main.view","warehouses.items.view","warehouses.movements.view","warehouses.transfers.view","warehouses.damage.view","warehouses.count.view","warehouses.reports.view","warehouses.supply_orders.view","workflow.materials.view"]'),
 (222,'stockblind','staff',1,null,(select json_agg(slug)::text from permissions where slug ~ '^(warehouses\.|workflow\.materials\.|finance\.figures\.hidden)')),
 (223,'stockbranch','branch_manager',1,1,'["warehouses.main.view","warehouses.items.view","warehouses.reports.view","warehouses.suppliers.view","workflow.materials.add","workflow.materials.view"]'),
 (224,'stockother','staff',2,null,(select json_agg(slug)::text from permissions where slug ~ '^(warehouses\.|workflow\.materials\.)')),
 (225,'buyer','staff',1,null,'["warehouses.supply_orders.view","warehouses.supply_orders.edit"]')
) x(id,name,role,tenant,branch,perms);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select u.id, r.id, t,t,t from d, users u join roles r on r.slug = u.role where u.id between 220 and 225;
insert into project_user (project_id,user_id,role,created_at,updated_at) select 201,221,'member',t,t from d;

insert into chart_of_accounts (id,tenant_id,account_code,account_name,account_type,normal_balance,is_active,level,opening_balance,current_balance,created_at,updated_at) select x.*, t, t from d, (values
 (101,1,'1100','النقدية','assets','Debit',true,2,100000,100000),(102,1,'1400','المخزون','assets','Debit',true,2,0,0),(103,1,'2100','الموردون','liabilities','Credit',true,2,0,0),(104,1,'5400','تكلفة مواد المشاريع','expenses','Debit',true,2,0,0),
 (105,1,'1101','خزنة أ','assets','Debit',true,3,5000,5000),(106,1,'1102','بنك أ','assets','Debit',true,3,50000,50000)) x;
insert into fiscal_periods (period_name,start_date,end_date,fiscal_year,period_number,status,tenant_id,created_at,updated_at)
select to_char(m,'YYYY-MM'), m::date, (m + interval '1 month - 1 day')::date, extract(year from m)::int, extract(month from m)::int, case when m < date_trunc('month', t) - interval '3 months' then 'Closed' else 'Open' end, 1, t, t from d, generate_series(date_trunc('year', t), date_trunc('year', t) + interval '23 months', interval '1 month') m;
insert into cost_centers (id,tenant_id,code,name,project_id,is_active,created_at,updated_at) select x.*, t, t from d, (values (201,1,'CC-201','مركز مشروع متعاقد',201,true),(202,1,'CC-202','مركز مشروع مكتمل',202,true)) x;
insert into bank_accounts (id,tenant_id,account_name,bank_name,account_number,currency,balance,opening_balance,status,opening_date,kind,account_id,created_at,updated_at) select x.*, t, t from d, (values
 (201,1,'خزنة أ','خزنة','1','EGP',5000,5000,'active','2026-01-01'::date,'cash',105),(202,1,'بنك أ','بنك','2','EGP',50000,50000,'active','2026-01-01'::date,'bank',106),(203,2,'Foreign bank','bank','3','EGP',1,1,'active','2026-01-01'::date,'bank',null)) x;

insert into warehouses (id,tenant_id,name,code,location,description,is_active,type,client_id,capacity,project_id,deleted_at,created_at,updated_at) select x.id,x.te,x.n,x.c,x.l,x.de,x.a,x.ty,x.cl::bigint,x.ca::int,x.p::bigint,case when x.del then t end,t - (x.id||' minutes')::interval,t from d, (values
 (201,1,'المخزن الرئيسي','W-1','القاهرة','وصف',true,'main',null,500,null,false),(202,1,'مخزن مشروع','W-2',null,null,true,'site',216,null,201,false),(203,1,'مخزن موقوف','W-3',null,null,false,'main',null,null,null,false),
 (204,1,'مخزن محذوف','W-4',null,null,true,'main',null,null,null,true),(205,2,'Foreign store','W-5',null,null,true,'main',null,null,null,false),(206,1,'مخزن فاضي',null,null,null,true,'main',null,10,null,false)) x(id,te,n,c,l,de,a,ty,cl,ca,p,del);
insert into suppliers (id,tenant_id,name,phone,email,contact_person,category,status,kind,deleted_at,created_at,updated_at) select x.id,x.te,x.n,x.ph,x.e,x.co,x.ca,x.s,x.k,case when x.del then t end,t - (x.id||' minutes')::interval,t from d, (values
 (201,1,'مورد أسمنت','0111','s@x.test','أحمد','مواد بناء','active','supplier',false),(202,1,'مورد حديد',null,null,null,'حديد','active','supplier',false),(203,1,'مورد موقوف',null,null,null,null,'inactive','supplier',false),(204,1,'مقاول باطن','0114',null,null,null,'active','subcontractor',false),
 (205,1,'مورد محذوف',null,null,null,null,'active','supplier',true),(206,2,'Foreign supplier',null,null,null,null,'active','supplier',false),(207,1,'مورد جديد',null,null,null,null,'active','supplier',false)) x(id,te,n,ph,e,co,ca,s,k,del);
insert into inventory_items (id,tenant_id,name,category,brand,description,purchase_price,quantity,reserved_quantity,unit,warehouse_id,is_asset,asset_group,status,deleted_at,created_at,updated_at)
select x.id,1,x.n,x.c,x.b,x.de,x.pr,x.q,x.r,x.u,x.w::bigint,x.a,x.g,'available',case when x.del then t end,t - (x.id - 200||' hours')::interval,t from d, (values
 (201,'أسمنت','مواد بناء','سينا','بورتلاندي',85.50,100,10,'شيكارة',201,false,null,false),(202,'أسمنت','مواد بناء','سينا',null,85.50,20,0,'شيكارة',202,false,null,false),(203,'رمل','مواد بناء',null,null,300,15,3,'م3',201,false,null,false),
 (204,'حديد','حديد',null,'بدون سعر',null,40,0,'طن',201,false,null,false),(205,'دهان','تشطيبات',null,null,120.25,0,0,'لتر',201,false,null,false),(206,'سيراميك','تشطيبات','كليوباترا',null,210,60,0,'م2',202,false,null,false),
 
 (207,'لابتوب','أجهزة','Dell',null,25000,3,0,'قطعة',201,true,'electronics',false),(208,'بلا مخزن','أخرى',null,null,10,7,0,null,null,false,null,false),(209,'محذوف','أخرى',null,null,10,5,0,null,201,false,null,true),
 (210,'خشب','نجارة',null,null,55,8,8,'لوح',203,false,null,false),(211,'فاضي','',null,null,5,0,0,'قطعة',201,false,null,false),(212,'مسمار','نجارة',null,null,0.33,1000,0,'علبة',201,false,null,false),(213,'حديد مبروم','حديد',null,null,410,2,0,'طن',201,false,null,false)
) x(id,n,c,b,de,pr,q,r,u,w,a,g,del);
insert into assets (id,tenant_id,inventory_item_id,asset_tag,serial_number,condition,status,assigned_to,assigned_at,location,created_at,updated_at) select x.id,1,207,x.tag,x.s,'good',x.st,x.u::bigint,case when x.u is not null then t - interval '5 days' end,x.l,t - (x.id||' minutes')::interval,t from d, (values (201,'AST-1','SN1','assigned',223,'مكتب'),(202,'AST-2','SN2','available',null,null),(203,'AST-3',null,'maintenance',112,null)) x(id,tag,s,st,u,l);

insert into stock_movements (id,tenant_id,number,warehouse_id,item_id,type,quantity,previous_quantity,new_quantity,from_warehouse_id,to_warehouse_id,reference_type,reference_id,user_id,notes,client_id,project_id,cost_center_id,reserved_consumed,movement_date,created_at,updated_at)
select x.id,1,'MV-'||x.id,x.w::bigint,x.i,x.ty,x.q,x.p,x.n,x.f::bigint,x.to_::bigint,x.rt,x.ri::bigint,x.u::bigint,x.no,x.c::bigint,x.pr::bigint,x.cc::bigint,0,t - (x.h||' hours')::interval - (x.id||' seconds')::interval,t - (x.h||' hours')::interval,t from d, (values
 (201,201,201,'in',50,60,110,null,null,null,null,220,'وارد أول',null,null,null,900),(202,201,201,'out',-10,110,100,null,null,null,null,220,'صرف لمشروع',216,201,201,200),(203,201,203,'in',15,0,15,null,null,'App\Models\SupplyOrder',204,1,'استلام',211,202,null,100),
 (204,201,204,'out',-5,45,40,null,null,null,null,220,null,216,201,null,50),(205,201,204,'in',5,40,45,null,null,null,null,220,'خطأ',null,null,null,40),(206,201,204,'out',-5,45,40,null,null,'stock_movement',205,220,'عكس',null,null,null,39),
 (207,null,206,'transfer',10,60,60,201,202,null,null,220,'نقل',null,null,null,30),(208,202,202,'in',4,16,20,null,null,'App\Models\ClientMaterialReturn',201,208,'مرتجع خامة رقم #201',null,201,null,20),(209,201,212,'adjustment',100,900,1000,null,null,null,null,220,'تسوية',null,null,null,3),
 (210,201,205,'out',-6,6,0,null,null,null,null,220,'صرف كامل',208,null,null,2),(211,201,209,'in',5,0,5,null,null,null,null,220,'صنف محذوف',null,null,null,1),(212,202,206,'in',3,57,60,null,null,null,null,221,'اليوم',null,201,null,0)
,
 (213,201,212,'adjustment',1,1000,1001,null,null,null,null,220,'عد',null,null,null,9),(214,201,212,'adjustment',-1,1001,1000,null,null,null,null,220,'عد',null,null,null,8),(215,201,212,'adjustment',1,1000,1001,null,null,null,null,220,'عد',null,null,null,7),(216,201,212,'adjustment',-1,1001,1000,null,null,null,null,220,'عد',null,null,null,6),
 (217,201,204,'adjustment',0,40,40,null,null,null,null,220,'عد',null,null,null,12),(218,202,206,'adjustment',0,60,60,null,null,null,null,220,'عد',null,null,null,13),(219,201,201,'adjustment',0,100,100,null,null,null,null,220,'عد',null,null,null,14)
) x(id,w,i,ty,q,p,n,f,to_,rt,ri,u,no,c,pr,cc,h);

insert into supply_orders (id,tenant_id,client_id,number,status,requested_by,requested_at,received_at,supplier_id,notes,project_id,created_at,updated_at) select x.id,x.te,x.c,x.nu,x.s,x.by,t - (x.ago||' days')::interval,case when x.s='received' then t - interval '4 days' end,x.su::bigint,x.no,x.p::bigint,t - (x.ago||' days')::interval,t from d, (values
 (201,1,208,'SO-201','requested',208,1,201,'ملاحظة',null),(202,1,216,'SO-202','ordered',220,2,202,null,201),(203,1,208,'SO-203','requested',208,30,null,null,null),(204,1,211,'SO-204','received',208,20,201,null,202),(205,1,209,'SO-205','cancelled',1,12,204,null,null),
 (206,2,218,'SO-206','requested',215,1,206,'Foreign',null),(207,1,216,'SO-207','requested',220,1,null,null,null)) x(id,te,c,nu,s,by,ago,su,no,p);
insert into client_materials (id,tenant_id,client_id,name,spec,quantity,unit,availability,available_qty,note,reserved_qty,warehouse_id,ordered_qty,delivered_qty,supply_order_id,created_at,updated_at) select x.id,1,x.c,x.n,null,x.q,x.u,x.av,x.aq,null,x.r,x.w::bigint,x.oq::numeric,x.dq,x.so::bigint,t,t from d, (values
 (203,208,'أسمنت',30,'شيكارة','partial',10,10,201,20,0,201),(204,208,'حديد',5,'طن','unavailable',0,0,null,null,0,203),(205,216,'أسمنت',20,'شيكارة','available',20,0,202,null,10,null),(206,216,'رمل',8,'م3','partial',3,3,201,5,0,207),(207,216,'سيراميك',12.5,'م2','unavailable',0,0,null,12.5,0,202),
 (208,211,'رمل',15,'م3','available',15,0,null,15,15,204),(209,210,'خشب',8,'لوح','available',8,8,203,null,0,null)) x(id,c,n,q,u,av,aq,r,w,oq,dq,so);
insert into client_material_returns (id,tenant_id,client_id,client_material_id,name,unit,type,quantity,warehouse_id,user_id,note,request_qty,available_cut,project_id,created_at,updated_at) select x.id,1,x.c,x.m::bigint,x.n,x.u,x.ty,x.q,x.w::bigint,x.by,x.no,x.rq,0,x.p::bigint,t - (x.h||' hours')::interval,t from d, (values
 (201,216,205,'أسمنت','شيكارة','returned',4,202,208,'رجع',4,201,20),(202,208,null,'دهان','لتر','returned',1,201,220,null,0,null,10),(203,208,204,'حديد','طن','external',2,null,208,'من بره',2,null,5),(204,210,null,'اتحذف','قطعة','external',3,null,220,null,3,null,4)) x(id,c,m,n,u,ty,q,w,by,no,rq,p,h);
insert into damage_records (id,tenant_id,item_id,warehouse_id,quantity,reason,notes,requires_approval,approved_at,approved_by,user_id,project_id,created_at,updated_at) select x.id,1,x.i,x.w::bigint,x.q,x.r,x.n,x.ra,case when x.ok then t end,case when x.ok then 220 end,x.u,x.p::bigint,t - (x.id||' minutes')::interval,t from d, (values
 (201,201,201,2,'damage','مبلول',false,true,220,null),(202,203,201,4,'expired',null,true,false,221,201),(203,204,null,500,'lost','كتير',true,false,221,null),(204,209,201,1,'other',null,true,false,220,null)) x(id,i,w,q,r,n,ra,ok,u,p);
insert into stock_counts (id,tenant_id,warehouse_id,count_date,status,notes,created_by,approved_by,approved_at,created_at,updated_at) select x.id,1,x.w,today,x.s,x.n,220,case when x.s='approved' then 1 end,case when x.s='approved' then t end,t,t from d, (values (201,202,'draft','سنوي'),(202,204,'approved',null),(203,203,'draft',null)) x(id,w,s,n);
insert into stock_count_lines (id,stock_count_id,item_id,system_qty,counted_qty) values (201,201,202,20,null),(202,201,206,60,null),(203,202,209,5,5),(204,203,210,20,0);
insert into supplier_invoices (id,tenant_id,supplier_id,invoice_number,invoice_date,due_date,account_id,subtotal,tax_amount,created_by,created_at,updated_at) select 201,1,201,'SI-201',today,today,102,1000,140,1,t,t from d;
insert into journal_entries (id,tenant_id,entry_number,entry_date,description,status,total_debit,total_credit,created_by,posted_by,posted_at,reference_type,reference_id,entry_type,fiscal_period_id,created_at,updated_at)
select 201,1,'JE-SEED-201',today,'فاتورة مورد','posted',1140,1140,1,1,t,'App\Models\SupplierInvoice',201,'AutoPurchase',(select id from fiscal_periods where today between start_date and end_date),t,t from d;
insert into journal_entry_lines (tenant_id,journal_entry_id,account_id,debit_amount,credit_amount,line_order,supplier_id,created_at,updated_at) select 1,201,x.a,x.de,x.cr,x.o,201,t,t from d, (values (102,1140,0,1),(103,0,1140,2)) x(a,de,cr,o);
insert into supplier_payments (id,tenant_id,supplier_id,amount,payment_date,payment_method,bank_account_id,notes,created_by,is_advance,created_at,updated_at) select x.*,1,x2.adv,t,t from d, (values (201,1,201,100.00,(select today from d),'cash',201,'دفعة'),(202,1,202,50.00,(select today from d),'bank_transfer',202,'مقدم')) x, lateral (select x.column1 = 202 as adv) x2;
insert into cheques (id,tenant_id,direction,number,amount,issue_date,due_date,status,supplier_id,supplier_payment_id,settled_at,created_by,created_at,updated_at) select 201,1,'outgoing','CH-1',100,today,today,'cleared',201,201,t,1,t,t from d;
select setval(pg_get_serial_sequence(c.table_name,'id'), 1000) from information_schema.columns c where c.column_name='id' and c.table_schema='public' and c.table_name in ('users','chart_of_accounts','cost_centers','bank_accounts','warehouses','suppliers','inventory_items','assets','stock_movements','supply_orders','client_materials','client_material_returns','damage_records','stock_counts','stock_count_lines','supplier_invoices','journal_entries','supplier_payments','cheques');
commit;
