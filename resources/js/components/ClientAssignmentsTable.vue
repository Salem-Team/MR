<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref, watch } from 'vue'
import AssigneePicker from '@/components/AssigneePicker.vue'
import DesignReviewChip from '@/components/DesignReviewChip.vue'
import { usePermission } from '@/composables/usePermission'
import { assigneeIds } from '@/utils/assignees'
import { formatDateTime, formatDateTimeSmart, toPickerDateTime } from '@/utils/date'
import { whatsappHref } from '@/utils/phoneLinks'

interface Step { key: string; label: string; can_upload?: boolean }
interface Assignment { stage: string; user: string | null; assigned_at: string | null; completed_at: string | null; sent?: boolean }
interface Doc { id: number; name: string; file_type: string | null; mime_type: string | null; download_url: string; formatted_file_size: string; version?: number | null; review_status?: 'approved' | 'revision' | null; review_note?: string | null; can_review?: boolean }

const props = defineProps<{
  clientId: number
  steps: Step[]
  assignments: Assignment[]
  visibleStages: string[]
  canWorkflow: boolean
  canStartJourney: boolean
  isAdmin: boolean
  users: Array<{ id: number; name: string }>
  assigneeId?: number | null
  helperIds?: number[]
  documents?: Doc[]
  offerReady?: { quote: boolean; contract: boolean } | null
  visitAt?: string | null
  meeting?: { meeting_at?: string | null; cost_type?: string | null; notes?: string | null; can_record: boolean } | null
  visitFee?: { recorded: boolean; confirmed: boolean; free: boolean; amount: number | null; can_record: boolean; can_waive: boolean } | null
  price3d?: { recorded: boolean; paid: boolean; amount: number | null; can_record: boolean } | null
  clientPhone?: string | null
  needsQualify?: boolean
  needsData?: boolean
  offerTabs?: Array<{ value: string; label: string; icon: string }>
}>()

const emit = defineEmits<{ openTab: [tab: string] }>()

const openTab = (tab: string) => {
  confirmOpen.value = false
  emit('openTab', tab)
}

// المراحل المعروضة هي visible_stages فقط؛ آخر صف لكل مرحلة هو الحالي
const rows = computed(() => props.steps.filter(s => props.visibleStages.includes(s.key)).map((s, i, steps) => {
  const a = [...props.assignments].reverse().find(x => x.stage === s.key) ?? null
  // عملاء تجاوزوا مرحلة قبل إضافتها (الاجتماع و3D): لا تُعرض كمرحلة منتظرة ولا يرجع إليها زر «السابقة»
  const skipped = !a && ['design2d', 'meeting', 'price3d', 'design3d'].includes(s.key) && steps.slice(i + 1).some(n => props.assignments.some(x => x.stage === n.key))
  const status = skipped ? 'skipped' : !a ? 'pending' : a.completed_at ? 'done' : 'open'

  return { ...s, a, status }
}))
const openRow = computed(() => rows.value.find(r => r.status === 'open') ?? null)
const prevStage = computed(() => {
  const i = rows.value.findIndex(r => r.status === 'open')

  return i > 0 ? rows.value.slice(0, i).reverse().find(r => r.status !== 'skipped') ?? null : null
})

const statusMeta: Record<string, { text: string; color: string }> = {
  pending: { text: 'لم تبدأ', color: 'secondary' },
  open: { text: 'جارية', color: 'warning' },
  done: { text: 'منتهية', color: 'success' },
  skipped: { text: 'لم تمر بها', color: 'secondary' },
}

// فلتر المرحلة: «الكل» يعرض الصف الحالي لكل مرحلة، واختيار مرحلة يعرض كل خطواتها بالترتيب
const stageFilter = ref('all')
const stepsCount = (stage: string) => props.assignments.filter(a => a.stage === stage).length
const shownRows = computed(() => {
  const r = rows.value.find(x => x.key === stageFilter.value)
  if (!r)
    return rows.value.map(x => ({ ...x, latest: true }))
  const history = props.assignments.filter(a => a.stage === r.key)
  if (!history.length)
    return [{ ...r, latest: true }]

  return history.map((a, i) => ({ ...r, a, status: a.completed_at ? 'done' : 'open', latest: i === history.length - 1 }))
})

const busy = ref(false)
const error = ref('')
// التنبيه أعلى البطاقة وقد يكون الزر المضغوط أسفلها
const errorAlert = ref()
watch(error, value => value && nextTick(() => errorAlert.value?.$el?.scrollIntoView({ behavior: 'smooth', block: 'center' })))
const post = (name: string, data: Record<string, unknown> = {}, done?: () => void) => {
  busy.value = true
  error.value = ''
  router.post(`/leads/${props.clientId}/workflow/${name}`, data, {
    preserveScroll: true,
    onSuccess: done,
    onError: (e) => { error.value = Object.values(e)[0] as string },
    onFinish: () => { busy.value = false },
  })
}

// التأهيل من نفس النافذة: المسار يرجع back() فالمستخدم يفضل على رحلة العميل
const qualify = () => {
  busy.value = true
  router.post(`/leads/${props.clientId}/qualify`, {}, {
    preserveScroll: true,
    onSuccess: () => { error.value = '' },
    onError: (e) => { error.value = Object.values(e)[0] as string },
    onFinish: () => { busy.value = false },
  })
}

// الفورم يُفتح فوق نفس الصفحة، والحفظ يحافظ على حالتها فيرجع المستخدم لرحلة العميل
const completeData = () => {
  confirmOpen.value = false
  error.value = ''
  router.reload({ data: { edit: 1 }, only: ['edit_form'] })
}

const { hasAnyPermission } = usePermission()
const canOpenTechnicalOffice = computed(() => hasAnyPermission(['workflow.materials.manage', 'workflow.materials.view']))

const confirmOpen = ref(false)
const reassignOpen = ref(false)
const rewindOpen = ref(false)
// أول عنصر مسؤول المرحلة والباقي مساعدين
const newUsers = ref<number[]>([])
const newUserNames = computed(() => newUsers.value.map(id => props.users.find(u => u.id === id)?.name ?? `موظف #${id}`).join('، '))
const openReassign = () => {
  newUsers.value = assigneeIds(props.assigneeId ?? null, props.helperIds ?? [])
  error.value = ''
  reassignOpen.value = true
}

const offerSent = () => {
  if (confirm('سيتم إرسال عرض السعر والعقد إلى بريد العميل. متابعة؟'))
    post('offer-sent')
}
const offerMissing = computed(() => !props.offerReady?.quote || !props.offerReady?.contract)

// ملفات المرحلة: المعاينة فيديو/كروكي، 2D نوعه '2d' (كما يشترط الخادم)، والباقي باسم المرحلة؛ الخادم يحجب الملفات المالية
const visitTypes = ['فيديو', 'رسم كروكي']
const stageTypes = (stage: string) => stage === 'visit' ? visitTypes : stage === 'design2d' ? ['2d'] : [props.steps.find(s => s.key === stage)?.label ?? '']
const filesOf = (stage: string) => (props.documents ?? []).filter(d => stageTypes(stage).includes(d.file_type ?? ''))
const filesFor = ref<string | null>(null)
const canUpload = computed(() => !!props.steps.find(s => s.key === filesFor.value)?.can_upload)
const stageFiles = computed(() => filesFor.value ? filesOf(filesFor.value) : [])
const visitType = ref(visitTypes[0])
const upload = useForm({ file: null as File | null, file_type: '' })

function uploadFile(event: Event) {
  const input = event.target as HTMLInputElement
  if (!input.files?.[0] || !filesFor.value)
    return
  upload.file = input.files[0]
  upload.file_type = filesFor.value === 'visit' ? visitType.value : stageTypes(filesFor.value)[0]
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
const reviewDoc = computed(() => ['design2d', 'design3d'].includes(filesFor.value ?? '') ? stageFiles.value.find(d => d.can_review) ?? null : null)
const revisionOpen = ref(false)
const revisionNote = ref('')
const reviewError = ref('')
function sendReview(status: 'approved' | 'revision') {
  busy.value = true
  reviewError.value = ''
  router.post(`/leads/${props.clientId}/documents/${reviewDoc.value?.id}/review`, { status, note: revisionNote.value }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => { revisionOpen.value = false; revisionNote.value = ''; error.value = '' },
    onError: (e) => { reviewError.value = Object.values(e)[0] as string },
    onFinish: () => { busy.value = false },
  })
}

const feeOpen = ref(false)
const feeAmount = ref<number | string>('')
const openFee = () => { feeAmount.value = props.visitFee?.amount ?? ''; error.value = ''; confirmOpen.value = false; feeOpen.value = true }
const saveFee = () => post('visit-fee', { amount: feeAmount.value }, () => { feeOpen.value = false })
const waiveFee = () => {
  if (confirm('تسجيل المعاينة مجانية؟ سيُلغى أي مبلغ مسجل لم يؤكده المحاسب.'))
    post('visit-free')
}
const feeText = computed(() => {
  const f = props.visitFee
  if (!f)
    return ''
  if (f.free)
    return 'معاينة مجانية'
  if (!f.recorded)
    return 'رسوم المعاينة: لم تُسجل'
  const amount = f.amount === null ? '' : ` ${f.amount} ج.م`

  return `رسوم المعاينة${amount}: ${f.confirmed ? 'استلمها المحاسب' : 'بانتظار تأكيد المحاسب'}`
})

const priceOpen = ref(false)
const priceAmount = ref<number | string>('')
const openPrice = () => { priceAmount.value = props.price3d?.amount ?? ''; error.value = ''; confirmOpen.value = false; priceOpen.value = true }
const savePrice = () => post('price3d', { amount: priceAmount.value }, () => { priceOpen.value = false })
const payPrice = () => {
  if (confirm(`استلمت ${props.price3d?.amount} ج.م من العميل مقابل عرض سعر 3D؟`))
    post('price3d-paid', { amount: props.price3d?.amount })
}
const priceText = computed(() => {
  const p = props.price3d
  if (!p?.recorded)
    return 'سعر 3D: لم يُسجل'
  const amount = p.amount === null ? '' : ` ${p.amount} ج.م`

  return `سعر 3D${amount}: ${p.paid ? 'مدفوع' : 'لم يُدفع بعد'}`
})

const costTypes: Record<string, string> = { cost_plus: 'Cost Plus', boq: 'BOQ' }
const meetingOpen = ref(false)
const meetingForm = ref({ meeting_at: '', cost_type: null as string | null, notes: '' })
const openMeeting = () => {
  meetingForm.value = { meeting_at: toPickerDateTime(props.meeting?.meeting_at), cost_type: props.meeting?.cost_type ?? null, notes: props.meeting?.notes ?? '' }
  error.value = ''
  confirmOpen.value = false
  meetingOpen.value = true
}
const saveMeeting = () => post('meeting', meetingForm.value, () => { meetingOpen.value = false })

const visitInput = ref('')
// لقطة للمرحلة وقت الفتح: بعد الحفظ تتغير openRow والنافذة لسه بتقفل
const confirmRow = ref<typeof openRow.value>(null)
const openConfirm = () => { confirmRow.value = openRow.value; error.value = ''; confirmOpen.value = true }
const complete = () => post('complete', { stage: confirmRow.value?.key, ...(confirmRow.value?.key === 'booking' ? { visit_at: visitInput.value } : {}) },() => { confirmOpen.value = false })
const reassign = () => post('reassign', { user_id: newUsers.value[0], helper_ids: newUsers.value.slice(1) }, () => { reassignOpen.value = false })
const rewind = () => post('rewind', { stage: prevStage.value?.key }, () => { rewindOpen.value = false })
</script>

<template>
  <VCard>
    <VCardItem title="رحلة العميل">
      <template #append>
        <div class="d-flex flex-wrap gap-2">
          <VBtn v-if="canStartJourney" color="primary" size="small" prepend-icon="tabler-player-play" :loading="busy" @click="post('start')">
            ابدأ الرحلة
          </VBtn>
          <template v-if="openRow">
            <VBtn v-if="canWorkflow" color="success" size="small" prepend-icon="tabler-check" @click="openConfirm">
              خلصت
            </VBtn>
            <VBtn v-if="isAdmin" variant="tonal" size="small" prepend-icon="tabler-user-edit" @click="openReassign">
              تغيير المسؤول
            </VBtn>
            <VBtn v-if="isAdmin && prevStage" variant="tonal" color="warning" size="small" prepend-icon="tabler-arrow-back-up" @click="rewindOpen = true; error = ''">
              رجوع للمرحلة السابقة
            </VBtn>
          </template>
        </div>
      </template>
    </VCardItem>

    <VCardText>
      <VChipGroup v-model="stageFilter" mandatory column class="mb-3" aria-label="فلترة حسب المرحلة">
        <VChip value="all" size="small" filter color="primary">
          الكل
        </VChip>
        <VChip v-for="r in rows" :key="r.key" :value="r.key" size="small" filter :color="statusMeta[r.status].color" :variant="stageFilter === r.key ? 'elevated' : 'tonal'">
          {{ r.label }}
          <VBadge v-if="stepsCount(r.key)" inline :color="statusMeta[r.status].color" :content="stepsCount(r.key)" />
        </VChip>
      </VChipGroup>

      <VAlert ref="errorAlert" v-if="error && !confirmOpen && !reassignOpen && !rewindOpen && !feeOpen && !meetingOpen && !priceOpen" type="error" variant="tonal" density="compact" class="mb-3" role="alert">
        {{ error }}
      </VAlert>

      <VTable density="comfortable" class="no-sticky-actions-col">
        <thead>
          <tr>
            <th>المرحلة</th>
            <th>المسؤول</th>
            <th>تاريخ الإسناد</th>
            <th>تاريخ الإنجاز</th>
            <th>الحالة</th>
            <th>الملفات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(r, i) in shownRows" :key="`${r.key}-${i}`">
            <td class="font-weight-medium">
              {{ r.label }}
              <div v-if="visitAt && (r.key === 'booking' || r.key === 'visit')" class="text-caption text-primary">
                موعد المعاينة: {{ formatDateTimeSmart(visitAt) }}
              </div>
              <div v-if="meeting?.meeting_at && r.key === 'meeting' && r.latest" class="text-caption text-primary">
                موعد الاجتماع: {{ formatDateTimeSmart(meeting.meeting_at) }}
              </div>
              <div v-if="meeting?.cost_type && ['meeting', 'materials', 'offer'].includes(r.key) && r.latest" class="text-caption text-primary">
                طريقة التسعير: {{ costTypes[meeting.cost_type] }}
              </div>
              <div v-if="meeting?.notes && r.key === 'meeting' && r.latest" class="text-caption text-medium-emphasis">
                {{ meeting.notes }}
              </div>
              <VBtn v-if="meeting?.can_record && r.key === 'meeting' && r.latest" size="x-small" color="primary" variant="tonal" @click="openMeeting">
                بيانات الاجتماع
              </VBtn>
              <template v-if="r.key === 'price3d' && r.latest && price3d && (r.status === 'open' || price3d.recorded)">
                <div class="text-caption text-medium-emphasis">
                  {{ priceText }}
                </div>
                <template v-if="price3d.can_record">
                  <VBtn size="x-small" color="primary" variant="tonal" class="me-2" @click="openPrice">
                    {{ price3d.recorded ? 'تصحيح المبلغ' : 'تسجيل المبلغ' }}
                  </VBtn>
                  <VBtn v-if="price3d.recorded" size="x-small" color="success" variant="tonal" :loading="busy" @click="payPrice">
                    استلمت المبلغ
                  </VBtn>
                </template>
              </template>
              <template v-if="r.key === 'visit' && r.latest && visitFee && (r.status === 'open' || visitFee.recorded || visitFee.free)">
                <div class="text-caption text-medium-emphasis">
                  {{ feeText }}
                </div>
                <template v-if="r.status === 'open'">
                  <VBtn v-if="visitFee.can_record" size="x-small" color="primary" variant="tonal" class="me-2" @click="openFee">
                    {{ visitFee.recorded ? 'تصحيح المبلغ' : 'تسجيل رسوم المعاينة' }}
                  </VBtn>
                  <VBtn v-if="visitFee.can_waive" size="x-small" variant="text" :loading="busy" @click="waiveFee">
                    معاينة مجانية
                  </VBtn>
                </template>
              </template>
            </td>
            <td>{{ r.a?.user ?? '—' }}</td>
            <td>{{ r.a?.assigned_at ? formatDateTime(r.a.assigned_at) : '—' }}</td>
            <td>{{ r.a?.completed_at ? formatDateTime(r.a.completed_at) : '—' }}</td>
            <td>
              <VChip size="x-small" :color="statusMeta[r.status].color" variant="tonal">
                {{ statusMeta[r.status].text }}
              </VChip>
              <template v-if="r.key === 'offer' && r.status === 'open' && r.latest && canWorkflow">
                <VBtn v-if="!r.a?.sent" size="x-small" color="primary" variant="tonal" class="ms-2" :disabled="offerMissing" :loading="busy" @click="offerSent">
                  إرسال للعميل بالبريد
                </VBtn>
                <VChip v-else size="x-small" color="success" variant="tonal" class="ms-2">
                  تم الإرسال
                </VChip>
                <VBtn v-if="whatsappHref(clientPhone)" :href="whatsappHref(clientPhone) ?? undefined" target="_blank" rel="noopener" size="x-small" color="success" variant="text" prepend-icon="tabler-brand-whatsapp" class="ms-2">
                  واتساب
                </VBtn>
                <div v-if="offerMissing && !r.a?.sent" class="text-caption text-medium-emphasis">
                  أضف عرض سعر بإجمالي أكبر من صفر وعقداً أولاً
                </div>
              </template>
            </td>
            <td>
              <VBtn size="small" variant="text" prepend-icon="tabler-paperclip" :aria-label="`ملفات مرحلة ${r.label}`" @click="filesFor = r.key">
                {{ filesOf(r.key).length }}
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCardText>

    <VDialog :model-value="!!filesFor" max-width="480" @update:model-value="filesFor = null">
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
              <VTextarea v-model="revisionNote" label="التعديل المطلوب *" rows="2" auto-grow class="mt-3" />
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
              رفع ملف
              <input type="file" class="d-sr-only" :accept="filesFor === 'visit' ? 'image/*,video/*,.pdf' : '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.zip,.rar,.dwg,.dxf,.skp,.max,.3ds,.obj,.stl,.fbx,.glb'" @change="uploadFile">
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

    <!-- persistent: the date picker renders outside the dialog, so picking a day counts as an outside click -->
    <VDialog v-model="meetingOpen" max-width="420" persistent>
      <VCard title="اجتماع المالك">
        <VCardText class="d-flex flex-column gap-3">
          <AppDateTimePicker v-model="meetingForm.meeting_at" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" aria-label="موعد الاجتماع" placeholder="موعد الاجتماع" prepend-inner-icon="tabler-calendar-event" />
          <VSelect v-model="meetingForm.cost_type" :items="Object.entries(costTypes).map(([value, title]) => ({ value, title }))" label="طريقة التسعير" clearable />
          <VTextarea v-model="meetingForm.notes" label="ملاحظات (اختياري)" rows="2" auto-grow />
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" @click="saveMeeting">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="meetingOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="confirmOpen" max-width="420" persistent>
      <VCard title="تأكيد إنهاء المرحلة">
        <VCardText>هل خلصت مرحلة «{{ confirmRow?.label }}»؟ {{ confirmRow?.key === 'offer' ? 'دي آخر مرحلة في رحلة العميل.' : 'سيتم نقل العميل للمرحلة التالية.' }}</VCardText>
        <VCardText v-if="confirmRow?.key === 'booking'" class="pt-0">
          <AppDateTimePicker v-model="visitInput" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" aria-label="موعد المعاينة" placeholder="موعد المعاينة" prepend-inner-icon="tabler-calendar-event" />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'visit' && confirmRow.can_upload" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-upload" @click="filesFor = 'visit'">
            رفع فيديو أو رسم كروكي ({{ filesOf('visit').length }})
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'design2d' && confirmRow.can_upload" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-upload" @click="filesFor = 'design2d'">
            رفع تصميم 2D ({{ filesOf('design2d').length }})
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'visit' && visitFee && !visitFee.confirmed && !visitFee.free" class="pt-0">
          <div class="text-body-2 mb-2">{{ feeText }}</div>
          <VBtn v-if="visitFee.can_record" block variant="tonal" color="primary" prepend-icon="tabler-cash" @click="openFee">
            {{ visitFee.recorded ? 'تصحيح المبلغ' : 'تسجيل رسوم المعاينة' }}
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'price3d' && price3d && !price3d.paid" class="pt-0">
          <div class="text-body-2 mb-2">{{ priceText }}</div>
          <VBtn v-if="price3d.can_record" block variant="tonal" color="primary" prepend-icon="tabler-cash" @click="openPrice">
            {{ price3d.recorded ? 'تصحيح المبلغ' : 'تسجيل المبلغ' }}
          </VBtn>
          <VBtn v-if="price3d.can_record && price3d.recorded" block variant="tonal" color="success" class="mt-2" :loading="busy" @click="payPrice">
            استلمت المبلغ
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'design3d' && confirmRow.can_upload" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-upload" @click="filesFor = 'design3d'">
            رفع تصميم 3D ({{ filesOf('design3d').length }})
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'meeting' && meeting?.can_record" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-calendar-event" @click="openMeeting">
            بيانات الاجتماع
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'materials' && canOpenTechnicalOffice" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-package" @click="router.visit(`/technical-office/${clientId}?return=journey`)">
            إضافة الخامات في المكتب الفني
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'data' && needsData" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-edit" @click="completeData">
            استكمال البيانات الناقصة
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'data' && needsQualify" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-rosette-discount-check" :loading="busy" @click="qualify">
            تأهيل العميل
          </VBtn>
        </VCardText>
        <VCardText v-if="confirmRow?.key === 'offer' && offerTabs?.length" class="pt-0 d-flex gap-2">
          <VBtn v-for="t in offerTabs" :key="t.value" class="flex-grow-1" variant="tonal" color="primary" :prepend-icon="t.icon" @click="openTab(t.value)">
            {{ t.label }}
          </VBtn>
        </VCardText>
        <VCardActions>
          <VBtn color="success" variant="elevated" :loading="busy" @click="complete">
            تأكيد
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="confirmOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="feeOpen" max-width="420">
      <VCard title="رسوم المعاينة">
        <VCardText>
          <VTextField v-model="feeAmount" type="number" min="0.01" step="0.01" label="المبلغ المحصّل من العميل (ج.م) *" autofocus @keyup.enter="saveFee" />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!(Number(feeAmount) > 0)" @click="saveFee">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="feeOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="priceOpen" max-width="420">
      <VCard title="عرض سعر 3D">
        <VCardText>
          <VTextField v-model="priceAmount" type="number" min="0.01" step="0.01" label="المبلغ (ج.م) *" autofocus @keyup.enter="savePrice" />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!(Number(priceAmount) > 0)" @click="savePrice">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="priceOpen = false">
            إلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="reassignOpen" max-width="460">
      <VCard title="تغيير المسؤول">
        <VCardText>
          <VMenu :close-on-content-click="false" location="bottom">
            <template #activator="{ props: menuProps }">
              <VTextField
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

    <VDialog v-model="rewindOpen" max-width="420">
      <VCard title="رجوع للمرحلة السابقة">
        <VCardText>إرجاع العميل إلى مرحلة «{{ prevStage?.label }}»؟</VCardText>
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
  </VCard>
</template>
