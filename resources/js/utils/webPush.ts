interface PushStatus {
  enabled: boolean
  vapid_public_key: string
}

function readCsrfToken(): string {
  if (typeof document === 'undefined')
    return ''
  const meta = document.querySelector('meta[name="csrf-token"]')
  const token = meta?.getAttribute('content') || ''
  return token.trim()
}

/** Laravel يتوقع غالباً X-XSRF-TOKEN من كوكي XSRF-TOKEN (أوضح من meta في بعض حالات الإنتاج) */
function readXsrfTokenFromCookie(): string {
  if (typeof document === 'undefined')
    return ''
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)
  if (!m?.[1])
    return ''
  try {
    return decodeURIComponent(m[1].trim())
  }
  catch {
    return m[1].trim()
  }
}

function normalizeApiError(status: number, payload: unknown): string {
  if (payload && typeof payload === 'object') {
    const o = payload as Record<string, unknown>
    const msg = o.message
    if (typeof msg === 'string' && msg.trim())
      return msg
    if (status === 422 && o.errors && typeof o.errors === 'object') {
      const errs = o.errors as Record<string, string[]>
      const first = Object.values(errs).flat().find(x => typeof x === 'string' && x.trim())
      if (first)
        return first
    }
  }
  if (status === 401)
    return 'انتهت الجلسة. سجّل الدخول ثم أعد المحاولة.'
  if (status === 403)
    return 'ليس لديك صلاحية لتنفيذ هذا الإجراء.'
  if (status === 419)
    return 'انتهت صلاحية الجلسة (CSRF). حدّث الصفحة ثم أعد المحاولة.'
  if (status === 422)
    return 'البيانات المرسلة غير صالحة. حدّث الصفحة وحاول مرة أخرى.'
  return `Request failed: ${status}`
}

/**
 * الـ push subscription تُربط بالـ registration الذي يتحكم في الصفحة.
 * sw-offline.js (على الإنتاج) يتعامل مع push events مباشرة،
 * لذا نستخدم navigator.serviceWorker.ready للحصول على هذا الـ registration.
 */
async function getReadyWebPushRegistration(): Promise<ServiceWorkerRegistration> {
  // على الإنتاج: sw-offline.js هو الـ controlling SW
  // على localhost: sw-webpush.js مسجّل للـ scope / كـ fallback
  const reg = await navigator.serviceWorker.ready
  try { await reg.update() }
  catch { /* ignore */ }
  return reg
}

function urlBase64ToUint8Array(base64String: string): Uint8Array {
  const padding = '='.repeat((4 - base64String.length % 4) % 4)
  const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/')
  const rawData = window.atob(base64)
  const outputArray = new Uint8Array(rawData.length)
  for (let i = 0; i < rawData.length; ++i)
    outputArray[i] = rawData.charCodeAt(i)
  return outputArray
}

async function jsonFetch<T>(url: string, init: RequestInit = {}): Promise<T> {
  const csrf = readCsrfToken()
  const xsrf = readXsrfTokenFromCookie()
  const res = await fetch(url, {
    credentials: 'same-origin',
    headers: {
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
      ...(init.headers || {}),
    },
    ...init,
  })
  let payload: unknown = null
  try {
    payload = await res.json()
  }
  catch {
    payload = null
  }
  if (!res.ok)
    throw new Error(normalizeApiError(res.status, payload))
  return payload as T
}

export async function getWebPushStatus(): Promise<PushStatus> {
  return await jsonFetch<PushStatus>('/user-profile/push/status')
}

export async function enableWebPushFromBrowser(): Promise<void> {
  if (!('serviceWorker' in navigator) || !('PushManager' in window))
    throw new Error('Web Push not supported in this browser')

  if (typeof window !== 'undefined' && !window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1')
    throw new Error('يُشترط HTTPS لتفعيل إشعارات المتصفح (عدا localhost)')

  const status = await getWebPushStatus()
  if (!status.vapid_public_key?.trim()) {
    throw new Error(
      'مفاتيح VAPID غير مضبوطة على الخادم. على السيرفر: php artisan webpush:generate-vapid-keys ثم php artisan config:clear — أو عيّن VAPID_PUBLIC_KEY وVAPID_PRIVATE_KEY وVAPID_SUBJECT في .env',
    )
  }

  let permission = Notification.permission
  if (permission === 'default')
    permission = await Notification.requestPermission()
  if (permission !== 'granted')
    throw new Error('تم رفض إذن الإشعارات. اسمح بالإشعارات من أيقونة القفل بجانب العنوان ثم أعد المحاولة.')

  const registration = await getReadyWebPushRegistration()

  // تنظيف أي اشتراك قديم قد يتعارض (scope تغيّرت أو VAPID key اختلف)
  const existingBeforeSubscribe = await registration.pushManager.getSubscription()
  if (existingBeforeSubscribe) {
    try { await existingBeforeSubscribe.unsubscribe() }
    catch { /* ignore — نكمل ونحاول Subscribe جديد */ }
  }

  let subscription: PushSubscription
  let appKey: Uint8Array
  try {
    appKey = urlBase64ToUint8Array(status.vapid_public_key.trim())
  }
  catch {
    throw new Error('مفتاح VAPID العام من الخادم غير صالح. نفّذ php artisan webpush:generate-vapid-keys --force أو حدّث المفاتيح في .env')
  }
  try {
    subscription = await registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: appKey,
    })
  }
  catch (pushErr: any) {
    // إذا فشل للمرة الأولى: نحاول مرة ثانية بعد تأخير قصير (FCM يرفض أحياناً الأول)
    await new Promise(r => setTimeout(r, 1200))
    subscription = await registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: appKey,
    })
  }

  const subscriptionJson = subscription.toJSON() as {
    endpoint: string
    keys?: { p256dh?: string; auth?: string }
  }

  const p256dh = subscriptionJson.keys?.p256dh ?? ''
  const auth = subscriptionJson.keys?.auth ?? ''
  if (!subscriptionJson.endpoint || !p256dh || !auth)
    throw new Error('فشل قراءة مفاتيح الاشتراك من المتصفح. جرّب تحديث الصفحة أو متصفحاً آخر.')

  await jsonFetch('/user-profile/push/subscribe', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      endpoint: subscriptionJson.endpoint,
      keys: {
        p256dh,
        auth,
      },
      /* يتوافق مع عمود content_encoding وحزمة minishlink */
      contentEncoding: 'aes128gcm',
    }),
  })
}

/** إزالة الاشتراك من الخادم والمتصفح — تنظيف كل الـ registrations */
export async function disableWebPushFromBrowser(): Promise<void> {
  if (!('serviceWorker' in navigator) || !('PushManager' in window))
    throw new Error('Web Push not supported in this browser')

  // مسح كل الاشتراكات من كل الـ registrations (نظّف من تجارب scope قديمة)
  const allRegs = await navigator.serviceWorker.getRegistrations()
  for (const reg of allRegs) {
    try {
      const sub = await reg.pushManager.getSubscription()
      if (sub) {
        const endpoint = (sub.toJSON() as { endpoint?: string }).endpoint
        if (endpoint) {
          await jsonFetch('/user-profile/push/unsubscribe', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ endpoint }),
          }).catch(() => {})
        }
        await sub.unsubscribe()
      }
    }
    catch { /* ignore */ }
  }
}

export async function sendWebPushTestNotification(): Promise<void> {
  await jsonFetch('/user-profile/push/test', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({}),
  })
}

/** هل يوجد اشتراك Push فعلي في هذا المتصفح */
export async function browserHasLocalPushSubscription(): Promise<boolean> {
  try {
    if (!('serviceWorker' in navigator) || !('PushManager' in window))
      return false
    const allRegs = await navigator.serviceWorker.getRegistrations()
    for (const reg of allRegs) {
      try {
        if (await reg.pushManager.getSubscription())
          return true
      }
      catch { /* ignore */ }
    }
    return false
  }
  catch {
    return false
  }
}
