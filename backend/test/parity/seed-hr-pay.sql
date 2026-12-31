-- Salaries, adjustments and advances: whoever pays them, the books they go to, and project hours to share their cost. Runs after seed-hr-time.sql.
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at,department_id,employee_code,salary,pay_type,joining_date,default_cost_center_id,project_cost_basis)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,1,x.br::bigint,x.perms::json,'active',d.t-(x.id||' minutes')::interval,d.t,101,x.code,x.salary::numeric,'monthly',x.joined::date,x.cc::bigint,coalesce(x.basis,'hours') from d, (values
 (128,'payer','staff',null,'["dashboard.view","hr.salaries.view","hr.salaries.view_all","hr.salaries.approve","finance.expenses.approve"]','EMP-C8','6500','2026-12-15','101','days'),
 (129,'books','accountant',null,'["dashboard.view","finance.expenses.approve"]','EMP-C9',null,null,null,null),
 (130,'spender','staff',null,'["dashboard.view","hr.salaries.view","hr.salaries.view_all","finance.expenses.approve"]','EMP-CA',null,null,null,null)) x(id,name,role,br,perms,code,salary,joined,cc,basis);
insert into user_role (user_id,role_id,assigned_at,created_at,updated_at) select 129,id,t,t,t from d, roles where slug='accountant';
update users set permissions='["hr.salaries.view","hr.salaries.view_all","hr.salaries.create","hr.salaries.edit","hr.salaries.approve","hr.salaries.delete"]' where id=104;
update users set permissions='["hr.attendance.view","hr.leaves.view","hr.salaries.view","hr.salary_advance.view","hr.salary_advance.view_all","hr.salary_adjustment.view","hr.salary_adjustment.create"]' where id=124;
update users set permissions=(permissions::jsonb || '["hr.salary_adjustment.create"]')::json where id in (122,123);

insert into chart_of_accounts (id,tenant_id,account_code,account_name,account_type,normal_balance,is_active,level,opening_balance,current_balance,created_at,updated_at) select x.*, t, t from d, (values
 (101,1,'1100','النقدية','assets','Debit',true,2,100000,100000),(105,1,'1101','خزنة أ','assets','Debit',true,3,5000,5000),(106,1,'1102','بنك أ','assets','Debit',true,3,50000,50000),(107,1,'1103','بنك ب','assets','Debit',true,3,0,0),(317,1,'1300','عهد وسلف','assets','Debit',true,2,0,0),
 (312,1,'5100','رواتب','expenses','Debit',true,2,0,0),(330,1,'2400','تأمينات مستحقة','liabilities','Credit',true,2,0,0)) x;
insert into fiscal_periods (period_name,start_date,end_date,fiscal_year,period_number,status,tenant_id,created_at,updated_at)
select to_char(m,'YYYY-MM'), m::date, (m + interval '1 month - 1 day')::date, extract(year from m)::int, extract(month from m)::int, case when m < '2026-10-01' then 'Closed' else 'Open' end, 1, t, t from d, generate_series('2026-01-01'::timestamp, '2027-12-01', interval '1 month') m;
insert into bank_accounts (id,tenant_id,account_name,bank_name,account_number,currency,balance,opening_balance,status,opening_date,kind,account_id,created_at,updated_at) select x.*, t, t from d, (values
 (201,1,'خزنة أ','خزنة','1','EGP',5000,5000,'active','2026-01-01'::date,'cash',105),(202,1,'بنك أ','بنك','2','EGP',50000,50000,'active','2026-01-01'::date,'bank',106),(203,2,'Foreign bank','bank','3','EGP',1,1,'active','2026-01-01'::date,'bank',null),(204,1,'بنك ب','بنك','4','EGP',0,0,'active','2026-01-01'::date,'bank',107)) x;
insert into cost_centers (id,tenant_id,code,name,project_id,is_active,created_at,updated_at) select 201,1,'CC-201','مركز مشروع الموقع',901,true,t,t from d;

insert into timesheets (user_id,project_id,date,hours,status,tenant_id,created_at,updated_at) select x.u,x.p::bigint,x.d::date,x.h,x.s,1,t,t from d, (values
 (122,901,'2026-11-03',6,'approved'),(122,901,'2026-11-04',3.5,'approved'),(122,null,'2026-11-04',2,'approved'),(122,901,'2026-11-05',4,'pending'),(123,901,'2026-12-03',5,'approved'),(128,901,'2026-12-16',4,'approved'),(128,null,'2026-12-16',4,'approved'),(128,901,'2026-12-17',1,'approved'),(111,901,'2026-11-02',7,'approved'),(114,901,'2026-12-05',3,'approved'),(113,901,'2026-12-01',8,'approved')) x(u,p,d,h,s);
-- What each way of paying and each kind of deduction does to the books.
insert into salaries (id,user_id,year,month,base_salary,bonuses,deductions,overtime,net_salary,status,payment_method,bank_account_id,notes,breakdown,employer_insurance,tenant_id,created_at,updated_at) select x.id,x.u,x.y,x.m,x.b,x.bo,x.de,x.ov,x.net,x.s,x.pm,x.bank::bigint,x.note,x.j::json,x.emp,1,t,t from d, (values
 (201,128,2026,12,6500,0,700,0,5800,'approved','bank_transfer',204,null,'[{"key":"deduction_insurance","label":"تأمينات","value":700,"employer":1200.55,"type":"deduction"}]',1200.55),
 (202,123,2026,11,6000,0,300,0,5700,'approved','cash',null,'ملاحظة','[{"key":"deduction_advance","label":"خصم سلفة","value":300,"type":"deduction"}]',0),
 (203,124,2026,11,5000,250.5,0,99.5,5350,'approved',null,null,null,'[]',0),
 (204,121,2026,11,9000,0,0,0,9000,'cancelled',null,null,null,null,0),
 (205,124,2026,10,100,0,900,0,0,'approved','cash',null,null,'[{"key":"deduction_advance","label":"خصم سلفة","value":900,"type":"deduction"}]',0),
 (206,121,2026,10,9000,0,0,0,9000,'paid','cash',null,null,null,0),
 (207,121,2026,12,9000,0,0,0,9000,'pending',null,null,null,'[{"key":"transport","label":"بدل انتقال","value":120,"type":"income"},{"key":"zero","value":0,"type":"income"}]',0)) x(id,u,y,m,b,bo,de,ov,net,s,pm,bank,note,j,emp);
update salaries set payment_date='2026-10-30' where id=206;
insert into audit_logs (model_type,model_id,action,user_id,user_name,old_values,new_values,description,created_at,updated_at) select 'App\Models\Salary',5,'updated',121,'chief','{"net_salary":6000}','{"net_salary":6060}','سبب التعديل','2026-12-20 10:15:00',t from d;

insert into salary_advance_requests (id,user_id,amount,reason,repayment_type,installment_months,monthly_deduction,expected_repayment_date,status,disbursement_date,remaining_balance,payment_method,attachment,hr_reviewed_by,hr_reviewed_at,created_at,updated_at) select x.id,x.u,x.a,'سبب '||x.id,x.ty,x.mo::int,x.md::numeric,x.ex::date,x.s,x.dis::date,x.rem,x.pm,x.att,x.by::bigint,case when x.by is not null then t end,t-(x.id||' minutes')::interval,t from d, (values
 (201,123,900,'installments',3,300,'2027-03-01','pending_hr_review',null,0,'cash',null,null),(202,123,400,'single',null,null,null,'pending_admin_review',null,0,null,'a/b.pdf',121),(203,121,700,'single',null,null,null,'pending_hr_review',null,0,'cash',null,null),(204,124,650.5,'installments',4,null,null,'approved',null,650.5,'cash',null,121),
 (205,122,800,'single',null,null,null,'approved',null,800,'bank_transfer',null,121),(206,124,55,'single',null,null,null,'pending_hr_review',null,0,'instapay',null,null),(207,123,1000,'installments',3,300,null,'disbursed','2026-10-05',1000,'cash',null,121),(208,123,250,'single',null,null,null,'disbursed','2026-10-06',250,'cash',null,121),(209,124,500,'single',null,null,null,'disbursed','2026-10-01',500,'cash',null,121),(210,124,30,'single',null,null,null,'rejected',null,0,'cash',null,121)) x(id,u,a,ty,mo,md,ex,s,dis,rem,pm,att,by);
update salary_advance_requests set created_at = t - (id||' minutes')::interval from d where id < 200;
insert into salary_advance_postponements (salary_advance_request_id,month,year,created_at,updated_at) select 207,2,2027,t,t from d;
insert into salary_adjustment_requests (id,user_id,type,amount,month,year,reason,status,group_id,manager_approved_by,manager_approved_at,created_by,tenant_id,created_at,updated_at) select x.id,x.u,x.ty,x.a,x.m,x.y,'سبب '||x.id,x.s,x.g,x.by::bigint,case when x.by is not null then t end,x.u,1,t,t from d, (values
 (201,123,'deduction',50,12,2026,'pending',null,null),(202,123,'deduction',40,1,2027,'pending','g2',122),(203,123,'deduction',40.5,2,2027,'pending','g2',122),(204,124,'addition',75.25,12,2026,'pending',null,null),(205,122,'deduction',20,11,2026,'pending',null,null),(206,121,'addition',99,12,2026,'pending',null,null),(207,124,'deduction',60,12,2026,'approved',null,null),(208,126,'addition',10,12,2026,'pending',null,null),(209,122,'deduction',15,11,2026,'approved',null,null),(210,123,'addition',5,1,2027,'pending',null,null),(211,123,'deduction',7,1,2027,'rejected',null,122),(212,123,'deduction',8,12,2026,'pending','g3',null),(213,123,'deduction',9,1,2027,'pending','g3',null)) x(id,u,ty,a,m,y,s,g,by);
select setval(pg_get_serial_sequence(t,'id'), 10000) from unnest(array['salaries','salary_advance_requests','salary_adjustment_requests','chart_of_accounts','bank_accounts','cost_centers','timesheets','users','journal_entries','journal_entry_lines']) t;
commit;
