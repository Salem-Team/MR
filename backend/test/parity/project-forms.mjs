// A project's own form, its files and the conversation in it, by everyone who may open them. Runs on the data of the work suite.
import { test } from 'node:test';
import { NEST_DB, sql } from './visitors.mjs';
import { NOTIFICATIONS, both, part, sameRows, visits } from './steps.mjs';

const PDF = '%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n';
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => (a.id ?? a) - (b.id ?? b));
// Laravel offers the people of every company.
const own = Object.groupBy(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')), ([, tenant]) => tenant);
const tidy = (who) => (body) => {
  const props = body?.props;
  if (!props) return;
  for (const project of props.projects?.data ?? []) { byId(project.tasks); byId(project.team_members); }
  byId(props.project_form?.team_member_ids); byId(props.project?.team_members); props.attachmentsAnalysis?.sort((a, b) => a.attachment_id - b.attachment_id);
  for (const [holder, key] of [[props.project_form, 'users'], [props, 'designUsers']]) if (holder?.[key]) holder[key] = holder[key].filter(({ id }) => own[who === 'other' ? 2 : 1].some(([key]) => +key === id));
};
const { enter, view, step } = visits({ tidy, other: [/\.file\.url: .*project-chat\/401\/[0-9a-f-]{36}\.(\w+)" <> .*\.\1"$/, /^\.file: ".*" <> ""$/, /notify_project_chat: false <> true/, /^\.body\.props\..*10240 كيلوبايت\." <> "يرجى إرفاق ملف صالح في file/] });
test('sign in', () => enter('director', 'pm', 'crew', 'blindpm', 'looker', 'lead1', 'tasker', 'super', 'other', 'worker'));
const on = (t, home) => (who, method, path, body, more = {}) => step(t, who, method, `/projects${path}`, body, { referer: home, look: home, ...more });

const project = { name: 'مشروع من الفورم', status: 'planning', start_date: '2027-01-05', end_date: '2027-06-01', client_id: 203, project_manager_id: 242, team_members: [241, 243], budget: { fees: 0, honorarium: 0 }, work_type: 'أ', city: 'القاهرة', site_address: 'شارع', currency: 'EGP', custom_fields: { cf_1: 'قيمة', cf_9: 'زيادة' } };
part('store', async (t) => {
  const go = on(t, '/projects?per_page=50');
  const next = (who, body, more) => go(who, 'POST', '', body, { ...more });
  for (const who of ['looker', 'crew', 'worker', 'tasker']) await next(who, project);
  const long = 'ن'.repeat(256);
  for (const body of [{}, { ...project, name: '', status: '', start_date: '' }, { ...project, budget: {} }, { ...project, budget: undefined }, { ...project, name: long, government_entity: long, city: long, work_type: 'ج', unit_type: long, unit_area: long, site_address: 'x'.repeat(2049), currency: 'EGPX' }, { ...project, client_id: 99999 },
    { ...project, project_manager_id: 7, team_members: [7, 99999] }, { ...project, team_members: 'x' }, { ...project, status: 'late' }, { ...project, start_date: 'x' }, { ...project, end_date: '2027-01-01' }, { ...project, end_date: 'x' }, { ...project, budget: { fees: -1, honorarium: -5 } }, { ...project, code: 'W-401' }, { ...project, code: ['x'] }, { ...project, custom_fields: { cf_1: long } },
    { ...project, renewal_reminder_date: 'x', renewal_note: 'x'.repeat(2001) }]) await next('director', body);
  await next('director', project); await view(t, 'director', '/projects/409'); await view(t, 'director', '/projects/409?edit=1');
  for (const body of [{ name: 'أقل ما يلزم', status: 'completed', start_date: '2027-01-05', budget: { honorarium: 0 } }, { ...project, name: 'بفاتورة', budget: { fees: 1000, honorarium: '2500.755', other: 5 } }, { ...project, name: 'بالدولار', currency: 'usd', budget: { fees: '', honorarium: 300 } }, { ...project, name: 'عملة تانية', currency: 'SAR', budget: { fees: 50, honorarium: 0 } },
    { ...project, name: 'عليه عقد', client_id: 201, budget: { honorarium: 900 } }, { ...project, name: 'بلا عميل', client_id: '', budget: { honorarium: 700 }, code: 'خاص-1', renewal_reminder_date: '2027-03-01', renewal_note: 'راجع' }, { ...project, name: 'أول مشروع للعميل', client_id: 206, project_manager_id: '', team_members: [], budget: { honorarium: 10 } }, { ...project, name: 'فارغات', description: '', city: '', custom_fields: {} }]) await next('director', body);
  for (const who of ['pm', 'blindpm', 'super', 'lead1', 'other']) await next(who, { ...project, name: `من ${who}`, client_id: '', project_manager_id: '', team_members: [], budget: who === 'blindpm' ? {} : { honorarium: 5 } });
  const flat = { name: 'بمرفقات', status: 'planning', start_date: '2027-01-05', client_id: 204, 'budget[honorarium]': '0', 'team_members[]': '243' };
  for (const files of [{ 'attachments[]': ['عقد.pdf', PDF] }, { 'attachments[]': [['a.pdf', PDF], ['b.png', PNG]] }, { 'attachments[]': ['a.exe', 'MZ\0\0'] }, { 'attachments[]': ['a.xlsm', PDF] }, { 'attachments[]': ['big.pdf', PDF + ' '.repeat(10_500_000)] }, { attachments: ['a.pdf', PDF] }]) await next('director', flat, { files });
  both("update fiscal_periods set status = 'Closed' where start_date <= '2027-01-01' and end_date >= '2027-01-01'");
  await next('director', { ...project, name: 'فترة مقفولة', budget: { honorarium: 80 } });
});

part('update', async (t) => {
  const go = on(t, '/projects/401');
  const body = { ...project, code: 'W-401', client_id: 201, status: 'in_progress' };
  const put = (who, id, given, more) => go(who, 'PUT', `/${id}`, given, more);
  for (const who of ['looker', 'crew', 'worker', 'other']) await put(who, 401, body);
  for (const given of [{}, { ...body, code: 'W-402' }, { ...body, status: 'cancelled' }, { ...body, budget: {} }, { ...body, name: 'x'.repeat(256), work_type: 'ج', end_date: '2026-01-01' }, { ...body, client_id: 218 * 1000 }]) await put('director', 401, given);
  for (const [who, id, given] of [['director', 401, body], ['director', 401, body], ['pm', 401, { ...body, name: 'عدله المدير', budget: { fees: 10, honorarium: 20 }, renewal_reminder_date: '2027-02-02' }], ['blindpm', 401, { ...body, name: 'من الأعمى', budget: { fees: 999, honorarium: 999 } }], ['director', 401, { ...body, client_id: 203, code: 'W-401B' }], ['director', 401, { ...body, client_id: '', team_members: [], project_manager_id: '' }],
    ['director', 402, { ...body, code: 'W-402', budget: { fees: 0, honorarium: 0 } }], ['director', 403, { ...body, code: 'W-403', budget: { honorarium: 0 }, custom_fields: undefined, work_type: undefined, city: undefined }], ['director', 403, { ...body, code: 'W-403', status: 'cancelled', cancel_reason: 'العميل رجع' }], ['director', 403, { ...body, code: 'W-403', status: 'cancelled' }], ['director', 405, { ...body, code: 'W-405', status: 'completed' }], ['director', 408, body], ['director', 99999, body]]) await put(who, id, given, { look: id === 401 ? '/projects/401' : id > 407 ? '/projects/401' : `/projects/${id}` });
  await go('director', 'PATCH', '/401', { ...body, name: 'بالباتش' });
  await go('director', 'PUT', '/401?edit=401&per_page=5&search=W&stay=1', { ...body, name: 'رجوع للقائمة' }); await go('director', 'PUT', '/401', { ...body, stay: true });
  // Laravel fails when the status of a project with fields of its own changes, so this one keeps its status.
  const flat = { _method: 'PUT', code: 'W-401', name: 'بمرفق', status: 'in_progress', start_date: '2027-01-05', 'budget[honorarium]': '0', 'team_members[]': '243', 'custom_fields[cf_1]': 'x' };
  for (const sent of [['عقد.pdf', PDF], ['a.exe', 'MZ\0\0']]) await go('director', 'POST', '/401', flat, { files: { 'attachments[]': sent } });
});

part('files', async (t) => {
  const go = on(t, '/projects/401');
  const add = (who, id, files, path = 'attachments', body = {}) => go(who, 'POST', `/${id}/${path}`, body, { files });
  for (const [who, id] of [['looker', 401], ['crew', 401], ['pm', 401], ['lead1', 401], ['director', 408], ['director', 99999]]) await add(who, id, { file: ['عقد جديد.pdf', PDF] });
  for (const sent of [['a.png', PNG], ['a.exe', 'MZ\0\0'], ['a.txt', 'نص'], ['big.pdf', PDF + ' '.repeat(10_500_000)], ['a.pdf', '']]) await add('director', 401, { file: sent });
  await go('director', 'POST', '/401/attachments', {});
  for (const type of ['design_2d', 'measurements']) await add('director', 401, { 'files[]': [[`${type}.pdf`, PDF], ['p.png', PNG]] }, `design/${type}/files`);
  for (const files of [{ 'files[]': ['a.exe', 'MZ\0\0'] }, { files: ['a.pdf', PDF] }, { 'files[]': Array.from({ length: 11 }, (_, i) => [`${i}.pdf`, PDF]) }]) await add('director', 401, files, 'design/design_2d/files');
  await go('director', 'POST', '/401/design/design_2d/files', {}); await add('looker', 401, { 'files[]': ['a.pdf', PDF] }, 'design/design_2d/files');
  for (const [who, project, id, how] of [['director', 401, 10001, 'view'], ['director', 401, 10001, 'download'], ['looker', 401, 10002, 'download'], ['crew', 401, 10002, 'view'], ['tasker', 401, 10001, 'view'], ['worker', 401, 10001, 'view'], ['other', 401, 10001, 'view'], ['director', 402, 10001, 'view'], ['director', 401, 406, 'view'], ['director', 401, 99999, 'download']]) await view(t, who, `/projects/${project}/attachments/${id}/${how}`, id > 10002 || id < 1000 || project === 402 || who === 'other' ? 'inertia' : 'html');
  for (const [who, project, id] of [['looker', 401, 10001], ['crew', 401, 10001], ['director', 402, 10001], ['director', 401, 406], ['director', 401, 10001], ['director', 401, 10001], ['pm', 401, 10002], ['director', 401, 401]]) await go(who, 'DELETE', `/${project}/attachments/${id}`);
});

part('chat', async (t) => {
  const go = (who, method, path, body, more) => step(t, who, method, `/projects/401/chat/${path}`, body, { referer: '/projects/401', look: '/roles', mode: 'json', ...more });
  const read = async (query = '', people = ['director', 'crew']) => { for (const who of people) await view(t, who, `/projects/401/chat/messages${query}`, 'json'); };
  await read('', ['director', 'pm', 'crew', 'blindpm', 'looker', 'lead1', 'tasker', 'super', 'other', 'worker']);
  for (const body of [{}, { type: 'x' }, { type: 'text' }, { type: 'text', body: '  ' }, { type: 'text', body: 'ن'.repeat(10_001) }, { type: 'location' }, { type: 'location', meta: { lat: 1 } }, { type: 'location', meta: { lat: 'x', lng: 1 } }, { type: 'location', meta: { lat: 30.05, lng: '31.2', label: 'هنا', more: 1 } }, { type: 'text', body: ' سلام للجميع ' }, { type: 'text', body: 'ط'.repeat(130) }, { type: 'image', body: 'بلا صورة' }, { type: 'text', body: 'مع', meta: {} }]) await go('director', 'POST', 'messages', body);
  both("update users set notify_project_chat = false where name = 'pm'");
  for (const who of ['crew', 'pm', 'looker', 'tasker', 'worker', 'other']) await go(who, 'POST', 'messages', { type: 'text', body: `من ${who}` });
  await read('', ['director', 'crew', 'pm']);
  const last = 10005;
  for (const query of ['?per_page=2', '?per_page=0', `?after_id=${last}`, `?before_id=${last}&per_page=2`, `?after_id=x&skip_typing=1`, `?delivered_up_to=${last}`]) await read(query);
  for (const [who, body] of [['crew', { last_read_message_id: last }], ['crew', { last_read_message_id: 2, last_delivered_message_id: last + 1 }], ['pm', { last_read_message_id: 99999, last_delivered_message_id: 99999 }], ['crew', { last_read_message_id: 'x' }], ['crew', { last_read_message_id: -1 }], ['crew', {}], ['looker', { last_read_message_id: last }]]) await go(who, 'POST', 'state', body);
  await read();
  await go('crew', 'POST', 'typing', {}); await read('', ['director', 'crew']);
  const send = (who, body, sent) => go(who, 'POST', 'upload', body, { files: { file: sent } });
  for (const [body, sent] of [[{ type: 'image', caption: ' شوف ' }, ['a.png', PNG]], [{ type: 'image' }, ['a.pdf', PDF]], [{ type: 'file' }, ['عقد.PDF', PDF]], [{ type: 'file' }, ['a.txt', 'نص']], [{ type: 'x' }, ['a.png', PNG]], [{ type: 'video' }, ['a.exe', 'MZ\0\0']]]) await send('crew', body, sent);
  await go('crew', 'POST', 'upload', { type: 'image' });
  await read();
  for (const [who, id, body] of [['director', 10002, { body: ' معدلة ' }], ['director', 10001, { body: 'x' }], ['crew', 10002, { body: 'x' }], ['director', 10002, {}], ['director', 99999, { body: 'x' }]]) await go(who, 'PATCH', `messages/${id}`, body);
  for (const [who, id] of [['crew', 10002], ['director', 10002], ['director', 10002], ['crew', 10012], ['director', 99999]]) await go(who, 'DELETE', `messages/${id}`);
  await read();
});

const name = (column) => `regexp_replace(${column},'[0-9]+_[A-Za-z0-9]{10}|[0-9a-f]{8}-[0-9a-f-]{27}','N')`;
sameRows({
  projects: "select id,name,code,description,government_entity,city,work_type,unit_type,unit_area,site_address,client_id,status,progress,start_date,end_date,round((budget::jsonb->>'fees')::numeric,3),round((budget::jsonb->>'honorarium')::numeric,3),round((budget::jsonb->>'total')::numeric,3),currency,project_manager_id,branch_id,created_by,tenant_id,renewal_reminder_date,renewal_note,renewal_reminded_at is null,custom_fields::jsonb from projects",
  teams: 'select project_id,user_id,role from project_user', centers: 'select id,project_id,code,name,branch_id,tenant_id from cost_centers', files: `select id,project_id,design_type,${name('filename')},original_filename,${name('file_path')},disk,file_size,mime_type,uploaded_by,tenant_id from project_attachments`,
  invoices: "select id,invoice_number,client_id,client_name,client_email,client_phone,client_address,project_id,items::jsonb,currency,exchange_rate,status,invoice_date,due_date,subtotal,tax_rate,tax_amount,total,description,created_by,fiscal_period_id,to_char(sent_at,'YYYY-MM-DD'),tenant_id from invoices",
  entries: 'select id,entry_date,description,reference_type,reference_id,total_debit,status,branch_id,fiscal_period_id from journal_entries', lines: 'select journal_entry_id,account_id,debit_amount,credit_amount,cost_center_id,branch_id from journal_entry_lines',
  'client log': 'select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where id > 9000', messages: `select id,project_id,user_id,type,body,meta::jsonb,${name('file_path')},original_filename,mime_type,file_size,edited_at is null,deleted_at is null,tenant_id from project_chat_messages`,
  states: 'select project_id,user_id,last_read_message_id,last_delivered_message_id,tenant_id from project_chat_participant_states', counters: "select to_jsonb(c) - '{id,created_at,updated_at}'::text[] from tenant_work_counters c", news: 'select tenant_id,type,entity_id,client_id,payload::jsonb from dashboard_event_feed',
  audit: "select model_type,model_id,action,old_values::jsonb,new_values::jsonb,description from audit_logs where model_type is distinct from 'web_request' and not (model_type like '%JournalEntry' and action = 'updated')", notifications: NOTIFICATIONS,
});
