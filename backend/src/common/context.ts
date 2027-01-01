import { AsyncLocalStorage } from 'node:async_hooks';
import type { PrismaClient } from '@prisma/client';
import type { CurrentUser } from '../auth/current-user';
import type { WebRequest } from '../web/web-request';

export interface Company { slug: string; name: string; modules: string[] }

/** An operator of the server: they open and close companies, and see none of their data. */
export interface PanelAdmin { id: bigint; name: string; email: string; password: string; must_change_password: boolean; remember_token: string | null }

export interface RequestContext {
  /** null on a single-company install, where nothing is fenced. */
  company: Company | null;
  /** Set on the operator's panel, where no account of a company signs in. */
  panel?: { admin: PanelAdmin | null; remembered: boolean };
  /** Client of this company's own database, without tenant scoping. */
  db: PrismaClient;
  user?: CurrentUser;
  routeId?: bigint;
  /** Set on screens, which sign in with Laravel's session cookie. */
  web?: WebRequest;
  /** Set while a sheet is read in: what its rows announce waits until all of them are stored. */
  after?: (() => Promise<unknown>)[];
}

const storage = new AsyncLocalStorage<RequestContext>();

export const runInContext = <T>(context: RequestContext, work: () => T): T => storage.run(context, work);

/** An error can come before the company is known, as when the database does not answer. */
export const inContext = () => storage.getStore();

export function context(): RequestContext {
  const current = storage.getStore();
  if (!current) throw new Error('No request context');
  return current;
}

export function currentUser(): CurrentUser {
  const { user } = context();
  if (!user) throw new Error('No authenticated user in this request');
  return user;
}

export function web(): WebRequest {
  const { web: request } = context();
  if (!request) throw new Error('Not a screen request');
  return request;
}
