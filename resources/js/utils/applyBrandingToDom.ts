
function hexToRgb(value: string): string | null {
  const match = value.trim().match(/^#([0-9a-f]{6})$/i)
  if (!match)
    return null
  const hex = match[1]
  return `${Number.parseInt(hex.slice(0, 2), 16)}, ${Number.parseInt(hex.slice(2, 4), 16)}, ${Number.parseInt(hex.slice(4, 6), 16)}`
}

/**
 * Apply tenant brand colors to :root CSS variables and optionally Vuetify theme.
 * Call once at app boot from Inertia initial props.
 */
export function applyBrandingToDom(colors?: Record<string, string> | null): void {
  if (typeof document === 'undefined' || !colors)
    return

  const root = document.documentElement
  const map: Record<string, string> = {
    primary_color: '--brand-primary',
    secondary_color: '--brand-secondary',
    accent_color: '--brand-accent',
    primary_hover: '--brand-primary-hover',
  }

  for (const [key, value] of Object.entries(colors)) {
    if (!value || !/^[a-zA-Z][a-zA-Z0-9_-]*$/.test(key))
      continue
    root.style.setProperty(`--brand-${key.replaceAll('_', '-')}`, value)
  }

  for (const [key, cssVar] of Object.entries(map)) {
    const val = colors[key]
    if (val)
      root.style.setProperty(cssVar, val)
  }

  if (colors.primary_color) {
    root.style.setProperty('--ds-brand-primary', colors.primary_color)
    root.style.setProperty('--ds-primary', colors.primary_color)
    const rgb = hexToRgb(colors.primary_color)
    if (rgb) {
      root.style.setProperty('--brand-primary-rgb', rgb)
      root.style.setProperty('--ds-brand-primary-rgb', rgb)
      root.style.setProperty('--ds-primary-rgb', rgb)
    }
  }
  if (colors.secondary_color) {
    root.style.setProperty('--ds-brand-primary-dark', colors.secondary_color)
    const rgb = hexToRgb(colors.secondary_color)
    if (rgb) {
      root.style.setProperty('--brand-secondary-rgb', rgb)
      root.style.setProperty('--ds-brand-primary-dark-rgb', rgb)
    }
  }
  if (colors.accent_color) {
    root.style.setProperty('--ds-brand-accent', colors.accent_color)
    const rgb = hexToRgb(colors.accent_color)
    if (rgb) {
      root.style.setProperty('--brand-accent-rgb', rgb)
      root.style.setProperty('--ds-brand-accent-rgb', rgb)
    }
  }
}
