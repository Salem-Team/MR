import './polyfills.js'
import './fonts-bundled'

// تكوين Axios أولاً (Inertia يستخدمه) — إرسال CSRF وتجنب 419
import './bootstrap.js'

// تخطيطات في الحزمة الرئيسية: تجنّب import() الديناميكي (طلب منفصل قد يفشل: 404، كاش قديم، CSP)

import { computed, createApp, h, reactive, ref } from 'vue'
import { createInertiaApp, router as inertiaRouter, router } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { ZiggyVue } from 'ziggy-js'

// Import plugins manually to avoid the forEach error
import { createPinia } from 'pinia'

// Before vuetify (it imports vue-i18n): bridge compiler so non-string message formats never hit compileToFunction-only.
import './plugins/i18n/intlify-message-compiler'
import { routeLocationKey, routerKey } from 'vue-router'
import vuetifyPlugin from './plugins/vuetify/index'

import layoutsPlugin from './plugins/layouts'

// الخطوط تُحمّل من Bunny CDN في app.blade.php (بدون Google/webfontloader)
import i18nPlugin, { getI18n } from './plugins/i18n/index'
import caslPlugin from './plugins/casl/index'
import iconifyPlugin from './plugins/iconify/index'
import permissionPlugin from './plugins/permission'
import { useErrorStore } from './stores/errorStore'
import { usePermissionStore } from './stores/permissionStore'

// Create a mock router for components that expect one
import { useDialogStore } from './stores/dialogStore'
import DefaultLayout from './layouts/layouts/default.vue'
import BlankLayout from './layouts/layouts/blank.vue'
import { formatSystemDate, formatSystemDateTime } from './utils/date'
import { safeRouterOn } from '@/utils/inertiaRouterSafe'
import { ROUTE_NAME_TO_PATH, resolveRouteToPath } from '@/routes/app-paths'
import { applyBrandingToDom } from '@/utils/applyBrandingToDom'
import { readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'

import '@core/scss/template/index.scss'
import '@styles/styles.scss'
import mobileCards from './directives/mobileCards'

// definePage is used by page components for meta; unplugin-vue-router may not inject it when using Inertia
if (typeof globalThis.definePage === 'undefined')
  globalThis.definePage = () => {};

// Global system date/time normalization:
// - Date: YYYY/M/D
// - DateTime: YYYY/M/D hh:mm ص/م
// This keeps legacy direct `toLocale*` usages consistent system-wide.
// Vuetify and native `<input type="date">` use `toLocaleDateString(locale, options)` with two
// arguments — must delegate to the native implementation so the control value stays `yyyy-MM-dd`.
/* eslint-disable no-extend-native -- app-wide date display normalization for ar-EG */
(() => {
  const nativeToLocaleDateString = Date.prototype.toLocaleDateString
  const nativeToLocaleString = Date.prototype.toLocaleString

  Date.prototype.toLocaleDateString = function (locales, options) {
    if (arguments.length >= 2)
      return nativeToLocaleDateString.call(this, locales, options)

    try {
      if (!locales || locales === 'ar-EG' || (Array.isArray(locales) && locales.includes('ar-EG')))
        return formatSystemDate(this)
    }
    catch (_) {}
    return nativeToLocaleDateString.call(this, locales, options)
  }

  Date.prototype.toLocaleString = function (locales, options) {
    if (arguments.length >= 2)
      return nativeToLocaleString.call(this, locales, options)

    try {
      if (!locales || locales === 'ar-EG' || (Array.isArray(locales) && locales.includes('ar-EG')))
        return formatSystemDateTime(this)
    }
    catch (_) {}
    return nativeToLocaleString.call(this, locales, options)
  }
})()
/* eslint-enable no-extend-native */

/** Chrome DevTools / extensions: not an app bug; must not replace the whole page or spam reports */
function isBenignDeferredDomOrDevToolsMessage(msg) {
  if (msg == null || msg === '')
    return false
  const m = String(msg).toLowerCase()
  return m.includes('deferred dom node') || m.includes('could not be resolved to a valid node')
}

/**
 * ضوضاء معروفة لا يجب إرسالها لسجل الأخطاء المركزي (Observability):
 * إشارات داخلية متوقعة (طابور الأوفلاين)، مهلات شبكة، تحذيرات متصفح حميدة، أو رسائل بلا معنى.
 */
function isReporterNoise(msg, stack = '') {
  const m = String(msg ?? '').toLowerCase().trim()
  const s = String(stack ?? '').toLowerCase()
  if (!m || m === 'undefined' || m === 'null' || m === '[object object]' || m === 'unhandledrejection: undefined')
    return true
  return (
    m.includes('offline_queued')
    || s.includes('offline_queued')
    || m.includes('timeout exceeded')
    || /timeout of \d+ms/.test(m)
    || m.includes('resizeobserver')
    || m.includes('script error')
    || m.includes('loading chunk')
    || m.includes('dynamically imported module')
    || m.includes('importing a module script failed')
  )
}

const isDevFrontend = Boolean(import.meta.env?.DEV)

/**
 * بعد نجاح تركيب التطبيق: شاشة الاعتذار الكاملة ممنوعة نهائياً —
 * أي خطأ لاحق يُسجَّل ويُعرَض Toast فقط (معالج Vue/المتجر)، فلا نفقد عمل المستخدم وصفحته.
 */
let appHasMounted = false

/** فشل HTTP (axios/fetch) — تتعامل معه طبقات الطلبات والنماذج؛ لا يبرر استبدال الصفحة إطلاقاً */
function isHttpFailureRejection(reason, msg) {
  if (reason && (reason.isAxiosError === true || reason.name === 'AxiosError' || reason.response != null))
    return true
  return /request failed with status code|http error|status code 4\d\d|status code 5\d\d/i.test(String(msg || ''))
}

function escapeHtml(s) {
  return String(s ?? '').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

/** Build جديد حذف الـ chunks القديمة (أكثر سبب موثّق لشاشة الاعتذار): إعادة تحميل واحدة تجلب manifest حديث */
function isStaleChunkFailureMessage(msg) {
  return /failed to fetch dynamically imported module|error loading dynamically imported module|loading chunk \d+ failed|importing a module script failed|loading css chunk/i.test(String(msg || ''))
}

function tryRecoverStaleChunk(msg) {
  if (!isStaleChunkFailureMessage(msg))
    return false
  try {
    if (!sessionStorage.getItem('__crmChunkReload')) {
      sessionStorage.setItem('__crmChunkReload', '1')
      window.location.reload()
      return true
    }
    sessionStorage.removeItem('__crmChunkReload')
  }
  catch (_) {}
  return false
}

function renderCustomerFacingFrontendError(options = {}) {
  const {
    title = 'نعتذر، حدث خلل تقني مؤقت',
    subtitle = 'فريقنا يعمل الآن على إصلاح المشكلة. برجاء المحاولة مرة أخرى بعد قليل.',
    context = '',
    details = '',
  } = options

  const debugHtml = isDevFrontend
    ? `<details style="margin-top:16px;text-align:right;background:#0f172a;color:#e2e8f0;border-radius:12px;padding:12px;">
        <summary style="cursor:pointer;font-weight:700;">تفاصيل تقنية (وضع التطوير)</summary>
        <pre style="white-space:pre-wrap;word-break:break-word;margin-top:12px;font-size:12px;line-height:1.6;">${escapeHtml(context)}\n${escapeHtml(details)}</pre>
      </details>`
    : ''

  document.body.innerHTML = `
    <div dir="rtl" style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:radial-gradient(circle at top right, rgba(28,117,188,.08), transparent 42%), #f8fafc;font-family:'Cairo',system-ui,-apple-system,Segoe UI,Arial,sans-serif;">
      <div style="width:100%;max-width:760px;background:#fff;border:1px solid #e5e7eb;border-radius:20px;box-shadow:0 20px 50px rgba(15,23,42,.08);overflow:hidden;">
        <div style="padding:28px;background:linear-gradient(135deg,var(--brand-primary,#1180ee),var(--brand-accent,#4AA3DF));color:#fff;">
          <div style="display:flex;align-items:center;gap:12px;">
            <div style="width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;font-size:22px;">!</div>
            <div>
              <h1 style="margin:0;font-size:24px;line-height:1.4;font-weight:800;">${escapeHtml(title)}</h1>
              <p style="margin:6px 0 0;opacity:.95;font-size:14px;">الخدمة لم تتوقف بالكامل، ونحاول استعادة الصفحة بأسرع وقت.</p>
            </div>
          </div>
        </div>
        <div style="padding:26px;">
          <p style="margin:0 0 20px;color:#334155;font-size:16px;line-height:1.9;">${escapeHtml(subtitle)}</p>
          <div style="display:flex;flex-wrap:wrap;gap:10px;">
            <button id="crm-apology-reload" type="button" style="border:0;border-radius:12px;background:var(--brand-primary,#1180ee);color:#fff;padding:11px 16px;font-size:14px;font-weight:700;cursor:pointer;">إعادة المحاولة</button>
            <button id="crm-apology-home" type="button" style="border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#0f172a;padding:11px 16px;font-size:14px;font-weight:700;cursor:pointer;">الصفحة الرئيسية</button>
            <button id="crm-apology-login" type="button" style="border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#0f172a;padding:11px 16px;font-size:14px;font-weight:700;cursor:pointer;">تسجيل الدخول</button>
          </div>
          ${debugHtml}
        </div>
      </div>
    </div>
  `

  // CSP يمنع inline onclick (script-src بدون unsafe-inline) — الربط برمجياً حتى تعمل الأزرار
  try {
    document.getElementById('crm-apology-reload')?.addEventListener('click', () => window.location.reload())
    document.getElementById('crm-apology-home')?.addEventListener('click', () => { window.location.href = '/' })
    document.getElementById('crm-apology-login')?.addEventListener('click', () => { window.location.href = '/login' })
  }
  catch (_) {}
}

// Catch uncaught errors so we see the real error instead of white screen (e.g. module resolution, Ziggy, etc.)
// بعد التركيب الناجح: سجل فقط — استبدال الصفحة يفقد عمل المستخدم لخطأ غالباً غير قاتل.
window.addEventListener('error', (e) => {
  if (isBenignDeferredDomOrDevToolsMessage(e.message))
    return
  if (e.message && !e.message.includes('ResizeObserver') && !e.message.includes('Script error')) {
    if (appHasMounted) {
      if (isDevFrontend)
        console.error('[window.error after mount]', e.message, e.error)
      return
    }
    if (tryRecoverStaleChunk(e.message))
      return
    renderCustomerFacingFrontendError({
      context: 'window.error',
      details: `${e.message || ''}\n${e.filename || ''}:${e.lineno ?? ''}\n${e.error?.stack || ''}`,
    })
  }
})
window.addEventListener('unhandledrejection', (e) => {
  const msg = (e.reason?.message || e.reason || '').toString()
  if (isBenignDeferredDomOrDevToolsMessage(msg)) {
    try {
      e.preventDefault()
    }
    catch (_) {}
    return
  }
  // حظر الإضافات لطلبات GA/GTM — ليس خطأ التطبيق (لا تستبدل الصفحة)
  if (/google-analytics|googletagmanager|mp\/collect|g\/collect|measurement_id|api_secret|blocked_by_client|err_blocked|academia-|reportcustomevent/i.test(msg))
    return
  // Vite/Rollup: فشل preload لملف CSS ديناميكي — لا يُفسد التطبيق ولا يستدعي إعادة تحميل كاملة (كان يسبب «النقرة الأولى لا تعمل»)
  if (/unable to preload css|failed to preload|loading css chunk|css.*preload/i.test(msg)) {
    try {
      e.preventDefault()
    }
    catch (_) {}
    return
  }
  // Chunk قديم أو build جديد: إعادة تحميل مرة واحدة بدل شاشة «Unhandled Promise Rejection»
  if (isStaleChunkFailureMessage(msg)) {
    try {
      e.preventDefault()
    }
    catch (_) {}
    tryRecoverStaleChunk(msg)
    return
  }
  // فشل طلب HTTP (419/429/500...) أثناء عمل كثيف: تتعامل معه النماذج والمقاطعات — ليس انهيار تطبيق.
  if (isHttpFailureRejection(e.reason, msg)) {
    try {
      e.preventDefault()
    }
    catch (_) {}
    if (isDevFrontend)
      console.error('[unhandledrejection http]', msg, e.reason)
    return
  }
  if (msg && !/aborted|axioserror|play|409|conflict|blocked|receiving end|runtime\.lastError/i.test(msg)) {
    if (appHasMounted) {
      if (isDevFrontend)
        console.error('[unhandledrejection after mount]', msg, e.reason)
      return
    }
    renderCustomerFacingFrontendError({
      context: 'window.unhandledrejection',
      details: `${msg}\n${e.reason?.stack || ''}`,
    })
  }
})

// تجاهل أخطاء غير مؤثرة: play() interrupted، Request aborted (تنقل سريع / إلغاء طلب)
window.addEventListener('unhandledrejection', (e) => {
  const msg = (e.reason?.message || e.reason?.name || '').toString().toLowerCase()
  const isAbort = e.reason?.name === 'AbortError' || msg.includes('request aborted') || msg.includes('axioserror') || (msg.includes('aborted') && msg.includes('axios'))
  const isPlayAbort = e.reason?.name === 'AbortError' && (e.reason?.message || '').includes('play')
  if (isPlayAbort || isAbort) {
    e.preventDefault()
    e.stopPropagation()
  }
});

// إرسال توكن CSRF مع fetch + منع طلبات Google Analytics (optional/non-blocking: ad blockers cause net::ERR_BLOCKED_BY_CLIENT; GA must never break the app)
(function () {
  try {
    const getCsrf = () => {
      try {
        return readXsrfTokenFromCookie()
      }
      catch (_) { return '' }
    }
    const resolveFetchUrl = (input) => {
      if (input == null || input === undefined)
        return ''
      try {
        if (typeof input === 'string')
          return input
        if (typeof URL !== 'undefined' && input instanceof URL)
          return input.href
        if (typeof Request !== 'undefined' && input instanceof Request)
          return input.url || ''
        if (typeof input === 'object' && input.url)
          return String(input.url)
        if (typeof input === 'object' && input.href)
          return String(input.href)
        return String(input)
      }
      catch (_) {
        return ''
      }
    }
    const isGaUrl = (input) => {
      try {
        const u = (resolveFetchUrl(input) || '').toLowerCase()
        if (!u)
          return false
        return u.includes('google-analytics.com')
                    || u.includes('analytics.google.com')
                    || u.includes('googletagmanager.com')
                    || u.includes('www.google.com/ccm/collect')
                    || u.includes('/mp/collect')
                    || u.includes('/g/collect')
                    || u.includes('measurement_id=')
                    || u.includes('api_secret=')
      }
      catch (_) {
        return false
      }
    }
    const toNoopResponse = () => Promise.resolve(new Response('', { status: 204, statusText: 'No Content' }))
    // بعض الحزم تنشئ Request مسبقًا (new Request(...)) ثم تستدعي fetch(request)
    // نجعل عنوان الطلب "آمنًا" قبل الإرسال لتفادي ERR_BLOCKED_BY_CLIENT في DevTools.
    try {
      const NativeRequest = window.Request
      if (typeof NativeRequest === 'function') {
        const WrappedRequest = function (input, init) {
          if (isGaUrl(input))
            return new NativeRequest('data:,', init)

          return new NativeRequest(input, init)
        }
        WrappedRequest.prototype = NativeRequest.prototype
        Object.setPrototypeOf(WrappedRequest, NativeRequest)
        window.Request = WrappedRequest
      }
    }
    catch (_) {}
    /** Same-origin JSON API under /api/* — caller must handle 401 (Bearer, mobile, tests); do not hard-redirect. */
    const isAppApiRequest = (input) => {
      try {
        const href = resolveFetchUrl(input) || ''
        const path = new URL(href, typeof location !== 'undefined' ? location.href : 'http://localhost').pathname
        return path === '/api' || path.startsWith('/api/')
      }
      catch (_) {
        return false
      }
    }
    const origFetch = window.fetch
    if (typeof origFetch !== 'function')
      return
    window.fetch = function (url, opts = {}) {
      try {
        if (isGaUrl(url))
          return toNoopResponse()
        const u = typeof url === 'string' ? url : (url && (url.url || url)) || ''
        const sameOrigin = !u || u.startsWith('/') || (function () {
          try { return new URL(u, location.origin).origin === location.origin }
          catch (_) { return false }
        })()
        const method = ((opts && opts.method) || 'GET').toString().toUpperCase()
        if (sameOrigin && ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
          opts.headers = opts.headers ? new Headers(opts.headers) : new Headers()
          if (!opts.headers.has('X-XSRF-TOKEN'))
            opts.headers.set('X-XSRF-TOKEN', getCsrf())
          opts.credentials = opts.credentials || 'same-origin'
        }
        return origFetch.call(this, url, opts).then((res) => {
          if (res && sameOrigin) {
            if (res.status === 401 && !isAppApiRequest(url)) {
              try { window.location.href = '/login' }
              catch (_) {}
              return res
            }
            // 409 = Inertia version mismatch: full reload to load latest assets and clear "خطأ في العرض"
            if (res.status === 409) {
              try { window.location.reload() }
              catch (_) {}
              return Promise.reject(new Error('Version mismatch - reloading'))
            }
          }
          return res
        })
      }
      catch (err) {
        return origFetch.call(this, url, opts)
      }
    }

    // بعض مكتبات الطرف الثالث تستخدم أحياناً XHR أو sendBeacon لـ GA — لا يمرّ عبر fetch أعلاه
    try {
      const sb = navigator.sendBeacon && navigator.sendBeacon.bind(navigator)
      if (typeof sb === 'function') {
        navigator.sendBeacon = function (url, data) {
          if (isGaUrl(url))
            return true
          return sb(url, data)
        }
      }
    }
    catch (_) {}
    try {
      const xhrOpen = XMLHttpRequest.prototype.open
      const xhrSend = XMLHttpRequest.prototype.send
      /* eslint-disable @typescript-eslint/no-this-alias, @typescript-eslint/no-invalid-this -- XHR monkey-patch uses receiver as instance */
      XMLHttpRequest.prototype.open = function (method, url, ...rest) {
        try {
          const resolved = typeof url === 'string' ? new URL(url, location.href).href : String(url || '')
          this._tenantSkipAnalytics = isGaUrl(resolved)
        }
        catch (_) {
          this._tenantSkipAnalytics = isGaUrl(url)
        }
        return xhrOpen.call(this, method, url, ...rest)
      }
      XMLHttpRequest.prototype.send = function (...body) {
        if (this._tenantSkipAnalytics) {
          const self = this
          queueMicrotask(() => {
            try {
              Object.defineProperty(self, 'readyState', { value: 4, configurable: true })
              Object.defineProperty(self, 'status', { value: 204, configurable: true })
              Object.defineProperty(self, 'responseText', { value: '', configurable: true })
              if (typeof self.onreadystatechange === 'function')
                self.onreadystatechange()
              if (typeof self.onload === 'function')
                self.onload()
            }
            catch (_) {}
          })
          return
        }
        // Inertia visits use XHR — not window.fetch; 409 = اختلاف إصدار الصفحة → إعادة تحميل كاملة (نفس سلوك fetch أعلاه)
        this.addEventListener('readystatechange', function tenantInertia409() {
          if (this.readyState !== 4)
            return
          this.removeEventListener('readystatechange', tenantInertia409)
          try {
            if (this.status !== 409)
              return
            const ru = (this.responseURL || '').toLowerCase()
            const origin = (typeof location !== 'undefined' ? location.origin : '').toLowerCase()
            if (!ru || !origin || ru.startsWith(origin))
              window.location.reload()
          }
          catch (_) {}
        })
        return xhrSend.apply(this, body)
      }
      /* eslint-enable @typescript-eslint/no-this-alias, @typescript-eslint/no-invalid-this */
    }
    catch (_) {}
  }
  catch (_) {
    // Never break app if analytics/fetch patch fails
  }
})()

/** Tabler icon font CSS — skipped on first paint for Auth/Login; loaded before other pages mount or on Inertia visit. */
let globalIconsCssPromise = null
function ensureGlobalIconsCss() {
  if (!globalIconsCssPromise)
    globalIconsCssPromise = import('./plugins/iconify/icons.css').catch(() => {})

  return globalIconsCssPromise
}

const routeSnapshot = () => ({
  path: window.location.pathname,
  name: 'home',
  meta: {},
  params: {},
  query: {},
  fullPath: window.location.pathname,
  hash: window.location.hash,
  matched: [],
})

const currentRoute = computed(routeSnapshot)

// useRoute()/$route expect the route object itself, not a ref to it.
const routeLocation = reactive(routeSnapshot())
safeRouterOn('navigate', () => Object.assign(routeLocation, routeSnapshot()))

// Mock router: uses central resolveRouteToPath (no forced redirect to /dashboard)
const mockRouter = {
  currentRoute,
  push: (to) => {
    inertiaRouter.visit(resolveRouteToPath(to))
  },
  replace: (to) => {
    inertiaRouter.visit(resolveRouteToPath(to), { replace: true })
  },
  go: (delta) => {
    if (delta === -1)
      window.history.back()
    else if (delta === 1)
      window.history.forward()
  },
  back: () => window.history.back(),
  forward: () => window.history.forward(),
  beforeEach: () => () => {},
  afterEach: () => () => {},
  onError: () => () => {},
  on: () => () => {},
  isReady: () => Promise.resolve(),
  hasRoute: () => false,
  getRoutes: () => [],
  resolve: (to) => {
    if (typeof to === 'string') {
      const path = to.startsWith('/') ? to : `/${to}`
      return { path, name: '', meta: {}, params: {}, query: {}, fullPath: path, hash: '', matched: [] }
    }
    if (to && typeof to === 'object' && to.name && ROUTE_NAME_TO_PATH[to.name]) {
      const path = ROUTE_NAME_TO_PATH[to.name]
      return { path, name: to.name, meta: {}, params: to.params || {}, query: to.query || {}, fullPath: path, hash: '', matched: [] }
    }
    if (to && typeof to === 'object' && to.path) {
      const path = typeof to.path === 'string' && to.path.startsWith('/') ? to.path : `/${to.path || ''}`
      return { path, name: '', meta: {}, params: to.params || {}, query: to.query || {}, fullPath: path, hash: '', matched: [] }
    }
    return currentRoute.value
  },
  options: { routes: [], history: {} },
}

// Surface any JS error so we can fix it (no silent white screen)
function showFrontendError(err, context = '') {
  const msg = err?.message ?? String(err)
  const stack = err?.stack ?? ''

  // الدليل من الإنتاج: فشل import لملف صفحة بعد نشر build جديد — تحديث الصفحة يحلها، لا شاشة اعتذار
  if (tryRecoverStaleChunk(msg))
    return
  renderCustomerFacingFrontendError({
    context: context || 'frontend',
    details: `${msg}\n${stack}`,
  })
}

// Ziggy may be missing if @routes did not run; avoid crash when route() is used
const hasZiggy = (typeof globalThis !== 'undefined' && globalThis.Ziggy != null)
  || (typeof window !== 'undefined' && window.Ziggy != null)
  || (typeof document !== 'undefined' && document.getElementById('ziggy-routes-json') != null)

createInertiaApp({
  title: title => {
    const brandName = (typeof window !== 'undefined' && window.__crmAppName)
      || 'Default Company'
    return title ? `${title} - ${brandName}` : brandName
  },
  resolve: async (rawName) => {
    const name = String(rawName ?? '').replace(/\\/g, '/')
    try {
      // حل صريح لصفحات الأخطاء (تجنب Page not found بعد البناء)
      if (name === 'errors/DatabaseError') {
        const module = await import('./Pages/errors/DatabaseError.vue')
        const page = { default: module.default }
        page.default.layout = (h, pageContent) => h(BlankLayout, null, { default: () => pageContent })
        return page
      }
      if (name === 'errors/UnifiedErrorPage' || name === 'errors/OfflinePage') {
        const module = await import(`./Pages/errors/${name.split('/')[1]}.vue`)
        const page = { default: module.default }
        // «غير مسموح» للمستخدم المسجَّل تظهر داخل القائمة الجانبية؛ باقي الأخطاء صفحة مستقلة.
        page.default.layout = (h, pageContent) => {
          const props = pageContent?.props
          const Layout = props?.type === 'permission_denied' && props?.auth?.user ? DefaultLayout : BlankLayout
          return h(Layout, null, { default: () => pageContent })
        }
        return page
      }

      // تحميل كسول صريح لجميع صفحات السايدبار — تجنب شاشة بيضاء عند الضغط على أي زر
      const loadHeavy = async () => {
        const map = {
          'pages/dashboards/crm': () => import('./Pages/pages/dashboards/crm.vue'),
          'Notifications/Index': () => import('./Pages/Notifications/Index.vue'),
          'LandingContacts/Index': () => import('./Pages/LandingContacts/Index.vue'),
          'LandingTrust/Index': () => import('./Pages/LandingTrust/Index.vue'),
          'LandingTrust/Create': () => import('./Pages/LandingTrust/Create.vue'),
          'LandingTrust/Edit': () => import('./Pages/LandingTrust/Edit.vue'),
          'pages/apps/roles/dashboard': () => import('./Pages/pages/apps/roles/dashboard.vue'),
          'pages/apps/roles/index': () => import('./Pages/pages/apps/roles/index.vue'),
          'pages/apps/system-log/Index': () => import('./Pages/pages/apps/system-log/Index.vue'),
          'pages/apps/observability/Dashboard': () => import('./Pages/pages/apps/observability/Dashboard.vue'),
          'Clients/Index': () => import('./Pages/Clients/Index.vue'),
          'Work/Projects/Index': () => import('./Pages/Work/Projects/Index.vue'),
          'Work/Tasks/Index': () => import('./Pages/Work/Tasks/Index.vue'),
          'Work/Tasks/Kanban': () => import('./Pages/Work/Tasks/Kanban.vue'),
          'Work/Contracts/Index': () => import('./Pages/Work/Contracts/Index.vue'),
          'Branches/Index': () => import('./Pages/Branches/Index.vue'),
          'Work/Roadmaps/Index': () => import('./Pages/Work/Roadmaps/Index.vue'),
          'HR/Dashboard': () => import('./Pages/HR/Dashboard.vue'),
          'HR/Employees/Index': () => import('./Pages/HR/Employees/Index.vue'),
          'HR/Employees/Create': () => import('./Pages/HR/Employees/Create.vue'),
          'HR/Employees/Edit': () => import('./Pages/HR/Employees/Edit.vue'),
          'HR/Employees/Show': () => import('./Pages/HR/Employees/Show.vue'),
          'HR/Departments/Index': () => import('./Pages/HR/Departments/Index.vue'),
          'HR/Departments/Create': () => import('./Pages/HR/Departments/Create.vue'),
          'HR/Departments/Edit': () => import('./Pages/HR/Departments/Edit.vue'),
          'HR/Departments/Show': () => import('./Pages/HR/Departments/Show.vue'),
          'HR/Designations/Index': () => import('./Pages/HR/Designations/Index.vue'),
          'HR/Shifts/Index': () => import('./Pages/HR/Shifts/Index.vue'),
          'HR/Leaves/Index': () => import('./Pages/HR/Leaves/Index.vue'),
          'HR/Attendance/Index': () => import('./Pages/HR/Attendance/Index.vue'),
          'HR/Attendance/LiveMap': () => import('./Pages/HR/Attendance/LiveMap.vue'),
          'HR/Salaries/Index': () => import('./Pages/HR/Salaries/Index.vue'),
          'HR/Salaries/Inventory': () => import('./Pages/HR/Salaries/Inventory.vue'),
          'HR/PermissionRequests/Index': () => import('./Pages/HR/PermissionRequests/Index.vue'),
          'HR/ShortLeaveRequests/Index': () => import('./Pages/HR/ShortLeaveRequests/Index.vue'),
          'HR/SalaryAdvanceRequests/Index': () => import('./Pages/HR/SalaryAdvanceRequests/Index.vue'),
          'HR/Appreciations/Index': () => import('./Pages/HR/Appreciations/Index.vue'),
          'HR/AwardTypes/Index': () => import('./Pages/HR/AwardTypes/Index.vue'),
          'KPIs/Index': () => import('./Pages/KPIs/Index.vue'),
          'Calendar': () => import('./Pages/Calendar.vue'),
          'Tickets/Index': () => import('./Pages/Tickets/Index.vue'),
          'QR/Index': () => import('./Pages/QR/Index.vue'),
          'Inventory/Index': () => import('./Pages/Inventory/Index.vue'),
          'Custodies/Index': () => import('./Pages/Custodies/Index.vue'),
          'Custodies/Show': () => import('./Pages/Custodies/Show.vue'),
          'Custodies/Create': () => import('./Pages/Custodies/Create.vue'),
          'Custodies/Edit': () => import('./Pages/Custodies/Edit.vue'),
          'Custodies/EmployeeCustodyFile': () => import('./Pages/Custodies/EmployeeCustodyFile.vue'),
          'Custodies/EmployeeCustodyFileShow': () => import('./Pages/Custodies/EmployeeCustodyFileShow.vue'),
          'Reports/Index': () => import('./Pages/Reports/Index.vue'),
          'pages/account/Settings': () => import('./Pages/pages/account/Settings.vue'),
          'pages/pages/user-profile/[tab]': () => import('./Pages/pages/pages/user-profile/[tab].vue'),
          'Finance/Dashboard': () => import('./Pages/Finance/Dashboard.vue'),
          'Finance/ChartOfAccounts/Index': () => import('./Pages/Finance/ChartOfAccounts/Index.vue'),
          'Finance/JournalEntries/Index': () => import('./Pages/Finance/JournalEntries/Index.vue'),
          'Finance/FiscalPeriods/Index': () => import('./Pages/Finance/FiscalPeriods/Index.vue'),
          'Finance/Invoices/Index': () => import('./Pages/Finance/Invoices/Index.vue'),
          'Finance/Estimates/Index': () => import('./Pages/Finance/Estimates/Index.vue'),
          'Finance/Proposals/Index': () => import('./Pages/Finance/Proposals/Index.vue'),
          'Finance/GovernmentInvoices/Index': () => import('./Pages/Finance/GovernmentInvoices/Index.vue'),
          'Finance/CreditNotes/Index': () => import('./Pages/Finance/CreditNotes/Index.vue'),
          'Finance/Payments/Index': () => import('./Pages/Finance/Payments/Index.vue'),
          'Finance/BankAccounts/Index': () => import('./Pages/Finance/BankAccounts/Index.vue'),
          'Finance/Reconciliations/Index': () => import('./Pages/Finance/Reconciliations/Index.vue'),
          'Finance/Expenses/Index': () => import('./Pages/Finance/Expenses/Index.vue'),
          'Finance/PettyCash/Index': () => import('./Pages/Finance/PettyCash/Index.vue'),
          'Finance/ClientFiles/Index': () => import('./Pages/Finance/ClientFiles/Index.vue'),
          'Finance/Reports/TrialBalance': () => import('./Pages/Finance/Reports/TrialBalance.vue'),
          'Finance/Reports/GeneralLedger': () => import('./Pages/Finance/Reports/GeneralLedger.vue'),
          'Finance/Reports/BalanceSheet': () => import('./Pages/Finance/Reports/BalanceSheet.vue'),
          'Finance/Reports/IncomeStatement': () => import('./Pages/Finance/Reports/IncomeStatement.vue'),
          'Finance/Reports/CashFlow': () => import('./Pages/Finance/Reports/CashFlow.vue'),
          'Finance/Reports/ClientStatement': () => import('./Pages/Finance/Reports/ClientStatement.vue'),
          'Finance/Reports/AccountsReceivable': () => import('./Pages/Finance/Reports/AccountsReceivable.vue'),
          'Finance/Reports/AccountsPayable': () => import('./Pages/Finance/Reports/AccountsPayable.vue'),
          'Finance/Reports/ExpenseReport': () => import('./Pages/Finance/Reports/ExpenseReport.vue'),
          'Finance/Reports/ProjectProfitability': () => import('./Pages/Finance/Reports/ProjectProfitability.vue'),
          'Finance/Reports/CustomReport': () => import('./Pages/Finance/Reports/CustomReport.vue'),
          'Finance/AICfoDashboard': () => import('./Pages/Finance/AICfoDashboard.vue'),
          'Finance/AICfoAlerts': () => import('./Pages/Finance/AICfoAlerts.vue'),
          'pages/apps/ai-erp-brain/Index': () => import('./Pages/pages/apps/ai-erp-brain/Index.vue'),
          'pages/apps/ai-erp-brain/Alerts': () => import('./Pages/pages/apps/ai-erp-brain/Alerts.vue'),
        }
        const loader = map[name]
        if (loader) {
          const module = await loader()
          const page = { default: module.default }
          const useBlankLayout = page.default?.meta?.layout === 'blank'
          if (useBlankLayout)
            page.default.layout = (h, pageContent) => h(BlankLayout, null, { default: () => pageContent })
          else
            page.default.layout = (h, p) => h(DefaultLayout, null, { default: () => p })

          return page
        }
        return null
      }
      const heavyPage = await loadHeavy()
      if (heavyPage)
        return heavyPage

      let page
      try {
        page = await resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue'))
      }
      catch (resolveErr) {
        // Chunk الصفحة حُذف بعد نشر build جديد: إعادة تحميل تجلب الصفحة المطلوبة نفسها — أفضل من أي صفحة خطأ
        if (tryRecoverStaleChunk(resolveErr?.message))
          return new Promise(() => {})
        try {
          const fallback = await import('./Pages/errors/UnifiedErrorPage.vue')
          const fallbackPage = { default: fallback.default }
          fallbackPage.default.layout = (h, p) => h(BlankLayout, null, { default: () => p })
          return fallbackPage
        }
        catch (e) {
          showFrontendError(resolveErr, `resolve(${name})`)
          throw resolveErr
        }
      }

      // استخدام Blank لصفحات المصادقة والفرونت والـ Public (تجنب تحميل Default والـ async components التي تسبب Failed to fetch)
      const useBlankLayout
            = page.default?.meta?.layout === 'blank'
            || name.startsWith('Auth/')
            || name.startsWith('Portal/')
            || name.startsWith('Platform/')
            || name.startsWith('pages/pages/authentication/')
            || name.startsWith('pages/front-pages/')
            || name.startsWith('errors/')
            || name.startsWith('Public/')

      if (useBlankLayout)
        page.default.layout = (h, page) => h(BlankLayout, null, { default: () => page })
      else
        page.default.layout = (h, page) => h(DefaultLayout, null, { default: () => page })

      return page
    }
    catch (err) {
      showFrontendError(err, `resolve(${name})`)
      throw err
    }
  },
  setup({ el, App, props, plugin }) {
    try {
      const syncBrandingDom = (pageProps) => {
        const tenantBranding = pageProps?.branding
        if (!tenantBranding)
          return
        const locale = String(pageProps?.locale || 'ar').toLowerCase()
        const brandName = locale.startsWith('ar')
          ? (tenantBranding.displayNameAr || tenantBranding.displayName)
          : (tenantBranding.displayName || tenantBranding.displayNameAr)
        if (typeof window !== 'undefined')
          window.__crmAppName = brandName || 'Default Company'
        applyBrandingToDom(tenantBranding.colors)
        if (typeof document !== 'undefined' && tenantBranding.faviconUrl) {
          let favicon = document.querySelector('link[rel="icon"]')
          if (!favicon) {
            favicon = document.createElement('link')
            favicon.setAttribute('rel', 'icon')
            document.head.appendChild(favicon)
          }
          favicon.setAttribute('href', tenantBranding.faviconUrl)
        }
        if (typeof document !== 'undefined') {
          const separator = ' - '
          const separatorIndex = document.title.lastIndexOf(separator)
          const pageTitle = separatorIndex >= 0 ? document.title.slice(0, separatorIndex) : ''
          document.title = pageTitle && window.__crmAppName
            ? `${pageTitle}${separator}${window.__crmAppName}`
            : (window.__crmAppName || document.title)
          const upsertMeta = (name, content) => {
            if (!content)
              return
            let meta = document.querySelector(`meta[name="${name}"]`)
            if (!meta) {
              meta = document.createElement('meta')
              meta.setAttribute('name', name)
              document.head.appendChild(meta)
            }
            meta.setAttribute('content', content)
          }
          const isDark = document.documentElement.classList.contains('v-theme--dark')
            || document.documentElement.dataset.theme === 'dark'
          upsertMeta('application-name', tenantBranding.mobileAppName || brandName)
          upsertMeta('theme-color', isDark
            ? (tenantBranding.colors?.theme_color_dark || tenantBranding.colors?.secondary_color)
            : (tenantBranding.colors?.theme_color_light || tenantBranding.colors?.primary_color))
        }
      }
      const syncVuetifyBranding = (pageProps) => {
        const tenantBranding = pageProps?.branding
        const themes = app?.config?.globalProperties?.$vuetify?.theme?.themes?.value
          || app?.config?.globalProperties?.$vuetify?.theme?.themes
        if (!themes || !tenantBranding?.colors)
          return
        for (const mode of ['light', 'dark']) {
          const colors = themes[mode]?.colors
          if (!colors)
            continue
          if (tenantBranding.colors.primary_color)
            colors.primary = tenantBranding.colors.primary_color
          if (tenantBranding.colors.secondary_color) {
            colors.secondary = tenantBranding.colors.secondary_color
            colors['primary-darken-1'] = tenantBranding.colors.secondary_color
          }
          if (tenantBranding.colors.accent_color)
            colors.accent = tenantBranding.colors.accent_color
          if (mode === 'light') {
            if (tenantBranding.colors.surface_warm)
              colors.background = tenantBranding.colors.surface_warm
            if (tenantBranding.colors.ink) {
              colors['on-background'] = tenantBranding.colors.ink
              colors['on-surface'] = tenantBranding.colors.ink
            }
          }
        }
      }
      syncBrandingDom(props.initialPage?.props)

      const app = createApp({ render: () => h(App, props) })
        .use(plugin)
      if (hasZiggy) {
        app.use(ZiggyVue)
      }
      else {
        const stubRoute = (name, params) => (typeof name === 'string' && name.startsWith('/') ? name : `/${name || ''}`)
        app.config.globalProperties.route = stubRoute
        app.provide('route', stubRoute)
      }

      // Provide mock router symbols to satisfy components like UserProfile or Sidebar
      // We provide multiple versions of the symbols to ensure compatibility
      const legacyRouterKey = Symbol.for('vue-router:router')
      const legacyRouteKey = Symbol.for('vue-router:route-location')

      app.provide(routerKey, mockRouter)
      app.provide(routeLocationKey, routeLocation)
      app.provide(legacyRouterKey, mockRouter)
      app.provide(legacyRouteKey, routeLocation)

      app.config.globalProperties.$router = mockRouter
      app.config.globalProperties.$route = routeLocation

      // Initialize i18n before other plugins that depend on it (like Vuetify)
      const i18n = getI18n()
      app.use(i18n)
      app.provide('i18n', i18n)

      // Register plugins manually with error handling (no console in production)
      const isDev = import.meta.env.DEV
      let piniaInstance = null
      try {
        piniaInstance = createPinia()
        app.use(piniaInstance)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] Pinia failed:', error)
      }

      // مزامنة متجر الصلاحيات مع auth.user — جذر Inertia هنا لا يحمّل App.vue الذي كان يتولى المزامنة،
      // فكان المتجر يبقى فارغاً وكل فحوصات hasPermission/v-permission ترجع «لا صلاحية» حتى للسوبر أدمن.
      const syncPermissionStore = (pageProps) => {
        if (!piniaInstance)
          return
        try {
          usePermissionStore(piniaInstance).setUser(pageProps?.auth?.user ?? null)
        }
        catch (_) {}
      }
      syncPermissionStore(props.initialPage?.props)
      // الفاصلة المنقوطة هنا إلزامية: السطر التالي IIFE يبدأ بقوس — بدونها يُفسَّر كاستدعاء لناتج safeRouterOn
      safeRouterOn('success', (event) => {
        const pageProps = event.detail?.page?.props
        syncPermissionStore(pageProps)
        syncBrandingDom(pageProps)
        syncVuetifyBranding(pageProps)
      });

      // Offline-First: network detection, request queue, sync, error handling (async IIFE — setup() is not async)
      (async () => {
        try {
          const { initOfflineFirst, isOfflineQueuedError } = await import('./offline/index.ts')
          initOfflineFirst()
          safeRouterOn('error', async (event) => {
            const err = event.detail?.error ?? event.detail?.reason ?? event.detail
            if (isOfflineQueuedError(err)) {
              event.preventDefault()
              try {
                const pinia = app.config.globalProperties.$pinia || app._context?.provides?.pinia
                if (pinia)
                  useDialogStore(pinia).showAlert('تم حفظ الطلب. سيتم المزامنة عند عودة الاتصال.', 'success')
              }
              catch (_) {}
              return
            }
            // Server/network failure: show fallback UI with retry (no blank screen)
            const msg = (err?.message || String(err || '')).toLowerCase()
            const isServerOrNetwork = msg.includes('500') || msg.includes('network') || msg.includes('failed to fetch') || msg.includes('load failed')
            if (isServerOrNetwork && !event.defaultPrevented) {
              try {
                const pinia = app.config.globalProperties?.$pinia || app._context?.provides?.pinia
                if (pinia)
                  useDialogStore(pinia).showAlert('فشل التحميل. جرّب تحديث الصفحة أو المحاولة لاحقاً.', 'error')
              }
              catch (_) {}
            }
          })
          // Service workers:
          // - sw-offline.js (الإنتاج): يعالج offline caching + push events معاً
          // - sw-webpush.js (localhost فقط): fallback للـ push عند تطوير محلي حيث sw-offline.js معطّل
          if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
            const h = typeof location !== 'undefined' ? String(location.hostname || '') : ''
            const isDevHost = h === 'localhost' || h === '127.0.0.1' || h === '[::1]'
            if (isDevHost) {
              // على localhost: unregister sw-offline.js (يتعارض مع hot-reload) وسجّل sw-webpush.js للـ push
              navigator.serviceWorker.getRegistrations().then((regs) => {
                regs.forEach((r) => {
                  if (r.active && r.active.scriptURL && r.active.scriptURL.includes('/sw-offline.js'))
                    r.unregister().catch(() => {})
                })
              }).catch(() => {})
              navigator.serviceWorker.register('/sw-webpush.js').catch(() => {})
            }
            else {
              // على الإنتاج: sw-offline.js يعالج offline + push — لا حاجة لـ sw-webpush.js
              navigator.serviceWorker.register('/sw-offline.js?v=21').catch(() => {})
            }
          }
        }
        catch (error) {
          if (isDev)
            console.error('[Offline-First] init failed:', error)
        }
      })()

      try {
        vuetifyPlugin(app)
        syncVuetifyBranding(props.initialPage?.props)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] Vuetify failed:', error)
      }

      try {
        layoutsPlugin(app)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] Layouts failed:', error)
      }

      try {
        caslPlugin(app)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] CASL failed:', error)
      }

      try {
        iconifyPlugin(app)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] Iconify failed:', error)
      }

      try {
        permissionPlugin(app)
      }
      catch (error) {
        if (isDev)
          console.error('[Plugin] Permission directive failed:', error)
      }

      // Phase 12: global Vue error handler — report to error store; log in dev (root cause fixes applied, no full-page overlay)
      app.config.errorHandler = (err, instance, info) => {
        if (isBenignDeferredDomOrDevToolsMessage(err?.message))
          return
        if (isDev)
          console.error('[Vue Error]', info, err)
        try {
          const pinia = app.config.globalProperties?.$pinia || app._context?.provides?.pinia
          if (pinia) {
            useErrorStore(pinia).setErrorAsToast({
              type: 'unexpected_system_error',
              message: err?.message || String(err),
              details: { info },
            })
          }
        }
        catch (_) {}
      }

      const initialComponent = props.initialPage?.component
      const isAuthLogin = initialComponent === 'Auth/Login'
      safeRouterOn('start', () => {
        ensureGlobalIconsCss()
      })

      const mountAndWireReporting = () => {
        app.directive('mobile-cards', mobileCards)
        app.mount(el)
        appHasMounted = true

        try {
          sessionStorage.removeItem('network_error_reload_at')
          sessionStorage.removeItem('__crmChunkReload')
        }
        catch (_) {}

        // Frontend error reporting for Autonomous System (only when authenticated — props.auth.user)
        const authUser = props.initialPage?.props?.auth?.user
        if (authUser && typeof window !== 'undefined' && window.axios) {
          const reportUrl = '/autonomous-system/report-frontend-error'
          let lastFrontendReportAt = 0
          const RECENT_REPORT_WINDOW_MS = 4000
          const report = (payload) => {
            try {
              const msg = (payload?.message || '').toString().toLowerCase()
              const stack = (payload?.stack || '').toString().toLowerCase()
              // Prevent recursive self-report noise loops.
              if (
                msg.includes('network error')
                            && (msg.includes('report-frontend-error') || stack.includes('report-frontend-error'))
              )
                return

              if (msg.includes('academia-') || stack.includes('academia-') || msg.includes('reportcustomevent') || stack.includes('reportcustomevent'))
                return

              const nowTs = Date.now()
              if (nowTs - lastFrontendReportAt < RECENT_REPORT_WINDOW_MS)
                return

              lastFrontendReportAt = nowTs
            }
            catch (_) {}
            window.axios.post(reportUrl, payload).catch(() => {})
          }
          window.onerror = (message, source, line, col, error) => {
            if (isBenignDeferredDomOrDevToolsMessage(message) || isReporterNoise(message, error?.stack))
              return
            report({ message: String(message), source: source || null, line: line ?? null, col: col ?? null, stack: error?.stack || null })
          }
          window.addEventListener('unhandledrejection', (e) => {
            const msg = e.reason?.message || String(e.reason)
            const skipReport = !msg
                        || isBenignDeferredDomOrDevToolsMessage(msg)
                        || isReporterNoise(msg, e.reason?.stack)
                        || msg.includes('play')
                        || msg.includes('AbortError')
                        || /request aborted|axioserror|aborted/i.test(msg)
                        || /network error/i.test(msg)
                        || /academia-|reportcustomevent/i.test(msg)
                        || (e.reason?.stack && /academia-|reportcustomevent/i.test(String(e.reason.stack)))
            if (!skipReport)
              report({ message: `UnhandledRejection: ${msg}`, stack: e.reason?.stack || null })
          })
        }
      }

      if (isAuthLogin)
        mountAndWireReporting()
      else
        void ensureGlobalIconsCss().then(() => mountAndWireReporting()).catch(() => mountAndWireReporting())
    }
    catch (err) {
      showFrontendError(err, 'setup')
      throw err
    }
  },
  // شريط تقدم علوي — لون العلامة، تأخير بسيط لتفادي الوميض على الاستجابات السريعة
  progress: {
    color: 'var(--brand-primary)',
    delay: 160,
    showSpinner: false,
  },
})