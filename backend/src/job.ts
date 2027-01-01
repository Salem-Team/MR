import 'reflect-metadata';
import { parseArgs } from 'node:util';
import { NestFactory } from '@nestjs/core';
import { AppModule } from './app.module';
import { Jobs } from './jobs/jobs.service';

const text = { type: 'string' } as const;

/** Runs one job now: npm run job -- backup. Some take more: npm run job -- salaries --year=2026 --month=12 --dry-run --company=name */
async function main() {
  process.env.SCHEDULER = 'false';
  const app = await NestFactory.createApplicationContext(AppModule, { logger: ['error', 'warn'] });
  const jobs = app.get(Jobs);
  const name = process.argv[2] ?? '';
  if (!Object.hasOwn(jobs.all, name)) throw new Error(`No such job. One of: ${Object.keys(jobs.all).join(', ')}`);
  const { values: { company, ...flags } } = parseArgs({ args: process.argv.slice(3), options: { year: text, month: text, user: text, company: text, force: { type: 'boolean' }, 'dry-run': { type: 'boolean' } } });
  const failed = await jobs.run(name, Object.fromEntries(Object.entries(flags).map(([key, value]) => [key, String(value)])), company);
  await app.close();
  process.exit(failed ? 1 : 0);
}

main().catch((error: unknown) => {
  console.error(error instanceof Error ? error.message : error);
  process.exit(1);
});
