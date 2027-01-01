// Asking for a new password and setting one from a link. Runs on the sign-in seed.
import assert from 'node:assert/strict';
import { both, NOTIFICATIONS, part, sameRows } from './steps.mjs';
import { LARAVEL_DB, NEST_DB, pair, same, signIn, sql, WEB_PASSWORD } from './visitors.mjs';

const KEY = 'a'.repeat(64);
const WORKS = 'Another#Pass9';
// The same link on both sides, for two people and one that ran out. Its key is stored as a password is, so the seeds' own password is the key.
const link = (email, age = '1 minute') => both(`insert into password_reset_tokens (email,token,created_at) select '${email}',password,(now() at time zone 'Africa/Cairo') - interval '${age}' from users where email='worker@parity.test'`);
// Laravel has no words for these three, and shows their names.
const WORDS = { 'passwords.user': 'رابط إعادة التعيين غير صالح أو انتهت مدته.', 'passwords.token': 'رابط إعادة التعيين غير صالح أو انتهت مدته.', 'passwords.reset': 'تم تغيير كلمة المرور. سجّل الدخول بالكلمة الجديدة.' };
const worded = (body) => { if (body && typeof body === 'object') for (const [key, value] of Object.entries(body)) { if (typeof value === 'string' && WORDS[value]) body[key] = WORDS[value]; else worded(value); } };
const ask = (v, path, body, mode) => same(v, 'POST', path, { mode, body, headers: (visitor) => ({ Referer: `${visitor.base}/forgot-password` }), tidy: worded });
const mode = ['inertia', 'json', 'html'];
part('asking', async (t) => {
  for (const how of mode) for (const path of ['/forgot-password', `/reset-password/${KEY}`, `/reset-password/${KEY}?email=a%40b.com`]) await t.test(`${path} ${how}`, () => same(pair(), 'GET', path, { mode: how }));
  const inside = await signIn('worker');
  for (const path of ['/forgot-password', `/reset-password/${KEY}`]) await t.test(`${path} when signed in`, () => same(inside, 'GET', path));
  const long = 'x'.repeat(191);
  const sent = [{}, { email: 'bad' }, { email: `a@${['b', 'c', 'd'].map((letter) => letter.repeat(62)).join('.')}.com` }, { email: 'a@b.com', full_name: long, phone: long, notes: 'x'.repeat(1001), preferred_contact_method: 'x' }, { email: 'a@b.com', full_name: 5, notes: ['x'] },
    { email: ' Worker@Parity.test ', full_name: ' عامل ', phone: '010', notes: 'نسيت', preferred_contact_method: 'phone' }, { email: 'worker@parity.test' }, { email: 'nobody@nowhere.test' }];
  for (const [n, body] of sent.entries()) await t.test(`asking ${n}`, async () => { const v = pair(); await same(v, 'GET', '/forgot-password'); await ask(v, '/forgot-password', body, 'inertia'); await same(v, 'GET', '/forgot-password'); });
});
part('setting', async (t) => {
  link('worker@parity.test'); link('target@parity.test', '2 hours'); link('client@parity.test');
  const good = { token: WEB_PASSWORD, email: 'worker@parity.test', password: WORKS, password_confirmation: WORKS };
  const bodies = [{}, { ...good, email: 'x' }, { ...good, email: 'nobody@parity.test' }, { ...good, token: 'wrong' }, { ...good, email: 'target@parity.test' }, { ...good, email: 'rolesviewer@parity.test' }, { ...good, password: 'short' }, { ...good, password_confirmation: 'other' }, good, good, { ...good, email: 'client@parity.test' }];
  for (const [n, body] of bodies.entries()) for (const how of ['json', 'inertia']) await t.test(`setting ${n} ${how}`, async () => { const v = pair(); await same(v, 'GET', '/login'); await ask(v, '/reset-password', body, how); await same(v, 'GET', '/login', { tidy: worded }); });
  await t.test('the new password opens, the old one does not', async () => {
    for (const password of [WEB_PASSWORD, WORKS]) { const v = pair(); await same(v, 'GET', '/login'); await same(v, 'POST', '/login', { mode: 'json', body: { email: 'worker@parity.test', password } }); }
    for (const db of [LARAVEL_DB, NEST_DB]) assert.equal(sql(db, "select count(*) from users where email='client@parity.test' and portal_password_recoverable is not null"), '1');
  });
});
sameRows({
  requests: 'select email,full_name,phone,preferred_contact_method,notes,status,ip_address,user_agent from forgot_password_requests', links: 'select email from password_reset_tokens', events: "select user_id,event_type,session_id,ip_address,meta::jsonb from user_security_events where event_type='password_reset'",
  notifications: NOTIFICATIONS.replace(' from notifications', ' from notifications where notifiable_id in (select id from users where tenant_id=1)'),
});
