-- Assets with who held them and what they are worth, and the rows of the system log. Runs on the data of projects and tasks.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t, current_date today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,null,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (601,'keeper','manager','["dashboard.view","assets.main.view","assets.main.create","assets.main.edit","assets.main.delete","assets.main.assign","assets.main.depreciate","audit_logs.view","clients.view","leads.view"]'),
 (602,'asthold','employee','["assets.main.view","assets.main.assign","assets.main.edit"]'),
 (603,'astblind','manager','["assets.main.view","assets.main.create","assets.main.assign","finance.figures.hidden"]'),
 (604,'astlook','manager','["assets.main.view"]'),
 (605,'nolog','staff','["dashboard.view"]')) x(id,name,role,perms);
insert into inventory_items (id,tenant_id,warehouse_id,name,category,quantity,reserved_quantity,unit,is_asset,asset_group,brand,model,image,deleted_at,created_at,updated_at)
select x.id,x.te,case when x.te=1 then (select warehouse_id from inventory_items where id=207) end,x.n,x.c,x.q,x.r,'قطعة',true,x.g,x.b,null,x.i,case when x.id=606 then t end,t,t from d, (values
 (601,1,'عربية نقل','نقل',5,0,'vehicles','تويوتا','inventory/car.png'),(602,1,'هيلتي','هيلتي',1,1,'power_tools',null,null),(603,1,'كرسي','أثاث',0,0,null,null,null),(604,1,'مولد','مولد',9,0,'site_equipment',null,null),(605,2,'سر','نقل',9,0,'vehicles',null,null),(606,1,'محذوف','نقل',9,0,'vehicles',null,null)) x(id,te,n,c,q,r,g,b,i);
insert into assets (id,inventory_item_id,asset_tag,serial_number,condition,status,assigned_to,assigned_at,location,place,notes,purchase_price,scrap_value,depreciation_method,useful_life_months,depreciation_start_date,deleted_at,created_at,updated_at)
select x.id,x.i,x.tag,x.sn,x.co,x.st,x.u::bigint,case when x.u is not null then t end,x.lo,x.pl,x.no,x.pr::numeric,x.sc,x.me,x.mo::int,today-x.ago::int,case when x.id=612 then t end,t-(x.id||' minutes')::interval,t from d, (values
 (601,601,'AST-000040','SN-A','new','assigned',602,'الجراج','site','ملاحظة',100000,10000,'straight_line',60,400),
 (602,601,'AST-000041',null,'good','available',null,null,null,null,5000,0,'declining_balance',12,40),
 (603,602,'AST-x9','SN2026-000007','fair','maintenance',602,null,'hr',null,900,0,'straight_line',1,40),
 (604,603,null,null,'damaged','broken',null,null,null,null,700,0,'straight_line',10,40),
 (605,603,'AST-000043',null,'retired','retired',null,null,null,null,700,0,'straight_line',10,40),
 (606,604,'AST-000044',null,'new','out_of_order',601,'مخزن','management',null,null,0,null,null,null),
 (607,604,'AST-000045',null,'new','available',null,null,null,null,1000,990,'straight_line',2,-90),
 (608,605,'AST-000900','SN2026-000900','new','available',null,null,null,'سر',4000,0,null,null,null),
 (609,601,'AST-000046',null,'new','available',null,null,null,null,300,0,'straight_line',3,100),
 (612,601,'AST-000060',null,'new','available',null,null,null,null,null,0,null,null,null)) x(id,i,tag,sn,co,st,u,lo,pl,no,pr,sc,me,mo,ago);
insert into asset_custody_logs (id,asset_id,user_id,performed_by,action,notes,created_at,updated_at) select x.id,x.a,x.u::bigint,601,x.ac,x.n,t-(x.id-600||' hours')::interval,t from d, (values (601,601,243,'assigned','أول مرة'),(602,601,602,'transferred',null),(603,601,null,'returned',null)) x(id,a,u,ac,n);
insert into asset_additions (id,asset_id,added_on,amount,description,user_id,created_at,updated_at) select x.id,x.a,today-x.ago,x.m,x.de,601,t,t from d, (values (601,601,30,1500,'موتور'),(602,601,100,200.5,'كاوتش'),(603,609,-60,90,'قدام')) x(id,a,ago,m,de);
insert into asset_depreciations (id,asset_id,period,amount,created_at,updated_at) select x.id,x.a,x.p,x.m,t,t from d, (values (601,601,'2026-10',1500),(602,609,'2026-10',100),(603,609,'2026-11',100)) x(id,a,p,m);
insert into audit_logs (id,model_type,model_id,action,user_id,user_name,old_values,new_values,description,ip_address,user_agent,created_at,updated_at) select x.id,x.m,x.i,x.a,x.u::bigint,x.n,x.o::json,x.nv::json,'وصف '||x.id,'10.0.0.1','agent',t-(x.id-600||' hours')::interval,t from d, (values
 (601,'App\Models\Finance\Invoice',201,'created',601,'keeper',null,'{"total":5}'),(602,'App\Models\User',7,'updated',10,'other','{"name":"a"}','{"name":"b"}'),(603,'web_request',0,'http_post',602,null,null,'{"path":"x"}'),(604,'App\Models\Finance\Payment',1,'deleted',null,'قديم','[]',null)) x(id,m,i,a,u,n,o,nv);
insert into auth_audit_logs (id,user_id,action,ip_address,user_agent_excerpt,metadata,risk_level,risk_score,risk_signals,created_at) select x.id,x.u::bigint,x.a,'10.0.0.2','agent',x.m::json,x.l,x.s,x.g::json,t-(x.ago||' days')::interval from d, (values
 (601,601,'login','{"via":"web"}','high',80,'["ip"]',1),(602,602,'refresh_token_replay',null,'medium',40,null,2),(603,10,'fingerprint_mismatch',null,'high',90,'[]',1),(604,601,'fingerprint_mismatch',null,null,null,null,9),(605,601,'logout','[]','low',5,null,0)) x(id,u,a,m,l,s,g,ago);
insert into client_activities (client_id,user_id,action,subject_type,subject_id,description,created_at,tenant_id) select x.c,x.u::bigint,x.a,x.ty,x.i::bigint,x.de,t-(x.ago||' hours')::interval,1 from d, (values (211,601,'note',null,null,'ملاحظة',1),(216,null,'status','App\Models\Client',216,'تغيير',2),(211,602,'call','x',5,'مكالمة',3)) x(c,u,a,ty,i,de,ago);
-- Something of every kind in the trash.
do $$ declare r record; n int := 0; begin
 for r in select * from (values ('projects'),('contracts'),('tasks'),('departments'),('designations'),('work_sites'),('training_courses'),('penalties'),('kpis'),('branches'),('warehouses'),('suppliers'),('supplier_invoices'),('progress_claims'),('liabilities'),('invoices'),('payments'),('expenses'),('petty_cashes'),('custodies'),('budgets'),('cost_centers'),('cash_transfers'),('cheques'),('chart_of_accounts'),('bank_instruments'),('clients')) x(name) loop
  n := n + 1; execute format('update %I set deleted_at = now()::timestamp(0) - interval ''%s hours'' - (id %% 47 || '' minutes'')::interval where deleted_at is null and id in (select id from %I where deleted_at is null and coalesce(tenant_id,1)=1 order by id desc limit 2)', r.name, n, r.name);
 end loop; end $$;
update users set deleted_at=now()::timestamp(0)-(id||' minutes')::interval where id in (9,17);
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.b,x.perms::json,'active',t,t from d, (values
 (606,'binman','manager',null::bigint,'["settings.trash.restore","clients.delete","work.tasks.delete","finance.invoices.delete","finance.budgets.delete","warehouses.items.delete"]'),
 (607,'binbranch','branch_manager',1,'["settings.trash.restore","finance.invoices.delete","finance.payments.delete","finance.cost_centers.delete"]'),
 (608,'binblind','manager',null,'["settings.trash.restore","finance.figures.hidden","finance.invoices.delete","hr.employees.edit"]'),
 (609,'binnone','manager',null,'["settings.trash.restore"]')) x(id,name,role,b,perms);
do $$ declare r text; begin foreach r in array array['users','inventory_items','assets','asset_custody_logs','asset_additions','asset_depreciations','audit_logs','auth_audit_logs'] loop execute format('select setval(pg_get_serial_sequence(%L,%L),5000)',r,'id'); end loop; end $$;
commit;
