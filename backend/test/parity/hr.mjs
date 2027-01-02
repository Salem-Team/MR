// Branches, departments, employees, their pay preview and statement: the same requests on Laravel and NestJS, then the rows they wrote.
// Same setup as web.mjs, on a database that also has seed-hr.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { idOf, LARAVEL_DB, LIVE_URL, NEST_DB, pair, same, signIn, sql, Visitor } from './visitors.mjs';

const both = (text) => { for (const db of [LARAVEL_DB, NEST_DB]) sql(db, text); };
/** Columns Laravel sends though no screen reads them, personal ones included. NestJS leaves them out on purpose. */
const OMITTED = new Set();
const HIDDEN = [
  /^\.body\.props\.employees\.data\.\d+\.\w+$/, /^\.body\.props\.employee\.\w+$/, /^\.body\.props\.employee\.(leaves|attendances|salaries|roles|department|designation)\..+$/, /^\.body\.props\.branch\.\w+$/, /^\.body\.props\.branch\.manager\.\w+$/,
  /^\.body\.props\.branches\.data\.\d+\.\w+(\.\w+)?$/, /^\.body\.props\.employees\.data\.\d+\.(department|designation|branch)\.\w+$/, /^\.body\.props\.department\.\w+$/, /^\.body\.props\.payrollPreview\.breakdown(_details)?$/,
];
// Codes and notification ids are random.
const RANDOM = /employee_code: "EMP\d{4}" <> "EMP\d{4}"$|^\.body\.props\.notifications\.notifications\.\d+\.id: /;
// The edit form gets a date it can send back. Laravel's own text is refused when saved.
const EDIT_DATE = /^\.body\.props\.employee\.joining_date: "\d{4}-\d{2}-\d{2}" <> /;
const allow = (found) => found.filter((line) => {
  if (RANDOM.test(line) || EDIT_DATE.test(line)) return false;
  const [, path, nest] = /^(\S+): (.*?) <> /.exec(line);
  if (nest !== 'undefined' || !HIDDEN.some((p) => p.test(path))) return true;
  OMITTED.add(path.replace(/\.\d+/g, '.N').replace('.body.props.', ''));
  return false;
});
// The other company's people: Laravel lists them, NestJS does not. They are out of the way here and tested at the end.
both("update users set role='partner' where name='other'");

const people = {};
test('sign in', async () => { for (const who of ['super', 'admin', 'hrboss', 'hrdesk', 'hrsettings', 'branchboss', 'monthly', 'daily', 'worker']) people[who] = await signIn(who); });
const view = (t, who, path, mode = 'inertia') => t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow }));

test('screens', async (t) => {
  const lists = ['/branches', '/branches?is_active=1&page=2&per_page=1&search=a', '/branches/create', '/branches/1', '/branches/2', '/branches/1/edit', '/branches/999999', '/branches/3',
    '/hr/departments', '/hr/departments?page=2&per_page=2&search=dep-10', '/hr/departments?is_active=0', '/hr/departments/create', '/hr/departments/101', '/hr/departments/101/edit', '/hr/departments/104', '/hr/departments/999999',
    '/hr/employees', '/hr/employees?page=2&per_page=5', '/hr/employees?branch_id=1&department_id=101&search=EMP-B&status=active', '/hr/employees?search=nobody', '/hr/employees/create', '/hr/employees/create?applicant=101', '/hr/employees/create?applicant=102', '/hr/employees/create?applicant=x', '/hr/employees/999999', '/hr/employees/7'];
  const files = [1, 2, 6, 9, 11, 16, 101, 104, 111, 112, 113, 114, 115].flatMap((id) => [`/hr/employees/${id}`, `/hr/employees/${id}/edit`, `/hr/employees/${id}/statement`]);
  const ranges = ['?from=2026-11', '?to=2026-11', '?from=2026-10&to=2026-11', '?from=x', '?from=2026-13&to=1'].map((q) => `/hr/employees/111/statement${q}`);
  for (const who of Object.keys(people)) for (const path of [...lists, ...files, ...ranges]) {
    // Whoever may not open a screen is told so before the record is looked for.
    if ((/999999|\/branches\/3$|departments\/104|employees\/7$/.test(path) && !['super', 'admin'].includes(who))) continue;
    await view(t, who, path);
  }
  for (const path of ['/branches', '/hr/departments/101', '/hr/employees/111', '/hr/employees/111/edit', '/hr/employees/111/statement']) for (const mode of ['html', 'json']) {
    await view(t, 'super', path, mode);
    // Laravel answers an empty refusal here; NestJS uses the usual "not allowed" words and screen.
    if (!path.endsWith('statement')) await view(t, 'worker', path, mode);
  }
});

const step = async (t, who, method, path, body, { referer, look } = {}) => {
  await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 120) ?? ''} as ${who}`, async () => {
    const headers = (v) => ({ Referer: `${v.base}${referer ?? '/hr/employees'}` });
    const answer = await same(people[who], method, path, { body, headers, allow });
    // Laravel sorts by the second a row was made, so rows of one second come in any order.
    if (method === 'POST' && body) await new Promise((done) => setTimeout(done, answer.status < 400 ? 1000 - (Date.now() % 1000) : 0));
    // The screen after it shows the message or the wrong fields.
    await same(people[who], 'GET', look ?? '/hr/departments', { allow });
  });
};

test('branches and departments', async (t) => {
  const branch = { name: 'فرع جديد', code: 'NB-1', address: null, phone: '010', email: 'b@x.test', manager_id: 101, is_active: true, notes: 'n' };
  const look = { look: '/branches' };
  for (const body of [{}, { ...branch, name: 'a'.repeat(300), email: 'x' }, { ...branch, manager_id: 999999 }, branch, branch]) await step(t, 'super', 'POST', '/branches', body, look);
  const id = idOf('branches', "code='NB-1'");
  await step(t, 'super', 'PUT', `/branches/${id}`, { ...branch, name: 'اسم آخر', is_active: false }, look);
  await step(t, 'branchboss', 'PUT', `/branches/${id}`, branch, look); await step(t, 'branchboss', 'PUT', '/branches/1', { ...branch, code: 'B-ONE' }, look);
  await step(t, 'branchboss', 'POST', '/branches', { ...branch, code: 'NB-2' }, look); await step(t, 'branchboss', 'DELETE', '/branches/1', undefined, look);
  await step(t, 'super', 'DELETE', '/branches/1', undefined, look); await step(t, 'hrdesk', 'DELETE', `/branches/${id}`, undefined, look); await step(t, 'super', 'DELETE', `/branches/${id}`, undefined, look);

  const department = { name: 'قسم', description: null, color: '#111111', icon: 'tabler-x', is_active: true };
  for (const body of [{}, { ...department, color: '#11111111', is_active: 'x' }, department, { name: 'بلا لون' }]) await step(t, 'hrboss', 'POST', '/hr/departments', body);
  const made = idOf('departments', "name='قسم'");
  await step(t, 'hrboss', 'PUT', `/hr/departments/${made}`, { name: 'قسم معدل', is_active: false }); await step(t, 'worker', 'PUT', `/hr/departments/${made}`, department);
  const referer = '/hr/settings?tab=departments';
  await step(t, 'hrsettings', 'POST', '/hr/departments', { name: 'من الإعدادات' }, { referer }); await step(t, 'hrsettings', 'PUT', `/hr/departments/${made}`, { name: 'من الإعدادات ٢' }, { referer });
  await step(t, 'hrsettings', 'DELETE', `/hr/departments/${made}`, undefined, { referer }); await step(t, 'hrboss', 'DELETE', `/hr/departments/${made}`, undefined, { referer });
  await step(t, 'hrboss', 'DELETE', `/hr/departments/${made}`);
});

test('employees', async (t) => {
  const look = { look: '/hr/employees' };
  const person = {
    name: 'جديد', email: 'New.One@Parity.test', password: 'secret-123', role: 'employee', status: 'active', phone: '01012345678', date_of_birth: '1992-03-04', experience_years: 5, marital_status: 'single', gender: 'female', department_id: 101, designation_id: null, branch_id: 1,
    manager_id: 111, joining_date: '2026-12-01T00:00:00.000Z', employment_type: 'full-time', pay_type: 'monthly', salary: 4321.5, address: 'x', permissions: ['calendar.view'], payroll_mode: 'custom', payroll_schema_id: 101,
    payroll_custom_json: { bonus_default: '10', late_deduction_value: '', incentive_items: [{ label: ' أ ', amount: '5' }, { label: '', amount: 3 }] }, shift_id: 101, shift_effective_from: '2026-12-05', work_site_id: 101, extra_work_site_ids: [101, 102], default_cost_center_id: 101, project_cost_basis: 'days',
    social_insured: true, social_insurance_number: '9', social_insurable_wage: 4000, social_insurance_start_date: '2026-01-01', medical_insured: false,
  };
  const wrong = [{}, { ...person, email: 'x', password: 'short', role: 'nope', status: 'z' }, { ...person, email: 'worker@parity.test', phone: '1'.repeat(21), date_of_birth: '2030-01-01', experience_years: 61, gender: 'x', marital_status: 1 },
    { ...person, date_of_birth: '4/3/1992', experience_years: 'x', salary: -1, joining_date: 'x', employment_type: 'z' }, { ...person, pay_type: 'daily', salary: null }, { ...person, pay_type: 'hourly', salary: 0 }, { ...person, pay_type: null, project_cost_basis: null },
    { ...person, department_id: 999, designation_id: 999, branch_id: 999, manager_id: 999, work_site_id: 999, default_cost_center_id: 999, payroll_schema_id: 999, shift_id: 999 }, { ...person, social_insurable_wage: null, medical_insured: true }, { ...person, social_insurable_wage: 100, medical_plan_id: 999 },
    { ...person, extra_work_site_ids: [102, 102, 999], permissions: ['nope', 'calendar.view', 'x'] }, { ...person, permissions: 'x', payroll_custom_json: 'x', extra_work_site_ids: 'x' }, { ...person, shift_id: null }, { ...person, shift_effective_from: null }, { ...person, name: 5, address: 5 }, { ...person, role: 'client', emergency_contact_name: 'a'.repeat(256) }];
  for (const body of wrong) { await step(t, 'hrboss', 'POST', '/hr/employees', body, look); await step(t, 'hrboss', 'PUT', '/hr/employees/113', body, look); }
  await step(t, 'hrdesk', 'POST', '/hr/employees', wrong[8], look); await step(t, 'worker', 'POST', '/hr/employees', person, look);
  for (const body of [{ ...person, role: 'admin' }, { ...person, role: 'superadmin' }, { ...person, permissions: ['settings.roles.manage'] }, { ...person, designation_id: 6 }]) await step(t, 'hrboss', 'POST', '/hr/employees', body, look);
  const make = [['super', { ...person }], ['super', { ...person, designation_id: 2, role: 'employee', permissions: [], shift_effective_from: '2026-12-15' }], ['super', { ...person, designation_id: undefined, role: 'accountant', permissions: null }], ['super', { ...person, role: 'site_engineer', extra_work_site_ids: [103] }], ['super', { ...person, designation_id: 3, role: 'admin' }],
    ['hrdesk', { ...person, permissions: null }], ['hrboss', { ...person, permissions: [], pay_type: 'daily', salary: '250', payroll_mode: 'schema' }]];
  for (const [i, [who, body]] of make.entries()) await step(t, who, 'POST', '/hr/employees', { ...body, email: `Made${i}@Parity.test`, name: `made${i}` }, look);
  const ids = make.map((_, i) => idOf('users', `name='made${i}'`));
  await t.test('the new password opens both systems', async () => {
    const live = new Visitor(LIVE_URL); await live.send('GET', '/login');
    assert.match((await live.send('POST', '/login', { body: { email: 'made0@parity.test', password: 'secret-123' } })).location, /BASE\/(dashboard|hr)/);
    const v = pair(); await same(v, 'GET', '/login'); await same(v, 'POST', '/login', { body: { email: 'made0@parity.test', password: 'secret-123' } });
  });
  for (const id of ids) for (const path of [`/hr/employees/${id}`, `/hr/employees/${id}/edit`]) await view(t, 'super', path);

  const edit = { ...person, password: null, name: 'monthly', email: 'monthly@parity.test' };
  for (const [who, id, body] of [
    ['super', 111, { ...edit, manager_id: 111 }], ['super', 111, { ...edit, manager_id: 112 }], ['super', 111, { ...edit, manager_id: 104, designation_id: 1, role: 'owner_secretary' }], ['super', 111, { ...edit, manager_id: 104, designation_id: 3, role: 'owner_secretary' }],
    ['super', 111, { ...edit, manager_id: 104, designation_id: 3, role: 'accountant' }], ['super', 111, { ...edit, manager_id: 104, designation_id: null, role: 'employee', status: 'suspended', shift_effective_from: '2026-12-20', shift_id: 102 }],
    ['super', 111, { ...edit, manager_id: 104, status: 'active', shift_effective_from: '2026-12-20', shift_id: 102 }], ['super', 111, { ...edit, manager_id: 104, shift_effective_from: '2026-12-20', shift_id: 101, payroll_mode: 'schema', payroll_custom_json: null, extra_work_site_ids: [] }],
    ['hrdesk', 113, { ...edit, email: 'hourly@parity.test', name: 'hourly', pay_type: 'monthly', salary: 99999 }], ['hrboss', 113, { ...edit, email: 'hourly@parity.test', name: 'hourly', pay_type: 'hourly', salary: '55.25', password: 'another-123' }],
    ['branchboss', 114, { ...edit, email: 'custom@parity.test', name: 'custom', branch_id: 2, manager_id: null }], ['branchboss', 112, { ...edit, email: 'daily@parity.test' }],
    ['hrboss', 101, { ...edit, email: 'hrboss@parity.test', name: 'hrboss', manager_id: 104 }], ['hrboss', 1, { ...edit, email: 'super@parity.test', name: 'super' }], ['worker', 111, edit],
  ]) { await step(t, who, 'PUT', `/hr/employees/${id}`, body, look); await view(t, 'super', `/hr/employees/${id}/edit`); await view(t, 'super', `/hr/employees/${id}`); }

  // Saved as NestJS's form opens it. This employee has no shift yet, and the form asks for one.
  const opened = (await people.super[1].send('GET', '/hr/employees/112/edit')).body.props.employee;
  await step(t, 'super', 'PUT', '/hr/employees/112', { ...opened, password: null, shift_id: 101, shift_effective_from: opened.joining_date }, look);
  assert.equal(sql(NEST_DB, "select joining_date||' '||salary from users where id=112"), '2024-02-01 350.75');

  for (const who of ['worker', 'hrdesk', 'branchboss', 'hrboss']) for (const action of ['terminate', 'reactivate']) await step(t, who, 'POST', `/hr/employees/115/${action}`, undefined, look);
  await step(t, 'hrboss', 'POST', '/hr/employees/115/terminate', undefined, look);
  await step(t, 'hrdesk', 'DELETE', '/hr/employees/115', undefined, look); await step(t, 'branchboss', 'DELETE', '/hr/employees/112', undefined, look);
  await step(t, 'hrboss', 'DELETE', '/hr/employees/115', undefined, { ...look, referer: '/hr/employees?page=2&status=active' }); await step(t, 'hrboss', 'DELETE', `/hr/employees/${ids[1]}`, undefined, { ...look, referer: '/hr/employees/115' });
  both("update users set email='superadmin@admin.com' where id=114"); await step(t, 'hrboss', 'DELETE', '/hr/employees/114', undefined, look);
  for (const path of ['/hr/employees/115', '/hr/employees/115/statement', '/hr/employees/115/edit', `/hr/employees/${ids[1]}`]) await view(t, 'super', path);
});

test('safer on purpose', async (t) => {
  both("update users set role='admin' where name='other'");
  const other = await signIn('other');
  const status = async (visitors, method, path, body) => (await visitors[1].send(method, path, { body })).status;
  await t.test('another company sees none of these records', async () => {
    for (const path of ['/branches/1', '/hr/departments/101', '/hr/departments/101/edit', '/hr/employees/111', '/hr/employees/111/edit', '/hr/employees/111/statement']) assert.equal(await status(other, 'GET', path), 404, path);
    for (const [method, path] of [['PUT', '/hr/employees/111'], ['DELETE', '/hr/employees/111'], ['POST', '/hr/employees/111/terminate'], ['DELETE', '/hr/departments/101'], ['DELETE', '/branches/1']]) assert.equal(await status(other, method, path, {}), 404, path);
    const page = await other[1].send('GET', '/hr/employees?per_page=100');
    assert.deepEqual(page.body.props.employees.data.map((e) => e.name), ['other']);
    const form = (await other[1].send('GET', '/hr/employees/create')).body.props;
    for (const [name, ids] of Object.entries({ departments: [104], shifts: [103], workSites: [104], costCenters: [103], medicalPlans: [102], managers: [10] })) assert.deepEqual(form[name].map((r) => r.id), ids, name);
  });
  await t.test('nor chooses from them', async () => {
    const answer = await people.super[1].send('POST', '/hr/employees', { mode: 'json', body: { department_id: 104, branch_id: 3, manager_id: 10, shift_id: 103, work_site_id: 104, extra_work_site_ids: [104], default_cost_center_id: 103, payroll_schema_id: 103, medical_plan_id: 102 } });
    for (const field of ['department_id', 'branch_id', 'manager_id', 'shift_id', 'work_site_id', 'extra_work_site_ids.0', 'default_cost_center_id', 'payroll_schema_id', 'medical_plan_id']) assert.ok(answer.body.errors[field], field);
  });
  await t.test('pay stays hidden from those who may not see it', async () => {
    const text = JSON.stringify((await people.hrdesk[1].send('GET', '/hr/employees/114')).body.props) + JSON.stringify((await people.hrdesk[1].send('GET', '/hr/employees/114/edit')).body.props);
    assert.doesNotMatch(text, /"(salary|payroll_custom_json|social_insurable_wage|password|portal_password_recoverable|remember_token|two_factor_secret)":/);
  });
  await t.test('capital letters do not make a second account', async () => {
    assert.ok((await people.super[1].send('POST', '/hr/employees', { mode: 'json', body: { email: 'WORKER@parity.test' } })).body.errors.email);
  });
  await t.test('columns left out are known', () => { if (process.env.SHOW_OMITTED) console.log([...OMITTED].sort().join('\n')); });
});

test('both wrote the same rows', () => {
  const rows = {
    branches: 'select id,name,code,address,phone,email,manager_id,is_active,tenant_id,deleted_at is null from branches order by id',
    departments: 'select id,name,code,description,color,icon,is_active,tenant_id,deleted_at is null from departments order by id',
    users: "select id,name,email,role,status,tenant_id,branch_id,department_id,designation_id,manager_id,permissions,phone,address,gender,marital_status,experience_years,date_of_birth,joining_date,termination_date,employment_type,pay_type,salary,payroll_mode,payroll_schema_id,payroll_custom_json::jsonb,social_insured,social_insurance_number,social_insurable_wage,social_insurance_start_date,medical_insured,medical_plan_id,medical_card_number,work_site_id,default_cost_center_id,project_cost_basis,portal_password_recoverable is null,left(password,7),employee_code ~ '^EMP[0-9]{4}$',email_verified_at is null,deleted_at is null from users order by id",
    other_user_columns: "select id,to_jsonb(u) - 'password' - 'portal_password_recoverable' - 'employee_code' - 'created_at' - 'updated_at' - 'deleted_at' - 'permissions' - 'payroll_custom_json' - 'remember_token' - 'last_login_at' - 'last_activity_at' - 'last_seen_at' from users u order by id",
    user_role: 'select user_id,role_id,assigned_by,assigned_at is null from user_role order by 1,2',
    sites: 'select user_id,work_site_id from user_work_site order by 1,2',
    shifts: 'select user_id,shift_id,effective_from,effective_to,is_active from employee_shifts order by 1,3',
    titles: 'select id,employee_count from designations order by id',
    performance: 'select user_id,year,month,performance_score,total_appreciations,attendance_percentage,late_count,leave_days,tenant_id from employee_performance order by 1,2,3',
    notifications: "select type,notifiable_type,notifiable_id,regexp_replace(data::text,'127.0.0.1:[0-9]+','P','g')::jsonb,read_at is null from notifications order by 3,4::text",
    audit: "select model_type,model_id,action,user_id,description,count(*) from audit_logs where action not in ('login','logout','access_updated') and model_type<>'web_request' group by 1,2,3,4,5 order by 1,2,3,4,5",
  };
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, text).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 24).join('\n')}`);
});
