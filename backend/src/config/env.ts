const list = (value: string | undefined) => (value ?? '').split(',').map((v) => v.trim().toLowerCase()).filter(Boolean);

function required(name: string): string {
  const value = process.env[name];
  if (!value) throw new Error(`${name} is required`);
  return value;
}

export function loadEnv() {
  // Off in Laravel by default and not ported yet: starting without them would silently drop a protection.
  const on = (name: string, off: string[]) => !off.includes((process.env[name] ?? '').toLowerCase());
  for (const name of ['SECURITY_ADAPTIVE_ENABLED', 'API_TOKEN_SLIDING_ENABLED', 'API_TOKEN_FINGERPRINT_MODE']) {
    if (on(name, ['', 'false', '0', 'off'])) throw new Error(`${name} is enabled in Laravel but not supported by NestJS yet`);
  }
  const platform = { url: process.env.PLATFORM_DATABASE_URL ?? '', admin: (process.env.PLATFORM_ADMIN_DOMAIN ?? '').toLowerCase(), apex: (process.env.PLATFORM_APEX ?? '').toLowerCase() };
  const set = Object.values(platform).filter(Boolean).length;
  if (set !== 0 && set !== 3) throw new Error('Set all of PLATFORM_DATABASE_URL, PLATFORM_ADMIN_DOMAIN and PLATFORM_APEX, or none');

  return {
    port: Number(process.env.PORT ?? 3001),
    legacyUrl: required('LEGACY_URL'),
    databaseUrl: required('DATABASE_URL'),
    platform: set === 3 ? platform : null,
    defaultHosts: ['localhost', '127.0.0.1', '[::1]', ...list(process.env.PLATFORM_DEFAULT_HOSTS)],
    timezone: process.env.APP_TIMEZONE ?? 'Africa/Cairo',
    superadminEmails: list(process.env.SUPERADMIN_EMAILS ?? 'superadmin@admin.com'),
    tokenMaxAgeMinutes: Number(process.env.SANCTUM_EXPIRATION ?? 1440),
    rateLimit: Number(process.env.API_RATE_LIMIT_PER_MINUTE ?? 300),
  };
}

export type Env = ReturnType<typeof loadEnv>;
export const ENV = Symbol('ENV');
