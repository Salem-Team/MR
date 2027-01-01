// A signed-in browser on a NestJS server with a throwaway database. The checks here write to it: never point them at real data.
import { execFileSync } from 'node:child_process';

export const { NEST_URL, NEST_DB, WEB_PASSWORD } = process.env;
for (const name of ['NEST_URL', 'NEST_DB', 'WEB_PASSWORD']) if (!process.env[name]) throw new Error(`${name} is required`);
if (!/^(127\.0\.0\.1|localhost)$/.test(new URL(NEST_DB).hostname)) throw new Error('These checks write to the database: use a throwaway one on this machine');

export const sql = (text) => execFileSync('psql', [NEST_DB, '-qAt', '-v', 'ON_ERROR_STOP=1'], { encoding: 'utf8', input: text, maxBuffer: 1e9, stdio: ['pipe', 'pipe', 'pipe'] }).trim();
export const rows = (text) => JSON.parse(sql(`select coalesce(json_agg(t), '[]') from (${text}) t`));

export class Browser {
  cookies = {};
  async send(method, path, body, accept = 'application/json') {
    const res = await fetch(NEST_URL + path, { method, redirect: 'manual', body: body === undefined ? undefined : JSON.stringify(body), headers: {
      Accept: accept, 'X-Requested-With': 'XMLHttpRequest', Referer: `${NEST_URL}/dashboard`, Cookie: Object.entries(this.cookies).map((c) => c.join('=')).join('; '),
      ...(this.cookies['MR-XSRF-TOKEN'] && { 'X-XSRF-TOKEN': decodeURIComponent(this.cookies['MR-XSRF-TOKEN']) }), ...(body !== undefined && { 'Content-Type': 'application/json' }),
    } });
    for (const cookie of res.headers.getSetCookie()) { const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie); this.cookies[name] = value; }
    return { status: res.status, location: res.headers.get('location'), type: res.headers.get('content-type') ?? '', by: res.headers.get('x-powered-by') ?? '', text: await res.text() };
  }
  static async signIn(email) {
    const browser = new Browser();
    await browser.send('GET', '/login', undefined, 'text/html');
    const { status, text } = await browser.send('POST', '/login', { email, password: WEB_PASSWORD });
    if (status >= 400) throw new Error(`${email} cannot sign in: ${status} ${text.slice(0, 200)}`);
    return browser;
  }
}
/** Runs the work on every item, some at a time, in order of arrival. */
export async function each(items, atOnce, work) {
  const queue = items.entries();
  await Promise.all(Array.from({ length: atOnce }, async () => { for (const [i, item] of queue) await work(item, i); }));
}
