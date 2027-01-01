import { AsyncLocalStorage } from 'node:async_hooks';
import { randomUUID } from 'node:crypto';
import { ConsoleLogger, Logger } from '@nestjs/common';
import type { NextFunction, Request, Response } from 'express';
import type { RequestContext } from './context';

interface Trail { id: string; context?: RequestContext; laravel?: boolean }
const trails = new AsyncLocalStorage<Trail>();
/** What is known about the request being answered, for its line in the log. */
export const trail = () => trails.getStore();

/** Every line says which request it belongs to. LOG_FORMAT=json writes one JSON object on a line, for a collector. */
export class AppLogger extends ConsoleLogger {
  constructor() { super({ json: process.env.LOG_FORMAT === 'json', logLevels: ['error', 'warn', 'log', 'fatal'] }); }
  protected override getJsonLogObject(message: unknown, options: Parameters<ConsoleLogger['getJsonLogObject']>[1]) {
    const line = super.getJsonLogObject(message, options);
    return { ...line, ...(trail() && { request: trail()!.id }) };
  }
  protected override stringifyMessage(message: unknown, level: Parameters<ConsoleLogger['stringifyMessage']>[1]) {
    const text = super.stringifyMessage(message, level) as string;
    return this.options.json || !trail() ? text : `${text} #${trail()!.id}`;
  }
}

/** Words in an address that let someone in, or open a file. */
export const shown = (path: string) => path.replace(/^(\/(?:reset-password|exports\/download|signed\/[\w-]+))\/[^/]+/, '$1/***');
const SLOW = 2000;

/** One line for each request once it is answered: who, what, how it ended and how long it took. Never its query, its body or its cookies. */
export function requestLog() {
  const log = new Logger('Request');
  return (req: Request, res: Response, next: NextFunction) => {
    const given = req.get('x-request-id') ?? '';
    const own: Trail = { id: /^[\w-]{8,64}$/.test(given) ? given : randomUUID() };
    const start = performance.now();
    const { method, path } = req;
    // Laravel's log can then be searched for the same id.
    req.headers['x-request-id'] = own.id;
    res.setHeader('X-Request-Id', own.id);
    res.on('close', () => trails.run(own, () => {
      const ms = Math.round(performance.now() - start);
      const { context } = own;
      const line = { method, path: shown(path), status: res.writableFinished ? res.statusCode : 499, ms, company: context?.company?.slug ?? null, user: context?.user ? Number(context.user.id) : null, by: own.laravel ? 'laravel' : 'nest' };
      const said = process.env.LOG_FORMAT === 'json' ? line : `${line.method} ${line.path} ${line.status} ${ms}ms${line.company ? ` ${line.company}` : ''}${line.user ? ` user ${line.user}` : ''}${own.laravel ? ' laravel' : ''}`;
      if (line.status >= 500 || ms > SLOW) log.warn(said);
      else if (!/^\/(ok|ping|health|nest\/health)/.test(path)) log.log(said);
    }));
    trails.run(own, next);
  };
}
