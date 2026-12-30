import { createHash, timingSafeEqual } from 'node:crypto';
import { CanActivate, ExecutionContext, Inject, Injectable, SetMetadata } from '@nestjs/common';
import { Reflector } from '@nestjs/core';
import type { PrismaClient } from '@prisma/client';
import type { Request, Response } from 'express';
import { context } from '../common/context';
import { wallClockNow } from '../common/dates';
import { ApiError } from '../common/errors';
import { ENV, Env } from '../config/env';
import { PUBLIC } from '../health/health.controller';
import { modulePathClosed } from '../tenancy/tenancy';
import { CurrentUser } from './current-user';
import { RateLimiter } from './rate-limiter';

const PERMISSION = 'permission';
export const RequirePermission = (slug: string) => SetMetadata(PERMISSION, slug);

const WORKING_STATUSES = ['active', 'on_leave'];

/** Reads the tokens Laravel issues (Sanctum), so one login works on both. Every route needs a permission: a route without one is refused. */
@Injectable()
export class AuthGuard implements CanActivate {
  constructor(private readonly reflector: Reflector, private readonly limiter: RateLimiter, @Inject(ENV) private readonly env: Env) {}

  async canActivate(execution: ExecutionContext): Promise<boolean> {
    if (this.reflector.get<boolean>(PUBLIC, execution.getHandler())) return true;
    const req = execution.switchToHttp().getRequest<Request>();
    const res = execution.switchToHttp().getResponse<Response>();
    const store = context();
    if (modulePathClosed(req.path)) throw new ApiError(403, 'هذه الخدمة غير مفعّلة في اشتراككم.');

    const user = await this.authenticate(req);
    if (!user) throw new ApiError(401, 'Unauthenticated.');
    store.user = user;
    if (user.isPortalClient) throw new ApiError(403, '');
    // Laravel leaves queries unscoped for a user without a tenant; here only a super admin may be in that state.
    if (user.tenantId === null && !user.isSuperAdmin) throw new ApiError(403, 'Unauthorized');

    const left = this.limiter.hit(`${store.company?.slug ?? ''}:${user.id}`);
    res.set({ 'X-RateLimit-Limit': String(this.env.rateLimit), 'X-RateLimit-Remaining': String(Math.max(0, left)) });
    if (left < 0) throw new ApiError(429, 'Too Many Attempts.');

    const slug = this.reflector.getAllAndOverride<string | undefined>(PERMISSION, [execution.getHandler(), execution.getClass()]);
    if (!slug || !user.can(slug)) throw new ApiError(403, 'عذراً، ليس لديك الصلاحية لهذا الإجراء.', { success: false, code: 'UNAUTHORIZED' });
    return true;
  }

  private async authenticate(req: Request): Promise<CurrentUser | null> {
    const { db, company } = context();
    const [, id, secret] = /^Bearer (\d{1,18})\|(\S+)$/i.exec(req.get('authorization') ?? '') ?? [];
    if (!id || !secret) return null;

    const token = await db.personal_access_tokens.findUnique({ where: { id: BigInt(id) } });
    if (!token || token.tokenable_type !== 'App\\Models\\User') return null;
    const given = Buffer.from(createHash('sha256').update(secret).digest('hex'));
    const stored = Buffer.from(token.token);
    if (given.length !== stored.length || !timingSafeEqual(given, stored)) return null;

    const now = wallClockNow(this.env.timezone);
    if (token.expires_at && token.expires_at <= now) return null;
    if (token.created_at && now.getTime() - token.created_at.getTime() >= this.env.tokenMaxAgeMinutes * 60_000) return null;

    const row = await db.users.findFirst({
      where: { id: token.tokenable_id, deleted_at: null },
      select: { id: true, email: true, role: true, status: true, tenant_id: true, branch_id: true, permissions: true },
    });
    // Laravel's API skips this check, so a token outlives the employee's account there.
    if (!row || !WORKING_STATUSES.includes(row.status)) return null;

    const { roles, permissions } = await this.grants(db, row.id, row.permissions);
    await db.$transaction([
      db.personal_access_tokens.updateMany({ where: { id: token.id }, data: { last_used_at: now, updated_at: now } }),
      db.user_sessions.updateMany({ where: { personal_access_token_id: token.id }, data: { last_seen_at: now, updated_at: now } }),
    ]);

    return new CurrentUser({
      id: row.id, email: row.email, tenantId: row.tenant_id, branchId: row.branch_id, roles: [row.role ?? '', ...roles], permissions,
    }, company, this.env.superadminEmails);
  }

  /** Order matters: roles, then per-user overrides, then the old JSON list where "!slug" revokes. */
  private async grants(db: PrismaClient, userId: bigint, legacy: unknown) {
    const [roles, viaRoles, overrides] = await Promise.all([
      db.$queryRaw<{ slug: string }[]>`select r.slug from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = ${userId}`,
      db.$queryRaw<{ slug: string }[]>`
        select distinct p.slug from user_role ur join role_permission rp on rp.role_id = ur.role_id
        join permissions p on p.id = rp.permission_id and p.is_active and p.deleted_at is null where ur.user_id = ${userId}`,
      db.$queryRaw<{ slug: string; granted: boolean }[]>`
        select p.slug, o.granted from user_permission_overrides o join permissions p on p.id = o.permission_id where o.user_id = ${userId}`,
    ]);
    const permissions = new Set(viaRoles.map((r) => r.slug));
    for (const { slug, granted } of overrides) if (granted) permissions.add(slug); else permissions.delete(slug);
    const direct = Array.isArray(legacy) ? legacy.map(String) : [];
    for (const slug of direct) if (!slug.startsWith('!')) permissions.add(slug);
    for (const slug of direct) if (slug.startsWith('!')) permissions.delete(slug.replace(/^!+/, ''));
    return { roles: roles.map((r) => r.slug), permissions };
  }
}
