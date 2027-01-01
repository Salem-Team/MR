import { randomBytes } from 'node:crypto';
import { All, Controller, Get, Inject, Param, Post, Put, Res } from '@nestjs/common';
import { compare, hash } from 'bcrypt';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { RateLimiter } from '../../auth/rate-limiter';
import { NOBODY } from '../../auth/sign-in.service';
import { context, PanelAdmin, web } from '../../common/context';
import { dayText, wallClockNow } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { between, both, Check, eachOf, flag, integer, list, atLeast, matches, nullable, oneOf, parseDay, plainForm, required, say, string, text } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { image, kinds, maxKilobytes, Upload } from '../../common/uploads';
import { ENV, Env } from '../../config/env';
import catalogue from '../../tenancy/modules.json';
import { CompanyRow, lastPaidDay, monthsOf, PLANS, Registry, withRequired } from '../../tenancy/registry';
import { Screen } from '../../web/screen';
import { ShellService } from '../../web/shell';
import { NotFound, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { Provisioner } from './provisioner';

const MODULES = Object.keys(catalogue.modules);
const email: Check = (value, label) => (isEmail(value, { require_tld: false }) ? null : `يرجى إدخال بريد إلكتروني صحيح في ${label}.`);
const months: Check = both(integer, (value, label) => (Number(value) >= 1 && Number(value) <= 120 ? null : `يجب أن تكون قيمة ${label} بين 1 و 120.`));
/** The list on the operator's screen was older than the company's state. */
const moved = () => new ValidationError({ status: ['حالة الشركة تغيّرت. حدّث الصفحة وحاول مرة أخرى.'] });
const color = required(say('اكتب اللون مثل ‎#1D6FF2.', matches(/^#[0-9a-fA-F]{6}$/)));
const MONTHS = 'حدد عدد الشهور.';
const planRules = (body: Record<string, unknown>) => ({ plan: required(oneOf(...PLANS)), months: (body.plan === 'custom' ? required : nullable)(months) });
const moduleRules = (body: Record<string, unknown>, field: string) => ({ [field]: required(both(list, atLeast(1))), ...eachOf(body, field, { '': () => required(oneOf(...MODULES)) }) });
const MODULES_NEEDED = 'اختر موديولاً واحداً على الأقل.';

/** The operator's panel: the companies of this server, their subscriptions and the rules for all of them. Nothing of what a company keeps is shown here. Answers on PLATFORM_ADMIN_DOMAIN only. */
@Controller('~panel')
@Screen('panel')
export class PanelController {
  constructor(
    @Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly registry: Registry, private readonly provisioner: Provisioner,
    private readonly limiter: RateLimiter, private readonly files: PublicFiles, private readonly shell: ShellService,
  ) {}
  private get now() { return wallClockNow(this.env.timezone); }
  private get admin(): PanelAdmin { return context().panel!.admin!; }

  @Get('login')
  @Screen('panel-guest')
  show(@Res() _res: Response) { return context().panel!.admin ? this.web.redirect('/') : this.web.page('Platform/Login', {}); }

  @Post('login')
  @Screen('panel-guest')
  async login(@Res() _res: Response) {
    const { ip, cache } = web();
    if (this.limiter.hit(`panel:${ip}`, 10) < 0) throw new TooManyRequests(10);
    const form = await plainForm({ email: required(email), password: required(string()) });
    // Per account, on top of the limit per address.
    const key = `platform-login:${text(form.email).toLowerCase()}`; const tries = (await cache.get(key)) ?? 0;
    if (tries >= 10) throw new ValidationError({ email: ['محاولات كثيرة. حاول بعد 15 دقيقة.'] });
    const [admin] = await this.registry.db.$queryRaw<PanelAdmin[]>`select id, name, email, password, must_change_password, remember_token from platform_admins where email = ${text(form.email)}`;
    const right = await compare(text(form.password), (admin?.password ?? NOBODY).replace(/^\$2y\$/, '$2b$'));
    if (!admin || !right) {
      await cache.put(key, tries + 1, 900);
      throw new ValidationError({ email: ['البريد أو كلمة المرور غير صحيحة.'] });
    }
    await cache.forget(key);
    const remember = truthy(form.remember) ? admin.remember_token || (await this.newToken(admin)) : undefined;
    await this.web.enterPanel(admin, remember);
    return this.web.redirect('/');
  }
  /** Ends every "remember me" given before. */
  private async newToken({ id }: PanelAdmin) {
    const token = randomBytes(45).toString('base64url');
    await this.registry.db.$executeRaw`update platform_admins set remember_token = ${token}, updated_at = ${this.now} where id = ${id}`;
    return token;
  }

  @Post('logout')
  async logout(@Res() _res: Response) {
    await this.newToken(this.admin);
    await this.web.enterPanel(null);
    return this.web.redirect('/login');
  }

  @Get('password')
  editPassword(@Res() _res: Response) { return this.web.page('Platform/Password', {}); }

  @Put('password')
  async updatePassword(@Res() _res: Response) {
    const form = await plainForm((body) => ({
      current_password: required(async (value) => ((await compare(text(value), this.admin.password.replace(/^\$2y\$/, '$2b$'))) ? null : 'كلمة المرور الحالية غير صحيحة.')),
      password: required((value, label) => {
        const words = [...text(value)];
        const wrong = [
          text(value) !== text(body.password_confirmation) && 'تأكيد كلمة المرور غير مطابق.', text(value) === text(body.current_password) && 'اختر كلمة مرور مختلفة عن الحالية.',
          typeof value !== 'string' && `يجب أن يكون ${label} نصاً.`, words.length < 10 && `يجب ألا يقل طول ${label} عن 10 حروف.`,
          !/\p{L}/u.test(text(value)) && `يجب أن تحتوي ${label} على حرف واحد على الأقل.`, !/\p{N}/u.test(text(value)) && `يجب أن تحتوي ${label} على رقم واحد على الأقل.`,
        ].filter((message) => message !== false);
        return wrong.length ? wrong : null;
      }),
    }));
    const password = (await hash(text(form.password), 12)).replace(/^\$2b\$/, '$2y$');
    await this.registry.db.$executeRaw`update platform_admins set password = ${password}, must_change_password = false, updated_at = ${this.now} where id = ${this.admin.id}`;
    return this.web.redirect('/tenants', { success: 'تم تغيير كلمة المرور.' });
  }

  @Get()
  home(@Res() _res: Response) { return this.web.redirect('/tenants'); }

  @Get('tenants')
  async index(@Res() _res: Response) {
    const [rows, rules] = await Promise.all([this.registry.companies(), this.registry.rules()]);
    return this.web.page('Platform/Tenants/Index', { tenants: rows.map((row) => this.present(row, rules)), moduleCount: MODULES.length, warnDays: rules.warn_days, graceDays: rules.grace_days });
  }
  @Get('tenants/create')
  async create(@Res() _res: Response) { return this.web.page('Platform/Tenants/Form', { tenant: null, defaults: await this.registry.rules(), ...this.options() }); }
  @Get('tenants/:id/edit')
  async edit(@Param('id') id: string, @Res() _res: Response) {
    return this.web.page('Platform/Tenants/Form', { tenant: this.present(await this.company(id), await this.registry.rules()), ...this.options() });
  }

  @Post('tenants')
  async store(@Res() _res: Response) {
    const shared = await plainForm((body) => this.rules(body), { modules: MODULES_NEEDED });
    const form = { ...(await plainForm((body) => ({ ...this.newRules(), ...planRules(body) }), { months: MONTHS })), ...shared };
    const slug = text(form.slug); const months = monthsOf(text(form.plan), form.months ? Number(form.months) : null); const start = dayText(parseDay(form.starts_at)!);
    const logo = form.logo instanceof Upload ? await this.files.keep(form.logo, `tenant-brands/${slug}`) : null;
    const password = (await hash(text(form.owner_password), 12)).replace(/^\$2b\$/, '$2y$');
    const [row] = await this.registry.db.$queryRaw<[{ id: number }]>`
      insert into platform_tenants (name, slug, domain, database, logo_path, primary_color, secondary_color, accent_color, modules, plan, months, starts_at, ends_at, status, owner_name, owner_email, owner_password, created_at, updated_at)
      values (${form.name}, ${slug}, ${form.domain}, ${this.provisioner.databaseName(slug)}, ${logo}, ${form.primary_color}, ${form.secondary_color}, ${form.accent_color}, ${JSON.stringify(withRequired(form.modules as string[]))}::json,
        ${form.plan}, ${months}, ${start}::date, ${lastPaidDay(start, months)}::date, 'provisioning', ${form.owner_name}, ${form.owner_email}, ${password}, ${this.now}, ${this.now}) returning id::int as id`;
    void this.provisioner.provision(row);
    return this.web.redirect('/tenants', { success: `جارٍ تجهيز «${text(form.name)}». يكتمل خلال دقيقتين تقريباً.` });
  }

  @Post('tenants/:id')
  async update(@Param('id') id: string, @Res() _res: Response) {
    const company = await this.company(id);
    const form = await plainForm((body) => this.rules(body, company), { modules: MODULES_NEEDED });
    const logo = form.logo instanceof Upload ? await this.files.keep(form.logo, `tenant-brands/${company.slug}`) : company.logo_path;
    await this.registry.db.$executeRaw`
      update platform_tenants set name = ${form.name}, domain = ${form.domain}, logo_path = ${logo}, primary_color = ${form.primary_color}, secondary_color = ${form.secondary_color}, accent_color = ${form.accent_color},
        modules = ${JSON.stringify(withRequired(form.modules as string[]))}::json, updated_at = ${this.now} where id = ${company.id}`;
    this.shell.forgetAll();
    if (logo !== company.logo_path) await this.files.remove(company.logo_path);
    return this.web.redirect('/tenants', { success: `تم حفظ «${text(form.name)}».` });
  }

  /** Renewing early keeps the days already paid for; renewing within the days of grace does not give them for free. */
  @Post('tenants/:id/renew')
  async renew(@Param('id') id: string, @Res() _res: Response) {
    const company = await this.company(id);
    const form = await plainForm(planRules, { months: MONTHS });
    const months = monthsOf(text(form.plan), form.months ? Number(form.months) : null); const { today } = this.registry;
    const next = company.ends_at !== null && !this.registry.isOver(company, await this.registry.rules()) ? dayText(new Date(Date.parse(company.ends_at) + 86_400_000)) : today;
    let end = lastPaidDay(next, months);
    if (end !== null && end < today) end = lastPaidDay(today, months);
    await this.registry.db.$executeRaw`update platform_tenants set plan = ${form.plan}, months = ${months}, ends_at = ${end}::date, updated_at = ${this.now} where id = ${company.id}`;
    return this.web.back({ success: `تم تجديد اشتراك «${company.name}».` });
  }

  @Post('tenants/:id/status')
  async status(@Param('id') id: string, @Res() _res: Response) {
    const company = await this.company(id);
    const { status } = await plainForm({ status: required(oneOf('active', 'suspended')) });
    const changed = await this.registry.db.$executeRaw`update platform_tenants set status = ${status}, updated_at = ${this.now} where id = ${company.id} and status in ('active', 'suspended')`;
    if (!changed) throw moved();
    return this.web.back({ success: status === 'active' ? `تم تفعيل «${company.name}».` : `تم إيقاف «${company.name}».` });
  }

  @Post('tenants/:id/retry')
  async retry(@Param('id') id: string, @Res() _res: Response) {
    const company = await this.company(id);
    const changed = await this.registry.db.$executeRaw`update platform_tenants set status = 'provisioning', error = null, updated_at = ${this.now} where id = ${company.id} and status = 'failed'`;
    if (!changed) throw moved();
    void this.provisioner.provision(company);
    return this.web.back({ success: `إعادة تجهيز «${company.name}» بدأت.` });
  }

  @Get('settings')
  async settings(@Res() _res: Response) {
    const [rows, rules] = await Promise.all([this.registry.companies(), this.registry.rules()]);
    // How many companies a longer or shorter grace opens or closes is counted in the page, before saving.
    const endDates = rows.filter((row) => row.status === 'active' && row.ends_at !== null).reverse().map((row) => ({ name: row.name, days_left: this.registry.daysLeft(row) }));
    return this.web.page('Platform/Settings', { settings: rules, modules: this.options().modules, endDates });
  }

  @Put('settings')
  async saveSettings(@Res() _res: Response) {
    const line = 'الرسالة أطول من 300 حرف.'; const [grace, warn, plan, months, notify] = ['اكتب رقماً من 0 إلى 60.', 'اكتب رقماً من 1 إلى 90.', 'اختر نوع الاشتراك.', 'حدد عدد الشهور من 1 إلى 120.', 'اختر تشغيل التنبيه أو إيقافه.'];
    const form = await plainForm((body) => ({
      grace_days: required(say(grace, both(integer, between(0, 60)))), warn_days: required(say(warn, both(integer, between(1, 90)))), notify_tenants: required(say(notify, flag)),
      support_phone: nullable(both(string(30), say('اكتب رقم هاتف صحيح، مثل ‎+201000000000.', matches(/^\+?[0-9][0-9 -]{5,}$/)))), support_email: nullable(both(say('اكتب بريداً إلكترونياً صحيحاً.', email), string(190))),
      expired_message: nullable(say(line, string(300))), suspended_message: nullable(say(line, string(300))), default_plan: required(say(plan, oneOf(...PLANS))),
      ...(body.default_plan === 'custom' && { default_months: required(say(months, both(integer, between(1, 120)))) }), ...moduleRules(body, 'default_modules'),
    }), { grace_days: grace, warn_days: warn, notify_tenants: notify, default_plan: plan, default_months: months, default_modules: MODULES_NEEDED });
    const kept = (field: string) => (form[field] ? text(form[field]) : null);
    await this.registry.keep({
      grace_days: Number(form.grace_days), warn_days: Number(form.warn_days), notify_tenants: truthy(form.notify_tenants), support_phone: kept('support_phone'), support_email: kept('support_email'),
      expired_message: kept('expired_message'), suspended_message: kept('suspended_message'), default_plan: text(form.default_plan), default_months: form.default_plan === 'custom' ? Number(form.default_months) : null,
      default_modules: withRequired(form.default_modules as string[]),
    });
    return this.web.back({ success: 'تم حفظ الإعدادات، وتسري الآن على كل المستأجرين.' });
  }

  /** The screens ask this to know that the server answers. */
  @Get('ping')
  @Screen('panel-guest')
  ping(@Res() _res: Response) { return this.web.json(null, 204); }
  @All('*path')
  @Screen('panel-guest')
  nothing(@Res() _res: Response) { throw new NotFound(NOT_FOUND_MESSAGE); }

  private async company(id: string) {
    const row = /^\d{1,18}$/.test(id) ? await this.registry.find({ id: Number(id) }) : null;
    if (!row) throw new NotFound();
    return row;
  }

  /** What may change later too. */
  private rules(body: Record<string, unknown>, company?: CompanyRow) {
    const { apex } = this.env.platform!;
    // The domain alone, however it was pasted.
    body.domain = text(body.domain).trim() ? text(body.domain).trim().toLowerCase().replace(/^(https?:\/\/)?(www\.)?/, '').replace(/\/.*$/, '') : null;
    return {
      name: required(string(120)),
      domain: nullable(both(string(190), async (value) => {
        const domain = text(value); const own = `اترك الدومين فارغاً لاستخدام عنوان فرعي على ${apex}.`;
        const [taken] = await this.registry.db.$queryRaw<unknown[]>`select 1 as found from platform_tenants where domain = ${domain} and id <> ${company?.id ?? 0}`;
        const wrong = [
          !/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/.test(domain) && 'اكتب الدومين فقط، مثل company.com.', taken && 'هذا الدومين مستخدم لمستأجر آخر.', (domain === apex || domain.endsWith(`.${apex}`)) && own,
        ].filter((message) => typeof message === 'string');
        return wrong.length ? wrong : null;
      })),
      // No SVG: it can carry a script, and is shown from the company's own address.
      logo: nullable(both(both(image, kinds('png', 'jpg', 'jpeg', 'webp')), say('حجم اللوجو الأقصى 2 ميجابايت.', maxKilobytes(2048)))),
      primary_color: color, secondary_color: color, accent_color: color, ...moduleRules(body, 'modules'),
    };
  }
  private newRules() {
    const reserved = [...catalogue.reserved_slugs, this.env.platform!.admin.split('.')[0]!];
    return {
      slug: required(both(string(30), async (value) => {
        const slug = text(value);
        if (!/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/.test(slug)) return 'حروف إنجليزية صغيرة وأرقام وشرطة فقط.';
        if (reserved.includes(slug)) return 'هذا العنوان محجوز. اختر غيره.';
        // "a-b" and "a_b" would share a database.
        const [taken] = await this.registry.db.$queryRaw<unknown[]>`select 1 as found from platform_tenants where slug = ${slug} or database = ${this.provisioner.databaseName(slug)}`;
        return taken ? 'هذا العنوان مستخدم لمستأجر آخر.' : null;
      })),
      owner_name: required(string(120)), owner_email: required(both(email, string(190))), owner_password: required(string(72, 8)), starts_at: required((value, label) => (parseDay(value) ? null : `قيمة ${label} ليست تاريخًا صحيحًا.`)),
    };
  }

  private options() {
    const { apex, serverIp } = this.env.platform!;
    return {
      modules: Object.entries(catalogue.modules as Record<string, { label: string; icon: string; paths: string[]; requires?: string[] }>).map(([key, { label, icon, paths, requires = [] }]) => ({ key, label, icon, requires, paths, core_paths: catalogue.core_paths })),
      apex, serverIp,
    };
  }

  private present(row: CompanyRow, rules: Parameters<Registry['isOver']>[1]) {
    const { id, name, slug, domain, primary_color, secondary_color, accent_color, modules, plan, months, error, owner_name, owner_email, status, logo_path, starts_at, ends_at } = row; const left = this.registry.daysLeft(row);
    return {
      id, name, slug, domain, primary_color, secondary_color, accent_color, modules, plan, months, error, owner_name, owner_email,
      state: status !== 'active' ? status : this.registry.isOver(row, rules) ? 'expired' : left !== null && left <= 0 ? 'grace' : 'active',
      logo_url: logo_path && `/storage/${logo_path}`, host: this.registry.host(row), url: this.registry.address(row), starts_at, ends_at, days_left: left,
    };
  }
}
