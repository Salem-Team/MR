/**
 * ApexCharts parses colors internally; invalid strings (e.g. rgba(null,...), unresolved var())
 * throw TypeError: Cannot read properties of null (reading '1') in bundled Color().
 * Deep-sanitize options so every color-like value becomes a safe #hex (or preserved transparent/gradient).
 */
import { hexToRgb } from './colorConverter'

const FALLBACK_HEX = '#94A3B8'

function tripletToHex(triplet: string): string {
  const parts = triplet.split(',').map(s => Number.parseInt(s.trim(), 10))
  if (parts.length !== 3 || parts.some(n => Number.isNaN(n)))
    return FALLBACK_HEX
  return `#${parts.map(n => Math.min(255, Math.max(0, n)).toString(16).padStart(2, '0')).join('')}`
}

function looksLikeCssColor(s: string): boolean {
  const t = s.trim()
  if (!t)
    return false
  if (/^transparent$/i.test(t) || /^none$/i.test(t) || /^currentcolor$/i.test(t))
    return true
  if (/gradient/i.test(t) || /^url\(/i.test(t))
    return true
  if (/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(t))
    return true
  if (/^rgba?\(/i.test(t))
    return true
  if (/^hsla?\(/i.test(t))
    return true
  if (/var\(/i.test(t))
    return true
  if (/^rgb\s*\(\s*var/i.test(t))
    return true
  if (/^\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}$/.test(t))
    return true
  return false
}

function isColorsArrayKey(k: string): boolean {
  const l = k.toLowerCase()
  return (
    l === 'colors'
    || l === 'strokecolors'
    || l === 'backgroundbarcolors'
    || l === 'fillcolors'
    || l === 'forecolors'
  )
}

function isColorishKey(k: string): boolean {
  const l = k.toLowerCase()
  if (l === 'color' || l === 'colors' || l === 'background' || l.endsWith('background'))
    return true
  if (l.endsWith('color') || l.endsWith('colors'))
    return true
  return false
}

/** Normalize any color-like input to a string ApexCharts can parse (#rrggbb or kept transparent/gradient). */
export function apexSafeCssColor(input: unknown): string {
  if (input == null)
    return FALLBACK_HEX
  const s = String(input).trim()
  if (!s)
    return FALLBACK_HEX
  const lower = s.toLowerCase()
  if (lower === 'transparent' || lower === 'none' || lower === 'currentcolor')
    return s
  if (/gradient/i.test(s) || /^url\(/i.test(s))
    return s
  if (/rgba?\(\s*null|rgba?\(\s*undefined/i.test(s))
    return FALLBACK_HEX
  if (/^rgba?\(/i.test(s) && /null|undefined/i.test(s))
    return FALLBACK_HEX

  const triplet = hexToRgb(s)
  return tripletToHex(triplet)
}

export function deepCloneForApexCharts<T>(obj: T, seen = new WeakMap<object, unknown>()): T {
  if (obj === null || typeof obj !== 'object')
    return obj
  if (typeof obj === 'function')
    return obj
  if (seen.has(obj as object))
    return seen.get(obj as object) as T
  if (Array.isArray(obj)) {
    const copy: unknown[] = []
    seen.set(obj as object, copy)
    for (let i = 0; i < obj.length; i++)
      copy[i] = deepCloneForApexCharts(obj[i], seen)
    return copy as T
  }
  const copy: Record<string, unknown> = {}
  seen.set(obj as object, copy)
  for (const k of Object.keys(obj as object))
    copy[k] = deepCloneForApexCharts((obj as Record<string, unknown>)[k], seen)
  return copy as T
}

function walk(node: unknown, arrayParentKey?: string): void {
  if (node === null || typeof node !== 'object')
    return
  if (Array.isArray(node)) {
    const colorArray = arrayParentKey != null && isColorsArrayKey(arrayParentKey)
    for (let i = 0; i < node.length; i++) {
      const v = node[i]
      if (v === null || v === undefined) {
        if (colorArray)
          node[i] = FALLBACK_HEX
      }
      else if (typeof v === 'string') {
        if (colorArray || looksLikeCssColor(v))
          node[i] = apexSafeCssColor(v)
      }
      else {
        walk(v)
      }
    }
    return
  }
  const o = node as Record<string, unknown>
  for (const k of Object.keys(o)) {
    const v = o[k]
    if (v === null || v === undefined) {
      if (isColorishKey(k))
        o[k] = FALLBACK_HEX
    }
    else if (typeof v === 'string') {
      if (looksLikeCssColor(v) || isColorishKey(k))
        o[k] = apexSafeCssColor(v)
    }
    else if (typeof v === 'object') {
      if (Array.isArray(v))
        walk(v, k)
      else
        walk(v)
    }
  }
}

/** Clone and fix color fields so ApexCharts never receives null/invalid CSS colors. */
export function deepSanitizeApexChartOptions<T>(opts: T): T {
  if (opts == null || typeof opts !== 'object')
    return opts
  const clone = deepCloneForApexCharts(opts)
  walk(clone)
  return clone
}
