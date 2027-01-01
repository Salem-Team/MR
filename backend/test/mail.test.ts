import assert from 'node:assert/strict';
import { createServer, type AddressInfo } from 'node:net';
import { test } from 'node:test';
import { Mailer } from '../src/common/mailer';
import { html } from '../src/common/html';

/** A mail server that keeps what it is given. */
async function post(companyName: () => Promise<string>) {
  let kept = ''; let reading = false;
  const server = createServer((socket) => {
    socket.write('220 test\r\n');
    socket.on('data', (data) => {
      const text = data.toString();
      if (reading) { kept += text; if (kept.endsWith('\r\n.\r\n')) { reading = false; socket.write('250 kept\r\n'); } return; }
      if (text.startsWith('DATA')) { reading = true; socket.write('354 go\r\n'); } else if (text.startsWith('QUIT')) socket.end('221 bye\r\n'); else socket.write('250 ok\r\n');
    });
  });
  await new Promise<void>((done) => server.listen(0, '127.0.0.1', done));
  const mail = { from: { address: 'office@example.test', name: 'Settings' }, server: { host: '127.0.0.1', port: (server.address() as AddressInfo).port, secure: false, ignoreTLS: true } };
  try { await new Mailer({ mail } as never, { companyName } as never).send({ to: 'client@example.test', subject: 'Offer', body: html`<p>Hello</p>` }); } finally { server.close(); }
  return kept;
}

test('mail carries the company\'s name, and the settings\' only when it cannot be read', async () => {
  assert.match(await post(() => Promise.resolve('The Office')), /^From: The Office <office@example\.test>\r$/m);
  assert.match(await post(() => Promise.reject(new Error('no database'))), /^From: Settings <office@example\.test>\r$/m);
});
