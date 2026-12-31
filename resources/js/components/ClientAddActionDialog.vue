<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import { assigneeIds, assigneePayload } from '@/utils/assignees'
import AssigneePicker from '@/components/AssigneePicker.vue'
import { telHref, whatsappHref } from '@/utils/phoneLinks'

const props = defineProps<{
  clientId: number
  clientName?: string
  clientPhone?: string | null
  statuses: Array<{ id: number; key?: string; color?: string; name: string; label: string; sub_statuses?: Array<{ id: number; name: string }> }>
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
  sources?: string[]
  priorities?: string[]
  assignedTo?: number | null
  helperIds?: number[]
  canAssign?: boolean
  users?: Array<{ id: number; name: string }>
}>()

const open = defineModel<boolean>({ default: false })

const { xs } = useDisplay()

// نتيجة التواصل تخص المكالمة فقط
const outcomeOptions = [
  { value: 'no_answer', title: 'لم يرد', icon: 'tabler-phone-off' },
  { value: 'answered', title: 'رد مكالمة', icon: 'tabler-phone-check' },
] as const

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
  'زيارة': 'tabler-map-pin',
  'إرسال خيارات': 'tabler-send',
  'متابعة رأي العميل': 'tabler-message-circle',
  'أخرى': 'tabler-dots',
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
  outcome: null as 'answered' | 'no_answer' | null,
  meeting_mode: null as 'أونلاين' | 'أوفلاين' | null,
})

const followPreset = ref<string | null>('1d')
// طالما لم يختر المستخدم موعداً، الافتراضي يتبع المرحلة
const followTouched = ref(false)
let presetValue: string | null = null
const showMoreTypes = ref(false)
const patchErrors = ref<Record<string, string>>({})
const patching = ref<string | null>(null)

const typeItems = computed(() => props.activityTypes ?? [])
const mainTypes = computed(() => typeItems.value.slice(0, 4))
const extraTypes = computed(() => typeItems.value.slice(4))
const visibleTypes = computed(() => showMoreTypes.value
  ? typeItems.value
  : [...mainTypes.value, ...extraTypes.value.filter(t => t === form.type)])
const isCall = computed(() => form.type === 'مكالمة')
const isMeeting = computed(() => form.type === 'اجتماع')
const meetingModes = [
  { value: 'أونلاين', icon: 'tabler-video' },
  { value: 'أوفلاين', icon: 'tabler-map-pin' },
] as const

const stage = computed(() => props.statuses.find(s => s.id === (form.lead_status_id ?? props.currentStatusId)))
const subStatuses = computed(() => props.statuses.find(s => s.id === (form.lead_status_id ?? props.currentStatusId))?.sub_statuses ?? [])
const isLost = computed(() => props.statuses.find(s => s.id === form.lead_status_id)?.key === 'lost')
const doneStatus = computed(() => props.statuses.find(s => s.key === 'done'))
// العميل الخاسر أو المكتمل لا يأخذ موعد متابعة تلقائياً
const defaultPreset = () => ['lost', 'done'].includes(stage.value?.key ?? '') ? 'none' : '1d'
// بلا اختيار افتراضي: حتى لا يُسجَّل «تم الرد» على عميل لم يرد
const canSave = computed(() => (!isCall.value || !!form.outcome) && (!isMeeting.value || !!form.meeting_mode) && !!form.note.trim() && !!form.type)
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
  form.outcome = null
  form.meeting_mode = null
  form.clearErrors()
  patchErrors.value = {}
  followTouched.value = false
  applyFollowPreset(defaultPreset())

  if (props.autoDial) {
    const href = telHref(props.clientPhone)
    if (href)
      window.open(href, '_self')
  }
}, { immediate: true })

watch(() => stage.value?.id, () => {
  if (!followTouched.value)
    applyFollowPreset(defaultPreset())
})

function pickFollowPreset(key: string) {
  followTouched.value = true
  if (key === 'custom')
    followPreset.value = 'custom'
  else
    applyFollowPreset(key)
}

// الـ picker يطلق الحدث أيضاً عند التغيير من الأزرار؛ المختلف فقط هو اختيار المستخدم
function onFollowPicked(value: string | null) {
  if (value === presetValue)
    return
  followTouched.value = true
  followPreset.value = 'custom'
}

function applyFollowPreset(key: string | null) {
  followPreset.value = key
  presetValue = null
  if (!key || key === 'none') {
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
  presetValue = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
  form.follow_up_at = presetValue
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

/** حقول العمود الجانبي تُحفظ فور اختيارها، دون انتظار "حفظ الإجراء" */
function patchClient(path: 'assign' | 'classification', field: string, value: unknown) {
  patchErrors.value = {}
  const data = path === 'assign' ? assigneePayload(value as number[]) : { [field]: value as string | number | null }
  router.patch(`/leads/${props.clientId}/${path}`, data, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { patching.value = field },
    onError: (errors) => { patchErrors.value = errors },
    onFinish: () => { patching.value = null },
  })
}

function save(completeDeal = false) {
  // «مخصص» بتاريخ ممسوح = لم يحدد؛ و«صفقة مكتملة» لا ترث موعد «غداً» الافتراضي
  const noFollowUp = followPreset.value === 'none'
    || (followPreset.value === 'custom' && !form.follow_up_at)
    || (completeDeal && !followTouched.value)
  const outcomeLabel = form.outcome === 'answered' ? 'تم الرد - مكالمة' : 'لم يرد'
  const tag = isCall.value ? outcomeLabel : isMeeting.value ? `اجتماع ${form.meeting_mode}` : null
  const note = tag ? `[${tag}] ${form.note.trim()}` : form.note.trim()
  form.transform((d) => {
    const statusId = completeDeal ? doneStatus.value!.id : d.lead_status_id
    return {
      type: d.type,
      note,
      follow_up_at: noFollowUp ? null : d.follow_up_at || null,
      no_follow_up: noFollowUp,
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
    max-width="900"
    :transition="false"
  >
    <VCard class="d-flex flex-column">
      <header class="d-flex align-center justify-space-between gap-2 px-4 py-2">
        <div class="min-w-0">
          <h2 class="text-subtitle-1 font-weight-bold">
            إضافة إجراء
          </h2>
          <div
            v-if="clientName"
            class="text-caption text-medium-emphasis text-truncate"
          >
            {{ clientName }}
          </div>
        </div>
        <VBtn
          icon="tabler-x"
          variant="outlined"
          color="secondary"
          size="x-small"
          rounded="lg"
          aria-label="إغلاق"
          @click="open = false"
        />
      </header>

      <VDivider />

      <div class="cad-body">
        <div class="cad-main">
          <section v-if="isCall">
            <h3 class="cad-label">
              <span>نتيجة التواصل <span class="text-error">*</span></span>
            </h3>
            <div class="cad-segment">
              <button
                v-for="opt in outcomeOptions"
                :key="opt.title"
                type="button"
                :aria-pressed="form.outcome === opt.value"
                @click="form.outcome = opt.value"
              >
                <VIcon
                  :icon="opt.icon"
                  size="16"
                />
                {{ opt.title }}
              </button>
            </div>
          </section>

          <section>
            <h3 class="cad-label">
              نوع الإجراء
            </h3>
            <div class="cad-tiles">
              <button
                v-for="t in visibleTypes"
                :key="t"
                type="button"
                class="cad-tile"
                :aria-pressed="form.type === t"
                @click="form.type = t"
              >
                <span class="cad-tile-icon">
                  <VIcon
                    :icon="typeIcons[t] ?? 'tabler-point'"
                    size="16"
                  />
                </span>
                {{ t }}
              </button>
            </div>
            <VBtn
              v-if="extraTypes.length"
              size="small"
              variant="text"
              color="secondary"
              class="mt-1"
              :append-icon="showMoreTypes ? 'tabler-chevron-up' : 'tabler-chevron-down'"
              :aria-expanded="showMoreTypes"
              @click="showMoreTypes = !showMoreTypes"
            >
              أنواع إضافية
            </VBtn>
            <div
              v-if="form.errors.type"
              class="text-error text-caption mt-1"
            >
              {{ form.errors.type }}
            </div>
          </section>

          <section v-if="isMeeting">
            <h3 class="cad-label">
              <span>مكان الاجتماع <span class="text-error">*</span></span>
            </h3>
            <div class="cad-segment">
              <button
                v-for="m in meetingModes"
                :key="m.value"
                type="button"
                :aria-pressed="form.meeting_mode === m.value"
                @click="form.meeting_mode = m.value"
              >
                <VIcon
                  :icon="m.icon"
                  size="16"
                />
                {{ m.value }}
              </button>
            </div>
          </section>

          <section>
            <h3 class="cad-label">
              <span>الملاحظات <span class="text-error">*</span></span>
              <bdi
                dir="ltr"
                class="text-caption text-medium-emphasis"
              >{{ form.note.length }} / 500</bdi>
            </h3>
            <VTextarea
              v-model="form.note"
              rows="3"
              maxlength="500"
              aria-label="الملاحظات"
              aria-required="true"
              placeholder="اكتب ملاحظاتك أو تعليقك..."
              :error-messages="form.errors.note"
              hide-details="auto"
            />
          </section>

          <section>
            <h3 class="cad-label">
              موعد المتابعة التالي
            </h3>
            <div class="d-flex flex-wrap gap-2">
              <VBtn
                v-for="p in [...followPresets, { key: 'custom', label: 'مخصص' }, { key: 'none', label: 'لم يحدد' }]"
                :key="p.key"
                size="small"
                rounded="pill"
                :variant="followPreset === p.key ? 'flat' : 'outlined'"
                :color="followPreset === p.key ? 'primary' : 'secondary'"
                :prepend-icon="p.key === 'custom' ? 'tabler-calendar' : undefined"
                :aria-pressed="followPreset === p.key"
                @click="pickFollowPreset(p.key)"
              >
                {{ p.label }}
              </VBtn>
            </div>
            <AppDateTimePicker
              v-if="followPreset === 'custom' || form.follow_up_at"
              v-model="form.follow_up_at"
              aria-label="موعد المتابعة"
              placeholder="موعد المتابعة"
              :config="{ enableTime: true }"
              prepend-inner-icon="tabler-calendar-event"
              clearable
              :error-messages="form.errors.follow_up_at"
              class="mt-2"
              @update:model-value="onFollowPicked"
            />
          </section>

          <AppSelect
            v-if="subStatuses.length"
            v-model="form.lead_sub_status_id"
            :items="subStatuses"
            item-title="name"
            item-value="id"
            label="الحالة الفرعية (اختياري)"
            clearable
            class="flex-grow-0"
            :error-messages="form.errors.lead_sub_status_id"
          />
          <AppCombobox
            v-if="isLost"
            v-model="form.loss_reason"
            :items="lossReasons ?? []"
            label="سبب الخسارة *"
            class="flex-grow-0"
            :error-messages="form.errors.loss_reason"
          />
        </div>

        <aside class="cad-side">
          <div class="d-flex align-center gap-3">
            <VAvatar
              size="44"
              color="primary"
              class="text-body-2 font-weight-bold"
            >
              {{ initials }}
            </VAvatar>
            <div class="min-w-0">
              <div class="d-flex flex-wrap align-center gap-2">
                <span class="text-body-1 font-weight-bold cad-name">{{ clientName || '—' }}</span>
                <VChip
                  v-if="clientStatus"
                  size="x-small"
                  :color="clientStatusMeta[clientStatus]?.color"
                >
                  {{ clientStatusMeta[clientStatus]?.label ?? clientStatus }}
                </VChip>
              </div>
              <bdi
                dir="ltr"
                class="text-caption text-medium-emphasis"
              >{{ clientPhone || '—' }}</bdi>
            </div>
          </div>

          <div
            v-if="clientPhone"
            class="d-flex gap-2"
          >
            <VBtn
              size="small"
              variant="tonal"
              color="success"
              class="flex-grow-1"
              prepend-icon="tabler-phone"
              @click="openCall"
            >
              اتصال
            </VBtn>
            <VBtn
              size="small"
              variant="tonal"
              color="success"
              class="flex-grow-1"
              prepend-icon="tabler-brand-whatsapp"
              @click="openWhatsApp"
            >
              واتساب
            </VBtn>
          </div>

          <VDivider />

          <ul class="cad-timeline">
            <li>
              <span class="cad-dot"><VIcon
                icon="tabler-flag"
                size="14"
              /></span>
              <div class="flex-grow-1 min-w-0">
                <div class="text-caption text-medium-emphasis mb-1">
                  المرحلة
                </div>
                <VMenu>
                  <template #activator="{ props: menu }">
                    <VBtn
                      v-bind="menu"
                      size="small"
                      rounded="pill"
                      variant="tonal"
                      :color="stage?.color || 'primary'"
                      append-icon="tabler-chevron-down"
                      aria-label="المرحلة"
                    >
                      {{ stage?.label ?? '—' }}
                    </VBtn>
                  </template>
                  <VList density="compact">
                    <VListItem
                      v-for="s in statuses"
                      :key="s.id"
                      :title="s.label"
                      :active="s.id === stage?.id"
                      @click="setStage(s.id)"
                    />
                  </VList>
                </VMenu>
                <div
                  v-if="form.errors.lead_status_id"
                  class="text-error text-caption mt-1"
                >
                  {{ form.errors.lead_status_id }}
                </div>
              </div>
            </li>
            <li>
              <span class="cad-dot"><VIcon
                icon="tabler-antenna-bars-5"
                size="14"
              /></span>
              <div class="flex-grow-1 min-w-0">
                <div class="text-caption text-medium-emphasis mb-1">
                  الأولوية
                </div>
                <VSelect
                  :model-value="priority"
                  :items="priorities ?? []"
                  density="compact"
                  placeholder="—"
                  aria-label="الأولوية"
                  clearable
                  hide-details="auto"
                  :loading="patching === 'priority'"
                  :disabled="!!patching"
                  :error-messages="patchErrors.priority"
                  @update:model-value="patchClient('classification', 'priority', $event)"
                />
              </div>
            </li>
            <li>
              <span class="cad-dot"><VIcon
                icon="tabler-users"
                size="14"
              /></span>
              <div class="flex-grow-1 min-w-0">
                <div class="text-caption text-medium-emphasis mb-1">
                  المسؤول
                </div>
                <VMenu v-if="users?.length" location="bottom" :close-on-content-click="false">
                  <template #activator="{ props: menuProps }">
                    <VBtn
                      v-bind="menuProps"
                      block
                      variant="outlined"
                      color="secondary"
                      class="justify-space-between"
                      append-icon="tabler-chevron-down"
                      aria-label="المسؤول"
                      :loading="patching === 'assigned_to'"
                      :disabled="!!patching || !canAssign"
                    >
                      <span class="text-truncate">{{ users.find(u => u.id === assignedTo)?.name || 'غير مسند' }}<template v-if="helperIds?.length"> <bdi dir="ltr">+{{ helperIds.length }}</bdi></template></span>
                    </VBtn>
                  </template>
                  <template #default="{ isActive }">
                    <AssigneePicker
                      :users="users"
                      :model-value="assigneeIds(assignedTo, helperIds)"
                      @save="(ids) => { isActive.value = false; patchClient('assign', 'assigned_to', ids) }"
                    />
                  </template>
                </VMenu>
                <div v-if="patchErrors.assigned_to || patchErrors.helper_ids" class="text-caption text-error" role="alert">
                  {{ patchErrors.assigned_to || patchErrors.helper_ids }}
                </div>
                <div v-if="!users?.length">
                  —
                </div>
              </div>
            </li>
            <li>
              <span class="cad-dot"><VIcon
                icon="tabler-info-circle"
                size="14"
              /></span>
              <div class="flex-grow-1 min-w-0">
                <div class="text-caption text-medium-emphasis mb-1">
                  المصدر
                </div>
                <VSelect
                  :model-value="source"
                  :items="sources ?? []"
                  density="compact"
                  placeholder="—"
                  aria-label="المصدر"
                  clearable
                  hide-details="auto"
                  :loading="patching === 'source'"
                  :disabled="!!patching"
                  :error-messages="patchErrors.source"
                  @update:model-value="patchClient('classification', 'source', $event)"
                />
              </div>
            </li>
          </ul>
        </aside>
      </div>

      <VDivider />

      <footer class="d-flex flex-wrap align-center gap-2 px-4 py-2">
        <VBtn
          color="primary"
          variant="elevated"
          class="flex-grow-1"
          prepend-icon="tabler-device-floppy"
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
          color="secondary"
          @click="open = false"
        >
          إلغاء
        </VBtn>
      </footer>
    </VCard>
  </VDialog>
</template>

<style scoped>
.cad-body {
  display: flex;
  flex: 1;
  min-block-size: 0;
}

.cad-main,
.cad-side {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  overflow-y: auto;
  padding: 1rem;
}

.cad-main {
  flex: 1;
  min-inline-size: 0;
}

.cad-side {
  overflow-x: hidden;
  flex: 0 0 19rem;
  border-inline-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.03);
}

/* Vuetify لا يعرّف min-w-0: بدونها الاسم الطويل يوسّع العمود */
.min-w-0 {
  min-inline-size: 0;
}

/* يلف الاسم الطويل رغم قاعدة RTL العامة التي تمنع كسر الكلمات */
.cad-side .cad-name {
  min-inline-size: 0;
  overflow-wrap: anywhere !important;
}

/* الأقسام لا تنضغط داخل العمود القابل للتمرير */
.cad-main > *,
.cad-side > * {
  flex-shrink: 0;
}

.cad-label {
  display: flex;
  justify-content: space-between;
  margin-block-end: 0.375rem;
  font-size: 0.8125rem;
  font-weight: 600;
}

.cad-segment,
.cad-tiles {
  display: grid;
  gap: 0.375rem;
}

.cad-segment {
  grid-auto-columns: 1fr;
  grid-auto-flow: column;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  padding: 0.25rem;
}

.cad-segment button {
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 8px;
  font-size: 0.875rem;
  font-weight: 600;
  gap: 0.375rem;
  min-block-size: 2.25rem;
  opacity: 0.65;
}

.cad-segment button[aria-pressed="true"] {
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-primary), 0.35), 0 1px 3px rgba(0, 0, 0, 12%);
  opacity: 1;
}

.cad-tiles {
  grid-template-columns: repeat(4, 1fr);
}

.cad-tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  font-size: 0.75rem;
  font-weight: 600;
  gap: 0.375rem;
  line-height: 1.3;
  padding-block: 0.625rem;
  padding-inline: 0.25rem;
  transition: border-color 0.15s, background-color 0.15s;
}

.cad-tile:hover {
  border-color: rgba(var(--v-theme-primary), 0.4);
}

.cad-tile[aria-pressed="true"] {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}

.cad-tile-icon,
.cad-dot {
  display: inline-flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  block-size: 1.75rem;
  inline-size: 1.75rem;
}

.cad-tile-icon {
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.cad-tile[aria-pressed="true"] .cad-tile-icon {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}

.cad-segment button:focus-visible,
.cad-tile:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}

.cad-timeline {
  padding: 0;
  list-style: none;
}

.cad-timeline li {
  position: relative;
  display: flex;
  gap: 0.75rem;
  padding-block-end: 1rem;
}

.cad-timeline li:not(:last-child)::before {
  position: absolute;
  background: rgba(var(--v-border-color), var(--v-border-opacity));
  content: "";
  inline-size: 1px;
  inset-block: 1.75rem 0;
  inset-inline-start: 0.875rem;
}

.cad-dot {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 50%;
  background: rgb(var(--v-theme-surface));
}

@media (max-width: 599px) {
  .cad-body {
    flex-direction: column;
    overflow-y: auto;
  }

  .cad-main,
  .cad-side {
    flex: 0 0 auto;
    overflow: visible;
  }

  .cad-side {
    border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    border-inline-start: 0;
  }
}
</style>
