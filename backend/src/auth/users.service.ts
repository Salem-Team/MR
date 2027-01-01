import { Inject, Injectable } from '@nestjs/common';
import { context } from '../common/context';
import { ENV, Env } from '../config/env';
import { deniesPermission } from '../tenancy/tenancy';
import { CurrentUser, needsExplicitGrant } from './current-user';
import names from './registry.json';

const registry = Object.keys(names);
const WORKING_STATUSES = ['active', 'on_leave'];
const strings = (value: unknown) => (Array.isArray(value) ? value.map(String) : []);

export interface Account { user: CurrentUser; active: boolean; password: string; rememberToken: string | null }

@Injectable()
export class UsersService {
  constructor(@Inject(ENV) private readonly env: Env) {}

  async find(id: bigint, withDeleted = false): Promise<Account | null> {
    const { db, company } = context();
    const row = await db.users.findFirst({
      where: { id, ...(withDeleted ? {} : { deleted_at: null }) },
      select: { id: true, email: true, role: true, status: true, tenant_id: true, branch_id: true, permissions: true, password: true, remember_token: true, portal_client_id: true },
    });
    if (!row) return null;

    const [roles, viaRoles, overrides, restrictions] = await Promise.all([
      db.$queryRaw<{ slug: string }[]>`select r.slug from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = ${id}`,
      db.$queryRaw<{ slug: string }[]>`
        select distinct p.slug from user_role ur join role_permission rp on rp.role_id = ur.role_id
        join permissions p on p.id = rp.permission_id and p.is_active and p.deleted_at is null where ur.user_id = ${id}`,
      db.$queryRaw<{ slug: string; granted: boolean }[]>`
        select p.slug, o.granted from user_permission_overrides o join permissions p on p.id = o.permission_id where o.user_id = ${id}`,
      db.$queryRaw<{ slug: string }[]>`
        select distinct p.slug from roles r join role_permission rp on rp.role_id = r.id join permissions p on p.id = rp.permission_id and p.deleted_at is null
        where r.slug = ${row.role} and p.slug in ('finance.figures.hidden', 'clients.own_only', 'clients.profile.hidden')`,
    ]);
    // Order matters: roles, then per-user overrides, then the old JSON list where "!slug" revokes.
    const permissions = new Set(viaRoles.map((r) => r.slug));
    for (const { slug, granted } of overrides) if (granted) permissions.add(slug); else permissions.delete(slug);
    const direct = strings(row.permissions);
    for (const slug of direct) if (!slug.startsWith('!')) permissions.add(slug);
    for (const slug of direct) if (slug.startsWith('!')) permissions.delete(slug.replace(/^!+/, ''));

    const user = new CurrentUser({
      id: row.id, email: row.email, role: row.role ?? '', tenantId: row.tenant_id, branchId: row.branch_id, roles: roles.map((r) => r.slug), permissions, restrictions: new Set(restrictions.map((r) => r.slug)),
      clientId: row.role === 'client' || roles.some((r) => r.slug === 'client') ? await this.clientOf(row) : null,
    }, company, this.env.superadminEmails);
    return { user, active: WORKING_STATUSES.includes(row.status), password: row.password, rememberToken: row.remember_token };
  }

  /** The client this portal account belongs to. Older accounts are tied by email alone. */
  private async clientOf({ email, portal_client_id: id, tenant_id }: { email: string; portal_client_id: bigint | null; tenant_id: bigint | null }) {
    const login = email.trim().toLowerCase();
    if (id === null && !login) return null;
    const own = { deleted_at: null, ...(tenant_id === null ? {} : { tenant_id }) };
    return (await context().db.clients.findFirst({ where: { ...own, ...(id === null ? { email: { equals: login, mode: 'insensitive' } } : { id }) }, orderBy: { id: 'asc' }, select: { id: true } }))?.id ?? null;
  }

  /** Everything the user may do, as the screens expect it. */
  async permissionSlugs(user: CurrentUser): Promise<string[]> {
    const { db, company } = context();
    let slugs = [...user.facts.permissions];
    if (user.hasFullAccess) {
      const active = await db.permissions.findMany({ where: { is_active: true, deleted_at: null }, select: { slug: true } });
      slugs = [...new Set([...active.map((p) => p.slug), ...registry])].filter((slug) => user.isSuperAdmin || !needsExplicitGrant(slug));
    }
    return slugs.filter((slug) => !deniesPermission(company, slug));
  }
}
