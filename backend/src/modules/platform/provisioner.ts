import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { Inject, Injectable, Logger } from '@nestjs/common';
import { wallClockNow } from '../../common/dates';
import { ENV, Env } from '../../config/env';
import { Databases } from '../../prisma/databases';
import { pgTool } from '../../prisma/pg-tool';
import { CompanyRow, Registry } from '../../tenancy/registry';
import { EmployeesService } from '../hr/employees.service';

/** Gives a new company its own database: the tables, the reference rows and the owner's account. Laravel's TenantProvisioner. */
@Injectable()
export class Provisioner {
  private readonly log = new Logger('Provisioner');
  constructor(@Inject(ENV) private readonly env: Env, private readonly databases: Databases, private readonly registry: Registry, private readonly employees: EmployeesService) {}

  databaseName = (slug: string) => this.env.platform!.prefix + slug.replaceAll('-', '_');

  /** The operator gets an answer first; the list asks again until this is done. Safe to repeat after a failure. */
  async provision({ id }: Pick<CompanyRow, 'id'>) {
    const { db } = this.registry; const now = wallClockNow(this.env.timezone);
    try {
      const company = (await this.registry.find({ id }))!;
      await this.create(company.database);
      await this.fill(company.database);
      await this.owner(company, now);
      await db.$executeRaw`update platform_tenants set status = 'active', error = null, owner_password = null, updated_at = ${now} where id = ${id}`;
    } catch (error) {
      const words = error instanceof Error ? (error as { stderr?: string }).stderr || error.message : String(error);
      this.log.error(`Company ${id}: ${words}`);
      await db.$executeRaw`update platform_tenants set status = 'failed', error = ${words.slice(0, 1000)}, updated_at = ${now} where id = ${id}`.catch((lost: unknown) => this.log.error(String(lost)));
    }
  }

  private async create(name: string) {
    if (!/^[\w-]{1,63}$/.test(name)) throw new Error(`Not a name for a database: ${name}`);
    const main = this.databases.open();
    const [known] = await main.$queryRaw<unknown[]>`select 1 as found from pg_database where datname = ${name}`;
    if (!known) await main.$executeRawUnsafe(`CREATE DATABASE "${name}" ENCODING 'UTF8'`);
  }

  private async fill(name: string) {
    const db = this.databases.open(name);
    const [{ filled }] = await db.$queryRaw<[{ filled: boolean }]>`select to_regclass('public.tenants') is not null as filled`;
    if (filled) return;
    const file = join(this.env.laravelPath, 'backend/prisma/new-company.sql');
    const text = await readFile(file, 'utf8');
    // A company made from an old file would lack what changed since.
    const missing = (await this.databases.open().$queryRaw<{ migration: string }[]>`select migration from migrations`).filter(({ migration }) => !text.includes(`\t${migration}\t`));
    if (missing.length) throw new Error(`new-company.sql is older than the database, it lacks: ${missing.map(({ migration }) => migration).join(', ')}`);
    // All or nothing, so a failure halfway leaves an empty database for the next try.
    await pgTool('psql', this.databases.address(db), ['-X', '-q', '-o', '/dev/null', '-v', 'ON_ERROR_STOP=1', '--single-transaction', '-f', file]);
  }

  private async owner({ database, name, owner_name, owner_email }: CompanyRow, now: Date) {
    const [{ owner_password }] = await this.registry.db.$queryRaw<[{ owner_password: string | null }]>`select owner_password from platform_tenants where database = ${database}`;
    await this.databases.open(database).$transaction(async (tx) => {
      const { id: tenantId } = await tx.tenants.findFirstOrThrow({ orderBy: { id: 'asc' }, select: { id: true } });
      await tx.tenants.update({ where: { id: tenantId }, data: { name, updated_at: now } });
      if (!owner_password || (await tx.users.count({ where: { email: owner_email } }))) return;
      const owner = await tx.users.create({ data: {
        name: owner_name, email: owner_email, password: owner_password, role: 'superadmin', status: 'active', tenant_id: tenantId, employee_code: await this.employees.freeCode(tx), email_verified_at: now, created_at: now, updated_at: now,
      } });
      const role = await tx.roles.findFirstOrThrow({ where: { slug: 'superadmin' }, select: { id: true } });
      await tx.user_role.create({ data: { user_id: owner.id, role_id: role.id, assigned_at: now } });
    });
  }
}
