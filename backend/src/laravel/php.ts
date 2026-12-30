/** PHP's serialize() format, which Laravel uses for sessions, cached values and encrypted columns. */
export class PhpFloat {
  constructor(readonly raw: string) {}
}
/** Kept as it is, so an object another Laravel page put in the session survives a round trip. */
export class PhpObject {
  constructor(readonly name: string, readonly props: PhpArray) {}
}
export type PhpArray = Map<string | number, PhpValue>;
export type PhpValue = null | boolean | number | string | PhpFloat | PhpObject | PhpArray;

export class UnsupportedPhp extends Error {}

export function unserialize(input: Buffer): PhpValue {
  let at = 0;
  const fail = (): never => { throw new UnsupportedPhp(`Cannot read serialized value at byte ${at}`); };
  const until = (stop: string) => {
    const end = input.indexOf(stop, at);
    if (end < 0) fail();
    const text = input.toString('latin1', at, end);
    at = end + 1;
    return text;
  };
  const expect = (text: string) => {
    if (input.toString('latin1', at, at + text.length) !== text) fail();
    at += text.length;
  };
  const integer = (text: string) => {
    const value = Number(text);
    return /^-?\d+$/.test(text) && Number.isSafeInteger(value) ? value : fail();
  };
  const bytes = () => {
    const length = integer(until(':'));
    expect('"');
    const slice = input.subarray(at, at + length);
    const text = slice.toString('utf8');
    // Binary text would change when written back.
    if (slice.length !== length || !Buffer.from(text, 'utf8').equals(slice)) fail();
    at += length;
    expect('"');
    return text;
  };
  const entries = (): PhpArray => {
    const count = integer(until(':'));
    expect('{');
    const map: PhpArray = new Map();
    for (let i = 0; i < count; i++) {
      const key = read();
      if (typeof key !== 'string' && typeof key !== 'number') return fail();
      map.set(key, read());
    }
    expect('}');
    return map;
  };
  function read(): PhpValue {
    const type = input.toString('latin1', at, at + 2);
    at += 2;
    switch (type) {
      case 'N;': return null;
      case 'b:': return until(';') === '1';
      case 'i:': return integer(until(';'));
      case 'd:': return new PhpFloat(until(';'));
      case 's:': { const text = bytes(); expect(';'); return text; }
      case 'a:': return entries();
      case 'O:': { const name = bytes(); expect(':'); return new PhpObject(name, entries()); }
      // References, enums and custom formats: the caller hands the request to Laravel.
      default: return fail();
    }
  }
  const value = read();
  if (at !== input.length) fail();
  return value;
}

export function serialize(value: PhpValue): string {
  if (value === null) return 'N;';
  if (typeof value === 'boolean') return `b:${value ? 1 : 0};`;
  if (typeof value === 'number') {
    if (!Number.isSafeInteger(value)) throw new UnsupportedPhp('Only whole numbers can be written');
    return `i:${value};`;
  }
  if (typeof value === 'string') return `s:${Buffer.byteLength(value)}:"${value}";`;
  if (value instanceof PhpFloat) return `d:${value.raw};`;
  const body = (map: PhpArray) => `${map.size}:{${[...map].map(([k, v]) => serialize(k) + serialize(v)).join('')}}`;
  if (value instanceof PhpObject) return `O:${Buffer.byteLength(value.name)}:"${value.name}":${body(value.props)}`;
  return `a:${body(value)}`;
}

export type Plain = null | boolean | number | string | Plain[] | { [key: string]: Plain };

/** A PHP array with keys 0..n-1 becomes a list, like json_encode does. Objects are not converted. */
export function toJs(value: PhpValue): Plain {
  if (value instanceof PhpFloat) return Number(value.raw);
  if (value instanceof PhpObject) return null;
  if (!(value instanceof Map)) return value;
  const list = [...value.keys()].every((key, i) => key === i);
  return list ? [...value.values()].map(toJs) : Object.fromEntries([...value].map(([k, v]) => [String(k), toJs(v)]));
}

/** PHP turns a key like "12" into the number 12. */
const key = (name: string) => (/^(0|-?[1-9]\d{0,14})$/.test(name) ? Number(name) : name);

export function toPhp(value: Plain): PhpValue {
  if (Array.isArray(value)) return new Map(value.map((item, i) => [i, toPhp(item)]));
  if (value !== null && typeof value === 'object') return new Map(Object.entries(value).map(([k, v]) => [key(k), toPhp(v)]));
  return value;
}
