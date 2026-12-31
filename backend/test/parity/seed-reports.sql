-- More papers for the reports to add up, and people who may read them. Runs on the data of the trash.
\set ON_ERROR_STOP 1
begin;
create function pg_temp.copy(kind text, given bigint, made bigint, with_it jsonb default '{}') returns void language plpgsql as $$
begin execute format('insert into %1$I select (jsonb_populate_record(x, $3 || jsonb_build_object(''id'', $2))).* from %1$I x where id = $1', kind) using given, made, with_it; end $$;
-- Laravel's lists of people show those of every company, so the others are out of the way.
update users set deleted_at = now() where tenant_id <> 1;
update users set deleted_at = null where tenant_id = 1;
insert into users (id,name,email,password,role,tenant_id,permissions,status,branch_id,department_id,employment_type,created_at,updated_at) select id,name,name||'@parity.test',(select password from users where name='worker'),role,1,perms::json,'active',branch,(select min(id) from departments where tenant_id=1 and deleted_at is null),kind,now(),now() from (values
  (951,'repall','staff','["reports.view","hr.salaries.view_all","work.contracts.view","clients.view_all"]',null::bigint,'full-time'),(952,'repsome','staff','["reports.view"]',null,'part-time'),(953,'repbranch','branch_manager','["reports.view","hr.salaries.view_all"]',(select min(id) from branches where tenant_id=1 and deleted_at is null),null)) v(id,name,role,perms,branch,kind);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select 953,id,now(),now(),now() from roles where slug = 'branch_manager' on conflict do nothing;
select pg_temp.copy('custodies', c.id, 950 + n, jsonb_build_object('code','CUS-R'||n,'employee_id',case when n % 2 = 0 then 953 else c.employee_id end,'status',(array['approved','closed','settled','rejected'])[1 + n % 4],'amount',100.1 * n,'total_expenses',33.33 * n,'remaining_amount',66.77 * n,'created_at',('2026-12-0'||n||' 10:00')::timestamp))
  from (select id, employee_id from custodies where deleted_at is null order by id limit 1) c, generate_series(1, 8) n;
select pg_temp.copy('salaries', s.id, 950 + n, jsonb_build_object('user_id',case when n % 2 = 0 then 951 else 952 end,'year',case when n > 6 then 2027 else 2026 end,'month',case when n > 6 then 1 else 12 - (n - 1) / 2 end,'base_salary',5000.35 + n,'bonuses',10.15,'overtime',0.5,'deductions',7.77,'net_salary',5002.73 + n)) from (select min(id) as id from salaries) s, generate_series(1, 8) n;
select pg_temp.copy('attendances', a.id, 950 + n, jsonb_build_object('user_id',case when n % 2 = 0 then 951 else 952 end,'date','2027-01-' || lpad(n::text, 2, '0'),'status',(array['present','late','absent','on_leave'])[1 + n % 4],'deleted_at',null)) from (select min(id) as id from attendances) a, generate_series(1, 9) n;
update custodies set created_at = '2026-11-01 09:00'::timestamp + (id || ' minutes')::interval where id < 950;
update invoices set exchange_rate = 48.375 where id = (select min(id) from invoices where status = 'paid' and tenant_id = 1 and deleted_at is null);
update invoices set project_id = null where id = (select max(id) from invoices where status = 'paid' and tenant_id = 1 and deleted_at is null);
commit;
-- Laravel's reports ask for no order, and get the one the table keeps.
do $$ declare kind text; begin foreach kind in array array['users','salaries','attendances','leaves','projects','tasks','inventory_items','assets','custodies','invoices','expenses','payments','chart_of_accounts','departments','designations'] loop execute format('cluster %I using %I', kind, kind || '_pkey'); end loop; end $$;
