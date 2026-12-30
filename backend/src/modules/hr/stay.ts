import { web } from '../../common/context';

/** What is saved or deleted from inside the HR settings screen returns to its tab instead of the record's own page. */
export function stay(path: string): string {
  const { req, origin } = web();
  const from = req.get('referer');
  if (req.method === 'GET' || !from || !URL.canParse(from)) return path;
  const url = new URL(from);
  return url.origin === origin && url.pathname === '/hr/settings' ? from : path;
}
