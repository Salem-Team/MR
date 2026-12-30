-- Branch, department and employee rows for hr.mjs. Run once on the template database, after seed.php and seed-web.php.
-- Dates follow today, so that the current month's pay has something to work out.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) as t, date_trunc('month', now())::date as m, now()::date as today;
insert into departments (id,name,code,description,color,icon,is_active,tenant_id,created_at,updated_at) select x.*, t, t from d, (values
 (101,'الهندسة','DEP-101','وصف','#3B82F6','tabler-building',true,1),(102,'المالية','DEP-102',null,'#10B981',null,true,1),(103,'أرشيف','DEP-103',null,'#EF4444',null,false,1),(104,'Other dept','DEP-104',null,'#3B82F6',null,true,2)) x;
insert into shifts (id,name,name_ar,shift_type,start_time,end_time,duration_minutes,working_days,is_active,tenant_id,created_at,updated_at) select x.*, t, t from d, (values
 (101,'Morning','صباحي','morning','08:30'::time,'16:30'::time,480,'["sunday","monday","tuesday","wednesday","thursday"]'::json,true,1),(102,'Night','ليلي','night','20:00','04:00',480,null,true,1),(103,'Other','أخرى','morning','08:00','16:00',480,null,true,2)) x;
insert into work_sites (id,name,lat,lng,radius,tenant_id,created_at,updated_at) select x.*, t, t from d, (values (101,'موقع أ',30.05,31.23,200,1),(102,'موقع ب',30.06,31.24,200,1),(103,'موقع ج',30.07,31.25,200,1),(104,'Other site',30,31,200,2)) x;
insert into medical_insurance_plans (id,name,monthly_cost,employee_share,tenant_id,created_at,updated_at) select x.*, t, t from d, (values (101,'خطة أ',500.00,125.50,1),(102,'Other plan',100,50,2)) x;
insert into cost_centers (id,code,name,is_active,tenant_id,created_at,updated_at) select x.*, t, t from d, (values (101,'CC-101','مركز أ',true,1),(102,'CC-102','مركز موقوف',false,1),(103,'CC-103','Other center',true,2)) x;
insert into payroll_schema (id,name,name_ar,is_default,late_deduction_type,late_deduction_value,transport_allowance_default,misconduct_deduction_default,leave_deduction_daily_ratio,bonus_default,incentive_items,late_grace_minutes,late_strict_mode,tenant_id,created_at,updated_at) select x.*, t, t from d, (values
 (101,'Minutes','بالدقيقة',false,'per_minute',2.50,300.00,25.00,0.0400,150.00,'[{"label":"حافز","amount":200},{"label":"بدل","amount":"75.5"}]'::json,10,false,1),(102,'Strict','صارم',false,'per_occurrence',40,0,0,0.0333,0,null,15,true,1),(103,'Other',null,false,'per_occurrence',0,0,0,0,0,null,0,false,2)) x;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at,department_id,designation_id,manager_id,employee_code,salary,pay_type,joining_date,phone,gender,marital_status,experience_years,date_of_birth,payroll_mode,payroll_schema_id,payroll_custom_json,
  social_insured,social_insurance_number,social_insurable_wage,social_insurance_start_date,medical_insured,medical_plan_id,medical_card_number,work_site_id,default_cost_center_id,employment_type,address)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.branch::bigint,x.perms::json,'active',d.t - (x.id||' minutes')::interval,d.t,x.dep::bigint,x.title::bigint,x.mgr::bigint,x.code,x.salary::numeric,x.pay,x.joined::date,'01000000000','male','single',3,'1990-05-06',x.mode,x.schema::bigint,x.custom::json,
  x.soc,case when x.soc then 'S-1' end,x.wage::numeric,case when x.soc then '2024-01-01'::date end,x.med,case when x.med then 101 end,case when x.med then 'M-1' end,x.site::bigint,x.cc::bigint,'full-time','عنوان'
from d, (values
 (101,'hrboss','staff',null,'["dashboard.view","hr.employees.view","hr.employees.create","hr.employees.edit","hr.employees.delete","hr.departments.view","hr.departments.create","hr.departments.edit","hr.departments.delete","hr.salaries.view_all","hr.salaries.edit","hr.recruitment.view","hr.penalties.manage","hr.employees.copy_credentials"]',101,null,null,'EMP-A1','9000','monthly','2024-02-01','schema',null,null,false,null,false,null,null),
 (102,'hrdesk','staff',null,'["dashboard.view","hr.employees.view","hr.employees.create","hr.employees.edit","hr.departments.view","branches.view"]',101,null,null,'EMP-A2','5000','monthly','2024-02-01','schema',null,null,false,null,false,null,null),
 (103,'hrsettings','staff',null,'["dashboard.view","hr.settings.manage"]',null,null,null,'EMP-A3',null,'monthly',null,'schema',null,null,false,null,false,null,null),
 (104,'branchboss','branch_manager',1,'["branches.view","branches.create","branches.edit","branches.delete","hr.employees.view","hr.employees.edit","hr.employees.delete"]',102,null,null,'EMP-A4','7000','monthly','2024-02-01','schema',null,null,false,null,false,null,null),
 (111,'monthly','employee',1,'["hr.attendance.checkin"]',101,1,104,'EMP-B1','6000.50','monthly','2024-02-01','schema',101,null,true,'5000',true,101,101),
 (112,'daily','employee',2,'["!calendar.view","hr.attendance.checkin"]',101,2,111,'EMP-B2','350.75','daily','2024-02-01','schema',102,null,true,'4000',true,102,102),
 (113,'hourly','employee',1,null,102,null,null,'EMP-B3','45.5','hourly','2024-02-01','schema',101,null,false,null,false,null,null),
 (114,'custom','employee',1,'["hr.attendance.checkin"]',102,1,111,'EMP-B4','8000','monthly',(select to_char(m + 2,'YYYY-MM-DD') from d),'custom',null,'{"late_deduction_type":"per_minute","late_deduction_value":"1.5","late_grace_minutes":"5","bonus_default":"0","incentive_items":[{"label":"خاص","amount":100}]}',false,null,false,null,null),
 (115,'broke','employee',1,null,102,null,null,'EMP-B5','1000','monthly','2024-02-01','custom',null,'{"misconduct_deduction_default":"5000"}',true,'19300',true,null,null)
) x(id,name,role,branch,perms,dep,title,mgr,code,salary,pay,joined,mode,schema,custom,soc,wage,med,site,cc);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select u.id, r.id, t,t,t from d, users u join roles r on r.slug = case when u.id in (111,114) then 'owner_secretary' when u.id=112 then 'designer_3d' else 'employee' end where u.id between 111 and 115;
insert into user_work_site values (111,102),(111,103);
insert into employee_shifts (id,user_id,shift_id,effective_from,effective_to,is_active,created_at,updated_at) select x.*, t, t from d, (values (101,111,101,'2024-02-01'::date,null::date,true),(102,114,101,'2024-02-01','2024-12-31',true),(103,114,102,'2025-01-01',null,true)) x;
insert into attendances (user_id,date,check_in,check_out,total_hours,status,is_late,late_minutes,tenant_id,created_at,updated_at)
select u.id, m + n, '08:45'::time + (n*7||' minutes')::interval, case when u.id=113 and n=3 then null else '17:00'::time end, case when u.id=113 and n=3 then 0 else 480 - n*7 end, case when n=4 then 'half_day' when n%3=0 then 'late' else 'present' end, n%3=0, case when n%3=0 then 5+n*7 else 0 end, 1, t, t
from d, generate_series(0,12) n, users u where u.id in (111,112,113,114) and (m + n) <= today and n%7 not in (5,6);
insert into attendances (user_id,date,check_in,check_out,total_hours,status,is_late,late_minutes,tenant_id,created_at,updated_at)
select 111, (m - interval '1 month')::date + n, '08:45', '17:00', 480, 'present', n%5=0, 0, 1, t, t from d, generate_series(0,14) n;
insert into leave_types (id,name,name_ar,is_paid,tenant_id,created_at,updated_at) select 101,'Unpaid','بدون أجر',false,1,t,t from d;
insert into leaves (user_id,leave_type_id,start_date,end_date,total_days,status,is_paid,tenant_id,created_at,updated_at) select x.u,101,x.a,x.b,x.b-x.a+1,x.s,x.p,1,t,t from d, lateral (values
 (111,m+5,m+6,'approved',false),(111,m-3,m+1,'approved',false),(111,m+8,m+8,'pending',false),(111,m+9,m+9,'approved',true),
 (114,(m+interval '1 month')::date-2,(m+interval '1 month')::date+4,'approved',false),(112,m+5,m+6,'approved',false)) x(u,a,b,s,p);
insert into award_types (id,name,created_at,updated_at) select 101,'Star',t,t from d;
insert into appreciations (user_id,award_type_id,award_name,award_date,awarded_by,created_at,updated_at) select 111,101,'Star',(m - 5),101,t,t from d;
insert into salary_advance_requests (id,user_id,amount,reason,repayment_type,installment_months,monthly_deduction,status,disbursement_date,remaining_balance,created_at,updated_at) select x.*, t, t from d, lateral (values
 (101,111,3000.00,'سلفة','installments',6,null::numeric,'disbursed',(m - interval '3 months')::date,1500.00),(102,111,400,'صغيرة','single',null,0.00,'disbursed',m,400),(103,111,1000,'منتهية','installments',2,500,'repaid',(m - interval '5 months')::date,0),
 (104,111,200,'طلب','single',null,null,'pending_hr_review',null,0),(105,112,1000,'ثلث','installments',3,null,'disbursed',m,1000),(106,114,900,'مؤجلة','installments',3,300,'disbursed',m,900),(107,114,500,'معتمدة','single',null,null,'approved',null,500)) x(id,u,amount,reason,type,months,monthly,status,dis,rem);
insert into salary_advance_postponements (salary_advance_request_id,month,year,created_at,updated_at) select 106,extract(month from today),extract(year from today),t,t from d;
insert into salary_adjustment_requests (id,user_id,type,amount,month,year,reason,status,group_id,original_month,original_year,created_by,tenant_id,created_at,updated_at) select x.id,x.u,x.ty,x.a,extract(month from m - x.back*interval '1 month'),extract(year from m - x.back*interval '1 month'),'سبب',x.s,x.g,x.om,x.oy,101,1,t,t from d, (values
 (101,111,'addition',250.25,0,'approved',null,null,null),(102,111,'deduction',100,0,'approved','g1',11,2025),(103,111,'deduction',75,0,'pending',null,null,null),(104,111,'deduction',60,2,'approved',null,null,null),(105,111,'addition',90,2,'approved',null,null,null),(106,112,'deduction',33.33,0,'approved',null,null,null)) x(id,u,ty,a,back,s,g,om,oy);
insert into overtime_requests (user_id,month,year,minutes,hour_rate,amount,status,tenant_id,created_at,updated_at) select x.u,extract(month from today),extract(year from today),x.mi,50,x.a,x.s,1,t,t from d, (values (111,120,110.55,'approved'),(114,60,50,'pending')) x(u,mi,a,s);
insert into salaries (user_id,year,month,base_salary,bonuses,deductions,overtime,net_salary,status,payment_date,breakdown,tenant_id,created_at,updated_at) select x.u,extract(year from m - x.back*interval '1 month'),extract(month from m - x.back*interval '1 month'),x.b,x.bo,x.de,x.ov,x.net,x.s,case when x.s='paid' then m end,x.j::json,1,t,t from d, (values
 (111,2,6000,100,560,50,5590,'paid','[{"key":"deduction_advance","value":500,"type":"deduction"},{"key":"deduction_adjustment","value":60,"type":"deduction"}]'),
 (111,1,6000,0,700,0,5300,'approved','[{"key":"خصم سلف","label":"خصم سلف","value":"500","type":"deduction"},{"key":"x","value":50,"type":"deduction"},{"key":"x","value":70,"type":"deduction"},{"key":"bonus2","value":30,"type":"income"}]'),
 (114,0,8100,20,333,77,7864,'pending','[{"key":"deduction_late","value":33,"type":"deduction"},{"key":"manual","value":100,"type":"deduction"}]'),(112,3,350,0,0,0,350,'cancelled',null)) x(u,back,b,bo,de,ov,net,s,j);
insert into penalty_types (id,name,default_deduction,is_active,tenant_id,created_at,updated_at) select 101,'تأخير متكرر',50,true,1,t,t from d;
insert into penalties (user_id,penalty_type_id,penalty_date,reason,salary_adjustment_request_id,created_by,tenant_id,created_at,updated_at) select 111,101,m,'سبب',102,101,1,t,t from d union all select 111,101,m-10,'تنبيه',null,102,1,t,t from d;
insert into employee_documents (id,user_id,document_type,name,filename,original_filename,file_path,file_size,mime_type,uploaded_by,notes,tenant_id,created_at,updated_at) select x.*, 1, t, t from d, (values (101,111,'id_card','بطاقة','a.jpg','أ.jpg','x/a.jpg',1536000,'image/jpeg',101,'م'),(102,111,'odd','ملف','b.pdf','b.pdf','x/b.pdf',900,'application/pdf',101,null)) x;
insert into job_openings (id,title,tenant_id,created_at,updated_at) select 101,'مهندس',1,t,t from d;
insert into job_applicants (id,job_opening_id,name,phone,email,gender,marital_status,experience_years,date_of_birth,tenant_id,created_at,updated_at) select x.*, t, t from d, (values (101,101,'متقدم','0111','app@x.test','female','married',4::smallint,'1995-02-03'::date,1),(102,101,'Other','0112','o@x.test','male','single',1,null,2)) x;
insert into clients (id,name,status,branch_id,tenant_id,created_at,updated_at) select 101,'عميل الفرع','active',1,1,t,t from d;
-- Laravel sorts people by this time alone, so no two may share it.
update users set created_at = d.t - interval '1 day' - (id||' minutes')::interval from d where id < 100;
update departments set created_at = d.t - (id||' minutes')::interval from d;
update employee_documents set created_at = d.t - (id||' minutes')::interval from d;
update branches set manager_id = 104 where id = 1;
commit;
