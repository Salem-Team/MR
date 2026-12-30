import { randomInt } from 'node:crypto';

/** Like Str::lower(Str::random()): small letters and digits. */
export const randomKey = (length: number) => Array.from({ length }, () => randomInt(36).toString(36)).join('');
