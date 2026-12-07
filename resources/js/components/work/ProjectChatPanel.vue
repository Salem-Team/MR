<script setup lang="ts">
import axios from 'axios'
import type Echo from 'laravel-echo'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import { type ProjectChatRoomPayload, createProjectChatEcho } from '@/projectChatEcho'
import { rememberProjectChatPath } from '@/utils/lastProjectChatStorage'

export interface ChatMessage {
  id: number
  user_id: number
  user: { id: number; name: string; profile_picture?: string | null } | null
  type: string
  body: string | null
  meta: { lat?: number; lng?: number; label?: string } | null
  file: { url: string; original_filename: string | null; mime_type: string | null; size: number | null } | null
  edited_at: string | null
  created_at: string | null
  receipts: { delivered_to_all: boolean; seen_by_all: boolean } | null
}

const props = defineProps<{
  projectId: number
  currentUserId: number
}>()

const { smAndDown, mobile } = useDisplay()

const baseUrl = () => `/work/projects/${props.projectId}/chat`

const messages = ref<ChatMessage[]>([])
const loading = ref(false)
const loadingOlder = ref(false)
const hasMoreOlder = ref(true)
const pollTimer = ref<ReturnType<typeof setInterval> | null>(null)
let pollTick = 0
/** مع Reverb: التحديث بالحدث فقط؛ بدون WebSocket استطلاع احتياطي بطيء (5 د). */
const echoRealtimeActive = ref(false)
const CHAT_FALLBACK_POLL_MS = 300000

function schedulePollTimer(): void {
  if (pollTimer.value != null) {
    clearInterval(pollTimer.value)
    pollTimer.value = null
  }
  if (document.hidden || echoRealtimeActive.value)
    return
  pollTimer.value = setInterval(() => void pollNew(), CHAT_FALLBACK_POLL_MS)
}

/** إيقاف المؤقت عند إخفاء التبويب يقلّل طلبات السيرفر واستهلاك البطارية. */
function syncPollTimerWithVisibility(): void {
  if (document.hidden) {
    if (pollTimer.value != null) {
      clearInterval(pollTimer.value)
      pollTimer.value = null
    }
  }
  else {
    schedulePollTimer()
    void pollNew()
  }
}

let chatEcho: Echo | null = null

let scrollRaf: number | null = null
let loadOlderCooldownUntil = 0
const scrollEl = ref<HTMLElement | null>(null)
const atBottom = ref(true)
const typingNames = ref<string[]>([])
const inputText = ref('')
const sending = ref(false)
const editDialog = ref(false)
const editBody = ref('')
const editTargetId = ref<number | null>(null)
const pendingFile = ref<{
  file: File
  type: 'image' | 'video' | 'audio' | 'file'
  previewUrl: string | null
  waveformPeaks?: number[] | null
} | null>(null)
const pendingCaption = ref('')
const recordState = ref<'idle' | 'recording'>('idle')
const mediaRecorder = ref<MediaRecorder | null>(null)
const recordChunks = ref<BlobPart[]>([])
const recordingBarHeights = ref<number[]>(Array.from({ length: 36 }, () => 6))
let recordAudioContext: AudioContext | null = null
let recordAnalyser: AnalyserNode | null = null
let recordRafId: number | null = null
let recordSourceNode: MediaStreamAudioSourceNode | null = null

const lightboxOpen = ref(false)
const lightboxType = ref<'image' | 'video'>('image')
const lightboxUrl = ref('')
const cameraOpen = ref(false)
const cameraMode = ref<'photo' | 'video'>('photo')
const cameraVideoRef = ref<HTMLVideoElement | null>(null)
let cameraStream: MediaStream | null = null
let cameraVideoRecorder: MediaRecorder | null = null
const cameraRecording = ref(false)
const cameraChunks: BlobPart[] = []

const errorBanner = ref('')

const cameraPhotoInput = ref<HTMLInputElement | null>(null)
const cameraVideoInput = ref<HTMLInputElement | null>(null)
const filePickerInput = ref<HTMLInputElement | null>(null)

let typingDebounce: ReturnType<typeof setTimeout> | null = null
let lastTypingSent = 0

const sortedMessages = computed(() => [...messages.value].sort((a, b) => a.id - b.id))

const maxId = computed(() => {
  if (!messages.value.length)
    return 0
  return Math.max(...messages.value.map(m => m.id))
})

const minId = computed(() => {
  if (!messages.value.length)
    return 0
  return Math.min(...messages.value.map(m => m.id))
})

function showAvatarFor(index: number): boolean {
  const list = sortedMessages.value
  const m = list[index]
  if (!m)
    return true
  if (index === 0)
    return true
  const prev = list[index - 1]
  if (!prev || prev.user_id !== m.user_id)
    return true
  const t1 = m.created_at ? new Date(m.created_at).getTime() : 0
  const t0 = prev.created_at ? new Date(prev.created_at).getTime() : 0
  return t1 - t0 > 5 * 60 * 1000
}

function scrollToBottom(smooth = true) {
  nextTick(() => {
    const el = scrollEl.value
    if (!el)
      return
    el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' })
  })
}

function onScroll() {
  if (scrollRaf != null)
    return
  scrollRaf = requestAnimationFrame(() => {
    scrollRaf = null
    const el = scrollEl.value
    if (!el)
      return
    const gap = el.scrollHeight - el.scrollTop - el.clientHeight
    atBottom.value = gap < (mobile.value ? 100 : 80)
    if (
      el.scrollTop < 72
      && hasMoreOlder.value
      && !loadingOlder.value
      && messages.value.length
      && Date.now() > loadOlderCooldownUntil
    ) {
      loadOlderCooldownUntil = Date.now() + 600
      void loadOlder()
    }
  })
}

async function loadInitial() {
  loading.value = true
  errorBanner.value = ''
  try {
    const { data } = await axios.get(`${baseUrl()}/messages`, {
      params: { per_page: 50 },
      headers: { Accept: 'application/json' },
    })
    messages.value = [...(data.messages || [])]
    typingNames.value = (data.typing || []).map((t: { name: string }) => t.name)
    await postReadState()
    scrollToBottom(false)
  }
  catch (e: unknown) {
    errorBanner.value = extractErr(e)
  }
  finally {
    loading.value = false
  }
}

async function loadOlder() {
  if (!minId.value || loadingOlder.value)
    return
  loadingOlder.value = true
  const el = scrollEl.value
  const prevHeight = el?.scrollHeight ?? 0
  try {
    const { data } = await axios.get(`${baseUrl()}/messages`, {
      params: { before_id: minId.value, per_page: 30 },
      headers: { Accept: 'application/json' },
    })
    const older = data.messages || []
    if (older.length < 30)
      hasMoreOlder.value = false
    const existing = new Set(messages.value.map(m => m.id))
    const merged = [...older.filter((m: ChatMessage) => !existing.has(m.id)), ...messages.value]
    messages.value = merged
    await nextTick()
    if (el)
      el.scrollTop = el.scrollHeight - prevHeight
  }
  catch {
    /* ignore */
  }
  finally {
    loadingOlder.value = false
  }
}

async function pollNew() {
  if (document.hidden)
    return
  const after = maxId.value
  pollTick += 1
  try {
    const { data } = await axios.get(`${baseUrl()}/messages`, {
      params: {
        after_id: after,
        per_page: 50,
        delivered_up_to: after,
        // كل طلب ثانٍ: تقليل قراءة كاش الكتابة على السيرفر
        skip_typing: pollTick % 2 === 0 ? 1 : 0,
      },
      headers: { Accept: 'application/json' },
    })
    const incoming = data.messages || []
    if (incoming.length) {
      const existing = new Set(messages.value.map(m => m.id))
      const merged = [...messages.value]
      for (const m of incoming) {
        if (!existing.has(m.id))
          merged.push(m)
      }

      messages.value = merged
      if (atBottom.value)
        scrollToBottom(true)
    }
    if (pollTick % 2 !== 0)
      typingNames.value = (data.typing || []).map((t: { name: string }) => t.name)
  }
  catch {
    /* silent poll */
  }
}

async function postReadState() {
  const id = maxId.value
  if (!id)
    return
  try {
    await axios.post(
      `${baseUrl()}/state`,
      { last_read_message_id: id, last_delivered_message_id: id },
      { headers: { Accept: 'application/json' } },
    )
  }
  catch {
    /* ignore */
  }
}

watch(atBottom, (v) => {
  if (v)
    void postReadState()
})

function extractErr(e: unknown): string {
  const ax = e as { response?: { data?: { message?: string } } }
  return ax?.response?.data?.message || 'تعذر تحميل المحادثة.'
}

function scheduleTypingPing() {
  if (typingDebounce)
    clearTimeout(typingDebounce)
  typingDebounce = setTimeout(() => {
    const now = Date.now()
    if (now - lastTypingSent < 2500)
      return
    lastTypingSent = now
    void axios.post(`${baseUrl()}/typing`, {}, { headers: { Accept: 'application/json' } }).catch(() => {})
  }, 400)
}

async function sendText() {
  const t = inputText.value.trim()
  if (!t || sending.value)
    return
  sending.value = true
  errorBanner.value = ''
  try {
    const { data } = await axios.post(
      `${baseUrl()}/messages`,
      { type: 'text', body: t },
      { headers: { Accept: 'application/json' } },
    )
    messages.value.push(data.message)
    inputText.value = ''
    await postReadState()
    scrollToBottom(true)
  }
  catch (e: unknown) {
    errorBanner.value = extractErr(e)
  }
  finally {
    sending.value = false
  }
}

function openEdit(m: ChatMessage) {
  if (m.user_id !== props.currentUserId || m.type !== 'text')
    return
  editTargetId.value = m.id
  editBody.value = m.body || ''
  editDialog.value = true
}

async function saveEdit() {
  if (!editTargetId.value)
    return
  try {
    const { data } = await axios.patch(
      `${baseUrl()}/messages/${editTargetId.value}`,
      { body: editBody.value },
      { headers: { Accept: 'application/json' } },
    )
    const idx = messages.value.findIndex(x => x.id === editTargetId.value)
    if (idx >= 0)
      messages.value[idx] = data.message
    editDialog.value = false
  }
  catch (e: unknown) {
    errorBanner.value = extractErr(e)
  }
}

async function removeMessage(m: ChatMessage) {
  if (m.user_id !== props.currentUserId)
    return
  if (!window.confirm('حذف هذه الرسالة؟'))
    return
  try {
    await axios.delete(`${baseUrl()}/messages/${m.id}`, { headers: { Accept: 'application/json' } })
    messages.value = messages.value.filter(x => x.id !== m.id)
  }
  catch (e: unknown) {
    errorBanner.value = extractErr(e)
  }
}

function onPickCameraPhoto() {
  void openCamera('photo')
}
function onPickCameraVideo() {
  void openCamera('video')
}
function onPickGalleryPhoto() {
  cameraPhotoInput.value?.click()
}
function onPickGalleryVideo() {
  cameraVideoInput.value?.click()
}
function onPickFiles() {
  filePickerInput.value?.click()
}

function onFilePickerChange(ev: Event) {
  const input = ev.target as HTMLInputElement
  const f = input.files?.[0]
  if (!f)
    return
  let t: 'image' | 'video' | 'audio' | 'file' = 'file'
  if (f.type.startsWith('image/'))
    t = 'image'
  else if (f.type.startsWith('video/'))
    t = 'video'
  else if (f.type.startsWith('audio/'))
    t = 'audio'
  onFileInputChange(ev, t)
}

function onFileInputChange(ev: Event, captureType: 'image' | 'video' | 'audio' | 'file') {
  const input = ev.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file)
    return
  let previewUrl: string | null = null
  if (file.type.startsWith('image/'))
    previewUrl = URL.createObjectURL(file)
  if (file.type.startsWith('video/'))
    previewUrl = URL.createObjectURL(file)
  pendingFile.value = { file, type: captureType, previewUrl }
  pendingCaption.value = ''
}

async function confirmPendingUpload() {
  if (!pendingFile.value)
    return
  sending.value = true
  errorBanner.value = ''
  const fd = new FormData()
  fd.append('type', pendingFile.value.type)
  fd.append('file', pendingFile.value.file)
  if (pendingCaption.value.trim())
    fd.append('caption', pendingCaption.value.trim())
  try {
    const { data } = await axios.post(`${baseUrl()}/upload`, fd, {
      headers: { 'Accept': 'application/json', 'Content-Type': 'multipart/form-data' },
    })
    messages.value.push(data.message)
    if (pendingFile.value.previewUrl)
      URL.revokeObjectURL(pendingFile.value.previewUrl)
    pendingFile.value = null
    await postReadState()
    scrollToBottom(true)
  }
  catch (e: unknown) {
    errorBanner.value = extractErr(e)
  }
  finally {
    sending.value = false
  }
}

function cancelPending() {
  if (pendingFile.value?.previewUrl)
    URL.revokeObjectURL(pendingFile.value.previewUrl)
  pendingFile.value = null
}

function stopRecordVisualization() {
  if (recordRafId != null) {
    cancelAnimationFrame(recordRafId)
    recordRafId = null
  }
  recordSourceNode?.disconnect()
  recordSourceNode = null
  recordAnalyser = null
  if (recordAudioContext && recordAudioContext.state !== 'closed')
    void recordAudioContext.close()

  recordAudioContext = null
}

function tickRecordVisualization() {
  if (!recordAnalyser)
    return
  const bins = recordAnalyser.frequencyBinCount
  const data = new Uint8Array(bins)
  recordAnalyser.getByteFrequencyData(data)
  const bars = recordingBarHeights.value.length
  const step = Math.max(1, Math.floor(bins / bars))
  const next: number[] = []
  for (let i = 0; i < bars; i++) {
    let s = 0
    for (let j = 0; j < step; j++) s += data[i * step + j] ?? 0
    const avg = s / step / 255
    next.push(Math.max(4, 6 + avg * 42))
  }
  recordingBarHeights.value = next
  recordRafId = requestAnimationFrame(tickRecordVisualization)
}

async function buildWaveformPeaks(file: File): Promise<number[]> {
  try {
    const ctx = new AudioContext()
    const buf = await file.arrayBuffer()
    const audioBuf = await ctx.decodeAudioData(buf.slice(0))
    const ch = audioBuf.getChannelData(0)
    const bars = 48
    const step = Math.max(1, Math.floor(ch.length / bars))
    const peaks: number[] = []
    for (let i = 0; i < bars; i++) {
      let m = 0
      for (let j = 0; j < step; j++) {
        const v = Math.abs(ch[i * step + j] ?? 0)
        if (v > m)
          m = v
      }
      peaks.push(Math.max(0.05, m))
    }
    await ctx.close()
    return peaks
  }
  catch {
    return Array.from({ length: 32 }, () => 0.15)
  }
}

function stopCameraStream() {
  cameraStream?.getTracks().forEach(t => t.stop())
  cameraStream = null
  if (cameraVideoRecorder && cameraVideoRecorder.state !== 'inactive') {
    try {
      cameraVideoRecorder.stop()
    }
    catch { /* ignore */ }
  }
  cameraVideoRecorder = null
  cameraRecording.value = false
  cameraChunks.length = 0
}

function openLightbox(type: 'image' | 'video', url: string) {
  lightboxType.value = type
  lightboxUrl.value = url
  lightboxOpen.value = true
}

function closeLightbox() {
  lightboxOpen.value = false
  lightboxUrl.value = ''
}

async function openCamera(mode: 'photo' | 'video') {
  errorBanner.value = ''
  cameraMode.value = mode
  stopCameraStream()
  if (!navigator.mediaDevices?.getUserMedia) {
    errorBanner.value = 'الكاميرا غير متاحة — جرّب المعرض من الجهاز.'
    if (mode === 'photo')
      cameraPhotoInput.value?.click()
    else cameraVideoInput.value?.click()
    return
  }
  try {
    cameraStream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
      audio: mode === 'video',
    })
    cameraOpen.value = true
    await nextTick()
    const el = cameraVideoRef.value
    if (el) {
      el.srcObject = cameraStream
      await el.play().catch(() => {})
    }
  }
  catch {
    errorBanner.value = 'تعذر فتح الكاميرا — تحقق من الأذونات.'
    if (mode === 'photo')
      cameraPhotoInput.value?.click()
    else cameraVideoInput.value?.click()
  }
}

function closeCamera() {
  cameraOpen.value = false
  stopCameraStream()
}

function captureCameraPhoto() {
  const video = cameraVideoRef.value
  if (!video || !cameraStream)
    return
  const w = video.videoWidth
  const h = video.videoHeight
  if (!w || !h)
    return
  const canvas = document.createElement('canvas')
  canvas.width = w
  canvas.height = h
  const cx = canvas.getContext('2d')
  if (!cx)
    return
  cx.drawImage(video, 0, 0, w, h)
  canvas.toBlob((blob) => {
    if (!blob)
      return
    const file = new File([blob], `camera-${Date.now()}.jpg`, { type: 'image/jpeg' })
    const previewUrl = URL.createObjectURL(blob)
    pendingFile.value = { file, type: 'image', previewUrl }
    pendingCaption.value = ''
    closeCamera()
  }, 'image/jpeg', 0.92)
}

function toggleCameraVideoRecord() {
  if (!cameraStream)
    return
  if (cameraRecording.value) {
    cameraVideoRecorder?.stop()
    return
  }
  cameraChunks.length = 0
  const mr = new MediaRecorder(cameraStream, { mimeType: MediaRecorder.isTypeSupported('video/webm;codecs=vp9') ? 'video/webm;codecs=vp9' : 'video/webm' })
  cameraVideoRecorder = mr
  mr.ondataavailable = (e) => {
    if (e.data.size)
      cameraChunks.push(e.data)
  }
  mr.onstop = () => {
    cameraRecording.value = false
    cameraVideoRecorder = null
    const blob = new Blob(cameraChunks, { type: mr.mimeType || 'video/webm' })
    cameraChunks.length = 0
    if (blob.size < 32) {
      closeCamera()
      return
    }
    const file = new File([blob], `clip-${Date.now()}.webm`, { type: blob.type })
    const previewUrl = URL.createObjectURL(blob)
    pendingFile.value = { file, type: 'video', previewUrl }
    pendingCaption.value = ''
    closeCamera()
  }
  mr.start(200)
  cameraRecording.value = true
}

function getNavigatorConnection(): EventTarget | null {
  const nav = navigator as Navigator & { connection?: EventTarget }
  return nav.connection ?? null
}

function onNetworkConnectionChange(): void {
  if (!echoRealtimeActive.value)
    schedulePollTimer()
}

async function sendLocation() {
  if (!navigator.geolocation) {
    errorBanner.value = 'المتصفح لا يدعم تحديد الموقع.'
    return
  }
  sending.value = true
  errorBanner.value = ''
  navigator.geolocation.getCurrentPosition(
    async (pos) => {
      const lat = pos.coords.latitude
      const lng = pos.coords.longitude
      const label = window.prompt('وصف الموقع (اختياري):') || undefined
      try {
        const { data } = await axios.post(
          `${baseUrl()}/messages`,
          { type: 'location', meta: { lat, lng, label } },
          { headers: { Accept: 'application/json' } },
        )
        messages.value.push(data.message)
        await postReadState()
        scrollToBottom(true)
      }
      catch (e: unknown) {
        errorBanner.value = extractErr(e)
      }
      finally {
        sending.value = false
      }
    },
    () => {
      errorBanner.value = 'تعذر الحصول على الموقع. تأكد من أذونات المتصفح.'
      sending.value = false
    },
    { enableHighAccuracy: true, timeout: 15000 },
  )
}

async function toggleVoiceRecord() {
  if (recordState.value === 'recording') {
    stopRecordVisualization()
    mediaRecorder.value?.stop()
    return
  }
  errorBanner.value = ''
  if (!navigator.mediaDevices?.getUserMedia) {
    errorBanner.value = 'التسجيل الصوتي غير مدعوم في هذا المتصفح.'
    return
  }
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    recordChunks.value = []
    try {
      recordAudioContext = new AudioContext()
      recordSourceNode = recordAudioContext.createMediaStreamSource(stream)
      recordAnalyser = recordAudioContext.createAnalyser()
      recordAnalyser.fftSize = 256
      recordAnalyser.smoothingTimeConstant = 0.65
      recordSourceNode.connect(recordAnalyser)
      tickRecordVisualization()
    }
    catch {
      stopRecordVisualization()
    }

    const mr = new MediaRecorder(stream)
    mediaRecorder.value = mr
    mr.ondataavailable = (e) => {
      if (e.data.size)
        recordChunks.value.push(e.data)
    }
    mr.onstop = () => {
      stopRecordVisualization()
      stream.getTracks().forEach(t => t.stop())
      const blob = new Blob(recordChunks.value, { type: mr.mimeType || 'audio/webm' })
      recordChunks.value = []
      mediaRecorder.value = null
      recordState.value = 'idle'
      if (blob.size < 16)
        return
      const file = new File([blob], `voice-${Date.now()}.webm`, { type: blob.type })
      const previewUrl = URL.createObjectURL(blob)
      pendingFile.value = { file, type: 'audio', previewUrl, waveformPeaks: null }
      pendingCaption.value = ''
      void buildWaveformPeaks(file).then((peaks) => {
        if (pendingFile.value?.file === file)
          pendingFile.value.waveformPeaks = peaks
      })
    }
    mr.start(120)
    recordState.value = 'recording'
  }
  catch {
    stopRecordVisualization()
    errorBanner.value = 'تعذر الوصول للميكروفون.'
    recordState.value = 'idle'
  }
}

function formatTime(iso: string | null) {
  if (!iso)
    return ''
  const d = new Date(iso)
  return d.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' })
}

function mapsUrl(m: ChatMessage) {
  const lat = m.meta?.lat
  const lng = m.meta?.lng
  if (lat == null || lng == null)
    return '#'
  return `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=16/${lat}/${lng}`
}

function formatFileSize(bytes: number | null): string {
  if (bytes == null || bytes <= 0)
    return ''
  if (bytes < 1024)
    return `${bytes} بايت`
  if (bytes < 1024 * 1024)
    return `${(bytes / 1024).toFixed(bytes < 10_240 ? 1 : 0)} ك.ب`
  return `${(bytes / (1024 * 1024)).toFixed(1)} م.ب`
}

function fileAttachmentIcon(mime: string | null): string {
  if (!mime)
    return 'tabler-file'
  if (mime.includes('pdf'))
    return 'tabler-file-type-pdf'
  if (mime.includes('spreadsheet') || mime.includes('excel') || mime === 'text/csv')
    return 'tabler-file-spreadsheet'
  if (mime.includes('word') || mime.includes('officedocument.wordprocessing'))
    return 'tabler-file-type-doc'
  if (mime.includes('zip') || mime.includes('rar') || mime.includes('7z'))
    return 'tabler-file-zip'
  if (mime.startsWith('text/'))
    return 'tabler-file-text'
  if (mime.startsWith('audio/'))
    return 'tabler-file-music'
  return 'tabler-file'
}

onMounted(() => {
  rememberProjectChatPath(props.projectId)
  void loadInitial()
  syncPollTimerWithVisibility()
  const conn = getNavigatorConnection()
  conn?.addEventListener?.('change', onNetworkConnectionChange)
  document.addEventListener('visibilitychange', onVis)

  chatEcho = createProjectChatEcho()
  if (chatEcho) {
    const channel = chatEcho.private(`project-chat.${props.projectId}`)
    channel.subscribed(() => {
      echoRealtimeActive.value = true
      schedulePollTimer()
    })
    channel.listen('.room.updated', (data: ProjectChatRoomPayload) => {
      if (data.type === 'deleted' && data.message_id != null) {
        messages.value = messages.value.filter(m => m.id !== Number(data.message_id))
        return
      }
      void pollNew()
    })
  }
})

onBeforeUnmount(() => {
  if (pollTimer.value != null) {
    clearInterval(pollTimer.value)
    pollTimer.value = null
  }
  if (scrollRaf != null)
    cancelAnimationFrame(scrollRaf)
  document.removeEventListener('visibilitychange', onVis)
  cancelPending()
  stopRecordVisualization()
  closeCamera()

  try {
    if (chatEcho) {
      chatEcho.leave(`project-chat.${props.projectId}`)
      chatEcho.disconnect()
    }
  }
  catch {
    /* ignore */
  }
  chatEcho = null
  echoRealtimeActive.value = false
})

function onVis() {
  syncPollTimerWithVisibility()
}
</script>

<template>
  <VCard class="project-chat-panel d-flex flex-column" elevation="0" dir="rtl" rounded="xl" border>
    <VCardTitle
      class="d-flex align-center gap-2 flex-wrap chat-card-title chat-panel-header"
      :class="mobile ? 'pa-3 flex-column align-stretch' : 'pa-4'"
    >
      <div class="d-flex align-center gap-2 flex-wrap flex-grow-1 chat-title-inner">
        <VAvatar color="primary" variant="tonal" :size="mobile ? 40 : 44" rounded="lg">
          <VIcon icon="tabler-messages" size="22" />
        </VAvatar>
        <div class="d-flex flex-column min-w-0">
          <span :class="mobile ? 'text-subtitle-1 font-weight-bold' : 'text-h6'">محادثة المشروع</span>
          <span v-if="!mobile" class="text-caption text-medium-emphasis">ملفات ووسائط مشفّرة بصلاحيات المشروع</span>
        </div>
        <VChip size="small" variant="tonal" color="primary" class="ms-sm-2 align-self-start">
          أعضاء المشروع فقط
        </VChip>
      </div>
    </VCardTitle>
    <VCardSubtitle
      v-if="!mobile"
      class="px-4 pb-0 text-body-2 text-medium-emphasis"
    >
      مزامنة تلقائية تُضبط حسب سرعة الشبكة (4G أسرع، 2G أهدأ). الكاميرا والميكروفون والموقع من المتصفح (أذونات الجهاز).
    </VCardSubtitle>
    <VCardSubtitle
      v-else
      class="px-3 pb-0 text-caption text-medium-emphasis"
    >
      مزامنة ذكية حسب الشبكة • كاميرا / صوت / موقع
    </VCardSubtitle>
    <VDivider />
    <VSheet
      v-if="recordState === 'recording'"
      border
      rounded="lg"
      class="mx-3 mt-2 pa-3 d-flex flex-wrap align-center gap-3 recording-live-sheet"
    >
      <div class="d-flex align-end gap-1 flex-grow-1 voice-bars-live" style="min-height: 44px;">
        <span
          v-for="(h, bi) in recordingBarHeights"
          :key="bi"
          class="voice-bar-live"
          :style="{ height: `${h}px` }"
        />
      </div>
      <div class="d-flex align-center gap-2">
        <span class="text-error text-body-2 font-weight-bold">تسجيل…</span>
        <VBtn color="error" variant="flat" size="small" prepend-icon="tabler-player-stop" @click="toggleVoiceRecord">
          إيقاف ومعاينة
        </VBtn>
      </div>
    </VSheet>
    <VAlert
      v-if="errorBanner"
      type="warning"
      variant="tonal"
      class="ma-3"
      closable
      @click:close="errorBanner = ''"
    >
      {{ errorBanner }}
    </VAlert>
    <div
      ref="scrollEl"
      class="chat-scroll chat-wa-bg pa-3"
      @scroll="onScroll"
    >
      <div v-if="loading" class="text-center py-8 text-medium-emphasis">
        <VProgressCircular indeterminate color="primary" />
      </div>
      <template v-else>
        <div v-if="loadingOlder" class="text-center py-2 text-caption text-medium-emphasis">
          جاري تحميل الرسائل الأقدم…
        </div>
        <div
          v-for="(m, idx) in sortedMessages"
          :key="m.id"
          class="chat-row mb-1"
          :class="m.user_id === currentUserId ? 'is-mine' : 'is-theirs'"
        >
          <div class="d-flex align-end gap-2" :class="m.user_id === currentUserId ? 'flex-row-reverse' : ''">
            <VAvatar
              v-if="showAvatarFor(idx)"
              :size="mobile ? 32 : 36"
              color="primary"
              variant="tonal"
              class="chat-avatar flex-shrink-0"
            >
              <span class="text-caption font-weight-medium">{{ m.user?.name?.charAt(0) || '؟' }}</span>
            </VAvatar>
            <div v-else class="avatar-spacer" :class="mobile ? 'avatar-spacer--sm' : ''" />
            <div class="bubble-wrap">
              <div
                class="bubble pa-3 rounded-xl chat-bubble-inner chat-bubble-rounded"
                :class="m.user_id === currentUserId ? 'chat-bubble--mine' : 'chat-bubble--theirs'"
              >
                <div v-if="showAvatarFor(idx)" class="text-caption font-weight-bold mb-2 chat-sender-name">
                  {{ m.user?.name }}
                </div>
                <template v-if="m.type === 'text'">
                  <div class="text-body-2 message-text">
                    {{ m.body }}
                  </div>
                </template>
                <template v-else-if="m.type === 'location' && m.meta">
                  <a
                    :href="mapsUrl(m)"
                    target="_blank"
                    rel="noopener"
                    class="chat-location-card text-decoration-none"
                  >
                    <div class="d-flex align-center gap-3">
                      <div class="chat-location-icon">
                        <VIcon icon="tabler-map-pin" size="22" />
                      </div>
                      <div class="min-w-0 flex-grow-1">
                        <div class="text-body-2 font-weight-medium chat-location-title">
                          {{ m.meta.label || 'فتح الموقع على الخريطة' }}
                        </div>
                        <div class="text-caption chat-location-coords">
                          {{ m.meta.lat?.toFixed(5) }}, {{ m.meta.lng?.toFixed(5) }}
                        </div>
                      </div>
                      <VIcon icon="tabler-external-link" size="18" class="flex-shrink-0 opacity-70" />
                    </div>
                  </a>
                </template>
                <template v-else-if="m.file?.url">
                  <div
                    v-if="m.type === 'image'"
                    class="chat-media-link d-block cursor-pointer"
                    role="button"
                    tabindex="0"
                    @click="openLightbox('image', m.file!.url)"
                    @keydown.enter.prevent="openLightbox('image', m.file!.url)"
                  >
                    <div class="chat-media-frame chat-media-tap-hint">
                      <VImg
                        :src="m.file.url"
                        :max-height="mobile ? 200 : 260"
                        class="chat-image"
                        cover
                        loading="lazy"
                      />
                      <div class="chat-media-zoom-hint text-caption">
                        <VIcon icon="tabler-zoom-in" size="16" class="me-1" />
                        عرض
                      </div>
                    </div>
                  </div>
                  <div
                    v-else-if="m.type === 'video'"
                    class="chat-media-frame chat-media-frame--video chat-media-tap-hint cursor-pointer"
                    role="button"
                    tabindex="0"
                    @click="openLightbox('video', m.file!.url)"
                    @keydown.enter.prevent="openLightbox('video', m.file!.url)"
                  >
                    <video
                      :src="m.file.url"
                      controls
                      playsinline
                      class="chat-video"
                      @click.stop
                    />
                    <div class="chat-video-open-fab text-caption">
                      <VIcon icon="tabler-maximize" size="18" />
                    </div>
                  </div>
                  <div v-else-if="m.type === 'audio'" class="chat-voice-bubble pa-2 rounded-xl">
                    <div class="voice-bars-static mb-2" aria-hidden="true">
                      <span
                        v-for="n in 40"
                        :key="`vb-${m.id}-${n}`"
                        class="voice-bar-static"
                        :style="{ height: `${6 + ((m.id * n * 13) % 34)}px` }"
                      />
                    </div>
                    <audio
                      :src="m.file.url"
                      controls
                      preload="metadata"
                      class="w-100 chat-audio-slim"
                    />
                  </div>
                  <a
                    v-else
                    :href="m.file.url"
                    target="_blank"
                    rel="noopener"
                    class="chat-file-tile text-decoration-none"
                  >
                    <div class="chat-file-icon-wrap">
                      <VIcon :icon="fileAttachmentIcon(m.file.mime_type)" size="26" />
                    </div>
                    <div class="min-w-0 flex-grow-1">
                      <div class="text-body-2 font-weight-medium chat-file-title text-truncate">
                        {{ m.file.original_filename || 'ملف مرفق' }}
                      </div>
                      <div v-if="formatFileSize(m.file.size)" class="text-caption chat-file-size">
                        {{ formatFileSize(m.file.size) }}
                      </div>
                    </div>
                    <VIcon icon="tabler-download" size="22" class="chat-file-dl-icon flex-shrink-0" />
                  </a>
                  <div v-if="m.body" class="text-body-2 mt-2 chat-caption-below">
                    {{ m.body }}
                  </div>
                </template>
                <div class="d-flex align-center justify-space-between flex-wrap gap-1 mt-2 pt-1 chat-msg-footer">
                  <span class="text-caption chat-time">{{ formatTime(m.created_at) }}</span>
                  <div class="d-flex align-center gap-2">
                    <span v-if="m.edited_at" class="text-caption chat-edited">تم التعديل</span>
                    <span v-if="m.user_id === currentUserId && m.receipts" class="text-caption ticks">
                      {{ m.receipts.seen_by_all ? '✓✓' : (m.receipts.delivered_to_all ? '✓✓' : '✓') }}
                    </span>
                  </div>
                </div>
              </div>
              <div
                v-if="m.user_id === currentUserId && m.type === 'text'"
                class="d-flex gap-0 justify-end mt-1 chat-msg-actions"
              >
                <VBtn
                  variant="text"
                  size="small"
                  icon="tabler-pencil"
                  class="touch-action-manipulation"
                  aria-label="تعديل الرسالة"
                  @click="openEdit(m)"
                />
                <VBtn
                  variant="text"
                  size="small"
                  color="error"
                  icon="tabler-trash"
                  class="touch-action-manipulation"
                  aria-label="حذف الرسالة"
                  @click="removeMessage(m)"
                />
              </div>
              <div
                v-else-if="m.user_id === currentUserId"
                class="d-flex gap-0 justify-end mt-1 chat-msg-actions"
              >
                <VBtn
                  variant="text"
                  size="small"
                  color="error"
                  icon="tabler-trash"
                  class="touch-action-manipulation"
                  aria-label="حذف الرسالة"
                  @click="removeMessage(m)"
                />
              </div>
            </div>
          </div>
        </div>
        <div v-if="typingNames.length" class="text-caption text-medium-emphasis py-2 typing-line">
          {{ typingNames.join('، ') }} يكتب…
        </div>
      </template>
    </div>
    <VDivider />
    <VCardActions
      class="flex-column align-stretch gap-2 chat-composer"
      :class="mobile ? 'pa-2 pb-3' : 'pa-3'"
    >
      <!-- شاشات صغيرة: قائمة مرفقات لتفادي ازدحام الشريط -->
      <VMenu v-if="smAndDown" location="top end">
        <template #activator="{ props: menuProps }">
          <VBtn
            v-bind="menuProps"
            block
            variant="tonal"
            color="primary"
            prepend-icon="tabler-paperclip"
            class="touch-action-manipulation"
          >
            مرفقات ووسائط
          </VBtn>
        </template>
        <VList density="comfortable" class="py-1 chat-attach-menu-list" min-width="240">
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-camera"
            title="صورة — كاميرا مباشرة"
            @click="onPickCameraPhoto"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-photo"
            title="صورة — من المعرض"
            @click="onPickGalleryPhoto"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-video"
            title="فيديو — تسجيل بالكاميرا"
            @click="onPickCameraVideo"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-movie"
            title="فيديو — من المعرض"
            @click="onPickGalleryVideo"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-file"
            title="ملف من الجهاز"
            @click="onPickFiles"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-microphone"
            :title="recordState === 'recording' ? 'إيقاف التسجيل' : 'رسالة صوتية'"
            :class="recordState === 'recording' ? 'text-error' : ''"
            @click="toggleVoiceRecord"
          />
          <VListItem
            class="chat-attach-menu-item"
            prepend-icon="tabler-map-pin"
            title="إرسال الموقع"
            @click="sendLocation"
          />
        </VList>
      </VMenu>
      <div v-else class="d-flex flex-wrap gap-1">
        <VBtn size="small" variant="tonal" prepend-icon="tabler-camera" class="touch-action-manipulation" @click="onPickCameraPhoto">
          كاميرا
        </VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-photo" class="touch-action-manipulation" @click="onPickGalleryPhoto">
          معرض
        </VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-video" class="touch-action-manipulation" @click="onPickCameraVideo">
          فيديو
        </VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-paperclip" class="touch-action-manipulation" @click="onPickFiles">
          ملف
        </VBtn>
        <VBtn
          size="small"
          variant="tonal"
          class="touch-action-manipulation"
          :color="recordState === 'recording' ? 'error' : undefined"
          prepend-icon="tabler-microphone"
          @click="toggleVoiceRecord"
        >
          {{ recordState === 'recording' ? 'إيقاف وإرسال' : 'صوت' }}
        </VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-map-pin" class="touch-action-manipulation" @click="sendLocation">
          موقع
        </VBtn>
      </div>
      <input
        ref="cameraPhotoInput"
        type="file"
        accept="image/*"
        capture="environment"
        class="d-none"
        @change="onFileInputChange($event, 'image')"
      >
      <input
        ref="cameraVideoInput"
        type="file"
        accept="video/*"
        capture="environment"
        class="d-none"
        @change="onFileInputChange($event, 'video')"
      >
      <input
        ref="filePickerInput"
        type="file"
        class="d-none"
        @change="onFilePickerChange"
      >
      <div class="d-flex gap-2 align-end">
        <VTextarea
          v-model="inputText"
          auto-grow
          rows="1"
          :max-rows="mobile ? 4 : 5"
          variant="outlined"
          density="comfortable"
          hide-details
          placeholder="اكتب رسالة…"
          class="flex-grow-1 chat-textarea"
          autocomplete="off"
          autocorrect="on"
          @update:model-value="scheduleTypingPing"
          @keydown.enter.exact.prevent="sendText"
        />
        <VBtn
          color="primary"
          :size="mobile ? 'large' : 'default'"
          icon="tabler-send"
          class="touch-action-manipulation flex-shrink-0"
          :loading="sending"
          @click="sendText"
        />
      </div>
    </VCardActions>

    <VDialog v-model="editDialog" :fullscreen="mobile" :max-width="mobile ? undefined : 480">
      <VCard>
        <VCardTitle>تعديل الرسالة</VCardTitle>
        <VCardText>
          <VTextarea v-model="editBody" rows="3" variant="outlined" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="editDialog = false">
            إلغاء
          </VBtn>
          <VBtn color="primary" @click="saveEdit">
            حفظ
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog
      :model-value="!!pendingFile"
      :fullscreen="mobile"
      :max-width="mobile ? undefined : 520"
      @update:model-value="v => { if (!v) cancelPending() }"
    >
      <VCard v-if="pendingFile" class="chat-pending-dialog" rounded="xl">
        <VCardTitle class="text-h6 pa-4 pb-2">
          معاينة قبل الإرسال
        </VCardTitle>
        <VCardText class="pa-4 pt-2">
          <VImg
            v-if="pendingFile.previewUrl && pendingFile.type === 'image'"
            :src="pendingFile.previewUrl"
            :max-height="mobile ? 240 : 300"
            class="rounded-xl chat-pending-media mb-4"
            cover
          />
          <div v-else-if="pendingFile.previewUrl && pendingFile.type === 'video'" class="chat-media-frame chat-media-frame--video mb-4">
            <video
              :src="pendingFile.previewUrl"
              controls
              playsinline
              class="chat-video"
            />
          </div>
          <VSheet
            v-else-if="pendingFile.type === 'audio'"
            border
            rounded="lg"
            class="pa-4 mb-4 chat-pending-audio-sheet"
          >
            <div class="d-flex align-center gap-3 mb-3">
              <VAvatar color="primary" variant="tonal" size="48" rounded="lg">
                <VIcon icon="tabler-microphone" size="26" />
              </VAvatar>
              <div>
                <div class="text-body-1 font-weight-medium">
                  معاينة صوتية
                </div>
                <div class="text-caption text-medium-emphasis">
                  استمع قبل الإرسال
                </div>
              </div>
            </div>
            <div v-if="pendingFile.waveformPeaks?.length" class="voice-bars-preview mb-3">
              <span
                v-for="(p, pi) in pendingFile.waveformPeaks"
                :key="pi"
                class="voice-bar-preview"
                :style="{ transform: `scaleY(${0.35 + p * 1.25})` }"
              />
            </div>
            <div v-else class="voice-bars-preview mb-3 voice-bars-preview--pulse">
              <span v-for="n in 40" :key="n" class="voice-bar-preview" />
            </div>
            <audio
              v-if="pendingFile.previewUrl"
              :src="pendingFile.previewUrl"
              controls
              class="w-100 chat-audio-slim"
            />
          </VSheet>
          <VSheet
            v-else
            border
            rounded="lg"
            class="pa-4 mb-4 d-flex align-center gap-3"
          >
            <VAvatar color="secondary" variant="tonal" size="48" rounded="lg">
              <VIcon :icon="fileAttachmentIcon(pendingFile.file.type || null)" size="26" />
            </VAvatar>
            <div class="min-w-0">
              <div class="text-body-1 font-weight-medium text-truncate">
                {{ pendingFile.file.name }}
              </div>
              <div v-if="formatFileSize(pendingFile.file.size)" class="text-caption text-medium-emphasis">
                {{ formatFileSize(pendingFile.file.size) }}
              </div>
            </div>
          </VSheet>
          <VTextField
            v-model="pendingCaption"
            label="تعليق (اختياري)"
            variant="outlined"
            density="comfortable"
            hide-details
            class="chat-pending-caption"
          />
        </VCardText>
        <VCardActions class="pa-4 pt-0 flex-wrap gap-2">
          <VSpacer />
          <VBtn variant="text" size="large" class="touch-action-manipulation" @click="cancelPending">
            إلغاء
          </VBtn>
          <VBtn color="primary" size="large" prepend-icon="tabler-send" class="touch-action-manipulation" :loading="sending" @click="confirmPendingUpload">
            إرسال
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog
      v-model="cameraOpen"
      fullscreen
      transition="dialog-bottom-transition"
      scrim="dark"
      @after-leave="stopCameraStream"
    >
      <VCard class="camera-dialog-card d-flex flex-column bg-surface" dir="rtl">
        <VToolbar density="comfortable" color="surface" flat>
          <VBtn icon="tabler-x" variant="text" aria-label="إغلاق" @click="closeCamera" />
          <VToolbarTitle class="text-subtitle-1 font-weight-bold">
            {{ cameraMode === 'photo' ? 'التقاط صورة' : 'تسجيل فيديو بالكاميرا' }}
          </VToolbarTitle>
        </VToolbar>
        <div class="camera-preview-wrap flex-grow-1 d-flex align-center justify-center pa-2">
          <video
            ref="cameraVideoRef"
            playsinline
            autoplay
            :muted="cameraMode === 'photo'"
            class="camera-preview-video rounded-lg"
          />
        </div>
        <VCardActions class="pa-4 pb-6 justify-center flex-wrap gap-4">
          <template v-if="cameraMode === 'photo'">
            <VBtn
              size="x-large"
              rounded="circle"
              color="primary"
              class="camera-shutter elevation-6"
              aria-label="التقاط"
              @click="captureCameraPhoto"
            >
              <VIcon icon="tabler-camera" size="36" />
            </VBtn>
          </template>
          <template v-else>
            <VBtn
              :color="cameraRecording ? 'error' : 'primary'"
              size="large"
              rounded="lg"
              :prepend-icon="cameraRecording ? 'tabler-player-stop' : 'tabler-video'"
              @click="toggleCameraVideoRecord"
            >
              {{ cameraRecording ? 'إيقاف وحفظ المقطع' : 'بدء التسجيل' }}
            </VBtn>
          </template>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog
      v-model="lightboxOpen"
      max-width="920"
      @click:outside="closeLightbox"
    >
      <VCard class="lightbox-card pa-2" dir="rtl" rounded="xl">
        <div class="d-flex justify-end">
          <VBtn icon="tabler-x" variant="text" aria-label="إغلاق" @click="closeLightbox" />
        </div>
        <VImg
          v-if="lightboxType === 'image' && lightboxUrl"
          :src="lightboxUrl"
          max-height="82vh"
          contain
          class="rounded-lg"
        />
        <video
          v-else-if="lightboxType === 'video' && lightboxUrl"
          :src="lightboxUrl"
          controls
          playsinline
          class="w-100 lightbox-video rounded-lg"
        />
      </VCard>
    </VDialog>
  </VCard>
</template>

<style scoped>
.min-w-0 {
  min-width: 0;
}
.project-chat-panel {
  overflow: hidden;
  max-width: 100%;
  min-width: 0;
  min-height: 0;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.06);
}
.chat-panel-header {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.08) 0%,
    rgba(var(--v-theme-surface), 0.5) 100%
  );
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.chat-title-inner {
  min-width: 0;
}
.chat-scroll {
  flex: 1 1 auto;
  min-height: clamp(220px, 36vh, 400px);
  max-height: clamp(260px, min(52vh, 520px), 680px);
  overflow-x: hidden;
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
  overscroll-behavior: contain;
  background:
    linear-gradient(180deg, rgba(var(--v-theme-surface-variant), 0.2) 0%, rgba(var(--v-theme-surface), 0.35) 100%);
}
@media (max-width: 600px) {
  .chat-scroll {
    min-height: min(52dvh, 420px);
    max-height: min(56dvh, 520px);
  }
}
.chat-composer {
  padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px)) !important;
  padding-inline: max(8px, env(safe-area-inset-left, 0px)) max(8px, env(safe-area-inset-right, 0px));
  background: rgba(var(--v-theme-surface), 0.6);
  border-top: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity) * 0.85));
  backdrop-filter: blur(8px);
}
@media (max-width: 600px) {
  .chat-composer :deep(.v-btn) {
    min-height: 44px;
    min-width: 44px;
  }
  .chat-composer .chat-textarea :deep(.v-field) {
    min-height: 44px;
  }
}
.touch-action-manipulation {
  touch-action: manipulation;
  min-height: 44px;
  min-width: 44px;
}
@media (min-width: 601px) {
  .touch-action-manipulation {
    min-height: unset;
    min-width: unset;
  }
}
.chat-attach-menu-item :deep(.v-list-item__content) {
  padding-block: 12px;
}
.chat-attach-menu-list {
  border-radius: 12px;
}
.chat-textarea :deep(textarea) {
  font-size: 1rem;
  line-height: 1.45;
}
.chat-textarea :deep(.v-field) {
  border-radius: 14px;
}
.bubble-wrap {
  max-width: 100%;
  min-width: 0;
}
.chat-bubble-inner {
  position: relative;
  transition: box-shadow 0.2s ease;
}
.chat-bubble-rounded {
  border-radius: 18px !important;
}
.chat-row.is-mine .chat-bubble-rounded {
  box-shadow: 0 3px 14px rgba(0, 0, 0, 0.14);
}
.chat-row.is-theirs .chat-bubble-rounded {
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
}
.chat-row.is-mine .bubble {
  margin-inline-start: auto;
  max-width: min(100%, 440px);
}
.chat-row.is-theirs .bubble {
  max-width: min(100%, 440px);
}
.chat-row.is-mine .chat-bubble-inner {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.12);
}
.chat-row.is-theirs .chat-bubble-inner {
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
}
@media (max-width: 600px) {
  .chat-row.is-mine .bubble,
  .chat-row.is-theirs .bubble {
    max-width: min(calc(100vw - 88px), 440px);
  }
}
.chat-sender-name {
  opacity: 0.88;
}
.chat-row.is-theirs .chat-sender-name {
  color: rgb(var(--v-theme-primary));
}
.chat-msg-footer {
  border-top: 1px solid rgba(255, 255, 255, 0.12);
}
.chat-row.is-theirs .chat-msg-footer {
  border-top-color: rgba(var(--v-border-color), calc(var(--v-border-opacity) * 0.5));
}
.chat-time,
.chat-edited {
  opacity: 0.72;
}
.chat-row.is-theirs .chat-time,
.chat-row.is-theirs .chat-edited {
  opacity: 0.65;
}
.chat-msg-actions :deep(.v-btn) {
  min-width: 44px;
  min-height: 44px;
}
@media (min-width: 601px) {
  .chat-msg-actions :deep(.v-btn) {
    min-width: 36px;
    min-height: 36px;
  }
}
.chat-location-card {
  display: block;
  padding: 12px 14px;
  border-radius: 12px;
  transition: transform 0.15s ease, background 0.15s ease;
}
.chat-row.is-mine .chat-location-card {
  background: rgba(255, 255, 255, 0.14);
  color: inherit;
  border: 1px solid rgba(255, 255, 255, 0.22);
}
.chat-row.is-theirs .chat-location-card {
  background: rgba(var(--v-theme-primary), 0.06);
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-theme-primary), 0.2);
}
.chat-location-card:active {
  transform: scale(0.99);
}
.chat-location-icon {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.chat-row.is-mine .chat-location-icon {
  background: rgba(255, 255, 255, 0.18);
}
.chat-row.is-theirs .chat-location-icon {
  background: rgba(var(--v-theme-primary), 0.12);
  color: rgb(var(--v-theme-primary));
}
.chat-location-title {
  line-height: 1.35;
}
.chat-location-coords {
  opacity: 0.75;
  margin-top: 2px;
  font-feature-settings: 'tnum';
}
.chat-media-link {
  border-radius: 12px;
  overflow: hidden;
}
.chat-media-frame {
  border-radius: 12px;
  overflow: hidden;
  line-height: 0;
  background: rgba(0, 0, 0, 0.06);
}
.chat-row.is-mine .chat-media-frame {
  background: rgba(0, 0, 0, 0.15);
}
.chat-image {
  width: 100%;
  vertical-align: middle;
}
.chat-media-frame--video .chat-video {
  display: block;
  width: 100%;
  max-height: min(48vh, 280px);
  background: #000;
}
.chat-audio-wrap {
  background: rgba(0, 0, 0, 0.06);
}
.chat-row.is-mine .chat-audio-wrap {
  background: rgba(255, 255, 255, 0.12);
}
.chat-audio {
  min-height: 40px;
}
.chat-file-tile {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: 12px;
  transition: background 0.15s ease, transform 0.12s ease;
}
.chat-row.is-mine .chat-file-tile {
  background: rgba(255, 255, 255, 0.14);
  color: inherit;
  border: 1px solid rgba(255, 255, 255, 0.2);
}
.chat-row.is-theirs .chat-file-tile {
  background: rgba(var(--v-theme-on-surface), 0.04);
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.chat-file-tile:active {
  transform: scale(0.995);
}
.chat-file-icon-wrap {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.chat-row.is-mine .chat-file-icon-wrap {
  background: rgba(255, 255, 255, 0.2);
}
.chat-row.is-theirs .chat-file-icon-wrap {
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
}
.chat-file-title {
  line-height: 1.35;
}
.chat-file-size {
  margin-top: 2px;
  opacity: 0.75;
}
.chat-file-dl-icon {
  opacity: 0.85;
}
.chat-caption-below {
  line-height: 1.45;
  opacity: 0.95;
}
.chat-avatar {
  align-self: flex-end;
}
.avatar-spacer {
  width: 36px;
  flex-shrink: 0;
}
.avatar-spacer--sm {
  width: 32px;
}
.chat-video {
  max-height: min(42vh, 260px);
  width: 100%;
}
.ticks {
  font-size: 0.7rem;
  letter-spacing: -1px;
  opacity: 0.85;
}
.message-text {
  white-space: pre-wrap;
  word-break: break-word;
  overflow-wrap: anywhere;
  line-height: 1.5;
}
.typing-line {
  animation: chat-typing-pulse 1.2s ease-in-out infinite;
  padding-inline: 4px;
}
@keyframes chat-typing-pulse {
  0%,
  100% {
    opacity: 0.55;
  }
  50% {
    opacity: 1;
  }
}
.chat-pending-media {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.chat-pending-audio-sheet {
  background: rgba(var(--v-theme-surface-variant), 0.35);
}
.chat-pending-caption :deep(.v-field) {
  border-radius: 12px;
}

.chat-wa-bg {
  background-color: rgba(var(--v-theme-surface-variant), 0.35);
  background-image:
    radial-gradient(circle at 1px 1px, rgba(0, 0, 0, 0.045) 1px, transparent 0),
    linear-gradient(180deg, rgba(var(--v-theme-surface), 0.25) 0%, rgba(var(--v-theme-surface-variant), 0.2) 100%);
  background-size: 22px 22px, 100% 100%;
}

.recording-live-sheet {
  background: rgba(var(--v-theme-error), 0.06);
  border-color: rgba(var(--v-theme-error), 0.25) !important;
}

.voice-bar-live {
  display: inline-block;
  width: 3px;
  margin: 0 1px;
  border-radius: 2px;
  background: linear-gradient(180deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.45) 100%);
  align-self: flex-end;
  transition: height 0.08s ease-out;
}

.voice-bars-static {
  display: flex;
  align-items: flex-end;
  gap: 2px;
  height: 40px;
  padding: 4px 6px;
  border-radius: 10px;
  background: rgba(0, 0, 0, 0.08);
}
.chat-row.is-mine .voice-bars-static {
  background: rgba(255, 255, 255, 0.14);
}

.voice-bar-static {
  width: 3px;
  min-height: 4px;
  border-radius: 2px;
  background: rgba(var(--v-theme-primary), 0.85);
  align-self: flex-end;
}
.chat-row.is-mine .voice-bar-static {
  background: rgba(255, 255, 255, 0.92);
}

.chat-voice-bubble {
  min-width: min(100%, 280px);
}

.chat-audio-slim {
  height: 36px;
  max-height: 40px;
}

.voice-bars-preview {
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 2px;
  height: 52px;
  padding: 8px;
  border-radius: 12px;
  background: rgba(var(--v-theme-surface-variant), 0.4);
}

.voice-bars-preview--pulse .voice-bar-preview {
  animation: voice-bar-pulse 0.9s ease-in-out infinite;
  animation-delay: calc(var(--i, 0) * 0.04s);
}

.voice-bar-preview {
  width: 3px;
  height: 18px;
  border-radius: 2px;
  background: rgb(var(--v-theme-primary));
  transform-origin: bottom center;
}

@keyframes voice-bar-pulse {
  0%,
  100% {
    opacity: 0.45;
    transform: scaleY(0.5);
  }
  50% {
    opacity: 1;
    transform: scaleY(1);
  }
}

.cursor-pointer {
  cursor: pointer;
}

.chat-media-tap-hint {
  position: relative;
}

.chat-media-zoom-hint {
  position: absolute;
  bottom: 8px;
  inset-inline-start: 8px;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.55);
  color: #fff;
  display: flex;
  align-items: center;
  pointer-events: none;
}

.chat-video-open-fab {
  position: absolute;
  top: 8px;
  inset-inline-end: 8px;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.5);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  pointer-events: none;
}

.chat-media-frame--video {
  position: relative;
}

.camera-dialog-card {
  min-height: 100dvh;
}

.camera-preview-wrap {
  background: #0a0a0a;
}

.camera-preview-video {
  max-width: 100%;
  max-height: min(72vh, 640px);
  object-fit: contain;
}

.camera-shutter {
  width: 72px !important;
  height: 72px !important;
}

.lightbox-card {
  background: rgb(var(--v-theme-surface)) !important;
}

.lightbox-video {
  max-height: 80vh;
  background: #000;
}
</style>
