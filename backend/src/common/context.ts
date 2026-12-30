import { AsyncLocalStorage } from 'node:async_hooks';
import type { PrismaClient } from '@prisma/client';
import type { CurrentUser } from '../auth/current-user';

export interface Company { slug: string; modules: string[] }

export interface RequestContext {
  /** null on a single-company install, where nothing is fenced. */
  company: Company | null;
  /** Client of this company's own database, without tenant scoping. */
  db: PrismaClient;
  user?: CurrentUser;
  routeId?: bigint;
}

const storage = new AsyncLocalStorage<RequestContext>();

export const runInContext = <T>(context: RequestContext, work: () => T): T => storage.run(context, work);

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
