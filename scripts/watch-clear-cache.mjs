#!/usr/bin/env node
/**
 * يراقب مجلدات الكود (app, config, routes, resources, bootstrap, database)
 * ويمسح كاش Laravel فقط عند التعديل.
 *
 * لا نمسح node_modules/.vite هنا: حذفه أثناء تشغيل Vite يجعل المتصفح يطلب deps قديمة
 * فيُرجع Vite 504 Outdated Optimize Dep (صفحة بيضاء حتى تحديث يدوي).
 * لمسح deps: npm run clear-cache:vite ثم أعد تشغيل npm run dev.
 *
 * التشغيل: npm run watch:clear-cache أو ضمن npm run dev:fresh
 */
import { watch } from 'fs'
import { spawn } from 'child_process'
import { resolve, dirname } from 'path'
import { fileURLToPath } from 'url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '..')

const dirs = ['app', 'config', 'routes', 'resources', 'bootstrap', 'database']
let timer = null
const debounceMs = 600

function runClear () {
  console.log('[watch-clear-cache] مسح الكاش...')
  const child = spawn('php', ['artisan', 'optimize:clear'], {
    cwd: root,
    stdio: 'inherit',
    shell: true,
  })
  child.on('close', (code) => {
    if (code === 0) {
      console.log('[watch-clear-cache] تم (Laravel).\n')
    }
  })
}

function scheduleClear () {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => {
    timer = null
    runClear()
  }, debounceMs)
}

console.log('[watch-clear-cache] مراقبة: ' + dirs.join(', '))
console.log('[watch-clear-cache] أي تعديل في الملفات سيمسح كاش Laravel تلقائياً.\n')

for (const dir of dirs) {
  const full = resolve(root, dir)
  try {
    watch(full, { recursive: true }, (event, filename) => {
      if (filename && !filename.includes('node_modules') && !filename.includes('.git')) scheduleClear()
    })
  } catch (e) {
    console.warn('[watch-clear-cache] تحذير: لم أستطع مراقبة', dir, e.message)
  }
}
