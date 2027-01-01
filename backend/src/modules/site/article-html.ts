/** What an article's text may be made of: App\Support\ArticleHtmlSanitizer. */
const ALLOWED = new Set(['h1', 'h2', 'h3', 'h4', 'p', 'ul', 'ol', 'li', 'a', 'strong', 'b', 'em', 'i', 'br', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span', 'div', 'section']);
const TAG = /<!--[\s\S]*?(?:-->|$)|<[?%][\s\S]*?(?:[?%]>|$)|<(\/?)([^\s>/"'<]*)((?:"[^"]*"|'[^']*'|[^"'>])*)(?:>|$)/g;
const ATTRIBUTE = /([^\s"'<>/=]+)(?:\s*=\s*("[^"]*"|'[^']*'|[^\s"'<>]+))?/g;
/** An address as the browser reads it, with no blanks or entities to hide its kind. */
const runs = (value: string) => /^(javascript|vbscript|data):/i.test(value.replace(/^["']|["']$/g, '').replace(/&(#x?[\da-f]+|[a-z]+);?/gi, (_, code: string) => (/^#x/i.test(code) ? String.fromCodePoint(parseInt(code.slice(2), 16) % 0x110000) : code.startsWith('#') ? String.fromCodePoint(Number(code.slice(1)) % 0x110000 || 0) : code.toLowerCase() === 'colon' ? ':' : '')).replace(/[\x00-\x20]/g, ''));

/** Other tags go and their words stay, as with PHP's strip_tags. Attributes that run a script go too, which Laravel leaves in. */
export const articleHtml = (html: string): string => html.replace(TAG, (tag, closing: string | undefined, name: string | undefined, rest: string | undefined) => {
  if (name === '' && !closing) return tag.length > 1 && /^<\s/.test(tag) ? `<${articleHtml(tag.slice(1))}` : '';
  if (!name || !ALLOWED.has(name.toLowerCase())) return '';
  if (closing) return `</${name}>`;
  const kept = [...(rest ?? '').matchAll(ATTRIBUTE)].filter(([, key, value]) => !/^(on|srcdoc|formaction)/i.test(key!) && !(value && runs(value))).map(([, key, value]) => ` ${key}${value === undefined ? '' : `=${value}`}`);
  return `<${name}${kept.join('')}${/\/\s*$/.test(rest ?? '') ? ' /' : ''}>`;
});
