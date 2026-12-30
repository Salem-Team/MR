import { systemDateTime } from './dates';

/** JSON as Laravel sends it: ids are numbers, timestamps use the system format. */
export function serialize(value: unknown): unknown {
  if (typeof value === 'bigint') {
    if (value > BigInt(Number.MAX_SAFE_INTEGER)) throw new Error('Id is too large for JSON');
    return Number(value);
  }
  if (value instanceof Date) return systemDateTime(value);
  if (Array.isArray(value)) return value.map(serialize);
  if (value !== null && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, serialize(v)]));
  return value;
}
