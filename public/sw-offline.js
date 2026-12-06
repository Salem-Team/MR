/**
 * Service Worker — دفع + شيل خفيف لـ /login فقط.
 * لا نعترض التنقّل إلى / (اللاندينغ العام) حتى لا تظهر شاشة بيضاء بعد تحديث الأصول.
 * أصول Vite تحت /build/ تمر للشبكة مباشرة بدون CacheStorage.
 */
const CACHE_SHELL = 'tenant-shell-v27'
const BUILD_BASE = '/build/'
/** صفحات شيل اختيارية فقط — بدون / حتى لا يُخزَّن HTML قديم لكامل الموقع */
const SHELL_URLS = ['/login']

function isSameOrigin(url) {
  try {
    return new URL(url).origin === self.location.origin
  } catch {
    return false
  }
}

function isAnalyticsRequestUrl(url) {
  try {
    const u = (url || '').toLowerCase()
    if (!u) return false
    if (u.includes('google-analytics.com')) return true
    if (u.includes('analytics.google.com')) return true
    if (u.includes('googletagmanager.com')) return true
    if (u.includes('www.google.com/ccm/collect')) return true
    if (u.includes('/mp/collect')) return true
    if (u.includes('/g/collect')) return true
    if (u.includes('measurement_id=')) return true
    if (u.includes('api_secret=')) return true
    return false
  } catch {
    return false
  }
}

function isRedirectOrOpaqueRedirect(res) {
  if (!res) return true
  if (res.type === 'opaqueredirect') return true
  const s = res.status
  if (s >= 300 && s < 400) return true
  return false
}

async function navigationResponseForClient(res) {
  if (!res || !res.ok || isRedirectOrOpaqueRedirect(res)) return res
  try {
    const body = await res.blob()
    return new Response(body, {
      status: res.status,
      statusText: res.statusText,
      headers: res.headers,
    })
  } catch (_) {
    return res
  }
}

function buildDocumentFetchRequest(event) {
  const url = event.request.url
  const headers = new Headers()
  try {
    const accept = event.request.headers.get('Accept')
    if (accept) headers.set('Accept', accept)
  } catch (_) {}
  if (!headers.has('Accept')) {
    headers.set('Accept', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8')
  }
  return new Request(url, {
    method: 'GET',
    headers,
    redirect: 'follow',
    credentials: 'include',
    cache: 'no-store',
  })
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_SHELL).then((cache) =>
      cache.addAll(SHELL_URLS.filter(Boolean).map((u) => new Request(u, { cache: 'reload' }))).catch(() => {})
    ).then(() => self.skipWaiting())
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((k) => k !== CACHE_SHELL)
          .map((k) => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  )
})

self.addEventListener('fetch', (event) => {
  const urlString = event.request.url
  if (isAnalyticsRequestUrl(urlString)) {
    event.respondWith(new Response(null, { status: 204, statusText: 'No Content' }))
    return
  }
  if (!isSameOrigin(urlString)) return
  if (event.request.method !== 'GET') return

  let pathname = '/'
  try {
    pathname = new URL(urlString).pathname
  } catch (_) {
    return
  }

  // أصول البناء دائماً من الشبكة — لا كاش SW
  if (pathname.startsWith(BUILD_BASE) || pathname.startsWith('/build/')) {
    event.respondWith(fetch(event.request))
    return
  }

  const isNav = event.request.mode === 'navigate'
  if (isNav) {
    // اللاندينغ والمسارات العامة: لا اعتراض — المتصفح يحمّل HTML الطازج دائماً
    if (pathname !== '/login') {
      return
    }

    event.respondWith(
      (async () => {
        try {
          const res = await fetch(buildDocumentFetchRequest(event))
          if (res && res.ok && !isRedirectOrOpaqueRedirect(res)) {
            return navigationResponseForClient(res)
          }
        } catch (_) {}
        const cached = await caches.match('/login')
        if (cached && !isRedirectOrOpaqueRedirect(cached)) {
          return navigationResponseForClient(cached)
        }
        return new Response(
          '<!DOCTYPE html><html dir="rtl"><head><meta charset="utf-8"><title>غير متصل</title></head><body><p>لا يوجد اتصال. حدّث عند عودة الشبكة.</p></body></html>',
          { status: 503, statusText: 'Unavailable', headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        )
      })()
    )
    return
  }

  if (urlString.includes('.woff') || urlString.includes('.ico')) {
    event.respondWith(
      caches.open(CACHE_SHELL).then((cache) =>
        fetch(new Request(event.request.url, {
          method: 'GET',
          headers: event.request.headers,
          redirect: 'follow',
          credentials: event.request.credentials,
        }))
          .then((res) => {
            if (res.ok) cache.put(event.request, res.clone())
            return res
          })
          .catch(() => cache.match(event.request).then((cached) => cached || new Response('', { status: 404, statusText: 'Not Found' })))
      ).then((r) => r || new Response('', { status: 404, statusText: 'Not Found' }))
    )
  }
})

self.addEventListener('push', (event) => {
  let data = {}
  try {
    data = event.data ? event.data.json() : {}
  } catch (_) {
    data = {}
  }
  event.waitUntil((async () => {
    let brandIcon = typeof data.icon === 'string' && data.icon ? data.icon : ''
    if (!brandIcon) {
      try {
        const response = await fetch('/branding/manifest.webmanifest', { cache: 'no-store' })
        const manifest = response.ok ? await response.json() : null
        brandIcon = manifest?.notification_icon || manifest?.icons?.[0]?.src || ''
        data.badge = manifest?.notification_badge || ''
      } catch (_) {}
    }
    const title = typeof data.title === 'string' && data.title ? data.title : 'إشعار جديد'
    return self.registration.showNotification(title, {
      body: typeof data.body === 'string' && data.body ? data.body : 'لديك تحديث جديد في النظام',
      icon: brandIcon || '/branding/default-logo.svg',
      badge: data.badge || '/branding/default-favicon.svg',
      data: { url: (data.data && data.data.url) || '/notifications/history' },
      dir: 'rtl',
      lang: 'ar',
    })
  })())
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const targetUrl = event.notification?.data?.url || '/notifications/history'
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client && client.url && client.url.includes(self.location.origin)) {
          client.navigate(targetUrl)
          return client.focus()
        }
      }
      if (clients.openWindow)
        return clients.openWindow(targetUrl)
      return null
    }),
  )
})
