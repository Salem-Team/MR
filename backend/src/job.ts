import 'reflect-metadata';
import { NestFactory } from '@nestjs/core';
import { AppModule } from './app.module';
import { Jobs } from './jobs/jobs.service';

/** Runs one timed job now: npm run job -- backup */
async function main() {
  process.env.SCHEDULER = 'false';
  const app = await NestFactory.createApplicationContext(AppModule, { logger: ['error', 'warn'] });
  const jobs = app.get(Jobs);
  const name = process.argv[2] ?? '';
  if (!Object.hasOwn(jobs.all, name)) throw new Error(`No such job. One of: ${Object.keys(jobs.all).join(', ')}`);
  const failed = await jobs.run(name);
  await app.close();
  process.exit(failed ? 1 : 0);
}

main().catch((error: unknown) => {
  console.error(error instanceof Error ? error.message : error);
  process.exit(1);
});
