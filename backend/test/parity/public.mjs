// The website as visitors see it, and the two forms they send. Needs seed-public.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, pair, same, sql } from './visitors.mjs';

// Laravel cuts an Arabic letter in half at the start of an area's name, and loses it.
const AREAS = ['المعادي، القاهرة', 'الجيزة', '؟؟؟', 'فيصل، الجيزة', 'طنطا، الغربية', '؟؟، ؟؟؟'];
const cut = { test: (line) => {
  const [, nest, laravel] = /^\.body\.props\.(?:seo|jsonLdGraph)\S*: "(.*?)"? <> "(.*?)"?$/s.exec(line) ?? [];
  if (!nest || !laravel) return false;
  const lost = AREAS.reduce((text, area) => text.replaceAll(new RegExp(`(?<![،؟] ?)${area}`, 'g'), area.slice(1)), nest);
  return lost !== nest && ((all) => all.startsWith(lost) || lost.startsWith(all))(laravel.replaceAll('?', '').replaceAll('\uFFFD', ''));
} };
// Laravel lets anyone on the way keep the data of someone signed in.
const kept = /^\.cache: "no-cache, private" <> "max-age=\d+, public, stale-while-revalidate=\d+"$/;
// Laravel sorts the words of the address it gives back.
const sorted = (url) => url.split(/[?&]/).sort().join();
const sameUrl = { test: (line) => { const [, nest, laravel] = /^\.body\.url: "(.*)" <> "(.*)"$/.exec(line) ?? []; return Boolean(nest) && sorted(nest) === sorted(laravel); } };
const { people, enter, view } = visits({
  // An old service gets its address while the page is made, and Laravel then sends the time too. No page reads it.
  hidden: [/^\.body\.props\.services\.\d+\.updated_at$/],
  other: [
    /^\.body\.props\.adaptive_ux\.suggestions/, cut, kept, sameUrl,
    // Where Laravel answers with a bare page of its own, NestJS shows the "not found" screen of the system.
    /^\.body: \{"clearHistory":false,"component":"errors\/UnifiedErrorPage".* <> "<!DOCTYPE html>/s, /^\.shell: \["<!DOCTYPE html>.* <> null$/s,
    // Laravel keeps the contact details for ten minutes, also when they were changed behind its back.
    /^\.body\.props\.footer_contact_infos\.\d+: undefined <> /,
    // The name of the articles right after its first row is made.
    /^\.body\.props\.blog_section\.section_label: "المقالات" <> "مقالات الموقع"$/,
  ],
});
// Laravel names every rule a field breaks and counts them; the forms show the first of each. It counts a minute from the first form.
const formDifferences = (found) => found.filter((line) => !/^\.body\.errors\.\w+\.1: undefined <> |^\.body\.message: "(.*) \(and \d+ more errors?\)" <> "\1 \(and \d+ more errors?\)"$|^\.retry: "60" <> "\d+"$|^\.body: "<!DOCTYPE html><html dir=\\"rtl\\".*عدد ال/s.test(line));
const SIGNED = ['worker', 'publisher', 'neighbour', 'super', 'salesa'];
test('sign in', async () => { await enter(...SIGNED, 'closing'); people.guest = pair(); });
const read = async (t, paths, modes = ['html', 'inertia'], who = ['guest', ...SIGNED]) => { for (const path of paths) for (const name of who) for (const mode of modes) await view(t, name, path, mode); };

part('home', (t) => read(t, ['/', '/?x=1']));
part('empty', async (t) => {
  // The first visitor of a new website makes its settings.
  both('truncate site_contact_infos, site_services, article_leads, resource_articles, landing_trusted_partners, landing_stats, landing_feature_items, landing_process_steps, blog_section_settings, landing_about_settings, landing_stat_section_settings, landing_footer_settings, landing_trust_settings');
  // NestJS keeps the page layout for half a minute.
  await new Promise((done) => setTimeout(done, 31_000));
  await read(t, ['/', '/services', '/locations', '/resources', '/robots.txt'], ['html', 'inertia'], ['guest', 'worker']);
});
part('services', (t) => read(t, ['/services', '/services/tax-returns', '/services/consulting', '/services/with-meta', '/services/closed', '/services/nothing'], undefined, ['guest', 'worker', 'neighbour']));
part('locations', (t) => read(t, ['/locations', '/locations/maadi-cairo', '/locations/nasr-city', '/locations/maadi-cairo/consulting', '/locations/maadi-cairo/with-meta', '/locations/nasr-city/tax-returns', '/locations/nothing', '/locations/nothing/consulting', '/locations/maadi-cairo/closed'], undefined, ['guest', 'worker']));
part('articles', async (t) => {
  await read(t, ['/resources', '/resources/one', '/resources/four', '/resources/paid-a', '/resources/paid-b', '/resources/no-price', '/resources/two', '/resources/later', '/resources/nothing'], undefined, ['guest', 'worker']);
  for (const query of ['category=محاسبة', 'category=', 'category=x', 'price=free', 'price=paid', 'price=paid&price_min=100', 'price=paid&price_max=100.5', 'price=paid&price_min=x&price_max=', 'price=free&price_min=9', 'price=x', 'q=PAID', 'q= خاص ', 'q=%25', 'tag=vat', 'tag=ضرائب',
    'sort=oldest', 'sort=title_asc', 'sort=price_asc', 'sort=price_desc', 'sort=x', 'sort=', 'category=محاسبة&price=paid&q=a&tag=VAT&sort=oldest']) await view(t, 'guest', `/resources?${query}`);
});
part('search', (t) => read(t, ['/sitemap.xml', '/robots.txt'], ['html'], ['guest', 'worker']));
part('closed', async (t) => {
  both("update users set status='inactive' where name='closing'");
  await read(t, ['/services'], ['html'], ['closing']); await read(t, ['/services', '/'], ['html'], ['closing']);
});

const [CONTACT, long] = ['/landing/contact', (n) => 'ا'.repeat(n)];
const register = (slug) => `/resources/${slug}/register`;
/** Everyone has ten forms a minute, so each group of forms has a visitor of its own. */
const forms = async (t, who, list) => { for (const [path, body, mode = 'json'] of list) await t.test(`POST ${path} ${JSON.stringify(body).slice(0, 120)} ${mode} as ${who}`, async () => {
  if (who === 'guest') await same(people.guest, 'GET', '/', { allow: () => [] });
  await same(people[who], 'POST', path, { body, mode, allow: formDifferences, headers: (v) => ({ Referer: `${v.base}/resources/paid-a` }) });
  await new Promise((done) => setTimeout(done, 1000 - (Date.now() % 1000)));
}); };
const good = { name: ' زائر جديد ', phone: '٠١٠٩٩٩٩٠٠٠١', message: ' عايز عرض سعر ' };
part('contact', async (t) => {
  await forms(t, 'guest', [[CONTACT, {}], [CONTACT, { name: long(256), phone: long(31), message: long(2001) }, 'html'], [CONTACT, { name: 5, phone: 5, message: [] }], [CONTACT, good], [CONTACT, { ...good, phone: '+20 109 999 0001', name: 'اسم تاني' }, 'html'],
    [CONTACT, { ...good, phone: '12' }], [CONTACT, { ...good, phone: '01000000201', name: 'عميل بيانات', message: 'سؤال' }, 'inertia']]);
  await forms(t, 'worker', [[CONTACT, { ...good, phone: '01088880001' }], [CONTACT, { ...good, phone: '01000000203' }]]);
  await forms(t, 'salesa', [[CONTACT, { ...good, phone: '01088880002' }], [CONTACT, { ...good, phone: '01000000204' }]]);
  await forms(t, 'neighbour', [[CONTACT, { ...good, phone: '01088880003' }]]);
  // Laravel tells the staff of every company in the database about this client. See "better".
  both(`delete from notifications n using clients c where c.tenant_id = 2 and n.data::text ~ ('/' || c.id || '"')`);
});
part('register', async (t) => {
  const body = { name: 'مهتم', phone: '01077770001', email: 'New@Parity.test', message: '' };
  await forms(t, 'guest', [[register('paid-a'), {}], [register('paid-a'), { name: long(181), phone: '123', email: 'x', message: long(1001) }], [register('paid-a'), { name: 5, phone: 5, email: 5 }], [register('paid-a'), body], [register('paid-b'), { ...body, phone: '01077770002', message: 'تاني' }],
    [register('no-price'), body], [register('later'), body], [register('nothing'), body]]);
  await forms(t, 'publisher', [[register('paid-a'), { name: 'بلا بريد', phone: '01077770003' }], [register('paid-a'), { ...body, email: 'c201@x.test', phone: '01077770004' }], [register('paid-a'), { name: 'x' }, 'html']]);
});
part('limit', async (t) => {
  await forms(t, 'guest', [...Array(10).fill([CONTACT, {}]), [CONTACT, good], [register('paid-a'), good], [CONTACT, good, 'html']]);
  await forms(t, 'worker', [[CONTACT, {}]]);
});

// Meant to differ from Laravel, so it runs alone.
if (process.env.ONLY?.includes('better')) part('better', async (t) => {
  const [, nest] = people.guest;
  await t.test('an area keeps its first letter', async () => {
    const { seo } = (await nest.send('GET', '/locations/maadi-cairo')).body.props;
    assert.match(seo.title, / في المعادي، القاهرة$/);
  });
  await t.test('nobody else may keep the data of someone signed in', async () => {
    for (const mode of ['html', 'inertia']) assert.doesNotMatch((await people.worker[1].send('GET', '/', { mode })).cache, /public/);
  });
  await t.test('many first visits at once make one row of settings', async () => {
    sql(NEST_DB, 'truncate landing_about_settings, landing_stat_section_settings, blog_section_settings');
    const answers = await Promise.all(Array(8).fill('/').concat(Array(8).fill('/resources')).map((path) => nest.send('GET', path)));
    assert.deepEqual(answers.map(({ status }) => status), Array(16).fill(200));
    assert.equal(sql(NEST_DB, 'select (select count(*) from landing_about_settings),(select count(*) from landing_stat_section_settings),(select count(*) from blog_section_settings)'), '1|1|1');
  });
  await t.test('an address longer than its column does not lose the form', async () => {
    await nest.send('GET', '/');
    const answer = await nest.send('POST', register('paid-a'), { mode: 'json', body: { name: 'x', phone: '0107777999' }, headers: { Referer: `${nest.base}/?${'a'.repeat(900)}` } });
    assert.equal(answer.status, 200);
  });
  await t.test('a client of one company is not announced to the staff of another', async () => {
    await people.neighbour[1].send('POST', CONTACT, { mode: 'json', body: { ...good, phone: '01088880009' } });
    const client = sql(NEST_DB, "select id from clients where phone='01088880009' and tenant_id=2"); assert.ok(client);
    assert.equal(sql(NEST_DB, `select count(*) from notifications n join users u on u.id=n.notifiable_id where u.tenant_id is distinct from 2 and n.data::text ~ '/${client}"'`), '0');
  });
  await t.test('a visitor of the main company never reaches a client of another', async () => {
    sql(NEST_DB, "update clients set tenant_id=2, phone='01066660001', notes='سر' where id=(select max(id) from clients where tenant_id=1)");
    await nest.send('POST', CONTACT, { mode: 'json', body: { ...good, phone: '01066660001' } });
    assert.equal(sql(NEST_DB, "select string_agg(tenant_id||':'||notes, ',' order by tenant_id) from clients where phone='01066660001'"), '1:عايز عرض سعر,2:سر');
  });
});
else sameRows({
  // Laravel adds a row of settings for every visitor of an empty website, each with a number of its own.
  settings: "select to_jsonb(a)-'id'-'created_at'-'updated_at' from (select * from landing_about_settings order by id limit 1) a union all select to_jsonb(s)-'id'-'created_at'-'updated_at' from (select * from landing_stat_section_settings order by id limit 1) s union all select to_jsonb(b)-'created_at'-'updated_at' from blog_section_settings b", services: 'select id,slug from site_services',
  views: 'select id,views_count from resource_articles', messages: 'select name,email,phone,message from landing_contacts', leads: "select resource_article_id,name,email,phone,message,regexp_replace(source_url,':[0-9]+','') from article_leads",
  clients: 'select id,tenant_id,branch_id,name,email,phone,source,notes,status,lead_status_id,assigned_to,sort_order,created_at is null from clients', log: 'select client_id,user_id,action,description,old_value,new_value from client_activities',
  journeys: 'select tenant_id,client_id,stage,user_id,completed_at is null,meta::text from client_assignments', notifications: NOTIFICATIONS, audit: "select model_type,model_id,action,user_id from audit_logs",
});
