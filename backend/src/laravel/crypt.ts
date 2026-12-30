import { createCipheriv, createDecipheriv, createHmac, randomBytes, randomInt, timingSafeEqual } from 'node:crypto';
import { serialize, unserialize } from './php';

const hmac = (algorithm: string, key: Buffer, text: string) => createHmac(algorithm, key).update(text).digest('hex');
const same = (a: string, b: string) => a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
/** Like Str::random(): letters and digits from a secure source. */
export const randomText = (length: number) => Array.from({ length }, () => ALPHABET[randomInt(ALPHABET.length)]).join('');

/** Laravel's AES-256-CBC encrypter. The first key writes; the others only read values written before a key change. */
export class Crypt {
  constructor(private readonly keys: Buffer[]) {}

  encrypt(text: string): string {
    const iv = randomBytes(16);
    const cipher = createCipheriv('aes-256-cbc', this.keys[0]!, iv);
    const value = Buffer.concat([cipher.update(text, 'utf8'), cipher.final()]).toString('base64');
    const ivText = iv.toString('base64');
    return Buffer.from(JSON.stringify({ iv: ivText, value, mac: hmac('sha256', this.keys[0]!, ivText + value), tag: '' })).toString('base64');
  }

  /** null when the value was not made with one of our keys. */
  decrypt(payload: string): string | null {
    let data: { iv?: unknown; value?: unknown; mac?: unknown };
    try {
      data = JSON.parse(Buffer.from(payload, 'base64').toString('utf8')) as typeof data;
    } catch {
      return null;
    }
    const { iv, value, mac } = data ?? {};
    if (typeof iv !== 'string' || typeof value !== 'string' || typeof mac !== 'string') return null;
    const key = this.keys.find((k) => same(hmac('sha256', k, iv + value), mac));
    if (!key || Buffer.from(iv, 'base64').length !== 16) return null;
    const decipher = createDecipheriv('aes-256-cbc', key, Buffer.from(iv, 'base64'));
    return Buffer.concat([decipher.update(Buffer.from(value, 'base64')), decipher.final()]).toString('utf8');
  }

  /** The name is part of a cookie's value, so one cookie cannot be passed off as another. */
  encryptCookie = (name: string, value: string) => this.encrypt(`${hmac('sha1', this.keys[0]!, `${name}v2`)}|${value}`);

  decryptCookie(name: string, payload: string): string | null {
    const text = this.decrypt(payload);
    if (text === null) return null;
    return this.keys.some((key) => same(text.slice(0, 41), `${hmac('sha1', key, `${name}v2`)}|`)) ? text.slice(41) : null;
  }

  /** For encrypted columns, which hold a serialized value. */
  decryptValue(payload: string) {
    const text = this.decrypt(payload);
    return text === null ? null : unserialize(Buffer.from(text));
  }
  encryptValue = (value: string) => this.encrypt(serialize(value));
}
