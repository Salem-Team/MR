// Contracts: every screen as each kind of user, every change, and the rows it left. Needs seed-contracts.sql.
import { both, part, sameRows, visits } from './steps.mjs';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { NEST_DB, sql } from './visitors.mjs';

// Laravel gives the list no order of its own, and offers the people of every company to choose from: ours only offers the user's own.
const own = Object.groupBy(sql(NEST_DB, 'select id,tenant_id from users').split('\n').map((row) => row.split('|')), ([, tenant]) => tenant);
const byId = (rows) => Array.isArray(rows) && rows.sort((a, b) => a.id - b.id);
const tidyFor = (who) => (body) => {
  const props = body?.props;
  if (!props) return;
  const ours = new Set(own[who === 'other' ? 2 : 1].map(([id]) => +id));
  if (props.kind !== '3d') byId(props.contracts?.data);
  byId(props.contract?.attachments);
  if (Array.isArray(props.projects?.data)) for (const project of props.projects.data) { byId(project.tasks); byId(project.team_members); }
  for (const key of ['users', 'designUsers']) if (Array.isArray(props[key])) props[key] = props[key].filter(({ id }) => ours.has(id));
};
// The last part of a new contract's number is drawn at random.
const drawn = /^\S+: (.*)CNT-\d{8}-[A-Z0-9]{6}(.*) <> \1CNT-\d{8}-[A-Z0-9]{6}\2$/s;
// Laravel names these two fields without the line between the words.
const spaced = /^\S+: "(.*)rows\.(\d+)\.(?:payment_method|bank_account_id)(.*)" <> "\1rows\.\2\.(?:payment method|bank account id)\3"$/s;
// Someone refused before the page is read may keep the answer in Laravel, and not here.
const kept = /^\.cache: "max-age=0, must-revalidate, no-cache, no-store, private" <> "no-cache, private"$/;
const { people, enter, view: seen, step } = visits({ tidy: tidyFor, other: [/^\.body\.props\.adaptive_ux\.suggestions/, drawn, spaced, kept], hidden: [/^\.body\.props\.contracts\.data\.\d+\.(client\.|party_user)/] });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidyFor(who));
test('sign in', async () => { await enter('signer', 'drafter', 'reader', 'blindsign', 'branchsign', 'director', 'looker', 'super', 'other', 'worker'); both('cluster contracts using contracts_pkey'); });
const everyone = () => Object.keys(people);
const HOME = '/work/contracts';
const look = (name, paths, missing = []) => part(name, async (t) => {
  for (const who of everyone()) for (const path of paths) await view(t, who, HOME + path);
  for (const path of missing) for (const who of ['signer', 'drafter']) await view(t, who, HOME + path);
  for (const mode of ['html', 'json']) for (const who of ['signer', 'worker']) await view(t, who, HOME + paths[0], mode);
});
look('list', ['', '?kind=boq', '?kind=cost_plus', '?kind=3d', '?status=expired', '?kind=3d&search=ثلاثي&status=accepted'].map(encodeURI));
part('list2', async (t) => {
  for (const who of ['signer', 'reader', 'blindsign']) for (const query of ['search=C-42', 'kind=boq&search=شركة', 'kind=boq&search=عميل سعر', 'kind=boq&search=حصر', 'kind=boq&status=draft', 'kind=boq&page=2&per_page=5', 'kind=boq&page=99', 'kind=x', 'status=x', 'status=completed', 'status=draft', 'kind=3d&page=2&per_page=2', 'kind=3d&search=Q-42', 'kind=3d&status=draft', 'kind=boq&per_page=50&search=%'])
    await view(t, who, encodeURI(`${HOME}?${query}`).replace('=%25', '=%25'));
});
look('forms', ['/create', '/create?client_id=201', '/create?client_id=208&execution_type=boq', '/421/edit', '/422/edit', '/425/edit', '/426/edit'], ['/create?client_id=218', '/create?client_id=x', '/create?execution_type=lump_sum', '/create?execution_type=cost_plus', '/427/edit', '/429/edit', '/99999/edit', '/433/edit', '/201/edit']);
look('file', ['/421', '/424', '/401', '/430', '/434'], ['/422', '/423', '/425', '/426', '/427', '/428', '/429', '/431', '/432', '/433', '/435', '/436', '/437', '/201', '/202', '/203', '/402', '/403', '/99999']);
part('log', async (t) => { for (const id of [429, 99999]) await view(t, 'reader', `${HOME}/${id}/activities`, 'json'); for (const who of everyone()) for (const id of [421, 425]) await view(t, who, `${HOME}/${id}/activities`, 'json'); });
look('papers', ['/421/boq-document', '/422/boq-document', '/436/boq-document', '/437/boq-document'], ['/423/boq-document', '/425/boq-document', '/429/boq-document', '/428/boq-document', '/403/boq-document', '/401/boq-document', '/99999/boq-document']);

const at = (t, home) => (who, method, path, body, see = home) => step(t, who, method, path, body, { referer: home, look: see });
part('changes', async (t) => {
  let go = at(t, HOME);
  const activate = (who, id) => go(who, 'POST', `${HOME}/${id}/activate`, {}, `${HOME}/${id}`);
  for (const who of ['reader', 'looker', 'other']) await activate(who, 421);
  for (const id of [421, 421, 422, 423, 424, 425, 426, 429, 434, 435, 403, 402, 202, 99999]) await activate('signer', id);
  for (const client of ['208', '202', '206', '209', '210']) await view(t, 'director', `/leads/${client}`);
  await view(t, 'signer', `${HOME}/421/activities`, 'json');
  const open = (who, id, see = `${HOME}/${id}`) => go(who, 'POST', `${HOME}/${id}/open-project`, {}, see);
  for (const [who, id] of [['reader', 430], ['drafter', 430], ['signer', 425], ['signer', 423], ['signer', 401], ['signer', 429], ['signer', 430], ['signer', 430], ['signer', 431], ['blindsign', 421], ['signer', 422], ['signer', 434]]) await open(who, id);
  await view(t, 'director', '/projects'); await view(t, 'director', '/projects/20001'); await view(t, 'director', '/projects/20003');
  for (const [who, id] of [['reader', 433], ['drafter', 433], ['signer', 430], ['signer', 432], ['signer', 429], ['signer', 433], ['signer', 433], ['blindsign', 431], ['signer', 423]]) await go(who, 'DELETE', `${HOME}/${id}`);
  await at(t, '/projects/costs?tab=contracts')('signer', 'DELETE', `${HOME}/427`);
});
part('payments', async (t) => {
  const pay = (id) => (who, rows) => at(t, `${HOME}/${id}`)(who, 'PUT', `${HOME}/${id}/payment-schedule`, rows);
  let go = pay(434);
  const row = (title, more) => ({ id: null, title, due_date: '2027-01-10', ...more });
  for (const who of ['reader', 'other']) await go(who, { rows: [] });
  const bad = [{}, { rows: 'x' }, { rows: null }, { rows: [row('')] }, { rows: [row('أ', {})] }, { rows: [row('أ', { percentage: 101 })] }, { rows: [row('أ', { percentage: -1 })] }, { rows: [row('أ', { amount: -5 })] }, { rows: [{ title: 'أ', amount: 10000 }] }, { rows: [row('أ', { amount: 9000 })] },
    { rows: [{ id: 'x', title: 'ب'.repeat(256), percentage: 'x', amount: 'x', due_date: 'x', milestone: 'ج'.repeat(256), status: 'x' }] }, { rows: [row('أ', { amount: 5000, id: 421 }), row('ب', { amount: 5000, id: 421 })] }, { rows: ['x', row('أ', { amount: 10000 })] }, { rows: [{}] }, { rows: [{ title: ['x'] }] },
    { rows: [row('أ', { amount: 10000, status: 'paid', payment_method: 'x' })] }, { rows: [row('أ', { amount: 10000, status: 'paid', payment_method: 'bank_transfer' })] }, { rows: [row('أ', { amount: 10000, status: 'paid', bank_account_id: 304 })] }, { rows: [row('أ', { amount: 10000, status: 'paid', payment_method: 'bank_transfer', bank_account_id: 203 })] }];
  for (const body of bad) await go('signer', body);
  await go('drafter', { rows: [row('مقدم', { id: 421, amount: 10000, status: 'paid' })] });
  await go('drafter', { rows: [row('ثلث', { percentage: 33.33 }), row('ثلث', { percentage: 33.33 }), { title: ' باقي ', percentage: 33.34, milestone: ' التسليم ' }] });
  await go('drafter', { rows: [row('ثلث', { percentage: '33.333' }), row('ثلث', { percentage: 33.333 }), row('ثلث', { percentage: 33.333, status: 'cancelled' })] });
  await go('signer', { rows: [row('مقدم', { id: 421, percentage: 30, status: 'paid' }), row('جديد', { amount: 2000, status: 'due' }), row('باقي', { id: 422, amount: 5000 })] });
  await go('signer', { rows: [row('مقدم', { amount: 3000, status: 'paid', payment_method: 'bank_transfer', bank_account_id: 302 }), row('باقي', { amount: 7000 })] });
  go = pay(421);
  await go('signer', { rows: [] });
  await go('signer', { rows: [row('أ', { percentage: 50 }), row('ب', { percentage: 50 })] });
  go = pay(424);
  await go('signer', { rows: [row('مقدم', { amount: 2000, status: 'paid' }), row('باقي', { amount: 3000, status: 'pending' })] });
  const [paid, rest] = sql(NEST_DB, 'select id from contract_payment_schedules where contract_id=424 and deleted_at is null order by sort_order').split('\n').map(Number);
  const [first, second] = [row('مقدم', { id: paid, amount: 2000, status: 'paid', payment_method: 'cash' }), row('باقي', { id: rest, amount: 3000 })];
  for (const rows of [[], [row('كله', { amount: 5000 })], [{ ...first, status: 'pending' }, second], [{ ...first, amount: 2500 }, { ...second, amount: 2500 }], [{ ...first, title: 'غيره' }, second], [second, { ...first, payment_method: undefined }], [second, { ...first, due_date: '2027-05-05', payment_method: undefined }], [first, { ...second, status: 'paid', payment_method: 'cheque', bank_account_id: 302 }], [first, { ...second, status: 'paid', payment_method: 'bank_transfer', bank_account_id: 302 }]]) await go('signer', { rows });
  await pay(435)('signer', { rows: [row('كله', { percentage: 100, status: 'paid' })] }); await pay(435)('signer', { rows: [row('كله', { percentage: 100 })] });
  await pay(425)('signer', { rows: [row('كله', { percentage: 100, status: 'paid' })] }); await pay(423)('signer', { rows: [row('كله', { percentage: 100 })] }); await pay(403)('signer', { rows: [row('كله', { percentage: 100 })] }); await pay(432)('signer', { rows: [] }); await pay(429)('signer', { rows: [] });
  await at(t, HOME)('signer', 'DELETE', `${HOME}/424`);
  // Laravel moves a payment marked as paid to the top of the list. Here it stays where it was put.
  const thirds = [row('أول', { amount: 40 }), row('تاني', { amount: 30 }), row('تالت', { amount: 30 })];
  await pay(436)('signer', { rows: thirds });
  const ids = sql(NEST_DB, 'select id from contract_payment_schedules where contract_id=436 order by id').split('\n').map(Number);
  await at(t, HOME)('signer', 'PUT', `${HOME}/436/payment-schedule`, { rows: thirds.map((one, i) => ({ ...one, id: ids[i], ...(i === 1 && { status: 'paid', payment_method: 'cash' }) })) });
  assert.deepEqual(sql(NEST_DB, 'select id from contract_payment_schedules where contract_id=436 order by sort_order').split('\n').map(Number), ids);
});
part('writing', async (t) => {
  const to = (path, home = `${HOME}/421/boq-document`) => (who, body) => at(t, home)(who, 'PUT', HOME + path, body);
  const good = { title: 'عقد جديد', basmala: 'بسم الله', sign_first: 'أول', sign_second: null, fields: { client_name: 'اسم', pct1: 60, pct2: '35.5', total: '1000', date: '2027-01-01', company_name: 'شركتنا', amount_words: null }, sections: [{ heading: 'بند', body: 'نص' }, { heading: null, body: 'سطر\nسطر' }] };
  // Left out: a section or a field of the wrong shape, where Laravel stops with an error 500 and ours says what is wrong.
  const bad = [{}, { ...good, title: '' }, { ...good, title: 'ا'.repeat(256), basmala: 'ا'.repeat(256), sign_first: 'ا'.repeat(101), sign_second: 5 }, { ...good, fields: { hacked: 1 } }, { ...good, fields: 'x' }, { ...good, fields: [] }, { ...good, fields: { client_name: 'ا'.repeat(501), date: 'x', total: -1, pct1: 101, pct2: 'x', fee_pct: -1 } },
    { ...good, sections: [] }, { ...good, sections: [{ heading: 'ا'.repeat(256), body: 'ا'.repeat(20001) }] }, { ...good, sections: Array.from({ length: 101 }, () => ({ heading: 'x', body: 'y' })) }];
  for (const who of ['reader', 'other', 'drafter']) await to('/421/boq-document')(who, good);
  for (const body of [...bad, good]) await to('/421/boq-document')('signer', body);
  await to('/422/boq-document', `${HOME}/422/boq-document`)('signer', { ...good, title: 'اشراف' }); await to('/423/boq-document')('signer', good); await to('/429/boq-document')('signer', good);
  await to('/421/boq-document/template')('drafter', good); await to('/421/boq-document/template')('signer', bad[1]);
  await to('/421/boq-document/template', `${HOME}/424/boq-document`)('signer', good); await to('/422/boq-document/template', `${HOME}/202/boq-document`)('signer', { ...good, fields: { ...good.fields, delay_penalty: '900' } });
  await view(t, 'signer', `${HOME}/436/boq-document`); await view(t, 'signer', `${HOME}/437/boq-document`);

  const go = at(t, `${HOME}?kind=boq&per_page=50`);
  for (const [who, client, body] of [['reader', 208, {}], ['blindsign', 208, {}], ['branchsign', 203, {}], ['signer', 218, {}], ['signer', 99999, {}], ['signer', 208, { type: 'x' }], ['signer', 208, {}], ['signer', 208, { type: 'cost_plus' }], ['signer', 208, { type: 'cost_plus' }], ['signer', 213, { type: 'boq' }], ['drafter', 209, {}], ['drafter', 204, {}], ['branchsign', 205, {}], ['signer', 203, {}], ['signer', 216, {}]]) await go(who, 'POST', `/work/boq-contract/${client}`, body);
  await view(t, 'signer', `${HOME}?kind=cost_plus&per_page=50`);
  const quote = at(t, '/finance/price-quotes/421');
  for (const [who, id] of [['reader', 421], ['looker', 421], ['signer', 301], ['signer', 422], ['signer', 426], ['signer', 427], ['signer', 310], ['signer', 421], ['signer', 421], ['signer', 423], ['drafter', 421], ['signer', 99999]]) await quote(who, 'POST', `/finance/price-quotes/${id}/convert-to-contract`, {});
  await go('signer', 'DELETE', `${HOME}/${sql(NEST_DB, 'select id from contracts where price_quote_id=421')}`); await quote('signer', 'POST', '/finance/price-quotes/421/convert-to-contract', {});
});
part('settings', async (t) => {
  both('update system_settings set auto_create_project_from_contract=true, reset_file_numbering_per_branch=true');
  const go = at(t, HOME);
  for (const id of [421, 422, 424, 434, 425]) await go('signer', 'POST', `${HOME}/${id}/activate`, {}, `${HOME}/${id}`);
  await view(t, 'director', '/projects');
});

const code = (column) => `regexp_replace(${column},'CNT-([0-9]{8})-[A-Z0-9]{6}','CNT-\\1','g')`;
sameRows({
  contracts: `select id,${code('contract_number')},subject,title,client_id,type,value,currency,start_date,end_date,status,description,created_by,party_type,party_id,party_name,tenant_id,price_quote_id,execution_type,fee_percent,project_id,boq_document::jsonb,deleted_at is null from contracts`,
  payments: 'select id,contract_id,title,percentage,amount,due_date,milestone,status,case when contract_id <> 436 then sort_order end,tenant_id,deleted_at is null from contract_payment_schedules',
  projects: "select id,code,name,client_id,branch_id,tenant_id,currency,status,start_date,end_date,budget::jsonb,unit_type,unit_area,city,site_address,created_by,progress from projects where id > 20000",
  boqs: 'select tenant_id,project_id,number,issued_at,admin_pct,vat_pct,discount,total,items::jsonb,estimated_cost,frozen_by from project_boqs',
  centers: 'select id,code,name,project_id,branch_id,tenant_id,is_active from cost_centers', lines: 'select id,journal_entry_id,account_id,debit_amount,credit_amount,cost_center_id,branch_id from journal_entry_lines',
  entries: 'select id,tenant_id,reference_type,reference_id,entry_date,description,fiscal_period_id from journal_entries',
  invoices: "select id,tenant_id,invoice_number,client_id,client_name,client_email,client_phone,client_address,items::jsonb,subtotal,tax_rate,tax_amount,total,currency,exchange_rate,status,invoice_date,due_date,description,created_by,fiscal_period_id,contract_id,project_id from invoices",
  collected: 'select tenant_id,payment_number,invoice_id,invoice_number,client_id,client_name,amount,currency,exchange_rate,status,payment_method,bank_account_id,payment_date,description,fiscal_period_id,idempotency_key,created_by from payments',
  clients: 'select id,status from clients', deals: 'select id,stage,contract_id,price_quote_id from deals',
  journeys: "select client_id,stage,user_id,completed_at is null,(meta::jsonb - 'reopened_at'),meta::jsonb ? 'reopened_at',tenant_id from client_assignments",
  'client log': `select client_id,user_id,action,${code('description')},old_value,${code('new_value')},subject_type,subject_id,tenant_id from client_activities where id > 9000`,
  settings: "select key,value::jsonb from module_settings where key like '%document.template'", audit: "select action,model_type,model_id,description from audit_logs where model_type like '%Contract%' or model_type like '%Project'",
  counters: "select to_jsonb(c) - '{id,created_at,updated_at}'::text[] from tenant_work_counters c", news: `select tenant_id,type,entity_id,client_id,${code('payload::text')}::jsonb from dashboard_event_feed`, notifications: `select type,notifiable_id,${code("regexp_replace(data::text,'127.0.0.1:[0-9]+','P','g')")}::jsonb,read_at is null from notifications`,
});
