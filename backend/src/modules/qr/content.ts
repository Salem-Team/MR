import { isEmail } from 'class-validator';
import { truthy } from '../../common/numbers';

type Data = Record<string, unknown>;
/** As PHP writes a value inside a text. */
const words = (value: unknown): string => {
  if (typeof value === 'object' && value !== null) throw new Error('Not a text');
  return typeof value === 'string' || typeof value === 'number' ? String(value) : value === true ? '1' : '';
};
const digits = (value: unknown) => words(value).replace(/[^+\d]/g, '');
const encode = (value: unknown) => encodeURIComponent(words(value)).replace(/[!'()*~]/g, (sign) => `%${sign.charCodeAt(0).toString(16).toUpperCase()}`).replace(/%20/g, '+');
const given = (content: string, ...needed: string[]): Data => {
  const data = JSON.parse(content) as Data | null;
  if (!data || typeof data !== 'object' || needed.some((name) => data[name] === null || data[name] === undefined)) throw new Error('Something is missing');
  return data;
};
/** PHP's FILTER_VALIDATE_URL for web addresses. */
const ADDRESS = /^https?:\/\/([^\s/?#@]+@)?(\[[\da-f:.]+\]|(?=[^:/?#]{1,253}(?:[:/?#]|$))[a-z\d]([a-z\d-]{0,61}[a-z\d])?(\.[a-z\d]([a-z\d-]{0,61}[a-z\d])?)*\.?)(:\d{1,5})?([/?#][\x21-\x7e]*)?$/i;

/** What a phone gets when it scans the code. Fails when the saved words do not fit the type. App\Services\QrCodeGeneratorService. */
export function contentOf(type: string, content: string): string {
  switch (type) {
    case 'url': {
      const url = /^https?:\/\//.test(content) ? content : `https://${content}`;
      if (!ADDRESS.test(url)) throw new Error('Not an address');
      return url;
    }
    case 'phone': {
      const phone = digits(content);
      if (!phone || phone === '0') throw new Error('Not a phone number');
      return `tel:${phone}`;
    }
    case 'wifi': { const data = given(content, 'ssid'); return `WIFI:T:${words(data.security ?? 'WPA')};S:${words(data.ssid)};P:${words(data.password)};H:${truthy(data.hidden)};;`; }
    case 'sms': { const data = given(content, 'phone'); return `sms:${digits(data.phone)}?body=${encode(data.message)}`; }
    case 'whatsapp': { const data = given(content, 'phone'); return `https://wa.me/${digits(data.phone)}?text=${encode(data.message)}`; }
    case 'email': {
      const data = given(content, 'email');
      if (!isEmail(data.email)) throw new Error('Not an e-mail address');
      return `mailto:${words(data.email)}?subject=${encode(data.subject)}&body=${encode(data.body)}`;
    }
    case 'vcard': {
      const data = given(content, 'name');
      const lines = [['ORG', 'organization'], ['TEL', 'phone'], ['EMAIL', 'email'], ['URL', 'url']].filter(([, name]) => truthy(data[name!])).map(([key, name]) => `${key}:${words(data[name!])}`);
      return ['BEGIN:VCARD', 'VERSION:3.0', `FN:${words(data.name)}`, ...lines, 'END:VCARD'].join('\n');
    }
    case 'location': {
      const data = given(content, 'latitude', 'longitude');
      const [latitude, longitude] = [data.latitude, data.longitude].map((value) => parseFloat(words(value)) || 0) as [number, number];
      if (Math.abs(latitude) > 90 || Math.abs(longitude) > 180) throw new Error('Not a place on earth');
      return `https://www.google.com/maps?q=${latitude},${longitude}`;
    }
    default: return content;
  }
}
