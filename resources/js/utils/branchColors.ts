/**
 * لوحة ألوان ثابتة للفروع — اللون يُشتق من معرّف الفرع فيبقى ثابتاً
 * لنفس الفرع في كل الصفحات والجلسات. لكل لون درجتان (لايت/دارك) للقراءة المثالية.
 */
export const BRANCH_PALETTE = [
  { light: '#6D28D9', dark: '#C4B5FD' }, // بنفسجي
  { light: '#0E7490', dark: '#67E8F9' }, // سماوي
  { light: '#B45309', dark: '#FCD34D' }, // كهرماني
  { light: '#047857', dark: '#6EE7B7' }, // زمردي
  { light: '#BE185D', dark: '#F9A8D4' }, // وردي
  { light: '#4338CA', dark: '#A5B4FC' }, // نيلي
  { light: '#B91C1C', dark: '#FCA5A5' }, // أحمر
  { light: '#0F766E', dark: '#5EEAD4' }, // تركوازي
] as const

export function branchColorVars(branchId?: number | null): Record<string, string> {
  if (!branchId)
    return {}
  const c = BRANCH_PALETTE[branchId % BRANCH_PALETTE.length]
  return { '--branch-light': c.light, '--branch-dark': c.dark }
}
