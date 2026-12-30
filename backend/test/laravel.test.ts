import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { timeAgo } from '../src/common/dates';
import { Crypt } from '../src/laravel/crypt';
import { PhpFloat, serialize, toJs, toPhp, unserialize, UnsupportedPhp } from '../src/laravel/php';
import type { SessionStore } from '../src/laravel/stores';
import { Session } from '../src/web/session';

test('serialized values survive a round trip byte for byte', () => {
  const samples = [
    'a:3:{s:6:"_token";s:4:"abcd";i:5;b:1;s:4:"name";s:8:"إدار";}', 'd:0.1;', 'N;', 'i:-3;',
    'O:29:"Illuminate\\Support\\MessageBag":2:{s:11:"\0*\0messages";a:1:{s:5:"email";a:1:{i:0;s:1:"x";}}s:9:"\0*\0format";s:8:":message";}',
  ];
  for (const text of samples) assert.equal(serialize(unserialize(Buffer.from(text))), text);
  assert.ok(unserialize(Buffer.from('d:0.1;')) instanceof PhpFloat);
});

test('content that cannot be kept unchanged is refused', () => {
  const binary = Buffer.concat([Buffer.from('s:1:"'), Buffer.from([0xff]), Buffer.from('";')]);
  for (const bad of ['a:1:{i:0;R:1;}', 's:9:"short";', 'i:99999999999999999999;', 'E:3:"A:B";', 'i:1;i:2;', 'a:9:{', '']) {
    assert.throws(() => unserialize(Buffer.from(bad)), UnsupportedPhp, bad);
  }
  assert.throws(() => unserialize(binary), UnsupportedPhp);
});

test('lists and keyed arrays convert like json_encode', () => {
  assert.deepEqual(toJs(toPhp({ a: [1, 'x', null], 7: true })), { a: [1, 'x', null], 7: true });
  assert.equal(serialize(toPhp({ 7: 1 })), 'a:1:{i:7;i:1;}');
});

test('a cookie opens only under its own name and with its own key', () => {
  const crypt = new Crypt([Buffer.alloc(32, 1)]);
  const cookie = crypt.encryptCookie('session', 'قيمة');
  assert.equal(crypt.decryptCookie('session', cookie), 'قيمة');
  assert.equal(crypt.decryptCookie('remember', cookie), null);
  assert.equal(new Crypt([Buffer.alloc(32, 2)]).decryptCookie('session', cookie), null);
  assert.equal(new Crypt([Buffer.alloc(32, 2), Buffer.alloc(32, 1)]).decryptCookie('session', cookie), 'قيمة');
  assert.equal(crypt.decryptCookie('session', 'junk'), null);
  assert.equal(crypt.decryptCookie('session', Buffer.from('null').toString('base64')), null);
});

function memory(files = new Map<string, string>()): SessionStore & { files: Map<string, string> } {
  return {
    files,
    read: (id) => Promise.resolve(files.has(id) ? Buffer.from(files.get(id)!) : null),
    write: (id, data) => { files.set(id, data); return Promise.resolve(); },
    destroy: (id) => { files.delete(id); return Promise.resolve(); },
  };
}

test('a flashed message lives for exactly one more request', async () => {
  const store = memory();
  const first = await Session.open(store, null);
  first.flash('success', 'تم');
  first.flashErrors({ name: ['مطلوب'] });
  await first.save();
  const second = await Session.open(store, first.id);
  assert.equal(second.get('success'), 'تم');
  assert.deepEqual(second.errorBags(), { default: { name: ['مطلوب'] } });
  await second.save();
  const third = await Session.open(store, first.id);
  assert.equal(third.get('success'), null);
  assert.deepEqual(third.errorBags(), {});
});

test('signing in changes the id and removes the old session', async () => {
  const store = memory();
  const session = await Session.open(store, null);
  await session.save();
  const { id, token } = session;
  session.put('login.id', 5);
  await session.regenerate();
  await session.save();
  assert.notEqual(session.id, id);
  assert.notEqual(session.token, token);
  assert.deepEqual([...store.files.keys()], [session.id]);
  assert.equal((await Session.open(store, session.id)).number('login.id'), 5);
});

test('a session id that is not 40 letters and digits is never used', async () => {
  const session = await Session.open(memory(new Map([['../../etc/passwd', 'a:0:{}']])), '../../etc/passwd');
  assert.match(session.id, /^[A-Za-z0-9]{40}$/);
});

test('PHP itself reads what we write', { skip: !hasPhp() }, () => {
  const text = serialize(toPhp({ name: 'إدارة', list: [1, true, null], nested: { 3: 'x' } }));
  const out = execFileSync('php', ['-r', 'echo json_encode(unserialize(stream_get_contents(STDIN)), JSON_UNESCAPED_UNICODE);'], { input: text });
  assert.equal(out.toString(), '{"name":"إدارة","list":[1,true,null],"nested":{"3":"x"}}');
});

test('"time ago" reads as Laravel writes it', { skip: !hasPhp() && 'php is not installed' }, () => {
  const now = new Date('2026-12-30T12:00:00Z');
  const seconds = [0, 1, 2, 5, 11, 60, 120, 599, 3600, 7200, 10800, 86_400, 172_800, 604_800, 1_209_600, 1_814_400, 2_592_000, 5_270_400, 8_000_000, 31_536_000, 63_158_400, 400_000_000];
  const code = `require '../vendor/autoload.php'; $n = Carbon\\Carbon::parse('${now.toISOString()}'); Carbon\\Carbon::setTestNow($n);
    echo json_encode(array_map(fn($s) => $n->copy()->subSeconds($s)->locale('ar')->diffForHumans(), [${seconds.join(',')}]), JSON_UNESCAPED_UNICODE);`;
  const laravel = JSON.parse(execFileSync('php', ['-r', code]).toString()) as string[];
  assert.deepEqual(seconds.map((s) => timeAgo(new Date(now.getTime() - s * 1000), now)), laravel);
});

function hasPhp() {
  try { execFileSync('php', ['-v'], { stdio: 'ignore' }); return true; } catch { return false; }
}
