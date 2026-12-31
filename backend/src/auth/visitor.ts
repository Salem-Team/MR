import { context } from '../common/context';
import { CurrentUser } from './current-user';

/** Stands for someone who is not signed in: no permissions, and only the main company's rows, as in Laravel's InitializeTenant. Its number 0 is no one's, and is stored as null. */
export async function visitor(id = 0n): Promise<CurrentUser> {
  const { db, company } = context();
  const tenant = (await db.tenants.findFirst({ where: { slug: 'default' }, select: { id: true } })) ?? (await db.tenants.findFirst({ orderBy: { id: 'asc' }, select: { id: true } }));
  // Without a company: 0 matches no row, where null would match every one.
  return new CurrentUser({ id, email: '', role: '', tenantId: tenant?.id ?? 0n, branchId: null, roles: [], permissions: new Set(), restrictions: new Set() }, company, []);
}
