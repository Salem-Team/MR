import { createHash, createHmac } from 'node:crypto';
import { Inject, Injectable, Logger } from '@nestjs/common';
import { ENV, Env } from '../config/env';

/** Tells open pages that something changed, over the server Laravel's own broadcasts go to (Reverb or Pusher). With neither set up, pages keep asking every few seconds as they do now. */
@Injectable()
export class Broadcasts {
  private readonly log = new Logger('Broadcasts');
  /** For what is no service of its own, like the counting of the dashboard's figures. */
  static live?: Broadcasts;
  constructor(@Inject(ENV) private readonly env: Env) { Broadcasts.live = this; }
  get on() { return this.env.broadcast !== null; }

  /** Lets one open page listen to a channel of its own. */
  pass(socket: string, channel: string) {
    const { key, secret } = this.env.broadcast!;
    return { auth: `${key}:${createHmac('sha256', secret).update(`${socket}:${channel}`).digest('hex')}` };
  }

  /** Never stops the work it tells of: who misses it learns it at the next look. */
  async send(channel: string, event: string, data: Record<string, unknown>) {
    const { broadcast: to } = this.env;
    if (!to) return;
    const body = JSON.stringify({ name: event, channels: [`private-${channel}`], data: JSON.stringify(data) });
    const path = `/apps/${to.id}/events`;
    const query = `auth_key=${to.key}&auth_timestamp=${Math.floor(Date.now() / 1000)}&auth_version=1.0&body_md5=${createHash('md5').update(body).digest('hex')}`;
    const signature = createHmac('sha256', to.secret).update(`POST\n${path}\n${query}`).digest('hex');
    try {
      const answer = await fetch(`${to.url}${path}?${query}&auth_signature=${signature}`, { method: 'POST', body, headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(5000) });
      if (!answer.ok) this.log.warn(`${event}: the broadcast server answered ${answer.status}`);
    } catch (error) { this.log.warn(`${event}: ${error instanceof Error ? error.message : String(error)}`); }
  }
}
