import { resolve } from 'node:path';
const list = (value: string | undefined) => (value ?? '').split(',').map((v) => v.trim().toLowerCase()).filter(Boolean);

function required(name: string): string {
  const value = process.env[name];
  if (!value) throw new Error(`${name} is required`);
  return value;
}

const number = (name: string, fallback: number) => Number(process.env[name] || fallback);
const flag = (name: string, fallback: boolean) => (process.env[name] ? ['true', '1', 'on', 'yes'].includes(process.env[name].toLowerCase()) : fallback);

/** Screens and session sign-in. Every value has Laravel's own name: copy them from its .env. */
function loadWeb() {
  const { APP_KEY } = process.env;
  // Without the key no cookie can be read, so every screen stays with Laravel.
  if (!APP_KEY) return null;

  const fixed: Record<string, string[]> = {
    SESSION_ENCRYPT: ['false'], SESSION_PATH: ['/'], SESSION_SAME_SITE: ['lax'], SESSION_HTTP_ONLY: ['true'], SESSION_PARTITIONED_COOKIE: ['false'],
    SESSION_EXPIRE_ON_CLOSE: ['false'], SESSION_STORE: [], TENANT_SUBDOMAIN_REQUIRED: ['false'], RESILIENCE_WEB_THROTTLE_TRUSTED_IPS: [],
    USER_SECURITY_GEO_LOOKUP: ['false'], NOTIFICATION_LOGIN_SUCCESS: ['false'], REDIS_CLUSTER: ['redis'],
  };
  for (const [name, allowed] of Object.entries(fixed)) {
    const value = process.env[name]?.toLowerCase();
    if (value && !allowed.includes(value)) throw new Error(`${name}=${value} is not supported by NestJS yet`);
  }

  const driver = (name: string, value: string | undefined) => {
    if (value !== undefined && value !== 'file' && value !== 'redis') throw new Error(`${name}=${value} is not supported by NestJS, use file or redis`);
    return value ?? 'file';
  };
  // Laravel builds these names from APP_NAME and spells Arabic out in Latin letters, which is not repeated here.
  const appName = process.env.APP_NAME ?? 'laravel';
  const named = (name: string, suffix: string) => {
    if (process.env[name]) return process.env[name];
    if (!/^[\w -]+$/.test(appName)) throw new Error(`Set ${name}: it cannot be worked out from APP_NAME`);
    return `${appName.toLowerCase().replace(/[\s_-]+/g, '-').replace(/^-|-$/g, '')}${suffix}`;
  };
  const keys = [APP_KEY, ...(process.env.APP_PREVIOUS_KEYS ?? '').split(',').filter(Boolean)]
    .map((key) => (key.startsWith('base64:') ? Buffer.from(key.slice(7), 'base64') : Buffer.from(key)));
  if (keys.some((key) => key.length !== 32)) throw new Error('APP_KEY must be a 32 byte key');
  const secret = (name: string) => (process.env[name] && process.env[name] !== 'null' ? process.env[name] : undefined);

  const env = process.env.APP_ENV ?? 'production';
  const sessionConnection = process.env.SESSION_CONNECTION || 'default';
  const databases: Record<string, number> = { default: number('REDIS_DB', 0), cache: number('REDIS_CACHE_DB', 1), session: number('REDIS_SESSION_DB', 0) };
  const database = (name: string) => {
    if (databases[name] === undefined) throw new Error(`Redis connection ${name} is not supported by NestJS`);
    return databases[name];
  };

  return {
    /** As written in .env: Laravel signs the remember cookie with this text, not with the decoded key. */
    appKey: APP_KEY,
    keys,
    storagePath: required('LARAVEL_STORAGE_PATH'),
    sessionDriver: driver('SESSION_DRIVER', process.env.SESSION_DRIVER || undefined),
    cacheStore: driver('CACHE_STORE', process.env.CACHE_STORE || process.env.CACHE_DRIVER || undefined),
    cachePrefix: named('CACHE_PREFIX', '-cache-'),
    lifetimeMinutes: number('SESSION_LIFETIME', 480),
    cookie: {
      name: named('SESSION_COOKIE', '-session'),
      domain: secret('SESSION_DOMAIN'),
      secure: flag('SESSION_SECURE_COOKIE', !['local', 'testing'].includes(env) && (process.env.APP_URL ?? '').startsWith('https://')),
    },
    /** shortcut: one Redis server for sessions and cache; separate REDIS_CACHE_HOST or REDIS_SESSION_HOST servers are refused below. */
    redis: {
      url: secret('REDIS_URL'), host: process.env.REDIS_HOST || '127.0.0.1', port: number('REDIS_PORT', 6379),
      username: secret('REDIS_USERNAME'), password: secret('REDIS_PASSWORD'), keyPrefixText: named('REDIS_PREFIX', '-database-'),
    },
    redisDatabases: { cache: database(process.env.REDIS_CACHE_CONNECTION || 'cache'), session: database(sessionConnection) },
    appHost: process.env.APP_URL ? new URL(process.env.APP_URL).hostname : null,
    /** For the attendance map. The browser gets it, as map tokens are meant to be. */
    mapboxToken: process.env.MAPBOX_ACCESS_TOKEN ?? '',
    appName: process.env.APP_NAME || process.env.ROOTK_TENANT_DISPLAY_NAME || 'Default Company',
    /** Keys of browser notifications. Without them here, the file that Laravel's command made is read. */
    push: { publicKey: (process.env.VAPID_PUBLIC_KEY ?? '').trim(), privateKey: (process.env.VAPID_PRIVATE_KEY ?? '').trim(), subject: (process.env.VAPID_SUBJECT ?? '').trim() },
    passwordConfirmedSeconds: number('AUTH_PASSWORD_TIMEOUT', 10_800),
    inviteHours: number('INVITE_EXPIRY_HOURS', 168),
    securityRows: Math.max(10, Math.min(200, number('USER_SECURITY_ACTIVITY_LIMIT', 80))),
    observability: {
      enabled: flag('OBSERVABILITY_ENABLED', true), alerts: flag('OBSERVABILITY_ALERTS_ENABLED', true), errorsPerMinute: number('OBSERVABILITY_ALERT_ERROR_RATE', 10),
      failedLogins: number('OBSERVABILITY_FAILED_LOGIN_ALERT_THRESHOLD', 5), failedLoginMinutes: number('OBSERVABILITY_FAILED_LOGIN_WINDOW_MINUTES', 15),
      email: flag('OBSERVABILITY_ALERT_EMAIL_ENABLED', false) ? secret('ALERT_EMAIL') : undefined,
      telegram: flag('OBSERVABILITY_ALERT_TELEGRAM_ENABLED', false) && secret('TELEGRAM_ALERT_BOT_TOKEN') && secret('TELEGRAM_ALERT_CHAT_ID') ? { token: secret('TELEGRAM_ALERT_BOT_TOKEN')!, chat: secret('TELEGRAM_ALERT_CHAT_ID')! } : null,
      healthUrl: flag('OBSERVABILITY_HEALTH_WATCH_ENABLED', false) ? secret('OBSERVABILITY_HEALTH_WATCH_URL') ?? `${(process.env.APP_URL ?? '').replace(/\/$/, '')}/api/health` : null,
    },
    lockout: {
      enabled: flag('LOGIN_LOCKOUT_ENABLED', true), maxAttempts: Math.max(1, number('LOGIN_LOCKOUT_MAX_ATTEMPTS', 5)),
      windowSeconds: Math.max(60, number('LOGIN_LOCKOUT_WINDOW_SECONDS', 900)),
      lockSeconds: (process.env.LOGIN_LOCKOUT_SECONDS ?? '60,300,900,3600').split(',').map(Number).filter((n) => n > 0),
    },
    limits: {
      user: number('RESILIENCE_WEB_THROTTLE_USER_PER_MINUTE', 800), guest: number('RESILIENCE_WEB_THROTTLE_PER_MINUTE', 200),
      guestLogin: number('RESILIENCE_WEB_THROTTLE_GUEST_LOGIN_PER_MINUTE', 900),
      login: number('RESILIENCE_FORTIFY_LOGIN_PER_MINUTE', 10), loginPerIp: number('RESILIENCE_LOGIN_POST_IP_PER_MINUTE', 20),
    },
  };
}
export type WebEnv = NonNullable<ReturnType<typeof loadWeb>>;

/** From config/mail.php. `server`: null when mail is only written to the log. */
function loadMail() {
  const given = (name: string) => (process.env[name] && process.env[name] !== 'null' ? process.env[name] : undefined);
  const from = { address: given('MAIL_FROM_ADDRESS') ?? 'hello@example.com', name: given('MAIL_FROM_NAME') ?? 'Default Company' };
  const mailer = given('MAIL_MAILER') ?? 'log';
  if (mailer === 'log' || mailer === 'array') return { from, server: null };
  if (mailer !== 'smtp') throw new Error(`MAIL_MAILER=${mailer} is not supported by NestJS, use smtp or log`);
  const port = number('MAIL_PORT', 2525);
  const user = given('MAIL_USERNAME');
  return { from, server: {
    url: given('MAIL_URL'), host: given('MAIL_HOST') ?? '127.0.0.1', port, secure: given('MAIL_SCHEME') === 'smtps' || port === 465, name: given('MAIL_EHLO_DOMAIN') ?? new URL(process.env.APP_URL ?? 'http://localhost').hostname,
    ...(user && { auth: { user, pass: given('MAIL_PASSWORD') ?? '' } }), connectionTimeout: 20_000, socketTimeout: 60_000,
  } };
}

/** The server that tells open pages of changes. Other drivers than Reverb and Pusher mean none, as in most installs. */
function loadBroadcast() {
  const driver = process.env.BROADCAST_CONNECTION || process.env.BROADCAST_DRIVER || 'null';
  if (['null', 'log'].includes(driver)) return null;
  if (driver !== 'reverb' && driver !== 'pusher') throw new Error(`BROADCAST_CONNECTION=${driver} is not supported by NestJS, use reverb, pusher, log or null`);
  const of = (name: string) => process.env[`${driver === 'reverb' ? 'REVERB' : 'PUSHER_APP'}_${name}`] ?? '';
  const [id, key, secret] = driver === 'reverb' ? [of('APP_ID'), of('APP_KEY'), of('APP_SECRET')] : [of('ID'), of('KEY'), of('SECRET')];
  if (!id || !key || !secret) return null;
  const name = driver.toUpperCase();
  const scheme = process.env[`${name}_SCHEME`] || 'https';
  const host = process.env[`${name}_HOST`] || (driver === 'pusher' ? `api-${process.env.PUSHER_APP_CLUSTER || 'mt1'}.pusher.com` : '');
  return host ? { id, key, secret, url: `${scheme}://${host}:${process.env[`${name}_PORT`] || 443}` } : null;
}

const within = (name: string, fallback: number, least: number, most: number) => Math.max(least, Math.min(most, number(name, fallback)));
/** The timed work. Off unless asked for: with Laravel's own schedule also running, everyone would be reminded twice. */
function loadSchedule() {
  const on = flag('SCHEDULER', false);
  if (on && flag('SELF_HEALING_ENABLED', false)) throw new Error('SELF_HEALING_ENABLED is on in Laravel but not supported by NestJS: it clears caches that only Laravel keeps. Turn it off to use SCHEDULER');
  return {
    on, appUrl: (process.env.APP_URL ?? 'http://localhost').replace(/\/$/, ''),
    companyUrl: { scheme: process.env.PLATFORM_URL_SCHEME || 'https', port: process.env.PLATFORM_URL_PORT ?? '' },
    eventMinutes: within('CALENDAR_REMINDER_MINUTES_BEFORE', 15, 5, 120), eventWindow: within('CALENDAR_REMINDER_WINDOW_MINUTES', 8, 2, 30),
    renewalDays: Math.max(0, number('DOCUMENT_RENEWAL_REMIND_DAYS_BEFORE', 7)),
    figureDays: Math.max(30, number('DASHBOARD_ROLLUP_HISTORY_DAYS', 120)), metricDays: Math.max(30, number('DASHBOARD_DAILY_METRICS_HISTORY_DAYS', 120)),
    backup: { path: process.env.BACKUP_PATH ? resolve(process.env.LARAVEL_PATH || resolve(__dirname, '../../../..'), process.env.BACKUP_PATH) : null, days: number('BACKUP_RETAIN_DAYS', 14) },
  };
}

/** The API's tokens and the calls between servers: config/security.php, sanctum.php, sync.php and deploy.php. */
function loadApi() {
  const env = process.env.APP_ENV ?? 'production';
  const live = env === 'production';
  const sameSite = (process.env.API_TOKEN_COOKIE_SAMESITE || (live ? 'strict' : 'lax')).toLowerCase() as 'strict' | 'lax' | 'none';
  const words = (name: string, fallback: string) => (process.env[name] ?? fallback).split(',').map((word) => word.trim()).filter(Boolean);
  return {
    live, cookie: { name: process.env.SANCTUM_API_TOKEN_COOKIE || 'crm_api_token', path: process.env.SANCTUM_API_TOKEN_COOKIE_PATH || '/api', sameSite },
    httpOnly: flag('API_TOKEN_HTTP_ONLY', live), inJson: flag('API_TOKEN_EXPOSE_IN_JSON', false) || ['local', 'testing'].includes(env), machines: flag('API_MACHINE_CLIENT_BEARER', false),
    tokenMinutes: Math.max(1, number('SANCTUM_EXPIRATION', live ? 1440 : 10_080)), tokenPrefix: process.env.SANCTUM_TOKEN_PREFIX ?? '', tokensEach: number('SANCTUM_MAX_TOKENS_PER_USER', 0),
    refresh: { on: flag('API_REFRESH_TOKENS_ENABLED', false), accessMinutes: Math.max(1, number('SANCTUM_ACCESS_TOKEN_TTL_MINUTES', 60)), minutes: Math.max(1, number('API_REFRESH_TOKEN_TTL_MINUTES', 43_200)), replayRevokes: flag('API_ANOMALY_REFRESH_REPLAY_REVOKE_ALL', true) },
    openRegistration: !live && flag('ALLOW_PUBLIC_REGISTRATION', false), slowLogin: live || !flag('LOAD_TEST_RELAX_API_LOGIN', false),
    guardedHealth: flag('API_SECURE_SENSITIVE_HEALTH', true), wideHealth: flag('OBSERVABILITY_HEALTH_INDEX_EXTENDED', false), deepHealth: flag('HEALTH_PUBLIC_INDEX_DEEP', true), deployToken: process.env.DEPLOY_INFO_TOKEN ?? '',
    sync: {
      on: flag('SYNC_ENABLED', false), secret: process.env.SYNC_SECRET ?? '', shortest: Math.max(16, number('SYNC_MIN_SECRET_LENGTH', 32)), needsIp: flag('SYNC_REQUIRE_IP_WHITELIST', live), ips: words('SYNC_IP_WHITELIST', ''),
      tables: words('SYNC_ALLOWED_TABLES', 'permissions,roles,leave_types,designations,award_types,departments,branches'), backup: flag('SYNC_BACKUP_BEFORE', true), strategy: process.env.SYNC_CONFLICT_STRATEGY || 'skip', aMinute: Math.max(1, number('SYNC_RATE_LIMIT', 6)),
    },
  };
}

/** What the page around the screens says: config/app.php, seo.php and broadcasting.php. */
function loadSite() {
  const { env } = process; const list = (name: string, fallback: string, by: string) => (env[name] ?? fallback).split(by).map((word) => word.trim()).filter(Boolean);
  const live = (env.BROADCAST_ECHO_CLIENT ?? '').toLowerCase(); const mode = env.APP_ENV ?? 'production';
  return {
    mode, locale: env.APP_LOCALE || 'ar', description: env.BRAND_WEBSITE_DESCRIPTION ?? env.SEO_DEFAULT_DESCRIPTION ?? 'Business management platform.', keywords: env.SEO_DEFAULT_KEYWORDS ?? 'business management, services, consulting',
    /** Whether the browser opens a live connection. null: when Reverb is set up, and never on a developer's machine. */
    live: live && live !== 'null' ? ['1', 'true', 'on', 'yes'].includes(live) : ['local', 'testing'].includes(mode) ? false : null, reverb: env.BROADCAST_CONNECTION === 'reverb' && Boolean(env.REVERB_APP_KEY),
    words: {
      types: list('SEO_ORGANIZATION_SCHEMA_TYPES', 'Organization', ','), country: env.SEO_AREA_SERVED_COUNTRY ?? 'Egypt', knowsAbout: list('SEO_KNOWS_ABOUT', 'Business management|Operations|Customer service', '|'),
      catalogue: env.SEO_OFFER_CATALOG_NAME ?? 'Services', services: list('SEO_SERVICE_CATALOG', 'Consulting|Operations|Support', '|'),
    },
    contact: { telephone: env.SEO_ORGANIZATION_TELEPHONE ?? '', email: env.SEO_ORGANIZATION_EMAIL ?? '', alternateNames: list('SEO_ORGANIZATION_ALTERNATE_NAMES', '', ','), pages: [env.SEO_FACEBOOK_URL, env.SEO_GOOGLE_BUSINESS_URL].filter(Boolean) },
  };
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

  for (const name of ['REDIS_CACHE_HOST', 'REDIS_SESSION_HOST', 'REDIS_CACHE_URL', 'REDIS_SESSION_URL']) {
    if (process.env[name]) throw new Error(`${name} is not supported by NestJS yet: sessions and cache must share one Redis server`);
  }

  const words = (name: string, fallback: string) => process.env[name] || fallback;
  return {
    web: loadWeb(),
    /** Laravel's own folder, for its fonts and pictures. This one lies inside it. */
    laravelPath: process.env.LARAVEL_PATH || resolve(__dirname, '../../../..'),
    /** The most that one file may weigh. */
    uploadKilobytes: number('MAX_UPLOAD_FILE_KB', 61_440),
    /** Where new files of projects go: Laravel's "local" disk, or "public". */
    attachmentsDisk: process.env.PROJECT_ATTACHMENTS_DISK || 'local',
    api: loadApi(),
    site: loadSite(),
    broadcast: loadBroadcast(),
    mail: loadMail(),
    schedule: loadSchedule(),
    pdf: { enabled: flag('EXPORT_CHROMIUM_PDF', true), binary: process.env.EXPORT_CHROMIUM_BINARY ?? '', timeout: number('EXPORT_CHROMIUM_TIMEOUT', 60) },
    /** With it on, Laravel tells browsers to keep no page. */
    debug: flag('APP_DEBUG', false),
    /** Words of the public pages that are not in the page layout. From config/seo.php. */
    seo: {
      titleSuffix: words('SEO_TITLE_SUFFIX', '').trim(), locationKeywords: words('SEO_LOCATION_KEYWORDS', 'branches, services, consulting'), serviceType: words('SEO_DEFAULT_SERVICE_TYPE', 'ProfessionalService'),
      branchTypes: words('SEO_LOCAL_BUSINESS_SCHEMA_TYPES', 'LocalBusiness,Organization').split(',').map((type) => type.trim()).filter(Boolean),
    },
    port: Number(process.env.PORT ?? 3001),
    /** Empty once nothing is left in Laravel. */
    legacyUrl: process.env.LEGACY_URL || null,
    databaseUrl: required('DATABASE_URL'),
    platform: set === 3 ? { ...platform, serverIp: process.env.PLATFORM_SERVER_IP ?? '', prefix: process.env.PLATFORM_TENANT_DB_PREFIX || `${new URL(required('DATABASE_URL')).pathname.slice(1)}_t_` } : null,
    defaultHosts: ['localhost', '127.0.0.1', '[::1]', new URL(process.env.APP_URL || 'http://localhost').hostname, ...list(process.env.PLATFORM_DEFAULT_HOSTS)],
    timezone: process.env.APP_TIMEZONE ?? 'Africa/Cairo',
    superadminEmails: list(process.env.SUPERADMIN_EMAILS ?? 'superadmin@admin.com'),
    tokenMaxAgeMinutes: loadApi().tokenMinutes,
    rateLimit: Number(process.env.API_RATE_LIMIT_PER_MINUTE ?? 480),
  };
}

export type Env = ReturnType<typeof loadEnv>;
export const ENV = Symbol('ENV');
