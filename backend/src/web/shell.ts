import { request as httpRequest } from 'node:http';
import { request as httpsRequest } from 'node:https';
import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import { web } from '../common/context';

export interface PageObject { component: string; props: Record<string, unknown>; url: string; version: string }
interface Shell { html: string; headers: Record<string, string>; nonce: string; page: PageObject; readAt: number;
  /** What the company tells search engines about itself: its name, address and logo. */
  organization: Record<string, unknown>;
}

const HEADERS = ['x-frame-options', 'x-content-type-options', 'x-xss-protection', 'referrer-policy', 'permissions-policy', 'content-security-policy', 'strict-transport-security'];
const MAX_AGE = 30_000;

export const escape = (text: string) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]!);
const unescape = (text: string) => text.replace(/&(amp|lt|gt|quot|#0?39);/g, (_, name: string) => ({ amp: '&', lt: '<', gt: '>', quot: '"' })[name] ?? "'");

/**
 * The HTML around every screen, and the values that depend on the host only (name, colours, contact details).
 * shortcut: read from Laravel's sign-in page and reused for 30 seconds, build it here when Laravel is retired.
 */
@Injectable()
export class ShellService {
  private readonly shells = new Map<string, Promise<Shell>>();

  constructor(@Inject(ENV) private readonly env: Env) {}

  async current(): Promise<Shell> {
    const { origin } = web();
    const known = this.shells.get(origin);
    if (known) {
      const shell = await known;
      if (Date.now() - shell.readAt < MAX_AGE) return shell;
    }
    // Another request may have started reading while this one waited.
    if (this.shells.get(origin) !== known) return this.shells.get(origin)!;
    // Host names come from the visitor: do not let invented ones pile up.
    if (this.shells.size >= 200) this.shells.clear();
    const reading = this.read(origin);
    this.shells.set(origin, reading);
    reading.catch(() => { if (this.shells.get(origin) === reading) this.shells.delete(origin); });
    return reading;
  }

  /** The contact details or the name of the articles changed: the next screen must show them. shortcut: this process only, others follow within 30 seconds. */
  forget() { this.shells.delete(web().origin); }

  render(shell: Shell, page: PageObject, nonce: string, token: string): { html: string; csp: string } {
    const { origin } = web();
    const swap = (text: string) => text.replaceAll(shell.nonce, nonce);
    const here = escape(origin + page.url.split('?')[0]!.replace(/^\/$/, ''));
    // Replaced through functions: "$&" inside the data must stay as it is.
    const html = swap(shell.html)
      .replace(/(<meta name="csrf-token" content=")[^"]*/, (_, start: string) => start + token)
      .replace(/(<link rel="canonical" href=")[^"]*/, (_, start: string) => start + here)
      .replace(/(<meta property="og:url" content=")[^"]*/, (_, start: string) => start + here)
      .replace(/(<div id="app" data-page=")[^"]*/, (_, start: string) => start + escape(JSON.stringify(page)));
    return { html, csp: swap(shell.headers['content-security-policy'] ?? '') };
  }

  private async read(origin: string): Promise<Shell> {
    const target = new URL('/login', this.env.legacyUrl);
    const { protocol, host } = new URL(origin);
    const send = target.protocol === 'https:' ? httpsRequest : httpRequest;
    const { html, headers } = await new Promise<{ html: string; headers: Record<string, string> }>((resolve, reject) => {
      const req = send(target, { headers: { host, accept: 'text/html', 'x-forwarded-host': host, 'x-forwarded-proto': protocol.slice(0, -1) }, timeout: 10_000 }, (res) => {
        const parts: Buffer[] = [];
        res.on('data', (part: Buffer) => parts.push(part));
        res.on('error', reject);
        res.on('end', () => {
          if (res.statusCode !== 200) return reject(new Error(`Laravel answered ${res.statusCode} for the page layout`));
          resolve({
            html: Buffer.concat(parts).toString('utf8'),
            headers: Object.fromEntries(HEADERS.flatMap((name) => (typeof res.headers[name] === 'string' ? [[name, res.headers[name]]] : []))),
          });
        });
      });
      req.on('timeout', () => req.destroy(new Error('Laravel took too long to send the page layout')));
      req.on('error', reject);
      req.end();
    });
    const data = /<div id="app" data-page="([^"]*)"/.exec(html)?.[1];
    const nonce = /<script nonce="([^"]+)"/.exec(html)?.[1];
    if (!data || !nonce) throw new Error('Laravel sent a page layout without its data or nonce');
    const { '@context': _, ...organization } = JSON.parse(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/.exec(html)?.[1] ?? '{}') as Record<string, unknown>;
    return { html, headers, nonce, page: JSON.parse(unescape(data)) as PageObject, organization, readAt: Date.now() };
  }
}
