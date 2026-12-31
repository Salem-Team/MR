import 'reflect-metadata';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import express from 'express';
import type { AddressInfo } from 'node:net';
import { runInContext } from '../src/common/context';
import { html, raw } from '../src/common/html';
import { settingDefault } from '../src/common/settings';
import { file, image, kinds, maxKilobytes, named, storedAs, typeOf, Upload, uploads } from '../src/common/uploads';

const PNG = Buffer.from('89504e470d0a1a0a0000', 'hex');
const upload = (name: string, mime: string, size = 1024) => new Upload(name, '/none', size, mime);

test('a file is known by its bytes, not its name', () => {
  assert.deepEqual([Buffer.from('%PDF-1.4'), PNG, Buffer.from('ffd8ffe0', 'hex'), Buffer.from('PK\x03\x04 [Content_Types].xml xl/workbook'), Buffer.from('PK\x03\x04 a.txt'), Buffer.from(' <!doctype html>'), Buffer.from('<svg onload=x>'), Buffer.from('words'), Buffer.from([1, 0, 2]), Buffer.alloc(0)].map(typeOf),
    ['application/pdf', 'image/png', 'image/jpeg', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'text/html', 'image/svg+xml', 'text/plain', 'application/octet-stream', 'application/x-empty']);
});
test('what a form accepts', async () => {
  assert.equal(await kinds('pdf')(upload('a.pdf', 'application/pdf'), 'x'), null);
  assert.ok(await kinds('pdf')(upload('a.pdf', 'text/html'), 'x')); assert.ok(await kinds('jpg', 'txt')(upload('a.php', 'image/jpeg'), 'x')); assert.equal(await kinds('jpeg')(upload('a', 'image/jpeg'), 'x'), null);
  assert.equal(await named('dwg')(upload('A.DWG', 'text/plain'), 'x'), null); assert.ok(await named('dwg')(upload('dwg', 'text/plain'), 'x'));
  assert.ok(await image(upload('a.png', 'image/svg+xml'), 'x')); assert.ok(await file('a.pdf', 'x')); assert.ok(await maxKilobytes(1)(upload('a', '', 1025), 'x')); assert.equal(await maxKilobytes(1)(upload('a', '', 1024), 'x'), null);
});
test('no file is kept under a name that runs as a page', () => {
  assert.match(storedAs(upload('x.PDF', 'application/pdf')), /^\d+_\w{10}\.PDF$/);
  for (const name of ['x.html', 'x.svg', 'x.php', 'x.pHp5']) assert.match(storedAs(upload(name, 'application/pdf')), /\.pdf$/, name);
  assert.match(storedAs(upload('x.html', 'text/plain')), /\.txt$/); assert.doesNotMatch(storedAs(upload('noending', 'text/plain')), /\./);
});
test('a form with files lands in the body where PHP puts it', async () => {
  const app = express();
  app.use(uploads(1000)); app.use((req, res) => { res.json({ method: req.method, body: req.body as unknown }); });
  const server = app.listen(0, '127.0.0.1'); await new Promise((done) => server.once('listening', done));
  const url = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
  try {
    const form = new FormData(); form.append('_method', 'put'); form.append('rows[2][name]', 'صف'); for (const name of ['one.png', '../two.png']) form.append('files[f_1][]', new Blob([PNG]), name); form.append('__proto__[x]', new Blob([PNG]), 'bad');
    const { method, body } = await (await fetch(url, { method: 'POST', body: form })).json() as { method: string; body: { rows: unknown; files: { f_1: Upload[] } } };
    assert.equal(method, 'PUT'); assert.match(JSON.stringify(body.rows), /صف/);
    assert.deepEqual(body.files.f_1.map(({ name, mime }) => [name, mime]), [['one.png', 'image/png'], ['two.png', 'image/png']]);
    assert.equal(({} as { x?: unknown }).x, undefined);
    const big = new FormData(); big.append('a', new Blob([Buffer.alloc(2000)]), 'a'); assert.equal((await fetch(url, { method: 'POST', body: big })).status, 413);
  } finally { server.close(); }
});
test('what goes into a printed page is escaped', () => assert.equal(String(html`<b>${'<i>"&'}</b>${[html`<p>${1}</p>`, raw('<br>')]}${null}${false}`), '<b>&lt;i&gt;&quot;&amp;</b><p>1</p><br>'));
test('no company is shown the details of the one the system was first written for', () => {
  const at = (company: { slug: string; name: string; modules: string[] } | null) => runInContext({ company, db: null as never }, () => ['boq.company_name', 'boq.footer_phone'].map(settingDefault));
  assert.ok(at(null).every(Boolean)); assert.deepEqual(at({ slug: 'x', name: 'شركة أخرى', modules: [] }), ['شركة أخرى', '']);
});
