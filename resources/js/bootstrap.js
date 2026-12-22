// تقليل ضجيج الكونسول: إخفاء رسائل معروفة غير ضارة (Suspense، إضافات المتصفح، runtime.lastError)
import axios from 'axios';
import { XSRF_COOKIE_NAME, readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'

(function () {
  const origLog = console.log
  const origWarn = console.warn
  const origError = console.error
  function stringifyFirst(args) {
    if (args.length === 0)
      return ''
    const a = args[0]
    if (typeof a === 'string')
      return a
    try { return String(a) }
    catch (_) { return '' }
  }
  console.log = function (...args) {
    const msg = stringifyFirst(args)
    if (msg.includes('Browser logger active') || msg.includes('MCP server detected'))
      return
    origLog.apply(console, args)
  }
  console.warn = function (...args) {
    const msg = stringifyFirst(args)
    if (msg.includes('Suspense') && msg.includes('experimental'))
      return
    if (msg.includes('Slow network') && msg.includes('Fallback font'))
      return
    origWarn.apply(console, args)
  }
  function joinArgs(args) {
    try {
      return Array.from(args).map((a) => {
        if (typeof a === 'string')
          return a
        if (a && typeof a === 'object' && typeof a.message === 'string')
          return a.message
        return String(a)
      }).join(' ')
    }
    catch (_) {
      return stringifyFirst(args)
    }
  }
  console.error = function (...args) {
    const msg = joinArgs(args)
    if (msg.includes('Receiving end does not exist') || msg.includes('Unchecked runtime.lastError') || msg.includes('Could not establish connection'))
      return
    if (/google-analytics\.com|googletagmanager\.com|\/mp\/collect|measurement_id=|academia-/i.test(msg) && /blocked|err_blocked|failed|net::|blocked_by_client/i.test(msg))
      return
    origError.apply(console, args)
  }
  window.addEventListener('unhandledrejection', (e) => {
    const msg = (e.reason?.message ?? e.reason ?? '').toString()
    if (msg.includes('Receiving end does not exist') || msg.includes('runtime.lastError') || msg.includes('Could not establish connection')) {
      e.preventDefault()
      e.stopPropagation()
    }
  })
})()
window.axios = axios

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'
// ضروري لإرسال كوكي الجلسة وكوكي CSRF مع كل طلب (تجنب 419)
window.axios.defaults.withCredentials = true
// Axios (ومعه Inertia) يقرأ كوكي CSRF ويرسلها في هيدر X-XSRF-TOKEN تلقائياً
window.axios.defaults.withXSRFToken = true
window.axios.defaults.xsrfCookieName = XSRF_COOKIE_NAME

// إرسال توكن CSRF من الكوكي إن لم يضفّه Axios (بعض الإصدارات)
window.axios.interceptors.request.use((config) => {
  if (typeof window !== 'undefined' && !config.headers['X-XSRF-TOKEN'])
    config.headers['X-XSRF-TOKEN'] = readXsrfTokenFromCookie()

  return config
})

// إعادة محاولة قصيرة عند 429 (حد التطبيق) — يقرأ Retry-After من الخادم
window.axios.interceptors.response.use(
  response => response,
  async (error) => {
    const cfg = error.config || {}
    const status = error.response?.status
    if (status !== 429)
      return Promise.reject(error)

    const n = (cfg.__retry429 || 0) + 1
    if (n > 3)
      return Promise.reject(error)

    cfg.__retry429 = n
    const h = error.response?.headers || {}
    const ra = Number.parseInt(h['retry-after'] || h['Retry-After'] || '2', 10)
    const sec = Number.isFinite(ra) ? ra : 2
    const ms = Math.min(Math.max(sec * 1000, 400), 30000)
    await new Promise(resolve => setTimeout(resolve, ms))
    try {
      cfg.headers = cfg.headers || {}
      if (!cfg.headers['X-XSRF-TOKEN'])
        cfg.headers['X-XSRF-TOKEN'] = readXsrfTokenFromCookie()
    }
    catch (_) {}
    return window.axios.request(cfg)
  },
)
