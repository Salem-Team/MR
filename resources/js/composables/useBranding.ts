/**
 * Tenant branding shared via Inertia (`page.props.branding`).
 * Single source for display names, logos, colors — no hardcoded product names.
 */

import { computed, type ComputedRef } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'

export interface TenantBranding {
  displayName: string
  displayNameAr: string
  shortName: string
  logoLightUrl: string
  logoDarkUrl: string
  faviconUrl: string
  colors: Record<string, string>
  websiteTitle: string
  websiteDescription: string
  exportPrefix: string
  mobileAppName: string
  releaseVersion: string
  domain: string | null
}

const NEUTRAL: TenantBranding = {
  displayName: 'Default Company',
  displayNameAr: 'الشركة الافتراضية',
  shortName: 'Company',
  logoLightUrl: '/branding/default-logo.svg',
  logoDarkUrl: '/branding/default-logo.svg',
  faviconUrl: '/branding/default-favicon.svg',
  colors: {
    primary_color: '#1180ee',
    secondary_color: '#0B2A6F',
    accent_color: '#4AA3DF',
    primary_hover: '#0B5FBF',
    theme_color_light: '#1180ee',
    theme_color_dark: '#0B2A6F',
    mobile_splash_color: '#1180ee',
  },
  websiteTitle: 'Default Company',
  websiteDescription: 'Business management platform.',
  exportPrefix: 'EXPORT',
  mobileAppName: 'Default Company',
  releaseVersion: 'v1.6.4',
  domain: null,
}

function coerce(raw: unknown): TenantBranding {
  if (!raw || typeof raw !== 'object')
    return { ...NEUTRAL, colors: { ...NEUTRAL.colors } }

  const o = raw as Record<string, unknown>
  const colors = (o.colors && typeof o.colors === 'object')
    ? { ...NEUTRAL.colors, ...(o.colors as Record<string, string>) }
    : { ...NEUTRAL.colors }

  return {
    displayName: String(o.displayName || NEUTRAL.displayName),
    displayNameAr: String(o.displayNameAr || NEUTRAL.displayNameAr),
    shortName: String(o.shortName || NEUTRAL.shortName),
    logoLightUrl: String(o.logoLightUrl || NEUTRAL.logoLightUrl),
    logoDarkUrl: String(o.logoDarkUrl || NEUTRAL.logoDarkUrl),
    faviconUrl: String(o.faviconUrl || NEUTRAL.faviconUrl),
    colors,
    websiteTitle: String(o.websiteTitle || o.displayName || NEUTRAL.websiteTitle),
    websiteDescription: String(o.websiteDescription || NEUTRAL.websiteDescription),
    exportPrefix: String(o.exportPrefix || NEUTRAL.exportPrefix),
    mobileAppName: String(o.mobileAppName || o.displayName || NEUTRAL.mobileAppName),
    releaseVersion: String(o.releaseVersion || NEUTRAL.releaseVersion),
    domain: o.domain == null || o.domain === '' ? null : String(o.domain),
  }
}

/** Localized display name (Arabic preferred when locale starts with ar). */
export function brandingDisplayName(b: TenantBranding, locale?: string): string {
  const loc = (locale || 'ar').toLowerCase()
  if (loc.startsWith('ar') && b.displayNameAr)
    return b.displayNameAr
  return b.displayName || b.displayNameAr
}

export function useBranding(): {
  branding: ComputedRef<TenantBranding>
  displayName: ComputedRef<string>
  shortName: ComputedRef<string>
  logoUrl: ComputedRef<string>
  primaryColor: ComputedRef<string>
  secondaryColor: ComputedRef<string>
  releaseVersion: ComputedRef<string>
} {
  const page = usePage()
  const theme = useTheme()

  const branding = computed(() => {
    const props = page.props as Record<string, unknown>
    return coerce(props.branding)
  })

  const displayName = computed(() => {
    const props = page.props as Record<string, unknown>
    const locale = typeof props.locale === 'string' ? props.locale : 'ar'
    return brandingDisplayName(branding.value, locale)
  })

  const shortName = computed(() => branding.value.shortName || displayName.value)
  const logoUrl = computed(() => (theme.global.current.value.dark
    ? branding.value.logoDarkUrl
    : branding.value.logoLightUrl) || '/branding/default-logo.svg')
  const primaryColor = computed(() => branding.value.colors.primary_color || '#1180ee')
  const secondaryColor = computed(() => branding.value.colors.secondary_color || '#0B2A6F')
  const releaseVersion = computed(() => branding.value.releaseVersion || 'v1.6.4')

  return { branding, displayName, shortName, logoUrl, primaryColor, secondaryColor, releaseVersion }
}

export { NEUTRAL as NEUTRAL_BRANDING }
