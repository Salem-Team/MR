import fs from 'node:fs'
const p = 'resources/js/Pages/Auth/Login.vue'
let s = fs.readFileSync(p, 'utf8')
const i = s.indexOf('<style lang="scss" scoped>')
if (i === -1) {
  console.error('no scoped block')
  process.exit(1)
}
const head = s.slice(0, i)
fs.writeFileSync(p, `${head}\n`)
