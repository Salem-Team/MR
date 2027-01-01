// Clients, employees and whole projects read from files: the same file sent to both, then the rows both wrote.
import { test } from 'node:test';
import { bad, book, BROKEN, sender, times } from './files.mjs';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

const PART = process.env.ONLY;
const [CLIENTS, EMPLOYEES, PROJECTS] = ['clients', 'employees', 'projects'].map((name) => !PART || PART === name);
const { enter, view, step } = visits({ other: [/^\.cache: /, /file\.1: "صيغة ملف file غير مدعومة\." <> undefined$/, /^\.body\.rtl: true <> null$/, /^\.body\.sheets\..*: undefined <> \[(null,?)+\]$/, /file(\.0)?: "صيغة ملف file غير مدعومة\." <> "يرجى إرفاق ملف صالح في file\."$/], tidy: () => (body) => {
  // In no order of its own, with other companies' people.
  if (body?.props?.sales_users) body.props.sales_users = body.props.sales_users.filter(({ name }) => !['foreigner', 'other'].includes(name)).sort((a, b) => a.id - b.id);
  for (const project of body?.props?.projects?.data ?? []) { project.tasks?.sort((a, b) => a.id - b.id); project.team_members?.sort((a, b) => a.id - b.id); }
  for (const user of body?.props?.users ?? []) user.roles?.sort((a, b) => a.id - b.id);
  for (const row of body?.props?.departments?.data ?? []) if (row.id > 104) delete row.code;
} });
test('sign in', async () => { await enter('super', 'worker', ...(EMPLOYEES ? ['hrboss', 'hrdesk', 'branchboss', 'rolesviewer'] : []), ...(CLIENTS ? ['crmboss', 'salesa', 'moda', 'crmbranch', 'clientsonly', 'leadsonly', 'foreigner', 'accounts'] : []), ...(PROJECTS ? ['director', 'pm', 'blindpm', 'looker', 'tasker', 'lead1', 'other'] : [])); });

part('clients', async (t) => {
  for (const who of ['super', 'crmboss', 'salesa', 'moda', 'crmbranch', 'clientsonly', 'leadsonly', 'accounts', 'worker']) await view(t, who, '/leads/import/template', 'html');
  const send = sender(step, ['clients', 'client_activities', 'crm_options', 'deals']);
  const HEAD = ['اسم العميل', 'رقم التليفون', 'نوع الوحدة', 'مكان الوحدة', 'حالة الوحدة', 'مساحة الوحدة', 'المصدر', 'الملاحظات', 'البريد الإلكتروني', 'اسم الشركة', 'العنوان', 'الرقم الضريبي', 'الحالة (active/inactive)', 'whatsapp', 'facebook', 'instagram'];
  const row = (name, phone, over = {}) => HEAD.map((head) => ({ 'اسم العميل': name, 'رقم التليفون': phone, ...over })[head] ?? '');
  const files = [
    ['سليم', [row('محمد', '01011111111', { المصدر: 'انستجرام', الملاحظات: 'يريد معاينة', 'نوع الوحدة': 'شقة', facebook: 'facebook.com/a', instagram: 'https://instagram.com/b', whatsapp: '+20 101', 'البريد الإلكتروني': 'Mail@X.test' }), row('برقم', 1022222222, { المصدر: 'مصدر جديد', 'الحالة (active/inactive)': 'Inactive' }), row('دولي', '+966501234567'), row('دولي ٢', '00966501234568'), row('عربي', '٠١٠٣٣٣٣٣٣٣٣'), row('مصري', 201044444444), row('بلا رقم', ''), row('محمد تاني', '010 1111-1111', { 'اسم الشركة': 'شركة', الملاحظات: 'ملاحظة تانية' })]],
    ['نفس الملف', [row('محمد', '01011111111', { الملاحظات: 'يريد معاينة', المصدر: 'مصدر جديد' }), row('محمد', '01011111111', { الملاحظات: 'ملاحظة تانية' })]],
    ['نص', [row('من نص', '01055555555', { الملاحظات: 'سطر, بفاصلة' }), row('رقم نص', '1066666666')], 'csv'], ['قديم', [row('قديم', '01077777777')], 'xls'],
    ['موجودين', [row('اسم تاني', '01000000201', { الملاحظات: 'جديدة', 'اسم الشركة': 'شركة', المصدر: 'واتساب' }), row('', '01000000202', { 'البريد الإلكتروني': 'new202@x.test' }), row('بالبريد', '', { 'البريد الإلكتروني': 'c203@x.test', العنوان: 'شارع' }), row('مكرر', '01000000299', { 'الرقم الضريبي': 77 }), row('بنفس البيانات', '01000000204'), row('خسارة', '01000000212', { الملاحظات: 'رجع' }), row('كود غريب', '', { 'البريد الإلكتروني': 'f@x.test' }), row('محذوف', '', { 'البريد الإلكتروني': 'del@x.test' })]],
    ['أخطاء', [row('قصير', '123'), row('كلام', 'مفيش'), row('', '01088888888'), row('x'.repeat(256), '01088888881'), row('غلط', '01088888882', { 'البريد الإلكتروني': 'مش بريد', whatsapp: 'abc', facebook: 'twitter.com/a', instagram: 'instagram com', 'الحالة (active/inactive)': 'pending' }), row('طويل', '01088888883', { الملاحظات: 'م'.repeat(5001), المصدر: 'م'.repeat(51), 'الرقم الضريبي': '1'.repeat(51) }), row('نقط', '...', { الملاحظات: '. . …' }), row('سليم وسطهم', '01088888884')]],
    ['عناوين بأشكال', book({ 'ورقة ١': [['عملاء شهر ديسمبر'], [], ['م', ' الإسم ', 'رقم  الهاتف*', 'نتيجة المكالمة', 'اسم المنصة'], [1, 'اليوم 5/12/2026'], [2, 'أول', '01090000001', 'كلمناه', 'فيس بوك'], ['', '', 'يوم ٦/١٢/٢٠٢٦'], [3, 'تاني', '01090000002', '....'], ['م', 'الاسم', 'الهاتف'], [4, 'يوم 31/2/2026', '01090000003'], ['', '', ''], [5, 'ت', 0], ['يوم 7/12/2026', 'تالت', '01090000004']], 'بلا عناوين': [['x', 'y'], [1, 2]], فاضية: [], 'تعليمات الاستيراد': [['الحقل', 'الوصف']], 'ورقة ٢': [['يوم 1/11/2026'], ['name', 'phone', 'notes', 'email', 'status'], ['English', '01090000005', true, 'e@x.test', 'ACTIVE'], ['رقم', '01090000006', 12.5, '', 'active']] })],
    ['معادلة', book({ أ: [['الاسم', 'الهاتف'], ['=1+1', '01090000007']] })],
  ];
  await send(t, 'super', '/leads/import', HEAD, [...bad(16), ...files], { look: '/leads?per_page=50' });
  for (const [i, who] of ['crmboss', 'salesa', 'moda', 'crmbranch', 'clientsonly', 'leadsonly', 'worker'].entries()) {
    await send(t, who, '/leads/import', HEAD, [['عادي', [row(`من ${who}`, `0102000000${i}`, { الملاحظات: 'x' }), row('موجود', '01000000201', { العنوان: `شارع ${who}` }), row('موجود ٢', '01000000203', { 'الرقم الضريبي': i + 1 })]]], { look: '/leads?per_page=50' });
  }
  both('update crm_auto_assignments set enabled = true; update lead_statuses set is_default = (id = 3) where tenant_id = 1');
  await send(t, 'super', '/leads/import', HEAD, [['بعد الضبط', times(3, (i) => row(`دور ${i + 1}`, `0103000000${i}`))]], { look: '/leads?per_page=50' });
  await step(t, 'super', 'POST', '/leads/import', {}, { look: '/roles' });
});

part('employees', async (t) => {
  for (const who of ['super', 'hrboss', 'hrdesk', 'branchboss', 'rolesviewer', 'worker']) await view(t, who, '/hr/employees/import/template', 'html');
  const send = sender(step, ['users', 'departments', 'designations', 'roles', 'user_role']);
  const HEAD = ['الاسم الأول *', 'اسم العائلة *', 'البريد الإلكتروني *', 'الهاتف *', 'كود الموظف', 'القسم', 'المسمى الوظيفي', 'تاريخ التعيين (Y-m-d)', 'النوع (male/female) *', 'تاريخ الميلاد (Y-m-d) *', 'العنوان', 'الراتب الأساسي', 'كلمة المرور', 'الحالة (active/inactive/on_leave/terminated)', 'الحالة الاجتماعية (single/married/divorced/widowed) *', 'سنوات الخبرة *'];
  const base = (mail) => ({ first: 'أحمد', last: 'علي', mail, phone: '01012345678', code: '', department: '', title: '', joined: '2026-12-01', gender: 'male', born: '1990-05-20', address: '', salary: '', password: '', status: '', marital: 'single', years: 3 });
  const row = (mail, over = {}) => Object.values({ ...base(mail), ...over });
  const look = '/hr/departments';
  const errors = [{ first: '' }, { last: 'x'.repeat(256) }, { mail: 'مش بريد' }, { phone: '1'.repeat(21) }, { gender: 'ذكر', marital: 'x', years: -1 }, { years: 61 }, { years: 2.5 }, { years: 'كلام', salary: 'كلام' }, { born: '2030-01-01' }, { born: '20/20/1990' }, { born: '' }, { joined: 'x', status: 'suspended', password: 'قصير', salary: -5 }, { code: 'c'.repeat(51), department: 'd'.repeat(256), title: 't'.repeat(256) }, { phone: '', gender: '', marital: '', years: '' }];
  const files = [
    ['سليم', [row('im1@x.test', { code: 'X-1', department: 'قسم جديد', title: 'مسمى جديد', salary: '5000.5', password: 'Secret123', status: 'on_leave', address: 'القاهرة' }), row('IM2@X.test', { department: 'قسم جديد', title: 'مسمى جديد', joined: 46357, born: '20/5/1991', phone: 1012345678, years: '0' }), row('im3@x.test', { joined: '', born: '5-6-1992', marital: 'widowed', gender: 'female' })]],
    ['تاني مرة', [row('im1@x.test'), row('im4@x.test', { code: 'X-1' }), row('super@parity.test'), row('im5@x.test', { first: 0 })]],
    ['أخطاء', errors.map((over, i) => row(`bad${i}@x.test`, over))], ['خمسة', errors.slice(0, 5).map((over, i) => row(`bad${i}@x.test`, over))], ['واحد', [row('bad@x.test', errors[9]), row('im6@x.test')]], ['قديم', [row('im7@x.test')], 'xls'],
    ['كتير', times(501, (i) => row(`many${i}@x.test`))], ['ناقص أعمدة', book({ أ: [['first_name', 'last_name', 'email', 'phone'], ['a', 'b', 'c@x.test', 1]] })], ['بأسماء الأعمدة', book({ أ: [['first_name', 'last_name', 'email', 'phone', 'gender', 'marital_status', 'experience_years', 'date_of_birth'], ['a', 'b', 'im8@x.test', '010', 'male', 'single', 1, '1990-01-01']] })],
  ];
  // Laravel takes no CSV file with Arabic words, and shows an error page for a file it cannot read.
  await send(t, 'super', '/hr/employees/import', HEAD, [...BROKEN.slice(1), ['نص عربي', [row('csv@x.test')], 'csv'], ...files], { look });
  const [boss] = ['hrboss'];
  for (const who of ['hrboss', 'hrdesk', 'branchboss', 'rolesviewer', 'worker']) await send(t, who, '/hr/employees/import', HEAD, [['عادي', [row(`${who}-1@x.test`, { salary: 900, department: `قسم ${who}`, title: 'مسمى جديد' }), row(`${who}-2@x.test`, { title: 'مدير النظام' })]]], { look: who === boss ? look : '/roles' });
  await step(t, 'super', 'POST', '/hr/employees/import', {}, { look: '/roles' });
});

part('projects', async (t) => {
  for (const who of ['super', 'director', 'pm', 'blindpm', 'looker', 'worker', 'other']) await view(t, who, '/projects/import-template', 'html');
  const TABLES = ['projects', 'tasks', 'expenses', 'cost_centers', 'project_user', 'journal_entries', 'journal_entry_lines'];
  const send = sender(step, TABLES);
  const H = [['اسم المشروع', 'العميل', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء', 'الميزانية', 'مدير المشروع', 'المدينة'], ['اسم المشروع', 'المهمة', 'المسؤول', 'الأولوية', 'الحالة', 'تاريخ البدء', 'تاريخ الاستحقاق'], ['اسم المشروع', 'الفئة', 'الوصف', 'المبلغ', 'التاريخ', 'الحالة']];
  const file = (projects, tasks = [], expenses = [], kind) => book({ المشاريع: [H[0], ...projects], المهام: [H[1], ...tasks], المصروفات: [H[2], ...expenses] }, kind);
  const project = (name, over = {}) => Object.values({ name, client: '', status: 'قيد التنفيذ', start: '2026-12-01', end: '2027-03-01', budget: '', manager: '', city: '', ...over });
  const task = (on, name, over = {}) => Object.values({ on, name, person: '', priority: 'عالية', status: 'جديدة', start: '', due: '', ...over });
  const spent = (on, over = {}) => Object.values({ on, kind: 'خامات', words: 'دفعة', amount: 1500, day: '2026-12-20', status: 'معلق', ...over });
  const look = '/projects?per_page=50&sort_by=code&sort_direction=asc';
  await send(t, 'super', '/projects/import', H[0], [
    ...BROKEN.slice(0, 3), ['فاضي', file([])], ['أعمدة', book({ المشاريع: [['x']] })], ['شيت واحد', book({ المشاريع: [H[0], project('س')] })], ['كتير', file(times(501, (i) => project(`ك ${i}`)))], ['نص', 'a,b\n', 'csv'],
    ['سليم', file([project('مستورد أ', { client: 'شركة ب', budget: 250000, manager: 'pm', city: 'القاهرة' }), project('مستورد ب', { status: 'مكتمل', start: 46357, end: '' }), project('مستورد ج', { client: 'عميل معاينة', status: 'تخطيط', budget: 0.5 }), ['', null, '  ']],
      [task('مستورد أ', 'رفع المقاسات', { person: 'pm', status: 'مكتملة', start: '2026-12-01', due: '2026-12-05' }), task('مستورد أ', 'توريد', { person: 'crew', status: 'قيد التنفيذ', priority: 'متوسطة', due: 46390 }), task('مستورد ب', 'ناقصة', { priority: 'عاجلة', status: 'مراجعة' }), task('مستورد ب', 'ملغية', { status: 'ملغاة', priority: 'منخفضة' })],
      [spent('مستورد أ', { status: 'معتمد' }), spent('مستورد أ', { amount: '1200.555', words: 'تانية', day: 46377 }), spent('مستورد ج', { amount: 0 })])],
    ['قديم', file([project('مستورد قديم')], [], [], 'xls'), 'xls'], ['مكرر', file([project('مستورد أ'), project('جديد'), project('جديد')])],
    ['أخطاء', file([project(''), project('ن'.repeat(256)), project('1', { status: 'x' }), project('2', { start: '' }), project('3', { start: 'كلام', end: '2026-11-01' }), project('4', { end: '2026-11-01' }), project('5', { budget: -1 }), project('6', { budget: 'كلام' }), project('7', { client: 'مفيش' }), project('8', { client: 'شركة أ' }), project('9', { manager: 'مفيش' }), project('10', { city: 7 }), project(11), project('12')],
      [task('12', ''), task('مفيش', 'x'), task('12', 'x', { priority: '' }), task('12', 'x', { status: 'x' }), task('12', 'x', { start: '2026-12-02', due: '2026-12-01' }), task('12', 'x', { person: 'مفيش' })], [spent('12', { kind: '' }), spent('12', { amount: 'x' }), spent('12', { amount: -5 }), spent('12', { day: '' }), spent('12', { status: 'x' }), spent('3')])],
    ['فترة مقفولة', file([project('مقفول')], [], [spent('مقفول', { status: 'معتمد', day: '2026-01-20' })])], ['تاريخ بعيد', file([project('بعيد')], [], [spent('بعيد', { status: 'معلق', day: '2019-01-20' })])],
  ], { look });
  for (const who of ['director', 'pm', 'blindpm', 'looker', 'tasker', 'lead1', 'worker', 'other']) {
    await send(t, who, '/projects/import', H[0], [['مشروع', file([project(`من ${who}`, { client: 'شركة ب' })])], ['ميزانية', file([project(`ميزانية ${who}`, { budget: 5 })])], ['مهام', file([project(`مهام ${who}`)], [task(`مهام ${who}`, 'x')])], ['مصروف', file([project(`مصروف ${who}`)], [], [spent(`مصروف ${who}`)])], // Laravel gives two companies the same expense number and fails.
      ['معتمد', file([project(`معتمد ${who}`)], [], [spent(`معتمد ${who}`, { status: 'معتمد' })])]].filter(([name]) => who !== 'other' || name !== 'مصروف'), { look: ['director', 'pm'].includes(who) ? look : '/roles' });
  }
});

const day = (column) => `to_char(${column},'YYYY-MM-DD')`;
sameRows({
  clients: `select id,name,phone,email,company,address,unit_type,unit_location,unit_finishing,unit_area,source,tax_number,status,whatsapp,facebook,instagram,notes,branch_id,lead_status_id,assigned_to,sort_order,tenant_id,${day('created_at')} from clients`,
  'client log': `select id,client_id,user_id,action,description,old_value,new_value,subject_type,subject_id,${day('created_at')} from client_activities`, options: 'select type,name,sort_order,is_active,tenant_id from crm_options', stages: 'select client_id,stage,user_id from client_assignments',
  users: "select id,name,first_name,last_name,email,phone,department_id,designation_id,branch_id,tenant_id,joining_date,date_of_birth,gender,marital_status,experience_years,address,salary,status,role,permissions::jsonb,(employee_code ~ '^EMP[0-9]{4}$' or id < 300),password like '$2y$12$%',portal_password_recoverable is null,must_change_password from users",
  departments: "select id,name,left(code,4),is_active,tenant_id from departments", titles: 'select id,name,level,is_active,role_id,employee_count,tenant_id from designations', roles: 'select id,name,slug,is_system,is_active from roles', 'user roles': 'select user_id,role_id,assigned_by from user_role', 'role permissions': 'select role_id,permission_id from role_permission',
  projects: 'select id,name,code,client_id,status,progress,start_date,end_date,budget::jsonb,currency,city,project_manager_id,branch_id,created_by,tenant_id from projects', teams: 'select project_id,user_id,role from project_user', centers: 'select id,project_id,code,name,branch_id,tenant_id from cost_centers',
  tasks: 'select id,name,project_id,assigned_to,priority,status,progress,start_date,due_date,completed_at is null,created_by,tenant_id from tasks', 'task log': 'select task_id,user_id,action,description from task_activities',
  expenses: 'select id,expense_number,category,description,amount,currency,exchange_rate,expense_date,status,payment_method,project_id,cost_center_id,fiscal_period_id,account_id,created_by,approved_by,approved_at is null,tenant_id from expenses', entries: 'select id,entry_date,description,reference_type,reference_id,total_debit,status,branch_id,fiscal_period_id from journal_entries', lines: 'select journal_entry_id,account_id,debit_amount,credit_amount,cost_center_id,branch_id from journal_entry_lines',
  counters: "select to_jsonb(c) - '{id,created_at,updated_at}'::text[] from tenant_work_counters c", news: 'select tenant_id,type,entity_id,client_id,payload::jsonb from dashboard_event_feed', audit: "select model_type,model_id,action,old_values::jsonb,new_values::jsonb,description from audit_logs where model_type is distinct from 'web_request' and not (model_type like '%JournalEntry' and action = 'updated')", notifications: NOTIFICATIONS,
});
