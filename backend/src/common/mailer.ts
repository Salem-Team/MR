import { Inject, Injectable, Logger } from '@nestjs/common';
import { createTransport } from 'nodemailer';
import { ENV, Env } from '../config/env';
import { context } from './context';
import type { Html } from './html';

export interface Letter { to: string; subject: string; body: Html; files?: { name: string; bytes: Buffer }[] }

/** Sends mail as Laravel's MAIL_* settings say. */
@Injectable()
export class Mailer {
  private readonly log = new Logger('Mail');
  private transport?: ReturnType<typeof createTransport>;
  constructor(@Inject(ENV) private readonly env: Env) {}

  /** Throws when the mail server does not take it. */
  async send({ to, subject, body, files = [] }: Letter): Promise<void> {
    const { from, server } = this.env.mail;
    if (!server) { this.log.log(`Not sent, as MAIL_MAILER says: "${subject}"`); return; }
    this.transport ??= createTransport(server);
    await this.transport.sendMail({
      from: { address: from.address, name: context().company?.name ?? from.name }, to, subject, html: String(body), attachments: files.map(({ name, bytes }) => ({ filename: name, content: bytes, contentType: 'application/pdf' })),
    });
  }
}
