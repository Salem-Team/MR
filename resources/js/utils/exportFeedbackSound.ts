/**
 * تنبيهات صوتية قصيرة لتصدير التقارير (Web Audio API — بدون ملفات خارجية).
 * قد يمنع المتصفح التشغيل حتى بعد تفاعل المستخدم؛ الاستدعاء بعد النقر/التصدير يزيد فرص النجاح.
 */

let audioCtx: AudioContext | null = null

function getAudioContext(): AudioContext | null {
  if (typeof window === 'undefined')
    return null
  try {
    if (!audioCtx)
      audioCtx = new AudioContext()
    if (audioCtx.state === 'suspended')
      void audioCtx.resume()

    return audioCtx
  }
  catch {
    return null
  }
}

/** استدعاء بعد نقر المستخدم (جرس الإشعارات) حتى يسمح المتصفح بتشغيل الأصوات. */
export function resumeNotificationAudio(): void {
  const ctx = getAudioContext()
  if (ctx && ctx.state === 'suspended')
    void ctx.resume()
}

function getMasterNodes(ctx: AudioContext): { input: GainNode; output: AudioNode } {
  const input = ctx.createGain()
  const compressor = ctx.createDynamicsCompressor()
  const limiter = ctx.createGain()
  compressor.threshold.value = -26
  compressor.knee.value = 20
  compressor.ratio.value = 4
  compressor.attack.value = 0.003
  compressor.release.value = 0.1
  limiter.gain.value = 0.95
  input.connect(compressor)
  compressor.connect(limiter)
  limiter.connect(ctx.destination)
  return { input, output: input }
}

function bellTone(
  ctx: AudioContext,
  frequency: number,
  startOffset: number,
  duration: number,
  volume = 0.11,
): void {
  const t0 = ctx.currentTime + startOffset
  const { output } = getMasterNodes(ctx)

  const oscA = ctx.createOscillator()
  const oscB = ctx.createOscillator()
  const gainA = ctx.createGain()
  const gainB = ctx.createGain()

  oscA.type = 'triangle'
  oscB.type = 'sine'
  oscA.frequency.value = frequency
  oscB.frequency.value = frequency * 2

  gainA.gain.setValueAtTime(0.0001, t0)
  gainA.gain.exponentialRampToValueAtTime(volume, t0 + 0.012)
  gainA.gain.exponentialRampToValueAtTime(0.0001, t0 + duration)

  gainB.gain.setValueAtTime(0.0001, t0)
  gainB.gain.exponentialRampToValueAtTime(volume * 0.45, t0 + 0.01)
  gainB.gain.exponentialRampToValueAtTime(0.0001, t0 + Math.max(0.04, duration - 0.015))

  oscA.connect(gainA)
  oscB.connect(gainB)
  gainA.connect(output)
  gainB.connect(output)

  oscA.start(t0)
  oscB.start(t0)
  oscA.stop(t0 + duration + 0.045)
  oscB.stop(t0 + duration + 0.04)
}

/** نغمتان منخفضتان — فشل تصدير / لا بيانات */
export function playExportErrorSound(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 300, 0, 0.13, 0.12)
  bellTone(ctx, 220, 0.16, 0.18, 0.12)
}

/** نغمة واحدة أعلى — اكتمال التصدير */
export function playExportSuccessSound(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 880, 0, 0.085, 0.105)
}

/** نبضة خفيفة — نشاط / معلومات */
export function playSoftNotificationPing(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 740, 0, 0.085, 0.1)
}

/** نغمة جرس مزدوجة — واضحة دون إزعاج */
function playChimeNotification(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 784, 0, 0.08, 0.108)
  bellTone(ctx, 988, 0.095, 0.105, 0.1)
}

/** نبضتان سريعتان — تنبيه نشيط */
function playPulseNotification(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 660, 0, 0.065, 0.103)
  bellTone(ctx, 660, 0.09, 0.065, 0.1)
}

/** نغمة عالية قصيرة — أوضح في البيئات الصاخبة */
function playBrightNotification(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 1046, 0, 0.09, 0.12)
}

/** نقرة خفيفة جداً — أقل بروزاً */
function playMinimalNotification(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 698, 0, 0.05, 0.082)
}

/**
 * نغمة «الجرس العادي» حسب اختيار المستخدم في الملف الشخصي.
 * أي قيمة غير معروفة تُعامل كـ soft.
 */
export function playInAppTonePreset(preset: string | undefined): void {
  switch (preset) {
    case 'chime':
      playChimeNotification()
      break
    case 'pulse':
      playPulseNotification()
      break
    case 'bright':
      playBrightNotification()
      break
    case 'minimal':
      playMinimalNotification()
      break
    default:
      playSoftNotificationPing()
  }
}

/** تحذير — نغمتان متوسطتان */
export function playWarningNotificationTone(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 740, 0, 0.09, 0.11)
  bellTone(ctx, 622, 0.11, 0.12, 0.106)
}

/** أولوية حرجة أو أمان — نغمتان أوضح */
export function playCriticalNotificationTone(): void {
  const ctx = getAudioContext()
  if (!ctx)
    return
  bellTone(ctx, 1174, 0, 0.095, 0.125)
  bellTone(ctx, 988, 0.12, 0.11, 0.116)
}
