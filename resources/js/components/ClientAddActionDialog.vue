<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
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
}>()

const open = defineModel<boolean>({ default: false })

const outcomeOptions = [
  { value: 'answered', title: 'تم الرد', hint: 'تم التواصل مع العميل', icon: 'tabler-phone-check' },
  { value: 'no_answer', title: 'لم يرد', hint: 'تعذر الوصول إلى العميل', icon: 'tabler-phone-off' },
]

const followPresets = [
  { key: '1h', label: 'ساعة', hours: 1 },
  { key: '2h', label: 'ساعتين', hours: 2 },
  { key: '1d', label: 'غداً', hours: 24 },
  { key: '1w', label: 'أسبوع', hours: 24 * 7 },
  { key: '1m', label: 'شهر', hours: 24 * 30 },
]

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

const typeItems = computed(() => props.activityTypes ?? [])
const subStatuses = computed(() => props.statuses.find(s => s.id === (form.lead_status_id ?? props.currentStatusId))?.sub_statuses ?? [])
const isLost = computed(() => props.statuses.find(s => s.id === form.lead_status_id)?.key === 'lost')

watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

watch(open, (isOpen) => {
  if (!isOpen)
    return
  const preferred = props.initialType
  const types = typeItems.value
  form.type = (preferred && types.includes(preferred))
    ? preferred
    : (types[0] ?? '')
  form.note = ''
  form.follow_up_at = ''
  form.lead_status_id = null
  form.lead_sub_status_id = null
  form.loss_reason = null
  form.outcome = 'answered'
  followPreset.value = '1d'
  applyFollowPreset('1d')

  if (props.autoDial) {
    const href = telHref(props.clientPhone)
    if (href)
      window.open(href, '_self')
  }
})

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

function save() {
  const outcomeLabel = form.outcome === 'answered' ? 'تم الرد' : 'لم يرد'
  const note = `[${outcomeLabel}] ${form.note.trim()}`.trim()
  form.transform(d => ({
    type: d.type,
    note,
    follow_up_at: d.follow_up_at || null,
    lead_status_id: d.lead_status_id,
    lead_sub_status_id: d.lead_sub_status_id,
    loss_reason: isLost.value ? d.loss_reason : null,
  })).post(`/clients/${props.clientId}/activities`, {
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
    max-width="720"
    scrollable
  >
    <VCard class="client-add-action-dialog">
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2 pe-2">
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
        <div class="text-subtitle-2 mb-2">
          نتيجة التواصل
        </div>
        <div class="d-flex flex-wrap gap-2 mb-5">
          <VBtn
            v-for="opt in outcomeOptions"
            :key="opt.value"
            :variant="form.outcome === opt.value ? 'flat' : 'outlined'"
            :color="form.outcome === opt.value ? 'primary' : undefined"
            class="outcome-chip"
            :prepend-icon="opt.icon"
            @click="form.outcome = opt.value as 'answered' | 'no_answer'"
          >
            <span class="d-flex flex-column align-start text-start">
              <span>{{ opt.title }}</span>
              <span class="text-caption opacity-70">{{ opt.hint }}</span>
            </span>
          </VBtn>
        </div>

        <div class="text-subtitle-2 mb-2">
          نوع الإجراء
        </div>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <VBtn
            v-for="t in typeItems"
            :key="t"
            size="small"
            :variant="form.type === t ? 'flat' : 'tonal'"
            :color="form.type === t ? 'primary' : 'secondary'"
            @click="form.type = t"
          >
            {{ t }}
          </VBtn>
        </div>
        <div
          v-if="form.errors.type"
          class="text-error text-caption mb-3"
        >
          {{ form.errors.type }}
        </div>

        <div
          v-if="clientPhone"
          class="d-flex flex-wrap gap-2 mb-5"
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

        <div class="text-subtitle-2 mb-2">
          الملاحظات
        </div>
        <VTextarea
          v-model="form.note"
          rows="3"
          maxlength="2000"
          counter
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
            :variant="followPreset === p.key ? 'flat' : 'tonal'"
            :color="followPreset === p.key ? 'warning' : 'secondary'"
            @click="applyFollowPreset(p.key)"
          >
            {{ p.label }}
          </VBtn>
          <VBtn
            size="small"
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
          v-model="form.lead_status_id"
          :items="statuses"
          item-title="label"
          item-value="id"
          label="تغيير مرحلة المتابعة (اختياري)"
          clearable
          :error-messages="form.errors.lead_status_id"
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
      </VCardText>

      <VDivider />

      <VCardActions class="pa-4 flex-wrap gap-2">
        <VBtn
          color="primary"
          variant="elevated"
          :loading="form.processing"
          :disabled="!form.note.trim() || !form.type"
          @click="save"
        >
          حفظ الإجراء
        </VBtn>
        <VSpacer />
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

<style scoped>
.outcome-chip {
  min-inline-size: 11rem;
  block-size: auto !important;
  padding-block: 0.65rem;
  justify-content: flex-start;
}
</style>
