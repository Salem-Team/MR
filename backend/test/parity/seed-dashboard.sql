-- A past for the first page to look back at: papers made on different days, and the log of what changed since. Runs on the data of the reports.
\set ON_ERROR_STOP 1
begin;
update users set permissions = (case when permissions is null then '[]'::jsonb else permissions::jsonb end || '["dashboard.view"]')::json where tenant_id = 1 and role not in ('superadmin','admin','client') and not coalesce(permissions::jsonb ? 'dashboard.view', false);
update users set permissions = (permissions::jsonb || '["work.projects.view","work.tasks.view","work.contracts.view","clients.view","finance.custodies.view","assets.main.view","hr.attendance.checkin"]')::json where name in ('repall','director','repbranch');
update clients set created_at = '2026-09-01 10:00'::timestamp + ((id * 7) % 120 || ' days')::interval;
update projects set created_at = '2026-09-01 11:00'::timestamp + ((id * 11) % 120 || ' days')::interval, updated_at = '2026-10-15 11:00'::timestamp + ((id * 13) % 75 || ' days')::interval;
update tasks set created_at = '2026-09-01 12:00'::timestamp + ((id * 5) % 120 || ' days')::interval, updated_at = '2026-10-15 12:00'::timestamp + ((id * 17) % 75 || ' days')::interval, completed_at = case when status = 'completed' then '2026-12-10'::date end;
update inventory_items set created_at = '2026-11-01 12:00'::timestamp + ((id * 5) % 50 || ' days')::interval;
update stock_movements set movement_date = '2026-11-15 12:00'::timestamp + ((id * 3) % 45 || ' days')::interval;
update clients set follow_up_at = '2026-11-20 09:00'::timestamp + ((id * 3) % 60 || ' days')::interval where id % 2 = 0;
insert into audit_logs (model_type, model_id, action, user_id, old_values, new_values, created_at)
  select 'App\Models\Client', id, 'lead_status_changed', 1, json_build_object('lead_status_id', case when id % 3 = 0 then null else 1 + id % 4 end), json_build_object('lead_status_id', lead_status_id), '2026-10-01 10:00'::timestamp + (n * 25 + id % 20 || ' days')::interval from clients, generate_series(1, 3) n where id % 3 <> 1;
insert into audit_logs (model_type, model_id, action, user_id, old_values, new_values, created_at)
  select 'App\Models\Project', id, 'status_changed', 1, json_build_object('status', (array['planning','in_progress','on_hold'])[1 + n]), json_build_object('status', status), '2026-11-10 10:00'::timestamp + (n * 14 + id % 10 || ' days')::interval from projects, generate_series(0, 2) n where id % 2 = 0;
insert into client_activities (client_id, user_id, action, description, created_at)
  select id, 1, 'follow_up_changed', case when id % 5 = 0 then 'أُلغي الموعد' else 'موعد المتابعة: ' || to_char('2026-11-01 10:00'::timestamp + (n * 12 + id % 9 || ' days')::interval, 'YYYY-MM-DD HH24:MI') end, '2026-10-25 10:00'::timestamp + (n * 20 + id % 11 || ' days')::interval from clients, generate_series(1, 3) n where id % 4 <> 3;
insert into module_settings (key, value, created_at, updated_at) values ('inventory.low_stock_threshold', '5', now(), now()) on conflict (key) do update set value = '5';
insert into attendances (user_id, date, check_in, check_out, status, total_hours, tenant_id, created_at, updated_at) values (1, '2026-12-20', '09:00', '17:00', 'present', 480, 1, now(), now()), (230, current_date, '09:05', null, 'incomplete', 65, 1, now(), now());
insert into attendance_logs (user_id, date, check_in_at, check_out_at, created_at, updated_at) values (230, current_date, current_date + time '00:01', current_date + time '00:06', now(), now()), (230, current_date, current_date + time '00:10', null, now(), now());
delete from dashboard_event_feed; delete from dashboard_snapshots;
insert into dashboard_event_feed (tenant_id, type, entity_id, client_id, payload, created_at) select 1, (array['invoice','payment','task','project','contract'])[1 + n % 5], n, null, json_build_object('title', 'خبر ' || n, 'description', 'تفاصيل ' || n), current_timestamp::timestamp - (n * 7 || ' hours')::interval from generate_series(1, 200) n;
delete from tenant_work_counters;
commit;
cluster users; cluster tasks; cluster projects;
