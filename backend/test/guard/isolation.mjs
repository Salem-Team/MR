// Two companies in one database. Every table gets one row of each company under a number that is the same in all tables, so any address can be asked
// for "the other company's row" without knowing which table it reads. The answer must be the very one given for a row that does not exist.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createRequire } from 'node:module';
import { Browser, each, rows, sql } from './browser.mjs';

const { routes } = createRequire(import.meta.url)('../../dist/test/routes.js');
const [THEIRS, OURS, NOBODYS] = [900000001, 900000002, 900000003];
const [OUR_COMPANY, THEIR_COMPANY] = [1, 2];

const columns = Object.groupBy(rows(`select c.table_name as "table", c.column_name as name, c.data_type as type, c.character_maximum_length as size, c.is_nullable = 'YES' as empty,
  exists (select 1 from pg_index i join pg_attribute a on a.attrelid = i.indrelid and a.attnum = any (i.indkey) where i.indisunique and not i.indisprimary and i.indrelid = format('public.%I', c.table_name)::regclass and a.attname = c.column_name) as single,
  (select k.confrelid::regclass::text from pg_constraint k join pg_attribute a on a.attrelid = k.conrelid and a.attnum = k.conkey[1] where k.contype = 'f' and k.conrelid = format('public.%I', c.table_name)::regclass and a.attname = c.column_name limit 1) as target
  from information_schema.columns c join information_schema.tables t using (table_schema, table_name) where table_schema = 'public' and table_type = 'BASE TABLE' order by c.ordinal_position`), (c) => c.table);
// Tables that all companies share by design: the public site, the server's own books, sessions.
const SHARED = /^(migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|currencies|tenants|permissions|landing_|site_|blog_|resource_|article_|platform_|system_settings|module_settings|autonomous_|ai_brain|erp_brain|observability_|auth_audit|password_reset|voucher_counters|api_refresh|personal_access)/;
const pointsAt = (c) => c.type === 'bigint' && c.name !== 'id' && c.name !== 'tenant_id' && (c.target ? !SHARED.test(c.target) : /_id$/.test(c.name) && !/^(model|reference|subject|entity|party|approvable|notifiable|import_legacy|last_\w+_message)_id$/.test(c.name));
const fenced = Object.keys(columns).filter((table) => !SHARED.test(table) && columns[table].some((c) => c.name === 'id' && c.type === 'bigint'));
const copied = [];

/** `shift`: a unique number, such as a period's, has to differ between the copies. */
function plant(table, id, company, shift = false) {
  const value = (c) => {
    const name = `"${c.name}"`;
    if (c.name === 'id') return id;
    if (c.name === 'tenant_id') return company;
    if (c.name === 'deleted_at') return 'null';
    if (table === 'users' && c.name === 'email') return `'guard${id}@parity.test'`;
    if (c.single && /char|text/.test(c.type) && !/type$|^status$/.test(c.name)) return `left('g${id}-' || coalesce(${name}, ''), ${c.size ?? 200})`;
    if (c.single && c.type === 'uuid') return 'gen_random_uuid()';
    if (shift && c.single && /int/.test(c.type) && !pointsAt(c)) return `${name} + ${(id % 10) * 100}`;
    return pointsAt(c) ? `case when ${name} is null then null else ${id} end` : name;
  };
  const list = columns[table].map((c) => `"${c.name}"`).join(', ');
  const own = columns[table].some((c) => c.name === 'tenant_id') ? `tenant_id = ${OUR_COMPANY}` : 'true';
  // The row with most filled in reaches the most code.
  sql(`set session_replication_role = replica; insert into ${table} (${list}) select ${columns[table].map(value).join(', ')} from ${table} t where ${own} and id < ${THEIRS} and ${table === 'users' ? "email = 'superadmin@parity.test' or (email like '%@parity.test' and status = 'active')" : 'true'}
    order by (select count(*) from jsonb_each_text(to_jsonb(t)) where value is not null) desc, id limit 1`);
}
const empower = (id) => sql(`update users set status = 'active', portal_client_id = null, must_change_password = false, two_factor_confirmed_at = null, two_factor_secret = null, role = 'admin', permissions = null where id = ${id};
    insert into user_role (user_id, role_id) select ${id}, id from roles where slug = 'admin' and deleted_at is null order by tenant_id nulls first limit 1;`);
const mark = () => Object.fromEntries(fenced.map((table) => [table, sql(`select string_agg(md5(t::text), ',' order by id) from ${table} t where id = ${THEIRS} or ${columns[table].some((c) => c.name === 'tenant_id') ? `tenant_id = ${THEIR_COMPANY}` : 'false'}`)]));

const skipped = /^\/(logout|login|user\/|user-profile|two-factor|forgot-password|reset-password|nest|signed|broadcasting)/;
const all = routes().filter((r) => !skipped.test(r.path) && !/\/auth\//.test(r.path) && !r.path.includes('*') && ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].includes(r.method) && r.access !== 'panel' && r.access !== 'panel-guest' && !r.path.startsWith('/api/v1/'));
// Params that are a word, not a row.
const WORDS = { tab: ['tasks', 'activity'], type: ['lead_sources', 'client', 'incoming'], key: ['contract'], stage: ['contract'], field: ['price3d'], year: ['2027'], kind: ['clients'], module: ['crm'], slug: ['x'], service: ['x'], token: ['x'] };
const fill = (path, ids) => { let i = 0; return path.replace(/:(\w+)/g, (_, name) => (WORDS[name] ? WORDS[name][0] : ids[Math.min(i++, ids.length - 1)])); };
const numbers = (path) => [...path.matchAll(/:(\w+)/g)].filter(([, name]) => !WORDS[name]).length;
/** The answer without the number that was asked for, tokens and the clock. */
const told = ({ status, location, type, text }) => JSON.stringify([status, location, type, text]).replaceAll(/90000000[123]/g, 'N').replace(/nonce=\\?"[^"]*"|var n = \\?"[^"]*"|csrf[-_]token[^,>]*|\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d(\.\d+)?(Z|\+\d\d:\d\d)?/g, '').replace(/"(timestamp|duration\w*)":"?[^,}]*/g, '');

let us; let them; let before; let marked;
test('a row of each company in every table', async () => {
  for (const table of fenced) for (const [id, company] of [[THEIRS, THEIR_COMPANY], [OURS, OUR_COMPANY]]) { try { plant(table, id, company); } catch { try { plant(table, id, company, true); } catch (error) { console.log(`# ${table}: ${/ERROR.*/.exec(error.message)?.[0]}`); } } }
  for (const id of [THEIRS, OURS]) empower(id);
  copied.push(...fenced.filter((table) => sql(`select count(*) from ${table} where id in (${THEIRS}, ${OURS})`) === '2'));
  const empty = fenced.filter((table) => !copied.includes(table));
  console.log(`# ${copied.length} tables hold a row of each company; ${empty.length} are empty in this database: ${empty.join(' ')}`);
  // They sign in with accounts of their own, as the numbered ones are themselves asked for.
  for (const [id, company] of [[THEIRS + 10, THEIR_COMPANY], [OURS + 10, OUR_COMPANY]]) { plant('users', id, company); empower(id); }
  [us, them] = [await Browser.signIn(`guard${OURS + 10}@parity.test`), await Browser.signIn(`guard${THEIRS + 10}@parity.test`)];
});

test('the same addresses do open for the company that owns the row', async () => {
  const pages = all.filter((r) => r.method === 'GET' && numbers(r.path)); let opened = 0; const faults = [];
  await each(pages, 6, async (r) => { const path = fill(r.path, [THEIRS]); const { status } = await them.send('GET', path); if (status === 200) opened++; else faults.push(`${status} ${path}`); });
  console.log(`# ${opened} of ${pages.length} pages with a number open for their owner`);
  console.log(faults.map((line) => `# ${line}`).join('\n'));
  assert.ok(opened > 50, `only ${opened} of ${pages.length}: the check would prove nothing`);
});

test('another company\'s row answers exactly like one that does not exist', async () => {
  before = mark();
  const wrong = []; let asked = 0;
  const cases = all.filter((r) => numbers(r.path)).flatMap((r) => [[[THEIRS], [NOBODYS]], ...(numbers(r.path) > 1 ? [[[OURS, THEIRS], [OURS, NOBODYS]]] : [])].map((ids) => ({ r, ids })));
  for (const { r, ids: [foreign, missing] } of cases) {
    const body = r.method === 'GET' ? undefined : {};
    const [a, b] = [await us.send(r.method, fill(r.path, foreign), body), await us.send(r.method, fill(r.path, missing), body)];
    asked++; if (a.status === 429 || b.status === 429) throw new Error('Raise the rate limits of the server under test');
    if (told(a) !== told(b)) wrong.push(`${r.method} ${fill(r.path, foreign)}: ${a.status} ${a.text.slice(0, 160)} <> ${b.status} ${b.text.slice(0, 160)}`);
  }
  console.log(`# ${asked} pairs of requests`);
  assert.equal(wrong.length, 0, `\n${wrong.join('\n')}`);
});

test('and nothing of theirs changed', () => {
  const after = mark();
  assert.deepEqual(fenced.filter((table) => before[table] !== after[table]), []);
});

test('no list or report of ours mentions their rows', async () => {
  // Their texts carry a mark that ours cannot have.
  const texts = copied.flatMap((table) => columns[table].filter((c) => /^(name|title|first_name|description|number|invoice_number|code|subject|notes)$/.test(c.name) && /char|text/.test(c.type)).map((c) => [table, c]));
  sql(`set session_replication_role = replica; ${texts.map(([table, c]) => `update ${table} set "${c.name}" = left('ZQX~' || coalesce("${c.name}", ''), ${c.size ?? 200}) where id = ${THEIRS};`).join('\n')}`);
  // Our log holds the addresses we asked for above, their number in them. Only ours go: a row of theirs must still be found.
  sql(`delete from audit_logs where model_type = 'web_request' and user_id = ${OURS + 10}`);
  us = await Browser.signIn(`guard${OURS + 10}@parity.test`);
  const lists = all.filter((r) => r.method === 'GET' && !r.path.includes(':') && !/^\/(ok|ping|health)/.test(r.path)); const wrong = []; let read = 0; const closed = [];
  await each(lists, 6, async (r) => { const { status, text } = await us.send('GET', r.path); if (status === 200) read++; else closed.push(`${status} ${r.path}`); const at = text.indexOf('ZQX~'); if (at >= 0 || text.includes(String(THEIRS))) wrong.push(`${r.path}: ${text.slice(Math.max(0, at - 80), at + 60)}`); });
  marked = mark();
  let seen = 0; await each(lists, 6, async (r) => { if ((await them.send('GET', r.path)).text.includes('ZQX~')) seen++; });
  console.log(`# ${read} lists read, ${seen} of them do show the mark to its owner`);
  console.log(closed.map((line) => `# ${line}`).join('\n'));
  assert.ok(read > 100);
  assert.equal(wrong.length, 0, `\n${wrong.join('\n')}`);
});

test('a form cannot name another company\'s row', async () => {
  // Writing to the books is limited to 120 forms a minute for each person, so several people share the work.
  const people = [];
  for (let id = OURS + 10; id < OURS + 20; id++) { if (id > OURS + 10) { plant('users', id, OUR_COMPANY); empower(id); } people.push(await Browser.signIn(`guard${id}@parity.test`)); }
  const LEADS = { leads: 'clients', employees: 'users', 'chart-of-accounts': 'chart_of_accounts' };
  const tableOf = (path) => path.split('/').filter((s) => s && !s.startsWith(':')).reverse().map((s) => LEADS[s] ?? s.replaceAll('-', '_')).find((s) => copied.includes(s));
  const forms = all.filter((r) => ['POST', 'PUT', 'PATCH'].includes(r.method) && !/import|bulk|destroy/.test(r.path)).map((r) => ({ r, table: tableOf(r.path) })).filter(({ table }) => table && table !== 'tenants');
  const refs = copied.flatMap((table) => columns[table].filter(pointsAt).map((c) => [table, c.name]));
  const watch = refs.filter(([table]) => columns[table].some((c) => c.name === 'tenant_id')).map(([table, name]) => `select '${table}.${name} ' || id from ${table} where tenant_id = ${OUR_COMPANY} and "${name}" = ${THEIRS}`).join(' union all ');
  const crossed = () => sql(watch).split('\n').filter(Boolean);
  const wrong = [...crossed()]; let sent = 0; let taken = 0; const answers = {}; const held = new Set();
  for (const { r, table } of forms) {
    const [own] = rows(`select * from ${table} where id = ${OURS}`);
    const names = columns[table].filter(pointsAt).map((c) => c.name);
    const base = { ...own, id: undefined, tenant_id: undefined };
    for (const name of [null, ...names]) {
      const { status } = await people[sent % people.length].send(r.method, fill(r.path, [OURS]), name ? { ...base, [name]: THEIRS } : base);
      sent++; answers[status] = (answers[status] ?? 0) + 1; if (status === 429) held.add(r.path); if (!name && (status < 400)) taken++;
    }
    for (const line of crossed()) if (!wrong.includes(line)) { wrong.push(line); console.log(`# crossed after ${r.method} ${r.path}: ${line}`); }
  }
  console.log(`# ${sent} forms sent to ${forms.length} addresses, ${taken} of the addresses took the untouched form; ${JSON.stringify(answers)}`);
  assert.equal(wrong.length, 0, `\n${wrong.join('\n')}`);
  // A form that was held back proves nothing.
  assert.deepEqual([...held], []);
});
test('and still nothing of theirs changed', () => {
  const after = mark();
  assert.deepEqual(fenced.filter((table) => marked[table] !== after[table]), []);
});
