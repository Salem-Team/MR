#!/usr/bin/env node
/**
 * Theme color audit — يكتشف ألوان hex صريحة في Vue/SCSS/CSS (مرشّح للمراجعة التدريجية).
 * لا يفشل الـ CI افتراضياً؛ يعرض ملخصاً.
 *
 * تشغيل: npm run audit:theme
 */
import { readdir, readFile } from 'fs/promises'
import { join, extname } from 'path'

const ROOT = join(process.cwd(), 'resources')
const EXT = new Set(['.vue', '.scss', '.css', '.sass'])
const HEX = /#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/g
const IGNORE_DIRS = new Set(['node_modules', 'dist', 'build', '.git'])

/** أسطر تُستثنى (عناوين URL، تعليقات توضيحية قصيرة) */
function shouldSkipLine(line) {
  const t = line.trim()
  if (t.startsWith('//') || t.startsWith('*') || t.startsWith('/*')) return true
  if (/https?:\/\//.test(line)) return true
  if (/data:image/.test(line)) return true
  return false
}

async function walk(dir, files = []) {
  let entries
  try {
    entries = await readdir(dir, { withFileTypes: true })
  } catch {
    return files
  }
  for (const e of entries) {
    const p = join(dir, e.name)
    if (e.isDirectory()) {
      if (IGNORE_DIRS.has(e.name)) continue
      await walk(p, files)
    } else if (EXT.has(extname(e.name))) {
      files.push(p)
    }
  }
  return files
}

async function main() {
  const files = await walk(ROOT)
  let totalMatches = 0
  const byFile = []

  for (const file of files) {
    const raw = await readFile(file, 'utf8')
    const lines = raw.split(/\r?\n/)
    let count = 0
    for (let i = 0; i < lines.length; i++) {
      const line = lines[i]
      if (shouldSkipLine(line)) continue
      const m = line.match(HEX)
      if (m) count += m.length
    }
    if (count > 0) {
      totalMatches += count
      byFile.push({ file: file.replace(process.cwd() + '\\', '').replace(process.cwd() + '/', ''), count })
    }
  }

  byFile.sort((a, b) => b.count - a.count)

  console.log('\n=== Theme color audit (hex literals in resources/) ===\n')
  console.log(`Files scanned: ${files.length}`)
  console.log(`Total #hex matches (non-comment heuristic): ${totalMatches}\n`)
  console.log('Top 25 files by match count:')
  for (const row of byFile.slice(0, 25)) {
    console.log(`  ${row.count.toString().padStart(5)}  ${row.file}`)
  }
  if (byFile.length > 25) console.log(`  ... and ${byFile.length - 25} more files with matches`)
  console.log('\nRecommendation: prefer var(--app-*), rgb(var(--v-theme-*)), or --ds-* tokens in new code.')
  console.log('Exit 0 (informational).\n')
}

main().catch((e) => {
  console.error(e)
  process.exit(1)
})
