// A client's journey to its end: finishing stages, their fields, money, inspection card and files, and deleting clients. Needs seed-journey.sql, and Chrome for the PDFs.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { FILES, NEST_DB, sql } from './visitors.mjs';

/** Laravel leaves rows of one second in any order. */
const by = (rows, of) => Array.isArray(rows) && rows.sort((a, b) => (of(a) < of(b) ? -1 : 1));
const OTHERS = ['foreigner', 'other', 'stockother', 'finother', 'matother'];
const tidy = (body) => {
  const props = body?.props ?? {};
  // Laravel also offers the people of other companies.
  for (const at of [props, props.edit_form]) if (at?.sales_users) at.sales_users = at.sales_users.filter(({ name }) => !OTHERS.includes(name));
  for (const key of ['invoices', 'priceQuotes', 'contracts', 'projects']) by(props[key], ({ id }) => id);
  by(props.notifications?.notifications, (n) => n.title + n.message); by(props.documents, ({ id }) => -id);
  for (const item of props.stockItems ?? []) { by(item.warehouses, ({ id }) => id); if (item.warehouses.length > 1) delete item.spec; }
};
const NAMED = /\.(filename|download_url|file_path|url): "[^"]*?(\d+_\w{10}|inspection-card-\d+-\w{16})\.(\w+)" <> "[^"]*?(\d+_\w{10}|inspection-card-\d+-\w{16})\.\3"$/;
const { people, enter, view: seen, step } = visits({ tidy: () => tidy, // Laravel answers every wrong file here with "attach a valid file", as its field is called file.
  other: [NAMED, /errors\.file(\.0)?: "(يجب ألا يتجاوز حجم file \d+ كيلوبايت|صيغة ملف file غير مدعومة)\." <> "يرجى إرفاق ملف صالح في file\."$/, /^\.cache: .*no-store.* <> "no-cache, private"$/, /time_ago: /, /props\.stats\.(active|total)_clients: /],
  hidden: [/^\.body\.props\.contracts\.\d+\.(client|party_context_label|party_display_name)$/, /^\.body\.props\.edit_form\.client\.(assignee|branch|helpers|lead_status|lead_sub_status|qualifier|\w+_count)$/] });
test('sign in', async () => { await enter('super', 'admin', 'crmboss', 'salesa', 'moda', 'engineer', 'two', 'three', 'accounts', 'secretary', 'surveyor', 'clientsonly', 'worker', 'eraser', 'cashier', 'blinderaser', 'finboss', 'matother', 'crmbranch'); });
const view = (t, who, path, mode) => seen(t, who, path, mode, tidy);
const go = (t, who, method, id, path, body, more) => step(t, who, method, `/leads/${id}${path}`, body, { referer: `/leads/${id}`, look: `/leads/${id}`, ...more });
const finish = (t, who, id, body, more) => go(t, who, 'POST', id, '/workflow/complete', body, more);
const { pdf: PDF, png: PNG, text: TEXT } = FILES;

part('completing', async (t) => {
  for (const body of [{ stage: 'gone' }, { stage: 'booking' }, { stage: 'data', visit_at: 'x', visit_location: 'x'.repeat(2049) }, { stage: 'data' }]) await finish(t, 'moda', 201, body);
  for (const who of ['worker', 'salesa', 'clientsonly']) await finish(t, who, 801, { stage: 'data' }, { look: '/leads' });
  await finish(t, 'moda', 801, { stage: 'data' }, { look: '/leads' }); await finish(t, 'crmboss', 801, { stage: 'data' }); await finish(t, 'super', 801, { stage: 'visit' });
  await finish(t, 'salesa', 202, { stage: 'booking' }); await finish(t, 'salesa', 202, { stage: 'booking', visit_at: '2027-01-02 10:30' }); await go(t, 'salesa', 'POST', 202, '/workflow/fields', { stage: 'booking', values: { f_book0001: 'اتفقنا' } });
  await finish(t, 'salesa', 202, { stage: 'booking', visit_at: '2027-01-02 25:30' }); await finish(t, 'salesa', 202, { visit_at: '2027-01-02 10:30', visit_location: 'مدينة نصر' }, { look: '/leads' });
  await finish(t, 'engineer', 202, {}); await finish(t, 'engineer', 203, { stage: 'visit' }); await finish(t, 'engineer', 216, { stage: 'visit' });
  await finish(t, 'secretary', 205, { stage: 'meeting' }); await finish(t, 'accounts', 206, { stage: 'price3d' }); await finish(t, 'three', 207, { stage: 'design3d' });
  await finish(t, 'accounts', 209, { stage: 'boq_pricing' }); await finish(t, 'accounts', 210, { stage: 'offer' }); await finish(t, 'accounts', 803, { stage: 'offer' }); await finish(t, 'accounts', 803, { stage: 'offer' }); await finish(t, 'super', 211, {}); await finish(t, 'super', 213, {}); await finish(t, 'super', 218, {}); await finish(t, 'super', 9999, {});
});
part('office', async (t) => {
  const end = (who, id, body, look = '/technical-office') => step(t, who, 'POST', `/technical-office/${id}/complete`, body, { referer: '/technical-office', look });
  for (const [who, id, body] of [['worker', 701, {}], ['surveyor', 701, {}], ['surveyor', 702, {}], ['surveyor', 703, {}], ['surveyor', 706, {}]]) await end(who, id, body);
  both("update client_materials set availability='available' where client_id in (701,705)");
  await end('surveyor', 701, { return: 'journey' }); await end('super', 705, {}, '/leads/705'); await end('super', 705, { return: 'https://elsewhere.test' });
});
part('fields', async (t) => {
  const save = (who, id, stage, body, files) => go(t, who, 'POST', id, '/workflow/fields', { stage, ...body }, { files });
  const values = (more) => ({ values: { f_when0001: '2027-01-05 10:00', f_numb0001: '12.5', f_cash0001: '300.50', f_tick0001: true, f_pick0001: 'أحمر', f_site0001: 'هنا', f_link0001: 'https://a.test/x', f_word0001: ' كلمة ', ...more } });
  for (const [who, stage, body] of [['worker', 'design2d', values()], ['two', undefined, values()], ['two', 'gone', values()], ['two', 'design3d', values()], ['three', 'design2d', values()], ['clientsonly', 'design2d', values()],
    ['two', 'design2d', values({ f_when0001: '2027-01-05', f_numb0001: 'x', f_cash0001: '-1', f_tick0001: 'x', f_pick0001: 'أخضر', f_site0001: 'x'.repeat(2049), f_link0001: 'ftp://a.test', f_word0001: 'x'.repeat(5001) })], ['two', 'design2d', values({ f_cash0001: '1.555', f_numb0001: '9999999999999', f_link0001: 'words' })],
    ['two', 'design2d', values({ f_cash0001: 'x', f_word0001: ['a'] })], ['two', 'design2d', values({ f_cash0001: '99999999999' })], ['two', 'design2d', { remove: 'x', files: { f_file0001: 'x' } }], ['two', 'design2d', { remove: ['x'], files: { f_file0001: ['x'] } }], ['two', 'design2d', values()], ['two', 'design2d', { values: { f_cash0001: '300.5', f_pick0001: null } }], ['two', 'design2d', { values: { f_cash0001: 310, f_none0001: 'x' } }], ['two', 'design2d', {}]]) await save(who, 204, stage, body);
  await finish(t, 'two', 204, { stage: 'design2d' });
  const at = (name) => `files[${name}][]`;
  await save('two', 204, 'design2d', {}, { [at('f_file0001')]: ['bad.exe', TEXT] }); await save('two', 204, 'design2d', {}, { [at('f_film0001')]: ['film.pdf', PDF] });
  await save('two', 204, 'design2d', {}, { [at('f_file0001')]: Array.from({ length: 11 }, (_, i) => [`n${i}.png`, PNG]) });
  await save('two', 204, 'design2d', { 'values[f_word0001]': 'مع ملفات' }, { [at('f_file0001')]: [['صورة أولى.png', PNG], ['plan.dwg', 'AC1027 drawing']], [at('f_film0001')]: ['film.mp4', TEXT] });
  await go(t, 'two', 'POST', 204, '/workflow/fields', { stage: 'design2d', remove: [6001, 'x'] }); await save('two', 204, 'design2d', { remove: [6001] });
  await finish(t, 'two', 204, { stage: 'design2d' }); await save('super', 204, 'design2d', values());
  await save('accounts', 210, 'offer', {}, { [at('f_offr0001')]: ['offer.pdf', PDF] }); await view(t, 'clientsonly', '/leads/210'); await view(t, 'worker', '/leads/210');
});
part('money', async (t) => {
  const pay = (who, id, body) => go(t, who, 'POST', id, '/workflow/price3d-paid', body);
  for (const [who, body] of [['worker', { amount: 7000 }], ['engineer', { amount: 7000 }], ['cashier', {}], ['cashier', { amount: 'x', payment_method: 'x', bank_account_id: 'x' }], ['cashier', { amount: 7000, payment_method: 'instapay' }], ['cashier', { amount: 7000, payment_method: 'instapay', bank_account_id: 304 }], ['cashier', { amount: 7000, payment_method: 'instapay', bank_account_id: 201 }],
    ['cashier', { amount: 7000, bank_account_id: 203 }], ['cashier', { amount: 6999.99 }], ['cashier', { amount: '7000.00', payment_method: 'instapay', bank_account_id: 302 }], ['cashier', { amount: 7000 }]]) await pay(who, 206, body);
  await pay('cashier', 205, { amount: 5 }); await finish(t, 'cashier', 206, { stage: 'price3d' });
  const queue = '/finance/workflow-queue';
  const take = (who, path, body) => step(t, who, 'POST', `/finance/${path}/confirm`, body, { referer: queue });
  for (const [who, id, body] of [['worker', 806, { amount: 600 }], ['blinderaser', 806, { amount: 600 }], ['cashier', 806, {}], ['cashier', 806, { amount: 601 }], ['cashier', 806, { amount: 600, payment_method: 'cash' }], ['cashier', 806, { amount: 600 }], ['cashier', 807, { amount: 600 }], ['cashier', 808, { amount: 0 }], ['cashier', 808, { amount: 6500.5, payment_method: 'cheque', bank_account_id: 302 }],
    ['cashier', 803, { amount: 450.5, bank_account_id: 201 }], ['finboss', 803, { amount: 450.5 }], ['cashier', 9999, { amount: 5 }]]) await take(who, `visit-fees/${id}`, body);
  for (const [who, path, body] of [['worker', '811/f_aaaaaaaa', { amount: 950.25 }], ['cashier', '810/f_aaaaaaaa', { amount: 800 }], ['cashier', '811/f_bbbbbbbb', { amount: 950.25 }], ['cashier', '811/f_aaaaaaaa', { amount: 950 }], ['cashier', '811/f_aaaaaaaa', { amount: '950.25' }], ['cashier', '811/f_aaaaaaaa', { amount: 950.25 }], ['cashier', '811/gone', { amount: 1 }]]) await take(who, `stage-amounts/${path}`, body);
  await go(t, 'secretary', 'POST', 809, '/workflow/fields', { stage: 'meeting', values: { f_aaaaaaaa: 1000 } }); await go(t, 'secretary', 'POST', 809, '/workflow/fields', { stage: 'meeting', values: { f_aaaaaaaa: 950.25 } });
  await finish(t, 'secretary', 809, { stage: 'meeting' });
});
const card = { client_name: 'اسم آخر', visit_at: '2026-12-31 14:05', visit_to: '16:00', engineer_name: 'م. سعيد', engineer_phone: '0100', bullets: ' بند أول \n\n<b>بند</b>\r\nثالث ', delivery_text: '', address: 'شارع <b>النيل</b>' };
/** The words of the PDFs: both files are drawn by the same browser, so what they say is what must agree. */
part('card', async (t) => {
  const save = (who, id, body) => go(t, who, 'POST', id, '/inspection-card', body, { mode: 'json', look: `/leads/${id}/inspection-card` });
  for (const [who, id, body] of [['worker', 802, card], ['two', 802, card], ['engineer', 802, { client_name: 'x'.repeat(121), visit_at: 'x', visit_to: '25:00', bullets: 'x'.repeat(1001), generate: 'x', location: ['a'] }], ['engineer', 802, { ...card, engineer_name: null, engineer_phone: null }], ['super', 201, card], ['super', 9999, card]]) await save(who, id, body);
  await finish(t, 'engineer', 802, { stage: 'visit' }); await save('engineer', 802, card); await save('engineer', 802, { ...card, generate: true });
  for (const who of ['engineer', 'super', 'worker', 'two', 'accounts']) {
    await t.test(`the PDF as ${who}`, async () => {
      const [a, b] = await Promise.all(people[who].map((visitor) => visitor.send('GET', '/leads/802/inspection-card/pdf', { mode: 'html' })));
      assert.deepEqual([b.status, b.type, b.cache, b.location], [a.status, a.type, a.cache, a.location]);
      if (a.status === 200) assert.ok(b.body.startsWith('%PDF-') && Math.abs(a.body.length / b.body.length - 1) < 0.02, `${a.body.length} <> ${b.body.length}`);
    });
  }
  await finish(t, 'engineer', 802, { stage: 'visit' }, { look: '/leads' }); await new Promise((done) => setTimeout(done, 9000)); await view(t, 'super', '/leads/802');
});
part('files', async (t) => {
  const send = (who, id, body, sent, more) => go(t, who, 'POST', id, '/documents', body, { files: { file: sent }, ...more });
  for (const [who, id, body, sent] of [['worker', 216, {}, ['a.pdf', PDF]], ['super', 216, {}, ['a.txt', TEXT]], ['super', 216, {}, ['a.pdf', TEXT]], ['super', 216, {}, ['a.exe', PNG]], ['super', 216, { name: 'x'.repeat(256), file_type: 'x'.repeat(51), notes: 'x'.repeat(5001), renew_at: 'x' }, ['a.pdf', PDF]],
    ['super', 216, {}, ['big.pdf', PDF + ' '.repeat(10_300 * 1024)]], ['super', 216, { name: 'اسم الملف', notes: 'ملاحظة', renew_at: '2027-05-01' }, ['ملف عربي.pdf', PDF]], ['accounts', 216, {}, ['b.png', PNG]], ['clientsonly', 216, { file_type: '' }, ['c.pdf', PDF]],
    ['two', 204, { file_type: '2d' }, ['plan.dwg', 'AC1027 drawing']], ['two', 204, { file_type: '2d' }, ['plan.exe', TEXT]], ['two', 204, { file_type: 'فيديو' }, ['film.mp4', TEXT]], ['two', 204, { file_type: 'تصميم 3D' }, ['three.png', PNG]], ['three', 204, { file_type: '2d' }, ['three.png', PNG]], ['engineer', 203, { file_type: 'معاينة' }, ['v.jpg', FILES.jpg]],
    ['crmboss', 204, { file_type: 'معاينة' }, ['v.jpg', FILES.jpg]], ['clientsonly', 210, { file_type: 'العرض' }, ['v.pdf', PDF]], ['surveyor', 701, { file_type: 'حصر الخامات' }, ['v.pdf', PDF]], ['surveyor', 701, { file_type: '2d' }, ['v.pdf', PDF]], ['surveyor', 701, {}, ['v.pdf', PDF]], ['super', 218, {}, ['v.pdf', PDF]], ['super', 213, { file_type: '3d' }, ['v.glb', TEXT]], ['salesa', 211, {}, ['v.pdf', PDF]]]) await send(who, id, body, sent);
  await send('super', 216, {}, ['j.pdf', PDF], { mode: 'json' }); await send('super', 216, {}, ['j.txt', TEXT], { mode: 'json' }); await go(t, 'super', 'POST', 216, '/documents', { name: 'x' }); await go(t, 'super', 'POST', 216, '/documents', { file: 'x' });
  const change = (who, id, doc, body, mode) => go(t, who, 'PATCH', id, `/documents/${doc}`, body, { mode });
  for (const [who, id, doc, body] of [['worker', 216, 206, {}], ['crmboss', 204, 206, {}], ['crmboss', 216, 9999, {}], ['crmboss', 216, 206, { renew_at: 'x', renewal_title: 'x'.repeat(256), reset_renewal_notifications: 'x' }], ['crmboss', 216, 206, { renew_at: '2027-03-01', renewal_title: 'تجديد العقد', renewal_description: ' وصف ' }], ['crmboss', 216, 206, { renew_at: '2027-04-02', reset_renewal_notifications: true }],
    ['crmboss', 204, 802, { renew_at: '2027-04-03' }]]) await change(who, id, doc, body);
  await change('crmboss', 204, 802, { renew_at: '2027-04-04' }, 'html'); await view(t, 'crmboss', '/calendar/events?end=2027-05-01&start=2027-03-01', 'json'); await change('crmboss', 216, 206, { renew_at: null });
  for (const [who, id, doc] of [['worker', 204, 802], ['crmboss', 216, 802], ['crmboss', 204, 802], ['crmboss', 204, 802], ['clientsonly', 210, 804], ['two', 204, 801], ['crmboss', 204, 801], ['crmboss', 216, 206]]) await go(t, who, 'DELETE', id, `/documents/${doc}`);
});
part('deleting', async (t) => {
  const list = { referer: '/leads', look: '/leads' };
  for (const [who, id] of [['worker', 213], ['clientsonly', 213], ['crmboss', 213], ['eraser', 210], ['eraser', 218], ['eraser', 9999], ['eraser', 217], ['eraser', 805], ['blinderaser', 201], ['eraser', 213]]) await go(t, who, 'DELETE', id, '', undefined, list);
  for (const body of [{}, { ids: 'x' }, { ids: ['x'] }, { ids: [202, 211] }, { ids: [202, 203, 218, 9999] }]) await step(t, 'eraser', 'DELETE', '/leads/bulk', body, list);
  await step(t, 'clientsonly', 'DELETE', '/leads/bulk', { ids: [204] }, list);
  for (const [who, id] of [['worker', 804], ['clientsonly', 804], ['eraser', 806], ['eraser', 9999], ['eraser', 804], ['eraser', 805], ['eraser', 217], ['eraser', 204]]) await go(t, who, 'POST', id, '/restore', undefined, list);
  for (const [who, id] of [['worker', 217], ['eraser', 810], ['eraser', 806], ['eraser', 203], ['eraser', 217]]) await go(t, who, 'DELETE', id, '/force-delete', undefined, list);
  await view(t, 'super', '/leads/805'); await view(t, 'super', '/system/trash?type=clients');
});

const nest = (who) => people[who][1];
if (process.env.ONLY === 'better') part('better', async (t) => {
  await t.test('money pressed for twice at once is taken once', async () => {
    await Promise.all([1, 2, 3].map(() => nest('cashier').send('POST', '/finance/visit-fees/806/confirm', { body: { amount: 600 } })));
    assert.equal(sql(NEST_DB, "select count(*), sum(amount) from payments where idempotency_key='visit-fee-806'"), '1|600.00');
    assert.equal(sql(NEST_DB, "select count(*) from journal_entries where reference_type = 'payment' and reference_id in (select id from payments where idempotency_key='visit-fee-806')"), '1');
  });
  await t.test('a client deleted for good leaves nothing reserved', async () => {
    for (const [method, path] of [['POST', 'restore'], ['DELETE', 'force-delete']]) { assert.equal((await nest('eraser').send(method, `/leads/804/${path}`)).status, method === 'POST' ? 302 : 303); assert.equal(sql(NEST_DB, 'select reserved_quantity from inventory_items where id=701'), method === 'POST' ? '45' : '20'); }
  });
  await t.test('another company reaches nothing of it', async () => {
    const other = nest('matother');
    for (const [method, path, body] of [['POST', '/leads/801/workflow/complete', { stage: 'data' }], ['POST', '/leads/204/workflow/fields', { stage: 'design2d' }], ['POST', '/leads/802/inspection-card', card], ['GET', '/leads/802/inspection-card/pdf'], ['PATCH', '/leads/216/documents/206', {}], ['DELETE', '/leads/216/documents/206'], ['DELETE', '/leads/213'], ['POST', '/leads/810/restore'], ['DELETE', '/leads/810/force-delete'], ['POST', '/finance/visit-fees/806/confirm', { amount: 600 }], ['POST', '/finance/stage-amounts/811/f_aaaaaaaa/confirm', { amount: 950.25 }]]) assert.equal((await other.send(method, path, { body })).status, 404, `${method} ${path}`);
    assert.equal(sql(NEST_DB, "select count(*) from clients where id in (801,213) and deleted_at is null"), '2');
  });
  await t.test('a page under the name of a picture or a document is not served as a page', async () => {
    const answer = await nest('super').send('POST', '/leads/216/documents', { files: { file: ['a.html', PDF] } }); assert.equal(answer.status, 302);
    assert.match(sql(NEST_DB, 'select file_path from client_documents order by id desc limit 1'), /\.pdf$/);
  });
  await t.test('a refused form leaves no file behind', async () => {
    const before = sql(NEST_DB, 'select count(*) from client_documents');
    await nest('two').send('POST', '/leads/204/workflow/fields', { body: { stage: 'design2d', 'values[f_cash0001]': 'x' }, files: { 'files[f_file0001][]': ['a.png', PNG] } });
    assert.equal(sql(NEST_DB, 'select count(*) from client_documents'), before);
  });
});
if (process.env.ONLY !== 'better') sameRows({
  clients: 'select id,tenant_id,name,status,lead_status_id,assigned_to,visit_location,sort_order,deleted_at is null from clients order by id',
  assignments: "select tenant_id,client_id,stage,user_id,completed_at is null,(meta::jsonb - 'fee_confirmed_at' - 'paid_at'),meta->>'fee_confirmed_at' is null,meta->>'paid_at' is null from client_assignments order by id",
  activities: "select client_id,user_id,action,description,old_value,new_value,subject_type,subject_id from client_activities where id>5000 order by id",
  // Laravel writes no company on the files.
  documents: "select id,coalesce(tenant_id,1),client_id,name,original_filename,regexp_replace(filename,'\\d{9,}_\\w{10}|-\\w{16}\\.','R'),regexp_replace(file_path,'\\d{9,}_\\w{10}|-\\w{16}\\.','R'),case when mime_type='application/pdf' and file_type='بطاقة معاينة' then 0 else file_size end,mime_type,file_type,uploaded_by,notes,renew_at,renewal_title,renewal_description,calendar_event_id from client_documents order by id",
  events: "select id,tenant_id,title,regexp_replace(description,'127.0.0.1:[0-9]+','P'),type,start_date,end_date,color,all_day,user_id,is_public,client_document_id,deleted_at is null from calendar_events order by id",
  materials: 'select id,client_id,name,availability,available_qty,reserved_qty from client_materials order by id', stock: 'select id,quantity,reserved_quantity from inventory_items order by id',
  payments: 'select id,tenant_id,client_id,client_name,amount,currency,status,payment_method,bank_account_id,payment_date,description,fiscal_period_id,idempotency_key,created_by,payment_number,invoice_id from payments order by id',
  entries: 'select e.reference_type,e.reference_id,e.description,e.status,l.account_id,l.debit_amount,l.credit_amount from journal_entries e join journal_entry_lines l on l.journal_entry_id=e.id where e.id>5000 order by l.id', banks: 'select id,balance from bank_accounts order by id', NOTIFICATIONS,
});
