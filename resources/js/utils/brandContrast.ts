/** WCAG relative luminance of a #rrggbb colour. */
function luminance(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((i) => {
    const v = Number.parseInt(hex.slice(i, i + 2), 16) / 255
    return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function contrast(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return (hi + 0.05) / (lo + 0.05)
}

/** The brand colour, lightened only as far as needed to be visible on the dark theme's cards. */
export function readableOnDark(hex: string, min: number): string {
  if (!/^#[0-9a-f]{6}$/i.test(hex))
    return hex
  let out = hex
  for (let mix = 0; mix <= 1 && contrast(out, '#1E293B') < min; mix += 0.05)
    out = `#${[1, 3, 5].map(i => Math.round(Number.parseInt(hex.slice(i, i + 2), 16) * (1 - mix) + 255 * mix).toString(16).padStart(2, '0')).join('')}`
  return out
}

const mix = (hex: string, to: string, ratio: number) => `#${[1, 3, 5].map(i => Math.round(Number.parseInt(hex.slice(i, i + 2), 16) * ratio + Number.parseInt(to.slice(i, i + 2), 16) * (1 - ratio)).toString(16).padStart(2, '0')).join('')}`

/** ألوان الرسوم بالترتيب من ألوان الشركة، والبديل أسود وذهبي MR. قيم hex لأن ApexCharts لا يقرأ متغيرات CSS. */
export function brandPalette(dark: boolean): string[] {
  const css = (name: string, fallback: string) => {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim()

    return /^#[0-9a-f]{6}$/i.test(value) ? value : fallback
  }
  let ink = css('--brand-panel-color', '#1f1f1f')
  let accent = css('--brand-highlight-color', '#c9a24b')
  if (dark)
    [ink, accent] = [readableOnDark(ink, 7), readableOnDark(accent, 4.5)]
  const surface = dark ? '#1e293b' : '#ffffff'

  return [ink, accent, mix(ink, surface, 0.5), mix(accent, surface, 0.5), '#94a3b8', mix(ink, accent, 0.5)]
}
