-- Accounts, what happened on them, and the system's own errors. Runs on the data of projects and tasks.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,first_name,email,phone,password,role,tenant_id,permissions,status,notification_preferences,notify_project_chat,created_at,updated_at)
select x.id,x.name,'أول',x.name||'@parity.test','0100'||x.id,(select password from users where name='worker'),x.role,x.te,x.perms::json,'active',x.prefs::json,x.id<>903,t,t from d, (values
 (901,'watcher',1,'manager','["audit_logs.view","settings.ai_brain.view","settings.roles.edit","work.projects.view"]','{"mute":["a","in_app_sounds"],"sound":false,"other":1}'),
 (902,'plain',1,'staff','["!audit_logs.view","!settings.ai_brain.view","!settings.roles.edit"]',null),
 (903,'watchother',2,'manager','["audit_logs.view","settings.ai_brain.view","settings.roles.edit"]','[]'),
 (904,'changer',1,'manager','[]',null),
 (905,'phone',1,'manager','[]',null)) x(id,name,te,role,perms,prefs);
update users set department_id=(select min(id) from departments where tenant_id=1 and deleted_at is null) where id=901;
insert into project_user (project_id,user_id,role,created_at,updated_at) select 201,u,'member',t,t from d, unnest(array[901,902,242,203]) u on conflict do nothing;
insert into personal_access_tokens (id,tokenable_type,tokenable_id,name,token,abilities,created_at,updated_at) select 9000+x,'App\Models\User',case when x<3 then 904 else 905 end,'phone',md5(x::text)||md5(x::text),'["*"]',t,t from d, generate_series(1,3) x;
insert into user_sessions (user_id,personal_access_token_id,device_info,created_at,updated_at) select 904,9001,'x',t,t from d;
insert into password_reset_tokens (email,token,created_at) select 'changer@parity.test','x',t from d;
insert into user_security_events (user_id,session_id,event_type,ip_address,user_agent,device_label,location_summary,meta,created_at,updated_at)
select 901,case when x%4=0 then null else 's'||x end,(array['login','logout','password_changed','password_reset','login_failed','odd'])[1+x%6],'10.0.0.'||x,'x','جهاز '||x,case when x%3=0 then 'القاهرة' end,
 case when x%6=1 and x%4=1 then '{"reason":"account_disabled"}' when x%6=2 then '{"via":"account_settings"}' end::json,t-(x||' minutes')::interval-interval '1 day',t from d, generate_series(1,95) x;
insert into observability_error_logs (id,error_type,severity,message,stack_trace,user_id,route,method,request_data,ip_address,user_agent,resolved,resolved_at,resolved_by,created_at,updated_at)
select 900+x,case when x%2=0 then 'FrontendError' else 'QueryException' end,(array['error','critical','warning'])[1+x%3],case when x=2 then 'UnhandledRejection: Network Error here' when x%5=0 then repeat('رسالة طويلة ',30) else 'خطأ '||x end,
 case when x%2=0 then 'at line '||x end,case when x%7=0 then 902 else 901 end,case when x=4 then 'autonomous-system/report-frontend-error' else 'clients/'||x end,'GET',case when x%3=0 then '{"a":1,"b":[1,2]}' end::json,'10.0.0.1','agent',
 x%4=1,case when x%4=1 then t end,case when x%4=1 then 901 end,t-(x*7||' hours')::interval,t from d, generate_series(1,30) x;
insert into observability_system_alerts (id,type,severity,title,message,context,acknowledged,acknowledged_at,acknowledged_by,created_at,updated_at)
select 900+x,'slow_request',(array['warning','critical'])[1+x%2],'تنبيه '||x,case when x%3>0 then 'م '||x end,case when x%2=0 then '{"route":"x"}' else '[]' end::json,x%5=0,case when x%5=0 then t end,case when x%5=0 then 901 end,t-(x||' hours')::interval,t from d, generate_series(1,24) x;
insert into ai_brain_alerts (id,category,severity,title,message,meta,source,resolved_at,resolved_by,created_at,updated_at)
select 900+x,(array['projects','finance'])[1+x%2],(array['high','low'])[1+x%2],'ذكاء '||x,case when x%3>0 then 'م' end,case when x%2=0 then '{"n":1.5}' end::json,'s',case when x%4=0 then t end,case when x%4=0 then 901 end,t-(x||' hours')::interval,t from d, generate_series(1,28) x;
insert into autonomous_system_alerts (id,severity,category,title,status,created_at,updated_at) select 901,'high','db','x','open',t,t from d;
select setval('users_id_seq',5000), setval('personal_access_tokens_id_seq',9100), setval('observability_error_logs_id_seq',5000), setval('observability_system_alerts_id_seq',5000), setval('ai_brain_alerts_id_seq',5000), setval('user_security_events_id_seq',5000), setval('autonomous_system_alerts_id_seq',5000);
commit;
