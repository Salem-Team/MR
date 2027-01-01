import { Inject, Injectable } from '@nestjs/common';
import { wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { Databases } from '../prisma/databases';
import catalogue from './modules.json';

const DAY = 86_400_000;
export const PLANS = ['lifetime', 'monthly', 'yearly', 'custom'];
/** A company of the server, as the registry keeps it. Dates are written YYYY-MM-DD; the end is the last paid day, null for never. */
export interface CompanyRow {
  id: number; name: string; slug: string; domain: string | null; database: string; logo_path: string | null; primary_color: string; secondary_color: string; accent_color: string; modules: string[];
  plan: string; months: number | null; starts_at: string; ends_at: string | null; status: string; error: string | null; owner_name: string; owner_email: string;
}
/** Rules the operator sets once for every company: App\Support\Platform\PlatformSettings. */
export interface Rules {
  grace_days: number; warn_days: number; notify_tenants: boolean; support_phone: string | null; support_email: string | null; expired_message: string | null; suspended_message: string | null;
  default_plan: string; default_months: number | null; default_modules: string[];
}
const RULES: Rules = {
  grace_days: 0, warn_days: 14, notify_tenants: false, support_phone: null, support_email: null, expired_message: null, suspended_message: null, default_plan: 'yearly', default_months: null, default_modules: Object.keys(catalogue.modules),
};
/** One line for people who need the operator, or null while no contact is set. */
export const contactLine = ({ support_phone, support_email }: Rules) => { const contact = [support_phone, support_email].filter(Boolean).join(' أو '); return contact ? `للتواصل: ${contact}` : null; };
/** The chosen modules with everything they need, in the order of the catalogue. */
export const withRequired = (chosen: string[]) => {
  const all = chosen.flatMap((key) => [key, ...((catalogue.modules as Record<string, { requires?: string[] }>)[key]?.requires ?? [])]);
  return Object.keys(catalogue.modules).filter((key) => all.includes(key));
};

/** A month bought on 31 January ends on the last day of February, not in March. */
export function lastPaidDay(start: string, months: number | null): string | null {
  if (months === null) return null;
  const [year, month, day] = start.split('-').map(Number) as [number, number, number];
  const end = new Date(Date.UTC(year, month - 1 + months, 1));
  end.setUTCDate(Math.min(day, new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth() + 1, 0)).getUTCDate()) - 1);
  return end.toISOString().slice(0, 10);
}
export const monthsOf = (plan: string, months: number | null) => ({ lifetime: null, monthly: 1, yearly: 12 } as Record<string, number | null>)[plan] ?? (plan === 'lifetime' ? null : months);

/** The list of companies on this server and the operator's rules. Laravel's "platform" connection. */
@Injectable()
export class Registry {
  constructor(@Inject(ENV) private readonly env: Env, private readonly databases: Databases) {}
  get db() { return this.databases.registry(); }
  get today() { return wallClockNow(this.env.timezone).toISOString().slice(0, 10); }

  /** Companies, the newest first. */
  companies = () => this.db.$queryRaw<CompanyRow[]>`
    select id::int as id, name, slug, domain, database, logo_path, primary_color, secondary_color, accent_color, modules, plan, months::int as months, starts_at::text as starts_at, ends_at::text as ends_at, status, error, owner_name, owner_email from platform_tenants order by id desc`;
  async find(by: { id: number } | { host: string }): Promise<CompanyRow | null> {
    const [id, host] = 'id' in by ? [by.id, null] : [null, by.host]; const suffix = `.${this.env.platform!.apex}`;
    const slug = host?.endsWith(suffix) ? host.slice(0, -suffix.length) : null;
    const [row] = await this.db.$queryRaw<CompanyRow[]>`
      select id::int as id, name, slug, domain, database, logo_path, primary_color, secondary_color, accent_color, modules, plan, months::int as months, starts_at::text as starts_at, ends_at::text as ends_at, status, error, owner_name, owner_email
      from platform_tenants where id = ${id}::bigint or domain = ${host?.replace(/^www\./, '') ?? null} or slug = ${slug} order by id limit 1`;
    return row ?? null;
  }

  async rules(): Promise<Rules> {
    // Between a code update and its migration the table may be missing: every company must stay open on the defaults meanwhile.
    const rows = await this.db.$queryRaw<{ key: string; value: unknown }[]>`select key, value from platform_settings`.catch(() => []);
    return { ...RULES, ...Object.fromEntries(rows.filter(({ key }) => key in RULES).map(({ key, value }) => [key, value])) };
  }
  async keep(rules: Rules) {
    await this.db.$transaction(Object.entries(rules).map(([key, value]) => this.db.$executeRaw`insert into platform_settings (key, value) values (${key}, ${JSON.stringify(value)}::json) on conflict (key) do update set value = excluded.value`));
  }

  /** Paid days left, today included; zero or less once the paid period is over. null: never ends. */
  daysLeft = ({ ends_at }: Pick<CompanyRow, 'ends_at'>) => (ends_at === null ? null : Math.round((Date.parse(ends_at) - Date.parse(this.today)) / DAY) + 1);
  /** The paid period and the days of grace after it are over. */
  isOver(row: Pick<CompanyRow, 'ends_at'>, { grace_days }: Rules) { const left = this.daysLeft(row); return left !== null && left + grace_days <= 0; }

  host = ({ slug, domain }: Pick<CompanyRow, 'slug' | 'domain'>) => domain || `${slug}.${this.env.platform!.apex}`;
  address(row: Pick<CompanyRow, 'slug' | 'domain'>) { const { scheme, port } = this.env.schedule.companyUrl; return `${scheme}://${this.host(row)}${port && `:${port}`}`; }
}
