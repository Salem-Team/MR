import { createHash } from 'node:crypto';
import { context, web } from '../../common/context';

const YEAR = 31_536_000;

/** Laravel keeps permissions in its cache for five minutes: a change made here must reach it at once. */
export async function accessChanged(userIds?: bigint[]) {
  const { cache } = web();
  await cache.put('rbac_cache_version', ((await cache.get('rbac_cache_version')) ?? 0) + 1, YEAR);
  const ids = userIds ?? (await context().db.users.findMany({ where: { deleted_at: null }, select: { id: true } })).map((u) => u.id);
  await cache.forget(...ids.flatMap((id) => [`auth_user_payload_${id}`, `adaptive_ux:v2:user:${id}`]));
}

export const permissionListChanged = () => web().cache.forget('app_permission_slugs');
export const designationListChanged = (tenantId: bigint | null) => web().cache.forget(`hr_designations_list_t${tenantId ?? 0}`, 'hr_designations_list');
export const profileChanged = (id: bigint) => web().cache.forget(...['profile', 'teams', 'projects', 'connections'].map((tab) => `user_profile_${id}_${tab}`));
/** Laravel's sign-in keeps the account row for a moment. */
export const signInChanged = (...emails: string[]) => web().cache.forget(...emails.map((email) => `auth:login-user:${createHash('sha1').update(email.toLowerCase()).digest('hex')}`));
