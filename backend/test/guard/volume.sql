-- Years of work for one company, copied from the rows that are there. For a throwaway database only.
set session_replication_role = replica; set synchronous_commit = off;
insert into audit_logs (model_type, model_id, action, user_id, tenant_id, created_at, updated_at) select 'client', 1, 'updated', id, 1, now(), now() from users where tenant_id = 1 and not exists (select 1 from audit_logs where tenant_id = 1) order by id limit 1;
create temp table plan (t text, n int);
insert into plan values ('clients', 20000), ('projects', 3000), ('contracts', 3000), ('tasks', 40000), ('invoices', 30000), ('payments', 50000), ('expenses', 30000), ('client_assignments', 60000), ('client_activities', 150000),
  ('audit_logs', 200000), ('attendances', 60000), ('attendance_logs', 60000), ('stock_movements', 40000), ('inventory_items', 3000), ('notifications', 50000), ('journal_entries', 110000), ('journal_entry_lines', 0), ('deals', 5000), ('calendar_events', 10000), ('client_documents', 30000);
do $$
declare p record; cols text; vals text; own text; base int;
begin
  for p in select * from plan where n > 0 loop
    select string_agg(format('%I', c.column_name), ', ' order by ordinal_position), string_agg(case
        when c.column_name = 'id' then case when data_type = 'uuid' then 'gen_random_uuid()' else '1000000 + g' end
        when c.column_name = 'client_id' and p.t <> 'clients' then '1000001 + (g * 7919) % 20000'
        when c.column_name = 'project_id' and p.t = 'tasks' then '1000001 + (g * 31) % 3000'
        when c.column_name = 'project_id' then 'case when g % 3 = 0 then 1000001 + (g * 31) % 3000 end'
        when c.column_name = 'invoice_id' and p.t = 'payments' then '1000001 + (g * 13) % 30000'
        when c.column_name = 'item_id' and p.t = 'stock_movements' then '1000001 + (g * 17) % 3000'
        when c.column_name = 'name' and p.t in ('clients', 'projects', 'inventory_items') then 't.name || '' '' || g'
        when c.column_name = 'phone' and p.t = 'clients' then '''010'' || lpad(g::text, 8, ''0'')'
        when c.column_name = 'email' and p.t = 'clients' then '''c'' || g || ''@load.test'''
        when c.data_type in ('character varying') and exists (select 1 from pg_index i join pg_attribute a on a.attrelid = i.indrelid and a.attnum = any (i.indkey) where i.indisunique and i.indrelid = p.t::regclass and a.attname = c.column_name) and c.column_name !~ 'type|status' then format('''L'' || g')
        when c.data_type = 'date' then format('(case when t.%1$I is null then null else (date ''2026-12-31'' - ((g * 37) %% 1400)) end)', c.column_name)
        when c.data_type like 'timestamp%' and c.column_name <> 'deleted_at' then format('(case when t.%1$I is null then null else timestamp ''2026-12-31 10:00'' - make_interval(mins => ((g::bigint * 1999) %% 2000000)::int) end)', c.column_name)
        when c.column_name = 'deleted_at' then 'null'
        else format('t.%I', c.column_name) end, ', ' order by ordinal_position)
      into cols, vals from information_schema.columns c where table_schema = 'public' and table_name = p.t;
    own := case when exists (select 1 from information_schema.columns where table_name = p.t and table_schema = 'public' and column_name = 'tenant_id') then 'tenant_id = 1' else 'true' end
      || case when exists (select 1 from information_schema.columns where table_name = p.t and table_schema = 'public' and column_name = 'deleted_at') then ' and deleted_at is null' else '' end;
    execute format('create temp table src as select *, row_number() over () - 1 as rn__ from %I where %s', p.t, own);
    execute 'select count(*) from src' into base;
    if base = 0 then raise notice 'nothing to copy in %', p.t; drop table src; continue; end if;
    begin
      execute format('insert into %I (%s) select %s from generate_series(1, %s) g join src t on t.rn__ = g %% %s on conflict do nothing', p.t, cols, vals, p.n, base);
      get diagnostics base = row_count; raise notice '% %', p.t, base;
    exception when others then raise notice '%: %', p.t, sqlerrm; end;
    drop table src;
  end loop;
end $$;
-- Two lines under each entry, on accounts that take entries.
update journal_entries e set status = 'posted', total_debit = 100, total_credit = 100, fiscal_period_id = (select id from fiscal_periods p where e.entry_date between p.start_date and p.end_date limit 1) where id > 1000000;
with a as (select array_agg(id order by id) ids from chart_of_accounts c where tenant_id = 1 and deleted_at is null and not exists (select 1 from chart_of_accounts k where k.parent_account_id = c.id))
insert into journal_entry_lines (journal_entry_id, account_id, tenant_id, debit_amount, credit_amount, line_order, created_at, updated_at)
  select e.id, a.ids[1 + ((e.id * s) % array_length(a.ids, 1))::int], 1, case s when 1 then 100 else 0 end, case s when 1 then 0 else 100 end, s, e.created_at, e.updated_at from journal_entries e, a, generate_series(1, 2) s where e.id > 1000000;
update attendances set user_id = (select id from users where tenant_id = 1 order by id limit 1) where id > 1000000 and user_id is null;
analyze;
