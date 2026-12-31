import { escape } from '../web/shell';

/** Text that is already safe to put in a page. */
export class Html { constructor(readonly text: string) {} toString() { return this.text; } }
export const raw = (text: string) => new Html(text);

/** html`<b>${name}</b>`: whatever comes from the data is escaped, lists are joined, and anything else leaves nothing. */
export function html(parts: TemplateStringsArray, ...values: unknown[]): Html {
  const show = (value: unknown): string => {
    if (value instanceof Html) return value.text;
    if (Array.isArray(value)) return value.map(show).join('');
    return typeof value === 'string' || typeof value === 'number' || typeof value === 'bigint' ? escape(String(value)) : '';
  };
  return new Html(parts.reduce((text, part, i) => text + show(values[i - 1]) + part));
}
