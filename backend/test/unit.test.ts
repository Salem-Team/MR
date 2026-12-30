import 'reflect-metadata';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { CurrentUser, UserFacts } from '../src/auth/current-user';
import { RateLimiter } from '../src/auth/rate-limiter';
import { systemDateTime, wallClockNow } from '../src/common/dates';
import { pageWindow } from '../src/common/paginate';
import { Env, loadEnv } from '../src/config/env';
import { isMigrated } from '../src/legacy/gateway';
import { scopeArgs } from '../src/prisma/databases';
import { deniesPath, deniesPermission } from '../src/tenancy/tenancy';

const user = (facts: Partial<UserFacts>, modules?: string[]) => new CurrentUser(
  { id: 1n, email: 'a@b.test', tenantId: 1n, branchId: null, roles: [], permissions: new Set(), ...facts }, modules ? { slug: 'x', modules } : null, ['root@b.test']);

test('roles decide access as in Laravel', () => {
  assert.equal(user({ roles: ['employee'] }).can('branches.view'), false);
  assert.equal(user({ roles: ['employee'], permissions: new Set(['branches.view']) }).can('branches.view'), true);
  assert.equal(user({ roles: ['admin'] }).can('anything.at.all'), true);
  assert.equal(user({ roles: ['admin'] }).can('hr.employees.copy_credentials'), false);
  assert.equal(user({ roles: ['Super-Admin'] }).can('hr.employees.copy_credentials'), true);
  assert.equal(user({ email: 'Root@b.test' }).isSuperAdmin, true);
  assert.equal(user({ roles: ['client'] }).isPortalClient, true);
  assert.equal(user({ roles: ['branch-manager'], branchId: 7n }).branchScope, 7n);
});

test('a module the company did not buy is closed, even for its super admin', () => {
  assert.equal(user({ roles: ['superadmin'] }, ['crm']).can('finance.invoices.view'), false);
  assert.equal(user({ roles: ['superadmin'] }, ['finance']).can('finance.invoices.view'), true);
  assert.equal(deniesPermission({ slug: 'x', modules: [] }, 'hr.employees.view'), false);
  assert.equal(deniesPermission({ slug: 'x', modules: [] }, 'hr.salaries.view'), true);
  assert.equal(deniesPath({ slug: 'x', modules: ['crm'] }, '/finance/ai-cfo'), true);
  assert.equal(deniesPath({ slug: 'x', modules: [] }, '/hr/employees/5'), false);
  assert.equal(deniesPath({ slug: 'x', modules: [] }, '/hr/salaries'), true);
  assert.equal(deniesPath(null, '/finance'), false);
});

test('every operation carries the tenant and skips deleted rows', () => {
  assert.deepEqual(scopeArgs('branches', 'findMany', { where: { tenant_id: 2n } }, 1n).where, { AND: [{ tenant_id: 2n }, { deleted_at: null }], tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'update', { where: { id: 5n }, data: {} }, 1n).where, { AND: [{ id: 5n }, { deleted_at: null }], id: 5n, tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'create', { data: { name: 'x', tenant_id: 2n } }, 1n).data, { name: 'x', tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'createMany', { data: [{ name: 'x' }] }, 1n).data, [{ name: 'x', tenant_id: 1n }]);
});

test('dates match the system format and the Cairo clock', () => {
  assert.equal(systemDateTime(new Date('2026-12-03T00:30:00Z')), '2026/12/3 12:30 ص');
  assert.equal(systemDateTime(new Date('2026-12-03T12:00:00Z')), '2026/12/3 12:00 م');
  assert.equal(wallClockNow('Africa/Cairo', new Date('2026-12-31T22:30:00Z')).toISOString(), '2027-01-01T00:30:00.000Z');
  assert.equal(wallClockNow('Africa/Cairo', new Date('2026-07-01T21:30:00Z')).toISOString(), '2026-07-02T00:30:00.000Z');
});

test('page window keeps both ends', () => {
  assert.equal(pageWindow(1, 13).length, 13);
  assert.deepEqual(pageWindow(20, 40), [1, 2, '...', 17, 18, 19, 20, 21, 22, 23, '...', 39, 40]);
});

test('only finished routes leave Laravel', () => {
  assert.equal(isMigrated('POST', '/api/v1/branches'), true);
  assert.equal(isMigrated('GET', '/api/v1/branches/5'), false);
  assert.equal(isMigrated('DELETE', '/api/v1/branches/5/x'), false);
  assert.equal(isMigrated('GET', '/api/v1/clients'), false);
});

test('rate limit refuses after the quota and resets each minute', () => {
  const limiter = new RateLimiter({ rateLimit: 2 } as Env);
  assert.deepEqual([limiter.hit('a', 0), limiter.hit('a', 1), limiter.hit('a', 2), limiter.hit('b', 3), limiter.hit('a', 60_000)], [1, 0, -1, 1, 1]);
});

test('refuses to start where it would drop a protection Laravel has on', () => {
  process.env.SECURITY_ADAPTIVE_ENABLED = 'true';
  assert.throws(loadEnv, /SECURITY_ADAPTIVE_ENABLED/);
  delete process.env.SECURITY_ADAPTIVE_ENABLED;
});
