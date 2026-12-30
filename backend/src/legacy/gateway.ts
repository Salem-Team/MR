import { request as httpRequest } from 'node:http';
import { request as httpsRequest } from 'node:https';
import { Logger } from '@nestjs/common';
import type { NextFunction, Request, Response } from 'express';
import { runInContext } from '../common/context';
import type { Env } from '../config/env';
import type { Tenancy } from '../tenancy/tenancy';

/** Routes NestJS owns. Everything else is still Laravel's. Add a route here only after its parity test passes. */
const MIGRATED: [methods: string[], path: RegExp][] = [
  [['GET', 'POST'], /^\/api\/v1\/branches$/],
  // GET one branch stays in Laravel: it returns custody totals, which move with the custody module.
  [['PUT', 'PATCH', 'DELETE'], /^\/api\/v1\/branches\/\d{1,18}$/],
  [['GET'], /^\/nest\/health$/],
];

export const isMigrated = (method: string, path: string) => MIGRATED.some(([methods, pattern]) => methods.includes(method) && pattern.test(path));

const HOP_BY_HOP = ['connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization', 'te', 'trailer', 'transfer-encoding', 'upgrade'];

/** From Host only: req.hostname would accept a forged X-Forwarded-Host and open another company. */
const hostOf = (req: Request) => (req.get('host') ?? '').replace(/:\d+$/, '');

/**
 * First middleware, before the body is read: opens the company's context for a migrated route, or streams the request to Laravel.
 * Requests signed in by session cookie have no bearer token, so they go to Laravel until sessions move.
 */
export function gateway(env: Env, tenancy: Tenancy) {
  const log = new Logger('Gateway');

  return async (req: Request, res: Response, next: NextFunction) => {
    try {
      const health = req.path === '/nest/health';
      if (isMigrated(req.method, req.path) && (health || /^Bearer /i.test(req.get('authorization') ?? ''))) {
        const found = await tenancy.resolve(hostOf(req));
        if (found) {
          const id = /\/(\d+)$/.exec(req.path)?.[1];
          runInContext({ ...found, routeId: id ? BigInt(id) : undefined }, next);
          return;
        }
      }
    } catch (error) {
      next(error);
      return;
    }
    forward(req, res);
  };

  function forward(req: Request, res: Response) {
    const target = new URL(env.legacyUrl);
    const headers = { ...req.headers };
    for (const name of HOP_BY_HOP) delete headers[name];
    // Not appended to what the client sent: it could claim any address.
    headers['x-forwarded-for'] = req.ip ?? '';
    headers['x-forwarded-proto'] = req.protocol;
    headers['x-forwarded-host'] = req.get('host') ?? '';

    const send = target.protocol === 'https:' ? httpsRequest : httpRequest;
    const upstream = send({ hostname: target.hostname, port: target.port, method: req.method, path: req.originalUrl, headers }, (answer) => {
      const back = { ...answer.headers };
      for (const name of HOP_BY_HOP) delete back[name];
      res.writeHead(answer.statusCode ?? 502, back);
      answer.pipe(res);
      answer.on('error', () => res.destroy());
    });
    upstream.on('error', (error) => {
      log.error(`${req.method} ${req.path}: ${error.message}`);
      if (res.headersSent) res.destroy();
      else res.status(502).json({ message: 'النظام غير متاح الآن. حاول مرة أخرى بعد قليل.' });
    });
    res.on('close', () => upstream.destroy());
    req.pipe(upstream);
  }
}
