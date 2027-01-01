import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { Injectable } from '@nestjs/common';
import type { Request, Response } from 'express';
import { runInContext } from '../common/context';
import { Databases } from '../prisma/databases';
import { CompanyRow, contactLine, Registry } from '../tenancy/registry';
import { ShellService } from './shell';

const escape = (text: string) => text.replace(/[&<>"']/g, (sign) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[sign] ?? '&#039;');

/** What a visitor sees at an address of no company, or of one that is closed: GuardTenantHost. Nothing of the system answers there. */
@Injectable()
export class ClosedPages {
  private readonly template = readFileSync(join(__dirname, 'closed.html'), 'utf8');
  constructor(private readonly registry: Registry, private readonly databases: Databases, private readonly shell: ShellService) {}

  async answer(shut: CompanyRow | 'unknown', req: Request, res: Response) {
    const company = shut === 'unknown' ? null : shut;
    // Someone was working when it closed: a whole new page, not a small window over their screen.
    if (company && req.get('x-inertia')) { res.status(409).set({ 'X-Inertia-Location': this.registry.address(company), 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-cache, private' }).end(); return; }
    const [status, title, ...lines] = company ? await this.words(company) : [404, 'الموقع غير موجود', 'لا توجد شركة مسجلة على هذا العنوان.'] as const;
    res.status(status).set('Cache-Control', 'no-cache, private');
    const first = (req.get('accept') ?? '').toLowerCase().split(',')[0]!.trim();
    if (/[/+]json/.test(first) || (req.get('x-requested-with') === 'XMLHttpRequest' && ['', '*/*', '*'].includes(first)) || /^\/api\/./.test(req.path)) { res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify({ message: title })); return; }
    const brand = await runInContext({ company: null, db: this.databases.open() }, () => this.shell.brand(company, !company));
    const words: Record<string, string> = {
      title, name: brand.displayNameAr, favicon: brand.faviconUrl, logo: brand.logoLightUrl, origin: `${req.protocol}://${req.get('host') ?? ''}`, status: String(status),
      primary: brand.colors.primary_color ?? '#1180ee', secondary: brand.colors.secondary_color ?? '#0B2A6F', accent: brand.colors.accent_color ?? '#4AA3DF',
    };
    const page = this.template.replace(/\{\{(\w+)\}\}/g, (_, key: string) => (key === 'lines' ? lines.map((line) => `<p class="crm-err__p">${escape(line)}</p>`).join('') : escape(words[key] ?? '')));
    res.type('html').send(page);
  }

  private async words(company: CompanyRow): Promise<[number, string, ...string[]]> {
    if (['provisioning', 'failed'].includes(company.status)) return [503, 'جارٍ تجهيز النظام', 'نظامك قيد التجهيز الآن. حدّث الصفحة بعد دقيقة.'];
    const rules = await this.registry.rules(); const contact = contactLine(rules) ?? 'تواصل مع روتك سيستمز.';
    return company.status === 'active'
      ? [402, 'انتهى الاشتراك', rules.expired_message ?? 'انتهت مدة اشتراك النظام. بياناتك محفوظة بالكامل وتعود فور التجديد.', contact]
      : [403, 'الحساب موقوف', rules.suspended_message ?? 'تم إيقاف هذا الحساب مؤقتاً. بياناتك محفوظة.', contact];
  }
}
