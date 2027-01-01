import { Inject, Injectable } from '@nestjs/common';
import type { PrismaClient } from '@prisma/client';
import { Company, context } from '../common/context';
import { ENV, Env } from '../config/env';
import { Databases } from '../prisma/databases';
import rules from './modules.json';
import { CompanyRow, Registry } from './registry';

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

/** What stands behind a host: a company's system, the operator's panel, or a closed door. */
export type Place = { company: Company | null; db: PrismaClient; panel?: true } | { shut: CompanyRow | 'unknown' };

@Injectable()
export class Tenancy {
  constructor(@Inject(ENV) private readonly env: Env, private readonly databases: Databases, private readonly registry: Registry) {}

  main = () => ({ company: null, db: this.databases.open(), origin: this.env.schedule.appUrl });
  private companyOf = ({ slug, name, modules }: CompanyRow): Company => ({ slug, name, modules });
  /** The main install and every open company, for work that nobody asks for from a screen. */
  async all(): Promise<{ company: Company | null; db: PrismaClient; origin: string }[]> {
    if (!this.env.platform) return [this.main()];
    const [rows, rules] = await Promise.all([this.registry.companies(), this.registry.rules()]);
    const open = rows.filter((row) => row.status === 'active' && !this.registry.isOver(row, rules)).reverse();
    return [this.main(), ...open.map((row) => ({ company: this.companyOf(row), db: this.databases.open(row.database), origin: this.registry.address(row) }))];
  }

  async resolve(hostname: string): Promise<Place> {
    const { platform, defaultHosts } = this.env;
    const host = hostname.toLowerCase().replace(/\.$/, '');
    if (platform && host === platform.admin) return { company: null, db: this.databases.open(), panel: true };
    if (!platform || defaultHosts.includes(host)) return { company: null, db: this.databases.open() };
    const row = await this.registry.find({ host });
    if (!row) return { shut: 'unknown' };
    // Its database is not opened while it is closed.
    if (row.status !== 'active' || (row.ends_at !== null && this.registry.isOver(row, await this.registry.rules()))) return { shut: row };
    return { company: this.companyOf(row), db: this.databases.open(row.database) };
  }
}

export const modulePathClosed = (path: string) => deniesPath(context().company, path);
