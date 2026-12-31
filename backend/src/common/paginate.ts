import type { Request } from 'express';

const encode = (value: string) => encodeURIComponent(value).replace(/[!'()*]/g, (c) => `%${c.charCodeAt(0).toString(16).toUpperCase()}`);

/** `name` is the word for the page in the address, for screens with two lists. */
export function pageOf(req: Request, name = 'page'): number {
  const { [name]: page } = req.query;
  return typeof page === 'string' && /^[1-9]\d{0,8}$/.test(page) ? Number(page) : 1;
}

const DEFAULT_MAX = 100;
/** Zero or less means "as many as allowed", as Laravel's Pagination helper does. */
export function perPageOf(req: Request, fallback = 15): number {
  const { per_page: raw } = req.query;
  const value = typeof raw === 'string' && raw.trim() !== '' ? Math.trunc(Number(raw)) : NaN;
  if (Number.isNaN(value)) return fallback;
  return value <= 0 ? DEFAULT_MAX : Math.min(value, DEFAULT_MAX);
}

/** The filters present in the address, for the screen to show again. A blank one is null and filters nothing. */
export function filtersOf<T extends string>(req: Request, names: T[]): Partial<Record<T, string | null>> {
  const sent = names.filter((name) => name in req.query);
  return Object.fromEntries(sent.map((name) => { const value = req.query[name]; return [name, (typeof value === 'string' && value.trim()) || null]; })) as Partial<Record<T, string | null>>;
}

const range = (from: number, to: number) => Array.from({ length: to - from + 1 }, (_, i) => from + i);

/** Page numbers Laravel shows: all up to 13 pages, otherwise both ends and three on each side. */
export function pageWindow(current: number, last: number): (number | '...')[] {
  if (last < 14) return range(1, last);
  if (current <= 7) return [...range(1, 10), '...', last - 1, last];
  if (current > last - 7) return [1, 2, '...', ...range(last - 9, last)];
  return [1, 2, '...', ...range(current - 3, current + 3), '...', last - 1, last];
}

/** Same body as Laravel's LengthAwarePaginator with withQueryString(). */
export function paginate(req: Request, data: unknown[], total: number, perPage: number, name = 'page') {
  const current = pageOf(req, name);
  const last = Math.max(1, Math.ceil(total / perPage));
  const path = `${req.protocol}://${req.get('host')}${req.path}`;
  const kept = Object.entries(req.query).filter(([key, value]) => key !== name && typeof value === 'string' && value !== '').map(([key, value]) => `${encode(key)}=${encode(value as string)}`);
  const url = (page: number) => `${path}?${[...kept, `${name}=${page}`].join('&')}`;
  const previous = current > 1 ? current - 1 : null;
  const next = current < last ? current + 1 : null;
  const from = data.length ? (current - 1) * perPage + 1 : null;

  return {
    current_page: current,
    data,
    first_page_url: url(1),
    from,
    last_page: last,
    last_page_url: url(last),
    links: [
      { url: previous && url(previous), label: 'pagination.previous', page: previous, active: false },
      ...pageWindow(current, last).map((page) => (page === '...' ? { url: null, label: '...', active: false } : { url: url(page), label: String(page), page, active: page === current })),
      { url: next && url(next), label: 'pagination.next', page: next, active: false },
    ],
    next_page_url: next && url(next),
    path,
    per_page: perPage,
    prev_page_url: previous && url(previous),
    to: from && from + data.length - 1,
    total,
  };
}

/** The same page as Laravel's resource collections shape it. */
export function collected(page: ReturnType<typeof paginate>) {
  const { data, first_page_url: first, last_page_url: last, prev_page_url: prev, next_page_url: next, ...meta } = page;
  return { data, links: { first, last, prev, next }, meta };
}
