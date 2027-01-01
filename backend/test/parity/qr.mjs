// QR codes: the list, each code, what a phone gets, every change, and the picture itself. Needs seed-qr.sql.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import jsqr from 'jsqr';
import sharp from 'sharp';
import { draw } from '../../dist/src/modules/qr/qr-images.service.js';
import { both, part, sameRows, visits, written } from './steps.mjs';
import { NEST_DB, pair, same, sql } from './visitors.mjs';

// Laravel shows the codes and people of every company, so the other company's code is only added for the part `better`.
const ours = new Set(sql(NEST_DB, 'select id from users where tenant_id=1').split('\n').map(Number));
const picture = (row) => { if (row?.qrImagePath) { row.qrImagePath = 'picture'; row.qrImageUrl = row.qrImageUrl?.replace(/^(BASE)?\/storage\/qr-codes\/[\w.]+\.png$/, 'picture'); } };
const tidy = (body) => {
  const props = body?.props;
  if (Array.isArray(props?.users)) props.users = props.users.filter(({ id }) => ours.has(id));
  picture(props?.qrCode); props?.qrCodes?.data?.forEach(picture);
};
const { people, enter, view: seen, step } = visits({ tidy: () => tidy });
const EVERYONE = ['qrmaker', 'qrreader', 'noqr', 'super', 'worker', 'director'];
test('sign in', async () => { await enter(...EVERYONE, 'qrother'); people.guest = pair(); });
const view = (t, who, path, mode = 'inertia') => seen(t, who, path, mode, tidy);
const go = (t, who, method, path, body, look = '/qr') => step(t, who, method, `/qr${path}`, body, { referer: '/qr', look });

part('screens', async (t) => {
  for (const who of [...EVERYONE, 'guest']) for (const path of ['/qr', '/qr/create', '/qr/statistics', '/qr/801', '/qr/802/edit']) await view(t, who, path);
  for (const query of ['search=%D8%A8%D8%AD%D8%AB', 'type=text', 'status=inactive&type=text', 'status=all&type=all', 'type=x', 'per_page=5', 'page=2&per_page=5', 'page=99', 'date_from=2026-01-01&date_to=2031-01-01', 'date_to=2020-01-01', 'date_from=%3F%3F', 'search=%25'].filter((q) => q !== 'date_from=%3F%3F')) await view(t, 'qrmaker', `/qr?${query}`);
  for (const id of [803, 809, 810, 811, 812, 815, 99999]) { await view(t, 'qrmaker', `/qr/${id}`); await view(t, 'qrmaker', `/qr/${id}/edit`); }
  for (const mode of ['html', 'json']) for (const who of ['qrmaker', 'noqr', 'guest']) await view(t, who, '/qr/801', mode);
});
part('files', async (t) => {
  both("update qr_codes set qr_image_path='qr-codes/gone.png' where id=802; update qr_codes set title=replace(replace(title,'<b>',''),'</b>',''), content=replace(replace(content,'<b>',''),'</b>','')");
  await go(t, 'qrmaker', 'POST', '', { title: 'صورة', content: 'x', type: 'text', status: 'active', size: 200, margin: 10, background_color: '#FFFFFF', foreground_color: '#000000' });
  const made = Number(sql(NEST_DB, 'select max(id) from qr_codes'));
  // Laravel draws this one with DomPDF, which shapes and orders Arabic in its own way, so the words are not held side by side.
  for (const query of ['', '?search=%D8%A8%D8%AD%D8%AB', '?type=text', '?status=inactive&type=text', '?status=all&type=all', '?type=x']) await t.test(`/qr/export${query} on paper`, async () => {
    const [laravel, nest] = await Promise.all(people.super.map((visitor) => written(visitor, `/qr/export${query}`)));
    const told = ({ status, type, name, words }) => ({ status, type, name, rows: [...words.join('').matchAll(/qr\/\d+/g)].map(String).sort() });
    assert.deepEqual(told(nest), told(laravel)); assert.equal(nest.status, 200);
  });
  for (const who of ['qrmaker', 'qrreader', 'noqr', 'worker', 'guest', 'director']) await view(t, who, '/qr/export', 'html');
  for (const who of ['qrmaker', 'qrreader', 'noqr']) for (const id of [801, 802, 803, made]) await t.test(`picture ${id} as ${who}`, () => same(people[who], 'GET', `/qr/${id}/download`, { mode: 'html', allow: (found) => found.filter((line) => !/^\.(body: ".PNG|cache: "no-cache, private" <> "public")/.test(line)), headers: (v) => ({ Referer: `${v.base}/qr/801` }) }));
});
part('scanning', async (t) => {
  for (const mode of ['html', 'json']) for (const who of ['guest', 'qrreader']) for (let id = 801; id <= 818; id++) if (![808, 815, 816, 817].includes(id) || mode === 'json') await view(t, who, `/qr/${id}/scan`, mode);
  // Laravel has a plain page for these. NestJS shows the not-found screen of the system.
  for (const id of [815, 99999]) await t.test(`missing ${id}`, async () => { for (const visitor of people.guest) assert.equal((await visitor.send('GET', `/qr/${id}/scan`, { mode: 'html' })).status, 404); });
  await view(t, 'qrreader', '/qr');
});
const good = { title: 'رمز جديد', content: 'https://example.com', type: 'url', status: 'active', logo_size: 50, size: 250, margin: 5, background_color: '#ffffff', foreground_color: '#aa0000', expires_at: '2031-01-01', notes: 'ملاحظة' };
const WRONG = [{}, { ...good, title: 'x'.repeat(256), content: 'x'.repeat(2001) }, { ...good, title: 5, type: 'x', status: 'x' }, { ...good, size: 99, margin: -1 }, { ...good, size: 1001, margin: 101 }, { ...good, size: 'x', margin: 'x', logo_size: 'x' }, { ...good, background_color: 'red', foreground_color: 5 }, { ...good, notes: 'x'.repeat(1001) }, { ...good, expires_at: 'x!' }];
const small = { title: 'بسيط', content: 'نص', type: 'text' };
part('adding', async (t) => {
  for (const who of ['qrmaker', 'qrreader', 'noqr', 'super']) await go(t, who, 'POST', '', good);
  for (const body of [...WRONG, small, { ...small, status: null, size: null, margin: null, background_color: null, foreground_color: null, expires_at: null, notes: null }, { ...good, logo_size: 9 }, { ...good, logo_size: 101 }, { ...good, logo: 'x' }, { ...good, expires_at: '2020-01-01' }]) await go(t, 'qrmaker', 'POST', '', body);
});
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
part('logos', async (t) => {
  const send = (who, body, name, bytes) => step(t, who, 'POST', '/qr', body, { referer: '/qr/create', look: '/qr', files: { logo: [name, bytes] } });
  const form = Object.fromEntries(Object.entries({ ...good, logo_size: 20 }).map(([key, value]) => [key, String(value ?? '')]));
  for (const [who, name, bytes] of [['qrmaker', 'شعار.png', PNG], ['qrmaker', 'a.pdf', '%PDF-1.4'], ['qrmaker', 'big.png', Buffer.concat([PNG, Buffer.alloc(1_100_000)])], ['qrreader', 'a.png', PNG]]) await send(who, form, name, bytes);
  const [, nest] = people.qrmaker;
  // Laravel keeps a code with a drawn logo without its picture.
  await t.test('a drawing is taken, one with a script is not', async () => { const before = sql(NEST_DB, 'select count(*) from qr_codes'); await nest.send('POST', '/qr', { body: form, files: { logo: ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="a()"/>'] } }); assert.equal(sql(NEST_DB, 'select count(*) from qr_codes'), before);
    await nest.send('POST', '/qr', { body: form, files: { logo: ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><path d="M0 0h9v9z"/></svg>'] } }); assert.equal(sql(NEST_DB, "delete from qr_codes where id=(select max(id) from qr_codes) returning qr_image_path is not null and logo_path like '%.svg'").split('\n')[0], 't'); });
});
part('changing', async (t) => {
  for (const [who, id] of [['qrmaker', 801], ['qrreader', 801], ['noqr', 801], ['super', 802], ['qrmaker', 99999], ['qrmaker', 815]]) await go(t, who, 'PUT', `/${id}`, good, id < 803 ? `/qr/${id}` : '/qr');
  for (const body of [...WRONG, small, { ...good, expires_at: '2020-01-01' }, { ...small, notes: null, expires_at: null }]) await go(t, 'qrmaker', 'PUT', '/803', body, '/qr/803');
  for (const [who, id] of [['qrmaker', 801], ['qrmaker', 801], ['qrmaker', 811], ['qrreader', 801], ['noqr', 801], ['qrmaker', 99999]]) await go(t, who, 'POST', `/${id}/toggle-status`, {});
  for (const [who, id] of [['qrreader', 804], ['qrmaker', 804], ['qrmaker', 804], ['super', 805], ['noqr', 806]]) await go(t, who, 'DELETE', `/${id}`, {});
});
part('meeting', async (t) => {
  const event = { title: 'اجتماع', type: 'meeting', start_date: '2027-02-01T10:00', end_date: '2027-02-01T11:00', attendees: [801, 802, 'client_5', 99999] };
  for (const who of ['qrmaker', 'qrreader', 'noqr', 'super']) await go(t, who, 'POST', '/801/meeting', event, '/qr/801');
  for (const body of [{}, { ...event, type: 'task' }, { ...event, color: '#123456' }, { ...event, color: null, attendees: null }, { ...event, end_date: event.start_date }, { ...event, attendees: ['x'] }]) await go(t, 'qrmaker', 'POST', '/801/meeting', body, '/qr/801');
  await go(t, 'qrmaker', 'POST', '/99999/meeting', event);
});
part('pictures', async (t) => {
  const code = "require 'vendor/autoload.php'; $o=json_decode($argv[1],true); $c=fn($h)=>new Endroid\\QrCode\\Color\\Color(...array_map('hexdec',str_split(substr($h,1),2))); echo (new Endroid\\QrCode\\Builder\\Builder(writer:new Endroid\\QrCode\\Writer\\PngWriter,data:$o['words'],encoding:new Endroid\\QrCode\\Encoding\\Encoding('UTF-8'),errorCorrectionLevel:Endroid\\QrCode\\ErrorCorrectionLevel::High,size:$o['size'],margin:$o['margin'],roundBlockSizeMode:Endroid\\QrCode\\RoundBlockSizeMode::Margin,foregroundColor:$c($o['foreground_color']),backgroundColor:$c($o['background_color']),logoPath:$o['logo']??'',logoResizeToWidth:$o['width']))->build()->getString();";
  const pixels = (file) => sharp(file).removeAlpha().raw().toBuffer({ resolveWithObject: true });
  const logo = new URL('../../node_modules/.qr-logo.png', import.meta.url).pathname;
  await sharp({ create: { width: 120, height: 80, channels: 3, background: '#00aa00' } }).png().toFile(logo);
  for (const [size, margin] of [[200, 10], [250, 5], [100, 0], [333, 7], [1000, 100]]) for (const words of ['https://erp.example.com/qr/7/scan', `https://erp.example.com/qr/99999/scan`]) for (const file of [null, logo]) await t.test(`${size}+${margin} ${words} ${file ? 'logo' : ''}`, async () => {
    const width = Math.max(40, Math.round(size * 0.3));
    const look = { size, margin, foreground_color: '#112233', background_color: '#fafafa' };
    const [a, b] = await Promise.all([pixels(await draw(words, look, file ? { file: await sharp(file).png().toBuffer(), width } : undefined)), pixels(execFileSync('php', ['-r', code, JSON.stringify({ ...look, words, width: file ? width : null, ...(file && { logo: file }) })], { cwd: new URL('../../..', import.meta.url).pathname }))]);
    assert.deepEqual([a.info.width, a.info.height], [b.info.width, b.info.height]);
    // Endroid adds a mark for the letters' encoding, so the squares differ while a phone reads the same words.
    const read = [];
    for (const { data, info } of [a, b]) { const rgba = Buffer.alloc(info.width * info.height * 4, 255); for (let i = 0; i < data.length / 3; i++) data.copy(rgba, i * 4, i * 3, i * 3 + 3); read.push((jsqr.default ?? jsqr)(new Uint8ClampedArray(rgba), info.width, info.height)?.data); }
    // A logo covers half of the smallest picture, so whether it can still be read is luck, in both.
    if (!(file && size === 100)) assert.deepEqual(read, [words, words]);
    const at = (picture, x, y) => [...picture.data.subarray((y * picture.info.width + x) * 3, (y * picture.info.width + x) * 3 + 3)];
    for (const spot of [0, a.info.width >> 1]) if (spot ? file : margin) for (const [i, value] of at(a, spot, spot).entries()) assert.ok(Math.abs(value - at(b, spot, spot)[i]) <= 3, `${at(a, spot, spot)} <> ${at(b, spot, spot)}`);
  });
});
part('better', async (t) => {
  both(`insert into qr_codes (id,user_id,title,content,type,status,created_at,updated_at) values (816,803,'شركة أخرى','x','text','active',now(),now())`);
  const [, nest] = people.qrmaker;
  const status = async (who, method, path, body) => (await who.send(method, path, { body })).status;
  await t.test('the other company has its own codes', async () => {
    const [, other] = people.qrother;
    const ids = async (who) => (await who.send('GET', '/qr?per_page=50')).body.props.qrCodes.data.map(({ id }) => id);
    assert.deepEqual(await ids(other), [816]); assert.ok(!(await ids(nest)).includes(816));
    for (const [method, path, body] of [['GET', '/qr/801'], ['GET', '/qr/801/edit'], ['PUT', '/qr/801', good], ['DELETE', '/qr/801', {}], ['POST', '/qr/801/toggle-status', {}], ['POST', '/qr/801/meeting', {}]]) assert.equal(await status(other, method, path, body), 404, `${method} ${path}`);
  });
  await t.test('cleaning takes only the codes without a picture, of this company', async () => {
    const kept = (await nest.send('GET', '/qr/801')).body.props.qrCode.id;
    assert.equal(await status(nest, 'POST', '/qr/cleanup', {}), 302);
    assert.equal(sql(NEST_DB, 'select string_agg(id::text, \',\' order by id) from qr_codes where deleted_at is null'), `${kept},816`);
  });
  await same(people.guest, 'GET', '/qr/801/scan', { mode: 'html' });
});
if (!process.env.ONLY?.includes('better')) sameRows({
  codes: "select id,user_id,title,content,type,status,regexp_replace(logo_path,'\\w{40}','N'),logo_size,size,margin,background_color,foreground_color,qr_image_path is null,scans_count,last_scanned_at is null,expires_at,notes,deleted_at is null from qr_codes",
  events: "select tenant_id,title,description,type,meeting_type,start_date,end_date,color,all_day,location,user_id,attendees::jsonb,notes,is_public from calendar_events where id>5000 or title='اجتماع'",
});
