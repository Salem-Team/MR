/**
 * تحديد الموقع بدقة عالية للحضور والانصراف.
 *
 * المشكلة: getCurrentPosition تُعيد أول قراءة متاحة فوراً، وغالباً تكون قراءة
 * تقريبية (شبكة/واي فاي) بدقة مئات الأمتار قبل أن تستقر قراءة الـ GPS.
 *
 * الحل: نستخدم watchPosition لجمع عدة قراءات متتالية ونختار الأدق:
 * - نُنهي مبكراً فور الوصول لدقة ممتازة (<= GOOD_ACCURACY_M).
 * - وإلا ننتظر حتى MAX_WAIT_MS ثم نُعيد أفضل قراءة تم جمعها.
 * - خطأ «غير متاح/مهلة» غالباً مؤقت (خصوصاً على اللابتوب)، فنعيد المحاولة بموقع الشبكة
 *   حتى MAX_WAIT_MS؛ رفض الإذن وحده يُنهي فوراً.
 *
 * مهم: يجب الاستدعاء مباشرة من click handler (بدون await قبله)
 * حتى تظهر نافذة إذن الموقع في المتصفح.
 */

export interface AccurateLocation {
  lat: number
  lng: number
  /** دقة القراءة بالمتر (نصف قطر الخطأ المتوقع) */
  accuracy: number
  /** نص الإحداثيات كما يتوقعه السيرفر "lat, lng" */
  location: string
}

export type GeoFailureReason = 'unsupported' | 'denied' | 'unavailable' | 'timeout'

export class GeoError extends Error {
  constructor(public reason: GeoFailureReason) {
    super(reason)
    this.name = 'GeoError'
  }
}

/** دقة تعتبر ممتازة — نتوقف فوراً عند الوصول لها */
const GOOD_ACCURACY_M = 25
/** أقصى مدة لتحسين القراءة قبل اعتماد أفضل ما وصلنا له */
const MAX_WAIT_MS = 12_000
/** مهلة كل قراءة منفردة من المتصفح */
const SINGLE_READ_TIMEOUT_MS = 5_000
/** الفاصل قبل إعادة المحاولة بعد خطأ مؤقت */
const RETRY_DELAY_MS = 1_000
/** أقصى عمر لقراءة مخزّنة تُقبل في المحاولة البديلة */
const FALLBACK_MAX_AGE_MS = 60_000

function toAccurate(position: GeolocationPosition): AccurateLocation {
  const lat = position.coords.latitude
  const lng = position.coords.longitude
  return {
    lat,
    lng,
    accuracy: Math.round(position.coords.accuracy ?? 0),
    location: `${lat.toFixed(6)}, ${lng.toFixed(6)}`,
  }
}

function mapPositionError(err: GeolocationPositionError): GeoFailureReason {
  if (err.code === err.PERMISSION_DENIED)
    return 'denied'
  if (err.code === err.TIMEOUT)
    return 'timeout'
  return 'unavailable'
}

/**
 * يجمع قراءات الموقع لعدة ثوانٍ ويُعيد الأدق.
 * يرفض بـ GeoError عند رفض الإذن أو تعذر التحديد نهائياً.
 */
export function getAccuratePosition(): Promise<AccurateLocation> {
  return new Promise<AccurateLocation>((resolve, reject) => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
      reject(new GeoError('unsupported'))
      return
    }

    let best: AccurateLocation | null = null
    let settled = false
    let watchId: number | null = null
    let fallbackWatchId: number | null = null
    let retryTimer: ReturnType<typeof setTimeout> | null = null
    let lastReason: GeoFailureReason = 'timeout'
    let deadline: ReturnType<typeof setTimeout> | null = null

    const cleanup = () => {
      if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId)
        watchId = null
      }
      if (fallbackWatchId !== null) {
        navigator.geolocation.clearWatch(fallbackWatchId)
        fallbackWatchId = null
      }
      if (retryTimer !== null) {
        clearTimeout(retryTimer)
        retryTimer = null
      }
      if (deadline !== null) {
        clearTimeout(deadline)
        deadline = null
      }
    }

    const finishSuccess = (loc: AccurateLocation) => {
      if (settled)
        return
      settled = true
      cleanup()
      resolve(loc)
    }

    const finishFailure = (reason: GeoFailureReason) => {
      if (settled)
        return
      settled = true
      cleanup()
      reject(new GeoError(reason))
    }

    deadline = setTimeout(() => {
      if (best)
        finishSuccess(best)
      else
        finishFailure(lastReason)
    }, MAX_WAIT_MS)

    const startWatch = (highAccuracy: boolean) => navigator.geolocation.watchPosition(
      (position) => {
        const loc = toAccurate(position)
        if (!best || loc.accuracy < best.accuracy)
          best = loc
        if (best.accuracy > 0 && best.accuracy <= GOOD_ACCURACY_M)
          finishSuccess(best)
      },
      (err) => {
        if (settled)
          return
        // لو سبق أن حصلنا على قراءة صالحة نُعيدها بدلاً من الفشل (والمهلة لا تقطع انتظار الأدق)
        if (best) {
          if (err.code !== err.TIMEOUT)
            finishSuccess(best)
          return
        }
        lastReason = mapPositionError(err)
        if (lastReason === 'denied') {
          finishFailure('denied')
          return
        }
        // المراقبة الدقيقة تظل تعمل، ونضيف بجانبها مراقبة بموقع الشبكة
        retryTimer ??= setTimeout(() => {
          retryTimer = null
          if (fallbackWatchId !== null)
            navigator.geolocation.clearWatch(fallbackWatchId)
          fallbackWatchId = startWatch(false)
        }, RETRY_DELAY_MS)
      },
      {
        enableHighAccuracy: highAccuracy,
        maximumAge: highAccuracy ? 0 : FALLBACK_MAX_AGE_MS,
        timeout: SINGLE_READ_TIMEOUT_MS,
      },
    )

    try {
      watchId = startWatch(true)
    }
    catch {
      finishFailure('unavailable')
    }
  })
}

/** رسالة عربية مناسبة لكل سبب فشل */
export function geoFailureMessage(err: unknown): string {
  const reason: GeoFailureReason = err instanceof GeoError ? err.reason : 'unavailable'
  switch (reason) {
    case 'unsupported':
      return 'المتصفح لا يدعم تحديد الموقع.'
    case 'denied':
      return 'لم يُسمَح بالموقع. اضغط «السماح» في نافذة المتصفح، أو فعّل الموقع من أيقونة القفل بجانب العنوان.'
    case 'timeout':
      return 'انتهت مهلة تحديد الموقع. تأكد من تفعيل GPS/خدمات الموقع وحاول مرة أخرى في مكان مكشوف.'
    default:
      return 'تعذر تحديد الموقع. شغّل الواي فاي، وتأكد أن خدمات الموقع مفعّلة للجهاز وللمتصفح نفسه من إعدادات النظام (الخصوصية ← خدمات الموقع)، ثم أعد المحاولة.'
  }
}

/** وصف مختصر لجودة الدقة لعرضه للمستخدم */
export function accuracyQualityLabel(accuracyM: number): string {
  if (accuracyM <= 0)
    return ''
  if (accuracyM <= 30)
    return `دقة ممتازة (±${Math.round(accuracyM)}م)`
  if (accuracyM <= 100)
    return `دقة جيدة (±${Math.round(accuracyM)}م)`
  return `دقة تقريبية (±${Math.round(accuracyM)}م) — للحصول على دقة أفضل فعّل GPS`
}
