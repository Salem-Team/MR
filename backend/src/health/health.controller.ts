import { Controller, Get, Header, Inject, Res, SetMetadata } from '@nestjs/common';
import type { Response } from 'express';
import { context } from '../common/context';
import { systemDateTime, wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { Stores } from '../laravel/stores';

export const PUBLIC = 'public';

@Controller('nest/health')
export class HealthController {
  @Get() @SetMetadata(PUBLIC, true)
  async check() {
    await context().db.$queryRaw`select 1`;
    return { status: 'ok' };
  }
}

/** For whatever watches the server: no session is opened and nobody signs in. */
@Controller()
@SetMetadata(PUBLIC, true)
export class ProbesController {
  constructor(@Inject(ENV) private readonly env: Env, private readonly stores: Stores) {}
  private at = () => systemDateTime(wallClockNow(this.env.timezone));
  private async probe(res: Response, message: string, work: () => Promise<boolean>) {
    const status = await work().then((well) => (well ? 'ok' : 'degraded'), () => 'down');
    res.status(status === 'ok' ? 200 : 503);
    return { status, timestamp: this.at(), ...(status === 'down' && { message }) };
  }

  @Get('health')
  up() { return { status: 'ok', timestamp: this.at() }; }

  @Get('health/db')
  database(@Res({ passthrough: true }) res: Response) {
    return this.probe(res, 'Database unavailable', async () => (await context().db.$queryRaw<unknown[]>`select 1`).length === 1);
  }

  @Get('health/cache')
  cache(@Res({ passthrough: true }) res: Response) {
    return this.probe(res, 'Cache unavailable', async () => {
      const cache = this.stores.cache(context().company);
      const key = `health_cache_${process.hrtime.bigint()}`;
      await cache.put(key, 1, 10);
      const kept = (await cache.get(key)) === 1;
      await cache.forget(key);
      return kept;
    });
  }

  @Get('ok') @Header('Content-Type', 'text/plain; charset=utf-8')
  ok() { return 'OK'; }

  @Get('ping') @Header('Cache-Control', 'no-store, private') @Header('Content-Type', 'text/html; charset=utf-8')
  ping() { return ''; }
}
