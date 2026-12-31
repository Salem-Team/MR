import { createHmac, randomBytes, timingSafeEqual } from 'node:crypto';

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function decode(secret: string): Buffer {
  const bits = [...secret.toUpperCase().replace(/=+$/, '')].map((c) => {
    const value = ALPHABET.indexOf(c);
    if (value < 0) throw new Error('Two factor secret is not base32');
    return value.toString(2).padStart(5, '0');
  }).join('');
  return Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)));
}

export function totp(secret: string, step: number): string {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const hash = createHmac('sha1', decode(secret)).update(counter).digest();
  const offset = hash[19]! & 15;
  return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

/** For the phone's app: 16 letters, as Laravel makes them. */
export const newSecret = () => [...randomBytes(16)].map((byte) => ALPHABET[byte & 31]).join('');

export const currentStep = (now = Date.now()) => Math.floor(now / 30_000);

/** The matching 30-second step, one either side of now is allowed. A code used at `usedAt` or before is refused. */
export function matchTotp(secret: string, code: string, usedAt: number | null, now = currentStep()): number | null {
  if (!/^\d{6}$/.test(code)) return null;
  for (let step = Math.max(now - 1, (usedAt ?? 0) + 1); step <= now + 1; step++) {
    if (timingSafeEqual(Buffer.from(totp(secret, step)), Buffer.from(code))) return step;
  }
  return null;
}
