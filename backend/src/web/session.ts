import { randomText } from '../laravel/crypt';
import { PhpArray, PhpObject, PhpValue, Plain, serialize, toJs, toPhp, unserialize, UnsupportedPhp } from '../laravel/php';
import type { SessionStore } from '../laravel/stores';

const VALID_ID = /^[A-Za-z0-9]{40}$/;

/** Laravel's session: the same file or key, the same content, so a visitor can move between both sides on every click. */
export class Session {
  private constructor(private readonly store: SessionStore, private currentId: string, private data: PhpArray) {}

  /** Throws UnsupportedPhp when the content cannot be written back unchanged. */
  static async open(store: SessionStore, id: string | null): Promise<Session> {
    // The id becomes a file name, so nothing but letters and digits may pass.
    const valid = id !== null && VALID_ID.test(id) ? id : null;
    const raw = valid ? await store.read(valid) : null;
    const data = raw?.length ? unserialize(raw) : new Map<string, never>();
    if (!(data instanceof Map)) throw new UnsupportedPhp('Session is not an array');
    const session = new Session(store, valid ?? randomText(40), data);
    if (!session.token) session.regenerateToken();
    return session;
  }

  get id() { return this.currentId; }
  get token() { return this.string('_token') ?? ''; }

  /** "a.b" is the key itself when it exists, else b inside a: the rule of Arr::get. */
  raw(path: string): PhpValue | undefined {
    if (this.data.has(path)) return this.data.get(path);
    let value: PhpValue | undefined = this.data;
    for (const part of path.split('.')) value = value instanceof Map ? value.get(part) : undefined;
    return value;
  }
  get = (path: string): Plain => toJs(this.raw(path) ?? null);
  string(path: string) { const value = this.raw(path); return typeof value === 'string' ? value : null; }
  number(path: string) { const value = this.raw(path); return typeof value === 'number' ? value : null; }

  put(path: string, value: Plain) { this.putRaw(path, toPhp(value)); }

  private putRaw(path: string, value: PhpValue) {
    const parts = path.split('.');
    const last = parts.pop()!;
    let target = this.data;
    for (const part of parts) {
      const next = target.get(part);
      if (next instanceof Map) target = next;
      else { const made: PhpArray = new Map(); target.set(part, made); target = made; }
    }
    target.set(last, value);
  }

  forget(path: string) {
    if (this.data.delete(path)) return;
    const parts = path.split('.');
    const last = parts.pop()!;
    let target: PhpValue | undefined = this.data;
    for (const part of parts) target = target instanceof Map ? target.get(part) : undefined;
    if (target instanceof Map) target.delete(last);
  }

  pull(path: string): Plain {
    const value = this.get(path);
    this.forget(path);
    return value;
  }

  /** Kept for the next request only. */
  flash(name: string, value: Plain) { this.flashRaw(name, toPhp(value)); }

  flashErrors(errors: Record<string, string[]>, name = 'default') {
    const bag = new PhpObject('Illuminate\\Support\\MessageBag', new Map<string, PhpValue>([['\0*\0messages', toPhp(errors)], ['\0*\0format', ':message']]));
    this.flashRaw('errors', new PhpObject('Illuminate\\Support\\ViewErrorBag', new Map([['\0*\0bags', new Map([[name, bag]])]])));
  }

  private flashRaw(name: string, value: PhpValue) {
    this.data.set(name, value);
    this.setFlash('new', [...this.flashed('new').filter((n) => n !== name), name]);
    this.setFlash('old', this.flashed('old').filter((n) => n !== name));
  }

  /** The errors Laravel or this server flashed, by bag name. */
  errorBags(): Record<string, Record<string, string[]>> {
    const errors = this.data.get('errors');
    const bags = errors instanceof PhpObject ? errors.props.get('\0*\0bags') : null;
    if (!(bags instanceof Map)) return {};
    return Object.fromEntries([...bags].map(([name, bag]) => {
      const messages = bag instanceof PhpObject ? bag.props.get('\0*\0messages') : null;
      return [String(name), messages instanceof Map ? Object.fromEntries([...messages].map(([k, v]) => [String(k), toJs(v) as string[]])) : {}];
    }));
  }

  private flashed(age: 'old' | 'new') {
    const names = this.raw(`_flash.${age}`);
    return names instanceof Map ? [...names.values()].map(String) : [];
  }
  private setFlash = (age: 'old' | 'new', names: string[]) => this.put(`_flash.${age}`, names);

  /** Gives messages shown on this request one more turn, for an answer the visitor never sees. */
  reflash() {
    this.setFlash('new', [...new Set([...this.flashed('new'), ...this.flashed('old')])]);
    this.setFlash('old', []);
  }

  regenerateToken() { this.put('_token', randomText(40)); }

  /** New id, same content: a stolen or planted id stops working at sign-in. */
  async regenerate() {
    await this.store.destroy(this.currentId);
    this.currentId = randomText(40);
    this.regenerateToken();
  }

  async invalidate() {
    this.data = new Map();
    await this.regenerate();
  }

  async save() {
    for (const name of this.flashed('old')) this.forget(name);
    this.setFlash('old', this.flashed('new'));
    this.setFlash('new', []);
    await this.store.write(this.currentId, serialize(this.data));
  }
}
