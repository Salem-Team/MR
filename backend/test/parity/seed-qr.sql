-- QR codes of every type and state. Runs on the data of projects and tasks.
\set ON_ERROR_STOP 1
begin;
create temp table d as select now()::timestamp(0) t;
insert into users (id,name,email,password,role,tenant_id,branch_id,permissions,status,created_at,updated_at)
select x.id,x.name,x.name||'@parity.test',(select password from users where name='worker'),x.role,x.te,null,x.perms::json,'active',t-(x.id||' minutes')::interval,t from d, (values
 (801,'qrmaker',1,'manager','["qr.view","qr.create","qr.edit","qr.delete"]'),
 (802,'qrreader',1,'manager','["qr.view"]'),
 (803,'qrother',2,'manager','["qr.view","qr.create","qr.edit","qr.delete"]'),
 (804,'noqr',1,'staff','["!qr.view","!qr.create","!qr.edit","!qr.delete","dashboard.view"]')) x(id,name,te,role,perms);
insert into qr_codes (id,user_id,title,content,type,status,size,margin,background_color,foreground_color,qr_image_path,scans_count,last_scanned_at,expires_at,notes,created_at,updated_at,deleted_at)
select x.id,x.u,x.ti,x.co,x.ty,x.st,x.si,x.ma,'#FFFFFF','#112233',x.im,x.sc,case when x.sc>0 then t-interval '50 hours' end,t+x.ex::interval,x.no,t-(x.id||' hours')::interval,t-(x.id||' hours')::interval,case when x.del then t end from d, (values
 (801,801,'موقعنا','example.com/a?b=1','url','active',200,10,'qr-codes/lost.png',3,null,'ملاحظة',false),
 (802,801,'واي فاي','{"ssid":"مكتب","password":"p&<1>","hidden":true}','wifi','active',300,0,null,0,'30 days',null,false),
 (803,801,'هاتف','+20 100-200','phone','active',200,10,null,1,null,null,false),
 (804,801,'رسالة','{"phone":"010 1","message":"أهلا يا ~(*)! فندم"}','sms','active',200,10,null,0,null,null,false),
 (805,801,'واتساب','{"phone":"+2010","message":null}','whatsapp','active',200,10,null,0,null,null,false),
 (806,801,'بريد','{"email":"a@b.com","subject":"س","body":"ب ب"}','email','active',200,10,null,0,null,null,false),
 (807,801,'كارت','{"name":"أحمد","phone":"0100","email":"","url":"x.com"}','vcard','active',200,10,null,0,null,null,false),
 (809,802,'نص "مقتبس"','سطر <b>أول</b>
ثاني ''x''','text','active',200,10,null,0,null,'بحث هنا',false),
 (810,801,'موقوف','x','text','inactive',200,10,null,5,null,null,false),
 (811,801,'منتهي','x','text','expired',200,10,null,0,null,null,false),
 (812,801,'فات وقته','x','text','active',200,10,null,0,'-1 day',null,false),
 (813,801,'مكسور','{"x":1}','wifi','active',200,10,null,0,null,null,false),
 (814,801,'رابط غلط','not an address','url','active',200,10,null,0,null,null,false),
 (815,801,'محذوف','x','text','active',200,10,null,0,null,null,true),
 (818,801,'سكايب','someone','skype','active',200,10,null,0,null,null,false)) x(id,u,ti,co,ty,st,si,ma,im,sc,ex,no,del);
select setval('qr_codes_id_seq',5000), setval('users_id_seq',greatest(5000,(select max(id) from users)));
commit;
