<script setup lang="ts">
import { useDialogStore } from '@/stores/dialogStore'
import { computed, nextTick, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDisplay } from 'vuetify'
import axios from 'axios'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import ClientPortalCredentialsCard from '@/components/ClientPortalCredentialsCard.vue'
import ClientAddActionDialog from '@/components/ClientAddActionDialog.vue'
import ClientJourney from '@/components/ClientJourney.vue'

import { formatDate, formatDateTime, formatSystemTime12 } from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { authUserIsSuperAdmin } from '@/utils/permissionShared'
import { useDialog } from '@/composables/useDialog'
import { goListExport } from '@/utils/listExport'
import { whatsappHref } from '@/utils/phoneLinks'
import { inertiaSameOriginHeaders, jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'

const props = defineProps<{
  sales_owners?: Array<{ id: number; name: string }>
  /** بريد البوابة + وجود كلمة مرور قابلة للاسترداد (بدون إرسال كلمة المرور في الصفحة) */
  portal_credentials_view?: { email: string; has_password: boolean; portal_linked?: boolean } | null
  client: {
    id: number
    name: string
    company: string | null
    activity_type: string | null
    email: string
    phone: string | null
    address: string | null
    website: string | null
    whatsapp?: string | null
    facebook?: string | null
    instagram?: string | null
    tax_number: string | null
    status: string
    notes: string | null
    unit_type: string | null
    unit_location: string | null
    unit_finishing: string | null
    unit_area: string | null
    project_names?: string[] | null
    follow_up_at: string | null
    branch?: { id: number; name: string } | null
    initials: string
    status_label: string
    status_color: string
    lead_status?: { id: number; key?: string; name: string; color: string | null } | null
    lead_sub_status?: string | null
    loss_reason?: string | null
    is_qualified?: boolean
    qualifier_name?: string | null
    source?: string | null
    priority?: string | null
    assigned_to?: number | null
    assignee_name?: string | null
    creator_name?: string | null
    created_at: string
    updated_at: string
  }
  documents: ClientArchiveDocument[]
  projects?: Array<{
    id: number
    code: string
    name: string
    status: string
    status_label: string
    progress: number
    start_date: string | null
    end_date: string | null
    url: string
    edit_url: string
  }>
  tasks?: Array<{
    id: number
    name: string
    status: string
    status_label: string
    priority: string
    progress: number
    due_date: string | null
    project: { id: number; name: string } | null
    url: string
    edit_url: string
  }>
  can_price_quotes?: boolean
  can_estimates?: boolean
  can_deals?: boolean
  priceQuotes?: Array<{ id: number; quote_number: string; status: string; total: number | string; currency: string | null; created_at: string | null; url: string }>
  estimates?: Array<{ id: number; number: string; status: string; total: number | string; currency: string | null; created_at: string | null; url: string }>
  deals?: Array<{ id: number; title: string; stage: string; stage_label: string; value: number | string | null; currency: string; owner_name?: string | null; expected_close_date: string | null; url: string }>
  invoices?: Array<{
    id: number
    invoice_number: string
    total: number | string
    currency: string
    status: string
    status_label: string
    invoice_date: string | null
    due_date: string | null
    url: string
    edit_url: string
  }>
  contracts?: Array<{
    id: number
    contract_number: string
    subject: string
    value: number | string
    currency: string
    status: string
    status_label: string
    start_date: string | null
    end_date: string | null
    url: string
    edit_url: string
  }>
  tickets?: Array<{
    id: number
    ticket_number: string
    subject: string
    status: string
    status_label: string
    priority: string
    created_at: string
    url: string
  }>
  stats?: {
    projects_count: number
    tasks_count: number
    invoices_count: number
    price_quotes_count?: number
    estimates_count?: number
    deals_count?: number
    contracts_count: number
    tickets_count: number
    documents_count: number
  }
  note_history?: Array<{ id: number; note: string; user_name: string | null; created_at: string | null }>
  activities?: Array<{
    id: number
    action: string
    description: string
    user: { id: number; name: string } | null
    created_at: string
  }>
  lead_statuses?: Array<{ id: number; name: string; label: string }>
  activity_types?: string[]
  loss_reasons?: string[]
  sources?: string[]
  priorities?: string[]
  journey?: Array<{ key: string; label: string; completed_at: string | null; note: string | null }>
}>()
const isActivityDialogVisible = ref(false)
const actionInitialType = ref<string | null>(null)
const actionAutoDial = ref(false)

function openActionDrawer(type: string, autoDial = false) {
  actionInitialType.value = type
  actionAutoDial.value = autoDial
  isActivityDialogVisible.value = true
}
const { hasPermission, user: authUser } = usePermission()
const { showConfirmDelete, showAlert } = useDialog()
const page = usePage()
const { smAndDown } = useDisplay()

const uploadDialogTransition = computed(() =>
  smAndDown.value ? 'dialog-bottom-transition' : 'dialog-transition',
)

/** مستند أرشيف العميل — يطابق تسلسل `ClientController::show` */
interface ClientArchiveDocument {
  id: number
  name: string
  filename: string
  original_filename: string
  file_size: number
  mime_type: string
  file_type: string | null
  notes: string | null
  renew_at: string | null
  renewal_title: string | null
  renewal_description: string | null
  has_calendar_reminder: boolean
  created_at: string
  download_url: string
  formatted_file_size: string
  uploader: { name: string } | null
}

/** رفع مستندات للأرشيف: عرض العميل أو تعديله (يتوافق مع ClientPolicy::uploadDocuments) */
const canUploadClientDocuments = computed(
  () => hasPermission('clients.view') || hasPermission('clients.edit'),
)

/** قائمة الملفات قيد الرفع مع نسبة التقدم وحالة الإكمال */
interface UploadProgressItem {
  id: string
  name: string
  progress: number
  status: 'uploading' | 'success' | 'error'
  message?: string
}
const uploadProgressList = ref<UploadProgressItem[]>([])
const documentUploading = ref(false)

const projects = computed(() => props.projects ?? [])
const tasks = computed(() => props.tasks ?? [])
const showInvoices = computed(() => props.invoices !== undefined)
const showContracts = computed(() => props.contracts !== undefined)
const invoices = computed(() => props.invoices ?? [])
const priceQuotes = computed(() => props.priceQuotes ?? [])
const estimates = computed(() => props.estimates ?? [])
const contracts = computed(() => props.contracts ?? [])
const deals = computed(() => props.deals ?? [])
const canDeals = computed(() => Boolean(props.can_deals))
const tickets = computed(() => props.tickets ?? [])
const stats = computed(() => props.stats ?? {
  projects_count: 0,
  tasks_count: 0,
  invoices_count: 0,
  contracts_count: 0,
  tickets_count: 0,
  documents_count: 0,
})
const activities = computed(() => props.activities ?? [])
// عميل قديم بملاحظة بلا سجل يظل يعرضها
const noteEntries = computed(() => props.note_history?.length
  ? props.note_history
  : props.client.notes ? [{ id: 0, note: props.client.notes, user_name: null, created_at: null }] : [])

/** بيانات دخول البوابة: مرة بعد الإنشاء (flash) أو دائماً من السيرفر إن وُجدت */
/** سوبر أدمن حقيقي (ليس مجرد full_ui_access لدور مدير) — يطابق استثناء الباكند */
const canCopyPortalCredentials = computed(
  () => authUserIsSuperAdmin(authUser.value) || hasPermission('clients.copy_portal_credentials'),
)
const portalShareFromFlash = computed(() => {
  const f = page.props.flash as { portal_credentials?: { email?: string; has_password?: boolean } | null } | undefined
  const c = f?.portal_credentials
  if (!c || typeof c.email !== 'string')
    return null
  return { email: c.email, has_password: Boolean(c.has_password) }
})
const portalPersistent = computed(() => {
  const p = props.portal_credentials_view
  if (!p || typeof p.email !== 'string')
    return null
  const portalLinked = p.portal_linked !== false
  return {
    email: p.email,
    has_password: Boolean(p.has_password),
    portal_linked: portalLinked,
  }
})
const portalShareBanner = computed(() => {
  if (!canCopyPortalCredentials.value)
    return null
  if (portalShareFromFlash.value) {
    return {
      ...portalShareFromFlash.value,
      portal_linked: true as const,
      variant: 'flash' as const,
    }
  }
  if (portalPersistent.value)
    return { ...portalPersistent.value, variant: 'persistent' as const }
  return null
})

async function copyTextToClipboard(label: string, text: string) {
  try {
    await navigator.clipboard.writeText(text)
    await showAlert('تم النسخ', `تم نسخ ${label} إلى الحافظة.`)
  }
  catch {
    await showAlert('تعذّر النسخ', 'انسخ القيمة يدوياً من الصندوق.')
  }
}

const portalPasswordRevealed = ref(false)
const portalPasswordPlain = ref<string | null>(null)
const portalPasswordLoading = ref(false)

async function fetchPortalPasswordPlain(): Promise<string | null> {
  if (portalPasswordPlain.value)
    return portalPasswordPlain.value
  try {
    portalPasswordLoading.value = true
    const { data } = await axios.get<{ password?: string }>(
      `/leads/${props.client.id}/portal-password`,
      { headers: jsonInertiaFetchHeaders() },
    )
    const p = data?.password
    if (typeof p !== 'string' || p === '') {
      await showAlert('كلمة المرور', 'لا توجد كلمة مرور محفوظة لحساب البوابة.')
      return null
    }
    portalPasswordPlain.value = p
    return p
  }
  catch {
    await showAlert('تعذّر التحميل', 'لا يمكن جلب كلمة المرور. تحقق من الصلاحية أو حاول لاحقاً.')
    return null
  }
  finally {
    portalPasswordLoading.value = false
  }
}

async function togglePortalPasswordVisible() {
  if (portalPasswordRevealed.value) {
    portalPasswordRevealed.value = false
    return
  }
  const p = await fetchPortalPasswordPlain()
  if (p)
    portalPasswordRevealed.value = true
}

async function copyPortalPasswordFromServer() {
  const p = await fetchPortalPasswordPlain()
  if (p)
    await copyTextToClipboard('كلمة المرور', p)
}

async function copyPortalEmailAndPassword() {
  const email = portalShareBanner.value?.email ?? ''
  const p = await fetchPortalPasswordPlain()
  if (!p) {
    if (email)
      await copyTextToClipboard('البريد', email)
    return
  }
  await copyTextToClipboard('البريد وكلمة المرور', `البريد: ${email}\nكلمة المرور: ${p}`)
}

const clientLabel = computed(() =>
  props.client.company
    ? `${props.client.name} — ${props.client.company}`
    : props.client.name,
)

/** المهام متاحة بعد وجود ملف عمل (مشروع) للعميل — وليس اشتراط مستند في الأرشيف */
const canCreateTasks = computed(() =>
  (stats.value.projects_count > 0 || projects.value.length > 0)
  && hasPermission('work.tasks.create'),
)

const taskCreateHref = computed(() => {
  const q = new URLSearchParams()
  q.set('client_id', String(props.client.id))
  if (projects.value.length === 1)
    q.set('project_id', String(projects.value[0].id))

  return `/work/tasks/create?${q.toString()}`
})

const projectCreateHref = computed(() => `/work/projects/create?client_id=${props.client.id}`)

const quoteCreateHref = computed(() => `/finance/price-quotes/create?client_id=${props.client.id}`)
const quoteListHref = computed(() => `/finance/price-quotes?client_id=${props.client.id}`)
const invoiceCreateHref = computed(() => `/finance/invoices/create?client_id=${props.client.id}`)

function openDocumentUploadDialog() {
  documentForm.clearErrors()
  uploadRenewalOpen.value = []
  if (!documentForm.name?.trim())
    documentForm.name = clientLabel.value
  isUploadDialogVisible.value = true
}

function closeUploadDialog() {
  if (documentUploading.value)
    return
  isUploadDialogVisible.value = false
  documentForm.clearErrors()
}

/** الانتقال لتبويب المستندات وفتح نافذة الرفع (كان مفقوداً في السكربت فالأزرار لا تعمل) */
function goToDocumentsAndUpload() {
  currentTab.value = 'documents'
  nextTick(() => openDocumentUploadDialog())
}

function goToProjectsTab() {
  currentTab.value = 'projects'
}

const currentTab = ref('activity')
const isUploadDialogVisible = ref(false)
const isRenewalDialogVisible = ref(false)
/** فتح لوحة «تذكير التجديد» في نافذة الرفع — مصفوفة لمفاتيح اللوحات المفتوحة (واجهة Vuetify 3) */
const uploadRenewalOpen = ref<number[]>([])
const renewalSaving = ref(false)
const renewalTargetId = ref<number | null>(null)
const renewalForm = ref({
  renew_at: '',
  renewal_title: '',
  renewal_description: '',
  reset_renewal_notifications: false,
})

const documentForm = useForm({
  file: null as File[] | null,
  name: '',
  file_type: '',
  notes: '',
  renew_at: '',
  renewal_title: '',
  renewal_description: '',
})

function calendarLinkForRenewal(isoDate: string | null | undefined): string {
  if (!isoDate)
    return '/calendar'
  const d = new Date(`${isoDate}T12:00:00`)
  if (Number.isNaN(d.getTime()))
    return '/calendar'
  const y = d.getFullYear()
  const m = d.getMonth() + 1
  return `/calendar?year=${y}&month=${m}`
}

function openRenewalDialog(doc: Pick<ClientArchiveDocument, 'id' | 'renew_at' | 'renewal_title' | 'renewal_description'>) {
  renewalTargetId.value = doc.id
  renewalForm.value = {
    renew_at: doc.renew_at ?? '',
    renewal_title: doc.renewal_title ?? '',
    renewal_description: doc.renewal_description ?? '',
    reset_renewal_notifications: false,
  }
  isRenewalDialogVisible.value = true
}

async function saveRenewalDialog() {
  if (renewalTargetId.value == null)
    return
  renewalSaving.value = true
  try {
    const xsrfFallback = String((page.props as Record<string, unknown>).csrf_token ?? '')
    await axios.patch(
      `/leads/${props.client.id}/documents/${renewalTargetId.value}`,
      {
        renew_at: renewalForm.value.renew_at || null,
        renewal_title: renewalForm.value.renewal_title || null,
        renewal_description: renewalForm.value.renewal_description || null,
        reset_renewal_notifications: renewalForm.value.reset_renewal_notifications,
      },
      {
        headers: jsonInertiaFetchHeaders(xsrfFallback),
      },
    )
    isRenewalDialogVisible.value = false
    router.reload({ only: ['documents', 'stats'] })
    showAlert('تم حفظ موعد التجديد. سيظهر في التقويم عند وجود تاريخ.', 'success')
  }
  catch (err: any) {
    const data = err?.response?.data
    let msg = data?.message || err?.message || 'فشل الحفظ'
    if (data?.errors && typeof data.errors === 'object') {
      const first = Object.values(data.errors).flat()
      if (first.length)
        msg = String(first[0])
    }
    showAlert(msg, 'error')
  }
  finally {
    renewalSaving.value = false
  }
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    pending: 'warning',
    prospect: 'info',
    planning: 'info',
    todo: 'info',
    in_progress: 'primary',
    review: 'warning',
    on_hold: 'warning',
    completed: 'success',
    cancelled: 'error',
    draft: 'secondary',
    sent: 'info',
    paid: 'success',
    overdue: 'error',
    open: 'warning',
    resolved: 'success',
    closed: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: 'نشط',
    inactive: 'غير نشط',
    pending: 'قيد المراجعة',
    prospect: 'عميل محتمل',
  }
  return labels[status] || 'غير محدد'
}

async function uploadDocument() {
  const files = documentForm.file
  if (!files || (Array.isArray(files) && files.length === 0)) {
    showAlert('الرجاء اختيار ملف', 'warning')
    return
  }
  const file = Array.isArray(files) ? files[0] : files
  const formData = new FormData()
  formData.append('file', file)
  if (documentForm.name)
    formData.append('name', documentForm.name)
  if (documentForm.file_type)
    formData.append('file_type', documentForm.file_type)
  if (documentForm.notes)
    formData.append('notes', documentForm.notes)
  if (documentForm.renew_at)
    formData.append('renew_at', documentForm.renew_at)
  if (documentForm.renewal_title)
    formData.append('renewal_title', documentForm.renewal_title)
  if (documentForm.renewal_description)
    formData.append('renewal_description', documentForm.renewal_description)

  const id = `upload-${Date.now()}-${Math.random().toString(36).slice(2)}`
  uploadProgressList.value.push({ id, name: file.name, progress: 0, status: 'uploading' })
  documentUploading.value = true

  const patchProgress = (p: number) => {
    const idx = uploadProgressList.value.findIndex(x => x.id === id)
    if (idx !== -1)
      uploadProgressList.value[idx].progress = p
  }

  const finalizeRow = (status: 'success' | 'error', message: string) => {
    const idx = uploadProgressList.value.findIndex(x => x.id === id)
    if (idx !== -1) {
      uploadProgressList.value[idx].status = status
      uploadProgressList.value[idx].progress = status === 'success' ? 100 : uploadProgressList.value[idx].progress
      uploadProgressList.value[idx].message = message
    }
    window.setTimeout(() => {
      uploadProgressList.value = uploadProgressList.value.filter(x => x.id !== id)
    }, status === 'success' ? 4500 : 8000)
  }

  try {
    const xsrfFallback = String((page.props as Record<string, unknown>).csrf_token ?? '')
    const { data } = await axios.post(`/leads/${props.client.id}/documents`, formData, {
      headers: inertiaSameOriginHeaders(xsrfFallback),
      onUploadProgress: (e) => {
        const p = e.total ? Math.round((e.loaded / e.total) * 100) : 0
        patchProgress(p)
      },
    })
    const successMsg = (data && data.message) || 'تم حفظ الوثيقة في أرشيف العميل.'
    finalizeRow('success', successMsg)
    isUploadDialogVisible.value = false
    uploadRenewalOpen.value = []
    documentForm.reset()
    documentForm.file = null
    showAlert(successMsg, 'success')
    await router.reload({ only: ['documents', 'stats', 'notifications'], preserveScroll: true })
  }
  catch (err: any) {
    const res = err?.response
    const data = res?.data
    let msg = data?.message || err?.message || 'فشل الرفع'
    if (data?.errors && typeof data.errors === 'object') {
      const first = Object.values(data.errors).flat()
      if (first.length)
        msg = String(first[0])
    }
    finalizeRow('error', msg)
    showAlert(msg, 'error')
  }
  finally {
    documentUploading.value = false
  }
}

async function deleteDocument(documentId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المستند؟')) {
    router.delete(`/leads/${props.client.id}/documents/${documentId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['documents', 'stats'] })
      },
    })
  }
}

async function deleteClientById(clientId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العميل؟ لا يمكن التراجع عن هذا الإجراء.'))
    router.delete(`/leads/${clientId}`, { preserveScroll: true })
}

async function deleteTask(taskId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه المهمة؟')) {
    router.delete(`/work/tasks/${taskId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['tasks', 'stats'] })
      },
    })
  }
}

async function deleteProject(projectId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المشروع؟')) {
    router.delete(`/work/projects/${projectId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['projects', 'stats'] })
      },
    })
  }
}

async function deleteContract(contractId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العقد؟')) {
    router.delete(`/work/contracts/${contractId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['contracts', 'stats'] })
      },
    })
  }
}

async function deleteInvoice(invoiceId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الفاتورة؟')) {
    router.delete(`/finance/invoices/${invoiceId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['invoices', 'stats'] })
      },
    })
  }
}

function getFileIcon(mimeType: string) {
  if (mimeType.includes('pdf'))
    return 'tabler-file-type-pdf'
  if (mimeType.includes('word') || mimeType.includes('document'))
    return 'tabler-file-type-doc'
  if (mimeType.includes('excel') || mimeType.includes('spreadsheet'))
    return 'tabler-file-type-xls'
  if (mimeType.includes('image'))
    return 'tabler-photo'
  if (mimeType.includes('zip'))
    return 'tabler-file-zip'
  return 'tabler-file'
}

const formatMoney = (n: number | string, currency: string) => `${Number(n).toLocaleString('ar-EG')} ${currency}`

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

const activityActionLabels: Record<string, string> = {
  client_created: 'إنشاء عميل',
  client_portal_created: 'حساب دخول للعميل',
  client_updated: 'تحديث بيانات',
  client_deleted: 'حذف عميل',
  document_uploaded: 'رفع مستند',
  document_deleted: 'حذف مستند',
  contract_created: 'إنشاء عقد',
  contract_updated: 'تحديث عقد',
  contract_deleted: 'حذف عقد',
  task_created: 'إنشاء مهمة',
  task_updated: 'تحديث مهمة',
  task_deleted: 'حذف مهمة',
  project_created: 'إنشاء مشروع',
  project_updated: 'تحديث مشروع',
  project_deleted: 'حذف مشروع',
  invoice_created: 'إنشاء فاتورة',
  invoice_updated: 'تحديث فاتورة',
  invoice_deleted: 'حذف فاتورة',
  ticket_created: 'إنشاء تذكرة',
  custody_created: 'إنشاء عهدة',
  custody_updated: 'تحديث عهدة',
  client_file_created: 'ملف عميل',
  client_file_updated: 'تحديث ملف عميل',
  call: 'مكالمة',
  follow_up: 'متابعة',
  meeting: 'اجتماع',
  follow_up_changed: 'موعد المتابعة',
  journey_updated: 'رحلة العميل',
  workflow_updated: 'رحلة العميل',
  workflow_closed: 'رحلة العميل',
  transferred_to_sales: 'تحويل للمبيعات',
  assignment_changed: 'إسناد',
  note: 'ملاحظة',
}

/** تصدير ملف العميل الكامل (نفس مسار السيرفر: PDF أو جدول Excel). */
function exportClientFull(format: 'pdf' | 'excel') {
  goListExport(`/leads/${props.client.id}/export`, format, {})
}

const dialogs = useDialogStore()

const socialLinks = computed(() => {
  const { whatsapp, facebook, instagram } = props.client
  const short = (url: string) => url.replace(/^https?:\/\/(www\.)?/, '')

  return [
    whatsapp && { label: 'واتساب', icon: 'tabler-brand-whatsapp', href: whatsappHref(whatsapp), text: whatsapp },
    facebook && { label: 'فيسبوك', icon: 'tabler-brand-facebook', href: facebook, text: short(facebook) },
    instagram && { label: 'إنستغرام', icon: 'tabler-brand-instagram', href: instagram, text: short(instagram) },
  ].filter(Boolean) as Array<{ label: string; icon: string; href: string; text: string }>
})

const isTransferOpen = ref(false)
const transferForm = useForm({ assigned_to: null as number | null })

function transferToSales() {
  transferForm.post(`/leads/${props.client.id}/transfer-to-sales`, {
    preserveScroll: true,
    onSuccess: () => { transferForm.reset(); isTransferOpen.value = false },
  })
}

const isAssignOpen = ref(false)
const assignForm = useForm({ assigned_to: null as number | null })

function openAssign() {
  assignForm.clearErrors()
  assignForm.assigned_to = props.client.assigned_to ?? null
  isAssignOpen.value = true
}

function saveAssign() {
  assignForm.patch(`/leads/${props.client.id}/assign`, {
    preserveScroll: true,
    onSuccess: () => { isAssignOpen.value = false },
  })
}

const isStageOpen = ref(false)
const stageForm = useForm({ lead_status_id: null as number | null, loss_reason: null as string | null })
const isStageLost = computed(() => (props.lead_statuses as Array<{ id: number; key?: string }> | undefined)?.find(s => s.id === stageForm.lead_status_id)?.key === 'lost')

function openStage() {
  stageForm.clearErrors()
  stageForm.lead_status_id = props.client.lead_status?.id ?? null
  stageForm.loss_reason = props.client.loss_reason ?? null
  isStageOpen.value = true
}

function saveStage() {
  stageForm.patch(`/leads/${props.client.id}/lead-status`, {
    preserveScroll: true,
    onSuccess: () => { isStageOpen.value = false },
  })
}

const noteForm = useForm({ note: '' })

function addNote() {
  noteForm.post(`/leads/${props.client.id}/notes`, {
    preserveScroll: true,
    onSuccess: () => noteForm.reset(),
  })
}

const showMoreDetails = ref(false)
const whatsappLink = computed(() => whatsappHref(props.client.whatsapp || props.client.phone))
const sourceLabel = computed(() => props.client.source === 'حملة' ? 'حملات إعلانية' : props.client.source)

const moreFields = computed(() => [
  ['البريد الإلكتروني', props.client.email],
  ['الشركة', props.client.company],
  ['نوع النشاط التجاري', props.client.activity_type],
  ['العنوان', props.client.address],
  ['الموقع الإلكتروني', props.client.website],
  ['الرقم الضريبي', props.client.tax_number],
].filter(([, v]) => v) as Array<[string, string]>)

const detailFields = computed(() => [
  ['الحالة', props.client.status_label],
  ['المصدر', sourceLabel.value],
  ['الأولوية', props.client.priority],
  ['نوع الوحدة', props.client.unit_type],
  ['مكان الوحدة', props.client.unit_location],
  ['حالة الوحدة', props.client.unit_finishing],
  ['مساحة الوحدة', props.client.unit_area],
  ['الفرع', props.client.branch?.name],
  ['العنوان', props.client.address],
  ['نوع النشاط', props.client.activity_type],
].filter(([, v]) => v) as Array<[string, string]>)

/** قيمة الصفقات غير الخاسرة لكل عملة (لا يوجد حقل ميزانية للعميل) */
const dealsValue = computed(() => {
  const totals: Record<string, number> = {}
  for (const d of deals.value) {
    if (d.stage !== 'lost' && Number(d.value) > 0)
      totals[d.currency] = (totals[d.currency] ?? 0) + Number(d.value)
  }
  return Object.entries(totals).map(([currency, total]) => formatMoney(total, currency)).join(' + ')
})

const completion = computed(() => {
  const c = props.client
  const fields = [c.phone, c.email, c.company, c.activity_type, c.address, c.source, c.priority, c.assigned_to, c.lead_status, c.whatsapp]
  return Math.round(fields.filter(Boolean).length / fields.length * 100)
})

// shortcut: computed from the latest 100 activities the page receives, add server counts if clients exceed that
const contactActivities = computed(() => activities.value.filter(a =>
  props.activity_types?.includes(a.action) || ['call', 'follow_up', 'meeting'].includes(a.action)))
const callsCount = computed(() => contactActivities.value.filter(a => ['call', 'مكالمة'].includes(a.action)).length)

const statCards = computed(() => [
  { label: 'المتابعة التالية', value: props.client.follow_up_at ? formatDateTime(props.client.follow_up_at) : 'لا توجد', icon: 'tabler-calendar-event', color: 'warning' },
  { label: 'آخر تواصل', value: contactActivities.value[0] ? formatDateTime(contactActivities.value[0].created_at) : 'لا يوجد', icon: 'tabler-phone-check', color: 'info' },
  canDeals.value
    ? { label: 'الصفقات', value: stats.value.deals_count ?? 0, icon: 'tabler-handshake', color: 'primary' }
    : { label: 'المشاريع', value: stats.value.projects_count, icon: 'tabler-folder', color: 'primary' },
  ...(showContracts.value
    ? [{ label: 'العقود', value: stats.value.contracts_count, icon: 'tabler-certificate', color: 'success' }]
    : []),
])

const activityDays = computed(() => {
  const days = new Map<string, typeof activities.value>()
  for (const a of activities.value) {
    const day = formatDate(a.created_at)
    days.set(day, [...(days.get(day) ?? []), a])
  }
  return [...days]
})

async function toggleQualified(qualified: boolean) {
  const message = qualified ? 'إلغاء تأهيل هذا العميل؟' : 'تأكيد تأهيل هذا العميل؟'
  if (!await dialogs.showConfirm({ message, variant: qualified ? 'warning' : 'success' }))
    return
  router.visit(`/leads/${props.client.id}/qualify`, { method: qualified ? 'delete' : 'post', preserveScroll: true })
}
</script>

<template>
  <Head :title="`${client.name} - بروفايل العميل`" />

  <div class="premium-page-container client-profile-page client-profile-responsive" dir="rtl">
    <ClientPortalCredentialsCard
      v-if="portalShareBanner"
      class="mb-5"
      :email="portalShareBanner.email"
      :portal-linked="portalShareBanner.portal_linked !== false"
      :has-recoverable-password="portalShareBanner.has_password"
      :password-display="portalPasswordRevealed && portalPasswordPlain ? portalPasswordPlain : '****'"
      :loading="portalPasswordLoading"
      :password-revealed="Boolean(portalPasswordRevealed && portalPasswordPlain)"
      visual="profile"
      @copy-email="copyTextToClipboard('البريد', portalShareBanner.email)"
      @copy-password="copyPortalPasswordFromServer"
      @toggle-reveal="togglePortalPasswordVisible"
      @copy-all="copyPortalEmailAndPassword"
      @copy-email-only="copyTextToClipboard('البريد', portalShareBanner.email)"
    >
      <template #intro>
        <p v-if="portalShareBanner.variant === 'flash'">
          بيانات دخول البوابة بعد آخر إنشاء مع حساب بوابة. كلمة المرور لا تُرسل في الصفحة؛ تُجلب عند النسخ أو الإظهار فقط لمن لديه صلاحية «كشف ونسخ كلمة مرور بوابة العميل» (يمنحها السوبر أدمن من إدارة الأدوار).
        </p>
        <p v-else-if="portalShareBanner.portal_linked === false">
          بريد العميل أدناه — لا يوجد حساب بوابة (دور «عميل») مربوط بهذا البريد حالياً. لإتاحة الدخول للبوابة أنشئ الحساب عند إضافة عميل جديد أو من شاشة تعديل العميل.
        </p>
        <p v-else>
          البريد ظاهر؛ كلمة المرور تظهر كـ **** حتى تطلب إظهارها أو نسخها. الصلاحية الحساسة لا تُمنح تلقائياً لكل من يعرض العميل.
        </p>
      </template>
    </ClientPortalCredentialsCard>
    <!-- Header -->
    <VCard class="glass-card mb-4">
      <VCardText class="pa-4 pa-sm-5">
        <VBtn variant="text" color="secondary" size="small" prepend-icon="tabler-arrow-right" class="mb-3" @click="router.visit('/leads')">
          رجوع
        </VBtn>
        <div class="d-flex align-center gap-3 mb-4">
          <VAvatar size="56" color="primary" variant="tonal" class="text-h5 font-weight-bold flex-shrink-0">
            {{ client.initials }}
          </VAvatar>
          <div class="min-w-0 flex-grow-1">
            <h1 class="text-h5 text-sm-h4 font-weight-bold mb-1">
              {{ client.name }}
            </h1>
            <div class="d-flex align-center flex-wrap gap-2">
              <VChip v-if="client.company || client.activity_type" size="small" variant="tonal" prepend-icon="tabler-building-skyscraper">
                {{ client.company || client.activity_type }}
              </VChip>
              <VChip size="small" variant="tonal" prepend-icon="tabler-calendar-event" :color="client.follow_up_at ? 'warning' : undefined">
                موعد المتابعة التالي: {{ client.follow_up_at ? formatDateTime(client.follow_up_at) : 'لا توجد متابعة مجدولة' }}
              </VChip>
              <VChip :color="getStatusColor(client.status)" size="small" variant="tonal">
                {{ client.status_label }}
              </VChip>
              <BranchChip v-if="client.branch" :branch="client.branch" />
              <VChip v-for="name in client.project_names || []" :key="name" size="small" variant="tonal" prepend-icon="tabler-folder">
                {{ name }}
              </VChip>
              <VChip v-if="client.is_qualified" size="small" color="success" variant="tonal" :closable="hasPermission('clients.edit')" close-label="إلغاء التأهيل" @click:close="toggleQualified(true)">
                مؤهل{{ client.qualifier_name ? ` بواسطة ${client.qualifier_name}` : '' }}
              </VChip>
            </div>
          </div>
          <VBtn icon variant="tonal" color="secondary" size="small" class="flex-shrink-0" aria-label="تفاصيل أكثر" :aria-expanded="showMoreDetails" @click="showMoreDetails = !showMoreDetails">
            <VIcon icon="tabler-info-circle" />
          </VBtn>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <VBtn v-if="hasPermission('clients.edit')" variant="tonal" color="success" prepend-icon="tabler-phone" @click="openActionDrawer('مكالمة', true)">
            اتصال
          </VBtn>
          <VBtn v-if="whatsappLink" variant="tonal" color="success" prepend-icon="tabler-brand-whatsapp" :href="whatsappLink" target="_blank" rel="noopener">
            واتساب
          </VBtn>
          <template v-if="hasPermission('clients.edit')">
            <VBtn variant="tonal" color="warning" prepend-icon="tabler-calendar-plus" @click="openActionDrawer('متابعة')">
              متابعة
            </VBtn>
            <VBtn variant="tonal" color="info" prepend-icon="tabler-user-plus" @click="openAssign">
              إسناد
            </VBtn>
            <VBtn variant="tonal" color="primary" prepend-icon="tabler-arrows-exchange" @click="openStage">
              تغيير المرحلة
            </VBtn>
          </template>
          <VMenu>
            <template #activator="{ props: menuProps }">
              <VBtn v-bind="menuProps" variant="tonal" color="secondary" prepend-icon="tabler-dots">
                المزيد
              </VBtn>
            </template>
            <VList density="compact">
              <VListItem v-if="hasPermission('clients.edit')" :href="`/leads/${client.id}/edit`" prepend-icon="tabler-edit" title="تعديل" />
              <VListItem v-if="!client.is_qualified && hasPermission('clients.edit')" prepend-icon="tabler-rosette-discount-check" title="تأهيل" @click="toggleQualified(false)" />
              <VListItem v-if="client.is_qualified && hasPermission('clients.edit')" prepend-icon="tabler-send" title="تحويل للمبيعات" @click="isTransferOpen = true" />
              <VListItem v-if="hasPermission('work.projects.create')" :href="projectCreateHref" prepend-icon="tabler-folder-plus" title="إضافة مشروع" />
              <VListItem v-if="canUploadClientDocuments" prepend-icon="tabler-cloud-upload" title="إضافة ملف" @click="goToDocumentsAndUpload" />
              <VListItem :href="`/finance/reports/client-statement?client_id=${client.id}`" prepend-icon="tabler-report-money" title="كشف حساب" />
              <template v-if="hasPermission('clients.export')">
                <VDivider />
                <VListItem prepend-icon="tabler-file-type-pdf" title="تصدير ملف PDF" @click="exportClientFull('pdf')" />
                <VListItem :href="`/leads/${client.id}/export?format=html`" target="_blank" rel="noopener" prepend-icon="tabler-printer" title="طباعة / معاينة" />
                <VListItem prepend-icon="tabler-file-spreadsheet" title="تصدير جدول Excel" @click="exportClientFull('excel')" />
              </template>
              <template v-if="hasPermission('clients.delete')">
                <VDivider />
                <VListItem class="text-error" prepend-icon="tabler-trash" title="حذف" @click="deleteClientById(client.id)" />
              </template>
            </VList>
          </VMenu>
        </div>
      </VCardText>
    </VCard>

    <!-- Info strip -->
    <VCard class="glass-card mb-4">
      <VCardText class="pa-4">
        <VRow dense>
          <VCol cols="6" md="3">
            <div class="text-caption text-medium-emphasis">الهاتف</div>
            <div class="font-weight-bold"><bdi dir="ltr">{{ client.phone || '—' }}</bdi></div>
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-caption text-medium-emphasis">المرحلة</div>
            <div class="d-flex flex-wrap gap-1">
              <VChip v-if="client.lead_status" size="small" variant="elevated" :color="client.lead_status.color || undefined">
                {{ client.lead_status.name }}
              </VChip>
              <span v-else>—</span>
              <VChip v-if="client.lead_sub_status" size="small" variant="tonal">
                {{ client.lead_sub_status }}
              </VChip>
              <VChip v-if="client.lead_status?.key === 'lost' && client.loss_reason" size="small" color="error" variant="tonal">
                سبب الخسارة: {{ client.loss_reason }}
              </VChip>
            </div>
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-caption text-medium-emphasis">المسؤول</div>
            <div class="font-weight-bold">{{ client.assignee_name || 'غير مسند' }}</div>
          </VCol>
          <VCol v-if="dealsValue" cols="6" md="3">
            <div class="text-caption text-medium-emphasis">قيمة الصفقات</div>
            <div class="font-weight-bold">{{ dealsValue }}</div>
          </VCol>
        </VRow>
        <VBtn variant="text" size="small" class="mt-2" :append-icon="showMoreDetails ? 'tabler-chevron-up' : 'tabler-chevron-down'" :aria-expanded="showMoreDetails" @click="showMoreDetails = !showMoreDetails">
          تفاصيل أكثر
        </VBtn>
        <VExpandTransition>
          <VRow v-show="showMoreDetails" dense class="mt-1">
            <VCol v-for="[label, value] in moreFields" :key="label" cols="12" sm="6" md="4">
              <div class="text-caption text-medium-emphasis">{{ label }}</div>
              <div class="text-break">{{ value }}</div>
            </VCol>
          </VRow>
        </VExpandTransition>
      </VCardText>
    </VCard>

    <!-- Stat cards -->
    <VRow class="match-height">
      <VCol v-for="card in statCards" :key="card.label" cols="6" md="3">
        <VCard class="glass-card">
          <VCardText class="d-flex align-center gap-3 pa-4">
            <VAvatar :color="card.color" variant="tonal" rounded>
              <VIcon :icon="card.icon" />
            </VAvatar>
            <div class="min-w-0">
              <div class="text-caption text-medium-emphasis">{{ card.label }}</div>
              <div class="text-subtitle-1 font-weight-bold">{{ card.value }}</div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Tabs — scrollable on mobile -->
    <VCard class="glass-card client-tabs-card mt-4 mt-sm-6">
      <div class="client-tabs-wrapper">
        <VTabs
          v-model="currentTab"
          class="premium-tabs client-tabs-responsive"
          slider-color="primary"
          height="56"
          grow
        >
          <VTab value="activity" class="premium-tab client-tab-item">
            <VIcon icon="tabler-activity" class="me-1 me-md-2" size="18" />
            النشاط
            <VChip v-if="activities.length" size="x-small" label class="ms-1" color="primary">
              {{ activities.length }}
            </VChip>
          </VTab>
          <VTab value="overview" class="premium-tab client-tab-item">
            <VIcon icon="tabler-info-circle" class="me-1 me-md-2" size="18" />
            <span class="d-none d-sm-inline">نظرة عامة</span>
            <span class="d-inline d-sm-none">النظرة</span>
          </VTab>
          <VTab value="projects" class="premium-tab client-tab-item">
            <VIcon icon="tabler-folder" class="me-1 me-md-2" size="18" />
            المشاريع
            <VChip v-if="stats.projects_count" size="x-small" label class="ms-1" color="primary">
              {{ stats.projects_count }}
            </VChip>
          </VTab>
          <VTab value="tasks" class="premium-tab client-tab-item">
            <VIcon icon="tabler-checklist" class="me-1 me-md-2" size="18" />
            المهام
            <VChip v-if="stats.tasks_count" size="x-small" label class="ms-1" color="error">
              {{ stats.tasks_count }}
            </VChip>
          </VTab>
          <VTab v-if="showInvoices" value="invoices" class="premium-tab client-tab-item">
            <VIcon icon="tabler-file-invoice" class="me-1 me-md-2" size="18" />
            الفواتير
            <VChip v-if="stats.invoices_count" size="x-small" label class="ms-1" color="info">
              {{ stats.invoices_count }}
            </VChip>
          </VTab>
          <VTab v-if="can_price_quotes" value="price_quotes" class="premium-tab client-tab-item">
            <VIcon icon="tabler-file-invoice" class="me-1 me-md-2" size="18" />
            عروض الأسعار
            <VChip v-if="stats.price_quotes_count" size="x-small" label class="ms-1" color="info">
              {{ stats.price_quotes_count }}
            </VChip>
          </VTab>
          <VTab v-if="can_estimates" value="boq" class="premium-tab client-tab-item">
            <VIcon icon="tabler-ruler-measure" class="me-1 me-md-2" size="18" />
            المقايسات
            <VChip v-if="stats.estimates_count" size="x-small" label class="ms-1" color="info">
              {{ stats.estimates_count }}
            </VChip>
          </VTab>
          <VTab
            v-if="canDeals"
            value="deals"
            class="premium-tab client-tab-item"
          >
            <VIcon icon="tabler-handshake" class="me-1 me-md-2" size="18" />
            الصفقات
            <VChip
              v-if="stats.deals_count"
              size="x-small"
              label
              class="ms-1"
              color="primary"
            >
              {{ stats.deals_count }}
            </VChip>
          </VTab>
          <VTab v-if="showContracts" value="contracts" class="premium-tab client-tab-item">
            <VIcon icon="tabler-certificate" class="me-1 me-md-2" size="18" />
            العقود
            <VChip v-if="stats.contracts_count" size="x-small" label class="ms-1" color="success">
              {{ stats.contracts_count }}
            </VChip>
          </VTab>
          <VTab value="documents" class="premium-tab client-tab-item">
            <VIcon icon="tabler-cloud-lock" class="me-1 me-md-2" size="18" />
            المستندات
            <VChip v-if="stats.documents_count" size="x-small" label class="ms-1" color="warning">
              {{ stats.documents_count }}
            </VChip>
          </VTab>
        </VTabs>
      </div>

      <VDivider class="client-tab-divider" />

      <VWindow v-model="currentTab">
        <VWindowItem value="overview">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <VRow>
              <VCol cols="12" md="7">
                <div class="premium-section-header mb-4 mb-sm-6">
                  <VIcon icon="tabler-address-book" class="me-2 text-primary" />
                  <span class="text-h6 font-weight-bold text-primary">تفاصيل التواصل والبيانات الأساسية</span>
                </div>

                <div class="premium-info-grid">
                  <div class="info-item-wide d-flex align-center p-4 rounded-lg bg-surface-light mb-4">
                    <div class="info-icon-medium primary-gradient me-4">
                      <VIcon icon="tabler-mail" size="24" />
                    </div>
                    <div class="d-flex flex-column">
                      <span class="text-caption client-label">البريد الإلكتروني</span>
                      <a :href="`mailto:${client.email}`" class="text-h6 text-primary text-decoration-none font-weight-bold">
                        {{ client.email }}
                      </a>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap gap-4">
                    <div v-if="client.phone" class="info-item-box d-flex align-center p-4 rounded-lg bg-surface-light flex-grow-1">
                      <div class="info-icon-small success-gradient me-3">
                        <VIcon icon="tabler-phone" size="18" />
                      </div>
                      <div class="d-flex flex-column">
                        <span class="text-caption client-label">رقم الهاتف</span>
                        <bdi dir="ltr" class="text-body-1 font-weight-bold text-success">{{ client.phone }}</bdi>
                      </div>
                    </div>

                    <div v-if="client.website" class="info-item-box d-flex align-center p-4 rounded-lg bg-surface-light flex-grow-1">
                      <div class="info-icon-small info-gradient me-3">
                        <VIcon icon="tabler-world" size="18" />
                      </div>
                      <div class="d-flex flex-column">
                        <span class="text-caption client-label">الموقع الإلكتروني</span>
                        <a :href="client.website" target="_blank" class="text-body-1 font-weight-bold text-info text-decoration-none">
                          {{ client.website?.replace(/^https?:\/\//, '') }}
                        </a>
                      </div>
                    </div>

                    <div v-for="social in socialLinks" :key="social.label" class="info-item-box d-flex align-center p-4 rounded-lg bg-surface-light flex-grow-1">
                      <div class="info-icon-small info-gradient me-3">
                        <VIcon :icon="social.icon" size="18" />
                      </div>
                      <div class="d-flex flex-column min-w-0">
                        <span class="text-caption client-label">{{ social.label }}</span>
                        <a :href="social.href" target="_blank" rel="noopener" class="text-body-1 font-weight-bold text-info text-decoration-none text-truncate" dir="ltr">
                          {{ social.text }}
                        </a>
                      </div>
                    </div>
                  </div>

                  <div v-if="client.address" class="info-item-wide d-flex align-center p-4 rounded-lg bg-surface-light mt-4 mb-4">
                    <div class="info-icon-small warning-gradient me-3">
                      <VIcon icon="tabler-map-pin" size="18" />
                    </div>
                    <div class="d-flex flex-column">
                      <span class="text-caption client-label">العنوان الجغرافي</span>
                      <span class="text-body-1 font-weight-medium">{{ client.address }}</span>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap gap-4 mt-2">
                    <div class="info-item-box d-flex align-center p-4 rounded-lg bg-surface-light flex-grow-1 activity-type-block">
                      <div class="info-icon-small secondary-gradient me-3">
                        <VIcon icon="tabler-briefcase" size="20" />
                      </div>
                      <div class="d-flex flex-column min-w-0">
                        <span class="text-caption client-label mb-1">نوع النشاط التجاري</span>
                        <span class="text-body-1 font-weight-bold">{{ client.activity_type || 'غير محدد' }}</span>
                      </div>
                    </div>

                    <div v-if="client.tax_number" class="info-item-box d-flex align-center p-4 rounded-lg bg-surface-light flex-grow-1">
                      <div class="info-icon-small error-gradient me-3">
                        <VIcon icon="tabler-receipt" size="18" />
                      </div>
                      <div class="d-flex flex-column">
                        <span class="text-caption client-label">الرقم الضريبي</span>
                        <span class="text-body-1 font-weight-bold text-error">{{ client.tax_number }}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" md="5">
                <VCard
                  class="admin-notes-panel h-100"
                  elevation="0"
                  variant="flat"
                >
                  <div class="admin-notes-panel__shell h-100 d-flex flex-column">
                    <div class="admin-notes-panel__accent" aria-hidden="true" />
                    <VCardText class="admin-notes-panel__outer pa-5 pa-sm-6 pa-md-7 flex-grow-1 d-flex flex-column">
                      <div class="d-flex align-start justify-space-between gap-3 flex-wrap mb-5">
                        <div class="d-flex align-start gap-3 min-w-0 flex-grow-1">
                          <div class="admin-notes-panel__icon-ring flex-shrink-0">
                            <VIcon icon="tabler-notebook" size="22" class="text-warning" />
                          </div>
                          <div class="min-w-0 pt-0">
                            <div class="d-flex align-center flex-wrap gap-2 mb-1">
                              <h3 class="admin-notes-panel__heading text-h6 font-weight-bold mb-0">
                                الملاحظات
                              </h3>
                              <VChip
                                size="x-small"
                                variant="tonal"
                                color="warning"
                                class="admin-notes-panel__chip font-weight-medium"
                              >
                                للفريق الداخلي
                              </VChip>
                            </div>
                            <p class="admin-notes-panel__lead text-caption text-medium-emphasis mb-0 lh-md">
                              تظهر هنا فقط داخل النظام — استخدمها للمتابعة والتنسيق بين الأقسام.
                            </p>
                          </div>
                        </div>
                      </div>

                      <form v-if="hasPermission('clients.edit')" class="mb-4" @submit.prevent="addNote">
                        <AppTextarea
                          v-model="noteForm.note"
                          aria-label="ملاحظة جديدة"
                          placeholder="اكتب ملاحظة جديدة"
                          rows="3"
                          :error-messages="noteForm.errors.note"
                        />
                        <VBtn
                          type="submit"
                          color="primary"
                          size="small"
                          class="mt-2"
                          prepend-icon="tabler-plus"
                          :disabled="!noteForm.note.trim()"
                          :loading="noteForm.processing"
                        >
                          إضافة ملاحظة
                        </VBtn>
                      </form>

                      <div
                        class="admin-notes-panel__sheet flex-grow-1 d-flex flex-column"
                        :class="{ 'admin-notes-panel__sheet--empty': !noteEntries.length }"
                      >
                        <div v-if="noteEntries.length" class="admin-notes-panel__scroll">
                          <div v-for="entry in noteEntries" :key="entry.id" class="mb-3">
                            <p class="admin-notes-text mb-1">
                              {{ entry.note }}
                            </p>
                            <div v-if="entry.created_at" class="text-caption text-medium-emphasis">
                              {{ entry.user_name || '—' }} · {{ formatDateTime(entry.created_at) }}
                            </div>
                          </div>
                        </div>
                        <div
                          v-else
                          class="admin-notes-empty flex-grow-1 d-flex flex-column align-center justify-center px-4 py-6 py-md-8"
                        >
                          <DsEmptyState
                            compact
                            title="لا توجد ملاحظات بعد"
                            description="سجّل نقاط المتابعة، تفضيلات التواصل، أو أي تفاصيل تساعد الفريق عند التعامل مع العميل."
                            icon="tabler-notes-off"
                          />
                        </div>
                      </div>
                    </VCardText>
                  </div>
                </VCard>
              </VCol>
              <VCol cols="12">
                <ClientJourney
                  :client-id="client.id"
                  :stages="journey ?? []"
                  :documents="documents"
                  :can-edit="hasPermission('clients.edit')"
                />
              </VCol>
            </VRow>
          </VCardText>
        </VWindowItem>

        <!-- Projects -->
        <VWindowItem value="projects">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!projects.length"
              title="لا توجد مشاريع نشطة"
              description="لم يُنشأ بعد أي مشروع لهذا العميل. أنشئ مشروعاً رسمياً ثم يمكنك ربط المهام به."
              icon="tabler-folder-off"
            >
              <div class="d-flex flex-column flex-sm-row gap-3 align-stretch align-sm-center justify-center flex-wrap">
                <VBtn
                  v-if="hasPermission('work.projects.create')"
                  :href="projectCreateHref"
                  color="primary"
                  size="large"
                  prepend-icon="tabler-folder-plus"
                  class="premium-btn"
                >
                  إنشاء مشروع جديد
                </VBtn>
                <VBtn
                  v-if="canUploadClientDocuments"
                  color="warning"
                  variant="tonal"
                  size="large"
                  prepend-icon="tabler-cloud-upload"
                  class="premium-btn"
                  @click="goToDocumentsAndUpload"
                >
                  إضافة ملف للأرشيف
                </VBtn>
              </div>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-folder" class="me-2 text-primary" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">المشاريع المتعاقد عليها</span>
                </div>
                <div class="d-flex flex-wrap gap-2 align-self-start align-self-sm-center">
                  <VBtn
                    v-if="hasPermission('work.projects.create')"
                    :href="projectCreateHref"
                    color="primary"
                    size="small"
                    prepend-icon="tabler-folder-plus"
                    class="premium-btn"
                  >
                    إنشاء مشروع جديد
                  </VBtn>
                  <VBtn
                    v-if="canUploadClientDocuments"
                    color="warning"
                    variant="tonal"
                    size="small"
                    prepend-icon="tabler-cloud-upload"
                    class="premium-btn"
                    @click="goToDocumentsAndUpload"
                  >
                    إضافة ملف
                  </VBtn>
                </div>
              </div>

              <!-- Mobile: card list -->
              <div class="client-mobile-list d-md-none">
                <VCard v-for="p in projects" :key="p.id" class="client-list-card mb-3" variant="tonal">
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2">
                      <div class="min-w-0 flex-grow-1">
                        <div class="text-body-1 font-weight-bold opacity-70 mb-1">
                          {{ p.code }}
                        </div>
                        <div class="text-subtitle-1 font-weight-bold mb-2">
                          {{ p.name }}
                        </div>
                        <VChip :color="getStatusColor(p.status)" size="x-small" variant="elevated" class="mb-2">
                          {{ p.status_label }}
                        </VChip>
                        <VProgressLinear :model-value="p.progress" color="primary" height="6" rounded class="mb-2" />
                        <span class="text-caption">{{ formatDate(p.start_date) }} – {{ formatDate(p.end_date) }}</span>
                      </div>
                      <div class="d-flex flex-column gap-1 flex-shrink-0 touch-actions">
                        <VBtn :href="p.url" icon size="small" variant="tonal" color="primary" min-width="44" min-height="44">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.projects.edit')" :href="p.edit_url" icon size="small" variant="tonal" color="info" min-width="44" min-height="44">
                          <VIcon icon="tabler-edit" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.projects.delete')" icon size="small" variant="tonal" color="error" min-width="44" min-height="44" @click="deleteProject(p.id)">
                          <VIcon icon="tabler-trash" size="20" />
                        </VBtn>
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </div>

              <div class="premium-table-container client-table-wrap d-none d-md-block">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>الكود</th>
                      <th>اسم المشروع</th>
                      <th>الحالة</th>
                      <th>التقدم</th>
                      <th>الجدول الزمني</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="p in projects" :key="p.id">
                      <td class="font-weight-bold opacity-70">
                        {{ p.code }}
                      </td>
                      <td>
                        <div class="font-weight-bold text-h6">
                          {{ p.name }}
                        </div>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(p.status)" size="small" variant="elevated" class="status-chip-bold">
                          {{ p.status_label }}
                        </VChip>
                      </td>
                      <td class="client-detail-col">
                        <div class="d-flex align-center gap-3">
                          <VProgressLinear
                            :model-value="p.progress"
                            color="primary"
                            height="10"
                            rounded
                            class="premium-progress"
                          />
                          <span class="text-caption font-weight-bold">{{ p.progress }}%</span>
                        </div>
                      </td>
                      <td>
                        <div class="d-flex flex-column">
                          <span class="text-caption">من: {{ formatDate(p.start_date) }}</span>
                          <span class="text-caption">إلى: {{ formatDate(p.end_date) }}</span>
                        </div>
                      </td>
                      <td class="text-end">
                        <div class="d-flex align-center justify-end gap-1">
                          <VTooltip text="عرض">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="p.url" icon variant="text" color="primary" size="small">
                                <VIcon icon="tabler-eye" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('work.projects.edit')" text="تعديل">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="p.edit_url" icon variant="text" color="info" size="small">
                                <VIcon icon="tabler-edit" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('work.projects.delete')" text="حذف">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" icon variant="text" color="error" size="small" @click="deleteProject(p.id)">
                                <VIcon icon="tabler-trash" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- Tasks -->
        <VWindowItem value="tasks">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <VAlert
              v-if="hasPermission('work.tasks.create') && !canCreateTasks"
              type="warning"
              variant="tonal"
              prominent
              border="start"
              class="mb-6 client-gate-alert"
            >
              <div class="d-flex flex-column flex-sm-row align-start align-sm-center gap-3">
                <div class="flex-grow-1">
                  <div class="text-subtitle-1 font-weight-bold mb-1">
                    أنشئ مشروعاً للعميل أولاً
                  </div>
                  <p class="text-body-2 mb-0 opacity-90">
                    المهام تُربط بمشروع. أنشئ مشروعاً من تبويب «المشاريع» أو الزر «إضافة مشروع» أعلى الصفحة، ثم عد لتبويب المهام.
                  </p>
                </div>
                <div class="d-flex flex-column flex-sm-row gap-2 flex-shrink-0">
                  <VBtn
                    v-if="hasPermission('work.projects.create')"
                    color="primary"
                    prepend-icon="tabler-folder-plus"
                    class="text-none"
                    :href="projectCreateHref"
                  >
                    إنشاء مشروع
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    prepend-icon="tabler-folders"
                    class="text-none"
                    @click="goToProjectsTab"
                  >
                    تبويب المشاريع
                  </VBtn>
                </div>
              </div>
            </VAlert>

            <DsEmptyState
              v-if="!tasks.length"
              title="لا توجد مهام لهذا العميل"
              description="لم تُسجّل مهام مرتبطة بهذا العميل بعد — أو لا يمكن إنشاء مهام حتى يوجد مشروع."
              icon="tabler-checklist"
            >
              <VBtn
                v-if="canCreateTasks"
                :href="taskCreateHref"
                color="error"
                size="large"
                prepend-icon="tabler-plus"
                class="premium-btn"
              >
                إنشاء مهمة جديدة
              </VBtn>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-checklist" class="me-2 text-error" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">قائمة المهام والمسؤوليات</span>
                </div>
                <VBtn
                  v-if="canCreateTasks"
                  :href="taskCreateHref"
                  color="error"
                  size="small"
                  prepend-icon="tabler-plus"
                  class="premium-btn align-self-start align-self-sm-center"
                >
                  إضافة مهمة
                </VBtn>
              </div>

              <div class="client-mobile-list d-md-none">
                <VCard v-for="task in tasks" :key="task.id" class="client-list-card mb-3" variant="tonal">
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2">
                      <div class="min-w-0 flex-grow-1">
                        <div class="text-subtitle-1 font-weight-bold mb-1">
                          {{ task.name }}
                        </div>
                        <span class="text-caption opacity-70">{{ task.project?.name || '—' }}</span>
                        <div class="d-flex gap-1 mt-2 flex-wrap">
                          <VChip :color="getPriorityColor(task.priority)" size="x-small" variant="elevated">
                            {{ getPriorityLabel(task.priority) }}
                          </VChip>
                          <VChip :color="getStatusColor(task.status)" size="x-small" variant="tonal">
                            {{ task.status_label }}
                          </VChip>
                        </div>
                        <span :class="{ 'text-error font-weight-bold': new Date(task.due_date || '') < new Date() }" class="text-caption d-block mt-1">{{ formatDate(task.due_date) }}</span>
                      </div>
                      <div class="d-flex flex-column gap-1 flex-shrink-0 touch-actions">
                        <VBtn :href="task.url" icon size="small" variant="tonal" color="primary" min-width="44" min-height="44">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.tasks.edit')" :href="task.edit_url" icon size="small" variant="tonal" color="info" min-width="44" min-height="44">
                          <VIcon icon="tabler-edit" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.tasks.delete')" icon size="small" variant="tonal" color="error" min-width="44" min-height="44" @click="deleteTask(task.id)">
                          <VIcon icon="tabler-trash" size="20" />
                        </VBtn>
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </div>

              <div class="premium-table-container client-table-wrap d-none d-md-block">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>المهمة</th>
                      <th>المشروع المرتبط</th>
                      <th>الأولوية</th>
                      <th>الحالة</th>
                      <th>الاستحقاق</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="task in tasks" :key="task.id">
                      <td>
                        <div class="font-weight-bold text-h6">
                          {{ task.name }}
                        </div>
                      </td>
                      <td>
                        <span class="opacity-70 text-body-1">{{ task.project?.name || '—' }}</span>
                      </td>
                      <td>
                        <VChip :color="getPriorityColor(task.priority)" size="small" variant="elevated" class="status-chip-bold">
                          {{ getPriorityLabel(task.priority) }}
                        </VChip>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(task.status)" size="small" variant="tonal" class="font-weight-bold">
                          {{ task.status_label }}
                        </VChip>
                      </td>
                      <td>
                        <span :class="{ 'text-error font-weight-bold': new Date(task.due_date || '') < new Date() }" class="text-body-2">
                          {{ formatDate(task.due_date) }}
                        </span>
                      </td>
                      <td class="text-end">
                        <div class="d-flex align-center justify-end gap-1">
                          <VBtn icon variant="text" color="primary" :href="task.url">
                            <VIcon icon="tabler-eye" size="20" />
                          </VBtn>
                          <VBtn v-if="hasPermission('work.tasks.edit')" icon variant="text" color="info" :href="task.edit_url">
                            <VIcon icon="tabler-edit" size="20" />
                          </VBtn>
                          <VBtn v-if="hasPermission('work.tasks.delete')" icon variant="text" color="error" @click="deleteTask(task.id)">
                            <VIcon icon="tabler-trash" size="20" />
                          </VBtn>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- Invoices -->
        <VWindowItem v-if="showInvoices" value="invoices">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!invoices.length"
              title="لا توجد فواتير مالية"
              description="لم يُصدر بعد أي مطالبة مالية مسجّلة لهذا العميل في النظام."
              icon="tabler-file-invoice-off"
            >
              <VBtn :href="invoiceCreateHref" color="info" size="large" prepend-icon="tabler-plus" class="premium-btn">
                إنشاء فاتورة جديدة
              </VBtn>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-file-invoice" class="me-2 text-info" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">الفواتير المستحقة والمسددة</span>
                </div>
                <VBtn :href="invoiceCreateHref" color="info" size="small" prepend-icon="tabler-plus" class="premium-btn align-self-start align-self-sm-center">
                  إنشاء فاتورة
                </VBtn>
              </div>

              <div class="client-mobile-list d-md-none">
                <VCard v-for="inv in invoices" :key="inv.id" class="client-list-card mb-3" variant="tonal">
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2">
                      <div class="min-w-0 flex-grow-1">
                        <div class="text-body-1 font-weight-bold mb-1">
                          {{ inv.invoice_number }}
                        </div>
                        <span class="text-subtitle-1 font-weight-bold text-info">{{ formatMoney(inv.total, inv.currency) }}</span>
                        <VChip :color="getStatusColor(inv.status)" size="x-small" variant="elevated" class="mt-2 d-block w-fit">
                          {{ inv.status_label }}
                        </VChip>
                        <span class="text-caption d-block mt-1">{{ formatDate(inv.invoice_date) }} – {{ formatDate(inv.due_date) }}</span>
                      </div>
                      <div class="d-flex flex-column gap-1 flex-shrink-0 touch-actions">
                        <VBtn :href="inv.url" icon size="small" variant="tonal" color="primary" min-width="44" min-height="44">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('finance.invoices.edit')" :href="inv.edit_url" icon size="small" variant="tonal" color="info" min-width="44" min-height="44">
                          <VIcon icon="tabler-edit" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('finance.invoices.delete')" icon size="small" variant="tonal" color="error" min-width="44" min-height="44" @click="deleteInvoice(inv.id)">
                          <VIcon icon="tabler-trash" size="20" />
                        </VBtn>
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </div>

              <div class="premium-table-container client-table-wrap d-none d-md-block">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>رقم الفاتورة</th>
                      <th>المبلغ الإجمالي</th>
                      <th>الحالة</th>
                      <th>تاريخ الإصدار</th>
                      <th>تاريخ الاستحقاق</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="inv in invoices" :key="inv.id">
                      <td class="font-weight-bold">
                        {{ inv.invoice_number }}
                      </td>
                      <td>
                        <span class="text-h6 font-weight-bold text-info">{{ formatMoney(inv.total, inv.currency) }}</span>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(inv.status)" size="small" variant="elevated" class="status-chip-bold">
                          {{ inv.status_label }}
                        </VChip>
                      </td>
                      <td>{{ formatDate(inv.invoice_date) }}</td>
                      <td>{{ formatDate(inv.due_date) }}</td>
                      <td class="text-end">
                        <div class="d-flex align-center justify-end gap-1">
                          <VTooltip text="عرض">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="inv.url" icon variant="text" color="primary" size="small">
                                <VIcon icon="tabler-eye" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('finance.invoices.edit')" text="تعديل">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="inv.edit_url" icon variant="text" color="info" size="small">
                                <VIcon icon="tabler-edit" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('finance.invoices.delete')" text="حذف">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" icon variant="text" color="error" size="small" @click="deleteInvoice(inv.id)">
                                <VIcon icon="tabler-trash" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- Contracts -->
        <VWindowItem v-if="can_price_quotes" value="price_quotes">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!priceQuotes.length"
              title="لا توجد عروض أسعار"
              description="لا توجد سجلات مرتبطة بهذا العميل."
              icon="tabler-file-invoice-off"
            >
              <VBtn :href="quoteCreateHref" color="info" size="large" prepend-icon="tabler-plus" class="premium-btn">عرض سعر جديد</VBtn>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-file-invoice" class="me-2 text-info" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">عروض الأسعار</span>
                </div>
              <div class="d-flex gap-2">
                <VBtn :href="quoteListHref" variant="tonal" color="info" size="small" class="premium-btn">
                  عرض الكل
                </VBtn>
                <VBtn :href="quoteCreateHref" color="info" size="small" prepend-icon="tabler-plus" class="premium-btn">
                  عرض سعر جديد
                </VBtn>
              </div>
              </div>
              <div class="premium-table-container client-table-wrap">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>الرقم</th>
                      <th>المبلغ الإجمالي</th>
                      <th>الحالة</th>
                      <th>تاريخ الإنشاء</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in priceQuotes" :key="row.id">
                      <td class="font-weight-bold">
                        {{ row.quote_number }}
                      </td>
                      <td>
                        <span class="text-h6 font-weight-bold text-info">{{ formatMoney(row.total, row.currency || 'EGP') }}</span>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(row.status)" size="small" variant="elevated" class="status-chip-bold">
                          {{ row.status }}
                        </VChip>
                      </td>
                      <td>{{ formatDate(row.created_at) }}</td>
                      <td class="text-end">
                        <VBtn :href="row.url" icon variant="text" color="primary" size="small">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <VWindowItem v-if="can_estimates" value="boq">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!estimates.length"
              title="لا توجد مقايسات"
              description="لا توجد سجلات مرتبطة بهذا العميل."
              icon="tabler-file-invoice-off"
            >
              
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-ruler-measure" class="me-2 text-info" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">المقايسات</span>
                </div>
              </div>
              <div class="premium-table-container client-table-wrap">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>الرقم</th>
                      <th>المبلغ الإجمالي</th>
                      <th>الحالة</th>
                      <th>تاريخ الإنشاء</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in estimates" :key="row.id">
                      <td class="font-weight-bold">
                        {{ row.number }}
                      </td>
                      <td>
                        <span class="text-h6 font-weight-bold text-info">{{ formatMoney(row.total, row.currency || 'EGP') }}</span>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(row.status)" size="small" variant="elevated" class="status-chip-bold">
                          {{ row.status }}
                        </VChip>
                      </td>
                      <td>{{ formatDate(row.created_at) }}</td>
                      <td class="text-end">
                        <VBtn :href="row.url" icon variant="text" color="primary" size="small">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <VWindowItem v-if="canDeals" value="deals">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!deals.length"
              title="لا توجد صفقات"
              description="لم تُسجّل صفقات لهذا العميل بعد."
              icon="tabler-handshake"
            >
              <VBtn
                v-if="hasPermission('crm.deals.create')"
                :href="`/crm/deals/create?client_id=${client.id}`"
                color="primary"
                size="large"
                prepend-icon="tabler-plus"
                class="premium-btn"
              >
                إنشاء صفقة
              </VBtn>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-handshake" class="me-2 text-primary" size="22" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">صفقات العميل</span>
                </div>
                <VBtn
                  v-if="hasPermission('crm.deals.create')"
                  :href="`/crm/deals/create?client_id=${client.id}`"
                  color="primary"
                  size="small"
                  prepend-icon="tabler-plus"
                  class="premium-btn"
                >
                  إضافة صفقة
                </VBtn>
              </div>
              <VTable class="premium-data-table" hover>
                <thead>
                  <tr>
                    <th>العنوان</th>
                    <th>المرحلة</th>
                    <th>القيمة</th>
                    <th>المالك</th>                    <th />
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in deals" :key="row.id">
                    <td>{{ row.title }}</td>
                    <td>
                      <VChip size="x-small" label color="primary" variant="tonal">
                        {{ row.stage_label }}
                      </VChip>
                    </td>
                    <td>{{ formatMoney(row.value, row.currency) }}</td>
                    <td>{{ row.owner_name || '—' }}</td>                    <td class="text-end">
                      <VBtn :href="row.url" icon variant="text" color="primary" size="small">
                        <VIcon icon="tabler-eye" size="20" />
                      </VBtn>
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>
          </VCardText>
        </VWindowItem>

        <VWindowItem v-if="showContracts" value="contracts">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8">
            <DsEmptyState
              v-if="!contracts.length"
              title="لا توجد عقود مسجّلة"
              description="لم يُوثّق بعد أي عقد تجاري مع هذا العميل في النظام."
              icon="tabler-certificate-off"
            >
              <VBtn :href="`/work/contracts/create?client_id=${client.id}`" color="success" size="large" prepend-icon="tabler-plus" class="premium-btn">
                إنشاء عقد جديد
              </VBtn>
            </DsEmptyState>
            <div v-else>
              <div class="d-flex flex-column flex-sm-row justify-space-between align-stretch align-sm-center gap-3 mb-4 mb-sm-6">
                <div class="premium-section-header">
                  <VIcon icon="tabler-certificate" class="me-2 text-success" size="22" />
                  <span class="text-h6 text-sm-h5 font-weight-bold">العقود والاتفاقات القانونية</span>
                </div>
                <VBtn :href="`/work/contracts/create?client_id=${client.id}`" color="success" size="small" prepend-icon="tabler-plus" class="premium-btn align-self-start align-self-sm-center">
                  إضافة عقد
                </VBtn>
              </div>

              <div class="client-mobile-list d-md-none">
                <VCard v-for="c in contracts" :key="c.id" class="client-list-card mb-3" variant="tonal">
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2">
                      <div class="min-w-0 flex-grow-1">
                        <div class="text-body-1 font-weight-bold mb-1">
                          {{ c.contract_number }}
                        </div>
                        <div class="text-subtitle-1 font-weight-bold mb-1">
                          {{ c.subject }}
                        </div>
                        <span class="text-body-2 font-weight-bold text-success">{{ formatMoney(c.value, c.currency) }}</span>
                        <VChip :color="getStatusColor(c.status)" size="x-small" variant="elevated" class="mt-2 d-block w-fit">
                          {{ c.status_label }}
                        </VChip>
                        <span class="text-caption d-block mt-1">{{ formatDate(c.start_date) }} – {{ formatDate(c.end_date) }}</span>
                      </div>
                      <div class="d-flex flex-column gap-1 flex-shrink-0 touch-actions">
                        <VBtn :href="c.url" icon size="small" variant="tonal" color="primary" min-width="44" min-height="44">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.contracts.edit')" :href="c.edit_url" icon size="small" variant="tonal" color="info" min-width="44" min-height="44">
                          <VIcon icon="tabler-edit" size="20" />
                        </VBtn>
                        <VBtn v-if="hasPermission('work.contracts.delete')" icon size="small" variant="tonal" color="error" min-width="44" min-height="44" @click="deleteContract(c.id)">
                          <VIcon icon="tabler-trash" size="20" />
                        </VBtn>
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </div>

              <div class="premium-table-container client-table-wrap d-none d-md-block">
                <VTable class="premium-data-table" hover>
                  <thead>
                    <tr>
                      <th>رقم العقد</th>
                      <th>موضوع التعاقد</th>
                      <th>القيمة التعاقدية</th>
                      <th>الحالة</th>
                      <th>بدء - انتهاء</th>
                      <th class="text-end">
                        إجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="c in contracts" :key="c.id">
                      <td class="font-weight-bold">
                        {{ c.contract_number }}
                      </td>
                      <td>
                        <div class="font-weight-bold opacity-90">
                          {{ c.subject }}
                        </div>
                      </td>
                      <td>
                        <span class="text-h6 font-weight-bold text-success">{{ formatMoney(c.value, c.currency) }}</span>
                      </td>
                      <td>
                        <VChip :color="getStatusColor(c.status)" size="small" variant="elevated" class="status-chip-bold">
                          {{ c.status_label }}
                        </VChip>
                      </td>
                      <td>
                        <div class="d-flex flex-column opacity-70">
                          <span class="text-caption">{{ formatDate(c.start_date) }}</span>
                          <span class="text-caption">{{ formatDate(c.end_date) }}</span>
                        </div>
                      </td>
                      <td class="text-end">
                        <div class="d-flex align-center justify-end gap-1">
                          <VTooltip text="عرض">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="c.url" icon variant="text" color="primary" size="small">
                                <VIcon icon="tabler-eye" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('work.contracts.edit')" text="تعديل">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" :href="c.edit_url" icon variant="text" color="info" size="small">
                                <VIcon icon="tabler-edit" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                          <VTooltip v-if="hasPermission('work.contracts.delete')" text="حذف">
                            <template #activator="{ props: tProps }">
                              <VBtn v-bind="tProps" icon variant="text" color="error" size="small" @click="deleteContract(c.id)">
                                <VIcon icon="tabler-trash" size="20" />
                              </VBtn>
                            </template>
                          </VTooltip>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- Documents — أرشيف منظم، أولوية للموبايل (لمس كبير، بدون تلميحات تعتمد على hover) -->
        <VWindowItem value="documents">
          <VCardText class="client-tab-content client-documents-tab pa-3 pa-sm-6 pa-md-8">
            <header class="client-documents-hero mb-4 mb-sm-6">
              <div class="client-documents-hero__titles">
                <div class="d-flex align-center flex-wrap gap-2 mb-1">
                  <VIcon icon="tabler-folder-open" class="text-warning" size="26" />
                  <h2 class="text-h6 text-sm-h5 font-weight-bold mb-0">
                    أرشيف المستندات
                  </h2>
                  <VChip
                    v-if="stats.documents_count"
                    size="small"
                    color="warning"
                    variant="tonal"
                    class="font-weight-bold"
                  >
                    {{ stats.documents_count }}
                  </VChip>
                </div>
                <p class="text-body-2 text-medium-emphasis mb-0 client-documents-hero__subtitle">
                  مستندات رسمية ومرفقات العميل — معاينة، تحميل، وتذكير تجديد من مكان واحد.
                </p>
              </div>
              <VBtn
                v-if="canUploadClientDocuments"
                color="primary"
                size="large"
                block
                class="premium-btn client-documents-hero__cta d-sm-none mt-3"
                prepend-icon="tabler-upload"
                @click="openDocumentUploadDialog"
              >
                رفع مستند
              </VBtn>
              <VBtn
                v-if="canUploadClientDocuments"
                color="primary"
                size="default"
                class="premium-btn client-documents-hero__cta d-none d-sm-inline-flex"
                prepend-icon="tabler-upload"
                @click="openDocumentUploadDialog"
              >
                رفع مستند
              </VBtn>
            </header>

            <VCard
              v-if="canUploadClientDocuments"
              variant="tonal"
              class="client-doc-drop-card client-documents-upload-zone mb-4 mb-sm-6 pa-4 pa-sm-6 rounded-xl"
            >
              <div class="text-center mb-4">
                <VAvatar color="primary" variant="tonal" size="52" rounded="lg" class="mb-3">
                  <VIcon icon="tabler-cloud-upload" size="28" />
                </VAvatar>
                <h3 class="text-subtitle-1 font-weight-bold mb-1">
                  إضافة ملف للأرشيف
                </h3>
                <p class="text-body-2 text-medium-emphasis mb-0 px-sm-2">
                  PDF، Word، Excel، صور، ZIP — حتى 10 ميغابايت. يُرسل إشعاراً عند اكتمال الرفع.
                </p>
              </div>
              <div class="d-flex flex-column align-stretch align-sm-center gap-3">
                <VFileInput
                  :model-value="null"
                  label="اختيار ملف سريع"
                  prepend-icon="tabler-paperclip"
                  variant="outlined"
                  density="comfortable"
                  hide-details
                  class="client-doc-quick-input mx-sm-auto"
                  accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.zip"
                  @update:model-value="(v: File[] | File | null) => {
                    const f = Array.isArray(v) ? v[0] : v
                    if (f) {
                      documentForm.file = [f]
                      nextTick(() => openDocumentUploadDialog())
                    }
                  }"
                />
                <VBtn
                  color="primary"
                  variant="flat"
                  size="large"
                  block
                  class="premium-btn"
                  prepend-icon="tabler-adjustments-horizontal"
                  @click="openDocumentUploadDialog"
                >
                  رفع مع الاسم والتجديد والملاحظات
                </VBtn>
              </div>
            </VCard>

            <div v-if="uploadProgressList.length" class="upload-progress-list mb-4 mb-sm-6">
              <div
                v-for="item in uploadProgressList"
                :key="item.id"
                class="upload-progress-item rounded-xl pa-4 mb-3"
                :class="item.status === 'error' ? 'upload-progress-item--error' : item.status === 'success' ? 'upload-progress-item--ok' : 'bg-surface-light'"
              >
                <div class="d-flex align-center gap-3 mb-2">
                  <VIcon
                    :icon="item.status === 'success' ? 'tabler-circle-check' : item.status === 'error' ? 'tabler-alert-circle' : 'tabler-loader-2'"
                    size="22"
                    :class="item.status === 'uploading' ? 'text-primary upload-spin' : item.status === 'success' ? 'text-success' : 'text-error'"
                  />
                  <span class="text-body-2 font-weight-medium text-truncate flex-grow-1">{{ item.name }}</span>
                  <VChip v-if="item.status === 'uploading'" size="x-small" color="primary" variant="tonal">
                    {{ item.progress }}%
                  </VChip>
                  <VChip v-else-if="item.status === 'success'" size="x-small" color="success" variant="tonal">
                    تم
                  </VChip>
                  <VChip v-else size="x-small" color="error" variant="tonal">
                    فشل
                  </VChip>
                </div>
                <VProgressLinear
                  :model-value="item.progress"
                  :color="item.status === 'error' ? 'error' : item.status === 'success' ? 'success' : 'primary'"
                  height="8"
                  rounded
                />
                <p v-if="item.message" class="text-caption mt-2 mb-0" :class="item.status === 'error' ? 'text-error' : 'text-medium-emphasis'">
                  {{ item.message }}
                </p>
              </div>
            </div>

            <div v-if="!documents.length && !uploadProgressList.length" class="client-documents-empty">
              <DsEmptyState
                title="لا توجد مستندات بعد"
                description="لم يُرفع بعد أي ملف للأرشيف. ارفع الهوية، العقود، أو أي مرفقات رسمية تخص هذا العميل."
                icon="tabler-file-off"
              >
                <VCard
                  v-if="canUploadClientDocuments"
                  variant="tonal"
                  color="warning"
                  class="client-archive-empty-upload pa-4 pa-sm-6 rounded-xl mb-4 mx-auto w-100 text-start"
                >
                  <div class="text-center mb-3">
                    <VIcon icon="tabler-upload" size="26" class="text-warning mb-2" />
                    <p class="text-subtitle-2 font-weight-bold mb-1">
                      بدء سريع
                    </p>
                    <p class="text-caption text-medium-emphasis mb-0">
                      اختر ملفاً للانتقال إلى نافذة التفاصيل والرفع
                    </p>
                  </div>
                  <VFileInput
                    :model-value="null"
                    label="اختر ملفاً"
                    prepend-icon="tabler-paperclip"
                    variant="outlined"
                    density="comfortable"
                    hide-details
                    class="client-doc-quick-input"
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.zip"
                    @update:model-value="(v: File[] | File | null) => {
                      const f = Array.isArray(v) ? v[0] : v
                      if (f) { documentForm.file = [f]; openDocumentUploadDialog(); }
                    }"
                  />
                </VCard>
                <VBtn
                  v-if="canUploadClientDocuments"
                  color="primary"
                  size="large"
                  block
                  prepend-icon="tabler-upload"
                  class="premium-btn mx-auto"
                  style="max-width: 360px;"
                  @click="openDocumentUploadDialog"
                >
                  رفع أول مستند
                </VBtn>
              </DsEmptyState>
            </div>

            <div v-else-if="documents.length" class="client-documents-list-wrap">
              <p class="client-documents-section-label text-caption text-medium-emphasis text-uppercase font-weight-bold mb-3">
                الملفات المحفوظة
              </p>
              <div
                v-for="document in documents"
                :key="document.id"
                class="client-doc-row"
              >
                <div class="client-doc-row__top">
                  <div class="client-doc-row__icon" aria-hidden="true">
                    <VIcon :icon="getFileIcon(document.mime_type)" size="26" />
                  </div>
                  <div class="client-doc-row__body min-w-0">
                    <p class="client-doc-row__title text-body-1 font-weight-bold mb-1">
                      {{ document.name }}
                    </p>
                    <p class="client-doc-row__meta text-caption text-medium-emphasis mb-0">
                      {{ document.formatted_file_size }}
                      <span class="client-doc-row__dot" aria-hidden="true">·</span>
                      {{ formatDate(document.created_at) }}
                      <template v-if="document.file_type">
                        <span class="client-doc-row__dot" aria-hidden="true">·</span>
                        {{ document.file_type }}
                      </template>
                    </p>
                    <p v-if="document.uploader" class="text-caption text-medium-emphasis mt-1 mb-0">
                      {{ document.uploader.name }}
                    </p>
                  </div>
                </div>

                <div v-if="document.renew_at || document.has_calendar_reminder" class="client-doc-row__chips">
                  <VChip v-if="document.renew_at" size="small" color="warning" variant="tonal" class="font-weight-medium">
                    تجديد: {{ document.renew_at }}
                  </VChip>
                  <VChip v-if="document.has_calendar_reminder" size="small" color="info" variant="tonal" prepend-icon="tabler-calendar">
                    في التقويم
                  </VChip>
                  <VBtn
                    v-if="document.renew_at"
                    size="small"
                    variant="text"
                    color="primary"
                    class="text-none"
                    :href="calendarLinkForRenewal(document.renew_at)"
                  >
                    فتح التقويم
                  </VBtn>
                </div>

                <div class="client-doc-row__actions" role="group" :aria-label="`إجراءات المستند ${document.name}`">
                  <VBtn
                    icon
                    size="small"
                    variant="tonal"
                    color="info"
                    class="client-doc-action-btn"
                    :href="document.download_url"
                    target="_blank"
                    rel="noopener"
                    :aria-label="`معاينة ${document.name}`"
                  >
                    <VIcon icon="tabler-eye" size="20" />
                  </VBtn>
                  <VBtn
                    icon
                    size="small"
                    variant="tonal"
                    color="primary"
                    class="client-doc-action-btn"
                    :href="document.download_url"
                    target="_blank"
                    download
                    :aria-label="`تحميل ${document.name}`"
                  >
                    <VIcon icon="tabler-download" size="20" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('clients.edit')"
                    icon
                    size="small"
                    variant="tonal"
                    color="warning"
                    class="client-doc-action-btn"
                    :aria-label="`تجديد وتذكير — ${document.name}`"
                    @click="openRenewalDialog(document)"
                  >
                    <VIcon icon="tabler-calendar-plus" size="20" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('clients.edit')"
                    icon
                    size="small"
                    variant="tonal"
                    color="error"
                    class="client-doc-action-btn"
                    :aria-label="`حذف ${document.name}`"
                    @click="deleteDocument(document.id)"
                  >
                    <VIcon icon="tabler-trash" size="20" />
                  </VBtn>
                </div>
              </div>
            </div>

            <VCard
              v-if="canUploadClientDocuments && documents.length"
              variant="tonal"
              class="client-doc-drop-card client-archive-footer-upload mt-6 mt-sm-8 pa-4 pa-sm-6 rounded-xl"
            >
              <div class="d-flex flex-column gap-4">
                <div class="d-flex align-start gap-3">
                  <VAvatar color="primary" variant="tonal" size="44" rounded="lg" class="flex-shrink-0">
                    <VIcon icon="tabler-folder-plus" size="24" />
                  </VAvatar>
                  <div class="min-w-0">
                    <h3 class="text-subtitle-1 font-weight-bold mb-1">
                      إضافة المزيد
                    </h3>
                    <p class="text-body-2 text-medium-emphasis mb-0">
                      ارفع ملفات جديدة دون الرجوع لأعلى الصفحة — نفس الأنواع والحد الأقصى للحجم.
                    </p>
                  </div>
                </div>
                <div class="d-flex flex-column flex-sm-row gap-2 align-stretch">
                  <VFileInput
                    :model-value="null"
                    label="اختيار ملف"
                    prepend-icon="tabler-paperclip"
                    variant="outlined"
                    density="comfortable"
                    hide-details
                    class="client-doc-quick-input client-archive-footer-file-input flex-grow-1"
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.zip"
                    @update:model-value="(v: File[] | File | null) => {
                      const f = Array.isArray(v) ? v[0] : v
                      if (f) {
                        documentForm.file = [f]
                        nextTick(() => openDocumentUploadDialog())
                      }
                    }"
                  />
                  <VBtn
                    color="primary"
                    variant="elevated"
                    size="large"
                    class="premium-btn text-none flex-shrink-0"
                    prepend-icon="tabler-adjustments-horizontal"
                    @click="openDocumentUploadDialog"
                  >
                    تفاصيل الرفع
                  </VBtn>
                </div>
              </div>
            </VCard>
          </VCardText>
        </VWindowItem>

        <!-- Activity -->
        <VWindowItem value="activity">
          <VCardText class="client-tab-content pa-4 pa-sm-6 pa-md-8 activity-window-content">
            <div class="activity-log-header mb-4 mb-sm-8">
              <div class="premium-section-header mb-2">
                <VIcon icon="tabler-activity" class="me-2 text-primary" size="22" />
                <span class="text-h6 text-sm-h5 font-weight-bold">سجل العميل</span>
              </div>
              <p class="text-body-2 text-medium-emphasis client-label mb-0">
                أي حدث يخص هذا العميل (مشاريع، مهام، فواتير، عقود، مستندات) يظهر هنا تلقائياً.
              </p>
            </div>

            <DsEmptyState
              v-if="!activities.length"
              title="لا تحركات في السجل"
              description="سجل الأحداث لهذا العميل فارغ — ستظهر هنا العمليات على المشاريع والمهام والفواتير والعقود والمستندات."
              icon="tabler-history-off"
            />

            <template v-else>
              <div v-for="[day, items] in activityDays" :key="day" class="mb-4">
                <VChip size="small" variant="tonal" class="font-weight-bold mb-2">
                  {{ day }}
                </VChip>
                <VTimeline side="end" align="start" density="compact" truncate-line="both" class="premium-timeline">
                  <VTimelineItem v-for="activity in items" :key="activity.id" dot-color="primary" size="x-small" width="100%">
                    <div class="premium-activity-card pa-4">
                      <p class="text-subtitle-1 font-weight-bold mb-1">
                        {{ activityActionLabels[activity.action] || activity.action }}
                      </p>
                      <p class="text-body-2 mb-2 text-pre-line">
                        {{ activity.description }}
                      </p>
                      <span class="text-caption client-label">
                        {{ formatSystemTime12(activity.created_at) }} · {{ formatDate(activity.created_at) }} · بواسطة: {{ activity.user?.name ?? 'النظام' }}
                      </span>
                    </div>
                  </VTimelineItem>
                </VTimeline>
              </div>
            </template>
          </VCardText>
        </VWindowItem>
      </VWindow>
    </VCard>

    <VRow class="match-height mt-2">
      <VCol cols="12" md="6">
        <VCard class="glass-card" title="ملخص العميل">
          <VCardText>
            <div class="d-flex align-center gap-4 mb-4">
              <VProgressCircular :model-value="completion" :size="80" :width="8" color="primary">
                {{ completion }}%
              </VProgressCircular>
              <span class="text-body-2 text-medium-emphasis">اكتمال بيانات العميل</span>
            </div>
            <div class="d-flex flex-wrap gap-2 mb-3">
              <VChip variant="tonal" color="success">مكالمات: {{ callsCount }}</VChip>
              <VChip variant="tonal" color="info">تواصل آخر: {{ contactActivities.length - callsCount }}</VChip>
              <VChip variant="tonal" color="error">المهام: {{ stats.tasks_count }}</VChip>
              <VChip variant="tonal">الشكاوي: {{ stats.tickets_count }}</VChip>
            </div>
            <div class="text-body-2">
              المتابعة التالية:
              <strong>{{ client.follow_up_at ? formatDateTime(client.follow_up_at) : 'لا توجد متابعة مجدولة' }}</strong>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="6">
        <VCard class="glass-card" title="تفاصيل العميل">
          <VCardText>
            <div v-for="[label, value] in detailFields" :key="label" class="d-flex justify-space-between gap-3 py-1">
              <span class="text-medium-emphasis">{{ label }}</span>
              <span class="font-weight-medium text-end">{{ value }}</span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <p class="text-caption text-medium-emphasis text-center mt-4 mb-0">
      تاريخ الإنشاء: {{ formatDate(client.created_at) }}<template v-if="client.creator_name"> · أنشأه: {{ client.creator_name }}</template>
    </p>

    <ClientAddActionDialog
      v-if="hasPermission('clients.edit')"
      v-model="isActivityDialogVisible"
      :client-id="client.id"
      :client-name="client.name"
      :client-phone="client.phone"
      :statuses="(lead_statuses ?? []) as any"
      :loss-reasons="props.loss_reasons"
      :activity-types="props.activity_types"
      :current-status-id="client.lead_status?.id"
      :initial-type="actionInitialType"
      :auto-dial="actionAutoDial"
      :client-status="client.status"
      :source="client.source ?? null"
      :priority="client.priority ?? null"
      :sources="sources"
      :priorities="priorities"
      :assigned-to="client.assigned_to ?? null"
      :users="sales_owners ?? []"
    />

    <VDialog v-model="isAssignOpen" max-width="460">
      <VCard title="إسناد العميل">
        <VCardText>
          <VAutocomplete v-model="assignForm.assigned_to" :items="sales_owners ?? []" item-title="name" item-value="id" label="المسؤول" clearable :error-messages="assignForm.errors.assigned_to" />
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="assignForm.processing" @click="saveAssign">حفظ</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="isAssignOpen = false">إلغاء</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="isStageOpen" max-width="460">
      <VCard title="تغيير المرحلة">
        <VCardText>
          <VSelect v-model="stageForm.lead_status_id" :items="lead_statuses ?? []" item-title="label" item-value="id" label="المرحلة *" :error-messages="stageForm.errors.lead_status_id" />
          <AppCombobox v-if="isStageLost" v-model="stageForm.loss_reason" :items="loss_reasons ?? []" label="سبب الخسارة" class="mt-3" :error-messages="stageForm.errors.loss_reason" />
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="stageForm.processing" :disabled="!stageForm.lead_status_id" @click="saveStage">حفظ</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="isStageOpen = false">إلغاء</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="isTransferOpen" max-width="460">
      <VCard title="تحويل للمبيعات">
        <VCardText>
          <VAutocomplete v-model="transferForm.assigned_to" :items="sales_owners ?? []" item-title="name" item-value="id" label="مسؤول المبيعات *" :error-messages="transferForm.errors.assigned_to" />
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="transferForm.processing" :disabled="!transferForm.assigned_to" @click="transferToSales">تحويل</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="isTransferOpen = false">إلغاء</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Upload Document Dialog — responsive -->
    <!-- موعد تجديد المستند -->
    <VDialog v-model="isRenewalDialogVisible" max-width="520" persistent content-class="premium-dialog">
      <VCard class="glass-card overflow-hidden">
        <VCardTitle class="pa-5 primary-gradient d-flex align-center gap-3">
          <VIcon icon="tabler-calendar-plus" size="28" />
          <span class="text-h5 font-weight-bold">موعد تجديد / مراجعة المستند</span>
        </VCardTitle>
        <VCardText class="pa-5">
          <p class="text-body-2 text-medium-emphasis mb-4">
            حدد تاريخاً لمراجعة أو تجديد الملف (مثلاً بعد 5 سنوات). يُضاف تلقائياً إلى التقويم، ويُرسل إشعار للفريق قبل الموعد وبتاريخه (حسب الإعدادات).
          </p>
          <AppDateTimePicker
            v-model="renewalForm.renew_at"
            label="تاريخ المراجعة / التجديد"
            variant="outlined"
            class="mb-3"
            clearable
          />
          <VTextField
            v-model="renewalForm.renewal_title"
            label="عنوان التذكير (اختياري)"
            placeholder="يظهر في التقويم والإشعار"
            variant="outlined"
            class="mb-3"
          />
          <VTextarea
            v-model="renewalForm.renewal_description"
            label="وصف التذكير (اختياري)"
            rows="3"
            variant="outlined"
            class="mb-3"
          />
          <VCheckbox
            v-model="renewalForm.reset_renewal_notifications"
            label="إعادة إرسال إشعارات التذكير (بعد تغيير التاريخ)"
            density="comfortable"
            hide-details
            class="mb-2"
          />
          <div class="d-flex gap-2 justify-end pt-2">
            <VBtn variant="tonal" @click="isRenewalDialogVisible = false">
              إلغاء
            </VBtn>
            <VBtn color="primary" :loading="renewalSaving" prepend-icon="tabler-device-floppy" @click="saveRenewalDialog">
              حفظ
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog
      v-model="isUploadDialogVisible"
      max-width="560"
      :fullscreen="smAndDown"
      persistent
      :scrollable="!smAndDown"
      :transition="uploadDialogTransition"
      class="client-doc-upload-overlay"
    >
      <VCard
        class="client-doc-upload-card d-flex flex-column"
        :class="smAndDown ? 'rounded-0 client-doc-upload-card--sheet' : 'rounded-xl'"
        :elevation="smAndDown ? 0 : 12"
      >
        <VCardTitle
          class="client-doc-upload-title d-flex align-center justify-space-between gap-3 pa-4 pa-sm-5 flex-shrink-0"
        >
          <div class="d-flex align-center gap-3 min-w-0 flex-grow-1">
            <VAvatar color="primary" variant="tonal" size="44" rounded="lg" class="flex-shrink-0">
              <VIcon icon="tabler-cloud-upload" size="24" />
            </VAvatar>
            <div class="min-w-0">
              <span class="text-h6 text-sm-h5 font-weight-bold d-block text-high-emphasis text-truncate">
                رفع وثيقة جديدة
              </span>
              <span class="text-caption text-medium-emphasis d-block client-doc-upload-subtitle">
                PDF، Word، Excel، صور، ZIP — بحد أقصى 10 ميغابايت
              </span>
            </div>
          </div>
          <VBtn
            icon
            variant="text"
            color="medium-emphasis"
            rounded="lg"
            :disabled="documentUploading"
            aria-label="إغلاق النافذة"
            class="client-doc-upload-close flex-shrink-0"
            @click="closeUploadDialog"
          >
            <VIcon icon="tabler-x" size="22" />
          </VBtn>
        </VCardTitle>
        <VDivider class="flex-shrink-0 opacity-25" />
        <VCardText class="client-doc-upload-body pa-4 pa-sm-5 flex-grow-1">
          <VForm id="client-doc-upload-form" @submit.prevent="uploadDocument">
            <FormFeedbackSummary form-scoped :inertia-form="documentForm" />

            <p class="text-caption text-medium-emphasis mb-3 client-doc-upload-hint">
              <VIcon icon="tabler-info-circle" size="16" class="me-1 opacity-70" />
              اختر الملف ثم راجع الاسم قبل الحفظ. يمكنك فتح «تذكير التقويم» عند الحاجة.
            </p>

            <VFileInput
              :model-value="documentForm.file"
              label="الملف"
              placeholder="انقر لاختيار ملف"
              persistent-placeholder
              accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.zip"
              :error-messages="documentForm.errors.file"
              prepend-icon="tabler-paperclip"
              variant="outlined"
              density="comfortable"
              show-size
              hide-details="auto"
              class="mb-3 client-doc-upload-file"
              @update:model-value="(v: File[] | File | null) => {
                documentForm.file = v == null ? null : Array.isArray(v) ? v : [v]
              }"
            />
            <div class="d-flex flex-wrap gap-1 mb-4 client-doc-upload-chips" aria-hidden="true">
              <VChip size="x-small" variant="tonal" color="primary" class="font-weight-medium">
                PDF
              </VChip>
              <VChip size="x-small" variant="tonal" color="secondary" class="font-weight-medium">
                Office
              </VChip>
              <VChip size="x-small" variant="tonal" color="info" class="font-weight-medium">
                صور
              </VChip>
              <VChip size="x-small" variant="tonal" class="font-weight-medium">
                ZIP
              </VChip>
            </div>

            <VTextField
              v-model="documentForm.name"
              label="اسم المستند"
              placeholder="اسم يظهر في الأرشيف"
              variant="outlined"
              density="comfortable"
              autocomplete="off"
              class="mb-3"
              :error-messages="documentForm.errors.name"
              hide-details="auto"
            />
            <VTextField
              v-model="documentForm.file_type"
              label="نوع المستند (اختياري)"
              placeholder="مثال: هوية، عقد، شهادة"
              variant="outlined"
              density="comfortable"
              autocomplete="off"
              class="mb-3"
              :error-messages="documentForm.errors.file_type"
              hide-details="auto"
            />
            <VTextarea
              v-model="documentForm.notes"
              label="ملاحظات (اختياري)"
              rows="2"
              auto-grow
              :max-rows="smAndDown ? 4 : 5"
              variant="outlined"
              density="comfortable"
              class="mb-2"
              :error-messages="documentForm.errors.notes"
              hide-details="auto"
            />

            <VExpansionPanels
              v-model="uploadRenewalOpen"
              variant="accordion"
              class="client-doc-upload-expansion"
            >
              <VExpansionPanel :value="0">
                <VExpansionPanelTitle class="text-subtitle-2 font-weight-bold px-0">
                  <VIcon icon="tabler-calendar-plus" size="20" class="me-2" />
                  تذكير تجديد في التقويم (اختياري)
                </VExpansionPanelTitle>
                <VExpansionPanelText class="px-0">
                  <AppDateTimePicker
                    v-model="documentForm.renew_at"
                    label="تاريخ المراجعة / التجديد"
                    variant="outlined"
                    density="comfortable"
                    class="mb-3"
                    hint="يُضاف للتقويم ويُرسل إشعاراً حسب الإعدادات"
                    persistent-hint
                    hide-details="auto"
                  />
                  <VTextField
                    v-model="documentForm.renewal_title"
                    label="عنوان التذكير"
                    placeholder="يظهر في التقويم"
                    variant="outlined"
                    density="comfortable"
                    class="mb-3"
                    hide-details="auto"
                  />
                  <VTextarea
                    v-model="documentForm.renewal_description"
                    label="وصف التذكير"
                    rows="2"
                    variant="outlined"
                    density="comfortable"
                    hide-details="auto"
                  />
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </VForm>
        </VCardText>
        <VDivider class="flex-shrink-0 opacity-25" />
        <VCardActions
          class="client-doc-upload-actions pa-4 pa-sm-5 pt-3 flex-shrink-0 d-flex flex-column flex-sm-row gap-2 gap-sm-3 align-stretch align-sm-center justify-end"
        >
          <VBtn
            variant="tonal"
            color="secondary"
            size="large"
            rounded="lg"
            class="text-none order-2 order-sm-1"
            :disabled="documentUploading"
            @click="closeUploadDialog"
          >
            إلغاء
          </VBtn>
          <VBtn
            form="client-doc-upload-form"
            type="submit"
            color="primary"
            size="large"
            rounded="lg"
            class="text-none order-1 order-sm-2 client-doc-upload-submit"
            :loading="documentUploading"
            prepend-icon="tabler-upload"
          >
            رفع وحفظ
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
/* ========== Client Profile — Theme-aware (Light & Dark) ========== */
.client-profile-page {
  --client-card-bg: rgb(var(--v-theme-surface));
  --client-border: rgba(var(--v-border-color), 0.2);
  --client-border-strong: rgba(var(--v-border-color), 0.35);
  --client-on-surface: rgb(var(--v-theme-on-surface));
  --client-on-surface-muted: rgba(var(--v-theme-on-surface), 0.7);
  --client-overlay: rgba(var(--v-theme-on-surface), 0.04);
  --client-overlay-hover: rgba(var(--v-theme-on-surface), 0.06);
  --client-shadow: rgba(var(--v-theme-on-surface), 0.06);
  --client-shadow-lg: rgba(var(--v-theme-on-surface), 0.12);
}

.premium-page-container {
  max-width: min(1400px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  padding: 1.25rem;
  animation: clientFadeIn 0.4s ease-out;
  box-sizing: border-box;
}

@media (min-width: 960px) {
  .premium-page-container { padding: 1.5rem 2rem; }
}

.client-detail-col {
  min-width: min(150px, 40vw);
  width: auto;
}

@keyframes clientFadeIn {
  from { opacity: 0; transform: translateY(8px); }
  to { opacity: 1; transform: translateY(0); }
}

/* Cards — theme border & shadow */
.glass-card {
  background: var(--client-card-bg) !important;
  border: 1px solid var(--client-border) !important;
  border-radius: 20px !important;
  box-shadow: 0 4px 24px var(--client-shadow) !important;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.glass-card:hover {
  border-color: var(--client-border-strong) !important;
  box-shadow: 0 8px 32px var(--client-shadow-lg) !important;
}

.premium-header-card.client-header-card {
  background: var(--client-card-bg) !important;
  border-color: var(--client-border) !important;
}

.client-header-card .client-name,
.client-header-card .client-company {
  color: var(--client-on-surface);
}

.client-header-card .client-company {
  opacity: 0.85;
}

/* رأس البطاقة: عمود دائماً + صف أزرار بعرض كامل (لا ازدحام بجانب الاسم) */
.client-header-layout {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0;
}

.client-actions-row {
  width: 100%;
  box-sizing: border-box;
  flex-wrap: wrap;
  justify-content: flex-start;
  gap: 0.5rem;
  row-gap: 0.5rem;
  margin-top: 0.75rem;
  padding-top: 0.75rem;
  border-top: 1px solid var(--client-border);
}

.client-tab-divider {
  border-color: var(--client-border) !important;
  opacity: 1;
}

/* Profile avatar — theme primary ring */
.profile-avatar-wrapper {
  position: relative;
  border-radius: 20px;
  padding: 4px;
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)), rgba(var(--v-theme-primary), 0.4));
  box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.25);
}

.profile-avatar-wrapper .status-indicator {
  position: absolute;
  bottom: 4px;
  right: 4px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  border: 2.5px solid var(--client-card-bg);
  z-index: 2;
}
.profile-avatar-wrapper .status-indicator.active {
  background: rgb(var(--v-theme-success));
  box-shadow: 0 0 8px rgba(var(--v-theme-success), 0.5);
}
.profile-avatar-wrapper .status-indicator.inactive {
  background: rgb(var(--v-theme-on-surface));
  opacity: 0.5;
}
.profile-avatar-wrapper .status-indicator.pending {
  background: rgb(var(--v-theme-warning));
  box-shadow: 0 0 8px rgba(var(--v-theme-warning), 0.4);
}
.profile-avatar-wrapper .status-indicator.prospect {
  background: rgb(var(--v-theme-info));
  box-shadow: 0 0 8px rgba(var(--v-theme-info), 0.4);
}

/* Stat cards — theme-based gradients (work in dark & light) */
.stat-card {
  overflow: hidden;
  position: relative;
  border: 1px solid var(--client-border) !important;
  background: var(--client-card-bg) !important;
}

.stat-card::before {
  content: '';
  position: absolute;
  top: -40%;
  right: -40%;
  width: 120%;
  height: 120%;
  background: radial-gradient(circle, var(--stat-glow) 0%, transparent 65%);
  pointer-events: none;
  opacity: 0.5;
}

.stat-card.primary-gradient::before { --stat-glow: rgba(var(--v-theme-primary), 0.2); }
.stat-card.info-gradient::before { --stat-glow: rgba(var(--v-theme-info), 0.2); }
.stat-card.success-gradient::before { --stat-glow: rgba(var(--v-theme-success), 0.2); }
.stat-card.warning-gradient::before { --stat-glow: rgba(var(--v-theme-warning), 0.2); }
.stat-card.secondary-gradient::before { --stat-glow: rgba(var(--v-theme-on-surface), 0.08); }
.stat-card.error-gradient::before { --stat-glow: rgba(var(--v-theme-error), 0.2); }

.primary-gradient {
  --stat-icon-bg: rgba(var(--v-theme-primary), 0.15);
  --stat-text: rgb(var(--v-theme-primary));
}
.info-gradient {
  --stat-icon-bg: rgba(var(--v-theme-info), 0.15);
  --stat-text: rgb(var(--v-theme-info));
}
.success-gradient {
  --stat-icon-bg: rgba(var(--v-theme-success), 0.15);
  --stat-text: rgb(var(--v-theme-success));
}
.warning-gradient {
  --stat-icon-bg: rgba(var(--v-theme-warning), 0.15);
  --stat-text: rgb(var(--v-theme-warning));
}
.secondary-gradient {
  --stat-icon-bg: rgba(var(--v-theme-on-surface), 0.08);
  --stat-text: var(--client-on-surface-muted);
}
.error-gradient {
  --stat-icon-bg: rgba(var(--v-theme-error), 0.15);
  --stat-text: rgb(var(--v-theme-error));
}

.stat-card .stat-icon-wrapper {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--stat-icon-bg, rgba(var(--v-theme-primary), 0.12));
  color: var(--stat-text, rgb(var(--v-theme-primary)));
}

.stat-card .counter-value {
  color: var(--client-on-surface) !important;
}

.stat-card .text-overline {
  color: var(--client-on-surface-muted) !important;
}

/* Tabs — theme text & slider */
.premium-tabs {
  padding: 0 0.75rem;
}

.premium-tabs :deep(.v-tab) {
  font-weight: 600;
  font-size: 0.9375rem;
  height: 56px;
  color: var(--client-on-surface-muted);
  transition: color 0.2s ease;
}

.premium-tabs :deep(.v-tab--selected) {
  color: rgb(var(--v-theme-primary)) !important;
}

.premium-tabs :deep(.v-tab-slider) {
  background: rgb(var(--v-theme-primary));
}

/* Section headers */
.premium-section-header {
  display: flex;
  align-items: center;
  padding-bottom: 0.5rem;
  border-bottom: 2px solid rgba(var(--v-theme-primary), 0.2);
  width: fit-content;
  color: var(--client-on-surface);
}

/* Info blocks — theme surface variant (light/dark safe) */
.client-profile-page .bg-surface-light {
  background: var(--client-overlay) !important;
  border: 1px solid var(--client-border);
  border-radius: 14px;
  color: var(--client-on-surface);
}

.client-profile-page .info-icon-medium,
.client-profile-page .info-icon-small {
  color: var(--client-on-surface);
}

.client-profile-page .info-icon-medium.primary-gradient { background: rgba(var(--v-theme-primary), 0.12) !important; color: rgb(var(--v-theme-primary)) !important; }
.client-profile-page .info-icon-small.success-gradient { background: rgba(var(--v-theme-success), 0.12) !important; color: rgb(var(--v-theme-success)) !important; }
.client-profile-page .info-icon-small.info-gradient { background: rgba(var(--v-theme-info), 0.12) !important; color: rgb(var(--v-theme-info)) !important; }
.client-profile-page .info-icon-small.warning-gradient { background: rgba(var(--v-theme-warning), 0.12) !important; color: rgb(var(--v-theme-warning)) !important; }
.client-profile-page .info-icon-small.secondary-gradient { background: rgba(var(--v-theme-on-surface), 0.08) !important; color: var(--client-on-surface-muted) !important; }
.client-profile-page .info-icon-small.error-gradient { background: rgba(var(--v-theme-error), 0.12) !important; color: rgb(var(--v-theme-error)) !important; }

.client-label {
  color: var(--client-on-surface-muted) !important;
  font-size: 0.75rem;
}

.client-empty-notes {
  color: var(--client-on-surface-muted);
}

.info-icon-medium {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.info-icon-small {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* ملاحظات إدارية — بطاقة محسّنة */
.admin-notes-panel {
  border-radius: 20px !important;
  overflow: hidden;
  background: transparent !important;
}

.admin-notes-panel__shell {
  position: relative;
  border-radius: 20px;
  background: var(--client-overlay);
  border: 1px solid var(--client-border);
  box-shadow: 0 4px 24px var(--client-shadow);
}

.admin-notes-panel__accent {
  position: absolute;
  inset-inline-start: 0;
  top: 0;
  bottom: 0;
  width: 4px;
  border-radius: 20px 0 0 20px;
  background: linear-gradient(
    180deg,
    rgba(var(--v-theme-warning), 0.85) 0%,
    rgba(var(--v-theme-warning), 0.35) 55%,
    rgba(var(--v-theme-primary), 0.25) 100%
  );
}

html[dir='rtl'] .admin-notes-panel__accent {
  border-radius: 0 20px 20px 0;
  inset-inline-start: auto;
  inset-inline-end: 0;
}

.admin-notes-panel__outer {
  position: relative;
  z-index: 1;
}

.admin-notes-panel__icon-ring {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-warning), 0.12);
  border: 1px solid rgba(var(--v-theme-warning), 0.22);
}

.admin-notes-panel__heading {
  color: var(--client-on-surface);
  letter-spacing: -0.01em;
}

.admin-notes-panel__lead {
  max-width: 42ch;
}

.admin-notes-panel__chip :deep(.v-chip__content) {
  letter-spacing: 0.02em;
}

.admin-notes-panel__edit-btn {
  border-radius: 12px !important;
}

.admin-notes-panel__sheet {
  min-height: 200px;
  border-radius: 16px;
  padding: 1.25rem 1.35rem;
  background: rgba(var(--v-theme-surface), 0.45);
  border: 1px solid var(--client-border);
}

@media (min-width: 960px) {
  .admin-notes-panel__sheet {
    padding: 1.5rem 1.65rem;
    min-height: 220px;
  }
}

.admin-notes-panel__sheet--empty {
  background: rgba(var(--v-theme-warning), 0.04);
  border-style: dashed;
  border-color: rgba(var(--v-theme-warning), 0.28);
}

.admin-notes-panel__scroll {
  max-height: min(42vh, 320px);
  overflow-y: auto;
  padding-inline-end: 4px;
  margin-inline-end: -2px;
}

.admin-notes-panel__scroll::-webkit-scrollbar {
  width: 6px;
}

.admin-notes-panel__scroll::-webkit-scrollbar-thumb {
  background: rgba(var(--v-theme-on-surface), 0.18);
  border-radius: 6px;
}

.admin-notes-text {
  color: var(--client-on-surface);
  white-space: pre-wrap;
  word-break: break-word;
  font-size: 0.9375rem;
  line-height: 1.75;
  letter-spacing: 0.01em;
}

.admin-notes-empty {
  color: var(--client-on-surface-muted);
}

.admin-notes-empty__orbit {
  width: 88px;
  height: 88px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.12);
  color: var(--client-on-surface-muted);
}

.admin-notes-empty__hint {
  max-width: 34ch;
  line-height: 1.6;
}

.admin-notes-empty__cta {
  border-radius: 12px !important;
  padding-inline: 1.5rem !important;
}

.lh-md {
  line-height: 1.5;
}

/* نوع النشاط التجاري */
.activity-type-block {
  min-width: 0;
}

/* قائمة تقدم الرفع */
.upload-progress-list {
  border: 1px solid var(--client-border);
  border-radius: 16px;
  padding: 1rem;
  background: var(--client-overlay);
}

.upload-progress-item {
  border: 1px solid var(--client-border);
}
.upload-progress-item--ok {
  border-color: rgba(var(--v-theme-success), 0.45);
  background: rgba(var(--v-theme-success), 0.06);
}
.upload-progress-item--error {
  border-color: rgba(var(--v-theme-error), 0.45);
  background: rgba(var(--v-theme-error), 0.06);
}
.client-doc-drop-card {
  border: 2px dashed var(--client-border-strong) !important;
  background: var(--client-overlay) !important;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
.client-doc-drop-card:hover {
  border-color: rgba(var(--v-theme-primary), 0.45) !important;
  box-shadow: 0 4px 20px var(--client-shadow);
}
.client-doc-quick-input {
  max-width: 420px;
  width: 100%;
}
.client-archive-empty-upload {
  max-width: 480px;
  width: 100%;
}
.client-archive-footer-upload .client-archive-footer-file-input {
  min-width: min(100%, 220px);
}
@media (min-width: 600px) {
  .client-archive-footer-upload .client-archive-footer-file-input {
    min-width: 240px;
  }
}
.client-gate-alert {
  border-radius: 16px !important;
}
@keyframes client-upload-spin {
  to { transform: rotate(360deg); }
}
.upload-spin {
  animation: client-upload-spin 0.9s linear infinite;
}

/* تبويب المستندات — بطاقات صف كامل للموبايل، إجراءات بمسّة واضحة */
.client-documents-tab {
  max-width: 920px;
  margin-inline: auto;
}

.client-documents-hero {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

@media (min-width: 600px) {
  .client-documents-hero {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
  }

  .client-documents-hero__titles {
    flex: 1;
    min-width: 0;
  }

  .client-documents-hero__titles + .client-documents-hero__cta {
    flex-shrink: 0;
  }
}

.client-documents-hero__subtitle {
  line-height: 1.5;
  max-width: 42rem;
}

.client-documents-section-label {
  letter-spacing: 0.06em;
}

.client-documents-upload-zone {
  border-width: 2px !important;
}

.client-documents-list-wrap {
  display: flex;
  flex-direction: column;
  gap: 0;
}

.client-doc-row {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 1rem 1rem 1rem 1rem;
  margin-bottom: 0.75rem;
  border-radius: 16px;
  border: 1px solid var(--client-border);
  background: var(--client-card-bg);
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.client-doc-row:last-child {
  margin-bottom: 0;
}

@media (hover: hover) {
  .client-doc-row:hover {
    border-color: var(--client-border-strong);
    box-shadow: 0 4px 16px var(--client-shadow);
  }
}

.client-doc-row__top {
  display: flex;
  align-items: flex-start;
  gap: 0.875rem;
}

.client-doc-row__icon {
  flex-shrink: 0;
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-primary), 0.12);
  color: rgb(var(--v-theme-primary));
}

.client-doc-row__title {
  word-break: break-word;
  line-height: 1.35;
}

.client-doc-row__meta {
  line-height: 1.5;
}

.client-doc-row__dot {
  opacity: 0.5;
  padding: 0 0.2em;
}

.client-doc-row__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.client-doc-row__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  padding-top: 0.25rem;
  border-top: 1px solid var(--client-border);
  margin-inline: -0.25rem;
  padding-inline: 0.25rem;
  padding-bottom: 0.125rem;
}

@media (min-width: 600px) {
  .client-doc-row__actions {
    justify-content: flex-end;
  }
}

.client-doc-action-btn.v-btn {
  min-width: 44px !important;
  min-height: 44px !important;
}

.client-documents-empty .premium-empty-state {
  padding-top: 2rem;
  padding-bottom: 2rem;
}

/* Empty states — theme icons */
.premium-empty-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 3rem 1rem;
}

.premium-empty-state .empty-state-visual {
  width: 88px;
  height: 88px;
  border-radius: 24px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
}
.premium-empty-state .empty-state-visual.primary-gradient { background: linear-gradient(135deg, rgb(var(--v-theme-primary)), rgba(var(--v-theme-primary), 0.8)) !important; }
.premium-empty-state .empty-state-visual.info-gradient { background: linear-gradient(135deg, rgb(var(--v-theme-info)), rgba(var(--v-theme-info), 0.8)) !important; }
.premium-empty-state .empty-state-visual.success-gradient { background: linear-gradient(135deg, rgb(var(--v-theme-success)), rgba(var(--v-theme-success), 0.8)) !important; }
.premium-empty-state .empty-state-visual.warning-gradient { background: linear-gradient(135deg, rgb(var(--v-theme-warning)), rgba(var(--v-theme-warning), 0.8)) !important; }
.premium-empty-state .empty-state-visual.error-gradient { background: linear-gradient(135deg, rgb(var(--v-theme-error)), rgba(var(--v-theme-error), 0.8)) !important; }

.premium-empty-state h3 { color: var(--client-on-surface); }
.premium-empty-state p { color: var(--client-on-surface-muted); }

/* Tables */
.premium-table-container {
  background: var(--client-overlay);
  border: 1px solid var(--client-border);
  border-radius: 16px;
  overflow: hidden;
}

.premium-data-table {
  background: transparent !important;
}

.premium-data-table :deep(thead tr) {
  background: var(--client-overlay);
}

.premium-data-table :deep(th) {
  color: var(--client-on-surface-muted) !important;
  font-weight: 600 !important;
  font-size: 0.8125rem !important;
  letter-spacing: 0.02em;
}

.premium-data-table :deep(tbody td) {
  color: var(--client-on-surface);
}

.premium-data-table :deep(tbody tr:hover) {
  background: var(--client-overlay-hover) !important;
}

.status-chip-bold {
  font-weight: 600;
  letter-spacing: 0.02em;
}

.premium-progress { transition: all 0.4s ease; }

/* Activity timeline */
.premium-timeline :deep(.v-timeline-divider__dot) {
  background: rgb(var(--v-theme-primary)) !important;
  box-shadow: 0 0 0 4px rgba(var(--v-theme-primary), 0.2);
}

.premium-activity-card {
  background: var(--client-overlay) !important;
  border: 1px solid var(--client-border);
  border-radius: 14px;
  color: var(--client-on-surface);
  transition: background 0.2s ease;
}

.premium-activity-card:hover {
  background: var(--client-overlay-hover) !important;
}

.activity-log-header .client-label {
  max-width: 560px;
}

/* Buttons & dialog */
.premium-btn {
  font-weight: 600;
  letter-spacing: 0.02em;
  text-transform: none;
  border-radius: 12px;
}

.premium-back-btn {
  border: 1px solid var(--client-border);
}

.premium-dialog :deep(.v-overlay__content) {
  border-radius: 20px;
  overflow: hidden;
  border: 1px solid var(--client-border);
}

/* Dialog header — theme primary */
.client-profile-page .primary-gradient.d-flex {
  background: rgba(var(--v-theme-primary), 0.12) !important;
  color: rgb(var(--v-theme-primary)) !important;
  border-bottom: 1px solid var(--client-border);
}

.premium-input :deep(.v-field) {
  background: var(--client-overlay);
  border-radius: 12px;
}

.premium-input-file :deep(.v-field) {
  background: var(--client-overlay);
  border-radius: 12px;
}

/* ========== Responsive UI/UX — Mobile-first, جميع الشاشات ========== */
.client-profile-responsive {
  padding-left: max(1rem, env(safe-area-inset-left));
  padding-right: max(1rem, env(safe-area-inset-right));
  padding-bottom: max(1rem, env(safe-area-inset-bottom));
}

@media (max-width: 599px) {
  .premium-page-container {
    padding: 0.75rem 1rem;
  }

  .client-header-inner {
    padding: 1rem !important;
  }

  .client-header-main {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
  }

  .client-back-btn {
    min-width: 44px;
    min-height: 44px;
  }

  .client-actions-row {
    margin-top: 0.625rem;
    padding-top: 0.625rem;
  }

  .client-action-btn {
    min-height: 44px;
    flex: 1;
    min-width: 0;
  }

  .glass-card {
    border-radius: 16px !important;
  }

  .client-stat-card .stat-card-inner {
    padding: 0.5rem 0.25rem !important;
  }

  .client-stat-card .stat-icon-wrapper {
    width: 36px;
    height: 36px;
    border-radius: 10px;
  }

  .premium-empty-state {
    padding: 2rem 0.75rem;
  }

  .premium-empty-state .empty-state-visual {
    width: 72px;
    height: 72px;
    border-radius: 20px;
  }

  .premium-empty-state h3 {
    font-size: 1.15rem;
  }

  .client-tab-content .info-item-wide,
  .client-tab-content .info-item-box {
    padding: 0.75rem 1rem !important;
  }

  .client-tab-content .info-icon-medium {
    width: 40px;
    height: 40px;
    border-radius: 12px;
  }

  .client-tab-content .info-icon-small {
    width: 32px;
    height: 32px;
  }

  .admin-notes-panel__outer {
    padding: 1rem 1.15rem !important;
  }

  .admin-notes-panel__sheet {
    padding: 1rem 1.1rem !important;
    min-height: 180px;
  }

  .admin-notes-panel__scroll {
    max-height: 260px;
  }

  .premium-activity-card {
    padding: 0.75rem 1rem !important;
  }

  .premium-timeline :deep(.v-timeline-item__opposite) {
    flex: 0 0 auto !important;
    min-width: 6rem !important;
    max-width: min(52vw, 11rem);
    width: max-content !important;
    padding-bottom: 0.25rem;
    word-break: normal !important;
    overflow-wrap: normal;
  }

  .premium-timeline :deep(.app-timeline-opposite-text) {
    word-break: normal !important;
    white-space: nowrap;
  }
}

@media (min-width: 600px) {
  .client-header-main {
    display: flex;
    align-items: center;
    gap: 1rem;
    flex: 0 1 auto;
    min-width: 0;
    width: 100%;
  }

  .client-actions-row {
    margin-top: 0.875rem;
    padding-top: 0.875rem;
  }
}

/* Tabs: scroll on small screens so all tabs visible */
.client-tabs-wrapper {
  overflow: hidden;
}

@media (max-width: 959px) {
  .client-tabs-wrapper :deep(.v-tabs__container) {
    overflow-x: auto;
    overflow-y: hidden;
    flex-wrap: nowrap;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
  }

  .client-tabs-wrapper :deep(.v-tab) {
    flex: 0 0 auto;
    min-width: max-content;
    padding-inline: 0.75rem;
    font-size: 0.8125rem;
  }

  .client-tabs-card .glass-card {
    border-radius: 16px 16px 0 0 !important;
  }
}

/* Mobile list cards — touch-friendly */
.client-list-card {
  border-radius: 14px !important;
  border: 1px solid var(--client-border);
}

.client-list-card :deep(.v-card-text) {
  padding: 1rem !important;
}

.touch-actions .v-btn {
  min-width: 44px;
  min-height: 44px;
}

/* Table: horizontal scroll on tablet if needed */
.client-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.client-table-wrap .premium-data-table {
  min-width: 600px;
}

/* نافذة رفع الوثيقة — سطح مكتبي مركز؛ وعلى الموبايل: لsheet من الأسفل + شريط إجراءات مع safe-area */
.client-doc-upload-overlay :deep(.v-overlay__content) {
  width: 100%;
  max-width: min(560px, calc(100vw - 1.5rem));
  margin-inline: auto;
}

@media (max-width: 959.98px) {
  .client-doc-upload-overlay :deep(.v-overlay__content) {
    max-width: 100%;
    width: 100%;
    margin: 0;
    min-height: 100dvh;
    align-self: stretch;
  }
}

.client-doc-upload-card {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-border-color), 0.18);
  max-height: min(90dvh, 900px);
  overflow: hidden;
}

.client-doc-upload-card--sheet {
  max-height: none;
  min-height: 100dvh;
  min-height: 100lvh;
  border: none;
  border-radius: 0 !important;
}

.client-doc-upload-title {
  background: rgba(var(--v-theme-primary), 0.07);
  border-block-end: 1px solid rgba(var(--v-border-color), 0.1);
}

.client-doc-upload-card--sheet .client-doc-upload-title {
  padding-top: calc(1rem + env(safe-area-inset-top, 0px)) !important;
}

.client-doc-upload-subtitle {
  line-height: 1.35;
  margin-top: 2px;
}

.client-doc-upload-hint {
  display: flex;
  align-items: flex-start;
  gap: 2px;
  line-height: 1.45;
  padding: 0.5rem 0.65rem;
  border-radius: 10px;
  background: rgba(var(--v-theme-primary), 0.06);
  border: 1px solid rgba(var(--v-theme-primary), 0.12);
}

.client-doc-upload-close {
  min-width: 44px;
  min-height: 44px;
}

.client-doc-upload-body {
  overflow-y: auto;
  overflow-x: hidden;
  -webkit-overflow-scrolling: touch;
  min-height: 0;
  overscroll-behavior: contain;
}

.client-doc-upload-chips {
  opacity: 0.92;
}

.client-doc-upload-file :deep(.v-field__input) {
  flex-wrap: wrap;
}

.client-doc-upload-expansion {
  margin-top: 4px;
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 12px;
  overflow: hidden;
}

.client-doc-upload-expansion :deep(.v-expansion-panel-title) {
  min-height: 52px;
  padding-inline: 12px !important;
}

.client-doc-upload-expansion :deep(.v-expansion-panel-text__wrapper) {
  padding: 8px 12px 16px !important;
}

.client-doc-upload-actions {
  background: rgb(var(--v-theme-surface));
  border-block-start: 1px solid rgba(var(--v-border-color), 0.08);
  box-shadow: 0 -4px 24px rgba(var(--v-theme-on-surface), 0.06);
  padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px)) !important;
  padding-inline: calc(1rem + env(safe-area-inset-left, 0px)) calc(1rem + env(safe-area-inset-right, 0px)) !important;
}

@media (min-width: 600px) {
  .client-doc-upload-actions {
    padding-inline: 1.25rem !important;
    padding-bottom: 1rem !important;
  }
}

@media (max-width: 599.98px) {
  .client-doc-upload-submit {
    width: 100%;
  }

  .client-doc-upload-actions .v-btn {
    min-height: 48px;
  }
}
</style>
