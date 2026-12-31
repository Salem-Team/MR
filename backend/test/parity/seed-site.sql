-- What the public website shows. Runs on the data of projects and tasks, after seed-work.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),'employee',x.te,(select json_agg(slug) from (select slug from permissions where (slug like 'site.%' or slug like 'landing.%') and slug ~ x.which union select 'dashboard.view') p),'active',t-(x.id||' minutes')::interval,t from d, (values
 (281,'publisher',1,'.'),(282,'reader',1,'view$'),(283,'adder',1,'create$'),(284,'fixer',1,'edit$'),(285,'eraser',1,'delete$'),(286,'caller',1,'article_leads.view'),(287,'neighbour',2,'.')) x(id,name,te,which);

insert into site_contact_infos (id,type,label,value,value_extra,sort_order,is_active,slug,locality,governorate,telephone,created_at,updated_at) select x.*,t,t from d, (values
 (501,'email',null,'info@parity.test',null,2,true,null,null,null,null),(502,'phone_mobile','المبيعات','01000000001','واتساب',1,true,null,null,null,null),
 (503,'branch','فرع المعادي','شارع 9 – المعادي – القاهرة','https://maps.test/1',3,true,'maadi-cairo','المعادي','القاهرة','0225000000'),(504,'branch','فرع فيصل','شارع فيصل - الجيزة',null,3,true,null,null,null,null),
 (505,'branch',null,'؟؟ – ؟؟؟',null,4,true,null,null,null,null),(506,'branch','مقفول','شارع قديم',null,9,false,null,null,null,null),(507,'phone_landline',null,'0221111111',null,0,false,null,null,null,null),(508,'branch','فرع بلا مكان','شارع بس',null,5,true,null,null,null,null)) x(id,type,label,value,extra,sort,act,slug,loc,gov,tel);
insert into site_services (id,title,slug,description,icon,category,sort_order,is_active,created_at,updated_at) select x.*,t,t from d, (values
 (501,'الإقرارات الضريبية','tax-returns','وصف','tabler-x','ضرائب',1,true),(502,'خدمة بلا رابط',null,null,null,null,2,true),(503,'مقفولة','closed',null,'',null,0,false),(504,'audit','audit',null,'tabler-y',null,1,true)) x(id,title,slug,des,icon,cat,sort,act);
insert into resource_articles (id,title,slug,content,status,published_at,primary_site_service_id,faq_json,cover_image,views_count,is_free,price,category,created_at,updated_at) select x.*,t,t from d, (values
 (501,'مقال منشور','one','<p>نص</p>','published','2026-11-01 10:30'::timestamp,501::bigint,'[{"q":"س","a":"ج"}]'::json,'articles/a.jpg',120,true,null::numeric,'ضرائب'),(502,'مسودة','two','نص','draft',null,null,null,null,0,false,99.5,null),
 (503,'قديم','three','نص','archived','2025-01-01','503',null,'',7,true,0,'أخرى'),(504,'منشور تاني','four','نص','published','2026-11-01 10:30',null,'[]',null,3,true,null,null)) x(id,title,slug,c,st,pub,svc,faq,img,v,fr,pr,cat);
insert into article_leads (id,resource_article_id,name,email,phone,message,source_url,created_at,updated_at) select 500+i,case when i%5=0 then 504 else 501 end,'مهتم '||i,case when i%3=0 then 'lead'||i||'@parity.test' end,'0100000'||lpad(i::text,4,'0'),case when i%2=0 then 'رسالة' end,'/resources/one',t-(i*7||' hours')::interval,t from d, generate_series(1,60) i;
insert into landing_contacts (id,name,email,phone,message,created_at,updated_at) select 500+i,'زائر '||i,case when i%2=0 then 'v'||i||'@parity.test' end,case when i%3>0 then '0110000'||lpad(i::text,4,'0') end,'رسالة رقم '||i,t-(i||' hours')::interval,t from d, generate_series(1,45) i;
insert into landing_trusted_partners (id,name,icon,sort_order,is_active,logo_path,show_name,created_at,updated_at) select x.*,t,t from d, (values (501,'شركة أ','tabler-building',2,true,'landing/trusted-partners/a.png',true),(502,'شركة ب','tabler-x',1,false,null,false)) x(id,n,i,s,a,l,sn);
insert into landing_stats (id,icon,value_prefix,value_number,value_suffix,value_static,title,description,sort_order,is_active,created_at,updated_at) select x.*,t,t from d, (values (501,'tabler-a','+',1500.5,'','' ,'عملاء','وصف',2,true),(502,'tabler-b','',null,'%','24/7','دعم',null,1,true),(503,'tabler-c','',0,'سنة',null,'خبرة',null,1,false)) x(id,i,p,n,su,st,ti,de,so,a);
insert into landing_feature_items (id,icon,title,description,sort_order,is_active,created_at,updated_at) select x.*,t,t from d, (values (501,'tabler-a','ميزة','وصف',2,true),(502,'tabler-b','ميزة تانية',null,1,false)) x(id,i,ti,de,so,a);
insert into landing_process_steps (id,icon,title,description,sort_order,is_active,created_at,updated_at) select x.*,t,t from d, (values (501,'tabler-a','خطوة','وصف',1,true),(502,'tabler-b','خطوة تانية',null,1,true)) x(id,i,ti,de,so,a);
select setval(pg_get_serial_sequence(x,'id'), 20000) from unnest(array['users','site_contact_infos','site_services','resource_articles','article_leads','landing_contacts','landing_trusted_partners','landing_stats','landing_feature_items','landing_process_steps']) x;
-- The one row of settings is number 1, as in a new database.
select setval(pg_get_serial_sequence(x,'id'), 1, false) from unnest(array['blog_section_settings','landing_about_settings','landing_footer_settings','landing_stat_section_settings','landing_trust_settings']) x;
commit;
