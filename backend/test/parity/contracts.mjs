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
const { people, enter, view: seen, step, paper } = visits({ tidy: tidyFor, other: [/^\.body\.props\.adaptive_ux\.suggestions/, drawn, spaced, kept, /^\.file: ".*" <> ""$/], hidden: [/^\.body\.props\.contracts\.data\.\d+\.(client\.|party_user)/] });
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
part('printed', async (t) => {
  both("update contracts set description=E'أولاً: النطاق\\n- توريد\\n1) تركيب\\n---\\nوصف عادي طويل & <b>',terms=E'البند الأول\\nنص الشرط:\\n• نقطة',title='المقر',location_link='https://maps.test/x',location_type='manual',start_date='2027-01-15',end_date='2028-03-20' where id in (425,431)");
  both("update contracts set start_date='2027-01-31',end_date='2027-02-28' where id=426"); both("update contracts set start_date='2027-01-31',end_date='2027-03-01',value=1234.56,currency='USD' where id=427");
  for (const id of [401, 421, 422, 424, 425, 426, 427, 428, 431, 433, 434]) await paper(t, 'signer', `${HOME}/${id}/print`);
  for (const path of ['421/boq-document/preview', '421/boq-document/preview?edit=1', '422/boq-document/preview?edit=1', '437/boq-document/preview', '401/boq-document/preview', '421/boq-document/pdf', '437/boq-document/pdf']) await paper(t, 'signer', `${HOME}/${path}`);
  await paper(t, 'reader', `${HOME}/421/boq-document/preview?edit=1`);
  for (const [who, path] of [['worker', '421/print'], ['worker', '421/boq-document/preview'], ['other', '421/print'], ['signer', '423/boq-document/preview'], ['signer', '423/boq-document/pdf'], ['signer', '99999/print']]) await view(t, who, `${HOME}/${path}`);
  const go = at(t, `${HOME}/421/boq-document`);
  const doc = { title: 'عنوان', basmala: 'بسم', sign_first: 'أول', sign_second: 'تاني', fields: { client_name: 'اسم <x>', total: '1234567.89', pct1: '33.3', pct2: 20, date: '2027-02-28' }, sections: [{ heading: 'ب', body: 'أولاً : ناس\n- {client_name} {amount1}\nالاسم : {client_name}    الهاتف : {client_phone}\nنص {day_name} {nothing} {total}\n-\nسطر، فيه : فاصلة' }, { heading: '', body: '' }] };
  for (const body of [doc, { ...doc, html: true }, { ...doc, html: '0' }, { ...doc, fields: { total: 'x' } }, { ...doc, title: '' }]) await seenRender(t, body);
  await go('reader', 'POST', `${HOME}/421/boq-document/render`, doc);
  await go('signer', 'PUT', `${HOME}/421/boq-document`, doc); await paper(t, 'signer', `${HOME}/421/boq-document/preview`); await paper(t, 'signer', `${HOME}/421/print`);
  for (const [who, id] of [['reader', 421], ['signer', 421], ['signer', 423], ['signer', 422]]) await go(who, 'POST', `${HOME}/${id}/boq-document/client-document`, {});
  for (const [who, id, body] of [['reader', 421, {}], ['signer', 421, { email: 'x' }], ['signer', 421, { email: 'to@parity.test', message: 'ن'.repeat(2001) }], ['signer', 425, {}], ['signer', 421, { email: 'to@parity.test', message: 'مرحبا' }], ['signer', 425, { email: 'to@parity.test' }]]) await go(who, 'POST', `${HOME}/${id}/send-email`, body);
});
const seenRender = (t, body) => t.test(`render ${JSON.stringify(body).slice(0, 80)}`, async () => {
  const bare = (html) => html && html.replace(/<style>.*?<\/style>/s, '').replace(/<meta [^>]*>/g, '').replace(/\s+/g, ' ').replace(/\s*(<[^>]*>)\s*/g, '$1').replace(/\s+>/g, '>').split(/(?=<)/);
  const [laravel, nest] = await Promise.all(people.signer.map((one) => one.send('POST', `${HOME}/421/boq-document/render`, { body, mode: 'json' })));
  assert.ok(nest.nest); assert.equal(nest.status, laravel.status);
  assert.deepEqual({ ...nest.body, html: bare(nest.body.html) }, { ...laravel.body, html: bare(laravel.body.html) });
});
const PDF = '%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n';
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const LONG = 'ا'.repeat(256);
const wrong = (good) => [{ ...good, subject: '' }, { ...good, subject: LONG, title: 'ا'.repeat(501), location_link: 'x'.repeat(1001), location_type: 'x', location_id: 0, party_name: 'x'.repeat(501), currency: 'EGPX' }, { ...good, type: 'x', status: 'x', party_type: 'x', execution_type: 'x', value: -1, fee_percent: 101 },
  { ...good, value: 'x', fee_percent: 'x', party_id: 'x', client_id: 99999, start_date: 'x', end_date: 'x' }, { ...good, start_date: '2027-02-01', end_date: '2027-01-01' }, { ...good, contract_number: 'C-422' }, { ...good, attachments: 'x' }, { ...good, party_id: '' }, { ...good, party_id: 99999 }, { ...good, execution_type: '' },
  { ...good, party_type: 'employee', party_id: 99999 }, { ...good, party_type: 'other', party_name: '' }, { ...good, location_type: 'branch', location_id: 2 }, { ...good, location_type: 'site', location_id: 9999 }];
const kindsOf = (good) => [{ ...good, party_type: 'employee', party_id: 243 }, { ...good, party_type: 'other', party_name: 'شركة برّا', client_id: 208 }, { ...good, party_type: 'template', party_name: 'x' }, { ...good, execution_type: 'boq' }, { ...good, execution_type: 'lump_sum', value: 50 }, { ...good, location_type: 'branch', location_id: 1 },
  { ...good, location_type: 'branch', location_id: 1, title: ' الدور التاني ', location_link: 'https://x.test' }, { ...good, location_type: 'site' }, { ...good, title: 'مكتب' }];
part('store', async (t) => {
  const go = (who, body, more) => step(t, who, 'POST', HOME, body, { referer: `${HOME}/create`, look: `${HOME}?kind=cost_plus&per_page=50`, ...more });
  const good = { create_mode: 'full', subject: 'عقد من الفورم', party_type: 'client', party_id: 208, execution_type: 'cost_plus', fee_percent: 12.5, value: '', currency: 'EGP', type: 'service', start_date: '2027-01-05', end_date: '2027-12-31', status: 'draft', description: 'وصف', terms: 'شروط' };
  for (const who of ['reader', 'looker', 'worker']) await go(who, good);
  for (const body of [{}, { ...good, create_mode: 'x' }, { ...good, contract_number: 'ا'.repeat(101) }, { create_mode: 'upload_only' }, ...wrong(good)]) await go('signer', body);
  for (const body of [good, { ...good, contract_number: 'خاص-1', value: 5000.255, currency: 'USD' }, { ...good, status: 'active' }, { ...good, execution_type: 'boq', status: 'active', party_id: 204 }, { ...good, execution_type: 'boq', status: 'active', party_id: 204, value: 900 }, { subject: 'أقل شيء', party_id: 210, execution_type: 'boq' },
    { create_mode: 'upload_only', subject: 'مرفوع' }, { create_mode: 'upload_only', subject: 'مرفوع لعميل', client_id: 203, party_name: 'x', party_id: 7 }, ...kindsOf(good)]) await go('signer', body);
  // Not by the other company: Laravel tells people of every company about its new contract.
  for (const who of ['drafter', 'blindsign', 'branchsign', 'super']) await go(who, { ...good, party_type: 'other', party_name: `من ${who}` });
  const flat = { subject: 'بمرفقات', create_mode: 'upload_only' };
  for (const files of [{ 'attachments[]': [['عقد.pdf', PDF], ['a.png', PNG]] }, { 'attachments[]': ['a.exe', 'MZ\0\0'] }, { 'attachments[]': ['a.txt', 'نص'] }, { attachments: ['a.pdf', PDF] }]) await go('signer', flat, { files });
});
part('update', async (t) => {
  const go = (who, id, body, more) => step(t, who, 'PUT', `${HOME}/${id}`, body, { referer: `${HOME}/${id}/edit`, look: `${HOME}/${id}`, ...more });
  const good = { contract_number: 'C-421', subject: 'عقد متعدل', party_type: 'client', party_id: 208, type: 'consulting', status: 'draft', execution_type: 'cost_plus', fee_percent: '7.5' };
  for (const who of ['reader', 'looker', 'other']) await go(who, 421, good);
  for (const body of [{}, { ...good, contract_number: '' }, { ...good, type: '', status: '', party_type: '' }, ...wrong(good)]) await go('signer', 421, body);
  for (const body of [good, good, { ...good, execution_type: undefined }, { ...good, value: 100.5, currency: 'USD', start_date: '2027-01-01', end_date: '2027-02-02', description: 'د', terms: '' }, { ...good, status: 'active' }, ...kindsOf(good)]) await go('signer', 421, body);
  await go('signer', 423, { ...good, contract_number: 'C-423', party_id: 204, execution_type: 'boq', status: 'active' }); await go('drafter', 424, { ...good, contract_number: 'C-424X', party_id: 206, execution_type: 'boq', status: 'active' }); await go('blindsign', 434, { ...good, contract_number: 'C-434', party_id: 202, status: 'completed' });
  await go('signer', 401, { ...good, contract_number: 'C-401', party_id: 201, status: 'cancelled' }); await go('signer', 429, { ...good, contract_number: 'C-429' }, { look: `${HOME}?per_page=100` }); await go('signer', 99999, good, { look: `${HOME}?per_page=100` });
  await step(t, 'signer', 'PATCH', `${HOME}/422`, { ...good, contract_number: 'C-422', party_id: 209 }, { referer: HOME, look: `${HOME}/422` });
  const flat = { _method: 'PUT', contract_number: 'C-422', subject: 'بمرفق', party_type: 'template', type: 'other', status: 'draft' };
  for (const files of [{ 'attachments[]': ['عقد.pdf', PDF] }, { 'attachments[]': ['a.docx', 'PK'] }]) await step(t, 'signer', 'POST', `${HOME}/422`, flat, { referer: `${HOME}/422/edit`, look: `${HOME}/422`, files });
  const add = (who, id, files, path = `${HOME}/421`) => step(t, who, 'POST', `${HOME}/${id}/attachments`, {}, { referer: path, look: path, files });
  for (const who of ['reader', 'other', 'signer']) await add(who, 421, { file: ['ملحق.pdf', PDF] });
  for (const sent of [['a.png', PNG], ['a.docx', 'PK'], ['a.exe', 'MZ\0\0']]) await add('signer', 421, { file: sent });
  await add('signer', 429, { file: ['a.pdf', PDF] }); await step(t, 'signer', 'POST', `${HOME}/421/attachments`, {}, { referer: `${HOME}/421`, look: `${HOME}/421` });
  const [first, second] = sql(NEST_DB, 'select id from contract_attachments where contract_id=421 and id > 20000 order by id').split('\n');
  for (const [who, id, file, how, mode] of [['signer', 421, first, 'view', 'html'], ['reader', 421, second, 'download', 'html'], ['worker', 421, first, 'view'], ['other', 421, first, 'view'], ['signer', 422, first, 'view'], ['signer', 421, 99999, 'download']]) await seen(t, who, `${HOME}/${id}/attachments/${file}/${how}`, mode ?? 'inertia', tidyFor(who));
  for (const [who, id, file] of [['reader', 421, first], ['signer', 422, first], ['signer', 421, first], ['signer', 421, first]]) await step(t, who, 'DELETE', `${HOME}/${id}/attachments/${file}`, undefined, { referer: `${HOME}/421`, look: `${HOME}/421` });
});
part('settings', async (t) => {
  both('update system_settings set auto_create_project_from_contract=true, reset_file_numbering_per_branch=true');
  const go = at(t, HOME);
  for (const id of [421, 422, 424, 434, 425]) await go('signer', 'POST', `${HOME}/${id}/activate`, {}, `${HOME}/${id}`);
  await view(t, 'director', '/projects');
});

const code = (column) => `regexp_replace(${column},'CNT-([0-9]{8})-[A-Z0-9]{6}','CNT-\\1','g')`;
sameRows({
  contracts: `select id,${code('contract_number')},subject,title,client_id,type,value,currency,start_date,end_date,status,description,created_by,party_type,party_id,party_name,tenant_id,price_quote_id,execution_type,fee_percent,project_id,boq_document::jsonb,deleted_at is null,location_link,location_type,location_id,terms from contracts`,
  kept: "select client_id,name,original_filename,mime_type,file_type,uploaded_by from client_documents where id > 9000",
  files: "select contract_id,regexp_replace(filename,'[0-9]+_[A-Za-z0-9]{10}','N'),original_filename,regexp_replace(file_path,'[0-9]+_[A-Za-z0-9]{10}','N'),file_size,mime_type,uploaded_by from contract_attachments",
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
