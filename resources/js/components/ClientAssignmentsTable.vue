<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { usePermission } from '@/composables/usePermission'
import { formatDateTime, formatDateTimeSmart } from '@/utils/date'
import { whatsappHref } from '@/utils/phoneLinks'

interface Step { key: string; label: string; can_upload?: boolean }
interface Assignment { stage: string; user: string | null; assigned_at: string | null; completed_at: string | null; sent?: boolean }
interface Doc { id: number; name: string; file_type: string | null; mime_type: string | null; download_url: string; formatted_file_size: string }

const props = defineProps<{
  clientId: number
  steps: Step[]
  assignments: Assignment[]
  visibleStages: string[]
  canWorkflow: boolean
  canStartJourney: boolean
  isAdmin: boolean
  users: Array<{ id: number; name: string }>
  documents?: Doc[]
  offerReady?: { quote: boolean; contract: boolean } | null
  visitAt?: string | null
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
const rows = computed(() => props.steps.filter(s => props.visibleStages.includes(s.key)).map((s) => {
  const a = [...props.assignments].reverse().find(x => x.stage === s.key) ?? null
  const status = !a ? 'pending' : a.completed_at ? 'done' : 'open'

  return { ...s, a, status }
}))
const openRow = computed(() => rows.value.find(r => r.status === 'open') ?? null)
const prevStage = computed(() => {
  const i = rows.value.findIndex(r => r.status === 'open')

  return i > 0 ? rows.value[i - 1] : null
})

const statusMeta: Record<string, { text: string; color: string }> = {
  pending: { text: 'لم تبدأ', color: 'secondary' },
  open: { text: 'جارية', color: 'warning' },
  done: { text: 'منتهية', color: 'success' },
}

const busy = ref(false)
const error = ref('')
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
const newUser = ref<number | null>(null)

const offerSent = () => {
  if (confirm('سيتم إرسال عرض السعر والعقد إلى بريد العميل. متابعة؟'))
    post('offer-sent')
}
const offerMissing = computed(() => !props.offerReady?.quote || !props.offerReady?.contract)

// ملفات المرحلة: مستندات العميل المصنّفة باسمها (المعاينة: 2d/3d كما يشترط الخادم)؛ الخادم يحجب الملفات المالية
const filesOf = (stage: string) => (props.documents ?? []).filter(d => stage === 'visit' ? ['2d', '3d'].includes(d.file_type ?? '') : d.file_type === (props.steps.find(s => s.key === stage)?.label))
const filesFor = ref<string | null>(null)
const canUpload = computed(() => !!props.steps.find(s => s.key === filesFor.value)?.can_upload)
const stageFiles = computed(() => filesFor.value ? filesOf(filesFor.value) : [])
const visitType = ref('2d')
const upload = useForm({ file: null as File | null, file_type: '' })

function uploadFile(event: Event) {
  const input = event.target as HTMLInputElement
  if (!input.files?.[0] || !filesFor.value)
    return
  upload.file = input.files[0]
  upload.file_type = filesFor.value === 'visit' ? visitType.value : (props.steps.find(s => s.key === filesFor.value)?.label ?? '')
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

const visitInput = ref('')
const complete = () => post('complete', { stage: openRow.value?.key, ...(openRow.value?.key === 'booking' ? { visit_at: visitInput.value } : {}) },() => { confirmOpen.value = false })
const reassign = () => post('reassign', { user_id: newUser.value }, () => { reassignOpen.value = false; newUser.value = null })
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
            <VBtn v-if="canWorkflow" color="success" size="small" prepend-icon="tabler-check" @click="confirmOpen = true; error = ''">
              خلصت
            </VBtn>
            <VBtn v-if="isAdmin" variant="tonal" size="small" prepend-icon="tabler-user-edit" @click="reassignOpen = true; error = ''">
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
      <div class="d-flex flex-wrap gap-2 mb-4">
        <VChip v-for="r in rows" :key="r.key" size="small" :color="statusMeta[r.status].color" :variant="r.status === 'open' ? 'elevated' : 'tonal'">
          {{ r.label }}
        </VChip>
      </div>

      <VAlert v-if="error && !confirmOpen && !reassignOpen && !rewindOpen" type="error" variant="tonal" density="compact" class="mb-3" role="alert">
        {{ error }}
      </VAlert>

      <VTable density="comfortable">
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
          <tr v-for="r in rows" :key="r.key">
            <td class="font-weight-medium">
              {{ r.label }}
              <div v-if="visitAt && (r.key === 'booking' || r.key === 'visit')" class="text-caption text-primary">
                موعد المعاينة: {{ formatDateTimeSmart(visitAt) }}
              </div>
            </td>
            <td>{{ r.a?.user ?? '—' }}</td>
            <td>{{ r.a?.assigned_at ? formatDateTime(r.a.assigned_at) : '—' }}</td>
            <td>{{ r.a?.completed_at ? formatDateTime(r.a.completed_at) : '—' }}</td>
            <td>
              <VChip size="x-small" :color="statusMeta[r.status].color" variant="tonal">
                {{ statusMeta[r.status].text }}
              </VChip>
              <template v-if="r.key === 'offer' && r.status === 'open' && canWorkflow">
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
              <template v-if="canUpload" #append>
                <VBtn icon="tabler-trash" size="small" variant="text" color="error" :aria-label="`حذف ${doc.name}`" @click.stop.prevent="removeDoc(doc)" />
              </template>
            </VListItem>
          </VList>
          <template v-if="canUpload">
            <VBtnToggle v-if="filesFor === 'visit'" v-model="visitType" mandatory density="compact" class="mb-2 d-flex">
              <VBtn value="2d">2D</VBtn>
              <VBtn value="3d">3D</VBtn>
            </VBtnToggle>
            <VBtn tag="label" variant="tonal" prepend-icon="tabler-upload" :loading="upload.processing">
              رفع ملف
              <input type="file" class="d-sr-only" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.zip,.rar,.dwg,.dxf,.skp,.max,.3ds,.obj,.stl,.fbx,.glb" @change="uploadFile">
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

    <VDialog v-model="confirmOpen" max-width="420">
      <VCard title="تأكيد إنهاء المرحلة">
        <VCardText>هل خلصت مرحلة «{{ openRow?.label }}»؟ سيتم نقل العميل للمرحلة التالية.</VCardText>
        <VCardText v-if="openRow?.key === 'booking'" class="pt-0">
          <AppDateTimePicker v-model="visitInput" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" aria-label="موعد المعاينة" placeholder="موعد المعاينة" prepend-inner-icon="tabler-calendar-event" />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardText v-if="openRow?.key === 'visit' && openRow.can_upload" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-upload" @click="filesFor = 'visit'">
            رفع ملف 2D أو 3D ({{ filesOf('visit').length }})
          </VBtn>
        </VCardText>
        <VCardText v-if="openRow?.key === 'materials' && canOpenTechnicalOffice" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-package" @click="router.visit(`/technical-office/${clientId}?return=journey`)">
            إضافة الخامات في المكتب الفني
          </VBtn>
        </VCardText>
        <VCardText v-if="openRow?.key === 'data' && needsData" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-edit" @click="completeData">
            استكمال البيانات الناقصة
          </VBtn>
        </VCardText>
        <VCardText v-if="openRow?.key === 'data' && needsQualify" class="pt-0">
          <VBtn block variant="tonal" color="primary" prepend-icon="tabler-rosette-discount-check" :loading="busy" @click="qualify">
            تأهيل العميل
          </VBtn>
        </VCardText>
        <VCardText v-if="openRow?.key === 'offer' && offerTabs?.length" class="pt-0 d-flex gap-2">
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

    <VDialog v-model="reassignOpen" max-width="460">
      <VCard title="تغيير المسؤول">
        <VCardText>
          <VAutocomplete v-model="newUser" :items="users" item-title="name" item-value="id" label="المسؤول الجديد *" />
        </VCardText>
        <VCardText v-if="error" class="pt-0">
          <VAlert type="error" variant="tonal" density="compact">
            {{ error }}
          </VAlert>
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :loading="busy" :disabled="!newUser" @click="reassign">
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
