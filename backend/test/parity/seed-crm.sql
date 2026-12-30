-- Client, deal and journey rows for crm.mjs. Run once on the template database, after seed-hr.sql.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) as t, date_trunc('month', now())::date as m, now()::date as today;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at,employee_code,areas,phone)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,x.tenant,x.branch::bigint,x.perms::json,'active',d.t - (x.id||' minutes')::interval,d.t,'EMP-C'||x.id,x.areas::json,'0100000'||x.id
from d, (values
 (201,'crmboss','staff',1,null,(select json_agg(slug)::text from permissions where slug ~ '^(clients\.|leads\.|crm\.|workflow\.|finance\.price|work\.contracts|settings\.system)' and slug not in ('clients.own_only','clients.profile.hidden')),null),
 (202,'salesa','sales',1,null,null,null),(203,'salesb','sales',1,null,null,null),(204,'moda','moderator',1,null,null,null),(205,'engineer','site_engineer',1,null,null,'["التجمع","المعادي "]'),
 (206,'two','designer_2d',1,null,null,null),(207,'three','designer_3d',1,null,null,null),(208,'tech','technical_office',1,null,null,null),(209,'accounts','accountant',1,null,null,null),
 (210,'secretary','owner_secretary',1,null,null,null),(211,'techboss','staff',1,null,'["clients.view","leads.view","workflow.manager.technical_office"]',null),(212,'accboss','staff',1,null,'["clients.view","leads.view","workflow.manager.accounts"]',null),
 (213,'clientsonly','staff',1,null,'["clients.view","clients.edit","clients.create","crm.deals.view","finance.figures.hidden","clients.boq.view"]',null),(214,'crmbranch','branch_manager',1,1,'["clients.view","leads.view","clients.edit","crm.deals.view"]',null),
 (215,'foreigner','staff',2,null,'["clients.view","leads.view","clients.edit","crm.deals.view","crm.deals.edit"]',null),(216,'leadsonly','staff',1,null,'["leads.view","clients.edit"]',null)
) x(id,name,role,tenant,branch,perms,areas);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select u.id, r.id, t,t,t from d, users u join roles r on r.slug = u.role where u.id between 201 and 216;
insert into crm_options (tenant_id,type,name,sort_order,is_active,created_at,updated_at) select x.*, t, t from d, (values (1,'area','المعادي',1,true),(1,'area','الشيخ زايد',2,true),(1,'lead_source','موقوف',50,false),(2,'lead_source','Foreign source',1,true)) x;
insert into lead_pipelines (id,tenant_id,name,is_default,created_at,updated_at) select x.*, t, t from d, (values (101,1,'ما بعد البيع',false),(102,2,'Foreign',true)) x;
insert into lead_statuses (id,tenant_id,key,name,name_en,color,sort_order,is_default,is_active,pipeline_id,probability,expected_days,created_at,updated_at) select x.*, t, t from d, (values
 (101,1,'after','متابعة لاحقة','Later','#112233',1,false,true,101,40,5),(102,1,'stopped','موقوفة','Stopped','info',9,false,false,1,0,0),(103,1,'unused','بلا عملاء','Unused','info',10,false,true,1,0,0),(104,2,'new','New','New','info',1,true,true,102,0,0)) x;
insert into lead_sub_statuses (id,tenant_id,lead_status_id,name,created_at,updated_at) select x.*, t, t from d, (values (101,1,1,'مهتم'),(102,1,1,'مؤجل'),(103,1,101,'ضمان'),(104,2,104,'Sub')) x;
insert into crm_teams (id,tenant_id,name,leader_id,is_active,created_at,updated_at) select x.*, t, t from d, (values (101,1,'فريق أ',202,true),(102,1,'فريق موقوف',null,false),(103,2,'Other team',215,true)) x;
insert into crm_team_user values (101,202),(101,203),(102,204);
insert into crm_auto_assignments (tenant_id,enabled,team_ids,user_ids,turn,created_at,updated_at) select 1,false,'[101,999]','[204]',3,t,t from d;

-- One client in each place of the journey, and the odd ones.
insert into clients (id,tenant_id,name,company,email,phone,status,notes,branch_id,lead_status_id,lead_sub_status_id,is_qualified,qualified_at,qualified_by,assigned_to,source,priority,unit_type,unit_location,unit_area,unit_finishing,follow_up_at,project_names,sort_order,address,website,loss_reason,created_at,updated_at)
select x.id,1,x.name,x.company,x.email,x.phone,x.status,x.notes,x.branch::bigint,x.ls::bigint,x.sub::bigint,x.q,case when x.q then d.t end,case when x.q then 201 end,x.who::bigint,x.source,x.priority,x.ut,x.loc,'120','محارة',d.t + (x.follow||' days')::interval,x.projects::json,x.id-200,'عنوان','https://x.test',x.loss,d.t - (x.age||' days')::interval - (x.id||' minutes')::interval,d.t - interval '1 day'
from d, (values
 (201,'عميل بيانات','شركة أ','c201@x.test','01000000201','prospect','ملاحظة أولى',1,15,null,false,204,'فيسبوك','عالية','شقة','المعادي',-2,'["برج"]',null,0),
 (202,'عميل اتفاق','شركة ب',null,'+201000000202','prospect',null,1,1,101,true,202,'إحالة','متوسطة','فيلا','الشيخ زايد',3,null,null,1),
 (203,'عميل معاينة',null,'c203@x.test','01000000203','active','x',2,1,102,true,202,'واتساب',null,'شقة','التجمع',null,null,null,3),
 (204,'عميل تصميم','شركة أ',null,'01000000204','active',null,null,1,null,false,206,'فيسبوك','عاجلة','شقة',null,-1,null,null,10),
 (205,'عميل اجتماع',null,null,'01000000205','active',null,1,1,null,false,203,null,null,null,null,null,'["م1","م2"]',null,20),
 (206,'عميل سعر',null,null,'01000000206','active',null,2,1,null,false,203,'غير موجود',null,null,null,null,null,null,35),
 (207,'عميل ثلاثي',null,null,'01000000207','pending',null,1,1,null,false,207,null,null,null,null,5,null,null,40),
 (208,'عميل حصر',null,null,'01000000208','active',null,1,1,null,false,202,null,null,null,null,null,null,null,65),
 (209,'عميل تسعير',null,null,'01000000209','active',null,null,1,null,false,209,null,null,null,null,null,null,null,70),
 (210,'عميل عرض',null,null,'01000000210','active',null,1,1,null,false,209,null,null,null,null,null,null,null,95),
 (211,'عميل مكتمل',null,'c211@x.test','01000000211','active',null,1,2,null,true,202,'فيسبوك',null,null,null,-5,null,null,120),
 (212,'عميل خسارة',null,null,'01000000212','inactive',null,null,3,null,false,202,'فيسبوك',null,null,null,-5,null,'لا يوجد رد',150),
 (213,'عميل بلا رحلة','شركة ج',null,'01000000213','active',null,2,null,null,false,null,null,null,null,null,null,null,null,9),
 (214,'مكرر واحد',null,null,'01000000299','prospect',null,null,101,103,false,null,'فيسبوك',null,null,null,null,null,null,30),
 (215,'مكرر اثنان',null,null,'01000000299','prospect',null,null,102,null,false,203,'موقوف',null,null,null,null,null,null,31),
 (216,'عميل متعاقد',null,null,'01000000216','active',null,1,1,null,false,203,null,null,null,null,null,null,null,45)
) x(id,name,company,email,phone,status,notes,branch,ls,sub,q,who,source,priority,ut,loc,follow,projects,loss,age);
insert into clients (id,tenant_id,name,email,status,lead_status_id,sort_order,deleted_at,created_at,updated_at) select x.id,x.te,x.n,x.e,'active',x.ls::bigint,x.id-200,case when x.del then t end,t,t from d, (values (217,1,'محذوف','del@x.test',1,true),(218,2,'Foreign client','f@x.test',104,false)) x(id,te,n,e,ls,del);
insert into client_helpers values (203,203),(208,206),(210,202),(205,202);
insert into client_assignments (tenant_id,client_id,stage,user_id,assigned_at,completed_at,meta,created_at,updated_at)
select 1,x.c,x.s,x.u::bigint,t - (x.o||' hours')::interval,case when x.done then t - (x.o - 1||' hours')::interval end,x.meta::json,t,t from d, (values
 (201,'data',204,false,null,9),
 (202,'data',204,true,null,20),(202,'booking',202,false,'{"note":"اتصل"}',10),
 (203,'data',204,true,null,30),(203,'booking',202,true,'{"visit_at":"2026-12-28 12:00","visit_to":"14:00","visit_location":"القاهرة"}',20),(203,'visit',205,false,null,10),
 (204,'data',204,true,null,40),(204,'booking',202,true,'{"visit_at":"2026-12-20 12:00"}',30),(204,'visit',205,true,'{"fee_amount":500,"fee_holder":205,"fee_by":205,"fee_at":"2026-12-20","fee_confirmed_at":"2026-12-21"}',20),(204,'design2d',206,false,null,10),
 (205,'booking',202,true,null,40),(205,'visit',205,true,'{"fee_free":true}',30),(205,'design2d',206,true,null,20),(205,'meeting',210,false,'{"meeting_at":"2026-12-29 12:00","held_at":"2026-12-29T13:00:00+02:00","meeting_mode":"offline","attendee_id":201,"cost_type":"cost_plus"}',10),
 (206,'booking',202,true,null,40),(206,'visit',205,true,null,35),(206,'meeting',210,true,'{"cost_type":"boq","held_at":"2026-12-10T13:00:00+02:00","meeting_at":"2026-12-10 12:00"}',30),(206,'price3d',209,false,'{"price_amount":7000,"price_by":209,"price_at":"2026-12-20"}',10),
 (207,'booking',202,true,null,40),(207,'price3d',209,true,'{"price_amount":5000,"paid_at":"2026-12-20"}',30),(207,'design3d',207,false,null,10),
 (208,'booking',202,true,null,40),(208,'meeting',210,true,'{"cost_type":"boq"}',30),(208,'materials',208,false,null,10),
 (209,'booking',202,true,null,40),(209,'meeting',210,true,'{"cost_type":"cost_plus"}',30),(209,'boq_pricing',209,false,null,10),
 (210,'booking',202,true,null,40),(210,'meeting',210,true,'{"cost_type":"boq"}',30),(210,'offer',209,false,'{"note":"راجع"}',10),
 (211,'booking',202,true,null,50),(211,'offer',209,true,'{"sent_to_client":true}',30),
 (212,'data',204,true,'{"closed":true}',50),
 (214,'data',204,true,'{"returned":false}',50),(214,'booking',null,false,null,40),
 (215,'booking',203,true,'{"returned":true}',50),(215,'data',204,false,'{"returned_note":"ارجع"}',40),
 (216,'booking',203,true,null,50),(216,'visit',205,false,'{"fee_amount":300,"fee_holder":205,"fee_by":205,"fee_at":"2026-12-29"}',40)
) x(c,s,u,done,meta,o) order by x.o desc;
insert into client_activities (client_id,user_id,action,description,old_value,new_value,created_at,tenant_id) select x.c,x.u::bigint,x.a,x.de,x.ol,x.ne,t - (x.h||' hours')::interval - (row_number() over ()||' minutes')::interval,1 from d, (values
 (201,204,'note','ملاحظة أولى',null,null,5),(201,204,'مكالمة','رد وطلب موعد',null,null,3),(202,202,'واتساب','أرسل الموقع',null,null,30),(203,202,'workflow_completed','أنهى «اتفاق على معاينة» وانتقل إلى «معاينة»',null,null,20),(203,null,'lead_status_changed','تم تغيير المرحلة من جديد إلى متابعة','جديد','متابعة',22),
 (209,209,'journey_updated','تسعير: تم',null,null,20),(210,209,'price_quote_sent','تم إرسال عرض سعر',null,null,10),(210,209,'workflow_completed','انتقل إلى «العرض»',null,null,11),(216,201,'contract_signed','توقيع عقد',null,null,12)) x(c,u,a,de,ol,ne,h);
insert into client_documents (id,client_id,name,filename,original_filename,file_path,file_size,mime_type,file_type,uploaded_by,notes,review_status,review_note,reviewed_by,reviewed_at,renew_at,renewal_title,tenant_id,created_at,updated_at) select x.id,x.c,x.n,'f.'||x.ext,x.n,'clients/'||x.c||'/f.'||x.ext,x.size,x.mime,x.ty,x.u,x.no,x.rs,x.rn,x.rb::bigint,case when x.rb is not null then t end,x.renew::timestamp,x.rt,1,t - (x.id||' minutes')::interval,t from d, (values
 (201,203,'صورة.jpg','jpg',2048000,'image/jpeg','معاينة',205,'م',null,null,null,null,null),(202,204,'مخطط.pdf','pdf',900,'application/pdf','تصميم 2D',206,null,'pending',null,null,null,null),(203,204,'قديم.pdf','pdf',1500,'application/pdf','تصميم 2D',206,null,'rejected','عدّل',201,null,null),
 (204,205,'معتمد.pdf','pdf',1500,'application/pdf','تصميم 2D',206,null,'approved',null,201,null,null),(205,210,'عرض.pdf','pdf',1500,'application/pdf','العرض',209,null,null,null,null,null,null),(206,216,'عقد.pdf','pdf',1500,'application/pdf','عقد',201,null,null,null,null,'2027-02-01 10:00','تجديد'),(207,203,'بطاقة.pdf','pdf',1500,'application/pdf','بطاقة معاينة',205,null,null,null,null,null,null)) x(id,c,n,ext,size,mime,ty,u,no,rs,rn,rb,renew,rt);
insert into contracts (id,tenant_id,client_id,contract_number,subject,value,currency,type,status,execution_type,start_date,end_date,created_at,updated_at) select x.*, t - (x.column1||' minutes')::interval, t from d, (values
 (201,1,216,'C-201','عقد تنفيذ',250000.50,'EGP','service','active','boq','2026-01-01'::date,'2027-01-01'::date),(202,1,210,'C-202','عقد إشراف',90000,'EGP','service','draft','cost_plus','2026-01-01',null),(203,1,203,null,'قديم',1000,'USD','other','cancelled',null,'2025-01-01',null),(204,2,218,'C-204','Foreign',5,'EGP','other','active',null,'2025-01-01',null)) x;
insert into price_quotes (id,tenant_id,client_id,client_name,quote_number,quote_date,total,currency,status,offer,created_at,updated_at) select x.id,x.te,x.c,x.cn,x.nu,'2026-12-01',x.total,'EGP',x.st,x.offer::json,t - (x.id||' minutes')::interval,t from d, (values
 (201,1,206,'عميل سعر','Q-201',7000,'sent','{"kind":"3d"}'),(202,1,210,'عميل عرض','Q-202',99000.25,'draft',null),(203,1,203,'عميل معاينة','Q-203',10,'draft',null),(204,2,218,'Foreign','Q-204',5,'draft',null)) x(id,te,c,cn,nu,total,st,offer);
update price_quotes set deleted_at = t from d where id = 203;
insert into deals (id,tenant_id,client_id,title,value,currency,stage,owner_id,expected_close_date,price_quote_id,contract_id,notes,created_by,created_at,updated_at) select x.id,x.te,x.c,x.ti,x.v,x.cu,x.st,x.o::bigint,today + x.close::int,x.q::bigint,x.co::bigint,x.n,x.by,t - (x.age||' days')::interval - (x.id||' minutes')::interval,t from d, (values
 (201,1,202,'صفقة فيلا',150000,'EGP','qualification',202,10,null,null,'ملاحظات',202,2),(202,1,206,'صفقة 3D',7000.5,'EGP','proposal',203,-4,201,null,null,201,15),(203,1,210,'صفقة عرض',null,'USD','negotiation',null,20,202,202,null,201,35),
 (204,1,211,'صفقة مكتملة',50000,'EGP','won',202,null,null,null,null,201,40),(205,1,212,'صفقة ضائعة',1000,'EGP','lost',202,null,null,null,null,201,60),(206,1,216,'صفقة عقد',250000,'EGP','won',203,-30,null,201,null,201,90),(207,2,218,'Foreign deal',5,'EGP','won',215,null,null,null,null,215,1)) x(id,te,c,ti,v,cu,st,o,close,q,co,n,by,age);
insert into projects (id,tenant_id,code,name,start_date,status,client_id,project_manager_id,created_by,created_at,updated_at) select x.*, t - (x.column1||' minutes')::interval, t from d, (values (201,1,'P-201','مشروع متعاقد','2026-01-01'::date,'in_progress',216,111,201),(202,1,'P-202','مشروع مكتمل','2025-01-01','completed',211,111,201)) x;
insert into project_user (project_id,user_id,role,created_at,updated_at) select 202,112,'member',t,t from d;
insert into tasks (id,tenant_id,name,project_id,status,priority,due_date,assigned_to,created_by,created_at,updated_at) select x.*, t - (x.column1||' minutes')::interval, t from d, (values (201,1,'مهمة أ',201,'in_progress','high','2026-12-20'::date,111,201),(202,1,'مهمة ب',201,'todo','low',null,112,201)) x;
insert into task_subtasks (task_id,title,is_completed,created_by,created_at,updated_at) select 201, 'خطوة '||n, n=1, 201, t, t from d, generate_series(1,3) n;
insert into tickets (id,tenant_id,ticket_number,subject,description,requester_id,client_id,status,priority,created_at,updated_at) select 201,1,'T-201','شكوى','نص',201,216,'open','high',t,t from d;
insert into invoices (id,tenant_id,client_id,client_name,invoice_number,total,invoice_date,due_date,status,currency,created_at,updated_at) select x.*, t - (x.column1||' minutes')::interval, t from d, (values (201,1,210,'عميل عرض','INV-201',5000.00,'2026-12-01'::date,'2026-12-15'::date,'sent','EGP'),(202,1,211,'عميل مكتمل','INV-202',300,'2026-12-01',null,'paid','EGP')) x;
insert into client_journey_stages (tenant_id,client_id,stage,completed_at,note,created_at,updated_at) select 1,203,'site_visit',t,'تمت',t,t from d;
insert into client_materials (id,tenant_id,client_id,name,spec,quantity,unit,availability,available_qty,note,created_at,updated_at) select x.*, t, t from d, (values (201,1,208,'أسمنت','42.5',10.5,'شيكارة','unavailable',0,'م'),(202,1,209,'رمل',null,3,'م3','available',3,null)) x;
insert into client_boqs (id,tenant_id,client_id,number,issued_at,status,admin_pct,vat_pct,discount,supervision_pct,notes,created_at,updated_at) select 201,1,210,'Q-2026-0201','2026-12-01','draft',10,14,100,12.5,'ملاحظة',t,t from d;
insert into client_boq_items (client_boq_id,group_no,group_name,code,description,unit,qty,unit_price,sort,sub_statement,notes,extra,created_at,updated_at) select 201,x.*,t,t from d, (values (1,'محارة','M1','محارة حوائط','م2',100.5,85.25,0,'فرعي',null,'{"c_x":"قيمة"}'::json),(1,'محارة',null,'محارة أسقف','م2',20,90,1,null,'م',null),(2,'كهرباء',null,'نقاط','نقطة',33,120.10,2,null,null,null)) x;
insert into calendar_events (id,tenant_id,title,type,start_date,end_date,created_at,updated_at) select 201,1,'اجتماع','meeting',t + interval '1 day',t + interval '25 hours',t,t from d;
select setval(pg_get_serial_sequence(c.table_name,'id'), 1000) from information_schema.columns c where c.table_name in ('users','clients','deals','contracts','price_quotes','lead_statuses','lead_sub_statuses','lead_pipelines','crm_teams','client_documents','client_boqs','projects','tasks','invoices','tickets','client_materials','calendar_events') and c.column_name='id';
commit;
-- The role of the clients' own sign-in.
insert into roles (id, name, name_ar, slug, is_system, is_active) values (299, 'Client', 'عميل', 'client', true, true);
