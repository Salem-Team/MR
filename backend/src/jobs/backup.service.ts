import { execFile } from 'node:child_process';
import { cp, mkdir, readdir, rm, stat } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { promisify } from 'node:util';
import { Inject, Injectable } from '@nestjs/common';
import { context } from '../common/context';
import { wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { Databases } from '../prisma/databases';

const run = promisify(execFile);
const NAMED = /^\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/;

/** A copy of the database each night, and of the files and settings of the main install, in the folder and under the names that Laravel's command uses. */
@Injectable()
export class Backup {
  constructor(@Inject(ENV) private readonly env: Env, private readonly databases: Databases) {}

  async run() {
    const { company } = context();
    const { path, days } = this.env.schedule.backup;
    const app = join(this.env.web!.storagePath, 'app');
    const root = company ? join(app, 'backups/tenants', company.slug) : path ?? join(app, 'backups');
    const now = wallClockNow(this.env.timezone);
    const named = (date: Date) => date.toISOString().slice(0, 19).replace('T', '_').replaceAll(':', '-');
    const folder = join(root, named(now));
    await mkdir(folder, { recursive: true, mode: 0o700 });
    await this.database(join(folder, 'database.sql'));
    if (!company) {
      const { laravelPath } = this.env;
      for (const [from, to] of [['.env', '.env'], ['config', 'config']] as const) if (await stat(join(laravelPath, from)).catch(() => null)) await cp(join(laravelPath, from), join(folder, to), { recursive: true });
      // The copies may lie inside what is copied.
      const skip = [resolve(root), resolve(app, 'backups')];
      for (const name of await readdir(app)) if (!skip.includes(resolve(app, name))) await cp(join(app, name), join(folder, 'storage_app', name), { recursive: true });
    }
    // Only after a copy that worked: a night that fails takes none of the older ones with it.
    const oldest = named(new Date(now.getTime() - days * 86_400_000));
    if (days > 0) for (const name of await readdir(root)) if (NAMED.test(name) && name < oldest) await rm(join(root, name), { recursive: true });
  }

  private async database(file: string) {
    const url = new URL(this.databases.address(context().db));
    const ssl = url.searchParams.get('sslmode') ?? 'prefer';
    try {
      // The password goes by the environment, where the list of programs does not show it.
      await run('pg_dump', ['--no-owner', '--no-privileges', '--no-password', '-h', url.hostname, '-p', url.port || '5432', '-U', decodeURIComponent(url.username), '-f', file, decodeURIComponent(url.pathname.slice(1))],
        { env: { ...process.env, PGPASSWORD: decodeURIComponent(url.password), PGSSLMODE: ssl }, timeout: 600_000 });
      if (!(await stat(file)).size) throw new Error('pg_dump wrote nothing');
    } catch (error) {
      // Half a file could be taken for a good copy.
      await rm(file, { force: true });
      throw error;
    }
  }
}
