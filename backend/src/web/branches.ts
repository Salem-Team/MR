import { createHash } from 'node:crypto';
import type { site_contact_infos as Info } from '@prisma/client';
import { slugOf } from '../modules/roles/job-titles';

export interface Branch { id: number; slug: string; label: string; address: string; locality: string; governorate: string; map_url: string | null; telephone: string | null; latitude: null; longitude: null; search_keywords: string[] }

/** "street - area - governorate": the last two parts. */
export function partsOf(address: string) {
  const last = /(?:–|-)\s*([^–-]+)\s*$/u.exec(address);
  if (!last) return { locality: '', governorate: '' };
  return { locality: /(?:–|-)\s*([^–-]+)\s*$/u.exec(address.slice(0, last.index).trim())?.[1]?.trim() ?? '', governorate: last[1]!.trim() };
}
export const latin = (value: string) => slugOf(value, '-') || `branch-${createHash('md5').update(value).digest('hex').slice(0, 8)}`;

/** The branches as the public pages know them, from the contact details of type "branch" in their order. */
export const branchesOf = (rows: Info[], name: string) => rows.map((row, at): Branch => {
  const address = row.value.trim();
  const parts = partsOf(address);
  const label = row.label?.trim() ?? '';
  return {
    id: Number(row.id), slug: row.slug?.trim() || `${latin(parts.locality || label || `branch-${at + 1}`)}${parts.governorate && `-${latin(parts.governorate)}`}`, label: label || `فرع ${name}`, address,
    locality: row.locality?.trim() || parts.locality, governorate: row.governorate?.trim() || parts.governorate, map_url: row.value_extra?.trim() || null, telephone: row.telephone?.trim() || null, latitude: null, longitude: null, search_keywords: [],
  };
});
