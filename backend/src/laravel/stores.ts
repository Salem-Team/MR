import { createHash, randomUUID } from 'node:crypto';
import { mkdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { Inject, Injectable, OnApplicationShutdown } from '@nestjs/common';
import { Redis } from 'ioredis';
import { Company } from '../common/context';
import { ENV, Env, WebEnv } from '../config/env';
import { Plain, serialize, toJs, toPhp, unserialize } from './php';

const missing = (error: unknown) => (error as NodeJS.ErrnoException).code === 'ENOENT';
const read = (path: string) => readFile(path).catch((error: unknown) => { if (missing(error)) return null; throw error; });

/** Written aside then renamed, so a reader never sees half a file. */
async function write(path: string, content: string) {
  const temporary = `${path}.${randomUUID()}`;
  await mkdir(dirname(path), { recursive: true });
  await writeFile(temporary, content);
  await rename(temporary, path);
}

export interface SessionStore {
  read(id: string): Promise<Buffer | null>;
  write(id: string, data: string): Promise<void>;
  destroy(id: string): Promise<void>;
}

/** Only numbers and flags: anything richer Laravel caches is computed here, never read from its cache. */
export interface Cache {
  get(key: string): Promise<number | null>;
  /** For what is kept as a PHP array. */
  load(key: string): Promise<Plain>;
  put(key: string, value: Plain, seconds: number): Promise<void>;
  forget(...keys: string[]): Promise<void>;
}

/** The same session and cache storage Laravel uses, so a sign-in on either side counts on both. */
@Injectable()
export class Stores implements OnApplicationShutdown {
  private readonly connections = new Map<number, Redis>();

  constructor(@Inject(ENV) private readonly env: Env) {}

  private get web(): WebEnv {
    if (!this.env.web) throw new Error('APP_KEY is not set');
    return this.env.web;
  }

  private redis(database: number): Redis {
    let client = this.connections.get(database);
    if (!client) {
      const { url, ...options } = this.web.redis;
      client = url ? new Redis(url, { db: database, maxRetriesPerRequest: 2 }) : new Redis({ ...options, db: database, maxRetriesPerRequest: 2 });
      // Without a listener a lost connection would stop the process; the command itself still fails.
      client.on('error', () => undefined);
      this.connections.set(database, client);
    }
    return client;
  }

  sessions(company: Company | null): SessionStore {
    const { sessionDriver, storagePath, lifetimeMinutes, redisDatabases } = this.web;
    if (sessionDriver === 'redis') {
      const redis = this.redis(redisDatabases.session);
      const key = (id: string) => this.redisKey(company, id);
      return {
        // Laravel keeps the session text inside a cached string, so it is serialized twice.
        read: async (id) => {
          const raw = await redis.getBuffer(key(id));
          const text = raw && unserialize(raw);
          return typeof text === 'string' ? Buffer.from(text) : null;
        },
        write: async (id, data) => { await redis.setex(key(id), lifetimeMinutes * 60, serialize(data)); },
        destroy: async (id) => { await redis.del(key(id)); },
      };
    }
    const path = (id: string) => join(storagePath, 'framework/sessions', ...(company ? ['tenants', company.slug] : []), id);
    return {
      read: async (id) => {
        const info = await stat(path(id)).catch((error: unknown) => { if (missing(error)) return null; throw error; });
        return info && info.mtimeMs >= Date.now() - lifetimeMinutes * 60_000 ? read(path(id)) : null;
      },
      write: (id, data) => write(path(id), data),
      destroy: (id) => rm(path(id), { force: true }),
    };
  }

  cache(company: Company | null): Cache {
    const { cacheStore, storagePath, redisDatabases } = this.web;
    const plain = (raw: Buffer | null) => (raw && (/^-?\d+$/.test(raw.toString()) ? Number(raw.toString()) : toJs(unserialize(raw))));
    const number = (raw: Buffer) => {
      const value = plain(raw);
      return typeof value === 'number' ? value : value === true ? 1 : null;
    };
    if (cacheStore === 'redis') {
      const redis = this.redis(redisDatabases.cache);
      return {
        get: async (key) => { const raw = await redis.getBuffer(this.redisKey(company, key)); return raw && number(raw); },
        load: async (key) => plain(await redis.getBuffer(this.redisKey(company, key))),
        put: async (key, value, seconds) => { await redis.setex(this.redisKey(company, key), seconds, typeof value === 'number' ? String(value) : serialize(toPhp(value))); },
        forget: async (...keys) => { if (keys.length) await redis.del(keys.map((key) => this.redisKey(company, key))); },
      };
    }
    const path = (key: string) => {
      const hash = createHash('sha1').update(key).digest('hex');
      return join(storagePath, 'framework/cache', ...(company ? ['tenants', company.slug] : ['data']), hash.slice(0, 2), hash.slice(2, 4), hash);
    };
    const live = async (key: string) => { const raw = await read(path(key)); return raw && Number(raw.toString('latin1', 0, 10)) > Date.now() / 1000 ? raw.subarray(10) : null; };
    return {
      get: async (key) => { const raw = await live(key); return raw && number(raw); },
      load: async (key) => plain(await live(key)),
      put: (key, value, seconds) => write(path(key), `${Math.floor(Date.now() / 1000) + seconds}${serialize(toPhp(value))}`),
      forget: async (...keys) => { await Promise.all(keys.map((key) => rm(path(key), { force: true }))); },
    };
  }

  private redisKey = (company: Company | null, key: string) =>
    `${this.web.redis.keyPrefixText}${this.web.cachePrefix}${company ? `tenants/${company.slug}:` : ''}${key}`;

  async onApplicationShutdown() {
    await Promise.all([...this.connections.values()].map((client) => client.quit().catch(() => undefined)));
  }
}
