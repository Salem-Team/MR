/**
 * One-off: add FormFeedbackSummary + import to Pages/*.vue that use useForm + VForm
 * (single useForm only). Skips files that already include FormFeedbackSummary.
 */
import fs from 'node:fs'
import path from 'node:path'

function walk(dir, acc = []) {
  for (const n of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, n.name)
    if (n.isDirectory()) walk(p, acc)
    else if (n.name.endsWith('.vue')) acc.push(p)
  }
  return acc
}

const pagesDir = path.join(process.cwd(), 'resources/js/Pages')
const files = walk(pagesDir)
let patched = 0
let skipped = 0

for (const file of files) {
  let content = fs.readFileSync(file, 'utf8')
  if (content.includes('FormFeedbackSummary')) {
    skipped++
    continue
  }
  if (!content.includes('useForm') || !content.includes('<VForm')) {
    skipped++
    continue
  }
  const formDecl = [...content.matchAll(/const\s+(\w+)\s*=\s*useForm\s*\(/g)]
  if (formDecl.length !== 1) {
    skipped++
    continue
  }
  const formVar = formDecl[0][1]
  const m = content.match(/<VForm\b[\s\S]*?>/)
  if (!m || m.index === undefined) {
    skipped++
    continue
  }
  const insertAt = m.index + m[0].length
  const lineStart = content.lastIndexOf('\n', m.index) + 1
  const indent = content.slice(lineStart, m.index).match(/^(\s*)/)?.[1] ?? '    '
  const block = `\n${indent}  <FormFeedbackSummary :inertia-form="${formVar}" />\n${indent}`
  content = content.slice(0, insertAt) + block + content.slice(insertAt)

  const importLine = `import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'\n`
  if (!content.includes("FormFeedbackSummary.vue")) {
    const scriptIdx = content.indexOf('<script setup')
    if (scriptIdx === -1) {
      skipped++
      continue
    }
    const afterScript = content.indexOf('>', scriptIdx) + 1
    const nextNl = content.indexOf('\n', afterScript)
    const rest = content.slice(nextNl + 1)
    const inertiaImports = [...rest.matchAll(/^import .+ from '@inertiajs\/vue3'\s*$/gm)]
    let insertImportAt = nextNl + 1
    if (inertiaImports.length) {
      const last = inertiaImports[inertiaImports.length - 1]
      const afterLine = nextNl + 1 + last.index + last[0].length
      insertImportAt = content[afterLine] === '\n' ? afterLine + 1 : afterLine
    }
    content = content.slice(0, insertImportAt) + importLine + content.slice(insertImportAt)
  }

  fs.writeFileSync(file, content, 'utf8')
  patched++
  console.log('patched', path.relative(process.cwd(), file))
}

console.log('done patched', patched, 'skipped', skipped)
