import { Inject, Injectable } from '@nestjs/common';
import { ENV, Env } from '../config/env';

/** shortcut: counts per process and apart from Laravel's counter, move to Redis when more than one NestJS process runs. */
@Injectable()
export class RateLimiter {
  private minute = 0;
  private hits = new Map<string, number>();

  constructor(@Inject(ENV) private readonly env: Env) {}

  /** Requests left in this minute; negative means refused. */
  hit(key: string, limit = this.env.rateLimit, now = Date.now()): number {
    const minute = Math.floor(now / 60_000);
    if (minute !== this.minute) {
      this.minute = minute;
      this.hits = new Map();
    }
    const count = (this.hits.get(key) ?? 0) + 1;
    this.hits.set(key, count);
    return limit - count;
  }
}
