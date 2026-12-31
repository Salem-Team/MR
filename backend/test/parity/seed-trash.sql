-- A few deleted records of every kind in the trash, some with a parent that is deleted too or with another in their place. Runs on the data of the journey.
\set ON_ERROR_STOP 1
begin;
create function pg_temp.copy(kind text, given bigint, made bigint, with_it jsonb default '{}') returns void language plpgsql as $$
begin execute format('insert into %1$I select (jsonb_populate_record(x, $3 || jsonb_build_object(''id'', $2))).* from %1$I x where id = $1', kind) using given, made, with_it; end $$;
insert into training_courses (id,tenant_id,title,starts_on,created_at,updated_at) select 901,1,'دورة محذوفة','2027-02-01',now(),now();
insert into kpis (id,name,target_value,created_at,updated_at) select 901,'مؤشر محذوف',10,now(),now();
-- Other papers that took the place of a deleted one.
select pg_temp.copy('supplier_invoices', 301, 901), pg_temp.copy('bank_instruments', 305, 901), pg_temp.copy('budgets', 305, 901), pg_temp.copy('cost_centers', 302, 901), pg_temp.copy('expenses', 402, 901, '{"expense_number":"EXP-901","category":"تدريب"}'),
  pg_temp.copy('payments', 304, 901, '{"payment_number":"PAY-901","reference_number":"CH-330"}'), pg_temp.copy('payments', 302, 902, '{"payment_number":"PAY-902","amount":999999,"status":"completed","payment_method":"cash"}'), pg_temp.copy('contracts', 401, 901, '{"contract_number":"C-901","value":0,"execution_type":"boq","status":"draft","client_id":210,"price_quote_id":null}'),
  pg_temp.copy('expenses', 303, 902, '{"expense_number":"EXP-902","amount":77.7,"supplier_id":201,"paid_at":"2026-12-30T10:00:00","paid_by":1}'), pg_temp.copy('invoices', 302, 901, '{"invoice_number":"INV-901","total":700}');
-- Entries of these stay as if they were never reversed: bringing one back reverses and posts them again.
update clients set deleted_at = now() where id in (216, 807);
update projects set deleted_at = now() where id in (201, 402);
update contracts set deleted_at = now() where id in (201, 402, 901);
update tasks set deleted_at = now(), status = case when id = 403 then 'completed' else status end where id in (201, 402, 403);
update users set deleted_at = now() where id in (111, 115, 214);
update employee_documents set deleted_at = now(); update departments set deleted_at = now() where id = 102; update designations set deleted_at = now() where id = 3; update work_sites set deleted_at = now() where id in (102, 104); update penalties set deleted_at = now();
update training_courses set deleted_at = now(); update kpis set deleted_at = now(); update branches set deleted_at = now() where id = 7; update warehouses set deleted_at = now() where id = 202; update inventory_items set deleted_at = now() where id in (201, 702); update suppliers set deleted_at = now() where id = 201;
update supplier_invoices set deleted_at = now() where id in (201, 301); update progress_claims set deleted_at = now() where id in (302, 303); update liabilities set deleted_at = now() where id in (301, 302, 304); update invoices set deleted_at = now() where id in (302, 303, 306, 901); update petty_cashes set deleted_at = now() where id = 301;
update payments set deleted_at = now() where id in (301, 303, 305, 306, 321, 322, 323, 901, 902); update expenses set deleted_at = now() where id in (301, 302, 303, 305, 901, 902); update custodies set deleted_at = now() where id in (303, 304);
update expenses x set cost_center_id = c.id from cost_centers c where c.project_id = x.project_id and x.deleted_at is not null;
update budgets set deleted_at = now() where id in (301, 305, 308); update cost_centers set deleted_at = now() where id in (101, 302); update cash_transfers set deleted_at = now() where id in (301, 302, 303); update cheques set deleted_at = now() where id in (331, 332);
update chart_of_accounts set deleted_at = now() where id in (321); update bank_instruments set deleted_at = now() where id in (302, 303, 305);
insert into users (id,name,email,password,role,tenant_id,permissions,status,created_at,updated_at) select 901,'binman','binman@parity.test',(select password from users where name='worker'),'staff',1,'["settings.trash.restore","clients.delete","hr.employees.delete","finance.invoices.delete","finance.payments.delete"]','active',now(),now();
insert into users (id,name,email,password,role,tenant_id,permissions,status,created_at,updated_at) select 902,'binblind','binblind@parity.test',(select password from users where name='worker'),'staff',1,'["settings.trash.restore","work.tasks.delete","finance.invoices.delete","finance.figures.hidden"]','active',now(),now();
-- Their sums follow from their items, and the newest deletion comes first.
update progress_claims set gross = 0, net = -advance_deduction where deleted_at is not null;
do $$ declare kind text; begin for kind in select table_name from information_schema.columns join pg_tables on tablename = table_name and schemaname = 'public' where column_name = 'deleted_at' and table_schema = 'public' loop execute format('update %I set deleted_at = deleted_at - id * interval ''1 minute'' where deleted_at is not null', kind); end loop; end $$;
select setval(pg_get_serial_sequence(x,'id'), 7000) from unnest(array['journal_entries','journal_entry_lines','task_activities','client_activities','audit_logs']) x;
commit;
