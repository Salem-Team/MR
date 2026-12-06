import fs from 'node:fs'
const p = 'resources/js/Pages/Auth/Login.vue'
const s = fs.readFileSync(p, 'utf8')
const i = s.indexOf('<style lang="scss" scoped>')
const j = s.lastIndexOf('</style>')
if (i === -1 || j === -1) process.exit(1)
const inner = s.slice(i + '<style lang="scss" scoped>'.length, j).replace(/^\r?\n/, '')
fs.writeFileSync('resources/js/Pages/Auth/auth-login-shell.scss', inner)
console.log('wrote auth-login-shell.scss', inner.length)
