import 'reflect-metadata';
import { ENV, Env } from './config/env';
import { createApp } from './app';

async function main() {
  const app = await createApp();
  await app.listen(app.get<Env>(ENV).port, '127.0.0.1');
}

main().catch((error: unknown) => {
  console.error(error);
  process.exit(1);
});
