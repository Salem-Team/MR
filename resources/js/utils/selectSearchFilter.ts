/**
 * تطبيع نص البحث — عربي/إنجليزي مع تجاهل التشكيل وتوحيد أشكال الحروف الشائعة.
 */
export function normalizeSearchText(text: string): string {
  return String(text ?? '')
    .toLowerCase()
    .trim()
    .normalize('NFKD')
    .replace(/[\u064B-\u065F\u0670]/g, '')
    .replace(/[إأآٱ]/g, 'ا')
    .replace(/ى/g, 'ي')
    .replace(/ة/g, 'ه')
    .replace(/ؤ/g, 'و')
    .replace(/ئ/g, 'ي')
    .replace(/\s+/g, ' ')
}

function appendSearchPart(parts: string[], value: unknown) {
  if (value == null || value === '')
    return

  if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean')
    parts.push(String(value))
}

/**
 * يجمع كل النصوص القابلة للبحث من عنصر القائمة (title / subtitle / value / حقول شائعة).
 */
export function getSelectItemSearchableText(
  item: { raw?: Record<string, unknown> } | Record<string, unknown> | undefined,
  itemTitleKey = 'title',
): string {
  const raw = ((item as { raw?: Record<string, unknown> })?.raw ?? item) as Record<string, unknown> | string | number | undefined
  if (raw == null)
    return ''

  if (typeof raw === 'string' || typeof raw === 'number')
    return normalizeSearchText(String(raw))

  const parts: string[] = []

  for (const key of [
    itemTitleKey,
    'title',
    'name',
    'label',
    'text',
    'subtitle',
    'description',
    'code',
    'abbr',
    'value',
  ]) {
    appendSearchPart(parts, raw[key])
  }

  return normalizeSearchText(parts.join(' '))
}

/**
 * فلتر بحث موحّد لـ VAutocomplete / VCombobox — يدعم عدة كلمات (كلها يجب أن تطابق).
 */
export function selectItemFilter(
  _itemTitle: string,
  queryText: string,
  item?: { raw?: Record<string, unknown> },
): boolean {
  const query = normalizeSearchText(queryText)
  if (!query)
    return true

  const haystack = getSelectItemSearchableText(item)
  if (!haystack)
    return false

  const tokens = query.split(/\s+/).filter(Boolean)

  return tokens.every(token => haystack.includes(token))
}
