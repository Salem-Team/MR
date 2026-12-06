/**
 * Default brand palette (local-dev / build-time fallback).
 * Runtime colors come from Inertia `branding.colors` via applyBrandingToDom / Vuetify.
 * Keep hex defaults neutral — ROOTK injects tenant colors at deploy.
 */
export const BRAND_COLORS = {
  primary: '#1180ee',
  primaryDarken: '#0B2A6F',
  accent: '#4AA3DF',
  backgroundLight: '#F8FAFC',
  surfaceMuted: '#F1F5F9',
  onBackground: '#111827',
  textMuted: '#6B7280',
} as const

export type BrandColorName = keyof typeof BRAND_COLORS

/** Map TenantBranding.colors → BRAND_COLORS-compatible object */
export function brandColorsFromTenant(colors?: Record<string, string> | null) {
  if (!colors)
    return { ...BRAND_COLORS }

  return {
    primary: colors.primary_color || BRAND_COLORS.primary,
    primaryDarken: colors.secondary_color || BRAND_COLORS.primaryDarken,
    accent: colors.accent_color || BRAND_COLORS.accent,
    backgroundLight: BRAND_COLORS.backgroundLight,
    surfaceMuted: BRAND_COLORS.surfaceMuted,
    onBackground: BRAND_COLORS.onBackground,
    textMuted: BRAND_COLORS.textMuted,
  }
}
