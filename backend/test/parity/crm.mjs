// Deals, the sales settings and the clients: the same requests on Laravel and NestJS, then the rows they wrote.
// Same setup as web.mjs, on a database that also has seed-hr.sql and seed-crm.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, samePaper } from './steps.mjs';
import { idOf, LARAVEL_DB, NEST_DB, same, signIn, sql } from './visitors.mjs';

const OMITTED = new Set();
/** Laravel sends these though no screen reads them. NestJS leaves them out on purpose. */
const HIDDEN = [/^\.body\.props\.contracts\.\d+\.(client|party_context_label|party_display_name)$/, /^\.body\.props\.edit_form\.client\.(assignee|branch|helpers|lead_status|lead_sub_status|qualifier|\w+_count)$/];
// Laravel sends the technical office away before it adds the "no-store" headers.
const RANDOM = /^\.cache: .*no-store.* <> "no-cache, private"$|notifications\.\d+\.time_ago: |^\.body\.props\.notifications\.notifications\.\d+\.id: |"(stage|f|c)_[a-z0-9]{8,10}" <> "(stage|f|c)_[a-z0-9]{8,10}"$/;
const allow = (found) => found.filter((line) => {
  if (RANDOM.test(line)) return false;
  const [, path, nest] = /^(\S+): (.*?) <> /s.exec(line) ?? [];
  if (nest !== 'undefined' || !HIDDEN.some((p) => p.test(path))) return true;
  OMITTED.add(path.replace(/\.\d+/g, '.N').replace('.body.props.', ''));
  return false;
});

/** Laravel's client form also lists the staff of other companies in the same database. NestJS lists only its own. */
const tidy = (body) => {
  // Notices of one second come in any order.
  body?.props?.notifications?.notifications.sort((a, b) => (a.title + a.message < b.title + b.message ? -1 : 1));
  for (const at of [body?.props, body?.props?.edit_form]) if (at?.sales_users) at.sales_users = at.sales_users.filter((user) => !['foreigner', 'other'].includes(user.name)); };
const people = {};
test('sign in', async () => { for (const who of ['super', 'admin', 'crmboss', 'salesa', 'salesb', 'moda', 'engineer', 'two', 'three', 'tech', 'accounts', 'secretary', 'techboss', 'accboss', 'clientsonly', 'crmbranch', 'leadsonly', 'worker']) people[who] = await signIn(who); });
const view = (t, who, path, mode = 'inertia', more = {}) => t.test(`${path} ${mode} as ${who}`, () => same(people[who], 'GET', path, { mode, allow, tidy, ...more }));
const step = async (t, who, method, path, body, { referer = '/leads', look } = {}) => {
  await t.test(`${method} ${path} ${JSON.stringify(body)?.slice(0, 140) ?? ''} as ${who}`, async () => {
    const answer = await same(people[who], method, path, { body, headers: (v) => ({ Referer: `${v.base}${referer}` }), allow });
    // Laravel sorts by the second a row was made, so rows of one second come in any order.
    if (body && answer.status < 400) await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
    if (look !== null) { const seen = await same(people[who], 'GET', look ?? referer, { allow, tidy }); if (process.env.SHOW) console.log('SEEN', method, path, answer.location, JSON.stringify([seen.body?.props?.errors, seen.body?.props?.flash?.success])); }
  });
};
const only = process.env.ONLY?.split(',');
const part = (name, work) => (!only || only.includes(name)) && test(name, work);
/** Added stages get random keys. Gives them the same ones on both sides, by the order they were made. */
const sameKeys = () => {
  for (const db of [LARAVEL_DB, NEST_DB]) {
    sql(db, `with n as (select id, (array['c_first','c_second','c_third','c_fourth','c_fifth','c_sixth','c_seventh'])[row_number() over (order by id)] k from workflow_stages where key like 'c\\_%'), u as (update workflow_stages w set key = n.k from n where n.id = w.id and w.key <> n.k returning w.id) select count(*) from u`);
  }
};
const everyone = () => Object.keys(people);

part('deals', async (t) => {
  for (const who of ['super', 'crmboss', 'salesa', 'clientsonly', 'crmbranch', 'worker', 'accounts']) {
    for (const path of ['/crm/deals', '/crm/deals?client_id=202&owner_id=202&search=a&sort=title&stage=won', '/crm/deals?page=2&per_page=2&sort=value', '/crm/deals?search=%D8%B9%D9%85%D9%8A%D9%84', '/crm/deals?sort=expected_close_date&stage=proposal', '/crm/deals/create?client_id=203', ...(who === 'worker' ? [] : ['/crm/deals/202', '/crm/deals/203', '/crm/deals/206'])]) await view(t, who, path);
  }
  for (const path of ['/crm/deals/207', '/crm/deals/9999']) await view(t, 'crmboss', path);
  // Laravel's edit form gets no company or contract subject; NestJS sends the same deal as the deal's own screen.
  await t.test('edit form', () => same(people.crmboss, 'GET', '/crm/deals/203/edit', { allow: (found) => allow(found).filter((l) => !/props\.deal\.(client\.company|contract\.subject)/.test(l)) }));
  const deal = { client_id: 210, title: 'صفقة', value: '1200.50', currency: 'EGP', stage: 'proposal', owner_id: 202, expected_close_date: '2027-01-10', price_quote_id: 202, contract_id: 202, notes: ' n ' };
  const look = { referer: '/crm/deals' };
  for (const body of [{}, { ...deal, value: -1, stage: 'x', owner_id: 215, currency: 'EGPEGPEGPEGP', title: 'a'.repeat(256) }, { ...deal, client_id: 99999, price_quote_id: 99999, expected_close_date: 'x', notes: 5 }, { ...deal, client_id: 202 }, { ...deal, price_quote_id: 204 }, { ...deal, contract_id: 204 }, { ...deal, client_id: 203, contract_id: null, price_quote_id: 203 }, { ...deal, client_id: 218 }, { ...deal, client_id: 217 }, deal, { client_id: '211', title: 'بسيطة', currency: 'USD', stage: 'won' }]) await step(t, 'crmboss', 'POST', '/crm/deals', body, look);
  const id = idOf('deals', "title='بسيطة'");
  await step(t, 'salesa', 'POST', '/crm/deals', { ...deal, title: 'ليست له' }, look);
  await step(t, 'crmboss', 'PUT', `/crm/deals/${id}`, { ...deal, title: 'معدلة' }, look); await step(t, 'clientsonly', 'PUT', `/crm/deals/${id}`, deal, look);
  await step(t, 'clientsonly', 'DELETE', `/crm/deals/${id}`, undefined, look); await step(t, 'crmboss', 'DELETE', `/crm/deals/${id}`, undefined, look); await step(t, 'crmboss', 'DELETE', `/crm/deals/${id}`, undefined, look);
});

part('dashboard', async (t) => {
  for (const who of ['super', 'crmboss', 'salesa', 'salesb', 'clientsonly', 'crmbranch', 'accounts', 'worker', 'secretary']) {
    for (const path of ['/crm/dashboard', '/crm/dashboard?branch_id=1&created=month&grain=week&lead_status_id=1', '/crm/dashboard?created=last_month&grain=day&source=%D9%81%D9%8A%D8%B3%D8%A8%D9%88%D9%83', '/crm/dashboard?created=week', '/crm/dashboard?created=today&source=nothing']) await view(t, who, path);
  }
});

part('settings', async (t) => {
  const options = '/system/settings/crm-options';
  for (const who of ['super', 'crmboss', 'clientsonly']) for (const path of [`${options}/lead_source`, `${options}/unit_type`, '/system/settings/crm-teams', '/system/settings/crm-assignment', '/system/settings/crm-stages', '/system/settings/crm-client-form', '/system/settings/crm-lead-form']) await view(t, who, path);
  const referer = `${options}/lead_source`;
  const option = { name: 'مصدر', sort_order: 60, is_active: true };
  for (const body of [{}, { ...option, name: 'فيسبوك' }, { ...option, name: 'x'.repeat(51), sort_order: -1, is_active: 'z' }, { ...option, sort_order: 100001 }, option]) await step(t, 'crmboss', 'POST', referer, body, { referer });
  const made = idOf('crm_options', "name='مصدر'"); const face = idOf('crm_options', "name='فيسبوك' and tenant_id=1");
  await step(t, 'crmboss', 'PUT', `${referer}/${face}`, { ...option, name: 'Facebook' }, { referer }); await step(t, 'crmboss', 'PUT', `${options}/priority/${face}`, option, { referer });
  await step(t, 'crmboss', 'DELETE', `${referer}/${face}`, undefined, { referer }); await step(t, 'crmboss', 'DELETE', `${referer}/${made}`, undefined, { referer }); await step(t, 'clientsonly', 'DELETE', `${referer}/${idOf('crm_options', "name='موقوف'")}`, undefined, { referer, look: null });
  for (const type of ['lead_source', 'unit_type', 'meeting_type']) await step(t, 'crmboss', 'POST', `${options}/${type}/restore-defaults`, {}, { referer: `${options}/${type}` });

  const teams = '/system/settings/crm-teams';
  const team = { name: 'فريق جديد', leader_id: 203, is_active: true, member_ids: [202, 203] };
  for (const body of [{}, { ...team, leader_id: 215, member_ids: [202, 202, 215] }, { ...team, member_ids: 'x' }, team, { ...team, name: 'فارغ', leader_id: null, member_ids: [] }]) await step(t, 'crmboss', 'POST', teams, body, { referer: teams });
  const teamId = idOf('crm_teams', "name='فريق جديد'");
  await step(t, 'crmboss', 'PUT', `${teams}/${teamId}`, { ...team, name: 'معدل', member_ids: [203, 204] }, { referer: teams }); await step(t, 'crmboss', 'PUT', `${teams}/103`, team, { referer: teams });
  await step(t, 'clientsonly', 'DELETE', `${teams}/${teamId}`, undefined, { referer: teams, look: null }); await step(t, 'crmboss', 'DELETE', `${teams}/${teamId}`, undefined, { referer: teams });
  const share = '/system/settings/crm-assignment';
  for (const body of [{}, { enabled: true, team_ids: [103], user_ids: [215] }, { enabled: true, team_ids: [101], user_ids: [204] }]) await step(t, 'crmboss', 'PUT', share, body, { referer: share });

  const stages = '/system/settings/crm-stages';
  const at = { referer: stages };
  for (const body of [{}, { ids: [1, 1] }, { ids: [101, 15, 1, 104] }]) await step(t, 'crmboss', 'POST', `${stages}/reorder`, body, at);
  for (const body of [{}, { name: 'مسار جديد' }]) await step(t, 'crmboss', 'POST', `${stages}/pipelines`, body, at);
  const pipeline = idOf('lead_pipelines', "name='مسار جديد'");
  await step(t, 'crmboss', 'PUT', `${stages}/pipelines/${pipeline}`, { name: 'مسار معدل' }, at); await step(t, 'crmboss', 'PUT', `${stages}/pipelines/102`, { name: 'x' }, at);
  for (const id of [1, 101, pipeline]) await step(t, 'crmboss', 'DELETE', `${stages}/pipelines/${id}`, undefined, at);
  await step(t, 'crmboss', 'POST', `${stages}/1/sub-statuses`, { name: 'جديدة' }, at); await step(t, 'crmboss', 'POST', `${stages}/104/sub-statuses`, { name: 'جديدة' }, at);
  const sub = idOf('lead_sub_statuses', "name='جديدة'");
  await step(t, 'crmboss', 'PUT', `${stages}/sub-statuses/${sub}`, { name: 'أجدد' }, at); for (const id of [sub, 101, 104]) await step(t, 'crmboss', 'DELETE', `${stages}/sub-statuses/${id}`, undefined, at);
  const status = { name: 'حالة', name_en: 'State', color: '#aabbcc', sort_order: 3, is_default: false, is_active: true, probability: 50, expected_days: 3 };
  for (const body of [{}, { ...status, key: 'Bad Key', color: 'red', probability: 101, pipeline_id: 102 }, { ...status, key: 'done' }, { ...status, is_default: true, is_active: false }, { ...status, key: 'fresh', pipeline_id: 101 }, { ...status, name: 'بلا مفتاح', is_default: true }]) await step(t, 'crmboss', 'POST', '/leads/lead-statuses', body, at);
  const fresh = idOf('lead_statuses', "key='fresh'"); const standard = idOf('lead_statuses', 'is_default and tenant_id=1');
  await step(t, 'crmboss', 'PUT', `/leads/lead-statuses/${fresh}`, { ...status, key: 'x', pipeline_id: 1 }, at); await step(t, 'crmboss', 'PUT', `/leads/lead-statuses/${fresh}`, { ...status, name: 'معدلة' }, at); await step(t, 'crmboss', 'PUT', `/leads/lead-statuses/${standard}`, status, at);
  await step(t, 'crmboss', 'PUT', '/leads/lead-statuses/2', { ...status, is_default: true }, at); await step(t, 'crmboss', 'PUT', '/leads/lead-statuses/15', { ...status, name: 'جديد', is_default: true }, at);
  for (const id of [15, 1, 3, 103, fresh, 104]) await step(t, 'crmboss', 'DELETE', `/leads/lead-statuses/${id}`, undefined, at);
  await step(t, 'clientsonly', 'POST', '/leads/lead-statuses', status, { look: null });

  const page = '/system/settings/crm-client-form';
  const { form, lists } = (await people.crmboss[0].send('GET', page)).body.props;
  const change = (key, values) => ({ ...form, fields: form.fields.map((f) => (f.key === key ? { ...f, ...values } : f)) });
  const extra = [{ key: 'c_one', label: 'رقم ملف', type: 'number', step: 'details', required: false, visible: true, half: true, options: [] }, { key: 'c_two', label: 'لون', type: 'select', step: 'details', required: false, visible: true, half: false, options: ['أحمر', 'أزرق'] }, { key: 'c_yes', label: 'مهم', type: 'switch', step: 'details', required: true, visible: true, half: false, options: [] }];
  for (const body of [{}, { steps: [], review: 'x', fields: [] }, { ...form, steps: [{ key: 'A B', title: '' }, { key: 'x', title: 'x'.repeat(51) }, { key: 'x', title: 'ok' }] }, change('name', { type: 'number', label: '', step: 'gone', required: 'q' }), change('notes', { key: 'bad key' }), { ...form, fields: [...form.fields, { ...extra[1], options: [] }, { ...extra[0], options: undefined }, { ...extra[1], key: 'c_three', options: [''] }] }, { ...form, lists: { area: ['x'] } }, { ...form, lists: { source: [], priority: ['a', 'a'] } }, { ...form, lists: { priority: ['x'.repeat(51)] } },
    { ...form, review: false, steps: [...form.steps, { key: 'more', title: 'أخرى' }], fields: [...form.fields.map((f) => (f.key === 'email' ? { ...f, step: 'more' } : f)), ...extra] }, { ...change('phone', { required: false }), fields: [...change('phone', { required: false }).fields, ...extra], lists: { ...lists, priority: ['عالية', 'خاصة'] } }]) await step(t, 'crmboss', 'PUT', page, body, { referer: page });
  await view(t, 'crmboss', '/system/settings/crm-lead-form'); await step(t, 'crmboss', 'PUT', '/system/settings/crm-lead-form', change('unit_area', { required: false }), { referer: '/system/settings/crm-lead-form' });
  await step(t, 'clientsonly', 'PUT', page, form, { referer: page, look: null });
});

part('stages', async (t) => {
  const page = '/system/settings/stage-fields';
  for (const who of ['super', 'crmboss', 'salesa', 'worker']) for (const path of [page, `${page}?client=203`, `${page}?client=210`, `${page}?client=218`]) await view(t, who, path);
  const field = { id: null, label: 'حقل', type: 'text', state: 'required', options: null };
  const stage = { name: 'مرحلة جديدة', role: 'sales', icon: 'tabler-star', department: null };
  const edit = async (method, path, body, who = 'crmboss', look) => step(t, who, method, path, body, { referer: page, look });
  for (const body of [{}, { name: 'معاينة', role: 'x', icon: 'star', department: 'x' }, { name: 'a«', role: 'client' }, { ...stage, name: '3d', role: 'sales', department: 'accounts' }, { ...stage, name: 'x'.repeat(61), fields: [{}] },
    { ...stage, fields: [{ ...field, type: 'choice' }, { ...field, id: 'bad', label: '', state: 'x' }, { ...field, type: 'choice', options: ['a', ''] }] }, { ...stage, fields: [field, { ...field, type: 'choice', options: ['أ', 'ب', 'أ'] }, { ...field, type: 'money', state: 'optional' }] }, stage]) await edit('POST', page, body);
  await edit('POST', page, { ...stage, name: 'ثانية', department: 'accounts', role: 'accountant' });
  const both = async (method, path, body, who = 'crmboss', { look, referer = page } = {}) => step(t, who, method, path, body, { referer, look });
  sameKeys();
  for (const [path, body] of [[`${page}/visit/name`, { name: 'زيارة' }], [`${page}/visit/name`, { name: 'مرحلة جديدة' }], [`${page}/visit/name`, {}], [`${page}/gone/name`, { name: 'x' }], [`${page}/c_first/name`, { name: 'أولى' }], [`${page}/visit/name`, { name: 'معاينة' }]]) await both('PUT', path, body);
  const conditions = [{ key: 'visit_fee', label: 'رسوم', on: true }, { key: 'inspection_card', label: 'بطاقة المعاينة', on: false }];
  for (const [key, body] of [['visit', {}], ['visit', { fields: [], conditions: [{ key: 'x', on: 'x' }] }], ['visit', { fields: [{ ...field, label: 'ملاحظة' }], conditions, department: 'accounts', role: 'x' }], ['visit', { fields: [], conditions: [], department: null }], ['visit', { fields: [], conditions }], ['gone', { fields: [], conditions: [] }],
    ['c_first', { fields: [], conditions: [], role: null }], ['c_first', { fields: [], conditions: [], role: 'accountant', department: 'accounts' }], ['c_first', { fields: [], conditions: [], role: 'sales', department: 'technical_office' }]]) await both('PUT', `${page}/${key}`, body);
  const order = ['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'shop_drawing', 'materials', 'boq_pricing', 'offer', 'c_first', 'c_second'];
  for (const keys of [undefined, [], ['data'], order.slice().reverse(), [...order.slice(1), 'data'], [...order.slice(0, 12), 'data'], [...order.slice(0, 3), 'c_second', ...order.slice(3, 12)]]) await both('POST', `${page}-order`, { keys });
  for (const key of ['data', 'booking', 'visit', 'shop_drawing', 'c_second', 'gone', 'c_second']) await both('DELETE', `${page}/${key}`);
  for (const name of ['شوب دروينج', 'ثانية']) await both('POST', page, { ...stage, name });
  await both('POST', page, stage, 'salesa', { look: null }); await both('DELETE', `${page}/c_first`, undefined, 'worker', { look: null });

  // One client's own journey.
  const mine = (id) => `/leads/${id}/workflow/stages`; const seen = (id) => ({ look: `${page}?client=${id}` });
  for (const body of [{}, { key: 'gone' }, { key: 'visit' }, { ...stage, name: 'خاصة' }, { ...stage, name: 'خاصة' }]) await both('POST', mine(203), body, 'crmboss', seen(203));
  sameKeys();
  for (const [key, body] of [['visit', { name: 'زيارة خاصة', icon: 'tabler-home' }], ['visit', { name: 'معاينة' }], ['visit', { icon: 'x' }], ['c_third', { ...stage, name: 'خاصة ٢', department: 'accounts', role: 'accountant' }], ['c_third', { name: 'x' }], ['gone', { name: 'x' }]]) await both('PUT', `${mine(203)}/${key}`, body, 'crmboss', seen(203));
  await both('PUT', `${mine(204)}/c_third`, stage, 'crmboss', seen(204));
  const { stages: shown } = (await people.crmboss[0].send('GET', `${page}?client=203`)).body.props;
  const now = shown.map((s) => s.key);
  for (const keys of [[...now].reverse(), ['data', 'visit', ...now.filter((k) => !['data', 'visit'].includes(k))], [...now.filter((k) => k !== 'c_third').slice(0, 4), 'c_third', ...now.filter((k) => k !== 'c_third').slice(4)], now]) await both('POST', `${mine(203)}/order`, { keys }, 'crmboss', seen(203));
  for (const [id, key, body] of [[203, 'data', {}], [203, 'visit', {}], [203, 'meeting', {}], [203, 'meeting', {}], [203, 'meeting', { merge_into: 'visit' }], [203, 'design2d', { merge_into: 'x' }], [203, 'design2d', { merge_into: 'price3d' }], [203, 'visit', { merge_into: 'price3d' }], [204, 'design2d', { merge_into: 'design3d' }], [205, 'meeting', { merge_into: 'c_first' }], [210, 'offer', { merge_into: 'materials' }]]) await both('DELETE', `${mine(id)}/${key}`, body, 'crmboss', seen(id));
  for (const body of [{ key: 'meeting' }, { name: 'تصميم 2D' }]) await both('POST', mine(203), body, 'crmboss', seen(203));
  for (const who of ['salesa', 'moda', 'clientsonly', 'worker']) await both('POST', mine(203), { ...stage, name: 'ممنوع' }, who, { look: null });
});

part('actions', async (t) => {
  const put = (method, id, path, body, who = 'crmboss') => step(t, who, method, `/leads/${id}/${path}`, body);
  for (const body of [{}, { lead_status_id: 3 }, { lead_status_id: 102 }, { lead_status_id: 999 }, { lead_status_id: 101 }, { lead_status_id: 3, loss_reason: 'سعر' }, { lead_status_id: 1 }, { lead_status_id: 2 }, { lead_status_id: 1 }]) await put('PATCH', 202, 'lead-status', body);
  for (const [id, status] of [[210, 3], [216, 3], [211, 1], [213, 2], [212, 1], [213, 3]]) await put('PATCH', id, 'lead-status', { lead_status_id: status, loss_reason: 'سبب' });
  for (const who of ['salesa', 'clientsonly', 'worker', 'crmbranch', 'leadsonly']) for (const id of [201, 203]) await put('PATCH', id, 'lead-status', { lead_status_id: 1 }, who);
  for (const body of [{ assigned_to: 203, helper_ids: [202, 203, 202] }, { assigned_to: 203 }, { helper_ids: [] }, { assigned_to: null, helper_ids: [204] }, { assigned_to: 215, helper_ids: 'x' }, { helper_ids: ['x', 9999] }, { assigned_to: 202 }, { assigned_to: 206, helper_ids: [202] }]) await put('PATCH', 201, 'assign', body);
  await put('PATCH', 203, 'assign', { assigned_to: 202 }, 'clientsonly'); await put('PATCH', 203, 'assign', { assigned_to: 202 }, 'worker');
  for (const body of [{}, { ids: [], assigned_to: 202 }, { ids: ['x'], assigned_to: 202 }, { ids: [205, 206, 218, 9999], assigned_to: 202, helper_ids: [203] }, { ids: [205, 206], assigned_to: null }, { mode: 'distribute', ids: [207, 205, 206] }, { mode: 'distribute', ids: [207, 205, 206], user_ids: [202, 202] }, { mode: 'distribute', ids: [207, 205, 206, 208], user_ids: [203, 202, 206] }]) await step(t, 'crmboss', 'PATCH', '/leads/bulk/assign', body);
  await step(t, 'clientsonly', 'PATCH', '/leads/bulk/assign', { ids: [203], assigned_to: 202 }); await step(t, 'worker', 'PATCH', '/leads/bulk/assign', { ids: [203], assigned_to: 202 });
  for (const body of [{}, { priority: 'عالية', source: 'فيسبوك' }, { priority: 'x', source: 'موقوف' }, { priority: null }, { source: 5 }]) await put('PATCH', 204, 'classification', body);
  await put('PATCH', 215, 'classification', { source: 'موقوف' }); await put('PATCH', 206, 'classification', { source: 'غير موجود' });
  for (const [method, id, who] of [['POST', 201], ['POST', 201], ['DELETE', 201], ['POST', 203, 'clientsonly'], ['POST', 203, 'salesa'], ['DELETE', 203, 'worker'], ['POST', 218], ['POST', 217]]) await put(method, id, 'qualify', undefined, who);
  const call = { type: 'مكالمة', note: 'رد' };
  for (const [id, body] of [[204, {}], [204, call], [204, call], [204, { ...call, type: 'x', note: 'x'.repeat(2001), follow_up_at: 'x', no_follow_up: 'x', lead_sub_status_id: 103 }], [204, { ...call, note: 'موعد', follow_up_at: '2027-02-01 10:30' }], [204, { ...call, note: 'موعد', follow_up_at: '2027-02-01T10:30' }], [204, { ...call, note: 'إلغاء', no_follow_up: true }], [204, { ...call, note: 'مرتان', follow_up_at: '2027-03-01', no_follow_up: true }],
    [204, { ...call, note: 'نقل', lead_status_id: 101, lead_sub_status_id: 103 }], [204, { ...call, note: 'خسارة', lead_status_id: 3 }], [204, { ...call, note: 'خسارة', lead_status_id: 3, loss_reason: 'سعر' }], [203, { ...call, note: 'مكتملة', lead_status_id: 2, lead_sub_status_id: null, no_follow_up: false }]]) await put('POST', id, 'activities', body);
  for (const [id, note, who] of [[201, 'ملاحظة أولى'], [201, 'ثانية'], [201, 'ثانية'], [201, ''], [203, 'y'], [203, 'x'.repeat(5001)], [203, 'z', 'clientsonly'], [204, 'z', 'salesa'], [202, 'من المبيعات', 'salesa']]) await put('POST', id, 'notes', { note }, who);
  for (const [stage, body] of [['site_visit', { completed_at: '2026-12-01', note: 'ن' }], ['site_visit', { completed_at: '2026-12-01', note: 'ن' }], ['site_visit', { note: null }], ['design', {}], ['design', {}], ['pricing', { completed_at: 'x', note: 5 }], ['boq', { completed_at: '2026-12-05' }], ['gone', {}]]) await put('PUT', 203, `journey/${stage}`, body);
  await put('PUT', 203, 'journey/boq', {}, 'clientsonly'); await put('PUT', 203, 'journey/design', { note: 'x' }, 'clientsonly');
});

part('journey', async (t) => {
  const act = (id, path, body, who = 'crmboss') => step(t, who, 'POST', `/leads/${id}/${path.startsWith('doc') ? '' : 'workflow/'}${path}`, body);
  for (const [id, who, body] of [[203, 'salesa', { visit_location: 'x' }], [202, 'salesa', { visit_location: 'المعادي' }], [203, 'engineer', { visit_location: 'https://maps.x/1' }], [203, 'engineer', {}], [210, 'moda', { visit_location: 'x' }], [210, 'crmboss', { visit_location: 'x'.repeat(2049) }], [210, 'crmboss', { visit_location: 'مكان' }]]) await act(id, 'visit-location', body, who);
  for (const [id, amount, who] of [[203, 'x', 'engineer'], [203, 0, 'engineer'], [203, 10.555, 'engineer'], [203, 100000000, 'engineer'], [203, '250.50', 'engineer'], [203, 300, 'engineer'], [203, 400], [203, 400, 'salesa'], [204, 10], [204, 10, 'engineer'], [216, 350], [218, 5], [205, 5]]) await act(id, 'visit-fee', { amount }, who);
  for (const [id, who] of [[203, 'engineer'], [203, 'crmboss'], [203, 'admin'], [203, 'admin'], [204, 'admin'], [216, 'admin'], [216, 'super']]) await act(id, 'visit-free', {}, who);
  await act(203, 'visit-fee', { amount: 20 }, 'engineer'); await act(203, 'visit-fee', { amount: 20 }, 'admin');
  for (const [id, amount, who] of [[206, 8000, 'accounts'], [206, 8000.5], [206, '', 'accounts'], [206, 9000, 'secretary'], [207, 1, 'accounts'], [203, 1, 'accounts'], [206, 9000, 'admin']]) await act(id, 'price3d', { amount }, who);
  for (const [id, body, who = 'secretary'] of [[205, {}], [205, { meeting_at: '2027-01-05 10:00', attendee_id: 2, meeting_mode: 'online', notes: 'ملاحظة' }], [205, { meeting_at: '2027-01-05 10:00' }], [205, { meeting_at: '2027-13-05 10:00', meeting_mode: 'x', cost_type: 'lump', notes: 5, held: 'x', attendee_id: 7 }], [205, { attendee_id: 213 }, 'crmboss'], [205, { held: true, cost_type: 'boq', outcome: 'تم' }], [205, { meeting_at: null }], [205, { held: true }], [205, { notes: 'x' }, 'salesb'], [203, { notes: 'x' }, 'crmboss'], [205, { attendee_id: '202', meeting_at: '2027-01-06 09:30' }]]) await act(id, 'meeting', body, who);
  for (const [id, body, who] of [[203, {}], [203, { user_id: 208, helper_ids: [202] }], [203, { user_id: 9999 }], [203, { user_id: 215 }], [203, { user_id: 208, helper_ids: ['x'] }], [210, { user_id: 205 }], [210, { user_id: 201 }], [209, { user_id: 212 }], [209, { user_id: 212 }, 'accboss'], [209, { user_id: 209, helper_ids: [203] }, 'accboss'], [204, { user_id: 205 }, 'techboss'], [204, { user_id: 207 }, 'techboss'], [207, { user_id: 207 }, 'techboss'], [202, { user_id: 203 }, 'salesa'], [213, { user_id: 203 }], [202, { user_id: 203 }, 'super'], [202, { user_id: 7 }]]) await act(id, 'reassign', body, who);
  for (const [id, stage, who] of [[204, 'x'], [204, 'offer'], [204, 'visit', 'two'], [204, 'data', 'two'], [207, 'price3d', 'three'], [208, 'booking'], [209, 'meeting', 'accounts'], [211, 'booking'], [205, 'design2d', 'secretary'], [203, 'data', 'salesb'], [213, 'data']]) await act(id, 'rewind', { stage }, who);
  for (const [id, body, who] of [[210, {}], [210, { stage: 'visit' }], [210, { stage: 'offer', reason: 'x'.repeat(501) }], [210, { stage: 'offer', reason: 'اكتفى' }], [201, { stage: 'data' }], [202, { stage: 'booking' }, 'moda'], [216, { stage: 'visit' }, 'admin']]) await act(id, 'end', body, who);
  for (const [id, body, who] of [[213, { stage: 'visit' }], [213, {}, 'salesa'], [213, {}, 'clientsonly'], [213, {}], [212, {}, 'moda'], [212, {}]]) await act(id, 'start', body, who);
  for (const [id, body, who] of [[201, {}], [201, { entry: 'x', cost_type: 'x' }], [201, { entry: '2d3d' }], [201, { entry: 'visit' }, 'moda'], [215, { entry: 'visit' }], [201, { entry: '2d', cost_type: 'boq' }], [201, { entry: '2d' }], [214, { entry: '2d3d', cost_type: 'cost_plus' }], [211, { entry: '2d' }], [210, { entry: '2d' }]]) await act(id, 'entry', body, who);
  for (const [id, body, who] of [[203, {}], [203, { stage: 'visit', note: 'على المعاينة' }], [203, { stage: 'visit', note: 'من المهندس' }, 'engineer'], [203, { stage: 'offer', note: 'x' }, 'engineer'], [208, { stage: 'materials', note: 'x' }, 'tech'], [209, { stage: 'materials', note: 'x' }, 'tech'], [203, { stage: 'booking', note: 'x' }, 'salesa'], [206, { stage: 'price3d', note: 'x' }, 'clientsonly']]) await act(id, 'note', body, who);
  for (const [id, doc, body, who] of [[204, 202, { status: 'x' }], [204, 202, { status: 'revision' }], [204, 202, { status: 'revision', note: 'غيّر' }], [204, 203, { status: 'approved' }], [204, 202, { status: 'approved', note: 'x' }, 'two'], [204, 201, { status: 'approved' }], [204, 9999, {}], [205, 204, { status: 'approved' }, 'salesb'], [205, 204, { status: 'approved' }]]) await act(id, `documents/${doc}/review`, body, who);
});

part('clients', async (t) => {
  for (const who of everyone()) for (const path of ['/leads', '/leads?potential=1', '/leads?potential=all']) await view(t, who, path);
  for (const query of ['?search=01', '?status=active', '?lead_status_id=1&potential=all', '?lead_status_id=x', '?potential=all&qualified=1', '?company=x&government_entity=%D8%B4', '?page=2&per_page=2&potential=all', '?direction=asc&potential=all', '?potential=all&sort=name', '?direction=desc&potential=all&sort=email', '?sort=gone',
    '?potential=all&segment=unassigned', '?potential=all&segment=overdue', '?potential=all&segment=no_action', '?potential=all&segment=no_contact', '?potential=all&segment=duplicates', '?segment=x', '?potential=all&view=kanban', '?potential=all&qualified=true&search=%D8%A7&view=kanban', '?branch_id=1&potential=all', '?branch_id=x',
    '?assigned_to=202&potential=all', '?potential=all&priority=%D8%B9%D8%A7%D9%84%D9%8A%D8%A9', '?potential=all&stage=visit', '?potential=all&stage=done', '?created=month&potential=all', '?created=last_month&potential=all', '?edit=203&potential=all', '?edit=9999', '?new=1']) await view(t, 'crmboss', `/leads${query}`);
  await view(t, 'salesa', '/leads?edit=203&potential=1'); await view(t, 'crmboss', '/leads?potential=all', 'html');
  await t.test('select all', () => same(people.crmboss, 'GET', '/leads?potential=all', { headers: { 'X-Inertia-Partial-Component': 'Clients/Index', 'X-Inertia-Partial-Data': 'all_ids' }, allow }));
  for (const path of ['/leads/create', '/leads/201/edit']) for (const who of ['crmboss', 'worker', 'clientsonly', 'salesa']) await view(t, who, path);
  await view(t, 'crmboss', '/leads/9999/edit');
  for (const who of ['super', 'crmboss', 'engineer', 'accounts']) for (const id of [201, 203]) await view(t, who, `/leads/${id}/portal-password`, 'json');
  for (const path of ['/leads/203/inspection-card', '/leads/210/inspection-card', '/leads/201/inspection-card']) for (const who of ['super', 'crmboss', 'engineer', 'salesa', 'accounts', 'clientsonly']) await view(t, who, path, 'json');
});

part('file', async (t) => {
  for (const id of [201, 202, 203, 204, 205, 206, 207, 208, 209, 210, 211, 212, 213, 215, 216, 217, 218]) for (const who of ['super', 'crmboss', 'accounts']) await view(t, who, `/leads/${id}`);
  for (const who of everyone()) for (const id of [201, 203, 207, 210, 216]) await view(t, who, `/leads/${id}`);
  await view(t, 'crmboss', '/leads/203?edit=1'); await view(t, 'crmboss', '/leads/216?edit=1'); await view(t, 'clientsonly', '/leads/203?edit=1'); await view(t, 'crmboss', '/leads/203', 'html');
  await t.test('only the files', () => same(people.crmboss, 'GET', '/leads/204', { headers: { 'X-Inertia-Partial-Component': 'Clients/Show', 'X-Inertia-Partial-Data': 'documents,stats' }, allow }));
});

part('boq', async (t) => {
  for (const id of [201, 208, 209, 210, 216, 218]) for (const who of ['super', 'crmboss', 'accounts', 'tech', 'engineer', 'salesa', 'clientsonly', 'accboss']) await view(t, who, `/leads/${id}/boq`);
  const item = { group_no: 1, group_name: 'أعمال', code: 'A1', description: 'بند', unit: 'م2', qty: 2.5, unit_price: 100.1, sub_statement: null, notes: 'ن', extra: { c_mine: 'قيمة', c_gone: 'x' } };
  const boq = { number: '', issued_at: '2026-12-01', status: 'draft', admin_pct: 10, vat_pct: 14, discount: 5, supervision_pct: null, notes: null, work_type: 'تشطيب', project_name: 'مشروع', items: [item, { ...item, group_no: 2, group_name: 'أخرى', qty: '3', unit_price: '33.335', extra: null }] };
  const at = (id) => ({ referer: `/leads/${id}/boq` });
  const { columns, guideColumns } = (await people.super[0].send('GET', '/leads/209/boq')).body.props;
  const mine = { key: 'c_mine', label: 'خاص', type: 'text', visible: true, default: 'د' };
  for (const [who, scope, list] of [['super', 'x', []], ['super', 'boq', 'x'], ['super', 'boq', [{ key: 'A', label: 'x' }]], ['super', 'boq', [...columns, { ...mine, key: 'mine' }]], ['super', 'boq', columns.slice(1)], ['salesa', 'boq', [...columns, mine]], ['accounts', 'boq', [...columns, mine]], ['super', 'boq', [...columns, mine]], ['super', 'boq', [...columns, mine].reverse()], ['super', 'boq_guide', guideColumns.map((c) => ({ ...c, visible: c.key !== 'source' }))]]) await step(t, who, 'PUT', '/leads/209/boq/columns', { scope, columns: list }, at(209));
  for (const [id, who, body] of [[209, 'super', {}], [209, 'super', { ...boq, status: 'x', admin_pct: 101, vat_pct: 'x', items: [{ ...item, group_no: 0, group_name: '', qty: -1, unit: 'x'.repeat(31), extra: { c_mine: 'x'.repeat(1001) } }, { description: null }] }], [209, 'super', boq], [209, 'super', { ...boq, number: 'Q-1', status: 'issued', supervision_pct: 7.5, project_name: '', items: [] }], [201, 'super', boq], [201, 'super', { ...boq, items: null }], [216, 'crmboss', boq], [208, 'tech', boq], [203, 'salesa', boq], [209, 'accounts', boq], [218, 'super', boq]]) await step(t, who, 'PUT', `/leads/${id}/boq`, body, at(id));
});

part('form', async (t) => {
  const add = { name: 'عميل جديد', phone: '01055500011', status: 'active', unit_type: 'شقة', unit_location: 'المعادي', unit_finishing: 'محارة', unit_area: '120', follow_up_at: '' };
  const phone = (n) => `0105550${String(n).padStart(4, '0')}`;
  const post = (body, who = 'crmboss') => step(t, who, 'POST', '/leads', body, { referer: '/leads?potential=all' });
  await post({}); await post({ ...add, email: 'x', website: 'not a url', facebook: 'example.com/x', instagram: 'x y', whatsapp: 'abc', status: 'x', follow_up_at: 'x', branch_id: 999, project_names: ['x'.repeat(151), 5], lead_status_id: 999, source: 'x', priority: 5, assigned_to: 215, helper_ids: ['x', 9999], journey_entry: 'x', notes: 5 });
  await post({ ...add, lead_status_id: 101, lead_sub_status_id: 101, journey_entry: '2d3d', create_portal_account: true, portal_password: 'short' }); await post({ ...add, create_portal_account: true }); await post({ ...add, create_portal_account: true, portal_password: 'Abcdefg12', portal_password_confirmation: 'x' });
  await post(add); await post({ ...add, form: 'lead', pipeline: true, phone: phone(12), notes: 'أول ملاحظة', follow_up_at: '2027-02-01 10:30', project_names: [' أ ', 'أ', '', 'ب'], website: 'example.com', facebook: 'facebook.com/x', instagram: 'https://www.instagram.com/x', whatsapp: '+20 100 000', helper_ids: [203], assigned_to: 202, company: 'شركة' });
  await post({ ...add, phone: phone(13), journey_entry: '2d3d', journey_cost_type: 'boq' }); await post({ ...add, phone: phone(14), journey_entry: 'visit', assigned_to: 203 }); await post({ ...add, phone: phone(15), lead_status_id: 3 }); await post({ ...add, phone: phone(16), lead_status_id: 3, loss_reason: 'سعر' }); await post({ ...add, phone: phone(17), lead_status_id: 2 });
  await post({ ...add, phone: phone(18), create_portal_account: true, portal_password: 'Abcdefg12', portal_password_confirmation: 'Abcdefg12' }); await post({ ...add, phone: phone(18), create_portal_account: true, portal_password: 'Abcdefg12', portal_password_confirmation: 'Abcdefg12' });
  await post({ ...add, phone: phone(19), email: 'New@Client.test', create_portal_account: 1, portal_force_password_change: false, portal_password: 'Abcdefg12', portal_password_confirmation: 'Abcdefg12' }, 'super'); await post({ ...add, phone: phone(20), email: 'New@Client.test' });
  let n = 21; for (const who of ['salesa', 'moda', 'crmbranch', 'clientsonly', 'worker', 'leadsonly']) await post({ ...add, name: `من ${who}`, phone: phone(n++), journey_entry: 'visit', helper_ids: [204] }, who);
  const id = idOf('clients', `phone='${phone(12)}'`); const portal = idOf('clients', `phone='${phone(18)}'`);
  await view(t, 'crmboss', `/leads/${id}`); await view(t, 'crmboss', `/leads/${portal}`); await view(t, 'super', `/leads/${portal}/portal-password`, 'json');
  const put = (key, body, who = 'crmboss') => step(t, who, 'PUT', `/leads/${key}`, body, { referer: `/leads/${key}`, look: `/leads/${key}` });
  const kept = { ...add, phone: phone(12) };
  for (const body of [{}, kept, { ...kept, name: 'اسم معدل', notes: 'ثانية', follow_up_at: '2027-03-01 09:00' }, { ...kept, lead_status_id: 3 }, { ...kept, lead_status_id: 101, lead_sub_status_id: 103, assigned_to: 203, helper_ids: [202, 203] }, { ...kept, email: 'New@Client.test', project_names: null }, { ...kept, portal_password: 'Abcdefg12', portal_password_confirmation: 'Abcdefg12' }, { ...kept, custom_fields: { c_any: 'x' } }]) await put(id, body);
  for (const body of [{ ...add, phone: phone(30) }, { ...add, phone: phone(30), portal_force_password_change: false }, { ...add, phone: phone(30), portal_password: 'Zyxwvut98', portal_password_confirmation: 'Zyxwvut98' }, { ...add, phone: phone(30), email: 'later@client.test' }, { ...add, phone: null, email: null }, { ...add, phone: 'x', email: null }]) await put(portal, body, 'super');
  for (const [key, who] of [[203, 'salesa'], [203, 'clientsonly'], [203, 'worker'], [203, 'crmbranch'], [216, 'crmboss'], [212, 'crmboss'], [211, 'crmboss'], [217, 'crmboss'], [218, 'super']]) await put(key, { ...add, phone: phone(key), lead_status_id: 1 }, who);
});

const paper = (t, who, path) => t.test(`${path} on paper as ${who}`, () => samePaper(people[who], path));
/** Excel files leave Laravel as `public`: anyone between could keep them. */
const sheet = (t, who, path) => t.test(`${path} as ${who}`, () => same(people[who], 'GET', path, { mode: 'html', tidy: refusal, allow: (found) => allow(found).filter((line) => !/^\.cache: "no-cache, private" <> "public"|^\.shell\.|دليل الحسابات\.1: undefined/.test(line)) }));
/** Laravel refuses the technical office before it adds what every page carries. */
const refusal = (body) => { const props = body?.props; if (props?.statusCode === 403) body.props = { type: props.type, message: props.message }; };
part('papers', async (t) => {
  both(`update client_boqs set notes=E'سطر\\nسطر & س', supervision_pct=7.5, discount=10.5, issued_at='2026-12-01' where client_id=210; update client_boq_items set sub_statement='بيان', notes='ن', extra='{"c_mine":"12.5"}' where id=(select min(id) from client_boq_items); update clients set project_names='["","مشروع"]', unit_area=120.5, activity_type='تشطيب', notes='ن & <i>', company='شركة' where id=210;
    insert into client_boqs (tenant_id,client_id,number,status,admin_pct,vat_pct,discount,created_at,updated_at) values (1,209,null,'draft',10,14,0,now(),now()); insert into client_boq_items (client_boq_id,group_no,group_name,description,unit,qty,unit_price,sort,created_at,updated_at) select b.id, n, case n when 1 then 'اعمال  السباكة و العزل' else 'غير معروف' end, 'بند', 'م', 2.125, 33.335, n, now(), now() from client_boqs b, generate_series(1,2) n where client_id=209;
    insert into module_settings (key,value,created_at,updated_at) values ('boq.notes',to_jsonb(E'ملاحظة\\n\\n0\\n أخرى '::text),now(),now()),('boq.intro','"مقدمة"',now(),now()),('boq.footer_phone','"010"',now(),now()),('boq.footer_email','"a@b.test"',now(),now()) on conflict (key) do update set value=excluded.value;`);
  const some = 'sections[]=items&sections[]=taxes&sections[]=project';
  const columns = (await people.super[0].send('GET', '/leads/209/boq')).body.props;
  const views = async () => { for (const id of [210, 209, 205]) { for (const query of ['', `?${some}`, '?sections=items', '?sections[]=x']) await paper(t, 'super', `/leads/${id}/boq/export${query}`); await sheet(t, 'super', `/leads/${id}/boq/export?format=excel`); await sheet(t, 'super', `/leads/${id}/boq/export?format=EXCEL&${some}`); await paper(t, 'super', `/leads/${id}/boq/guide?format=view`); await paper(t, 'super', `/leads/${id}/boq/guide`); await sheet(t, 'super', `/leads/${id}/boq/guide?format=excel`); } };
  await views();
  await step(t, 'super', 'PUT', '/leads/209/boq/columns', { scope: 'boq', columns: [...columns.columns.map((c) => ({ ...c, visible: !['description', 'total'].includes(c.key) })), { key: 'c_mine', label: 'خاص', type: 'money', visible: true, default: '3' }].reverse() }, { look: null });
  await step(t, 'super', 'PUT', '/leads/209/boq/columns', { scope: 'boq_guide', columns: [...columns.guideColumns.map((c) => ({ ...c, visible: c.key !== 'source' })), { key: 'c_x', label: 'خانة', type: 'text', visible: true, default: 'د' }] }, { look: null });
  await views();
  for (const who of ['accounts', 'tech', 'salesa', 'clientsonly', 'worker']) { for (const path of ['/leads/210/boq/guide?format=view', '/leads/210/boq/export?format=excel', '/leads/210/export?format=csv']) if (who !== 'salesa' || path.includes('guide')) await (path.includes('guide') ? view : sheet)(t, who, path); }
  // The technical office works from its own pages, but for its stage and the BOQ.
  for (const path of ['', '/210', '/210/edit', '/create', '/208/export']) await sheet(t, 'tech', `/leads${path}`);
  for (const [id, path, body] of [[208, 'workflow/fields', { stage: 'materials' }], [208, 'workflow/complete', { stage: 'materials' }], [210, 'workflow/complete', { stage: 'offer' }], [210, 'workflow/end', { stage: 'offer' }], [208, 'notes', { note: 'x' }], [208, 'documents', {}]]) await step(t, 'tech', 'POST', `/leads/${id}/${path}`, body, { look: null });
  for (const path of ['/leads/218/boq/export', '/leads/9999/boq/guide', '/leads/9999/export', '/leads/218/export']) await view(t, 'super', path);
  for (const [id, who] of [[210, 'super'], [216, 'super'], [203, 'crmboss'], [201, 'admin'], [213, 'super']]) { await paper(t, who, `/leads/${id}/export?format=html`); await sheet(t, who, `/leads/${id}/export?format=excel`); }
  await paper(t, 'super', '/leads/216/export');
});
part('offer', async (t) => {
  const go = (who, id, body) => step(t, who, 'POST', `/leads/${id}/workflow/offer-sent`, body, { referer: `/leads/${id}` });
  await go('accounts', 210, { channel: 'x' }); await go('accounts', 210, {}); await go('salesa', 210, {}); await go('accounts', 209, {}); await go('accounts', 211, {}); await go('worker', 210, {});
  both("update price_quotes set total=0 where id=202; update clients set email='to@parity.test' where id=210"); await go('accounts', 210, {});
  both('update price_quotes set total=99000.25 where id=202'); await go('accounts', 210, {}); await go('accounts', 210, {});
  both("update client_assignments set meta='{}' where client_id=210 and stage='offer'; update price_quotes set status='draft' where id=202"); await go('super', 210, { channel: 'whatsapp' });
  both(`update client_assignments set meta='{}' where client_id=210 and stage='offer'; insert into client_assignments (tenant_id,client_id,stage,user_id,assigned_at,completed_at,meta,created_at,updated_at) values (1,210,'meeting',210,now()-interval '9 day',now()-interval '8 day','{"cost_type":"boq"}',now(),now())`); await go('accounts', 210, {});
  both("update contracts set client_id=210 where id=201"); await go('accounts', 210, {});
});

test('both wrote the same rows', () => {
  const plain = (table, drop = '') => `select to_jsonb(x) - '{created_at,updated_at${drop}}'::text[] from ${table} x`;
  const rows = {
    deals: plain('deals', ',deleted_at'), options: plain('crm_options'), teams: plain('crm_teams'), members: 'select * from crm_team_user', assignment: plain('crm_auto_assignments'), pipelines: plain('lead_pipelines'), subs: plain('lead_sub_statuses'),
    statuses: `select (to_jsonb(x) - '{created_at,updated_at,key}'::text[]) || jsonb_build_object('key', case when key like 'stage\\_%' then 'stage' else key end) from lead_statuses x`, settings: 'select key, value::jsonb from module_settings',
    clients: plain('clients', ',qualified_at,deleted_at'), assignments: plain('client_assignments', ',assigned_at,completed_at'), done: 'select client_id,stage,user_id,completed_at is null from client_assignments', helpers: 'select client_id,user_id from client_helpers',
    activities: "select client_id,user_id,action,subject_type,subject_id,description,old_value,new_value,tenant_id,count(*) from client_activities group by 1,2,3,4,5,6,7,8,9", stages: "select tenant_id,client_id,name,role,position,active,merged_into,icon,department from workflow_stages",
    documents: plain('client_documents', ',reviewed_at'), boqs: plain('client_boqs'), items: "select to_jsonb(x) - '{id,created_at,updated_at}'::text[] from client_boq_items x", journey: plain('client_journey_stages', ',completed_at'),
    users: "select id,name,email,role,status,tenant_id,permissions,portal_client_id,first_name,last_name,phone,must_change_password,portal_password_recoverable is null,email_verified_at is null from users order by id", roles: 'select user_id,role_id,assigned_by from user_role', events: plain('calendar_events'),
    notifications: "select notifiable_id,regexp_replace(data::text,'127.0.0.1:[0-9]+','P','g')::jsonb,read_at is null,count(*) from notifications group by 1,2,3",
    quotes: plain('price_quotes'), audit: "select model_type,model_id,action,user_id,description,old_values::jsonb,new_values::jsonb,count(*) from audit_logs where action not in ('login','logout') and model_type<>'web_request' group by 1,2,3,4,5,6,7",
  };
  const found = Object.entries(rows).flatMap(([name, text]) => {
    const [laravel, nest] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, text).split('\n').sort());
    return [...nest.filter((r) => !laravel.includes(r)).map((r) => `${name} NestJS: ${r}`), ...laravel.filter((r) => !nest.includes(r)).map((r) => `${name} Laravel: ${r}`)];
  });
  assert.equal(found.length, 0, `\n${found.slice(0, 24).join('\n')}`);
});
export { everyone };
