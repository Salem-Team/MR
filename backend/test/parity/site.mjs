// The website's screens: each as every kind of user, every change, and the rows it left. Needs seed-site.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, part, sameRows, visits } from './steps.mjs';
import { NEST_DB, sql } from './visitors.mjs';

const inOrder = (body) => { if (body?.component === 'SiteResourceArticles/Index') body.props.items.sort((a, b) => a.id - b.id); };
const { people, enter, view, step } = visits({ tidy: () => inOrder, other: [
  /^\.body\.props\.(partners\.\d+\.logo_url|items\.\d+\.cover_image(_url)?): "(\/storage\/)?(landing\/trusted-partners|articles\/covers)\/\w{40}\./, /^\.body\.props\.(flash\.)?errors\.faq_json\.\d+\.\w+(\.0)?: "faq_json\.\d\.\w+ مطلوب\."/,
  /^\.body\.props\.adaptive_ux\.suggestions/,
  // Laravel names every rule a field breaks. The screens show the first, which is the same here. And it shows the new name of the articles from the second page on.
  /^\.body\.props\.flash\.errors\.\w+\.1: undefined <> /, /^\.body\.props\.blog_section\.section_label: "المقالات" <> "مقالات الموقع"$/,
] });
const ALL = ['publisher', 'reader', 'adder', 'fixer', 'eraser', 'caller', 'neighbour', 'super', 'worker'];
test('sign in', () => enter(...ALL));
const at = (t, home) => (who, method, path, body, look = home) => step(t, who, method, path, body, { referer: home, look });
// Articles that are not published come last, as on MySQL. Laravel on PostgreSQL puts them first.
const byId = (body) => { if (body?.component === 'SiteResourceArticles/Index') body.props.items.sort((a, b) => a.id - b.id); };
// Someone without permission learns that first, where Laravel first says that the row does not exist.
const everyone = async (t, home, paths) => { for (const who of ALL) for (const path of paths) if (!path.includes('99999') || who === 'publisher' || who === 'super') await view(t, who, home + path, 'inertia', byId); };
const long = (n) => 'ا'.repeat(n);

const INFOS = '/site/contact-infos';
part('infos', async (t) => {
  await everyone(t, INFOS, ['', '/create', '/503/edit', '/99999/edit']);
  for (const mode of ['html', 'json']) await view(t, 'publisher', INFOS, mode);
  const go = at(t, INFOS);
  const branch = { type: 'branch', label: 'فرع جديد', value: 'شارع التحرير', value_extra: '', slug: '', locality: 'الدقي', governorate: 'الجيزة', telephone: '02', sort_order: 1, is_active: true };
  for (const who of ['reader', 'fixer', 'eraser', 'worker']) await go(who, 'POST', INFOS, branch);
  for (const body of [{}, { type: 'x', value: 5 }, { ...branch, slug: 'Bad Slug!' }, { ...branch, slug: 'maadi-cairo' }, { ...branch, slug: 'a--b' }, { ...branch, slug: 5 }, { ...branch, sort_order: -1 }, { ...branch, sort_order: 'x', is_active: 'x' }, { ...branch, label: long(121), value: long(2001), value_extra: long(2001), locality: long(121), governorate: long(121), telephone: long(41) }]) await go('publisher', 'POST', INFOS, body);
  for (const body of [branch, branch, branch, { ...branch, slug: ' New-Branch ' }, { ...branch, locality: '', label: 'Nasr City' }, { ...branch, locality: '', governorate: '', label: '' }, { ...branch, locality: '؟؟', slug: 'q' }, { type: 'email', value: 'a@b.c', slug: 'Not A Branch', locality: 'x', telephone: 'y' }, { type: 'phone_mobile', value: '010', is_active: false, sort_order: 5 }, { type: 'branch', value: 'بلا أي شيء' }]) await go('publisher', 'POST', INFOS, body);
  await go('adder', 'POST', INFOS, { type: 'phone_landline', value: '02' }); await go('neighbour', 'POST', INFOS, { type: 'phone_landline', value: '03' });
  for (const who of ['reader', 'adder', 'eraser']) await go(who, 'PUT', `${INFOS}/503`, branch);
  // Without a slug a branch keeps the one its public page has.
  const keep = { type: 'branch', value: 'شارع بس', label: 'اسم تاني' };
  for (const id of [503, 504, 505, 506, 508]) await go('publisher', 'PUT', `${INFOS}/${id}`, keep);
  await go('fixer', 'PUT', `${INFOS}/504`, { ...branch, slug: 'maadi-cairo' }); await go('fixer', 'PUT', `${INFOS}/503`, { ...branch, slug: 'maadi-cairo' }); await go('fixer', 'PUT', `${INFOS}/503`, { type: 'email', value: 'was@branch' }); await go('fixer', 'PUT', `${INFOS}/501`, {}); await go('fixer', 'PUT', `${INFOS}/99999`, branch);
  for (const [who, id] of [['reader', 502], ['fixer', 502], ['eraser', 502], ['eraser', 502], ['publisher', 503]]) await go(who, 'DELETE', `${INFOS}/${id}`);
});

const SERVICES = '/site/services';
part('services', async (t) => {
  await everyone(t, SERVICES, ['', '/create', '/501/edit', '/99999/edit']);
  const go = at(t, SERVICES);
  const good = { title: 'مراجعة الحسابات', slug: '', description: 'وصف', meta_title: 'عنوان', meta_description: '', icon: '', category: '', sort_order: 3, is_active: true };
  for (const who of ['reader', 'fixer', 'worker']) await go(who, 'POST', SERVICES, good);
  for (const body of [{}, { ...good, slug: 'Bad' }, { ...good, slug: 5, title: 5 }, { ...good, sort_order: -1, is_active: 5 }, { ...good, title: long(256), slug: 'a'.repeat(121), description: long(2001), meta_title: long(256), meta_description: long(321), icon: long(81), category: long(61) }]) await go('publisher', 'POST', SERVICES, body);
  for (const body of [good, good, { title: 'تأسيس الشركات' }, { ...good, title: 'Payroll & Taxes_2' }, { ...good, title: '؟؟' }, { ...good, title: '؟؟' }, { ...good, slug: 'closed', is_active: false }, { ...good, slug: 'a'.repeat(120) }, { ...good, slug: 'a'.repeat(110) }]) await go('publisher', 'POST', SERVICES, body);
  await go('adder', 'POST', SERVICES, { title: 'من مضيف', icon: 'tabler-z' });
  for (const [who, id, body] of [['reader', 501, good], ['adder', 501, good], ['fixer', 501, good], ['fixer', 501, { title: 'الإقرارات الضريبية' }], ['fixer', 502, { title: '؟؟', sort_order: 1, is_active: false }], ['fixer', 503, { ...good, slug: 'audit' }], ['fixer', 504, { ...good, slug: 'audit', icon: 'tabler-n' }], ['fixer', 504, {}], ['fixer', 99999, good]]) await go(who, 'PUT', `${SERVICES}/${id}`, body);
  for (const [who, id] of [['fixer', 501], ['eraser', 501], ['eraser', 501], ['publisher', 503]]) await go(who, 'DELETE', `${SERVICES}/${id}`);
});

const [ARTICLES, LEADS, BLOG] = ['/site/resource-articles', '/site/article-leads', '/site/blog-settings'];
part('articles', async (t) => {
  await everyone(t, '/site', ['/resource-articles', '/resource-articles/create', '/resource-articles/501/edit', '/resource-articles/99999/edit', '/article-leads', '/blog-settings']);
  for (const id of [501, 502, 503, 504]) for (const mode of ['inertia', 'html']) await view(t, 'publisher', `${ARTICLES}/${id}/edit`, mode);
  for (const query of ['?page=2', '?page=3', '?page=99', '?search=5', '?search=LEAD3', '?search=مهتم 1', '?search=%25', '?article_id=504', '?article_id=504&page=1&search=2', '?article_id=99999', '?article_id=', '?search=']) await view(t, 'caller', LEADS + query);
  const lead = at(t, LEADS); for (const [who, id] of [['reader', 501], ['caller', 501], ['eraser', 501], ['eraser', 501], ['publisher', 560]]) await lead(who, 'DELETE', `${LEADS}/${id}`);
  const go = at(t, BLOG);
  const good = { is_visible: false, section_label: ' المدونة ', section_description: 'وصف' };
  for (const who of ['reader', 'worker']) await go(who, 'PUT', BLOG, good);
  for (const body of [{}, { is_visible: 'x', section_label: long(121), section_description: long(501) }, { is_visible: true, section_label: 5 }, good, { is_visible: 1, section_label: 'أخبار' }, { is_visible: true, section_label: 'أخبار', section_description: '' }]) await go('fixer', 'PUT', BLOG, body);
});

const [MESSAGES, TRUST, FOOTER] = ['/landing/contacts', '/landing/trust', '/landing/footer'];
part('landing', async (t) => {
  await everyone(t, '/landing', ['/content', '/contacts', '/contacts/501', '/contacts/501/edit', '/contacts/99999', '/trust', '/trust/partners/create', '/trust/partners/501/edit', '/trust/partners/502/edit', '/trust/partners/99999/edit', '/footer']);
  for (const query of ['?page=2', '?page=3', '?page=9']) await view(t, 'reader', MESSAGES + query);
  const go = at(t, MESSAGES);
  const good = { name: 'زائر', email: 'a@b.co', phone: '010', message: 'رسالة' };
  for (const who of ['reader', 'eraser']) await go(who, 'PUT', `${MESSAGES}/501`, good);
  for (const body of [{}, { ...good, email: 'x' }, { name: 5, email: 5, phone: 5, message: 5 }, { name: long(256), email: `a@${'b.'.repeat(130)}co`, phone: long(31), message: long(2001) }, good, { name: 'بس', message: 'كده' }, { ...good, email: '', phone: '' }]) await go('fixer', 'PUT', `${MESSAGES}/501`, body);
  await go('fixer', 'PUT', `${MESSAGES}/99999`, good);
  for (const [who, id] of [['fixer', 502], ['eraser', 502], ['eraser', 502]]) await go(who, 'DELETE', `${MESSAGES}/${id}`);
  const trust = at(t, TRUST); for (const [who, body] of [['reader', { heading: 'x' }], ['fixer', {}], ['fixer', { heading: long(501) }], ['fixer', { heading: ' يثقون بنا ' }]]) await trust(who, 'PUT', `${TRUST}/heading`, body);
  const foot = at(t, FOOTER);
  const footer = { map_enabled: true, map_height_px: 400, map_embed_url: 'https://maps.google.com/embed?x=1', map_external_url: 'https://goo.gl/x', footer_tagline: ' س ', footer_intro: '', heading_about: '', heading_services: 'خدمات', heading_quick_links: null, heading_contact: 'اتصل', show_vendor_credit: false };
  for (const [who, body] of [['reader', footer], ['fixer', {}], ['fixer', { ...footer, map_embed_url: 'http://x.test' }], ['fixer', { ...footer, map_embed_url: '<iframe>' }], ['fixer', { ...footer, map_external_url: 'مش رابط' }], ['fixer', { ...footer, map_height_px: 199 }], ['fixer', { ...footer, map_height_px: 901 }], ['fixer', { ...footer, map_height_px: 'x', map_enabled: 'x', show_vendor_credit: null }],
    ['fixer', { ...footer, footer_tagline: long(501), footer_intro: long(5001), heading_about: long(121), map_external_url: `https://x.test/${'a'.repeat(2048)}`, map_embed_url: long(8001) }], ['fixer', footer], ['fixer', { map_enabled: 0, map_height_px: '200', show_vendor_credit: 1 }]]) await foot(who, 'PUT', FOOTER, body);
});

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path d="M0 0h1v1z"/></svg>';
const sendTo = (t, home) => (who, method, path, body, file) => step(t, who, method === 'PUT' && file ? 'POST' : method, path, method === 'PUT' && file ? { ...body, _method: 'PUT' } : body, { referer: home, look: home, files: file && (path.startsWith(TRUST) ? { logo: file } : { cover_image: file }) });
part('writing', async (t) => {
  const go = sendTo(t, ARTICLES);
  const good = { title: 'دليل الضريبة', slug: 'vat-guide', content: '<h1>عنوان</h1><p class="a">نص <script>x()</script><b>مهم</b><img src="x"></p>', status: 'published', published_at: '2026-10-10 09:30', category: 'ضرائب', tags: 'أ,ب', is_free: false, price: 120.5, price_currency: 'SAR', price_label: 'عرض', meta_title: 'م', meta_description: 'و', keywords: 'ك', primary_site_service_id: 501, faq_json: [{ question: 'س', answer: 'ج', extra: 1 }], show_cta_button: true, cta_button_text: 'كلمنا' };
  for (const who of ['reader', 'fixer', 'worker', 'neighbour']) await go(who, 'POST', ARTICLES, { ...good, slug: who });
  for (const body of [{}, { ...good, title: long(256), slug: 'Bad Slug', content: 5, status: 'x', price: 'x', published_at: 'x', primary_site_service_id: 99999, faq_json: 'x' }, { ...good, slug: 'a'.repeat(161), category: long(81), tags: long(401), price: -1, price_currency: long(11), price_label: long(121), meta_title: long(256), meta_description: long(321), keywords: long(501), cta_button_text: long(121) }, { ...good, price: 1_000_000, faq_json: [{ question: '', answer: '' }, { question: long(501), answer: long(2001) }] },
    good, { ...good, slug: 'vat-guide' }, { title: 'أقل حاجة', content: 'نص', status: 'draft' }, { title: 'أقل حاجة', content: 'نص', status: 'published', slug: '' }, { title: '؟؟', content: 'نص', status: 'archived', published_at: '2026-01-01' }, { ...good, slug: '', title: 'English & عربي Title', is_free: true, faq_json: [] }]) await go('adder', 'POST', ARTICLES, body);
  const form = Object.fromEntries(Object.entries({ ...good, slug: 'with-picture' }).filter(([name]) => !['faq_json', 'show_cta_button', 'is_free'].includes(name)));
  for (const file of [['غلاف.png', PNG], ['a.pdf', '%PDF-1.4\n'], ['big.png', Buffer.concat([PNG, Buffer.alloc(4_300_000)])]]) await go('adder', 'POST', ARTICLES, form, file);
  for (const [who, id, body, file] of [['adder', 501, good], ['fixer', 501, { ...good, slug: 'one', published_at: '' }], ['fixer', 502, { ...good, slug: 'one' }], ['fixer', 503, { title: 'بس كده', content: 'نص', status: 'draft' }], ['fixer', 504, {}], ['fixer', 501, { ...good, slug: 'one', remove_cover_image: true }], ['fixer', 502, form, ['a.png', PNG]], ['fixer', 502, { ...form, slug: 'four' }, ['b.png', PNG]], ['fixer', 99999, good]]) await go(who, 'PUT', `${ARTICLES}/${id}`, body, file);
  for (const [who, id] of [['fixer', 502], ['eraser', 502], ['eraser', 502], ['publisher', 501]]) await go(who, 'DELETE', `${ARTICLES}/${id}`);
});
part('partners', async (t) => {
  const go = sendTo(t, TRUST);
  const good = { name: 'شريك', icon: '', show_name: true, sort_order: 3, is_active: true };
  const PARTNERS = `${TRUST}/partners`;
  for (const who of ['reader', 'fixer', 'worker']) await go(who, 'POST', PARTNERS, good);
  for (const body of [{}, { name: long(256), icon: long(81), show_name: 'x', sort_order: -1, is_active: 'x' }, { ...good, sort_order: 'x' }, good, { name: 'بس' }, { ...good, show_name: false, is_active: 0, icon: 'tabler-q' }]) await go('adder', 'POST', PARTNERS, body);
  const form = { name: 'بلوجو', sort_order: '4', show_name: '1', is_active: '0' };
  for (const file of [['لوجو.png', PNG], ['l.svg', SVG], ['a.pdf', '%PDF-1.4\n'], ['big.png', Buffer.concat([PNG, Buffer.alloc(3_300_000)])]]) await go('adder', 'POST', PARTNERS, form, file);
  for (const [who, id, body, file] of [['adder', 501, good], ['fixer', 501, { name: 'من غير حاجة' }], ['fixer', 501, { ...good, remove_logo: true }], ['fixer', 502, form, ['a.png', PNG]], ['fixer', 502, { ...form, name: 'تاني' }, ['b.png', PNG]], ['fixer', 502, {}], ['fixer', 99999, good]]) await go(who, 'PUT', `${PARTNERS}/${id}`, body, file);
  for (const [who, id] of [['fixer', 502], ['eraser', 502], ['eraser', 502], ['publisher', 501]]) await go(who, 'DELETE', `${PARTNERS}/${id}`);
});

const [STATS, ABOUT] = ['/landing/stats', '/landing/about'];
part('stats', async (t) => {
  await everyone(t, STATS, ['', '/items/create', '/items/501/edit', '/items/99999/edit']);
  for (const id of [502, 503]) await view(t, 'fixer', `${STATS}/items/${id}/edit`);
  const go = at(t, STATS);
  const section = { is_visible: true, eyebrow: 'شارة', heading: 'عنوان', subheading: '', trust_bar_items: [{ icon: 'a', text: ' نص ' }, { icon: '', text: 'تاني' }] };
  for (const [who, body] of [['reader', section], ['fixer', {}], ['fixer', { ...section, trust_bar_items: [] }], ['fixer', { ...section, trust_bar_items: 'x' }], ['fixer', { ...section, trust_bar_items: Array(7).fill({ icon: 'a', text: 'b' }) }], ['fixer', { ...section, trust_bar_items: [{ icon: long(81), text: '' }, { text: long(201) }] }], ['fixer', { ...section, eyebrow: long(121), heading: long(201), subheading: long(501), is_visible: 'x' }],
    ['fixer', section], ['fixer', { ...section, is_visible: 0, subheading: 'تحت', trust_bar_items: [{ icon: 'a', text: 'b', extra: 'لا' }] }]]) await go(who, 'PUT', `${STATS}/section`, body);
  const good = { icon: '', value_prefix: '+', value_number: 12.5, value_suffix: '', value_static: '', title: 'عميل', description: 'وصف', sort_order: 1, is_active: true };
  for (const [who, body] of [['reader', good], ['fixer', good], ['adder', {}], ['adder', { ...good, value_number: '' }], ['adder', { ...good, value_number: 'x' }], ['adder', { ...good, value_number: -1 }], ['adder', { ...good, value_number: 99999999999999 }], ['adder', { ...good, icon: long(81), value_prefix: long(21), value_suffix: long(21), value_static: long(81), title: long(201), description: long(501), sort_order: -1, is_active: 'x' }],
    ['adder', good], ['adder', { ...good, value_number: null, value_static: '24/7', icon: 'tabler-q' }], ['adder', { ...good, value_number: 0 }], ['adder', { ...good, value_number: '3.456' }], ['adder', { icon: null, title: 'أقل حاجة', value_static: 'x' }]]) await go(who, 'POST', `${STATS}/items`, body);
  for (const [who, id, body] of [['reader', 501, good], ['fixer', 501, { ...good, value_number: '' }], ['fixer', 501, good], ['fixer', 501, { icon: '', title: 'وصفه يفضل', value_number: 3 }], ['fixer', 99999, good]]) await go(who, 'PUT', `${STATS}/items/${id}`, body);
  for (const [who, id] of [['fixer', 502], ['eraser', 502], ['eraser', 502]]) await go(who, 'DELETE', `${STATS}/items/${id}`);
});
part('about', async (t) => {
  await everyone(t, ABOUT, ['', '/features/create', '/features/501/edit', '/process/create', '/process/501/edit', '/features/99999/edit']);
  const go = at(t, ABOUT);
  const section = { is_visible: true, why_is_visible: false, eyebrow: 'شارة', title: 'عنوان', why_eyebrow: 'ليه', why_title: 'احنا' };
  const more = { ...section, subtitle: 'تحت', body: 'نص', cta_href: '/x', visual_brand_label: 'اسم', visual_tagline: '', hero_title: 'بطل', services_title: '', contact_form_intro: 'املا', highlights: [{ icon: '', label: ' أول ' }, { icon: 'b', label: 'تاني', extra: 1 }] };
  for (const [who, body] of [['reader', section], ['fixer', {}], ['fixer', { ...section, highlights: 'x' }], ['fixer', { ...section, highlights: Array(7).fill({ label: 'x' }) }], ['fixer', { ...section, highlights: [{ icon: long(81), label: '' }, { icon: 'x' }, { label: long(121) }] }], ['fixer', { ...section, is_visible: 'x', why_is_visible: null, title: long(201), body: long(5001), hero_subtitle: long(501), cta_href: long(256), visual_tagline: long(161), contact_form_intro: long(301), subtitle: 5 }],
    ['fixer', more], ['fixer', section], ['fixer', { ...more, highlights: [] }]]) await go(who, 'PUT', `${ABOUT}/section`, body);
  both("update landing_about_settings set hero_title='  ',body='',highlights='[{\"label\":\" \"},{\"icon\":\"\",\"label\":\"x\"}]'"); await view(t, 'reader', ABOUT);
  both("update landing_about_settings set highlights=null"); await view(t, 'reader', ABOUT);
  const good = { icon: '', title: 'جديد', description: '', sort_order: 4, is_active: true };
  for (const kind of ['features', 'process']) {
    for (const [who, body] of [['reader', good], ['adder', { icon: null }], ['adder', { icon: long(81), title: long(201), description: long(501), sort_order: 'x', is_active: 'x' }], ['adder', good], ['adder', { icon: 'tabler-w', title: 'x', is_active: false }]]) await go(who, 'POST', `${ABOUT}/${kind}`, body);
    for (const [who, id, body] of [['adder', 501, good], ['fixer', 501, { icon: '' }], ['fixer', 501, { icon: 'n', title: 'وصفه يتمسح' }], ['fixer', 99999, good]]) await go(who, 'PUT', `${ABOUT}/${kind}/${id}`, body);
    for (const [who, id] of [['fixer', 502], ['eraser', 502], ['eraser', 502]]) await go(who, 'DELETE', `${ABOUT}/${kind}/${id}`);
  }
});

// What Laravel fails on with an error page, NestJS refuses or saves. Changes NestJS only, so it runs alone and last.
if (process.env.ONLY?.includes('better')) part('better', async (t) => {
  const nest = Object.fromEntries(Object.entries(people).map(([name, [, visitor]]) => [name, visitor]));
  await t.test('a place in the order that the column cannot hold is refused', async () => {
    const answer = await nest.publisher.send('POST', INFOS, { mode: 'json', body: { type: 'email', value: 'x', sort_order: 40000 } });
    assert.deepEqual([answer.status, Object.keys(answer.body.errors)], [422, ['sort_order']]);
  });
  await t.test('a card without an icon gets the usual one', async () => {
    await nest.publisher.send('POST', `${STATS}/items`, { body: { title: 'بلا أيقونة', value_number: 1 } }); await nest.publisher.send('POST', `${ABOUT}/features`, { body: { title: 'بلا أيقونة' } });
    assert.equal(sql(NEST_DB, "select (select icon from landing_stats where title='بلا أيقونة'),(select icon from landing_feature_items where title='بلا أيقونة')"), 'tabler-chart-bar|tabler-award');
  });
  await t.test('articles that are not published come last', async () => {
    assert.deepEqual((await nest.publisher.send('GET', ARTICLES)).body.props.items.map(({ id }) => id), [504, 501, 503, 502]);
  });
  await t.test('opening a screen for the first time twice at once makes one row', async () => {
    const answers = await Promise.all([ABOUT, ABOUT, STATS, STATS, FOOTER, FOOTER, BLOG, BLOG].map((path) => nest.publisher.send('GET', path)));
    assert.deepEqual(answers.map(({ status }) => status), Array(8).fill(200));
  });
});
else sameRows({
  articles: "select to_jsonb(a) - '{created_at,updated_at,cover_image,published_at,faq_json}'::text[], faq_json::jsonb, date_trunc('hour',published_at), regexp_replace(cover_image,'[A-Za-z0-9]{40}','N') from resource_articles a", partners: "select to_jsonb(p) - '{created_at,updated_at,logo_path}'::text[], regexp_replace(logo_path,'[A-Za-z0-9]{40}','N') from landing_trusted_partners p",
  infos: 'select id,type,label,value,value_extra,sort_order,is_active,slug,locality,governorate,telephone from site_contact_infos', services: 'select id,title,slug,description,icon,category,sort_order,is_active,meta_title,meta_description from site_services',
  blog: 'select id,is_visible,section_label,section_description from blog_section_settings', leads: 'select id from article_leads', messages: 'select id,name,email,phone,message from landing_contacts', trust: 'select id,heading from landing_trust_settings',
  footer: "select to_jsonb(f)-'created_at'-'updated_at' from landing_footer_settings f", about: "select to_jsonb(a)-'created_at'-'updated_at' from landing_about_settings a", section: "select to_jsonb(s)-'created_at'-'updated_at' from landing_stat_section_settings s",
  stats: "select to_jsonb(s)-'created_at'-'updated_at' from landing_stats s", features: "select to_jsonb(s)-'created_at'-'updated_at' from landing_feature_items s", steps: "select to_jsonb(s)-'created_at'-'updated_at' from landing_process_steps s",
});
