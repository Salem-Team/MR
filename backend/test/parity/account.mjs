// Everyone's own account: its pages, password, second sign-in step and browser notifications. And the pages that watch the system. Needs seed-account.sql.
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { test } from 'node:test';
import jsqr from 'jsqr';
import sharp from 'sharp';
import { totp, currentStep } from '../../dist/src/auth/totp.js';
import { both, part, sameRows, visits } from './steps.mjs';
import { LARAVEL_DB, NEST_DB, pair, same, signIn, sql, WEB_PASSWORD } from './visitors.mjs';

const byId = (list) => list?.sort((a, b) => (a.id < b.id ? -1 : 1));
/** Two servers have two sessions and two memories, and Laravel leaves the order of these lists to the database. It also names a task twice when its owner both runs the project and is on its team. */
const tidy = (body) => {
  const props = body?.props ?? body;
  if (!props || typeof props !== 'object') return;
  const log = props.securityPreview ?? props;
  if (log.currentSessionId) { log.events = log.events.filter(({ session_id: id, meta }) => /^s\d+$/.test(id ?? 's0') && !meta?.email); log.currentSessionId = 'session'; }
  const metrics = props.request_metrics;
  if (metrics) { assert.ok(metrics.memory > 1e6 && metrics.memory_peak > 1e6); props.request_metrics = { window: metrics.window_minutes }; props.metrics = Object.keys(props.metrics).sort(); props.recent_activity = props.recent_activity.filter(({ model_type: type }) => !['web_request', 'auth'].includes(type)); }
  for (const list of [props.teamData?.projects, props.projectsTabData?.projects, props.projectsTabData?.my_tasks, props.projectsTabData?.contacts, ...Object.values(props.projectsTabData?.documents ?? {}), props.errors?.data, props.alerts?.data]) byId(list);
  props.teamData?.projects?.forEach(({ colleagues }) => byId(colleagues));
  props.projectsTabData?.team_with_me?.sort((a, b) => a.user.id - b.user.id).forEach((row) => { row.project_names.sort(); byId(row.shared_projects); row.tasks_in_common = [...new Map(row.tasks_in_common.map((task) => [task.task_id, task])).values()].sort((a, b) => a.task_id - b.task_id); });
  props.connectionsTabData?.categories.forEach(({ contacts }) => byId(contacts).forEach((row) => { byId(row.shared_projects); row.project_names_line = row.project_names_line.split('، ').sort(); }));
  if (typeof props.timestamp === 'string') props.timestamp = props.timestamp.slice(0, 15);
  if (typeof props.timestamp === 'number' && props.timestamp > 1e12) props.timestamp = Math.round(props.timestamp / 100_000);
};
const { people, enter, view: seen, step } = visits({ tidy: () => tidy });
const EVERYONE = ['watcher', 'plain', 'changer', 'super', 'pm', 'director', 'worker'];
test('sign in', async () => { await enter(...EVERYONE); people.guest = pair(); });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidy);
const go = (t, who, method, path, body, look = '/account/settings', mode = 'inertia') => step(t, who, method, path, body, { referer: '/account/settings', look, mode });

part('pages', async (t) => {
  for (const who of [...EVERYONE, 'guest']) for (const path of ['/account/settings', '/account/security', ...['profile', 'teams', 'projects', 'connections', 'x'].map((tab) => `/pages/user-profile/${tab}`)]) await view(t, who, path);
  for (const mode of ['html', 'json']) for (const who of ['watcher', 'guest']) for (const path of ['/account/settings', '/pages/user-profile/profile', '/user-profile/push/status', '/user/confirm-password', '/user/confirmed-password-status', '/unauthorized', '/errors/unified', '/errors/offline']) await view(t, who, path, mode);
  for (const path of ['/unauthorized', '/unauthorized?intended=%2Fclients', '/unauthorized?intended=', '/errors/unified', '/errors/unified?message=%D8%AE%D8%B7%D8%A3&networkStatus=off&operation=save&timestamp=1700000000000&type=network_error', '/errors/unified?type=', '/errors/offline', '/user/confirm-password', '/user/confirmed-password-status', '/user/confirmed-password-status?seconds=5']) for (const who of ['plain', 'guest']) await view(t, who, path);
});
part('probes', async (t) => {
  for (const path of ['/health', '/health/db', '/health/cache', '/ok', '/ping']) await t.test(path, async () => {
    const [laravel, nest] = await Promise.all(pair().map((visitor) => visitor.send('GET', path, { mode: 'json' })));
    assert.ok(nest.nest); for (const answer of [laravel, nest]) tidy(answer.body);
    // Laravel opens a session for a program that only asks whether the server is up.
    const plain = ({ status, body, type }) => [status, body, type.split(';')[0]];
    assert.deepEqual(plain(nest), plain(laravel)); assert.deepEqual(nest.cookies, []);
  });
});
part('basics', async (t) => {
  for (const body of [{ name: 'اسم جديد', phone: '0123' }, { name: ' x ', phone: '' }, { name: 'بدون هاتف' }, {}, { name: '', phone: 5 }, { name: 'x'.repeat(256), phone: 'x'.repeat(51) }, { name: 7, phone: 'x' }]) for (const mode of ['inertia', 'json']) await go(t, 'watcher', 'PUT', '/user-profile/basic', body, '/pages/user-profile/profile', mode);
  await go(t, 'guest', 'PUT', '/user-profile/basic', { name: 'x' });
  const prefs = (rest) => ({ notify_project_chat: true, notification_preferences: rest });
  for (const body of [{ notify_project_chat: false }, { notify_project_chat: '1' }, prefs(null), prefs([]), prefs({ mute: ['b', 'b', 'in_app_sounds'] }), prefs({ sound: true }), prefs({ sound: 0, sound_preset: 'chime' }), prefs({ mute: [], sound: true }), prefs({ mute: ['in_app_sounds', 'c'], sound: true, sound_preset: 'soft', extra: 'x' }),
    {}, { notify_project_chat: 'x' }, prefs('x'), prefs({ mute: 'x' }), prefs({ mute: Array(41).fill('a') }), prefs({ mute: ['a b', 5, 'x'.repeat(65)] }), prefs({ sound: 'x', sound_preset: 'loud' }), prefs({ sound_preset: 'x'.repeat(25) }), prefs({ sound_preset: 5 }), prefs({ mute: null })]) for (const who of ['watcher', 'plain']) await go(t, who, 'PATCH', '/user-profile/notification-preferences', body, '/pages/user-profile/profile');
});
part('push', async (t) => {
  const one = { endpoint: 'https://push.example.com/1', keys: { p256dh: 'k', auth: 'a' } };
  for (const body of [one, { ...one, contentEncoding: 'aes128gcm' }, { ...one, endpoint: 'https://push.example.com/2' }, {}, { endpoint: 'x'.repeat(1001), keys: 'x' }, { endpoint: 5, keys: { p256dh: 'x'.repeat(501), auth: 1 }, contentEncoding: 'x'.repeat(51) }]) for (const who of ['plain', 'watcher', 'guest']) await go(t, who, 'POST', '/user-profile/push/subscribe', body, '/user-profile/push/status', 'json');
  for (const [who, body] of [['plain', one], ['watcher', one], ['watcher', one], ['watcher', {}], ['watcher', { endpoint: 'x' }]]) await go(t, who, 'POST', '/user-profile/push/unsubscribe', body, '/user-profile/push/status', 'json');
});
part('password', async (t) => {
  const next = 'Another#Pass9';
  const good = { current_password: WEB_PASSWORD, password: next, password_confirmation: next };
  const odd = (password, again = password) => ({ ...good, password, password_confirmation: again });
  for (const body of [{}, { ...good, current_password: 'wrong' }, { ...good, current_password: 5 }, odd('short'), odd('alllowercase1#'), odd('NoDigits##x'), odd('NoSymbols12'), odd('nothing at all'), odd('x'), odd(next, 'other'), odd(next, null), odd(5), odd(' Sp4ce#s '), { ...good, current_password: 'wrong', password: 'x' }]) for (const mode of ['inertia', 'json']) {
    if (body.password === ' Sp4ce#s ') continue;
    await go(t, 'changer', 'PUT', '/user/password', body, '/account/settings', mode);
  }
  await go(t, 'guest', 'PUT', '/user/password', good);
  await go(t, 'changer', 'PUT', '/user/password', good);
  await go(t, 'changer', 'PUT', '/user/password', { current_password: next, password: ` ${next} `, password_confirmation: ` ${next} ` }, '/account/security', 'json');
  await t.test('each server takes the password the other one stored', async () => {
    for (const db of [LARAVEL_DB, NEST_DB]) assert.match(sql(db, 'select password from users where id=904'), /^\$2y\$12\$/);
    const [a, b] = [LARAVEL_DB, NEST_DB].map((db) => sql(db, 'select password from users where id=904'));
    sql(LARAVEL_DB, `update users set password='${b}' where id=904`); sql(NEST_DB, `update users set password='${a}' where id=904`);
    const visitors = pair(); await same(visitors, 'GET', '/login');
    await same(visitors, 'POST', '/login', { body: { email: 'changer@parity.test', password: ` ${next} ` } });
    await same(visitors, 'GET', '/user/confirmed-password-status', { mode: 'json' });
  });
});
part('second', async (t) => {
  const visitors = await signIn('phone'); people.phone = visitors;
  const LOCKED = [['GET', 'two-factor-qr-code'], ['GET', 'two-factor-secret-key'], ['GET', 'two-factor-recovery-codes'], ['POST', 'two-factor-recovery-codes'], ['POST', 'two-factor-authentication'], ['DELETE', 'two-factor-authentication'], ['POST', 'confirmed-two-factor-authentication']];
  for (const [method, path] of LOCKED) for (const mode of ['inertia', 'json']) { await go(t, 'phone', method, `/user/${path}`, method === 'GET' ? undefined : {}, '/user/confirmed-password-status', mode); await go(t, 'guest', method, `/user/${path}`, method === 'GET' ? undefined : {}, '/errors/offline', mode); }
  for (const body of [{}, { password: 'x' }, { password: 5 }]) for (const mode of ['inertia', 'json']) await go(t, 'phone', 'POST', '/user/confirm-password', body, '/user/confirmed-password-status', mode);
  await go(t, 'phone', 'GET', '/user/two-factor-secret-key', undefined, '/user/confirmed-password-status');
  await go(t, 'phone', 'POST', '/user/confirm-password', { password: WEB_PASSWORD }, '/errors/offline');
  await go(t, 'phone', 'POST', '/user/confirm-password', { password: WEB_PASSWORD }, '/errors/offline', 'json');
  for (const path of ['two-factor-qr-code', 'two-factor-secret-key', 'two-factor-recovery-codes']) await view(t, 'phone', `/user/${path}`, 'json');
  await go(t, 'phone', 'POST', '/user/confirmed-two-factor-authentication', { code: '123456' });
  await go(t, 'phone', 'POST', '/user/two-factor-authentication', {});
  const ask = (path) => Promise.all(visitors.map(async (visitor) => (await visitor.send('GET', `/user/${path}`, { mode: 'json' })).body));
  await t.test('the secret, its picture and the spare codes', async () => {
    const secrets = (await ask('two-factor-secret-key')).map(({ secretKey }) => secretKey);
    for (const secret of secrets) assert.match(secret, /^[A-Z2-7]{16}$/);
    const pictures = await ask('two-factor-qr-code');
    assert.equal(pictures[1].url.replace(secrets[1], 'S'), pictures[0].url.replace(secrets[0], 'S'));
    for (const { svg, url } of pictures) {
      const { data, info } = await sharp(Buffer.from(svg)).resize(600).flatten({ background: '#fff' }).extend({ top: 40, bottom: 40, left: 40, right: 40, background: '#fff' }).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
      assert.equal((jsqr.default ?? jsqr)(new Uint8ClampedArray(data), info.width, info.height)?.data, url);
    }
    for (const codes of await ask('two-factor-recovery-codes')) { assert.equal(new Set(codes).size, 8); for (const code of codes) assert.match(code, /^[A-Za-z0-9]{10}-[A-Za-z0-9]{10}$/); }
  });
  for (const body of [{}, { code: 'x' }, { code: '000000' }]) for (const mode of ['inertia', 'json']) await go(t, 'phone', 'POST', '/user/confirmed-two-factor-authentication', body, '/account/settings', mode);
  await t.test('the code of the app is taken, and then asked for at sign-in', async () => {
    const secrets = (await ask('two-factor-secret-key')).map(({ secretKey }) => secretKey);
    const answers = await Promise.all(visitors.map((visitor, i) => visitor.send('POST', '/user/confirmed-two-factor-authentication', { body: { code: totp(secrets[i], currentStep()) } })));
    assert.deepEqual(answers.map(({ status, location }) => [status, location]), Array(2).fill([302, answers[0].location]));
    // Each server reads what the other one stored.
    const stored = [LARAVEL_DB, NEST_DB].map((db) => sql(db, 'select two_factor_secret||\'~\'||two_factor_recovery_codes from users where id=905').split('~'));
    for (const [db, [secret, codes]] of [[LARAVEL_DB, stored[1]], [NEST_DB, stored[0]]]) sql(db, `update users set two_factor_secret='${secret}', two_factor_recovery_codes='${codes}' where id=905`);
    const fresh = pair(); await same(fresh, 'GET', '/login');
    // Laravel forgets to ask for the second step.
    assert.equal((await fresh[1].send('POST', '/login', { body: { email: 'phone@parity.test', password: WEB_PASSWORD }, mode: 'json' })).body.two_factor, true);
    assert.equal((await fresh[1].send('POST', '/two-factor-challenge', { body: { code: totp(secrets[0], currentStep() + 1) }, mode: 'json' })).status, 204);
    assert.deepEqual((await ask('two-factor-secret-key')).map(({ secretKey }) => secretKey), [...secrets].reverse());
  });
  await go(t, 'phone', 'POST', '/user/two-factor-recovery-codes', {});
  await go(t, 'phone', 'POST', '/user/two-factor-authentication', { force: true }, '/account/settings', 'json');
  for (const mode of ['inertia', 'json']) await go(t, 'phone', 'DELETE', '/user/two-factor-authentication', {}, '/user/two-factor-recovery-codes', mode);
});
part('watching', async (t) => {
  const OPEN = ['/observability', '/observability/errors', '/observability/errors/903', '/observability/errors/905', '/observability/alerts', '/ai-erp-brain/alerts'];
  for (const path of OPEN) for (const who of ['watcher', 'plain', 'super', 'guest']) await view(t, who, path);
  for (const mode of ['json', 'html']) for (const path of OPEN) await view(t, 'watcher', path, mode);
  for (const who of ['watcher', 'plain']) await view(t, who, '/observability/api/dashboard', 'json');
  const today = new Date().toISOString().slice(0, 10);
  for (const query of ['severity=critical', 'resolved=1', 'resolved=0', 'resolved=x', 'page=2', 'page=9', `from=${today}`, 'to=2020-01-01', `from=2026-01-01&severity=error&to=${today}`, 'severity=']) await view(t, 'watcher', `/observability/errors?${query}`);
  for (const query of ['acknowledged=1', 'acknowledged=0', 'page=2', 'acknowledged=']) await view(t, 'watcher', `/observability/alerts?${query}`);
  for (const query of ['category=finance', 'severity=high', 'unresolved_only=1', 'unresolved_only=0', 'page=2', 'per_page=5', 'category=projects&page=2&per_page=3&unresolved_only=true']) await view(t, 'watcher', `/ai-erp-brain/alerts?${query}`);
  await view(t, 'watcher', '/observability/errors/99999');
});
part('brain', async (t) => {
  const facts = (body) => { tidy(body); if (body?.props?.projectIntelligence) { assert.ok(body.props.projectIntelligence.database); delete body.props.projectIntelligence; } }; // what each server says of itself
  for (const path of ['/ai-erp-brain', '/autonomous-system']) for (const [who, mode] of [['watcher'], ['plain'], ['super'], ['guest'], ['super', 'html']]) await seen(t, who, path, mode ?? 'inertia', facts);
});
part('settling', async (t) => {
  for (const [path, ids, look] of [['/observability/errors/#/resolve', [902, 902, 905, 99999], '/observability/errors'], ['/observability/alerts/#/acknowledge', [901, 901, 905, 99999], '/observability/alerts'], ['/ai-erp-brain/alerts/#/resolve', [901, 904, 99999], '/ai-erp-brain/alerts'], ['/autonomous-system/alerts/#/resolve', [901, 99999], '/ai-erp-brain/alerts']]) {
    for (const id of ids) await go(t, 'watcher', 'POST', path.replace('#', id), {}, look);
    await go(t, 'plain', 'POST', path.replace('#', 903), {});
  }
});
part('reports', async (t) => {
  const error = { message: 'TypeError: x is undefined', source: 'app.js', line: 5, col: '7', stack: 'at a\nat b' };
  const send = (who, body, mode = 'json') => go(t, who, 'POST', '/autonomous-system/report-frontend-error', body, '/observability/errors', mode);
  await send('plain', error); await send('watcher', error, 'inertia'); await send('guest', error);
  for (const body of [{ message: 'فقط' }, { ...error, line: null, stack: '' }, {}, { ...error, message: 'x'.repeat(1001), source: 'x'.repeat(501), line: 'x', col: 1.5, stack: 'x'.repeat(2001) }, { message: 5 }, { message: '[object Object]' }, { message: 'ResizeObserver loop' }, { message: 'timeout of 3000ms' }, { message: 'x', stack: 'Loading chunk 5 failed' }, { message: 'Axios: Network Error' }]) await send('watcher', body);
});
part('logs', async (t) => {
  // Alone, because Laravel counts these and the reports together.
  const send = (who, body) => go(t, who, 'POST', '/autonomous-system/sync-client-logs', body, '/observability/errors', 'json');
  for (const body of [{ logs: [{ type: 'a', message: 'b' }, { type: 'c', message: 'd', timestamp: 1.5, userActionContext: 'x', networkState: 'off' }] }, {}, { logs: 'x' }, { logs: [] }, { logs: [{ type: 5, message: '' }, { type: 'x'.repeat(101), message: 'x'.repeat(2001), timestamp: 'x', userActionContext: 'x'.repeat(501), networkState: 5 }] }]) await send('watcher', body);
  await send('guest', {});
});
part('crowd', async (t) => {
  await t.test('many errors in one minute tell someone', async () => {
    await Promise.all([people.super, people.pm].flat().map(async (visitor) => { for (let i = 0; i < 12; i++) await visitor.send('POST', '/autonomous-system/report-frontend-error', { body: { message: `كثير ${i}` }, mode: 'json' }); }));
    for (const db of [LARAVEL_DB, NEST_DB]) assert.notEqual(sql(db, "select count(*) from observability_system_alerts where type='high_error_rate'"), '0');
  });
});
part('invites', async (t) => {
  for (const [who, body] of [['watcher', { email: ' New@Example.com ', expires_in_hours: 5 }], ['watcher', {}], ['super', { email: null }], ['plain', {}], ['guest', {}], ['watcher', { email: 'x', expires_in_hours: 0 }], ['watcher', { email: `${'x'.repeat(250)}@b.com`, expires_in_hours: 721 }], ['watcher', { email: 5, expires_in_hours: 'x' }]]) await t.test(`${who} ${JSON.stringify(body).slice(0, 90)}`, () => same(people[who], 'POST', '/user-invites', { body, mode: 'json', tidy: (answer) => {
    if (!answer?.invite_token) return;
    assert.match(answer.invite_token, /^[A-Za-z0-9]{64}$/);
    const hash = createHash('sha256').update(answer.invite_token).digest('hex');
    assert.ok([LARAVEL_DB, NEST_DB].some((db) => sql(db, `select count(*) from user_invites where token_hash='${hash}'`) === '1'));
    answer.invite_token = 'token'; answer.expires_at = answer.expires_at.slice(0, 15);
  } }));
});
part('better', async (t) => {
  people.other = await signIn('watchother');
  await t.test('each company sees the errors of its own people', async () => {
    const [, other] = people.other;
    both("insert into observability_error_logs (id,error_type,severity,message,user_id,created_at,updated_at) values (990,'x','error','x',903,now(),now()),(991,'x','error','x',null,now(),now())");
    assert.deepEqual((await other.send('GET', '/observability/errors')).body.props.errors.data.map(({ id }) => id), [990]);
    for (const [method, path] of [['GET', '/observability/errors/901'], ['POST', '/observability/errors/902/resolve']]) assert.equal((await other.send(method, path, { body: method === 'POST' ? {} : undefined })).status, 404);
    assert.ok((await people.watcher[1].send('GET', '/observability/errors')).body.props.errors.data.every(({ id }) => id !== 990));
  });
  await t.test('words that are not a day limit nothing', async () => assert.equal((await people.watcher[1].send('GET', '/observability/errors?from=x&to=y')).body.props.errors.data.length, 20));
});
sameRows({
  users: "select id,name,phone,must_change_password,notify_project_chat,notification_preferences::jsonb,two_factor_secret is null,two_factor_recovery_codes is null,two_factor_confirmed_at is null from users",
  tokens: 'select id,tokenable_id from personal_access_tokens', sessions: 'select user_id,personal_access_token_id from user_sessions where personal_access_token_id is not null', links: 'select email from password_reset_tokens',
  push: 'select subscribable_type,subscribable_id,endpoint,public_key,auth_token,content_encoding from push_subscriptions', events: "select user_id,event_type,ip_address,device_label,location_summary,meta::jsonb from user_security_events",
  audit: "select model_type,model_id,action,user_id,user_name,old_values::jsonb,new_values::jsonb,description from audit_logs where model_type<>'web_request' and action<>'login'",
  errors: "select error_type,severity,message,stack_trace,user_id,route,method,regexp_replace(request_data::text,'127.0.0.1:[0-9]+','P','g')::jsonb,ip_address,resolved,resolved_by,resolved_at is null from observability_error_logs",
  alerts: "select type,severity,title,regexp_replace(message,'[0-9]+','N','g'),acknowledged,acknowledged_by from observability_system_alerts where type<>'slow_request' or id<5000 and type<>'critical_latency'", brain: 'select id,resolved_by,resolved_at is null from ai_brain_alerts', system: 'select id,status,resolved_by from autonomous_system_alerts',
  metrics: "select category,name,value,regexp_replace(meta::text,'127.0.0.1:[0-9]+','P','g')::jsonb from autonomous_system_metrics", invites: 'select email,created_by,tenant_id,used_at from user_invites',
});
