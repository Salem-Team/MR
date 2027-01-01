import { createHash } from 'node:crypto';
import { crc32 } from 'node:zlib';
import { Inject, Injectable } from '@nestjs/common';
import { Account } from '../../auth/users.service';
import { deviceLabel } from '../../common/activity.service';
import { context, web } from '../../common/context';
import { wallClockNow } from '../../common/dates';
import { ENV, Env } from '../../config/env';
import { randomText } from '../../laravel/crypt';
import type { Prisma, api_refresh_tokens } from '@prisma/client';

const USER = 'App\\Models\\User';
const sha256 = (value: string) => createHash('sha256').update(value).digest('hex');
/** What a user may do, as the apps read it: the screens' own rules are the permissions. */
const abilities = ({ user }: Account) => {
  if (user.isAdmin) return [{ action: 'manage', subject: 'all' }];
  if (user.role === 'staff') return [{ action: 'read', subject: 'all' }, { action: 'create', subject: 'Client' }, { action: 'update', subject: 'Client' }, { action: 'read', subject: 'Admin' }];
  return [{ action: 'read', subject: user.role === 'client' ? 'AclDemo' : 'Auth' }];
};

/** Tokens of the API, as Laravel's Sanctum keeps them: either side takes what the other gave. */
@Injectable()
export class Tokens {
  constructor(@Inject(ENV) private readonly env: Env) {}

  private now = () => wallClockNow(this.env.timezone);
  private later = (minutes: number) => new Date(this.now().getTime() + minutes * 60_000);

  async record(action: string, userId: bigint, tokenId: bigint | null, refreshId: bigint | null, metadata: Prisma.InputJsonObject | null) {
    const { ip, agent } = web();
    const seen = agent.slice(0, 512);
    await context().db.auth_audit_logs.create({ data: {
      user_id: userId, personal_access_token_id: tokenId, api_refresh_token_id: refreshId, action, ip_address: ip.slice(0, 45) || null, user_agent_hash: seen ? sha256(seen) : null, user_agent_excerpt: seen || null,
      ...(metadata && { metadata }), created_at: this.now(),
    } });
  }

  async profile(account: Account) {
    const { id } = account.user;
    const row = await context().db.users.findUniqueOrThrow({ where: { id }, select: { name: true, email: true, profile_picture: true, role: true } });
    return { userData: { id, fullName: row.name, username: row.email, avatar: row.profile_picture ?? '/images/avatars/avatar-1.png', email: row.email, role: row.role }, userAbilityRules: abilities(account) };
  }

  /** A new token for this device, and what the app needs to start. */
  async give(account: Account) {
    const { api } = this.env;
    const { req, ip, agent } = web();
    const { id, facts } = account.user;
    const minutes = api.refresh.on ? api.refresh.accessMinutes : api.tokenMinutes;
    const [now, expires] = [this.now(), this.later(minutes)];
    const text = randomText(40);
    const secret = `${api.tokenPrefix}${text}${crc32(text).toString(16).padStart(8, '0')}`;
    const renewal = api.refresh.on ? `rtr_${randomText(64)}` : null;
    const { token, refresh } = await context().db.$transaction(async (tx) => {
      const made = await tx.personal_access_tokens.create({ data: {
        tokenable_type: USER, tokenable_id: id, name: 'auth-token', token: sha256(secret), abilities: JSON.stringify(['*', ...[...facts.permissions].slice(0, 50)]), expires_at: expires, created_at: now, updated_at: now,
      } });
      await tx.user_sessions.create({ data: { user_id: id, personal_access_token_id: made.id, device_info: deviceLabel(agent), ip_address: ip, user_agent: agent, expires_at: expires, last_seen_at: now, created_at: now, updated_at: now } });
      if (api.tokensEach >= 1) {
        const old = await tx.personal_access_tokens.findMany({ where: { tokenable_type: USER, tokenable_id: id }, orderBy: { id: 'desc' }, skip: api.tokensEach, select: { id: true } });
        await this.remove(tx, old.map((row) => row.id));
      }
      const kept = renewal ? await tx.api_refresh_tokens.create({ data: { user_id: id, personal_access_token_id: made.id, token_hash: sha256(renewal), expires_at: this.later(api.refresh.minutes), created_at: now, updated_at: now } }) : null;
      return { token: made.id, refresh: kept?.id ?? null };
    });
    await this.record('login_success', id, token, refresh, { api_path: req.path.slice(1), refresh_enabled: api.refresh.on });
    return { secret: `${token}|${secret}`, renewal, minutes };
  }

  private async remove(tx: Prisma.TransactionClient, ids: bigint[]) {
    await tx.user_sessions.deleteMany({ where: { personal_access_token_id: { in: ids } } });
    await tx.personal_access_tokens.deleteMany({ where: { id: { in: ids } } });
  }
  /** Ends one device's sign-in. */
  end = (id: bigint) => context().db.$transaction(async (tx) => {
    await this.remove(tx, [id]);
    if (this.env.api.refresh.on) await tx.api_refresh_tokens.updateMany({ where: { personal_access_token_id: id }, data: { revoked_at: this.now(), updated_at: this.now() } });
  });
  endAll = (userId: bigint) => context().db.$transaction(async (tx) => {
    const tokens = await tx.personal_access_tokens.findMany({ where: { tokenable_type: USER, tokenable_id: userId }, select: { id: true } });
    await this.remove(tx, tokens.map(({ id }) => id));
    await tx.api_refresh_tokens.updateMany({ where: { user_id: userId }, data: { revoked_at: this.now(), updated_at: this.now() } });
  });

  renewal = (plain: string) => context().db.api_refresh_tokens.findUnique({ where: { token_hash: sha256(plain) } });
  /** Uses a renewal once. Of two calls with the same one, only the first is answered. */
  async spend(row: api_refresh_tokens): Promise<boolean> {
    const { db } = context();
    const now = this.now();
    if (row.revoked_at || row.expires_at <= now) return false;
    const alive = row.personal_access_token_id === null || (await db.personal_access_tokens.count({ where: { id: row.personal_access_token_id } })) === 1;
    const { count } = await db.api_refresh_tokens.updateMany({ where: { id: row.id, revoked_at: null }, data: { revoked_at: now, ...(alive && { last_used_at: now }), updated_at: now } });
    if (count !== 1 || !alive) return false;
    if (row.personal_access_token_id !== null) await db.personal_access_tokens.deleteMany({ where: { id: row.personal_access_token_id } });
    return true;
  }
}
