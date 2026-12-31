-- What visitors read and send. Runs on the data of the website screens, after seed-site.sql.
\set ON_ERROR_STOP 1
begin;
insert into users (id,name,email,password,role,tenant_id,status,created_at,updated_at) select 291,'closing','closing@parity.test',password,'employee',1,'active',now(),now() from users where name='worker';
update site_services set slug=null where id=502;
update resource_articles set published_at='2026-11-02 10:30' where id=504;
insert into site_services (id,title,slug,description,icon,category,meta_title,meta_description,sort_order,is_active,created_at,updated_at) values
 (521,'الاستشارات','consulting',E'<p class="a > b">نص  طويل</p>\n<!-- سر --> ٥ < ٦ و <b>'||repeat('كلمة ',80)||'</b>','tabler-q','استشارات',null,null,5,true,'2026-02-01','2026-03-01'),
 (522,'خدمة بعنوان بحث','with-meta',null,null,null,'عنوان محركات البحث '||repeat('ط',230),'وصف محركات البحث 😀日本 '||repeat('ص',200),6,true,'2026-02-01','2026-03-01'),(523,' ',' ',null,null,null,null,null,7,true,null,null);
insert into site_contact_infos (id,type,label,value,value_extra,sort_order,is_active,slug,locality,governorate,telephone,created_at,updated_at) values
 (521,'branch','Nasr City','10 street',null,20,true,null,null,null,null,now(),now()),(522,'branch','بلا منطقة','شارع - الجيزة','https://maps.test/2',21,true,null,null,null,' 02 ',now(),now()),(523,'branch','نسخة','شارع البحر',null,22,true,'tanta','طنطا','الغربية',null,now(),now());
insert into resource_articles (id,title,slug,content,status,published_at,primary_site_service_id,faq_json,cover_image,is_free,price,price_currency,price_label,category,tags,keywords,meta_title,meta_description,show_cta_button,cta_button_text,created_at,updated_at) values
 (521,'Paid A','paid-a','<h1>عنوان</h1> <p>'||repeat('محتوى ',120)||'</p>','published','2026-10-01 09:00',521,'[{"question":"س","answer":"ج"},{"question":"","answer":"x"}]',null,false,1234.50,'EGP','للشركات','محاسبة','ضرائب, محاسبة ,,VAT','كلمة، تانية',null,null,true,'',now(),'2026-10-02 08:00'),
 (522,'paid b','paid-b','نص','published','2026-10-02 09:00',521,'[]','a b.jpg',false,99.99,'USD',null,'محاسبة','VAT',null,'عنوان خاص','وصف خاص',true,'اطلب',now(),'2026-07-02 08:00'),
 (523,'بلا سعر','no-price','نص','published','2026-10-03 09:00',521,null,null,false,null,'EGP',null,null,null,null,null,null,false,'x',now(),'2026-10-02 08:00'),
 (524,'لسه جاي','later','نص','published','2099-01-01 09:00',521,null,null,true,null,'EGP',null,'سري','سر',null,null,null,true,'x',now(),now());
select setval(pg_get_serial_sequence('users','id'), 21000);
commit;
