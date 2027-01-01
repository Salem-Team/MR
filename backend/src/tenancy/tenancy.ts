import { Inject, Injectable } from '@nestjs/common';
import type { PrismaClient } from '@prisma/client';
import { Company, context } from '../common/context';
import { ENV, Env } from '../config/env';
import { Databases } from '../prisma/databases';
import rules from './modules.json';

/** Generated from config/platform.php. */
const catalogue = Object.entries(rules.modules);
const under = (slug: string, prefixes: string[]) => prefixes.some((prefix) => slug.startsWith(`${prefix}.`));

/** A module the company did not buy closes its permissions, even for its own admin. */
export function deniesPermission(company: Company | null, slug: string): boolean {
  if (!company || under(slug, rules.core_permissions)) return false;
  if (under(slug, rules.server_permissions)) return true;
  const owners = catalogue.filter(([, module]) => under(slug, module.permissions)).map(([key]) => key);
  return owners.length > 0 && !owners.some((key) => company.modules.includes(key));
}

/** Which paths the company's modules open, for the menu of the screens. */
export const pathRules = (company: Company): Record<string, boolean> => Object.fromEntries([
  ...catalogue.flatMap(([key, module]) => module.paths.map((path): [string, boolean] => [path, company.modules.includes(key)])), ...rules.server_paths.map((path): [string, boolean] => [path, false]), ...rules.core_paths.map((path): [string, boolean] => [path, true]),
]);

/** The longest matching prefix decides. */
export function deniesPath(company: Company | null, path: string): boolean {
  if (!company) return false;
  const clean = path.replace(/^\/+|\/+$/g, '');
  const prefixes: [string, boolean][] = [
    ...rules.core_paths.map((p): [string, boolean] => [p, true]),
    ...rules.server_paths.map((p): [string, boolean] => [p, false]),
    ...catalogue.flatMap(([key, module]) => module.paths.map((p): [string, boolean] => [p, company.modules.includes(key)])),
  ];
  const matches = prefixes.filter(([prefix]) => clean === prefix || clean.startsWith(`${prefix}/`));
  const longest = Math.max(0, ...matches.map(([prefix]) => prefix.length));
  const winner = matches.find(([prefix]) => prefix.length === longest);
  return winner ? !winner[1] : false;
}

interface RegistryRow { slug: string; name: string; database: string; modules: string[]; status: string; expired: boolean }

@Injectable()
export class Tenancy {
  constructor(@Inject(ENV) private readonly env: Env, private readonly databases: Databases) {}

  main = () => ({ company: null, db: this.databases.open(), origin: this.env.schedule.appUrl });
  /** The main install and every open company, for work that nobody asks for from a screen. */
  async all(): Promise<{ company: Company | null; db: PrismaClient; origin: string }[]> {
    const { platform, schedule: { companyUrl: { scheme, port } } } = this.env;
    if (!platform) return [this.main()];
    const rows = await this.databases.registry().$queryRaw<(RegistryRow & { domain: string | null })[]>`
      select slug, name, database, modules, domain from platform_tenants where status = 'active' and not coalesce(ends_at < (now() at time zone ${this.env.timezone})::date, false) order by id`;
    return [this.main(), ...rows.map(({ slug, name, database, modules, domain }) => ({ company: { slug, name, modules }, db: this.databases.open(database), origin: `${scheme}://${domain || `${slug}.${platform.apex}`}${port && `:${port}`}` }))];
  }

  /** The company behind a host, or null when Laravel must answer: admin panel, unknown host, closed or expired company. */
  async resolve(hostname: string): Promise<{ company: Company | null; db: PrismaClient } | null> {
    const { platform, defaultHosts } = this.env;
    const host = hostname.toLowerCase().replace(/\.$/, '');
    if (!platform || defaultHosts.includes(host)) return { company: null, db: this.databases.open() };
    if (host === platform.admin) return null;

    const bare = host.replace(/^www\./, '');
    const suffix = `.${platform.apex}`;
    const slug = host.endsWith(suffix) ? host.slice(0, -suffix.length) : null;
    // Laravel knows the grace days, so anything past its end date is left to it.
    const [row] = await this.databases.registry().$queryRaw<RegistryRow[]>`
      select slug, name, database, modules, status, coalesce(ends_at < (now() at time zone ${this.env.timezone})::date, false) as expired
      from platform_tenants where domain = ${bare} or slug = ${slug} order by id limit 1`;
    if (!row || row.status !== 'active' || row.expired) return null;

    return { company: { slug: row.slug, name: row.name, modules: row.modules }, db: this.databases.open(row.database) };
  }
}

export const modulePathClosed = (path: string) => deniesPath(context().company, path);
