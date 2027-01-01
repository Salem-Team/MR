import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { Inject, Injectable, Logger } from '@nestjs/common';
import { sendNotification } from 'web-push';
import { ENV, Env } from '../config/env';
import { context } from './context';

interface Keys { subject: string; publicKey: string; privateKey: string }
export interface Pushed { title: string; message: string; url: string | null; ids: Map<bigint, string> }

/** Push services have a name on the public internet. An address that a browser never gave could point into our own network. */
export const isPushService = (endpoint: string) => {
  if (!URL.canParse(endpoint)) return false;
  const { protocol, hostname, port } = new URL(endpoint);
  return protocol === 'https:' && !port && /\.[a-z]{2,}$/i.test(hostname) && !/\.(local|localhost|internal|lan|home|test)$/i.test(hostname);
};

/** Notifications that reach a browser while the system is closed. */
@Injectable()
export class Push {
  private readonly log = new Logger('Push');
  private found?: Promise<Keys | null>;
  constructor(@Inject(ENV) private readonly env: Env) {}

  /** From the environment, or from the file where Laravel's command left them. null: nobody made any, so nothing is sent. */
  keys = () => (this.found ??= this.read());
  private async read(): Promise<Keys | null> {
    const { push, storagePath, appHost } = this.env.web!;
    const fallback = push.subject || (this.env.mail.from.address !== 'hello@example.com' ? this.env.mail.from.address : `webpush@${appHost ?? 'localhost'}`);
    const named = (subject: string) => (/^(mailto:|https:\/\/)/.test(subject) ? subject : `mailto:${subject}`);
    if (push.publicKey && push.privateKey) return { subject: named(fallback), publicKey: push.publicKey, privateKey: push.privateKey };
    try {
      const held = JSON.parse(await readFile(join(storagePath, 'app/private/webpush_vapid.json'), 'utf8')) as { subject?: string; public_key?: string; private_key?: string };
      return held.public_key && held.private_key ? { subject: named(held.subject?.trim() || fallback), publicKey: held.public_key.trim(), privateKey: held.private_key.trim() } : null;
    } catch { return null; }
  }

  /** `ids`: the notification that each person got. Never stops the work it tells of, and nobody waits for it. */
  async send({ title, message, url, ids }: Pushed) {
    const keys = await this.keys();
    if (!keys || !ids.size) return;
    const { db } = context();
    const browsers = await db.push_subscriptions.findMany({ where: { subscribable_type: 'App\\Models\\User', subscribable_id: { in: [...ids.keys()] } } });
    await Promise.all(browsers.filter((browser) => browser.public_key && browser.auth_token && isPushService(browser.endpoint)).map(async (browser) => {
      // Without a picture the page's own worker puts the company's.
      const payload = { title: title || 'إشعار جديد', body: message || 'لديك إشعار جديد', tag: 'tenant-notification', data: { url: url || '/notifications/history', notification_id: ids.get(browser.subscribable_id) }, actions: [{ title: 'فتح الإشعار', action: 'open_notification' }] };
      try {
        await sendNotification({ endpoint: browser.endpoint, keys: { p256dh: browser.public_key!, auth: browser.auth_token! } }, JSON.stringify(payload), { vapidDetails: keys, contentEncoding: browser.content_encoding === 'aes128gcm' ? 'aes128gcm' : 'aesgcm', timeout: 10_000 });
      } catch (error) {
        // The browser took its permission back.
        if ([404, 410].includes((error as { statusCode?: number }).statusCode ?? 0)) await db.push_subscriptions.deleteMany({ where: { id: browser.id } });
        else this.log.warn(error instanceof Error ? error.message : String(error));
      }
    }));
  }
}
