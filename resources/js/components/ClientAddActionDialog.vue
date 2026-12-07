<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import { telHref, whatsappHref } from '@/utils/phoneLinks'

const props = defineProps<{
  clientId: number
  clientName?: string
  clientPhone?: string | null
  statuses: Array<{ id: number; key?: string; name: string; label: string; sub_statuses?: Array<{ id: number; name: string }> }>
  lossReasons?: string[]
  activityTypes?: string[]
  currentStatusId?: number | null
  /** Prefill نوع النشاط عند الفتح (مثل اتصال / واتساب) */
  initialType?: string | null
  /** افتح اتصال هاتفي عند ظهور الدايلوج */
  autoDial?: boolean
  clientStatus?: string
  source?: string | null
  priority?: string | null
  assignedTo?: number | null
  users?: Array<{ id: number; name: string }>
}>()

const open = defineModel<boolean>({ default: false })

const { xs } = useDisplay()

const outcomeOptions = [
  { value: 'no_answer', title: 'لم يرد', icon: 'tabler-phone-off' },
  { value: 'answered', title: 'تم الرد', icon: 'tabler-phone-check' },
]

const followPresets = [
  { key: '1h', label: 'ساعة', hours: 1 },
  { key: '2h', label: 'ساعتين', hours: 2 },
  { key: '1d', label: 'غداً', hours: 24 },
  { key: '1w', label: 'أسبوع', hours: 24 * 7 },
  { key: '1m', label: 'شهر', hours: 24 * 30 },
]

// الأنواع قابلة للتعديل من الإعدادات؛ غير المعروف يأخذ الأيقونة العامة
const typeIcons: Record<string, string> = {
  'مكالمة': 'tabler-phone',
  'واتساب': 'tabler-brand-whatsapp',
  'رسالة نصية': 'tabler-message',
  'بريد إلكتروني': 'tabler-mail',
  'اجتماع': 'tabler-users',
  'معاينة': 'tabler-map-pin',
  'متابعة': 'tabler-refresh',
}

const clientStatusMeta: Record<string, { label: string; color: string }> = {
  active: { label: 'نشط', color: 'success' },
  inactive: { label: 'غير نشط', color: 'error' },
  pending: { label: 'قيد المراجعة', color: 'warning' },
  prospect: { label: 'عميل محتمل', color: 'info' },
}

const form = useForm({
  type: '',
  note: '',
  follow_up_at: '' as string | null,
  lead_status_id: null as number | null,
  lead_sub_status_id: null as number | null,
  loss_reason: null as string | null,
  outcome: 'answered' as 'answered' | 'no_answer',
})

const followPreset = ref<string | null>('1d')
const showMoreTypes = ref(false)
const assignError = ref('')
const assigning = ref(false)

const typeItems = computed(() => props.activityTypes ?? [])
const mainTypes = computed(() => typeItems.value.slice(0, 4))
const extraTypes = computed(() => typeItems.value.slice(4))
const subStatuses = computed(() => props.statuses.find(s => s.id === (form.lead_status_id ?? props.currentStatusId))?.sub_statuses ?? [])
const isLost = computed(() => props.statuses.find(s => s.id === form.lead_status_id)?.key === 'lost')
const doneStatus = computed(() => props.statuses.find(s => s.key === 'done'))
const canSave = computed(() => !!form.note.trim() && !!form.type)
const initials = computed(() => (props.clientName ?? '').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase())

watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

// immediate: الصفحة قد تُنشئ المكوّن وهو مفتوح بالفعل
watch(open, (isOpen) => {
  if (!isOpen)
    return
  const preferred = props.initialType
  const types = typeItems.value
  form.type = (preferred && types.includes(preferred))
    ? preferred
    : (types[0] ?? '')
  showMoreTypes.value = extraTypes.value.includes(form.type)
  form.note = ''
  form.follow_up_at = ''
  form.lead_status_id = null
  form.lead_sub_status_id = null
  form.loss_reason = null
  form.outcome = 'answered'
  form.clearErrors()
  assignError.value = ''
  followPreset.value = '1d'
  applyFollowPreset('1d')

  if (props.autoDial) {
    const href = telHref(props.clientPhone)
    if (href)
      window.open(href, '_self')
  }
}, { immediate: true })

function applyFollowPreset(key: string | null) {
  followPreset.value = key
  if (!key) {
    form.follow_up_at = null
    return
  }
  const preset = followPresets.find(p => p.key === key)
  if (!preset) {
    form.follow_up_at = null
    return
  }
  const d = new Date(Date.now() + preset.hours * 3600_000)
  const pad = (n: number) => String(n).padStart(2, '0')
  form.follow_up_at = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function openWhatsApp() {
  const href = whatsappHref(props.clientPhone)
  if (href)
    window.open(href, '_blank', 'noopener')
}

function openCall() {
  const href = telHref(props.clientPhone)
  if (href)
    window.open(href, '_self')
}

function setStage(id: number) {
  form.lead_status_id = id === props.currentStatusId ? null : id
}

function assignTo(userId: number | null) {
  assignError.value = ''
  router.patch(`/leads/${props.clientId}/assign`, { assigned_to: userId }, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { assigning.value = true },
    onError: (errors) => { assignError.value = errors.assigned_to },
    onFinish: () => { assigning.value = false },
  })
}

function save(completeDeal = false) {
  const outcomeLabel = form.outcome === 'answered' ? 'تم الرد' : 'لم يرد'
  const note = `[${outcomeLabel}] ${form.note.trim()}`.trim()
  form.transform((d) => {
    const statusId = completeDeal ? doneStatus.value!.id : d.lead_status_id
    return {
      type: d.type,
      note,
      follow_up_at: d.follow_up_at || null,
      lead_status_id: statusId,
      // الحالة الفرعية تخص المرحلة المعروضة؛ لا تُرسل عند استبدالها بمرحلة الإتمام
      lead_sub_status_id: statusId === d.lead_status_id ? d.lead_sub_status_id : null,
      loss_reason: !completeDeal && isLost.value ? d.loss_reason : null,
    }
  }).post(`/leads/${props.clientId}/activities`, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
      open.value = false
    },
  })
}
</script>

<template>
  <VDialog
    v-model="open"
    scrollable
    transition="client-action-drawer"
    content-class="client-action-drawer"
  >
    <VCard class="h-100 rounded-0">
      <VCardTitle class="d-flex align-center justify-space-between gap-2 pe-2">
        <div>
          <div class="text-h6 font-weight-bold">
            إضافة إجراء
          </div>
          <div
            v-if="clientName"
            class="text-body-2 text-medium-emphasis"
          >
            {{ clientName }}
          </div>
        </div>
        <VBtn
          icon
          variant="text"
          size="small"
          aria-label="إغلاق"
          @click="open = false"
        >
          <VIcon icon="tabler-x" />
        </VBtn>
      </VCardTitle>

      <VDivider />

      <VCardText class="pt-4">
        <VRow>
          <VCol
            cols="12"
            md="8"
          >
            <div class="text-subtitle-2 mb-2">
              نتيجة التواصل
            </div>
            <VBtnToggle
              v-model="form.outcome"
              mandatory
              divided
              variant="outlined"
              color="primary"
              class="d-flex w-100 mb-5"
            >
              <VBtn
                v-for="opt in outcomeOptions"
                :key="opt.value"
                :value="opt.value"
                :prepend-icon="opt.icon"
                class="flex-grow-1"
              >
                {{ opt.title }}
              </VBtn>
            </VBtnToggle>

            <div class="text-subtitle-2 mb-2">
              نوع الإجراء
            </div>
            <VRow dense>
              <VCol
                v-for="t in mainTypes"
                :key="t"
                cols="6"
                sm="3"
              >
                <VBtn
                  block
                  stacked
                  height="84"
                  :prepend-icon="typeIcons[t] ?? 'tabler-point'"
                  :variant="form.type === t ? 'flat' : 'outlined'"
                  :color="form.type === t ? 'primary' : 'secondary'"
                  :aria-pressed="form.type === t"
                  @click="form.type = t"
                >
                  {{ t }}
                </VBtn>
              </VCol>
            </VRow>
            <template v-if="extraTypes.length">
              <VBtn
                size="small"
                variant="text"
                class="mt-2"
                :append-icon="showMoreTypes ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                :aria-expanded="showMoreTypes"
                @click="showMoreTypes = !showMoreTypes"
              >
                أنواع إضافية
              </VBtn>
              <div
                v-show="showMoreTypes"
                class="d-flex flex-wrap gap-2 mt-2"
              >
                <VBtn
                  v-for="t in extraTypes"
                  :key="t"
                  size="small"
                  :variant="form.type === t ? 'flat' : 'tonal'"
                  :color="form.type === t ? 'primary' : 'secondary'"
                  :aria-pressed="form.type === t"
                  @click="form.type = t"
                >
                  {{ t }}
                </VBtn>
              </div>
            </template>
            <div
              v-if="form.errors.type"
              class="text-error text-caption mt-1"
            >
              {{ form.errors.type }}
            </div>

            <div class="text-subtitle-2 mt-5 mb-2">
              الملاحظات <span class="text-error">*</span>
            </div>
            <VTextarea
              v-model="form.note"
              rows="3"
              maxlength="500"
              counter
              aria-label="الملاحظات"
              aria-required="true"
              placeholder="اكتب ملاحظاتك أو تعليقك..."
              :error-messages="form.errors.note"
              class="mb-4"
            />

            <div class="text-subtitle-2 mb-2">
              موعد المتابعة التالي
            </div>
            <div class="d-flex flex-wrap gap-2 mb-3">
              <VBtn
                v-for="p in followPresets"
                :key="p.key"
                size="small"
                rounded="pill"
                :variant="followPreset === p.key ? 'flat' : 'tonal'"
                :color="followPreset === p.key ? 'warning' : 'secondary'"
                @click="applyFollowPreset(p.key)"
              >
                {{ p.label }}
              </VBtn>
              <VBtn
                size="small"
                rounded="pill"
                :variant="followPreset === 'custom' ? 'flat' : 'tonal'"
                :color="followPreset === 'custom' ? 'warning' : 'secondary'"
                prepend-icon="tabler-calendar"
                @click="followPreset = 'custom'"
              >
                مخصص
              </VBtn>
            </div>
            <AppDateTimePicker
              v-if="followPreset === 'custom' || form.follow_up_at"
              v-model="form.follow_up_at"
              label="موعد المتابعة"
              clearable
              :error-messages="form.errors.follow_up_at"
              class="mb-4"
              @update:model-value="followPreset = 'custom'"
            />

            <VSelect
              v-if="subStatuses.length"
              v-model="form.lead_sub_status_id"
              :items="subStatuses"
              item-title="name"
              item-value="id"
              label="الحالة الفرعية (اختياري)"
              clearable
              class="mt-3"
              :error-messages="form.errors.lead_sub_status_id"
            />
            <AppCombobox
              v-if="isLost"
              v-model="form.loss_reason"
              :items="lossReasons ?? []"
              label="سبب الخسارة"
              class="mt-3"
              :error-messages="form.errors.loss_reason"
            />
          </VCol>

          <VCol
            cols="12"
            md="4"
          >
            <div class="d-flex flex-column align-center text-center gap-2 mb-4">
              <VAvatar
                size="64"
                color="primary"
                variant="tonal"
                class="text-h6 font-weight-bold"
              >
                {{ initials }}
              </VAvatar>
              <div class="text-subtitle-1 font-weight-bold">
                {{ clientName || '—' }}
              </div>
              <VChip
                v-if="clientStatus"
                size="small"
                :color="clientStatusMeta[clientStatus]?.color"
              >
                {{ clientStatusMeta[clientStatus]?.label ?? clientStatus }}
              </VChip>
              <bdi dir="ltr">{{ clientPhone || '—' }}</bdi>
              <div
                v-if="clientPhone"
                class="d-flex flex-wrap justify-center gap-2"
              >
                <VBtn
                  size="small"
                  variant="tonal"
                  color="success"
                  prepend-icon="tabler-phone"
                  @click="openCall"
                >
                  اتصال
                </VBtn>
                <VBtn
                  size="small"
                  variant="tonal"
                  color="success"
                  prepend-icon="tabler-brand-whatsapp"
                  @click="openWhatsApp"
                >
                  واتساب
                </VBtn>
              </div>
            </div>

            <VTimeline
              side="end"
              density="compact"
              align="start"
              truncate-line="both"
              class="client-action-timeline"
            >
              <VTimelineItem
                dot-color="primary"
                size="x-small"
                width="100%"
              >
                <div class="text-caption text-medium-emphasis mb-1">
                  المرحلة
                </div>
                <VSelect
                  :model-value="form.lead_status_id ?? currentStatusId"
                  :items="statuses"
                  item-title="label"
                  item-value="id"
                  density="compact"
                  placeholder="—"
                  aria-label="المرحلة"
                  :error-messages="form.errors.lead_status_id"
                  @update:model-value="setStage"
                />
              </VTimelineItem>
              <VTimelineItem
                dot-color="warning"
                size="x-small"
                width="100%"
              >
                <div class="text-caption text-medium-emphasis mb-1">
                  الأولوية
                </div>
                <div>{{ priority || '—' }}</div>
              </VTimelineItem>
              <VTimelineItem
                dot-color="info"
                size="x-small"
                width="100%"
              >
                <div class="text-caption text-medium-emphasis mb-1">
                  المسؤول
                </div>
                <VSelect
                  v-if="users?.length"
                  :model-value="assignedTo"
                  :items="users"
                  item-title="name"
                  item-value="id"
                  density="compact"
                  placeholder="غير مسند"
                  aria-label="المسؤول"
                  clearable
                  :loading="assigning"
                  :disabled="assigning"
                  :error-messages="assignError"
                  @update:model-value="assignTo"
                />
                <div v-else>
                  —
                </div>
              </VTimelineItem>
              <VTimelineItem
                dot-color="secondary"
                size="x-small"
                width="100%"
              >
                <div class="text-caption text-medium-emphasis mb-1">
                  المصدر
                </div>
                <div>{{ source || '—' }}</div>
              </VTimelineItem>
            </VTimeline>
          </VCol>
        </VRow>
      </VCardText>

      <VDivider />

      <VCardActions class="pa-4 flex-wrap gap-2">
        <VBtn
          color="primary"
          variant="elevated"
          class="flex-grow-1"
          :block="xs"
          :loading="form.processing"
          :disabled="!canSave"
          @click="save()"
        >
          حفظ الإجراء
        </VBtn>
        <VBtn
          v-if="doneStatus && doneStatus.id !== currentStatusId"
          color="success"
          variant="outlined"
          prepend-icon="tabler-trophy"
          :disabled="!canSave || form.processing"
          @click="save(true)"
        >
          صفقة مكتملة
        </VBtn>
        <VBtn
          variant="text"
          @click="open = false"
        >
          إلغاء
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style>
/* غير scoped: محتوى VDialog يُنقل خارج المكوّن */
.v-dialog > .v-overlay__content.client-action-drawer {
  block-size: 100%;
  inline-size: 100%;
  max-block-size: 100%;
  max-inline-size: 1200px;
  margin: 0;
  margin-inline-start: auto;
}

.client-action-drawer-enter-active,
.client-action-drawer-leave-active {
  transition: transform 0.25s ease !important;
}

.client-action-drawer-enter-from,
.client-action-drawer-leave-to {
  transform: translateX(-100%);
}

.v-locale--is-ltr .client-action-drawer-enter-from,
.v-locale--is-ltr .client-action-drawer-leave-to {
  transform: translateX(100%);
}

.client-action-timeline .v-timeline-item__body {
  inline-size: 100%;
}
</style>
