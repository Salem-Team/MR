import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const run = promisify(execFile);

/** Runs a program of PostgreSQL's own (pg_dump, psql) on a database. The password goes by the environment, where the list of programs does not show it. */
export async function pgTool(program: 'pg_dump' | 'psql', address: string, args: string[]) {
  const url = new URL(address);
  await run(program, ['--no-password', '-h', url.hostname, '-p', url.port || '5432', '-U', decodeURIComponent(url.username), '-d', decodeURIComponent(url.pathname.slice(1)), ...args],
    { env: { ...process.env, PGPASSWORD: decodeURIComponent(url.password), PGSSLMODE: url.searchParams.get('sslmode') ?? 'prefer' }, timeout: 600_000, maxBuffer: 16 * 1024 * 1024 });
}
