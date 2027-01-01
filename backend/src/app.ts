import { NestFactory } from '@nestjs/core';
import type { NestExpressApplication } from '@nestjs/platform-express';
import { json, NextFunction, Request, Response, urlencoded } from 'express';
import { AppModule } from './app.module';
import { AppLogger, requestLog } from './common/log';
import { uploads } from './common/uploads';
import { ENV, Env } from './config/env';
import { gateway } from './legacy/gateway';
import { ClosedPages } from './web/closed';
import { Tenancy } from './tenancy/tenancy';
import { WebService } from './web/web.service';

export async function createApp() {
  const app = await NestFactory.create<NestExpressApplication>(AppModule, { bodyParser: false, logger: new AppLogger() });
  app.disable('x-powered-by');
  // Only nginx on this machine may say who the client is.
  app.set('trust proxy', 'loopback');
  app.use(requestLog());
  app.use(gateway(app.get<Env>(ENV), app.get(Tenancy), app.get(WebService), app.get(ClosedPages)));
  // Up to twice the size a form accepts, so that a file somewhat too big still gets the form's own message.
  app.use(json({ limit: '1mb' }), urlencoded({ extended: true, limit: '1mb' }), uploads(app.get<Env>(ENV).uploadKilobytes * 2048));
  // Laravel reads broken JSON as an empty body, so the answer is the normal validation message.
  app.use((error: { type?: string }, req: Request, _res: Response, next: NextFunction) => {
    if (error?.type !== 'entity.parse.failed') return next(error);
    req.body = {};
    next();
  });
  app.enableShutdownHooks();
  return app;
}
