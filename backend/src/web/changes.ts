import routes from './routes.json';

const plain = (path: string) => `/${path.replace(/^\//, '').replace(/\{[^}]+\}|[:*]\w+/g, ':')}`;
const NAMES = new Map(Object.entries(routes as Record<string, { uri: string; methods: string[] }>).flatMap(([name, { uri, methods }]) => methods.map((method): [string, string] => [`${method} ${plain(uri)}`, name])));
/** These write rows of their own that say more. The same list as Laravel's config/audit.php and LogSystemHttpActivityMiddleware. */
const OWN_ROWS = /^(login|logout|two-factor\.login\.store|(roles|permissions|user-access)\..*)$/;
const OWN_PATHS = /^\/(login$|broadcasting\/auth|finance\/(journal-entries|fiscal-periods))/;

/** What the system log says of a change asked for through the website, or null when it is not to be logged. `pattern` is the address as its controller names it. */
export function changeAsked(method: string, path: string, pattern: string): { route: string | null; description: string } | null {
  if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) return null;
  const route = NAMES.get(`${method} ${plain(pattern)}`) ?? null;
  if (OWN_PATHS.test(path) || (route && OWN_ROWS.test(route)) || (method !== 'POST' && /^\/finance\/chart-of-accounts\/./.test(path))) return null;
  return { route, description: `طلب ويب: ${route ? `${route} (${method})` : `${method} ${path}`}` };
}
