import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';

/** shortcut: counts per process and apart from Laravel's counter, move to Redis when more than one NestJS process runs. */
@Injectable()
export class RateLimiter {
  private hits = new Map<string, { count: number; until: number }>();
  private swept = 0;

  constructor(@Inject(ENV) private readonly env: Env) {}

  /** Requests left in the minute that began with the first of them; negative means refused. */
  hit(key: string, limit = this.env.rateLimit, now = Date.now()): number {
    if (now >= this.swept + 60_000) {
      for (const [old, { until }] of this.hits) if (until <= now) this.hits.delete(old);
      this.swept = now;
    }
    const held = this.hits.get(key);
    const entry = held && held.until > now ? held : { count: 0, until: now + 60_000 };
    entry.count++;
    this.hits.set(key, entry);
    return limit - entry.count;
  }
}
