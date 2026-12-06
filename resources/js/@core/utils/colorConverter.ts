/**
 * Convert Hex / rgb() / "r,g,b" to "r,g,b" triplet for use inside rgba(...).
 * Never returns null — ApexCharts crashes if a color string is invalid (e.g. "rgba(null,0.6)").
 */
const DEFAULT_RGB_TRIPLET = '148,163,184' // slate-400

export function hexToRgb(input: string | null | undefined): string {
  if (input == null)
    return DEFAULT_RGB_TRIPLET
  const hex = String(input).trim()
  if (hex === '')
    return DEFAULT_RGB_TRIPLET

  // Already "r, g, b" or "r,g,b"
  if (/^\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}$/.test(hex))
    return hex.replace(/\s/g, '')

  // rgb(...) / rgba(...)
  const rgbParen = hex.match(/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i)
  if (rgbParen)
    return `${rgbParen[1]},${rgbParen[2]},${rgbParen[3]}`

  // CSS variables — cannot resolve synchronously in JS; safe fallback for chart libs
  if (/var\(/.test(hex) || /^rgb\s*\(\s*var/i.test(hex))
    return DEFAULT_RGB_TRIPLET

  // Hex path (expand shorthand e.g. "03F" → "0033FF")
  let h = hex
  const shorthandRegex = /^#?([a-f\d])([a-f\d])([a-f\d])$/i
  h = h.replace(shorthandRegex, (_m: string, r: string, g: string, b: string) => r + r + g + g + b + b)

  const result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(h)
  if (result)
    return `${Number.parseInt(result[1], 16)},${Number.parseInt(result[2], 16)},${Number.parseInt(result[3], 16)}`

  return DEFAULT_RGB_TRIPLET
}

/**
 * RGBA color to Hex color with / without opacity
 */
export function rgbaToHex(rgba: string, forceRemoveAlpha = false) {
  return (
    `#${
      rgba
        .replace(/^rgba?\(|\s+|\)$/g, '') // Get's rgba / rgb string values
        .split(',') // splits them at ","
        .filter((string, index) => !forceRemoveAlpha || index !== 3)
        .map(string => Number.parseFloat(string)) // Converts them to numbers
        .map((number, index) => (index === 3 ? Math.round(number * 255) : number)) // Converts alpha to 255 number
        .map(number => number.toString(16)) // Converts numbers to hex
        .map(string => (string.length === 1 ? `0${string}` : string)) // Adds 0 when length of one number is 1
        .join('')}`
  )
}
