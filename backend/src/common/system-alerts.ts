import { Inject, Injectable, Logger } from '@nestjs/common';
import type { Prisma } from '@prisma/client';
import { ENV, Env } from '../config/env';
import { context } from './context';
import { iso8601, wallClockNow } from './dates';
import { html } from './html';
import { Mailer } from './mailer';
import { ShellService } from '../web/shell';

/** Faults of the system itself, for its own page; and by Telegram or mail where the settings ask for it. */
@Injectable()
export class SystemAlerts {
  private readonly log = new Logger('Alerts');
  constructor(@Inject(ENV) private readonly env: Env, private readonly mailer: Mailer, private readonly shell: ShellService) {}

  async raise(type: string, severity: 'warning' | 'critical', title: string, message: string, details: Prisma.InputJsonObject) {
    const { enabled, alerts, telegram, email } = this.env.web!.observability;
    if (!enabled || !alerts) return;
    const now = wallClockNow(this.env.timezone);
    const at = iso8601(this.env.timezone, now);
    await context().db.observability_system_alerts.create({ data: { type, severity, title, message, context: details, created_at: now, updated_at: now } });
    try {
      if (telegram) {
        const text = String(html`<b>[${severity}]</b> ${title}\n${message.length > 3500 ? `${message.slice(0, 3500)}...` : message}\n<i>${at}</i>`);
        const answer = await fetch(`https://api.telegram.org/bot${telegram.token}/sendMessage`, { method: 'POST', body: new URLSearchParams({ chat_id: telegram.chat, text, parse_mode: 'HTML', disable_web_page_preview: '1' }), signal: AbortSignal.timeout(8000) });
        if (!answer.ok) this.log.warn(`Telegram answered ${answer.status}`);
      }
      if (severity === 'critical' && email) await this.mailer.send({ to: email, subject: `[${await this.shell.companyName()}] تنبيه حرج: ${title}`, body: html`<p dir="rtl">تنبيه حرج من مراقبة النظام:</p><p dir="rtl">العنوان: ${title}<br>الرسالة: ${message}<br>الوقت: ${at}</p>` });
    } catch (error) {
      // Not the address: it holds the bot's token.
      this.log.warn(`An alert was not sent on: ${error instanceof Error ? error.name : 'error'}`);
    }
  }
}
