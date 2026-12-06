/** توحيد ‎error-messages‎ من Inertia/Vuetify إلى قائمة نصوص للعرض تحت الحقل */
export function normalizeFieldErrorMessages(raw: unknown): string[] {
  if (raw === undefined || raw === null || raw === '')
    return []
  if (Array.isArray(raw))
    return raw.filter((x): x is string => typeof x === 'string' && x.trim().length > 0)
  if (typeof raw === 'string' && raw.trim() !== '')
    return [raw.trim()]

  return []
}
