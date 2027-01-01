<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import AssigneePicker from '@/components/AssigneePicker.vue'
import DesignReviewChip from '@/components/DesignReviewChip.vue'
import InspectionCardDialog from '@/components/InspectionCardDialog.vue'
import StageFieldRows, { type StageFieldRow, toFields } from '@/components/StageFieldRows.vue'
import StageFields from '@/components/StageFields.vue'
import StageHandoverDialog, { type NextStage } from '@/components/StageHandoverDialog.vue'
import type { StageField } from '@/components/StageFields.vue'
import { usePermission } from '@/composables/usePermission'
import { assigneeIds } from '@/utils/assignees'
import { formatDateTimeSmart, toPickerDateTime } from '@/utils/date'
import { costTypeItems, entryItems } from '@/utils/journeyEntry'
import { whatsappHref } from '@/utils/phoneLinks'
import { suggestStageIcons } from '@/utils/stageIconSuggestions'
import { type StageRole, roleAfterDepartment, rolesFor } from '@/utils/stageRoles'

interface Step { key: string; own?: boolean; label: string; icon?: string | null; role: string; last: boolean; file_type: string | null; file_types?: string[]; merged_keys?: string[]; can_upload?: boolean; fields?: StageField[]; off?: string[]; can_fill?: boolean; role_title?: string | null; department?: string | null; passed?: boolean }
interface Assignment { stage: string; user: string | null; assigned_at: string | null; completed_at: string | null; sent?: boolean; returned?: boolean; values?: Record<string, any> }
interface Doc { id: number; name: string; file_type: string | null; mime_type: string | null; download_url: string; formatted_file_size: string; version?: number | null; review_status?: 'approved' | 'revision' | null; review_note?: string | null; can_review?: boolean }

const props = defineProps<{
  stageAdmin?: { types: Array<{ value: string; title: string }>; states: Array<{ value: string; title: string }>; roles: StageRole[]; removed: Array<{ key: string; label: string }>; departments?: Array<{ value: string; title: string }>; can?: { add?: boolean; edit?: boolean; delete?: boolean; merge?: boolean } } | null
  history?: Array<{ id: number; title: string; description?: string | null; meta: string }> | null
  clientId: number
  steps: Step[]
  assignments: Assignment[]
  visibleStages: string[]
  canWorkflow: boolean
  canEnd?: boolean
  stagePermissions?: Record<string, string[]>
  canStartJourney: boolean
  canSetEntry?: boolean
  isAdmin: boolean
  users: Array<{ id: number; name: string }>
  assigneeId?: number | null
  helperIds?: number[]
  documents?: Doc[]
  offerReady?: { quote: boolean; boq?: boolean; contracted?: boolean } | null
  contractUrl?: string | null
  visitAt?: string | null
  nextStage?: NextStage | null
  // لمدير القسم فقط: موظفو قسمه المؤهلون للمرحلة المفتوحة
  assignCandidates?: Array<{ id: number; name: string }> | null
  visitLocation?: string | null
  canSetLocation?: boolean
  stageNotes?: Array<{ id: number; stage: string; note: string; user: string | null; created_at: string | null }>
  meeting?: { meeting_at?: string | null; meeting_mode?: string | null; cost_type?: string | null; notes?: string | null; outcome?: string | null; held_at?: string | null; attendee_id?: number | null; attendee_name?: string | null; attendees?: { id: number; name: string; owner: boolean }[]; can_record: boolean } | null
  visitFee?: { recorded: boolean; confirmed: boolean; free: boolean; amount: number | null; can_record: boolean; can_waive: boolean } | null
  price3d?: { recorded: boolean; paid: boolean; amount: number | null; can_record: boolean; quote_id?: number | null; can_create_quote?: boolean } | null
  clientPhone?: string | null
  clientEmail?: string | null
  needsQualify?: boolean
  needsData?: boolean
  offerTabs?: Array<{ value: string; label: string; icon: string }>
}>()

const emit = defineEmits<{ openTab: [tab: string] }>()

// المراحل المعروضة هي visible_stages فقط؛ آخر صف لكل مرحلة هو الحالي
const rows = computed(() => {
  const steps = props.steps.filter(s => props.visibleStages.includes(s.key))
  const lastOf = (key: string) => [...props.assignments].reverse().find(x => x.stage === key) ?? null
  const openIndex = steps.findIndex((s) => {
    const a = lastOf(s.key)

    return a && !a.completed_at
  })

  return steps.map((s, i) => {
    const a = lastOf(s.key)
    // مرحلة مرّ العميل من مكانها دون صف (أضيفت أو نُقلت بعده): لا تُعرض منتظرة ولا يرجع إليها زر «السابقة»
    // سابقة لنقطة البداية: منجزة ما لم تكن الرحلة رجعت إليها أو قبلها
    const passed = !!s.passed && (openIndex < 0 || i < openIndex) && (!a || a.returned)
    const skipped = !a && !passed && (openIndex >= 0 ? i < openIndex : steps.slice(i + 1).some(n => lastOf(n.key)))
    const status = passed ? 'done' : skipped ? 'skipped' : !a ? 'pending' : a.returned ? 'returned' : a.completed_at ? 'done' : 'open'

    return { ...s, a, status }
  })
})
const openRow = computed(() => rows.value.find(r => r.status === 'open') ?? null)
const prevStage = computed(() => {
  const i = rows.value.findIndex(r => r.status === 'open')

  return i > 0 ? rows.value.slice(0, i).reverse().find(r => r.status !== 'skipped') ?? null : null
})

const statusMeta: Record<string, { text: string; color: string; icon: string }> = {
  pending: { text: 'لم تبدأ', color: 'secondary', icon: 'tabler-clock' },
  open: { text: 'جارية', color: 'warning', icon: 'tabler-progress' },
  done: { text: 'مكتملة', color: 'success', icon: 'tabler-circle-check' },
  skipped: { text: 'لم تمر بها', color: 'secondary', icon: 'tabler-player-skip-forward' },
  returned: { text: 'اترجّعت', color: 'error', icon: 'tabler-arrow-back-up' },
}
const stageIcons: Record<string, string> = { data: 'tabler-id', booking: 'tabler-calendar-event', visit: 'tabler-helmet', design2d: 'tabler-ruler-2', meeting: 'tabler-users', price3d: 'tabler-stack-2', design3d: 'tabler-cube', shop_drawing: 'tabler-ruler-measure', materials: 'tabler-calculator', boq_pricing: 'tabler-cash', offer: 'tabler-file-text' }
const iconOf = (key: string, icon?: string | null) => icon || stageIcons[key] || 'tabler-flag'
const iconChoices = [...new Set([...Object.values(stageIcons), 'tabler-flag', 'tabler-user', 'tabler-phone', 'tabler-message', 'tabler-brand-whatsapp', 'tabler-mail', 'tabler-map-pin', 'tabler-home', 'tabler-building', 'tabler-eye', 'tabler-camera', 'tabler-pencil', 'tabler-palette', 'tabler-ruler-measure', 'tabler-armchair', 'tabler-sofa', 'tabler-lamp', 'tabler-paint', 'tabler-hammer', 'tabler-tools', 'tabler-truck', 'tabler-package', 'tabler-shopping-cart', 'tabler-cash', 'tabler-receipt', 'tabler-file-invoice', 'tabler-clipboard-check', 'tabler-signature', 'tabler-heart-handshake', 'tabler-rosette-discount-check', 'tabler-key', 'tabler-star'])]

const counted = computed(() => rows.value.filter(r => r.status !== 'skipped'))
const doneCount = computed(() => counted.value.filter(r => r.status === 'done').length)
const percent = computed(() => counted.value.length ? Math.round(doneCount.value / counted.value.length * 100) : 0)

// البطاقة المختارة؛ الافتراضي المرحلة المفتوحة، ويعود إليها عند تغيرها
const picked = ref<string | null>(null)
watch(() => openRow.value?.key, () => { picked.value = null })
const current = computed(() => rows.value.find(r => r.key === picked.value)
  ?? openRow.value
  ?? [...rows.value].reverse().find(r => r.status === 'done')
  ?? rows.value[0]
  ?? null)
// الأدمن يعيد فتح مرحلة سابقة للمفتوحة ليعيد إجراءها، ثم تسير الرحلة بالترتيب من عندها
const canReopen = computed(() => {
  const r = current.value
  if (!props.isAdmin || !r || r.status === 'open')
    return false
  // مرحلة أضيفت بعد اكتمال الرحلة: لا طريق إليها غير فتحها من هنا
  if (r.status === 'pending')
    return !openRow.value && rows.value.some(x => x.status === 'done')

  return !openRow.value || rows.value.indexOf(r) < rows.value.indexOf(openRow.value)
})
// صفوف المرحلة كلها (تتعدد بعد الإرجاع)
const attempts = computed(() => props.assignments.filter(a => a.stage === current.value?.key))

// بيانات المرحلة المختارة في شبكة واحدة لكل المراحل
interface Fact { icon: string; label: string; value: string; hint?: string }
const facts = computed<Fact[]>(() => {
  const c = current.value
  if (!c)
    return []
  const { visitAt, visitFee: fee, meeting, price3d: price } = props
  const open = c.status === 'open'
  const list: Array<Fact | false | null | undefined> = [
    { icon: 'tabler-user', label: 'المسؤول', value: c.a?.user || c.role_title || '—', hint: c.a?.user ? c.role_title ?? undefined : undefined },
    { icon: 'tabler-calendar-plus', label: 'تاريخ الإسناد', value: stamp(c.a?.assigned_at) },
    !!c.a?.completed_at && { icon: 'tabler-calendar-check', label: c.a.returned ? 'تاريخ الإرجاع' : 'تاريخ الإنجاز', value: stamp(c.a.completed_at) },
    !!visitAt && ['booking', 'visit'].includes(c.key) && { icon: 'tabler-calendar-event', label: 'موعد المعاينة', value: stamp(visitAt) },
    !!fee && c.key === 'visit' && (open || fee.recorded || fee.free) && {
      icon: 'tabler-cash',
      label: 'رسوم المعاينة',
      ...(fee.free ? { value: 'معاينة مجانية' } : !fee.recorded ? { value: 'لم تُسجل' } : money(fee.amount, fee.confirmed ? 'استلمها المحاسب' : 'بانتظار تأكيد المحاسب')),
    },
    !!meeting?.meeting_at && c.key === 'meeting' && { icon: 'tabler-calendar-event', label: 'موعد الاجتماع', value: stamp(meeting.meeting_at) },
    !!meeting?.attendee_name && c.key === 'meeting' && { icon: 'tabler-user', label: 'هيقعد مع العميل', value: meeting.attendee_name },
    !!meeting?.notes && c.key === 'meeting' && { icon: 'tabler-note', label: 'ملاحظات الميعاد', value: meeting.notes },
    !!meeting?.outcome && c.key === 'meeting' && { icon: 'tabler-clipboard-text', label: 'ملاحظات بعد الاجتماع', value: meeting.outcome },
    !!meeting?.cost_type && ['meeting', 'materials', 'boq_pricing', 'offer'].includes(c.key) && { icon: 'tabler-calculator', label: 'طريقة التسعير', value: costTypes[meeting.cost_type] },
    !!price && c.key === 'price3d' && (open || price.recorded) && {
      icon: 'tabler-cash',
      label: 'سعر 3D',
      ...(price.recorded ? money(price.amount, price.paid ? 'مدفوع' : 'لم يُدفع بعد') : { value: 'لم يُسجل' }),
    },
  ]

  return list.filter((f): f is Fact => !!f)
})

const showAllHistory = ref(false)
const shownHistory = computed(() => showAllHistory.value ? props.history ?? [] : (props.history ?? []).slice(0, 4))

const busy = ref(false)
const entryOpen = ref(false)
const entry = ref<string | null>(null)
const entryCostType = ref<string | null>(null)
const error = ref('')
// التنبيه أعلى البطاقة وقد يكون الزر المضغوط أسفلها
const errorAlert = ref()
watch(error, value => value && nextTick(() => errorAlert.value?.$el?.scrollIntoView({ behavior: 'smooth', block: 'center' })))
// طلب واحد يرجع هل نجح، حتى نسلسل «حفظ ثم إنهاء» على المسارات الحالية
const send = (url: string, data: Record<string, unknown> = {}, method: 'post' | 'put' | 'delete' = 'post', fail = (m: string) => { error.value = m }) => new Promise<boolean>((resolve) => {
  let ok = false
  busy.value = true
  router.visit(url, {
    method,
    data: data as any,
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => { ok = true },
    onError: e => fail(Object.values(e)[0] as string),
    onFinish: () => { busy.value = false; resolve(ok) },
  })
})
const workflow = (name: string, data: Record<string, unknown> = {}) => send(`/leads/${props.clientId}/workflow/${name}`, data)
const post = (name: string, data: Record<string, unknown> = {}, done?: () => void, method: 'post' | 'put' | 'delete' = 'post') => {
  error.value = ''
  send(`/leads/${props.clientId}/workflow/${name}`, data, method).then(ok => ok && done?.())
}
// يتوقف عند أول خطوة تفشل، ورسالتها تظهر على الكارت
const chain = async (...steps: Array<(() => Promise<boolean>) | false>) => {
  error.value = ''
  for (const step of steps) {
    if (step && !await step())
      return
  }
}

// الفورم يُفتح فوق نفس الصفحة، والحفظ يحافظ على حالتها فيرجع المستخدم لرحلة العميل
const completeData = () => {
  error.value = ''
  router.reload({ data: { edit: 1 }, only: ['edit_form'] })
}

const { hasAnyPermission } = usePermission()
const canViewBoq = computed(() => hasAnyPermission(['clients.boq.view', 'clients.boq.edit']))
const canViewGuide = computed(() => canViewBoq.value && hasAnyPermission(['clients.boq.guide']))
// المراحل المضافة لا صلاحيات لها فلا تُقيَّد
const stageCan = (key: string, action: string) => !props.stagePermissions?.[key] || props.stagePermissions[key].includes(action)
const canOpenTechnicalOffice = computed(() => hasAnyPermission(['workflow.materials.manage', 'workflow.materials.view']))

const reassignOpen = ref(false)
const sendOpen = ref(false)
const sendDocLabel = computed(() => props.offerReady?.boq ? 'العقد' : 'عرض السعر')
const sendWhatsappHref = computed(() => {
  const href = whatsappHref(props.clientPhone)

  return href ? `${href}?text=${encodeURIComponent(`السلام عليكم، مرفق لحضرتك ${sendDocLabel.value}.`)}` : null
})
function sendOffer(channel: 'email' | 'whatsapp') {
  sendOpen.value = false
  chain(() => workflow('offer-sent', { channel }), finish())
}
const endOpen = ref(false)
const endReason = ref('')
function askEnd() {
  endReason.value = ''
  error.value = ''
  endOpen.value = true
}
const endJourney = () => post('end', { stage: openRow.value?.key, reason: endReason.value.trim() || null }, () => { endOpen.value = false; picked.value = null })
const rewindOpen = ref(false)
const rewindTarget = ref<{ key: string; label: string; a?: unknown; status?: string } | null>(null)
const askRewind = (stage: { key: string; label: string } | null) => {
  rewindTarget.value = stage
  error.value = ''
  rewindOpen.value = true
}
// أول عنصر مسؤول المرحلة والباقي مساعدين
const newUsers = ref<number[]>([])
const newUserNames = computed(() => newUsers.value.map(id => props.users.find(u => u.id === id)?.name ?? `موظف #${id}`).join('، '))
const openReassign = () => {
  newUsers.value = props.assignCandidates ? [] : assigneeIds(props.assigneeId ?? null, props.helperIds ?? [])
  error.value = ''
  reassignOpen.value = true
}

const offerMissing = computed(() => !props.offerReady?.quote)

// ملفات المرحلة: المعاينة فيديو/كروكي، 2D نوعه '2d' (كما يشترط الخادم)، والباقي باسم المرحلة؛ الخادم يحجب الملفات المالية
const visitTypes = ['فيديو', 'رسم كروكي']
const stageTypes = (stage: string) => stage === 'visit' ? visitTypes : stage === 'design2d' ? ['2d'] : [props.steps.find(s => s.key === stage)?.file_type ?? '-']
// المرحلة وما اندمج فيها: ملفاتها وملاحظاتها تظهر معاً
const mergedInto = (stage: string) => [stage, ...props.steps.find(s => s.key === stage)?.merged_keys ?? []]
const filesOf = (stage: string) => {
  const types = [...props.steps.find(s => s.key === stage)?.file_types ?? [], ...mergedInto(stage).flatMap(stageTypes), ...(mergedInto(stage).includes('visit') ? ['بطاقة معاينة'] : [])]

  return (props.documents ?? []).filter(d => types.includes(d.file_type ?? ''))
}
const filesFor = ref<string | null>(null)
const canUpload = computed(() => !!props.steps.find(s => s.key === filesFor.value)?.can_upload)
const stageFiles = computed(() => filesFor.value ? filesOf(filesFor.value) : [])
const visitType = ref(visitTypes[0])
const upload = useForm({ file: null as File | null, file_type: '' })

const fileAccept = (stage: string) => stage === 'visit' ? 'image/*,video/*,.pdf' : '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.zip,.rar,.dwg,.dxf,.skp,.max,.3ds,.obj,.stl,.fbx,.glb'
function uploadFile(event: Event, stage = filesFor.value) {
  const input = event.target as HTMLInputElement
  if (!input.files?.[0] || !stage)
    return
  upload.clearErrors()
  upload.file = input.files[0]
  upload.file_type = stage === 'visit' ? visitType.value : stageTypes(stage)[0]
  upload.post(`/leads/${props.clientId}/documents`, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => { error.value = '' },
    onFinish: () => { input.value = '' },
  })
}
function removeDoc(doc: Doc) {
  if (confirm(`حذف الملف «${doc.name}»؟`))
    upload.delete(`/leads/${props.clientId}/documents/${doc.id}`, { preserveScroll: true, preserveState: true })
}

// رد العميل على آخر نسخة تصميم (2D أو 3D)؛ can_review من الخادم
const isImage = (d: Doc) => !!d.mime_type?.startsWith('image/')
const docIcon = (d: Doc) => d.mime_type?.startsWith('video/') ? 'tabler-video' : d.mime_type === 'application/pdf' ? 'tabler-file-type-pdf' : 'tabler-file'
const reviewDoc = computed(() => ['design2d', 'design3d'].includes(filesFor.value ?? '') ? stageFiles.value.find(d => d.can_review) ?? null : null)
const revisionOpen = ref(false)
const revisionNote = ref('')
const reviewError = ref('')
const review = (id: number | undefined, status: 'approved' | 'revision', fail?: (m: string) => void) =>
  send(`/leads/${props.clientId}/documents/${id}/review`, { status, note: revisionNote.value }, 'post', fail)
function sendReview(status: 'approved' | 'revision') {
  reviewError.value = ''
  review(reviewDoc.value?.id, status, (m) => { reviewError.value = m }).then((ok) => {
    if (ok) {
      revisionOpen.value = false
      revisionNote.value = ''
      error.value = ''
    }
  })
}

// ملاحظات المرحلة: الأحدث أولاً
const notesFor = ref<string | null>(null)
const newNote = ref('')
const notesOf = (stage: string) => {
  const keys = mergedInto(stage)

  return (props.stageNotes ?? []).filter(n => keys.includes(n.stage))
}
const openNotes = (stage: string) => { notesFor.value = stage; newNote.value = ''; error.value = '' }
const saveNote = () => post('note', { stage: notesFor.value, note: newNote.value }, () => { newNote.value = '' })

const waiveFee = () => {
  if (confirm('تسجيل المعاينة مجانية؟ سيُلغى أي مبلغ مسجل لم يؤكده المحاسب.'))
    post('visit-free')
}
// الوقت يأتي بأرقام عربية بجوار تاريخ بأرقام لاتينية؛ نوحّدها داخل الكارت
const stamp = (value: string | null | undefined) => value ? formatDateTimeSmart(value).replace(/[٠-٩]/g, d => String(d.charCodeAt(0) & 15)) : '—'
const money = (amount: number | null, state: string) => amount === null ? { value: state } : { value: `${amount} ج.م`, hint: state }

const costTypes: Record<string, string> = { cost_plus: 'Cost Plus', boq: 'BOQ' }
const visitInput = ref('')
const locationInput = ref('')
// يفتح جوجل مابس؛ بعد اختيار المكان ونسخ رابط المشاركة، يُلصق الرابط تلقائياً عند الرجوع للصفحة
function pickOnMaps() {
  window.open('https://www.google.com/maps', '_blank', 'noopener')
  const onBack = async () => {
    window.removeEventListener('focus', onBack)
    try {
      const t = (await navigator.clipboard.readText()).trim()
      if (/^https?:\/\/(www\.)?(google\.[a-z.]+\/maps|maps\.app\.goo\.gl|goo\.gl\/maps)/i.test(t)) locationInput.value = t
    } catch { /* clipboard denied: user pastes manually */ }
  }
  window.addEventListener('focus', onBack)
}
const locationOpen = ref(false)
const openLocation = () => { locationInput.value = props.visitLocation ?? ''; error.value = ''; locationOpen.value = true }
const saveLocation = () => post('visit-location', { visit_location: locationInput.value }, () => { locationOpen.value = false })
// رابط الخريطة كما هو، وأي نص آخر يُبحث عنه؛ لا يُفتح إلا http/https
const locationHref = computed(() => {
  const v = props.visitLocation?.trim() ?? ''

  return /^https?:\/\//i.test(v) ? v : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(v)}`
})
const reassign = () => post('reassign', { user_id: newUsers.value[0], helper_ids: newUsers.value.slice(1) }, () => { reassignOpen.value = false })
const rewind = () => post('rewind', { stage: rewindTarget.value?.key }, () => { rewindOpen.value = false; picked.value = null })

// ---- كارت المرحلة المفتوحة: الحقول فيه وزر واحد يحفظ ثم ينقل العميل
const feeAmount = ref<number | string>('')
const priceAmount = ref<number | string>('')
const priceNote = ref('')
const priceMethod = ref<string | null>('cash')
const priceBank = ref<number | null>(null)
const meetingForm = ref({ meeting_at: '', meeting_mode: null as string | null, attendee_id: null as number | null, cost_type: null as string | null, notes: '', outcome: '' })
watch([() => props.clientId, () => openRow.value?.key], () => {
  error.value = ''
  visitInput.value = toPickerDateTime(props.visitAt)
  locationInput.value = props.visitLocation ?? ''
  feeAmount.value = props.visitFee?.amount ?? ''
  priceAmount.value = props.price3d?.amount ?? ''
  priceMethod.value = 'cash'
  priceBank.value = null
  priceNote.value = ''
  revisionNote.value = ''
  revisionOpen.value = false
  meetingForm.value = {
    meeting_at: toPickerDateTime(props.meeting?.meeting_at),
    meeting_mode: props.meeting?.meeting_mode ?? null,
    attendee_id: props.meeting?.attendee_id ?? props.meeting?.attendees?.find(a => a.owner)?.id ?? null,
    cost_type: props.meeting?.cost_type ?? null,
    notes: props.meeting?.notes ?? '',
    outcome: props.meeting?.outcome ?? '',
  }
}, { immediate: true })

// يطابق الخادم: الأدمن أو مسؤول المرحلة، والمقايسة تحتاج صلاحيتها أيضاً
const canComplete = computed(() => props.canWorkflow)
const designDoc = computed(() => {
  const key = openRow.value?.key
  if (key !== 'design2d' && key !== 'design3d')
    return null

  return filesOf(key).filter(d => d.file_type === stageTypes(key)[0]).sort((a, b) => (b.version ?? 0) - (a.version ?? 0))[0] ?? null
})

// حقول المرحلة تُحفظ قبل أي نقل
const fieldsRef = ref<InstanceType<typeof StageFields>>()
const saveFields = async () => await fieldsRef.value?.save() ?? true
const submitFields = (data: Record<string, unknown>) => {
  error.value = ''

  return workflow('fields', { stage: openRow.value?.key, ...data })
}
const off = (condition: string) => !!openRow.value?.off?.includes(condition)

// المستلم التالي يحدده الخادم: مدير القسم أو التعيين التلقائي
const finish = (extra: Record<string, unknown> = {}) => {
  const stage = openRow.value?.key

  return async () => await saveFields() && workflow('complete', { stage, ...extra })
}

// moves: ينقل المرحلة فيُعرض الإسناد أولاً؛ ask: سؤال التأكيد
interface Action { label: string; run: () => void; disabled?: boolean; moves?: boolean; ask?: string }
const actions = computed<{ main?: Action; save?: Action }>(() => {
  const stage = openRow.value
  const can = canComplete.value
  if (!stage)
    return {}
  const move = (label: string, run = () => { chain(finish()) }, disabled = false): Action | undefined => can ? { label, run, disabled, moves: true } : undefined

  switch (stage.key) {
    case 'data': {
      if (props.needsData)
        return can ? { main: { label: 'استكمال البيانات الناقصة', run: completeData } } : {}

      return { main: props.needsQualify ? move('أهّل وانتقل', () => { chain(() => send(`/leads/${props.clientId}/qualify`), finish()) }) : move('انتقل') }
    }
    case 'booking': {
      if (can)
        return { main: move('حفظ وانتقل', () => { chain(finish({ visit_at: visitInput.value, visit_location: locationInput.value })) }, !visitInput.value) }

      return props.canSetLocation ? { save: { label: 'حفظ فقط', disabled: !locationInput.value.trim(), run: () => { chain(() => workflow('visit-location', { visit_location: locationInput.value })) } } } : {}
    }
    case 'visit': {
      const fee = props.visitFee
      const changed = !!fee?.can_record && Number(feeAmount.value) > 0 && (!fee.recorded || Number(feeAmount.value) !== fee.amount)
      const record = changed && (() => workflow('visit-fee', { amount: feeAmount.value }))
      const settled = off('visit_fee') || (!!fee && (fee.recorded || fee.free))

      return {
        main: move(changed || !settled ? 'تسجيل وانتقل' : 'انتقل', () => { chain(record, finish()) }, !changed && !settled),
        save: fee?.can_record ? { label: 'حفظ فقط', disabled: !changed, run: () => { chain(record) } } : undefined,
      }
    }
    case 'design2d':
    case 'design3d': {
      const doc = designDoc.value
      const approved = doc?.review_status === 'approved'
      const approve = !approved && (() => review(doc?.id, 'approved'))
      if (off(stage.key === 'design2d' ? 'approval_2d' : 'approval_3d'))
        return { main: move('انتقل'), save: !approved && doc?.can_review ? { label: 'العميل وافق', run: () => { chain(approve) } } : undefined }

      return {
        main: move(approved ? 'انتقل' : 'العميل وافق وانتقل', () => { chain(approve, finish()) }, !approved && !doc?.can_review),
        save: !can && !approved && doc?.can_review ? { label: 'العميل وافق', run: () => { chain(approve) } } : undefined,
      }
    }
    case 'meeting': {
      const record = !!props.meeting?.can_record && (() => workflow('meeting', meetingForm.value))

      if (off('meeting'))
        return { main: move('حفظ وانتقل', () => { chain(record, finish()) }), save: record ? { label: 'حفظ فقط', run: () => { chain(record) } } : undefined }

      // الشق الأول: تحديد الميعاد حتى يُؤكَّد أن الاجتماع تم
      if (!props.meeting?.held_at) {
        if (!record)
          return {}
        const form = meetingForm.value
        const incomplete = !form.meeting_at || !form.meeting_mode || !form.attendee_id

        return {
          main: { label: 'تم الاجتماع', disabled: incomplete, run: () => { chain(() => workflow('meeting', { ...meetingForm.value, held: true })) } },
          save: { label: 'حفظ الميعاد', disabled: !form.meeting_at, run: () => { chain(record) } },
        }
      }

      // الشق الثاني: الملاحظات وطريقة التسعير ثم النقل
      return {
        main: move('حفظ وانتقل', () => { chain(record, finish()) }, !meetingForm.value.cost_type),
        save: record ? { label: 'حفظ فقط', run: () => { chain(record) } } : undefined,
      }
    }
    case 'price3d': {
      const price = props.price3d
      if (price?.paid || (off('payment_3d') && !price?.can_record))
        return { main: move('انتقل') }
      if (!price?.can_record)
        return {}
      const amount = Number(priceAmount.value)
      const changed = amount > 0 && (!price.recorded || amount !== price.amount)
      const note = !!priceNote.value.trim() && (async () => {
        const ok = await workflow('note', { stage: stage.key, note: priceNote.value })
        if (ok)
          priceNote.value = ''

        return ok
      })
      const record = changed && (() => workflow('price3d', { amount }))

      return {
        main: {
          label: can ? 'استلمت وانتقل' : 'استلمت المبلغ',
          disabled: !(amount > 0),
          // تأكيد واحد: ينشئ دفعة حقيقية في المالية
          moves: can,
          ask: `استلمت ${amount} ج.م من العميل مقابل عرض سعر 3D؟`,
          run: () => {
            chain(note, record, () => workflow('price3d-paid', { amount, payment_method: priceMethod.value, bank_account_id: priceBank.value }), can && finish())
          },
        },
        // الدفع ليس شرطاً: الزر الأساسي ينقل، والمبلغ يُسجل بـ«حفظ فقط»
        ...(off('payment_3d') ? { main: move('انتقل') } : {}),
        save: { label: 'حفظ فقط', disabled: !changed && !note, run: () => { chain(note, record) } },
      }
    }
    case 'materials':
      return { main: move('انتهيت وانتقل') }
    case 'offer': {
      // عميل متعاقد: لا يلزم عرض سعر ولا إرسال
      if (stage.a?.sent || props.offerReady?.contracted || off('offer_sent'))
        return { main: move('إنهاء وانتقل') }

      return {
        main: move('إرسال للعميل وإنهاء', () => { chain(saveFields, async () => (sendOpen.value = true)) }, offerMissing.value),
      }
    }
    default:
      return { main: move('إنهاء وانتقل') }
  }
})
const handoverOpen = ref(false)
const runMain = () => {
  const main = actions.value.main
  if (main?.moves && props.nextStage)
    handoverOpen.value = true
  else if (main && (!main.ask || confirm(main.ask)))
    main.run()
}
const accountsStage = computed(() => props.steps.find(s => s.key === current.value?.key)?.department === 'accounts')
const showAction = computed(() => {
  const key = openRow.value?.key
  if (!key || current.value?.key !== key)
    return false

  return canComplete.value || !!actions.value.main || !!actions.value.save
    || (key === 'materials' && props.canWorkflow)
    || (!!openRow.value?.can_fill && !!openRow.value.fields?.length)
    || (['visit', 'design2d', 'design3d', 'shop_drawing'].includes(key) && (!!openRow.value?.can_upload || !!designDoc.value?.can_review))
})

// سجل الرحلة من صفوف المراحل (بلا مبالغ)، الأحدث أولاً
const journeyLog = computed(() => [...props.assignments].reverse().map(a => ({ ...a, label: props.steps.find(s => s.key === a.stage)?.label ?? a.stage })))

// إدارة المراحل: الخادم يحدد المسموح في stageAdmin.can (التعديل يشمل الترتيب)
const can = computed(() => props.stageAdmin?.can ?? {})
const stageActions = [
  { mode: 'add', title: 'إضافة مرحلة لهذا العميل', icon: 'tabler-plus' },
  { mode: 'edit', title: 'تعديل المرحلة', icon: 'tabler-pencil' },
  { mode: 'order', title: 'ترتيب المراحل لهذا العميل', icon: 'tabler-arrows-sort' },
  { mode: 'merge', title: 'دمج مرحلة عند هذا العميل', icon: 'tabler-arrows-join' },
  { mode: 'delete', title: 'حذف مرحلة من هذا العميل', icon: 'tabler-trash' },
] as const
type StageMode = typeof stageActions[number]['mode']
const menuActions = computed(() => stageActions.filter(a => ({
  add: false,
  edit: can.value.edit,
  order: can.value.edit,
  merge: can.value.delete && can.value.merge,
  delete: can.value.delete,
})[a.mode]))
const stageDialog = ref<StageMode | null>(null)
const removing = computed(() => stageDialog.value === 'delete' || stageDialog.value === 'merge')
const stageTitle = computed(() => stageActions.find(a => a.mode === stageDialog.value)?.title ?? '')
const stageForm = ref({ key: '', name: '', role: null as string | null, department: null as string | null, icon: '', merge_into: null as string | null })
const order = ref<string[]>([])
// أيقونات تناسب اسم المرحلة؛ بلا تطابق (أو بطلب المستخدم) تظهر القائمة كلها
const showAllIcons = ref(false)
const iconPicked = ref(false)
const suggestedIcons = computed(() => suggestStageIcons(stageForm.value.name))
const shownIcons = computed(() => showAllIcons.value || !suggestedIcons.value.length
  ? iconChoices
  : [...new Set([...suggestedIcons.value, stageForm.value.icon])])
const pickIcon = (icon: string) => {
  stageForm.value.icon = icon
  iconPicked.value = true
}
// في الإضافة تُختار الأنسب تلقائياً ما دام المستخدم لم يختر بنفسه
watch(suggestedIcons, ([best]) => {
  if (stageDialog.value === 'add' && !iconPicked.value)
    stageForm.value.icon = best ?? 'tabler-flag'
})
const stageName = (key: string) => props.steps.find(s => s.key === key)?.label ?? ''
// مرحلة تخص هذا العميل: يُعدَّل دورها وقسمها من هنا؛ المشتركة من الإعدادات
const isOwn = (key: string) => !!props.steps.find(s => s.key === key)?.own
const newFields = ref<StageFieldRow[]>([])
const stageRoles = computed(() => rolesFor(props.stageAdmin?.roles ?? [], stageForm.value.department, stageForm.value.role))
const setDepartment = (department: string | null) => {
  stageForm.value.department = department
  stageForm.value.role = roleAfterDepartment(props.stageAdmin?.roles ?? [], department, stageForm.value.role)
}
const pickStage = (key: string) => {
  const s = props.steps.find(x => x.key === key)

  stageForm.value = { key, name: s?.label ?? '', role: s?.role ?? null, department: s?.department ?? null, icon: iconOf(key, s?.icon), merge_into: null }
  error.value = ''
}
const openStageDialog = (mode: StageMode) => {
  const selected = current.value?.key ?? 'data'
  showAllIcons.value = false
  iconPicked.value = false
  if (mode === 'add')
    stageForm.value = { key: '', name: '', role: null, department: null, icon: 'tabler-flag', merge_into: null }
  else
    pickStage(mode === 'delete' || mode === 'merge' ? '' : selected) // لا يُحذف شيء دون اختيار صريح
  newFields.value = []
  order.value = props.steps.map(s => s.key)
  error.value = ''
  stageDialog.value = mode
}
const stageChoices = computed(() => props.steps.filter(s => !removing.value || s.key !== 'data').map(s => ({ value: s.key, title: s.label })))
const mergeChoices = computed(() => props.steps.filter(s => s.key !== stageForm.value.key).map(s => ({ value: s.key, title: s.label })))
// البيانات ثابتة في المقدمة
const move = (from: number, to: number) => {
  if (from < 1 || to < 1 || to >= order.value.length || from === to)
    return
  order.value.splice(to, 0, ...order.value.splice(from, 1))
}
const dragFrom = ref(0)
// سحب كارت المرحلة في الشريط يحفظ الترتيب مباشرة
const dragKey = ref('')
const dropStage = (key: string) => {
  order.value = props.steps.map(s => s.key)
  const from = order.value.indexOf(dragKey.value)
  const to = order.value.indexOf(key)

  dragKey.value = ''
  if (from < 1 || to < 1 || from === to || busy.value)
    return
  move(from, to)
  post('stages/order', { keys: order.value }, closeStage)
}
const closeStage = () => { stageDialog.value = null }
const saveStage = () => {
  const { key, name, role, department, icon, merge_into } = stageForm.value
  if (stageDialog.value === 'add')
    post('stages', { name, role, department, icon, fields: toFields(newFields.value) }, closeStage)
  else if (stageDialog.value === 'edit')
    post(`stages/${key}`, isOwn(key) ? { name, role, department, icon } : { name, icon }, closeStage, 'put')
  else if (removing.value)
    post(`stages/${key}`, merge_into ? { merge_into } : {}, closeStage, 'delete')
  else
    post('stages/order', { keys: order.value }, closeStage)
}
const restoreStage = (key: string) => post('stages', { key }, closeStage)

// الشريط قد يفيض: نمرره أفقياً فقط حتى تظهر المرحلة الحالية دون تحريك الصفحة
const strip = ref<HTMLElement>()
const revealOpen = () => nextTick(() => {
  const card = strip.value?.querySelector('[aria-current="step"]')
  if (!card)
    return
  const a = card.getBoundingClientRect()
  const b = strip.value!.getBoundingClientRect()

  strip.value!.scrollBy({ left: a.left + a.width / 2 - b.left - b.width / 2 })
})
onMounted(revealOpen)

// زر الرجوع يعيد الصفحة بحالتها القديمة (قبل إنشاء العقد/العرض)، فنحدّثها إن كان الإرسال مقفولاً
onMounted(() => {
  if (props.offerReady && !props.offerReady.quote)
    router.reload({ only: ['workflow'] })
})
watch(() => openRow.value?.key, revealOpen)
</script>

<template>
  <div class="journey d-flex flex-column gap-4">
    <VCard variant="outlined" class="panel">
      <VCardText>
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
          <div>
            <h3 class="text-h6 text-primary font-weight-bold">
              تقدم الرحلة
            </h3>
            <span class="text-body-2 text-medium-emphasis">{{ doneCount }} من {{ counted.length }} مراحل مكتملة</span>
          </div>
          <div class="d-flex align-center gap-3">
            <VBtn v-if="canStartJourney" color="primary" prepend-icon="tabler-player-play" :loading="busy" @click="post('start')">
              ابدأ الرحلة
            </VBtn>
            <VBtn v-if="canSetEntry && (openRow || canStartJourney)" variant="outlined" color="primary" prepend-icon="tabler-route" @click="entry = null; entryCostType = null; error = ''; entryOpen = true">
              العميل معاه إيه؟
            </VBtn>
            <span class="text-h4 font-weight-bold text-primary">{{ percent }}%</span>
          </div>
        </div>
        <VProgressLinear :model-value="percent" color="primary" class="progress" height="10" rounded aria-label="تقدم الرحلة" />
      </VCardText>
    </VCard>

    <div v-if="can.add || menuActions.length" class="toolbar d-flex flex-wrap justify-space-between gap-2">
      <VBtn v-if="can.edit" variant="text" prepend-icon="tabler-forms" @click="router.visit(`/system/settings/stage-fields?stage=${current?.key ?? ''}${isOwn(current?.key ?? '') ? `&client=${clientId}` : ''}`)">
        حقول المرحلة وشروطها
      </VBtn>
      <VMenu v-if="menuActions.length" content-class="journey-overlay">
        <template #activator="{ props: menuProps }">
          <VBtn v-bind="menuProps" variant="outlined" color="primary" prepend-icon="tabler-settings" append-icon="tabler-chevron-down">
            إدارة المراحل
          </VBtn>
        </template>
        <VList>
          <VListItem v-for="a in menuActions" :key="a.mode" :title="a.title" :prepend-icon="a.icon" :base-color="a.mode === 'delete' ? 'error' : undefined" @click="openStageDialog(a.mode)" />
        </VList>
      </VMenu>
      <VBtn v-if="can.add" color="primary" prepend-icon="tabler-plus" class="ms-auto" @click="openStageDialog('add')">
        إضافة مرحلة لهذا العميل
      </VBtn>
    </div>

    <!-- أوراق الحسابات: في مراحل الحسابات فقط، وكل زر بصلاحيته -->
    <div v-if="accountsStage && (canViewBoq || canViewGuide || offerTabs?.length)" class="d-flex flex-wrap gap-2">
      <VBtn v-if="canViewBoq" variant="tonal" color="primary" prepend-icon="tabler-ruler-measure" @click="router.visit(`/leads/${clientId}/boq`)">
        فتح المقايسة
      </VBtn>
      <VBtn v-if="canViewGuide" :href="`/leads/${clientId}/boq/guide?format=view`" target="_blank" rel="noopener" variant="tonal" color="warning" prepend-icon="tabler-lock">
        دليل الحسابات
      </VBtn>
      <VBtn v-if="contractUrl" variant="tonal" color="primary" prepend-icon="tabler-contract" @click="router.post(contractUrl)">
        عرض العقد
      </VBtn>
      <VBtn v-for="t in contractUrl && meeting?.cost_type === 'boq' ? [] : offerTabs" :key="t.value" variant="tonal" color="primary" :prepend-icon="t.icon" @click="emit('openTab', t.value)">
        {{ t.label }}
      </VBtn>
    </div>

    <ol ref="strip" class="stages" aria-label="مراحل الرحلة">
      <li
        v-for="(r, i) in rows"
        :key="r.key"
        :class="{ 'is-done': r.status === 'done' }"
        :draggable="!!can.edit && r.key !== 'data'"
        @dragstart="dragKey = r.key"
        @dragend="dragKey = ''"
        @dragover="can.edit && dragKey && $event.preventDefault()"
        @drop.prevent="dropStage(r.key)"
      >
        <button
          type="button"
          class="stage"
          :class="[`stage--${r.status}`, { 'stage--selected': current?.key === r.key }]"
          :aria-pressed="current?.key === r.key"
          :aria-current="r.status === 'open' ? 'step' : undefined"
          @click="picked = r.key"
        >
          <VAvatar size="28" class="stage__num" :color="r.status === 'done' ? 'success' : 'surface'">
            <VIcon v-if="r.status === 'done'" icon="tabler-check" size="16" />
            <span v-else class="text-caption font-weight-bold">{{ i + 1 }}</span>
          </VAvatar>
          <VIcon v-if="can.edit && r.key !== 'data'" icon="tabler-grip-vertical" size="16" class="stage__grip" />
          <VIcon :icon="iconOf(r.key, r.icon)" size="22" class="stage__icon" />
          <span class="stage__label text-body-2 font-weight-bold">{{ r.label }}</span>
          <span class="stage__status text-caption" :class="`text-${statusMeta[r.status].color}`">{{ statusMeta[r.status].text }}</span>
        </button>
      </li>
    </ol>

    <VRow>
      <VCol cols="12" lg="8">
        <VCard v-if="current" variant="outlined" class="panel">
          <VCardText class="d-flex flex-column gap-5">
            <div class="d-flex align-center gap-3">
              <VAvatar size="44" rounded="lg" variant="tonal" :color="statusMeta[current.status].color">
                <VIcon :icon="iconOf(current.key, current.icon)" size="24" />
              </VAvatar>
              <div class="panel__title">
                <h3 class="text-h6">
                  {{ current.label }}
                </h3>
                <span class="text-caption text-medium-emphasis">المرحلة {{ rows.indexOf(current) + 1 }} من {{ rows.length }}</span>
              </div>
              <VChip class="ms-auto flex-shrink-0" :color="statusMeta[current.status].color" :prepend-icon="statusMeta[current.status].icon" variant="tonal" size="small">
                {{ current.status === 'open' ? 'المرحلة الحالية' : statusMeta[current.status].text }}
              </VChip>
            </div>

            <VAlert v-if="error && !reassignOpen && !rewindOpen && !endOpen && !stageDialog && !notesFor && !locationOpen" ref="errorAlert" type="error" variant="tonal" density="compact" role="alert">
              {{ error }}
            </VAlert>

            <!-- حقول المرحلة المعرّفة من الإعدادات: يملأها مسؤولها، وتظهر للقراءة بعد إنهائها -->
            <StageFields
              v-if="current.fields?.length && (current.status === 'open' || current.a)"
              :key="`${current.key}-${current.status}`"
              :ref="(el: any) => { if (current?.key === openRow?.key) fieldsRef = el ?? undefined }"
              :fields="current.fields"
              :values="current.a?.values"
              :editable="current.status === 'open' && !!current.can_fill"
              :busy="busy"
              :submit="submitFields"
            />

            <div v-if="showAction && openRow" class="action d-flex flex-column gap-3">
              <template v-if="openRow.key === 'data' && canComplete">
                <p class="text-body-2">
                  {{ needsData ? 'أكمل بيانات العميل الناقصة أولاً.' : needsQualify ? 'البيانات مكتملة، باقي تأهيل العميل.' : 'البيانات مكتملة.' }}
                </p>
              </template>

              <template v-else-if="openRow.key === 'booking' && (canComplete || canSetLocation)">
                <AppDateTimePicker v-if="canComplete" v-model="visitInput" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" aria-label="موعد المعاينة" placeholder="موعد المعاينة *" prepend-inner-icon="tabler-calendar-event" />
                <AppTextField v-model="locationInput" label="لوكيشن المعاينة (رابط خرائط أو عنوان)" :maxlength="2048" prepend-inner-icon="tabler-map-pin" hide-details />
                <VBtn variant="tonal" size="small" prepend-icon="tabler-brand-google-maps" @click="pickOnMaps">اختيار من جوجل مابس</VBtn>
              </template>

              <template v-else-if="openRow.key === 'visit'">
                <AppTextField v-if="visitFee?.can_record" v-model="feeAmount" type="number" min="0.01" step="0.01" label="رسوم المعاينة المحصّلة من العميل (ج.م) *" hide-details />
                <div v-if="visitFee?.can_waive">
                  <VBtn size="small" variant="text" color="primary" :loading="busy" @click="waiveFee">
                    معاينة مجانية
                  </VBtn>
                </div>
              </template>

              <template v-else-if="openRow.key === 'design2d' || openRow.key === 'design3d'">
                <div v-if="designDoc">
                  <a :href="designDoc.download_url" target="_blank" rel="noopener" class="text-body-2">{{ designDoc.name }}</a>
                  <DesignReviewChip v-if="designDoc.version" :version="designDoc.version" :status="designDoc.review_status" :note="designDoc.review_note" />
                </div>
                <p v-else class="text-body-2 text-medium-emphasis">
                  لا يوجد تصميم مرفوع بعد
                </p>
              </template>

              <template v-else-if="openRow.key === 'meeting' && meeting?.can_record">
                <template v-if="!meeting.held_at">
                  <VBtnToggle v-model="meetingForm.meeting_mode" color="primary" variant="outlined" divided aria-label="مكان الاجتماع">
                    <VBtn value="online" prepend-icon="tabler-video">
                      أونلاين
                    </VBtn>
                    <VBtn value="offline" prepend-icon="tabler-map-pin">
                      أوفلاين
                    </VBtn>
                  </VBtnToggle>
                  <AppDateTimePicker v-model="meetingForm.meeting_at" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" aria-label="موعد الاجتماع" placeholder="موعد الاجتماع" prepend-inner-icon="tabler-calendar-event" />
                  <AppSelect v-model="meetingForm.attendee_id" :items="meeting.attendees" item-title="name" item-value="id" label="مين هيقعد مع العميل" hide-details />
                  <AppTextarea v-model="meetingForm.notes" label="ملاحظات (اختياري)" rows="2" auto-grow hide-details />
                </template>
                <template v-else>
                  <AppTextarea v-model="meetingForm.outcome" label="ملاحظات بعد الاجتماع (اختياري)" rows="2" auto-grow hide-details />
                  <AppSelect v-model="meetingForm.cost_type" :items="Object.entries(costTypes).map(([value, title]) => ({ value, title }))" label="طريقة التسعير" clearable hide-details />
                </template>
              </template>

              <template v-else-if="openRow.key === 'price3d' && price3d">
                <template v-if="price3d.can_record">
                  <AppTextField v-model="priceAmount" type="number" min="0.01" step="0.01" label="مبلغ عرض سعر 3D (ج.م) *" hide-details />
                  <PaymentMethodSelect v-model="priceMethod" v-model:bank-account-id="priceBank" />
                  <AppTextarea v-model="priceNote" label="ملاحظات (اختياري)" rows="2" auto-grow :maxlength="2000" hide-details />
                </template>
                <p v-else-if="!price3d.paid" class="text-body-2">
                  بانتظار استلام المبلغ من المحاسب
                </p>
                <div v-if="price3d.quote_id" class="d-flex flex-wrap align-center gap-2">
                  <VBtn :href="`/finance/price-quotes/${price3d.quote_id}/export?format=print`" target="_blank" rel="noopener" variant="tonal" color="primary" prepend-icon="tabler-file-invoice">
                    عرض السعر للعميل
                  </VBtn>
                  <VBtn variant="text" color="primary" @click="router.visit(`/finance/price-quotes/${price3d.quote_id}?return=journey`)">
                    تعديل أو طباعة
                  </VBtn>
                </div>
                <div v-else-if="price3d.can_create_quote">
                  <VBtn variant="tonal" color="primary" prepend-icon="tabler-file-plus" @click="router.visit(`/finance/price-quotes/create?client_id=${clientId}&amount=${Number(priceAmount) || ''}&return=journey`)">
                    تجهيز عرض السعر للعميل
                  </VBtn>
                </div>
              </template>

              <div v-else-if="openRow.key === 'materials' && canOpenTechnicalOffice">
                <VBtn variant="tonal" color="primary" prepend-icon="tabler-package" @click="router.visit(`/technical-office/${clientId}?return=journey`)">
                  إضافة الخامات في المكتب الفني
                </VBtn>
              </div>

              <div v-else-if="openRow.key === 'boq_pricing' && canViewBoq">
                <VBtn variant="tonal" color="primary" prepend-icon="tabler-calculator" @click="router.visit(`/leads/${clientId}/boq`)">
                  تسعير المقايسة
                </VBtn>
              </div>

              <template v-else-if="openRow.key === 'offer' && canWorkflow">
                <div class="d-flex flex-wrap align-center gap-2">
                  <VBtn v-if="contractUrl" variant="tonal" color="primary" prepend-icon="tabler-contract" @click="router.post(contractUrl)">
                    عرض العقد
                  </VBtn>
                  <VBtn v-for="t in contractUrl && meeting?.cost_type === 'boq' ? [] : offerTabs" :key="t.value" variant="tonal" color="primary" :prepend-icon="t.icon" @click="emit('openTab', t.value)">
                    {{ t.label }}
                  </VBtn>
                  <VBtn v-if="whatsappHref(clientPhone)" :href="whatsappHref(clientPhone) ?? undefined" target="_blank" rel="noopener" color="success" variant="text" prepend-icon="tabler-brand-whatsapp">
                    واتساب
                  </VBtn>
                  <VChip v-if="openRow.a?.sent" size="small" color="success" variant="tonal">
                    تم الإرسال
                  </VChip>
                </div>
                <div v-if="offerMissing && !openRow.a?.sent && !offerReady?.contracted" class="text-caption text-medium-emphasis">
                  {{ offerReady?.boq ? 'أنشئ عقد المقايسة أولاً' : 'أضف عرض سعر بإجمالي أكبر من صفر أولاً' }}
                </div>
              </template>

              <div v-if="openRow.can_upload && ['visit', 'design2d', 'design3d', 'shop_drawing'].includes(openRow.key)" class="d-flex flex-wrap align-center gap-2">
                <VBtnToggle v-if="openRow.key === 'visit'" v-model="visitType" mandatory density="compact">
                  <VBtn v-for="type in visitTypes" :key="type" :value="type">
                    {{ type }}
                  </VBtn>
                </VBtnToggle>
                <VBtn tag="label" variant="tonal" prepend-icon="tabler-upload" :loading="upload.processing">
                  <template #loader>
                    <span dir="ltr">{{ upload.progress?.percentage ?? 0 }}%</span>
                  </template>
                  {{ openRow.key === 'visit' ? 'رفع (اختياري)' : 'رفع نسخة تصميم' }}
                  <input type="file" class="d-sr-only" :accept="fileAccept(openRow.key)" @change="uploadFile($event, openRow.key)">
                </VBtn>
                <div v-if="upload.errors.file" class="text-error text-caption" role="alert">
                  {{ upload.errors.file }}
                </div>
              </div>

              <div v-if="actions.main || actions.save || designDoc?.can_review || canEnd" class="d-flex flex-wrap gap-2">
                <VBtn v-if="actions.main" color="primary" size="large" class="flex-grow-1" prepend-icon="tabler-check" :loading="busy" :disabled="actions.main.disabled" @click="runMain">
                  {{ actions.main.label }}
                </VBtn>
                <VBtn v-if="actions.save" variant="outlined" color="primary" size="large" :disabled="actions.save.disabled || busy" @click="actions.save.run">
                  {{ actions.save.label }}
                </VBtn>
                <VBtn v-if="designDoc?.can_review" variant="outlined" color="warning" size="large" :aria-expanded="revisionOpen" @click="revisionOpen = !revisionOpen">
                  طلب تعديل
                </VBtn>
                <VBtn v-if="canEnd" variant="outlined" color="error" size="large" prepend-icon="tabler-player-stop" :disabled="busy" @click="askEnd">
                  إنهاء العميل عند هذه المرحلة
                </VBtn>
              </div>
              <div v-if="actions.main?.moves && nextStage" class="text-body-2 mt-2">
                المرحلة التالية «{{ nextStage.label }}» تُسند إلى: <strong>{{ nextStage.department ?? nextStage.receiver }}</strong>
              </div>

              <template v-if="designDoc?.can_review && revisionOpen">
                <AppTextarea v-model="revisionNote" label="التعديل المطلوب *" rows="2" auto-grow hide-details />
                <div>
                  <VBtn size="small" color="warning" :disabled="!revisionNote.trim()" :loading="busy" @click="chain(() => review(designDoc?.id, 'revision')).then(() => { if (!error) revisionOpen = false })">
                    حفظ طلب التعديل
                  </VBtn>
                </div>
              </template>
            </div>

            <dl class="facts">
              <div v-for="f in facts" :key="f.label" class="fact">
                <VIcon :icon="f.icon" size="20" class="fact__icon" />
                <div class="fact__body">
                  <dt class="text-caption">
                    {{ f.label }}
                  </dt>
                  <dd class="text-body-2 font-weight-bold">
                    {{ f.value }}
                  </dd>
                  <dd v-if="f.hint" class="text-caption text-medium-emphasis">
                    {{ f.hint }}
                  </dd>
                </div>
              </div>
            </dl>

            <div v-if="current.key === 'materials' && current.status === 'done' && canOpenTechnicalOffice && hasAnyPermission(['workflow.materials.edit_approved'])">
              <VBtn variant="tonal" color="primary" prepend-icon="tabler-edit" @click="router.visit(`/technical-office/${clientId}?return=journey`)">
                تعديل الدراسة المعتمدة
              </VBtn>
            </div>

            <!-- تصحيح الرسوم بعد انتهاء المعاينة (قبل تأكيد المحاسب)؛ وهي مفتوحة يتم من الكارت أعلاه -->
            <div v-if="current.key === 'visit' && openRow?.key !== 'visit' && visitFee?.can_record && (visitFee.recorded || visitFee.free)" class="d-flex flex-wrap align-center gap-2">
              <VTextField v-model="feeAmount" type="number" min="0.01" step="0.01" label="رسوم المعاينة (ج.م) *" density="compact" hide-details class="fee-input" />
              <VBtn variant="tonal" color="primary" :loading="busy" :disabled="!(Number(feeAmount) > 0)" @click="post('visit-fee', { amount: feeAmount })">
                {{ visitFee.recorded ? 'تصحيح المبلغ' : 'تسجيل المبلغ' }}
              </VBtn>
              <VBtn v-if="visitFee.can_waive" variant="text" color="primary" :loading="busy" @click="waiveFee">
                معاينة مجانية
              </VBtn>
            </div>

            <div v-if="current.key === 'visit' && (visitLocation || canSetLocation || (current.a && stageCan('visit', 'view')))" class="d-flex flex-wrap gap-2">
              <InspectionCardDialog v-if="current.a && stageCan('visit', 'view')" :key="clientId" :client-id="clientId" />
              <VBtn v-if="visitLocation" :href="locationHref" target="_blank" rel="noopener" variant="tonal" color="primary" prepend-icon="tabler-map-pin">
                لوكيشن المعاينة
              </VBtn>
              <VBtn v-if="canSetLocation" variant="text" color="primary" :prepend-icon="visitLocation ? 'tabler-pencil' : 'tabler-map-pin-plus'" @click="openLocation">
                {{ visitLocation ? 'تعديل اللوكيشن' : 'إضافة لوكيشن' }}
              </VBtn>
            </div>

            <section v-if="current.key === 'meeting' && meeting?.notes" class="box">
              <h4 class="text-subtitle-2">
                ملاحظات الاجتماع
              </h4>
              <p class="box__text text-body-2 mb-0">
                {{ meeting.notes }}
              </p>
            </section>

            <div class="boxes">
              <section class="box">
                <div class="box__head">
                  <VIcon icon="tabler-notes" size="18" />
                  <h4 class="text-subtitle-2">
                    ملاحظات المرحلة ({{ notesOf(current.key).length }})
                  </h4>
                  <VBtn size="small" variant="text" color="primary" class="ms-auto" :prepend-icon="notesOf(current.key).length ? 'tabler-messages' : 'tabler-message-plus'" :aria-label="`${notesOf(current.key).length ? 'عرض وإضافة' : 'إضافة'} ملاحظات مرحلة ${current.label}`" @click="openNotes(current.key)">
                    {{ notesOf(current.key).length ? 'عرض وإضافة' : 'إضافة' }}
                  </VBtn>
                </div>
                <p v-if="!notesOf(current.key).length" class="box__empty text-body-2">
                  لا توجد ملاحظات بعد
                </p>
                <div v-for="n in notesOf(current.key).slice(0, 3)" :key="n.id" class="note">
                  <div class="text-caption text-medium-emphasis">
                    {{ n.user ?? '—' }} · {{ stamp(n.created_at) }}
                  </div>
                  <p class="box__text note__text text-body-2 mb-0">
                    {{ n.note }}
                  </p>
                </div>
              </section>

              <section v-if="current.file_type || filesOf(current.key).length" class="box">
                <div class="box__head">
                  <VIcon icon="tabler-paperclip" size="18" />
                  <h4 class="text-subtitle-2">
                    المرفقات ({{ filesOf(current.key).length }})
                  </h4>
                  <VBtn size="small" variant="text" color="primary" class="ms-auto" prepend-icon="tabler-folder-open" :aria-label="`ملفات مرحلة ${current.label}`" @click="filesFor = current.key">
                    {{ ['design2d', 'design3d'].includes(current.key) && filesOf(current.key).some(d => d.can_review) ? 'الملفات ورد العميل' : 'إدارة الملفات' }}
                  </VBtn>
                </div>
                <p v-if="!filesOf(current.key).length" class="box__empty text-body-2">
                  لا توجد مرفقات بعد
                </p>
                <div v-else class="d-flex flex-wrap gap-2">
                  <a v-for="doc in filesOf(current.key).slice(0, 3)" :key="doc.id" :href="doc.download_url" target="_blank" rel="noopener" class="thumb" :title="doc.name" :aria-label="doc.name">
                    <img v-if="isImage(doc)" :src="doc.download_url" alt="" loading="lazy">
                    <VIcon v-else :icon="docIcon(doc)" size="28" />
                  </a>
                  <button v-if="filesOf(current.key).length > 3" type="button" class="thumb" aria-label="عرض كل الملفات" @click="filesFor = current.key">
                    +{{ filesOf(current.key).length - 3 }}
                  </button>
                </div>
              </section>
            </div>

            <section v-if="attempts.length > 1" class="box">
              <div class="box__head">
                <VIcon icon="tabler-history" size="18" />
                <h4 class="text-subtitle-2">
                  خطوات المرحلة
                </h4>
              </div>
              <div v-for="(a, i) in attempts" :key="i" class="note text-body-2">
                <strong>{{ a.user ?? '—' }}</strong>
                <div class="text-caption text-medium-emphasis">
                  أُسندت {{ stamp(a.assigned_at) }} · {{ a.completed_at ? `${a.returned ? 'اترجّعت' : 'أُنجزت'} ${stamp(a.completed_at)}` : 'جارية' }}
                </div>
              </div>
            </section>

            <div v-if="canReopen" class="section">
              <VAlert type="warning" variant="tonal" border="start" icon="tabler-alert-triangle">
                <div class="d-flex flex-wrap align-center justify-space-between gap-3">
                  <span class="text-body-1 font-weight-medium">{{ current.a ? 'إعادة الفتح ترجّع' : 'الفتح ينقل' }} العميل لهذه المرحلة.</span>
                  <VBtn variant="flat" color="warning" class="flex-grow-1 flex-sm-grow-0" prepend-icon="tabler-rotate-clockwise" @click="askRewind(current)">
                    {{ current.a ? 'إعادة فتح المرحلة' : 'فتح المرحلة' }}
                  </VBtn>
                </div>
              </VAlert>
            </div>

            <div v-if="openRow && current.key === openRow.key && ((canWorkflow && prevStage && stageCan(current.key, 'rewind')) || isAdmin || !!assignCandidates || !!stagePermissions?.[current.key]?.includes('reassign') || (canEnd && !showAction))" class="section d-flex flex-wrap gap-2">
              <VBtn v-if="canWorkflow && prevStage && stageCan(current.key, 'rewind')" variant="outlined" color="primary" class="flex-grow-1 flex-sm-grow-0" prepend-icon="tabler-arrow-back-up" @click="askRewind(prevStage)">
                رجوع للمرحلة السابقة
              </VBtn>
              <VBtn v-if="isAdmin || !!assignCandidates || !!stagePermissions?.[current.key]?.includes('reassign')" variant="outlined" color="primary" class="flex-grow-1 flex-sm-grow-0" prepend-icon="tabler-user-edit" @click="openReassign">
                تغيير المسؤول
              </VBtn>
              <VBtn v-if="canEnd && !showAction" variant="outlined" color="error" class="flex-grow-1 flex-sm-grow-0" prepend-icon="tabler-player-stop" @click="askEnd">
                إنهاء العميل عند هذه المرحلة
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" lg="4" class="d-flex flex-column gap-4">
        <VCard variant="outlined" class="panel">
          <VCardText>
            <h3 class="text-subtitle-1 font-weight-bold mb-3">
              <VIcon icon="tabler-route" size="20" class="me-1" />
              سجل الرحلة
            </h3>
            <p v-if="!journeyLog.length" class="text-body-2 text-medium-emphasis">
              لم تبدأ الرحلة بعد
            </p>
            <VTimeline v-else side="end" align="start" density="compact" truncate-line="both">
              <VTimelineItem v-for="(e, i) in journeyLog" :key="i" :dot-color="e.returned ? 'error' : e.completed_at ? 'success' : 'warning'" size="x-small">
                <div class="text-body-2 font-weight-bold">{{ e.label }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ e.user ?? '—' }} · بدأت {{ e.assigned_at ? stamp(e.assigned_at) : '—' }}
                </div>
                <div v-if="e.completed_at" class="text-caption text-medium-emphasis">
                  {{ e.returned ? 'اترجّعت' : 'أُنجزت' }} {{ stamp(e.completed_at) }}
                </div>
              </VTimelineItem>
            </VTimeline>
          </VCardText>
        </VCard>

        <VCard v-if="history" variant="outlined" class="panel">
          <VCardText>
            <h3 class="text-subtitle-1 font-weight-bold mb-3">
              <VIcon icon="tabler-history" size="20" class="me-1" />
              سجل الإجراءات
            </h3>
            <p v-if="!history.length" class="text-body-2 text-medium-emphasis">
              لا توجد إجراءات بعد
            </p>
            <VTimeline v-else side="end" align="start" density="compact" truncate-line="both" :class="{ 'history-all': showAllHistory }">
              <VTimelineItem v-for="h in shownHistory" :key="h.id" dot-color="primary" size="x-small">
                <div class="text-body-2 font-weight-bold">{{ h.title }}</div>
                <div v-if="h.description" class="text-body-2">{{ h.description }}</div>
                <div class="text-caption text-medium-emphasis">{{ h.meta }}</div>
              </VTimelineItem>
            </VTimeline>
            <VBtn v-if="history.length > 4" variant="text" block :append-icon="showAllHistory ? 'tabler-chevron-up' : 'tabler-chevron-down'" :aria-expanded="showAllHistory" @click="showAllHistory = !showAllHistory">
              {{ showAllHistory ? 'عرض أقل' : 'عرض الكل' }}
            </VBtn>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VDialog :model-value="!!stageDialog" content-class="journey-overlay" :max-width="stageDialog === 'add' ? 640 : 480" scrollable @update:model-value="closeStage">
      <VCard :title="stageTitle">
        <VCardText class="d-flex flex-column gap-3">
          <template v-if="stageDialog === 'order'">
            <p class="text-body-2 text-medium-emphasis">
              الترتيب يخص هذا العميل فقط. البيانات تبقى الأولى، والمراحل التي وصل لها لا تتحرك.
            </p>
            <ol class="order">
              <li
                v-for="(key, i) in order"
                :key="key"
                :draggable="i > 0"
                class="d-flex align-center gap-2 border rounded pa-1 ps-2"
                @dragstart="dragFrom = i"
                @dragover.prevent
                @drop.prevent="move(dragFrom, i)"
              >
                <VIcon :icon="i > 0 ? 'tabler-grip-vertical' : 'tabler-lock'" size="18" />
                <span class="flex-grow-1">{{ i + 1 }}. {{ stageName(key) }}</span>
                <VBtn icon="tabler-arrow-up" size="x-small" variant="text" :disabled="i < 2" :aria-label="`تقديم ${stageName(key)}`" @click="move(i, i - 1)" />
                <VBtn icon="tabler-arrow-down" size="x-small" variant="text" :disabled="i === 0 || i === order.length - 1" :aria-label="`تأخير ${stageName(key)}`" @click="move(i, i + 1)" />
              </li>
            </ol>
          </template>
          <template v-else>
            <AppSelect v-if="stageDialog !== 'add'" :model-value="stageForm.key || null" :items="stageChoices" :label="removing ? 'المرحلة *' : 'المرحلة'" @update:model-value="pickStage" />
            <template v-if="!removing">
              <AppTextField v-model="stageForm.name" label="اسم المرحلة *" :maxlength="60" />
              <VAlert type="info" variant="tonal" density="compact" class="flex-shrink-0">
                {{ stageDialog === 'add' ? 'المرحلة الجديدة تخص هذا العميل فقط، ولا تظهر عند أي عميل آخر.' : 'التعديل يخص هذا العميل فقط.' }}
              </VAlert>
              <template v-if="stageDialog === 'add' || isOwn(stageForm.key)">
                <AppSelect :model-value="stageForm.department" :items="[...stageAdmin?.departments ?? [], { value: null, title: 'بدون قسم' }]" label="القسم المسؤول" hint="مع القسم تصل المرحلة لمديره، وهو يوزعها على أصحاب الدور" persistent-hint @update:model-value="setDepartment" />
                <AppSelect v-model="stageForm.role" :items="stageRoles" label="الدور المسؤول *" />
              </template>
              <div>
                <div class="text-body-2 mb-2">
                  أيقونة المرحلة
                </div>
                <div class="d-flex flex-wrap gap-1" role="group" aria-label="أيقونة المرحلة">
                  <VBtn
                    v-for="ic in shownIcons"
                    :key="ic"
                    :icon="ic"
                    size="small"
                    :variant="stageForm.icon === ic ? 'flat' : 'text'"
                    :color="stageForm.icon === ic ? 'primary' : undefined"
                    :aria-label="ic.replace('tabler-', '')"
                    :aria-pressed="stageForm.icon === ic"
                    @click="pickIcon(ic)"
                  />
                </div>
                <VBtn v-if="suggestedIcons.length" variant="text" size="small" class="mt-1" @click="showAllIcons = !showAllIcons">
                  {{ showAllIcons ? 'المناسبة للمرحلة فقط' : 'كل الأيقونات' }}
                </VBtn>
              </div>
              <StageFieldRows v-if="stageDialog === 'add'" v-model="newFields" :types="stageAdmin?.types ?? []" :states="stageAdmin?.states ?? []" />
            </template>
            <template v-else>
              <p class="text-body-2">
                حذف «{{ stageName(stageForm.key) }}» من رحلة هذا العميل فقط؟ يبقى سجلها السابق.
              </p>
              <AppSelect
                v-if="can.merge"
                v-model="stageForm.merge_into"
                :items="mergeChoices"
                :label="stageDialog === 'merge' ? 'دمج مع مرحلة *' : 'دمج مع مرحلة (اختياري)'"
                :clearable="stageDialog === 'delete'"
                hint="لو العميل واقف فيها ينتقل للمرحلة المختارة، وملاحظاتها وملفاتها تظهر تحتها"
                persistent-hint
              />
            </template>
            <div v-if="stageDialog === 'add' && stageAdmin?.removed.length">
              <div class="text-body-2 mb-2">
                أو استعد مرحلة أساسية محذوفة:
              </div>
              <VChip v-for="s in stageAdmin.removed" :key="s.key" class="me-2 mb-2" prepend-icon="tabler-restore" :disabled="busy" @click="restoreStage(s.key)">
                {{ s.label }}
              </VChip>
            </div>
          </template>
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn :color="removing ? 'error' : 'primary'" variant="elevated" :loading="busy" :disabled="(stageDialog === 'add' && (!stageForm.name.trim() || !stageForm.role)) || (stageDialog === 'edit' && !stageForm.name.trim()) || (stageDialog === 'merge' && !stageForm.merge_into) || (removing && !stageForm.key)" @click="saveStage">
            {{ stageDialog === 'delete' ? 'حذف' : stageDialog === 'merge' ? 'دمج' : 'حفظ' }}
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="closeStage">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog :model-value="!!filesFor" content-class="journey-overlay" max-width="480" @update:model-value="filesFor = null">
      <VCard :title="`ملفات: ${steps.find(x => x.key === filesFor)?.label ?? ''}`">
        <VCardText>
          <p v-if="!stageFiles.length" class="text-body-2 text-medium-emphasis">
            لا توجد ملفات بعد
          </p>
          <VList v-else density="compact" border rounded class="mb-3">
            <VListItem v-for="doc in stageFiles" :key="doc.id" :href="doc.download_url" target="_blank" :title="doc.name" :subtitle="doc.formatted_file_size">
              <DesignReviewChip v-if="doc.version" :version="doc.version" :status="doc.review_status" :note="doc.review_note" />
              <template v-if="canUpload && (filesFor !== 'design3d' || isAdmin)" #append>
                <VBtn icon="tabler-trash" size="small" variant="text" color="error" :aria-label="`حذف ${doc.name}`" @click.stop.prevent="removeDoc(doc)" />
              </template>
            </VListItem>
          </VList>
          <div v-if="reviewDoc" class="mb-3">
            <div class="d-flex flex-wrap align-center gap-2">
              <span class="text-body-2">رد العميل على v{{ reviewDoc.version }}:</span>
              <VBtn size="small" color="success" variant="tonal" :loading="busy" @click="sendReview('approved')">
                العميل وافق
              </VBtn>
              <VBtn size="small" color="warning" variant="tonal" :aria-expanded="revisionOpen" @click="revisionOpen = !revisionOpen">
                طلب تعديل
              </VBtn>
            </div>
            <template v-if="revisionOpen">
              <AppTextarea v-model="revisionNote" label="التعديل المطلوب *" rows="2" auto-grow class="mt-3" />
              <VBtn size="small" color="warning" class="mt-2" :disabled="!revisionNote.trim()" :loading="busy" @click="sendReview('revision')">
                حفظ طلب التعديل
              </VBtn>
            </template>
            <div v-if="reviewError" class="text-error text-caption mt-2" role="alert">
              {{ reviewError }}
            </div>
          </div>
          <template v-if="canUpload">
            <VBtnToggle v-if="filesFor === 'visit'" v-model="visitType" mandatory density="compact" class="mb-2 d-flex">
              <VBtn v-for="type in visitTypes" :key="type" :value="type">{{ type }}</VBtn>
            </VBtnToggle>
            <VBtn tag="label" variant="tonal" prepend-icon="tabler-upload" :loading="upload.processing">
              <template #loader>
                <span dir="ltr">{{ upload.progress?.percentage ?? 0 }}%</span>
              </template>
              رفع ملف
              <input type="file" class="d-sr-only" :accept="fileAccept(filesFor ?? '')" @change="uploadFile($event)">
            </VBtn>
            <div v-if="upload.errors.file" class="text-error text-caption mt-2">
              {{ upload.errors.file }}
            </div>
          </template>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="filesFor = null">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="locationOpen" content-class="journey-overlay" max-width="480">
      <VCard title="لوكيشن المعاينة">
        <VCardText class="d-flex flex-column gap-3">
          <AppTextField v-model="locationInput" label="رابط خرائط أو عنوان *" :maxlength="2048" autofocus @keyup.enter="saveLocation" />
          <VBtn variant="tonal" size="small" prepend-icon="tabler-brand-google-maps" @click="pickOnMaps">اختيار من جوجل مابس</VBtn>
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!locationInput.trim()" @click="saveLocation">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="locationOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog :model-value="!!notesFor" content-class="journey-overlay" max-width="480" @update:model-value="notesFor = null">
      <VCard :title="`ملاحظات: ${steps.find(x => x.key === notesFor)?.label ?? ''}`">
        <VCardText class="d-flex flex-column gap-3">
          <AppTextarea v-if="stageCan(notesFor ?? '', 'note')" v-model="newNote" label="ملاحظة جديدة" rows="2" auto-grow :maxlength="2000" />
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert">
            {{ error }}
          </VAlert>
          <p v-if="!notesOf(notesFor ?? '').length" class="text-body-2 text-medium-emphasis">
            لا توجد ملاحظات بعد
          </p>
          <div v-for="n in notesOf(notesFor ?? '')" :key="n.id" class="border rounded pa-2">
            <div class="text-caption text-medium-emphasis">
              {{ n.user ?? '—' }} · {{ n.created_at ? stamp(n.created_at) : '—' }}
            </div>
            <div class="text-body-2" style="white-space: pre-wrap;">{{ n.note }}</div>
          </div>
        </VCardText>
        <VCardActions>
          <VBtn v-if="stageCan(notesFor ?? '', 'note')" color="primary" variant="elevated" :loading="busy" :disabled="!newNote.trim()" @click="saveNote">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="notesFor = null">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="entryOpen" content-class="journey-overlay" max-width="460">
      <VCard title="العميل معاه إيه؟">
        <VCardText class="d-flex flex-column gap-3">
          <VAlert v-if="error" type="error" variant="tonal">
            {{ error }}
          </VAlert>
          <AppSelect v-model="entry" :items="entryItems" label="معاه *" />
          <AppSelect v-if="entry === '2d3d'" v-model="entryCostType" :items="costTypeItems" label="طريقة التسعير *" />
          <div class="text-caption text-medium-emphasis">
            المراحل اللي هيعدّيها مش هتتسجل منجزة.
          </div>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!entry || (entry === '2d3d' && !entryCostType)" @click="post('entry', { entry, cost_type: entryCostType }, () => entryOpen = false)">
            انقل العميل
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="entryOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <StageHandoverDialog v-model="handoverOpen" :next="nextStage" :note="actions.main?.ask" :loading="busy" @confirm="actions.main?.run()" />

    <VDialog v-model="reassignOpen" content-class="journey-overlay" max-width="460">
      <VCard title="تغيير المسؤول">
        <VCardText>
          <AppAutocomplete
            v-if="assignCandidates"
            :model-value="newUsers[0] ?? null"
            :items="assignCandidates"
            item-title="name"
            item-value="id"
            label="الموظف *"
            placeholder="ابحث بالاسم"
            @update:model-value="(id: number | null) => newUsers = id === null ? [] : [id]"
          />
          <VMenu v-else content-class="journey-overlay" :close-on-content-click="false" location="bottom">
            <template #activator="{ props: menuProps }">
              <AppTextField
                v-bind="menuProps"
                :model-value="newUserNames"
                label="المسؤول الجديد *"
                append-inner-icon="tabler-chevron-down"
                readonly
              />
            </template>
            <template #default="{ isActive }">
              <AssigneePicker
                :users="users"
                :model-value="newUsers"
                @save="(ids) => { isActive.value = false; newUsers = ids }"
              />
            </template>
          </VMenu>
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!newUsers.length" @click="reassign">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="reassignOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="sendOpen" content-class="journey-overlay" max-width="420">
      <VCard :title="`إرسال ${sendDocLabel} للعميل`">
        <VCardText class="d-flex flex-column gap-3">
          <VBtn :href="sendWhatsappHref ?? undefined" target="_blank" rel="noopener" color="success" prepend-icon="tabler-brand-whatsapp" :disabled="!sendWhatsappHref" @click="sendOffer('whatsapp')">
            واتساب على رقم العميل
          </VBtn>
          <VBtn variant="tonal" color="primary" prepend-icon="tabler-mail" :disabled="!clientEmail" @click="sendOffer('email')">
            {{ clientEmail ? 'بريد إلكتروني' : 'لا يوجد بريد إلكتروني للعميل' }}
          </VBtn>
          <p class="text-caption text-medium-emphasis mb-0">
            واتساب يفتح المحادثة ويسجل الإرسال؛ أرفق ملف {{ sendDocLabel }} فيها بنفسك. البريد يرسل الملف تلقائياً. وبعدها تنتهي المرحلة.
          </p>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="sendOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="endOpen" content-class="journey-overlay" max-width="420">
      <VCard title="إنهاء العميل عند هذه المرحلة">
        <VCardText>إنهاء رحلة العميل عند مرحلة «{{ openRow?.label }}»؟ المراحل التي بعدها لن تُنفَّذ.</VCardText>
        <VCardText class="pt-0">
          <AppTextarea v-model="endReason" label="السبب (اختياري)" rows="2" auto-grow maxlength="500" hide-details />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="error" variant="elevated" :loading="busy" @click="endJourney">
            تأكيد الإنهاء
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="endOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="rewindOpen" content-class="journey-overlay" max-width="420">
      <VCard :title="rewindTarget?.a || rewindTarget?.status === 'done' ? 'رجوع إلى مرحلة سابقة' : 'فتح المرحلة'">
        <VCardText>{{ rewindTarget?.a || rewindTarget?.status === 'done' ? 'إرجاع' : 'نقل' }} العميل إلى مرحلة «{{ rewindTarget?.label }}»؟ المراحل التي بعدها تُنفَّذ{{ rewindTarget?.a || rewindTarget?.status === 'done' ? ' من جديد' : '' }} بالترتيب.</VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="warning" variant="elevated" :loading="busy" @click="rewind">
            تأكيد
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="rewindOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style>
/* ألوان الرحلة من ثيم المشروع؛ هنا فقط أسماء مختصرة للدرجات */
.journey,
.journey-overlay {
  --j-fill: rgb(var(--v-theme-primary));
  --j-success-tint: rgba(var(--v-theme-success), 8%);
  --j-border: rgba(var(--v-border-color), var(--v-border-opacity));
  --j-muted: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  --j-page: rgba(var(--v-theme-on-surface), 3%);
}

.journey .v-btn--variant-outlined {
  border-color: var(--j-border);
}
</style>

<style scoped>
.panel {
  border-color: var(--j-border);
  border-radius: 12px;
}

.action {
  padding: 1rem;
  border: 1px solid var(--j-fill);
  border-radius: 12px;
  background: var(--j-page);
}

.toolbar {
  padding: 0.625rem;
  border: 1px solid var(--j-border);
  border-radius: 12px;
  background: var(--j-page);
}

.progress :deep(.v-progress-linear__determinate) {
  background: linear-gradient(to left, var(--j-fill), rgb(var(--v-theme-success))) !important;
}

.v-locale--is-ltr .progress :deep(.v-progress-linear__determinate) {
  background: linear-gradient(to right, var(--j-fill), rgb(var(--v-theme-success))) !important;
}

.stages {
  display: flex;
  gap: 0.75rem;
  overflow-x: auto;
  padding-block: 1.125rem 0.5rem;
  padding-inline: 0.25rem;
  list-style: none;
}

.stages > li {
  position: relative;
  display: flex;
  flex: 1 0 8.25rem;
}

/* خط الوصل بين الكارت والتالي */
.stages > li:not(:last-child)::after {
  position: absolute;
  background: var(--j-border);
  block-size: 2px;
  content: "";
  inline-size: 0.75rem;
  inset-block-start: 50%;
  inset-inline-start: 100%;
}

.stages > li.is-done:not(:last-child)::after {
  background: rgb(var(--v-theme-success));
}

.stage {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  gap: 0.375rem;
  inline-size: 100%;
  padding-block: 1.25rem 0.75rem;
  padding-inline: 1.125rem;
  border: 1px solid var(--j-border);
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
  cursor: pointer;
  text-align: center;
  transition: border-color 0.2s, box-shadow 0.2s;
}

.stage:hover {
  border-color: rgb(var(--v-theme-primary));
}

.stage__icon {
  color: rgb(var(--v-theme-primary));
}

.stage__label {
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.stage__status {
  margin-block-start: auto;
}

.stage--done {
  border-color: rgba(var(--v-theme-success), 0.45);
  background: var(--j-success-tint);
}

.stage--open,
.stage--open:hover {
  border-color: var(--j-fill);
  background: var(--j-fill);
  box-shadow: 0 6px 16px rgba(var(--v-theme-primary), 25%);
}

/* كلاسات الخط تفرض لوناً داكناً على الكارت المتعبّي */
.stage--open .stage__label,
.stage--open .stage__icon,
.stage--open .stage__grip {
  color: rgb(var(--v-theme-on-primary)) !important;
}

.stage--open .stage__status {
  color: #fcd34d !important;
}

.stage__num {
  position: absolute;
  border: 2px solid var(--j-border);
  inset-block-start: -14px;
}

.stage--open .stage__num {
  border-color: var(--j-fill);
  color: rgb(var(--v-theme-primary));
}

.stage--done .stage__num {
  border-color: rgb(var(--v-theme-surface));
}

.stage__grip {
  position: absolute;
  cursor: grab;
  inset-block-start: 50%;
  inset-inline-start: 2px;
  opacity: 0.5;
}

.stage--selected {
  box-shadow: 0 0 0 3px rgba(var(--v-theme-primary), 0.35);
}

.stage:focus-visible {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}

.panel__title {
  min-inline-size: 0;
  overflow-wrap: anywhere;
}

.facts {
  display: flex;
  overflow: hidden;
  flex-wrap: wrap;
  border: 1px solid var(--j-border);
  border-radius: 10px;
  gap: 1px;
}

.fact {
  display: flex;
  flex: 1 1 12rem;
  gap: 0.625rem;
  outline: 1px solid var(--j-border);
  padding-block: 0.75rem;
  padding-inline: 0.875rem;
}

.fact__icon {
  flex-shrink: 0;
  color: var(--j-muted);
  margin-block-start: 0.125rem;
}

.fact__body {
  min-inline-size: 0;
  overflow-wrap: anywhere;
}

.fact dt {
  color: var(--j-muted);
}

.fact dd {
  margin: 0;
}

.fee-input {
  flex: 1 1 12rem;
}

.boxes {
  display: grid;
  gap: 0.75rem;
  grid-template-columns: repeat(auto-fit, minmax(min(17rem, 100%), 1fr));
}

.box {
  display: flex;
  flex-direction: column;
  border: 1px solid var(--j-border);
  border-radius: 10px;
  gap: 0.625rem;
  padding-block: 0.75rem;
  padding-inline: 0.875rem;
}

.box__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
}

.box__empty {
  margin: 0;
  color: var(--j-muted);
  padding-block: 0.5rem;
  text-align: center;
}

.box__text {
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.note + .note {
  border-block-start: 1px solid var(--j-border);
  padding-block-start: 0.625rem;
}

/* المعاينة سطران؛ النص كاملاً في نافذة الملاحظات */
.note__text {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.section {
  border-block-start: 1px solid var(--j-border);
  padding-block-start: 1.25rem;
}

@media (max-width: 599px) {
  .actions__main {
    flex-basis: 100%;
  }
}

.thumb {
  display: flex;
  overflow: hidden;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--j-border);
  border-radius: 8px;
  block-size: 56px;
  inline-size: 72px;
}

.thumb img {
  block-size: 100%;
  inline-size: 100%;
  object-fit: cover;
}

.history-all {
  max-block-size: 480px;
  overflow-y: auto;
}

.order {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  list-style: none;
}
</style>
