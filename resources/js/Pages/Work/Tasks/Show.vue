<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, ref } from 'vue'
import axios from 'axios'
import { formatDate, formatDateTime } from '@/utils/date'
import { inertiaSameOriginHeaders, jsonInertiaFetchHeaders, readCsrfMetaContent, readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'
import {
  workTaskAttachmentToggleCompletionUrl,
  workTaskAttachmentsCollectionUrl,
  workTaskCommentsUrl,
  workTaskSubtaskAttachmentsUrl,
  workTaskSubtaskToggleUrl,
  workTaskSubtasksUrl,
  workTaskToggleCompletionUrl,
} from '@/utils/workTaskApi'
import { useDialog } from '@/composables/useDialog'
import { useTaskCompletionConfirm } from '@/composables/useTaskCompletionConfirm'
import { getBranchDisplayName, getClientDisplayName } from '@/utils/taskDisplay'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  task: {
    id: number
    can_see_task_chat?: boolean
    code: string | null
    name: string
    description: string | null
    government_entity: string | null
    city: string | null
    project: {
      id: number
      name: string
      code: string
      client: {
        id: number
        name: string | null
        company: string | null
        branch?: { id: number; name: string | null } | null
      } | null
    } | null
    assigned_to: { id: number; name: string } | null
    priority: string
    status: string
    status_label: string
    progress: number
    start_date: string | null
    due_date: string | null
    completed_at: string | null
    tags: Array<{ id: number; name: string; color: string; icon: string | null }>
    subtasks: Array<{
      id: number
      title: string
      is_completed: boolean
      assigned_to: { id: number; name: string } | null
      attachments: Array<{
        id: number
        original_filename: string
        file_size: number
        formatted_file_size?: string
        mime_type: string
        download_url: string
        view_url: string
        view_count: number
      }>
    }>
    comments: Array<{
      id: number
      content: string | null
      type: string
      user: { id: number; name: string }
      is_edited: boolean
      read_at: string | null
      location_lat: number | null
      location_lng: number | null
      location_label: string | null
      created_at: string
      created_at_12h: string
      attachments: Array<{
        id: number
        original_filename: string
        mime_type: string
        file_size: number
        type: string
        download_url: string
        view_url: string
      }>
    }>
    attachments: Array<{
      id: number
      filename: string
      original_filename: string
      file_size: number
      mime_type: string
      download_url: string
      view_url: string
      view_count: number
      is_completed: boolean
    }>
    activities: Array<{
      id: number
      action: string
      user: { id: number; name: string }
      description: string
      created_at: string
    }>
    created_at: string
    updated_at: string
  }
  /** موظفو الملف فقط (مدير المشروع + أعضاء الفريق) — لتعيين المهمة الفرعية */
  projectTeamUsers: Array<{ id: number; name: string; email: string }>
}>()

const { showAlert } = useDialog()
const { confirmCompleteTask, confirmReopenTask } = useTaskCompletionConfirm()

const page = usePage()
const authUser = computed(() => (page.props.auth as { user?: { id: number; name: string } })?.user)

const attachmentPreviewI18n = computed(() => {
  const loc = String((page.props as { locale?: string }).locale ?? '').toLowerCase()
  const en = loc.startsWith('en')
  return {
    missing: en ? 'The file is missing or was removed from storage.' : 'الملف غير متوفر أو تم حذفه من التخزين.',
    forbidden: en ? 'You are not allowed to preview this file.' : 'غير مصرح لك بمعاينة هذا الملف.',
    failed: en ? 'Preview failed. Try downloading instead.' : 'تعذر فتح المعاينة. جرّب التحميل بدلاً من ذلك.',
    network: en ? 'Could not reach the server.' : 'تعذر الاتصال بالخادم.',
    imageFailed: en ? 'Image could not be loaded.' : 'تعذر تحميل الصورة.',
  }
})

const subtaskForm = useForm({
  title: '',
  assigned_to: null as number | null,
  government_entity: '',
  city: '',
})

const isSubtaskDialogVisible = ref(false)
const chatContent = ref('')
const isSendingComment = ref(false)
/** شريط خطأ فوق مدخل الشات (مثل ProjectChatPanel) — لا يعتمد على Inertia redirect الصامت */
const chatErrorBanner = ref('')
const chatMessagesRef = ref<HTMLElement | null>(null)
const fileInputRef = ref<HTMLInputElement | null>(null)
const voiceInputRef = ref<HTMLInputElement | null>(null)
/** كاميرا الجهاز (التقاط مباشر) */
const imageCameraInputRef = ref<HTMLInputElement | null>(null)
const imageGalleryInputRef = ref<HTMLInputElement | null>(null)
const videoCameraInputRef = ref<HTMLInputElement | null>(null)
const videoGalleryInputRef = ref<HTMLInputElement | null>(null)
const isRecordingVoice = ref(false)
const voiceChunks = ref<Blob[]>([])
let mediaRecorder: MediaRecorder | null = null
let voiceRecordStartedAt = 0

const isRecordingVideo = ref(false)
const videoRecordChunks = ref<BlobPart[]>([])
let videoMediaRecorder: MediaRecorder | null = null
let videoRecordStream: MediaStream | null = null
let videoRecordMime = 'video/webm'
const COMMENT_MAX_BYTES = 100 * 1024 * 1024 // 100 MB
const attachmentTogglingId = ref<number | null>(null)
const isTogglingTaskCompletion = ref(false)
const subtaskUploadingId = ref<number | null>(null)
const subtaskFileInputs = ref<Record<number, HTMLInputElement | null>>({})

// مرفقات المهمة الأساسية: رفع مع بروجريس وإشعار
const taskAttachmentInputRef = ref<HTMLInputElement | null>(null)
const taskUploadProgress = ref(0)
const taskUploadFileName = ref('')
const taskUploading = ref(false)
const snackbar = ref(false)
const snackbarMessage = ref('')
const snackbarColor = ref<'success' | 'error'>('success')

function showToast(message: string, color: 'success' | 'error') {
  snackbarMessage.value = message
  snackbarColor.value = color
  snackbar.value = true
}

/** Preflight (HEAD) so users see a toast instead of a blank error tab when the file is missing. */
async function openAttachmentPreview(url: string, e?: MouseEvent) {
  if (
    e
    && (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0)
  )
    return

  e?.preventDefault()

  const t = attachmentPreviewI18n.value
  try {
    const res = await fetch(url, { method: 'HEAD', credentials: 'same-origin' })
    if (res.status === 404) {
      showToast(t.missing, 'error')
      return
    }
    if (res.status === 403 || res.status === 401) {
      showToast(t.forbidden, 'error')
      return
    }
    if (!res.ok) {
      showToast(t.failed, 'error')
      return
    }
    window.open(url, '_blank', 'noopener,noreferrer')
  }
  catch {
    showToast(t.network, 'error')
  }
}

function onCommentChatImageLoadError() {
  showToast(attachmentPreviewI18n.value.imageFailed, 'error')
}

function triggerTaskAttachmentUpload() {
  taskAttachmentInputRef.value?.click()
}

function uploadTaskAttachment(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file)
    return
  const taskId = props.task.id
  const url = workTaskAttachmentsCollectionUrl(taskId)
  const formData = new FormData()
  formData.append('file', file)
  taskUploading.value = true
  taskUploadFileName.value = file.name
  taskUploadProgress.value = 0

  const xhr = new XMLHttpRequest()
  const xsrf
    = readXsrfTokenFromCookie()
    || String((page.props as Record<string, unknown>).csrf_token ?? '')
    || readCsrfMetaContent()
  xhr.open('POST', url)
  xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest')
  xhr.setRequestHeader('Accept', 'application/json')
  if (xsrf)
    xhr.setRequestHeader('X-XSRF-TOKEN', xsrf)
  xhr.withCredentials = true

  xhr.upload.addEventListener('progress', (e) => {
    if (e.lengthComputable)
      taskUploadProgress.value = Math.round((e.loaded / e.total) * 100)
  })

  xhr.addEventListener('load', () => {
    taskUploading.value = false
    taskUploadProgress.value = 0
    taskUploadFileName.value = ''
    input.value = ''
    if (xhr.status >= 200 && xhr.status < 300) {
      try {
        const data = JSON.parse(xhr.responseText)
        showToast(data.message || 'تم التحميل بنجاح', 'success')
      }
      catch {
        showToast('تم التحميل بنجاح', 'success')
      }
      router.reload({ only: ['task'], preserveScroll: true })
    }
    else {
      if (xhr.status === 419) {
        showToast('انتهت الجلسة. حدّث الصفحة ثم أعد المحاولة.', 'error')
      }
      else if (xhr.status === 429) {
        showToast('طلبات كثيرة. انتظر قليلاً ثم أعد المحاولة.', 'error')
      }
      else {
        try {
          const err = JSON.parse(xhr.responseText)
          const msg = err.message || err.errors?.file?.[0] || 'حدث خطأ أثناء الرفع'
          showToast(msg, 'error')
        }
        catch {
          showToast('حدث خطأ أثناء الرفع', 'error')
        }
      }
    }
  })

  xhr.addEventListener('error', () => {
    taskUploading.value = false
    taskUploadProgress.value = 0
    taskUploadFileName.value = ''
    input.value = ''
    showToast('حدث خطأ في الاتصال. تحقق من الشبكة وحاول مرة أخرى.', 'error')
  })

  xhr.send(formData)
}

function toggleAttachmentCompletion(attachmentId: number) {
  attachmentTogglingId.value = attachmentId
  router.post(workTaskAttachmentToggleCompletionUrl(props.task.id, attachmentId), {}, {
    preserveScroll: true,
    onFinish: () => { attachmentTogglingId.value = null },
    onSuccess: () => router.reload(),
  })
}

const commentPostUrl = computed(() => workTaskCommentsUrl(props.task.id))

function xsrfForApi(): string {
  return readXsrfTokenFromCookie()
    || String((page.props as Record<string, unknown>).csrf_token ?? '')
    || readCsrfMetaContent()
}

function extractCommentErr(e: unknown): string {
  const ax = e as {
    response?: {
      status?: number
      data?: { message?: string; errors?: Record<string, string | string[]> }
    }
  }
  const d = ax?.response?.data
  if (d?.message)
    return d.message
  if (d?.errors && typeof d.errors === 'object') {
    const first = Object.values(d.errors).flat()[0]
    if (first)
      return String(first)
  }
  if (ax?.response?.status === 419)
    return 'انتهت الجلسة. حدّث الصفحة ثم أعد المحاولة.'
  if (ax?.response?.status === 403)
    return 'غير مصرح لك بإرسال رسائل في هذا الشات.'
  return 'تعذر إرسال الرسالة. تحقق من الشبكة أو حدّث الصفحة.'
}

function getReadTicks(comment: { user: { id: number }; read_at: string | null }) {
  const isMine = authUser.value && comment.user.id === authUser.value.id
  if (!isMine)
    return null
  if (comment.read_at)
    return 'read' // two blue
  return 'delivered' // two grey
}

function triggerFileAttach() { fileInputRef.value?.click() }
function triggerVoiceFileAttach() { voiceInputRef.value?.click() }
function triggerImageFromCamera() { imageCameraInputRef.value?.click() }
function triggerImageFromGallery() { imageGalleryInputRef.value?.click() }
function triggerVideoFromCamera() { videoCameraInputRef.value?.click() }
function triggerVideoFromGallery() { videoGalleryInputRef.value?.click() }

function pickSupportedVideoMime(): string {
  const candidates = [
    'video/webm;codecs=vp9,opus',
    'video/webm;codecs=vp8,opus',
    'video/webm',
    'video/mp4',
  ]
  for (const t of candidates) {
    if (typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(t))
      return t
  }
  return 'video/webm'
}

function extensionForVideoMime(mime: string): string {
  if (mime.includes('mp4'))
    return 'mp4'
  return 'webm'
}

async function sendCommentWithFormData(formData: FormData) {
  if (isSendingComment.value)
    return
  isSendingComment.value = true
  chatErrorBanner.value = ''
  try {
    await axios.post(commentPostUrl.value, formData, {
      headers: inertiaSameOriginHeaders(xsrfForApi()),
    })
    chatContent.value = ''
    await router.reload({ only: ['task'], preserveScroll: true })
    nextTick(() => {
      chatMessagesRef.value?.scrollTo({ top: chatMessagesRef.value!.scrollHeight, behavior: 'smooth' })
    })
  }
  catch (e: unknown) {
    chatErrorBanner.value = extractCommentErr(e)
  }
  finally {
    isSendingComment.value = false
  }
}

function onCommentFilesSelected(e: Event) {
  const input = e.target as HTMLInputElement
  const files = input.files
  if (!files?.length)
    return
  const formData = new FormData()
  if (chatContent.value.trim())
    formData.append('content', chatContent.value.trim())
  formData.append('type', 'file')
  for (let i = 0; i < files.length; i++) {
    if (files[i].size > COMMENT_MAX_BYTES) {
      showAlert('حجم الملف لا يجب أن يتجاوز 100 م.ب', 'error')
      input.value = ''
      return
    }
    formData.append('files[]', files[i])
  }
  sendCommentWithFormData(formData)
  input.value = ''
}

function onVoiceSelected(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file)
    return
  if (file.size > COMMENT_MAX_BYTES) {
    showAlert('حجم التسجيل لا يجب أن يتجاوز 100 م.ب', 'error')
    input.value = ''
    return
  }
  const formData = new FormData()
  if (chatContent.value.trim())
    formData.append('content', chatContent.value.trim())
  formData.append('type', 'voice')
  formData.append('voice', file)
  sendCommentWithFormData(formData)
  input.value = ''
}

function onImageSelected(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file)
    return
  if (file.size > COMMENT_MAX_BYTES) {
    showAlert('حجم الصورة لا يجب أن يتجاوز 100 م.ب', 'error')
    input.value = ''
    return
  }
  const formData = new FormData()
  if (chatContent.value.trim())
    formData.append('content', chatContent.value.trim())
  formData.append('type', 'image')
  formData.append('image', file)
  sendCommentWithFormData(formData)
  input.value = ''
}

function onVideoSelected(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file)
    return
  if (file.size > COMMENT_MAX_BYTES) {
    showAlert('حجم الفيديو لا يجب أن يتجاوز 100 م.ب', 'error')
    input.value = ''
    return
  }
  const formData = new FormData()
  if (chatContent.value.trim())
    formData.append('content', chatContent.value.trim())
  formData.append('type', 'video')
  formData.append('video', file)
  sendCommentWithFormData(formData)
  input.value = ''
}

function startVoiceRecording() {
  if (isRecordingVideo.value || isRecordingVoice.value)
    return
  voiceChunks.value = []
  navigator.mediaDevices.getUserMedia({ audio: true }).then((stream) => {
    const mime = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : 'audio/mp4'
    mediaRecorder = new MediaRecorder(stream, { mimeType: mime })
    mediaRecorder.ondataavailable = (ev) => {
      if (ev.data.size)
        voiceChunks.value.push(ev.data)
    }
    mediaRecorder.onstop = () => {
      stream.getTracks().forEach(t => t.stop())
      const durationMs = Date.now() - voiceRecordStartedAt
      const ext = mime.includes('mp4') ? 'm4a' : 'webm'
      if (voiceChunks.value.length && durationMs >= 450) {
        const blob = new Blob(voiceChunks.value, { type: mime })
        if (blob.size >= 256) {
          const formData = new FormData()
          if (chatContent.value.trim())
            formData.append('content', chatContent.value.trim())
          formData.append('type', 'voice')
          formData.append('voice', blob, `voice.${ext}`)
          sendCommentWithFormData(formData)
        }
      }
      else if (durationMs < 450) {
        showAlert('اضغط مطوّلاً على الميكروفون للتسجيل (مثل واتساب)', 'info')
      }
      voiceChunks.value = []
      mediaRecorder = null
    }
    voiceRecordStartedAt = Date.now()
    mediaRecorder.start()
    isRecordingVoice.value = true
  }).catch(() => showAlert('لا يمكن الوصول للميكروفون. تحقق من أذونات الموقع في المتصفح.', 'error'))
}

function stopVoiceRecording() {
  if (!isRecordingVoice.value || !mediaRecorder)
    return
  try {
    mediaRecorder.stop()
  }
  catch {
    /* ignore */
  }
  isRecordingVoice.value = false
}

function startVideoRecording() {
  if (isRecordingVoice.value || isRecordingVideo.value)
    return
  videoRecordChunks.value = []
  videoRecordMime = pickSupportedVideoMime()
  navigator.mediaDevices.getUserMedia({
    video: { facingMode: { ideal: 'environment' } },
    audio: true,
  }).then((stream) => {
    videoRecordStream = stream
    try {
      videoMediaRecorder = new MediaRecorder(stream, { mimeType: videoRecordMime })
    }
    catch {
      videoMediaRecorder = new MediaRecorder(stream)
    }
    videoMediaRecorder.ondataavailable = (ev) => {
      if (ev.data.size)
        videoRecordChunks.value.push(ev.data)
    }
    videoMediaRecorder.onstop = () => {
      stream.getTracks().forEach(t => t.stop())
      videoRecordStream = null
      const mr = videoMediaRecorder
      const blobType = mr?.mimeType || videoRecordMime
      const blob = new Blob(videoRecordChunks.value, { type: blobType })
      videoRecordChunks.value = []
      videoMediaRecorder = null
      isRecordingVideo.value = false
      if (blob.size < 2048) {
        showAlert('التسجيل قصير جداً.', 'info')
        return
      }
      const ext = extensionForVideoMime(blob.type || videoRecordMime)
      const formData = new FormData()
      if (chatContent.value.trim())
        formData.append('content', chatContent.value.trim())
      formData.append('type', 'video')
      formData.append('video', blob, `video-${Date.now()}.${ext}`)
      sendCommentWithFormData(formData)
    }
    videoMediaRecorder.start(200)
    isRecordingVideo.value = true
  }).catch(() => showAlert('لا يمكن فتح كاميرا الفيديو. تحقق من الأذونات.', 'error'))
}

function stopVideoRecording() {
  if (!isRecordingVideo.value || !videoMediaRecorder)
    return
  try {
    videoMediaRecorder.stop()
  }
  catch {
    isRecordingVideo.value = false
    videoRecordStream?.getTracks().forEach(t => t.stop())
    videoRecordStream = null
  }
}

onBeforeUnmount(() => {
  if (mediaRecorder && isRecordingVoice.value) {
    try {
      mediaRecorder.stop()
    }
    catch { /* ignore */ }
  }
  if (videoMediaRecorder && isRecordingVideo.value) {
    try {
      videoMediaRecorder.stop()
    }
    catch { /* ignore */ }
  }
  videoRecordStream?.getTracks().forEach(t => t.stop())
})

function getCurrentPositionAsync(opts: PositionOptions): Promise<GeolocationPosition> {
  return new Promise((resolve, reject) => {
    navigator.geolocation.getCurrentPosition(resolve, reject, opts)
  })
}

async function sendLocation() {
  if (!navigator.geolocation) {
    showAlert('المتصفح لا يدعم تحديد الموقع', 'error')
    return
  }
  chatErrorBanner.value = ''
  let pos: GeolocationPosition | null = null
  try {
    // أولاً دقة أقل (أسرع وأقل فشلاً داخل المباني — يقلّل POSITION_UNAVAILABLE الوهمي)
    pos = await getCurrentPositionAsync({
      enableHighAccuracy: false,
      timeout: 22000,
      maximumAge: 120000,
    })
  }
  catch {
    try {
      pos = await getCurrentPositionAsync({
        enableHighAccuracy: true,
        timeout: 28000,
        maximumAge: 0,
      })
    }
    catch (err) {
      const code = (err as GeolocationPositionError).code
      const msg = code === 1
        ? 'رُفض الإذن للموقع. فعّل الموقع من إعدادات المتصفح أو الشريط أعلى الصفحة.'
        : code === 2
          ? 'خدمة تحديد الموقع (مثل شبكة الجهاز أو GPS) غير متاحة حالياً. جرّب من شبكة أخرى أو حدّث الصفحة.'
          : code === 3
            ? 'انتهت مهلة انتظار الموقع. حاول في مكان بإشارة أفضل أو أعد المحاولة.'
            : 'تعذر الحصول على الموقع.'
      showAlert(msg, 'error')
      return
    }
  }
  if (!pos)
    return

  const label = window.prompt('وصف الموقع (اختياري):', '')?.trim() ?? ''
  isSendingComment.value = true
  chatErrorBanner.value = ''
  try {
    const content = chatContent.value.trim()
    await axios.post(
      commentPostUrl.value,
      {
        type: 'location',
        ...(content ? { content } : {}),
        location_lat: pos.coords.latitude,
        location_lng: pos.coords.longitude,
        location_label: label || null,
      },
      { headers: jsonInertiaFetchHeaders(xsrfForApi()) },
    )
    chatContent.value = ''
    await router.reload({ only: ['task'], preserveScroll: true })
    nextTick(() => {
      chatMessagesRef.value?.scrollTo({ top: chatMessagesRef.value!.scrollHeight, behavior: 'smooth' })
    })
  }
  catch (e: unknown) {
    chatErrorBanner.value = extractCommentErr(e)
  }
  finally {
    isSendingComment.value = false
  }
}

async function submitComment() {
  const text = chatContent.value.trim()
  if (!text || isSendingComment.value)
    return
  isSendingComment.value = true
  chatErrorBanner.value = ''
  try {
    await axios.post(
      commentPostUrl.value,
      { type: 'text', content: text },
      { headers: jsonInertiaFetchHeaders(xsrfForApi()) },
    )
    chatContent.value = ''
    await router.reload({ only: ['task'], preserveScroll: true })
    nextTick(() => {
      chatMessagesRef.value?.scrollTo({ top: chatMessagesRef.value!.scrollHeight, behavior: 'smooth' })
    })
  }
  catch (e: unknown) {
    chatErrorBanner.value = extractCommentErr(e)
  }
  finally {
    isSendingComment.value = false
  }
}

function submitSubtask() {
  subtaskForm.post(workTaskSubtasksUrl(props.task.id), {
    preserveScroll: true,
    onSuccess: () => {
      isSubtaskDialogVisible.value = false
      subtaskForm.reset()
      router.reload()
    },
  })
}

function postSubtaskToggle(taskId: number, subtaskId: number) {
  router.post(workTaskSubtaskToggleUrl(taskId, subtaskId), {}, { preserveScroll: true })
}

async function toggleTaskCompletion() {
  const isCompleted = props.task.status === 'completed'
  const confirmed = isCompleted
    ? await confirmReopenTask(props.task)
    : await confirmCompleteTask(props.task)
  if (!confirmed)
    return

  isTogglingTaskCompletion.value = true
  router.post(workTaskToggleCompletionUrl(props.task.id), {}, {
    preserveScroll: true,
    onFinish: () => { isTogglingTaskCompletion.value = false },
    onSuccess: () => router.reload(),
  })
}

function triggerSubtaskUpload(subtaskId: number) {
  const input = subtaskFileInputs.value[subtaskId]
  if (input)
    input.click()
}

function handleSubtaskFileChange(subtaskId: number, event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file)
    return

  subtaskUploadingId.value = subtaskId
  router.post(workTaskSubtaskAttachmentsUrl(props.task.id, subtaskId), { file }, {
    preserveScroll: true,
    forceFormData: true,
    onFinish: () => {
      subtaskUploadingId.value = null
      input.value = ''
    },
    onSuccess: () => router.reload(),
  })
}

function getPriorityColor(priority: string) {
  const colors: Record<string, string> = {
    low: 'success',
    medium: 'info',
    high: 'warning',
    urgent: 'error',
  }
  return colors[priority] || 'secondary'
}

function getPriorityLabel(priority: string) {
  const labels: Record<string, string> = {
    low: 'منخفضة',
    medium: 'متوسطة',
    high: 'عالية',
    urgent: 'عاجلة',
  }
  return labels[priority] || priority
}

const taskClientName = computed(() => getClientDisplayName(props.task.project?.client))
const taskBranchName = computed(() => getBranchDisplayName(props.task.project?.client?.branch))

function formatActivityDate(dateStr: string) {
  if (!dateStr)
    return '—'
  const d = new Date(dateStr)
  const now = new Date()
  const diffMs = now.getTime() - d.getTime()
  const diffMins = Math.floor(diffMs / 60000)
  const diffHours = Math.floor(diffMs / 3600000)
  const diffDays = Math.floor(diffMs / 86400000)
  if (diffMins < 1)
    return 'الآن'
  if (diffMins < 60)
    return `منذ ${diffMins} دقيقة`
  if (diffHours < 24)
    return `منذ ${diffHours} ساعة`
  if (diffDays < 7)
    return `منذ ${diffDays} يوم`
  return formatDateTime(dateStr)
}

function getFileIcon(mimeType: string) {
  if (mimeType.includes('pdf'))
    return 'tabler-file-type-pdf'
  if (mimeType.includes('image'))
    return 'tabler-photo'
  if (mimeType.includes('word'))
    return 'tabler-file-type-doc'
  if (mimeType.includes('excel') || mimeType.includes('sheet'))
    return 'tabler-file-type-xls'
  if (mimeType.includes('zip'))
    return 'tabler-file-zip'
  return 'tabler-file'
}
</script>

<template>
  <Head :title="`تفاصيل المهمة: ${task.name}`" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <VCard class="glass-card mb-8 premium-header-card">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn
              icon
              variant="tonal"
              color="secondary"
              class="rounded-pill"
              @click="router.visit('/work/tasks')"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <div>
              <div class="d-flex align-center gap-2 mb-1">
                <span class="task-show-code-badge">{{ task.code || `#${task.id}` }}</span>
                <VChip
                  :color="getPriorityColor(task.priority)"
                  size="x-small"
                  variant="elevated"
                  class="status-chip-bold"
                >
                  {{ getPriorityLabel(task.priority) }}
                </VChip>
              </div>
              <h1 class="text-h3 font-weight-bold tracking-tight">
                {{ task.name }}
              </h1>
              <div
                v-if="taskClientName || taskBranchName"
                class="d-flex flex-wrap align-center gap-2 mt-2"
              >
                <VChip
                  v-if="taskClientName"
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-user-circle"
                >
                  {{ taskClientName }}
                </VChip>
                <VChip
                  v-if="taskBranchName"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="tabler-building-store"
                >
                  {{ taskBranchName }}
                </VChip>
              </div>
            </div>
          </div>
          <div class="d-flex gap-3 flex-wrap">
            <VBtn
              variant="tonal"
              color="secondary"
              size="large"
              prepend-icon="tabler-edit"
              class="premium-btn"
              @click="router.visit(`/work/tasks/${task.id}/edit`)"
            >
              تعديل
            </VBtn>
            <VBtn
              :color="task.status === 'completed' ? 'warning' : 'success'"
              size="large"
              :prepend-icon="task.status === 'completed' ? 'tabler-rotate' : 'tabler-check'"
              class="premium-btn"
              :class="task.status === 'completed' ? 'shadow-warning' : 'shadow-success'"
              :loading="isTogglingTaskCompletion"
              @click="toggleTaskCompletion"
            >
              {{ task.status === 'completed' ? 'إعادة فتح' : 'إكمال المهمة' }}
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow>
      <!-- Main Content -->
      <VCol cols="12" lg="8">
        <!-- Overview & Description -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-8">
            <div class="premium-section-header mb-6">
              <VIcon icon="tabler-info-circle" class="me-2 text-primary" />
              <span class="text-h5 font-weight-bold tracking-normal">نظرة عامة على المهمة</span>
            </div>

            <div class="premium-info-grid mb-8">
              <div class="info-item">
                <div class="info-icon-small info-gradient mb-2">
                  <VIcon icon="tabler-user-circle" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  العميل
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ taskClientName || '—' }}
                </div>
              </div>

              <div class="info-item">
                <div class="info-icon-small secondary-gradient mb-2">
                  <VIcon icon="tabler-building-store" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  الفرع
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ taskBranchName || '—' }}
                </div>
              </div>

              <div class="info-item">
                <div class="info-icon-small info-gradient mb-2">
                  <VIcon icon="tabler-folder" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  المشروع المرتبط
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ task.project?.name || 'غير مرتبط بمشروع' }}
                </div>
              </div>

              <div class="info-item">
                <div class="info-icon-small primary-gradient mb-2">
                  <VIcon icon="tabler-user-check" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  المسؤول عن التنفيذ
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ task.assigned_to?.name || 'بانتظار التكليف' }}
                </div>
              </div>

              <div class="info-item">
                <div class="info-icon-small warning-gradient mb-2">
                  <VIcon icon="tabler-calendar-event" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  الموعد النهائي
                </div>
                <div class="text-h6 font-weight-bold" :class="{ 'text-error': new Date(task.due_date!) < new Date() && task.status !== 'completed' }">
                  {{ formatDate(task.due_date) }}
                </div>
              </div>

              <div class="info-item">
                <div class="info-icon-small success-gradient mb-2">
                  <VIcon icon="tabler-stairs" size="18" />
                </div>
                <div class="text-caption opacity-60 mb-1">
                  الحالة الحالية
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ task.status_label }}
                </div>
              </div>
            </div>

            <div class="mb-8">
              <div class="text-caption opacity-60 mb-3">
                وصف المهمة والمتطلبات
              </div>
              <VCard class="notes-paper-card pa-6">
                <p class="text-h6 opacity-90 line-height-relaxed mb-0 whitespace-pre-wrap">
                  {{ task.description || 'لا يوجد وصف تفصيلي متوفر لهذه المهمة.' }}
                </p>
              </VCard>
            </div>

            <div v-if="task.tags?.length">
              <div class="text-caption opacity-60 mb-3">
                العلامات التصنيفية
              </div>
              <div class="d-flex gap-2 flex-wrap">
                <VChip
                  v-for="tag in task.tags"
                  :key="tag.id"
                  :color="tag.color"
                  size="small"
                  variant="tonal"
                  class="status-chip-bold"
                >
                  <VIcon v-if="tag.icon" :icon="tag.icon" size="14" class="me-1" />
                  {{ tag.name }}
                </VChip>
              </div>
            </div>
          </VCardText>
        </VCard>

        <!-- Subtasks Section -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-8">
            <div class="d-flex align-center justify-space-between mb-6">
              <div class="premium-section-header">
                <VIcon icon="tabler-list-details" class="me-2 text-info" />
                <span class="text-h5 font-weight-bold tracking-normal">المهام الفرعية</span>
              </div>
              <VBtn
                color="primary"
                prepend-icon="tabler-plus"
                class="premium-btn"
                @click="isSubtaskDialogVisible = true"
              >
                إضافة خطوة
              </VBtn>
            </div>

            <DsEmptyState
              v-if="!task.subtasks.length"
              compact
              class="py-4"
              title="لا مهام فرعية"
              description="قسّم المهمة إلى خطوات تنفيذ باستخدام زر «إضافة خطوة» أعلاه."
              icon="tabler-list-check"
            />

            <VList v-else class="premium-task-list">
              <VListItem
                v-for="subtask in task.subtasks"
                :key="subtask.id"
                class="list-item-glass mb-3 p-2 rounded-xl"
              >
                <template #prepend>
                  <VCheckbox
                    :model-value="subtask.is_completed"
                    color="success"
                    hide-details
                    @update:model-value="postSubtaskToggle(task.id, subtask.id)"
                  />
                </template>
                <VListItemTitle :class="{ 'text-decoration-line-through opacity-50': subtask.is_completed }" class="text-h6 font-weight-bold">
                  {{ subtask.title }}
                </VListItemTitle>
                <VListItemSubtitle v-if="subtask.assigned_to" class="opacity-60">
                  المسؤول: {{ subtask.assigned_to.name }}
                </VListItemSubtitle>
                <VListItemSubtitle v-if="subtask.government_entity || subtask.city" class="opacity-50 text-caption">
                  <span v-if="subtask.government_entity">الجهة: {{ subtask.government_entity }}</span>
                  <span v-if="subtask.government_entity && subtask.city"> · </span>
                  <span v-if="subtask.city">المدينة: {{ subtask.city }}</span>
                </VListItemSubtitle>

                <template #append>
                  <div class="d-flex align-center gap-2">
                    <input
                      :ref="el => { subtaskFileInputs[subtask.id] = el as HTMLInputElement | null }"
                      type="file"
                      class="d-none"
                      @change="handleSubtaskFileChange(subtask.id, $event)"
                    >
                    <VBtn
                      icon
                      variant="text"
                      size="small"
                      color="primary"
                      :loading="subtaskUploadingId === subtask.id"
                      @click="triggerSubtaskUpload(subtask.id)"
                    >
                      <VIcon icon="tabler-paperclip" size="20" />
                    </VBtn>
                  </div>
                </template>

                <!-- Subtask Attachments -->
                <div v-if="subtask.attachments?.length" class="mt-4 ms-2 border-start ps-4 opacity-80">
                  <div class="d-flex flex-wrap gap-2">
                    <VCard v-for="att in subtask.attachments" :key="att.id" class="doc-mini-card shadow-xs pa-2" variant="outlined">
                      <div class="d-flex align-center gap-2">
                        <VIcon :icon="getFileIcon(att.mime_type)" size="16" class="text-primary" />
                        <span class="text-caption font-weight-bold text-truncate text-truncate-max-sm">{{ att.original_filename }}</span>
                        <div class="d-flex gap-1">
                          <VBtn
                            icon
                            size="x-small"
                            variant="text"
                            :href="att.view_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                          >
                            <VIcon icon="tabler-eye" size="14" />
                          </VBtn>
                          <VBtn icon size="x-small" variant="text" :href="att.download_url">
                            <VIcon icon="tabler-download" size="14" />
                          </VBtn>
                        </div>
                      </div>
                    </VCard>
                  </div>
                </div>
              </VListItem>
            </VList>
          </VCardText>
        </VCard>

        <!-- شات المناقشات والتعليقات (واتساب ستايل) — يظهر لمن كُلّف بالمهمة أو بمهمة فرعية + الأدمن فقط -->
        <VCard v-if="task.can_see_task_chat" class="glass-card mb-8 chat-card">
          <VCardText class="pa-0 d-flex flex-column">
            <div class="chat-header pa-4 border-b">
              <VIcon icon="tabler-messages" class="me-2 text-primary" />
              <span class="text-h6 font-weight-bold">المناقشات والتعليقات</span>
            </div>
            <VAlert
              v-if="chatErrorBanner"
              type="error"
              variant="tonal"
              density="comfortable"
              border="start"
              class="mx-3 mt-3 mb-0"
              closable
              @click:close="chatErrorBanner = ''"
            >
              {{ chatErrorBanner }}
            </VAlert>
            <div ref="chatMessagesRef" class="chat-messages">
              <DsEmptyState
                v-if="!task.comments.length"
                compact
                :premium="false"
                class="py-6 px-4"
                title="لا رسائل بعد"
                description="اكتب في الحقل أسفل الشاشة لبدء المناقشة مع الفريق."
                icon="tabler-messages-off"
              />
              <div v-else class="chat-bubbles">
                <div
                  v-for="comment in task.comments"
                  :key="comment.id"
                  class="chat-bubble-wrap"
                  :class="{ 'bubble-mine': authUser && comment.user.id === authUser.id }"
                >
                  <div class="bubble-inner">
                    <div v-if="comment.content" class="bubble-text text-body-1">
                      {{ comment.content }}
                    </div>
                    <div v-if="comment.attachments?.length" class="bubble-attachments mt-2">
                      <template v-for="att in comment.attachments" :key="att.id">
                        <a
                          v-if="att.type === 'image'"
                          :href="att.view_url"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="att-link att-image"
                          @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                        >
                          <img
                            :src="att.view_url"
                            :alt="att.original_filename"
                            class="att-img"
                            loading="lazy"
                            decoding="async"
                            @error="onCommentChatImageLoadError"
                          >
                        </a>
                        <a
                          v-else-if="att.type === 'video'"
                          :href="att.view_url"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="att-link att-video"
                          @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                        >
                          <VIcon icon="tabler-video" size="24" class="me-1" /> {{ att.original_filename }}
                        </a>
                        <a
                          v-else-if="att.type === 'voice'"
                          :href="att.view_url"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="att-link att-voice"
                          @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                        >
                          <VIcon icon="tabler-microphone" size="20" class="me-1" /> تسجيل صوتي
                        </a>
                        <a
                          v-else
                          :href="att.download_url"
                          class="att-link att-file"
                          target="_blank"
                          rel="noopener noreferrer"
                          @click="(ev: MouseEvent) => openAttachmentPreview(att.download_url, ev)"
                        >
                          <VIcon icon="tabler-file" size="18" class="me-1" /> {{ att.original_filename }}
                        </a>
                      </template>
                    </div>
                    <a
                      v-if="comment.location_lat != null && comment.location_lng != null"
                      :href="`https://www.google.com/maps?q=${comment.location_lat},${comment.location_lng}`"
                      target="_blank"
                      class="bubble-location mt-2"
                    >
                      <VIcon icon="tabler-map-pin" size="18" class="me-1" />
                      {{ comment.location_label || 'الموقع' }}
                    </a>
                    <div class="bubble-meta">
                      <span class="bubble-time">{{ comment.created_at_12h }}</span>
                      <span v-if="getReadTicks(comment)" class="bubble-ticks ms-1">
                        <VIcon
                          v-if="getReadTicks(comment) === 'read'"
                          icon="tabler-checks"
                          size="16"
                          class="tick-read"
                        />
                        <VIcon
                          v-else
                          icon="tabler-checks"
                          size="16"
                          class="tick-delivered"
                        />
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="chat-input-bar pa-3">
              <div
                v-if="isRecordingVideo"
                class="chat-record-banner chat-record-banner--video d-flex align-center justify-space-between gap-2 px-3 py-2 mb-2 rounded-lg"
              >
                <div class="d-flex align-center gap-2">
                  <span class="record-dot" />
                  <span class="text-body-2 font-weight-medium">جاري تسجيل فيديو… اضغط «إيقاف وإرسال» عند الانتهاء</span>
                </div>
                <VBtn color="error" variant="flat" size="small" class="touch-target" @click="stopVideoRecording">
                  إيقاف وإرسال
                </VBtn>
              </div>
              <input
                ref="fileInputRef"
                type="file"
                multiple
                accept="*/*"
                class="d-none"
                @change="onCommentFilesSelected"
              >
              <input
                ref="voiceInputRef"
                type="file"
                accept="audio/*"
                class="d-none"
                @change="onVoiceSelected"
              >
              <input
                ref="imageCameraInputRef"
                type="file"
                accept="image/*"
                capture="environment"
                class="d-none"
                @change="onImageSelected"
              >
              <input
                ref="imageGalleryInputRef"
                type="file"
                accept="image/*"
                class="d-none"
                @change="onImageSelected"
              >
              <input
                ref="videoCameraInputRef"
                type="file"
                accept="video/*"
                capture="environment"
                class="d-none"
                @change="onVideoSelected"
              >
              <input
                ref="videoGalleryInputRef"
                type="file"
                accept="video/*"
                class="d-none"
                @change="onVideoSelected"
              >
              <div class="d-flex align-end gap-1 gap-sm-2 flex-wrap chat-input-actions">
                <VMenu location="top">
                  <template #activator="{ props: clipProps }">
                    <VBtn v-bind="clipProps" icon variant="text" size="small" color="secondary" class="touch-target" title="مرفقات">
                      <VIcon icon="tabler-paperclip" size="22" />
                    </VBtn>
                  </template>
                  <VList density="compact" class="py-1 chat-attach-picker-list" min-width="200">
                    <VListItem title="ملفات" subtitle="أي نوع" prepend-icon="tabler-paperclip" @click="triggerFileAttach" />
                    <VListItem title="ملف صوتي" subtitle="تسجيل جاهز" prepend-icon="tabler-file-music" @click="triggerVoiceFileAttach" />
                  </VList>
                </VMenu>
                <VBtn
                  icon
                  variant="text"
                  size="small"
                  class="touch-target"
                  :color="isRecordingVoice ? 'error' : 'secondary'"
                  :title="isRecordingVoice ? 'إفلات لإنهاء التسجيل' : 'اضغط مطوّلاً — تسجيل صوتي (واتساب)'"
                  @mousedown.prevent="startVoiceRecording"
                  @mouseup.prevent="stopVoiceRecording"
                  @mouseleave="stopVoiceRecording"
                  @touchstart.prevent="startVoiceRecording"
                  @touchend.prevent="stopVoiceRecording"
                  @touchcancel.prevent="stopVoiceRecording"
                  @contextmenu.prevent
                >
                  <VIcon icon="tabler-microphone" size="22" />
                </VBtn>
                <VBtn icon variant="text" size="small" color="secondary" class="touch-target" title="الموقع" @click="sendLocation">
                  <VIcon icon="tabler-map-pin" size="22" />
                </VBtn>
                <VMenu location="top">
                  <template #activator="{ props: camMenuProps }">
                    <VBtn
                      v-bind="camMenuProps"
                      icon
                      variant="text"
                      size="small"
                      color="secondary"
                      class="touch-target"
                      title="صورة"
                    >
                      <VIcon icon="tabler-camera" size="22" />
                    </VBtn>
                  </template>
                  <VList density="compact" class="py-1 chat-attach-picker-list" min-width="200">
                    <VListItem title="التقاط بالكاميرا" prepend-icon="tabler-camera" @click="triggerImageFromCamera" />
                    <VListItem title="من المعرض" prepend-icon="tabler-photo" @click="triggerImageFromGallery" />
                  </VList>
                </VMenu>
                <VMenu location="top">
                  <template #activator="{ props: vidMenuProps }">
                    <VBtn
                      v-bind="vidMenuProps"
                      icon
                      variant="text"
                      size="small"
                      color="secondary"
                      class="touch-target"
                      title="فيديو"
                    >
                      <VIcon icon="tabler-video" size="22" />
                    </VBtn>
                  </template>
                  <VList density="compact" class="py-1 chat-attach-picker-list" min-width="220">
                    <VListItem title="تسجيل فيديو (الكاميرا)" subtitle="داخل المتصفح" prepend-icon="tabler-video-plus" @click="startVideoRecording" />
                    <VListItem title="كاميرا النظام" subtitle="تطبيق الكاميرا" prepend-icon="tabler-device-mobile" @click="triggerVideoFromCamera" />
                    <VListItem title="من المعرض" prepend-icon="tabler-movie" @click="triggerVideoFromGallery" />
                  </VList>
                </VMenu>
                <VTextField
                  v-model="chatContent"
                  placeholder="اكتب رسالة..."
                  variant="outlined"
                  density="comfortable"
                  hide-details
                  class="chat-text-field flex-grow-1"
                  autocomplete="off"
                  @keydown.enter.exact.prevent="submitComment"
                />
                <VBtn
                  icon
                  color="primary"
                  class="touch-target"
                  :loading="isSendingComment"
                  :disabled="isRecordingVideo"
                  title="إرسال"
                  @click="submitComment"
                >
                  <VIcon icon="tabler-send" size="22" />
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Sidebar -->
      <VCol cols="12" lg="4">
        <!-- Progress Card -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-6">
            <div class="premium-section-header mb-6">
              <VIcon icon="tabler-chart-pie" class="me-2 text-primary" />
              <span class="text-h5 font-weight-bold">مؤشر الإنجاز</span>
            </div>

            <div class="text-center py-4">
              <div class="d-inline-flex flex-column align-center mb-6">
                <span class="text-h1 font-weight-bold text-primary mb-0">{{ task.progress }}%</span>
                <span class="text-caption opacity-60 font-weight-bold uppercase tracking-widest">نسبة اكتمال المهمة</span>
              </div>
              <VProgressLinear
                :model-value="task.progress"
                color="primary"
                height="12"
                rounded
                class="premium-progress mb-4 shadow-xs"
              />
              <div class="d-flex justify-space-between text-caption font-weight-bold opacity-60">
                <span>الحالة: {{ task.status_label }}</span>
                <span v-if="task.completed_at">اكتملت في: {{ formatDate(task.completed_at) }}</span>
              </div>
            </div>
          </VCardText>
        </VCard>

        <!-- Attachments Card -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-6">
            <div class="premium-section-header mb-6 d-flex align-center flex-wrap gap-2">
              <VIcon icon="tabler-paperclip" class="me-2 text-success" />
              <span class="text-h5 font-weight-bold">المرفقات الأساسية</span>
              <input
                ref="taskAttachmentInputRef"
                type="file"
                accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.zip"
                class="d-none"
                @change="uploadTaskAttachment"
              >
              <VBtn
                color="success"
                variant="tonal"
                size="small"
                class="task-attach-upload-btn"
                :loading="taskUploading"
                :disabled="taskUploading"
                @click="triggerTaskAttachmentUpload"
              >
                <VIcon icon="tabler-upload" start size="18" />
                إضافة مرفق
              </VBtn>
            </div>

            <div v-if="taskUploading" class="mb-4">
              <div class="text-caption text-medium-emphasis mb-1">
                {{ taskUploadFileName }}
              </div>
              <VProgressLinear
                :model-value="taskUploadProgress"
                color="success"
                height="8"
                rounded
                striped
              />
              <div class="text-caption text-center mt-1">
                {{ taskUploadProgress }}%
              </div>
            </div>

            <DsEmptyState
              v-if="!task.attachments.length && !taskUploading"
              compact
              class="py-4 border-dashed rounded-xl"
              title="لا مرفقات"
              description="لم يُرفع ملف للمهمة بعد — استخدم «إضافة مرفق» أعلاه."
              icon="tabler-file-off"
            />

            <VList v-else-if="task.attachments.length" class="premium-file-list">
              <VListItem v-for="att in task.attachments" :key="att.id" class="list-item-glass mb-2 rounded-xl">
                <template #prepend>
                  <div class="doc-icon-small secondary-gradient shadow-sm me-3">
                    <VIcon :icon="getFileIcon(att.mime_type)" size="18" color="white" />
                  </div>
                </template>
                <VListItemTitle
                  class="font-weight-bold text-truncate cursor-pointer"
                  @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                >
                  {{ att.original_filename }}
                </VListItemTitle>
                <VListItemSubtitle class="opacity-60 text-caption">
                  {{ att.view_count }} مشاهدة
                </VListItemSubtitle>
                <template #append>
                  <div class="d-flex gap-1">
                    <VBtn
                      icon
                      size="x-small"
                      variant="text"
                      color="primary"
                      :href="att.view_url"
                      target="_blank"
                      rel="noopener noreferrer"
                      @click="(ev: MouseEvent) => openAttachmentPreview(att.view_url, ev)"
                    >
                      <VIcon icon="tabler-eye" size="18" />
                    </VBtn>
                    <VBtn icon size="x-small" variant="text" color="success" :href="att.download_url">
                      <VIcon icon="tabler-download" size="18" />
                    </VBtn>
                  </div>
                </template>
              </VListItem>
            </VList>
          </VCardText>
        </VCard>

        <!-- Timeline Card -->
        <VCard class="glass-card overflow-hidden">
          <VCardTitle class="pa-6 primary-gradient d-flex align-center gap-2">
            <VIcon icon="tabler-history" size="24" />
            <span class="text-h5 font-weight-bold">سجل التحركات</span>
          </VCardTitle>
          <VCardText class="pa-6">
            <VTimeline
              v-if="task.activities?.length"
              side="end"
              align="start"
              density="comfortable"
              class="premium-timeline"
            >
              <VTimelineItem
                v-for="activity in task.activities"
                :key="activity.id"
                dot-color="primary"
                size="x-small"
              >
                <div class="activity-wrap py-1">
                  <p class="text-body-2 font-weight-bold mb-1 line-height-sm leading-snug">
                    {{ activity.description }}
                  </p>
                  <div class="d-flex align-center gap-2 opacity-50">
                    <span class="text-caption font-weight-bold">{{ activity.user?.name || 'النظام' }}</span>
                    <span class="text-caption">• {{ formatActivityDate(activity.created_at) }}</span>
                  </div>
                </div>
              </VTimelineItem>
            </VTimeline>
            <DsEmptyState
              v-else
              compact
              class="py-4"
              title="لا نشاط مسجّل"
              description="لم يُسجّل بعد أي حدث على هذه المهمة في سجل التحركات."
              icon="tabler-history-off"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Dialogs -->
    <VDialog v-model="isSubtaskDialogVisible" max-width="500" content-class="premium-dialog">
      <VCard class="glass-card">
        <VCardTitle class="pa-6 primary-gradient text-h4 font-weight-bold">
          إضافة مهمة فرعية
        </VCardTitle>
        <VCardText class="pa-6">
          <VTextField
            v-model="subtaskForm.title"
            label="اسم المهمة"
            variant="outlined"
            class="premium-input mb-4"
            placeholder="ما الذي يجب فعله؟"
            :error-messages="subtaskForm.errors.title"
          />
          <VSelect
            v-model="subtaskForm.assigned_to"
            :items="[
              { title: '— بدون تكليف —', value: null },
              ...projectTeamUsers.map(u => ({ title: u.name, value: u.id })),
            ]"
            label="المسؤول عن التنفيذ"
            variant="outlined"
            class="premium-input mb-4"
            clearable
            :hint="projectTeamUsers.length === 0 ? 'لا يوجد مدير أو فريق على المشروع — أضفهم من إعدادات المشروع' : 'مدير المشروع وأعضاء الفريق المضافين على المشروع فقط'"
            persistent-hint
            :error-messages="subtaskForm.errors.assigned_to"
          />
          <VTextField
            v-model="subtaskForm.government_entity"
            label="الجهة (اختياري)"
            variant="outlined"
            class="premium-input mb-4"
            placeholder="إدخال يدوي…"
            :error-messages="subtaskForm.errors.government_entity"
          />
          <VTextField
            v-model="subtaskForm.city"
            label="المدينة (اختياري)"
            variant="outlined"
            class="premium-input"
            placeholder="إدخال يدوي…"
            :error-messages="subtaskForm.errors.city"
          />
          <div class="d-flex gap-3 justify-end mt-6">
            <VBtn variant="tonal" color="secondary" @click="isSubtaskDialogVisible = false">
              إلغاء
            </VBtn>
            <VBtn color="primary" shadow-primary :loading="subtaskForm.processing" @click="submitSubtask">
              إضافة المهمة
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar" :color="snackbarColor" location="top center" :timeout="4000">
      {{ snackbarMessage }}
    </VSnackbar>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
width: 100%;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 24px !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08) !important;
  transition: all 0.3s ease;
}

.premium-header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.9) 0%, rgba(var(--v-theme-primary), 0.03) 100%) !important;
}

.primary-gradient { background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important; color: white !important; }
.info-gradient { background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important; color: white !important; }
.success-gradient { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; color: white !important; }
.warning-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; color: white !important; }
.secondary-gradient { background: linear-gradient(135deg, #64748b 0%, #334155 100%) !important; color: white !important; }
.error-gradient { background: linear-gradient(135deg, #ef4444 0%, #b91c1c 100%) !important; color: white !important; }

.premium-section-header {
  display: flex;
  align-items: center;
  border-bottom: 2px solid rgba(var(--v-theme-primary), 0.1);
  padding-bottom: 0.5rem;
  width: fit-content;
}

.premium-info-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 1.5rem;
  background: rgba(var(--v-theme-surface), 0.4);
  padding: 1.5rem;
  border-radius: 20px;
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.info-icon-small {
  width: 36px;
  min-width: 32px;
  height: 36px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.notes-paper-card {
  background: linear-gradient(to bottom right, rgba(var(--v-theme-primary), 0.03), rgba(var(--v-theme-surface), 0.5)) !important;
  border: 1px dashed rgba(var(--v-theme-primary), 0.2) !important;
  border-radius: 16px;
}

.list-item-glass {
  background: rgba(var(--v-theme-surface), 0.4);
  border: 1px solid rgba(var(--v-border-color), 0.05);
  transition: all 0.2s ease;
  &:hover {
    background: rgba(var(--v-theme-surface), 0.8);
    transform: translateX(-5px);
  }
}

.doc-mini-card {
  background: rgba(var(--v-theme-surface), 0.4);
  border-radius: 8px;
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

/* شات واتساب ستايل */
.chat-card {
  overflow: hidden;
}
.chat-header {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.12);
}
.chat-messages {
  min-height: 320px;
  max-height: 480px;
  overflow-y: auto;
  padding: 1rem;
}
.chat-bubbles {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.chat-bubble-wrap {
  display: flex;
  justify-content: flex-start;
  max-width: 85%;
}
.chat-bubble-wrap.bubble-mine {
  align-self: flex-end;
  justify-content: flex-end;
}
.bubble-inner {
  padding: 0.6rem 0.9rem;
  border-radius: 12px 12px 12px 4px;
  background: rgba(var(--v-theme-surface), 0.6);
  border: 1px solid rgba(var(--v-border-color), 0.1);
}
.bubble-mine .bubble-inner {
  border-radius: 12px 12px 4px 12px;
  background: rgba(37, 211, 102, 0.15);
  border-color: rgba(37, 211, 102, 0.35);
}
.bubble-text {
  word-break: break-word;
  white-space: pre-wrap;
}
.bubble-attachments {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.att-link {
  font-size: 0.875rem;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  display: inline-flex;
  align-items: center;
}
.att-link.att-video,
.att-link.att-voice,
.att-link.att-file {
  min-height: 44px;
  padding-inline: 6px;
  margin-block: 2px;
  border-radius: 8px;
  -webkit-tap-highlight-color: transparent;
}
.att-link.att-video:active,
.att-link.att-voice:active,
.att-link.att-file:active {
  background: rgba(var(--v-theme-primary), 0.08);
}
.att-link:hover { text-decoration: underline; }
.att-image .att-img {
  max-width: min(200px, 100%);
  max-height: 160px;
  width: auto;
  height: auto;
  border-radius: 8px;
  object-fit: cover;
}
.bubble-location {
  font-size: 0.875rem;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  display: inline-flex;
  align-items: center;
}
.bubble-location:hover { text-decoration: underline; }
.bubble-meta {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  margin-top: 0.25rem;
}
.bubble-time {
  font-size: 0.7rem;
  opacity: 0.75;
}
.bubble-ticks .tick-delivered { color: rgba(0, 0, 0, 0.5); }
.bubble-ticks .tick-read { color: #34b7f1; }
.chat-input-bar {
  border-top: 1px solid rgba(var(--v-border-color), 0.12);
  background: rgba(var(--v-theme-surface), 0.3);
  padding-bottom: max(12px, env(safe-area-inset-bottom, 0px)) !important;
}
.chat-record-banner {
  background: rgba(var(--v-theme-error), 0.12);
  border: 1px solid rgba(var(--v-theme-error), 0.35);
}
.chat-record-banner--video {
  animation: chat-rec-pulse 1.2s ease-in-out infinite;
}
@keyframes chat-rec-pulse {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.88;
  }
}
.record-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: rgb(var(--v-theme-error));
  flex-shrink: 0;
  animation: chat-dot 1s ease-in-out infinite;
}
@keyframes chat-dot {
  0%,
  100% {
    transform: scale(1);
    opacity: 1;
  }
  50% {
    transform: scale(1.15);
    opacity: 0.7;
  }
}
.chat-input-actions {
  width: 100%;
  align-items: flex-end;
}
.touch-target {
  touch-action: manipulation;
  min-width: 44px;
  min-height: 44px;
}
.chat-attach-picker-list :deep(.v-list-item) {
  min-height: 48px;
}
.chat-text-field {
  max-width: min(320px, 100%);
  width: 100%;
  flex: 1 1 160px;
}
.chat-text-field :deep(.v-field) {
  border-radius: 20px !important;
}
@media (max-width: 600px) {
  .chat-messages {
    min-height: 200px;
    max-height: min(52vh, 440px);
    -webkit-overflow-scrolling: touch;
  }
  .chat-bubble-wrap {
    max-width: 92%;
  }
  .chat-text-field {
    max-width: 100%;
    flex: 1 1 100%;
  }
  .att-image .att-img {
    max-width: min(100%, 260px);
    max-height: 200px;
  }
}

.premium-progress {
  transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.2);
}

.premium-timeline {
  :deep(.v-timeline-divider__dot) {
    background: rgb(var(--v-theme-primary)) !important;
    box-shadow: 0 0 12px rgba(var(--v-theme-primary), 0.4);
  }
}

.status-chip-bold {
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

/* كود المهمة في رأس الصفحة — نفس نمط شارة الكود في القائمة */
.task-show-code-badge {
  display: inline-flex;
  align-items: center;
  direction: ltr;
  padding: 0.15rem 0.5rem;
  border-radius: 6px;
  font-family: 'SF Mono', 'Cascadia Code', Consolas, monospace;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
}

.premium-input {
  :deep(.v-field) {
    border-radius: 14px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
    &:hover { background: rgba(var(--v-theme-surface), 0.8) !important; }
  }
  :deep(.v-field__outline) { --v-field-border-opacity: 0.05 !important; }
}

.premium-btn {
  font-weight: 700;
  border-radius: 14px;
}

.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
.shadow-success { box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3) !important; }
.shadow-warning { box-shadow: 0 8px 20px rgba(245, 158, 11, 0.3) !important; }
.shadow-xs { box-shadow: 0 2px 10px rgba(0,0,0,0.03); }

.premium-dialog {
  .v-overlay__content {
    border-radius: 28px !important;
    overflow: hidden;
  }
}

.line-height-relaxed { line-height: 1.8; }
.line-height-sm { line-height: 1.4; }

@media (max-width: 599px) {
  .task-attach-upload-btn {
    min-height: 44px;
  }
}
</style>
