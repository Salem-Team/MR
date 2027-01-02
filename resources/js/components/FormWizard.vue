<script setup lang="ts">
// نافذة فورم بخطوات وحقول من الإعدادات. الأنواع العامة تُرسم هنا، والخاصة عبر slot باسم نوع الحقل.
import { computed, ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import type { ClientForm, ClientFormField } from '@/utils/clientForm'

const props = defineProps<{
  definition: ClientForm
  /** useForm الخاص بالنافذة، وفيه custom_fields */
  form: any
  editing: boolean
  title: string
  subtitle?: string
  submitLabel: string
  /** اختيارات القائمة لحقل */
  items: (f: ClientFormField) => any[]
  /** سطور المراجعة لحقل خاص؛ undefined = العرض العام */
  rows?: (f: ClientFormField) => Array<[string, unknown]> | undefined
  /** سطور مراجعة لحقول خارج التعريف، تظهر مع الخطوة الأولى */
  extraRows?: Array<[string, unknown]>
  /** حقول الطلب التابعة لحقل واحد في الفورم: للرجوع لأول خطأ يرجعه السيرفر */
  companions?: Record<string, string[]>
  /** الحفظ من أي خطوة طالما الإجباري في الخطوات التالية مكتمل */
  quickSave?: boolean
}>()

const emit = defineEmits<{ close: []; submit: [onError: (errors: Record<string, string>) => void] }>()

// خطوة بلا حقول ظاهرة لا تُعرض
const steps = props.definition.steps
  .map(s => ({ title: s.title, fields: props.definition.fields.filter(f => f.step === s.key && f.visible && (props.editing || !f.edit_only)) }))
  .filter(s => s.fields.length)
const titles = [...steps.map(s => s.title), ...(props.definition.review ? ['المراجعة'] : [])]
const REVIEW = steps.length
const LAST = titles.length - 1
const step = ref(0)

const latinDigits = (v: string) => v.replace(/[٠-٩]/g, d => String(d.charCodeAt(0) - 0x0660))
const missing = ref<Record<string, string>>({})
const bag = (f: ClientFormField): Record<string, any> => f.custom ? props.form.custom_fields : props.form
/** المفتاح قد يكون متداخلاً مثل budget.fees */
const valueOf = (f: ClientFormField) => f.key.split('.').reduce<any>((o, k) => o?.[k], bag(f))
const label = (f: ClientFormField) => `${f.label}${f.required ? ' *' : ''}`
const error = (f: ClientFormField): string | undefined => props.form.errors[f.custom ? `custom_fields.${f.key}` : f.key]
  || (String(valueOf(f) ?? '').trim() ? undefined : missing.value[f.key])

function reviewRows(f: ClientFormField): Array<[string, unknown]> {
  const special = props.rows?.(f)
  if (special)
    return special
  const value = valueOf(f)
  if (f.type === 'switch')
    return [[f.label, value ? 'نعم' : '']]

  return [[f.label, f.type === 'select' ? props.items(f).find(i => i.value === value)?.title ?? value : value]]
}

const review = computed(() => steps.map((s, i) => ({ step: i, title: s.title, rows: [...s.fields.flatMap(reviewRows), ...(i === 0 ? props.extraRows ?? [] : [])].filter(([, v]) => v) })))

/** يرجع true لو كل الحقول الإجبارية في الخطوة الحالية مكتملة. */
function checkStep() {
  missing.value = Object.fromEntries((steps[step.value]?.fields ?? [])
    .filter(f => f.required && !String(valueOf(f) ?? '').trim())
    .map(f => [f.key, `حقل ${f.label} مطلوب`]))

  return !Object.keys(missing.value).length
}

const canSave = computed(() => step.value === LAST || (!!props.quickSave && !props.definition.review
  && steps.slice(step.value + 1).every(s => s.fields.every(f => !f.required || String(valueOf(f) ?? '').trim()))))

function next(advance = !canSave.value) {
  if (!checkStep())
    return
  if (advance) {
    step.value++

    return
  }

  emit('submit', (errors) => {
    const keys = Object.keys(errors).map(k => k.replace('custom_fields.', ''))
    const bad = steps.findIndex(s => s.fields.some(f => [f.key, ...(props.companions?.[f.key] ?? [])].some(k => keys.some(e => e === k || e.startsWith(`${k}.`)))))
    if (bad >= 0)
      step.value = bad
  })
}
</script>

<template>
  <FormDialogShell
    :title="title"
    :subtitle="subtitle"
    :submit-label="canSave ? submitLabel : 'متابعة'"
    :loading="form.processing"
    @close="emit('close')"
    @submit="next()"
  >
    <div v-if="titles.length > 1" class="wizard-steps mb-5">
      <button
        v-for="(name, i) in titles"
        :key="i"
        type="button"
        class="wizard-step"
        :class="{ 'wizard-step--active': i === step }"
        :disabled="!editing && !canSave && i > step"
        :aria-current="i === step ? 'step' : undefined"
        @click="step = i"
      >
        <VIcon :icon="i < step ? 'tabler-circle-check' : i === step ? 'tabler-circle-dot' : 'tabler-circle'" size="16" />
        {{ name }}
      </button>
    </div>

    <FormFeedbackSummary
      :inertia-form="form"
      form-scoped
      title="تعذّر الحفظ — يوجد خطأ في أحد الحقول"
      prepend-icon="tabler-alert-triangle"
      :max-items="12"
    />

    <VRow v-for="(s, i) in steps" v-show="step === i" :key="i" dense>
      <slot v-if="i === 0" name="first-step" />
      <template v-for="f in s.fields" :key="f.key">
        <slot :name="f.type" :f="f" :label="label(f)" :error="error(f)">
          <VCol cols="12" :md="f.half ? 6 : 12">
            <AppDateTimePicker
              v-if="f.type === 'datetime' || f.type === 'date'"
              v-model="bag(f)[f.key]"
              :label="label(f)"
              :config="{ enableTime: f.type === 'datetime' }"
              clearable
              :error-messages="error(f)"
            />
            <AppCombobox
              v-else-if="f.type === 'combobox'"
              v-model="bag(f)[f.key]"
              :label="label(f)"
              :items="items(f)"
              clearable
              :error-messages="error(f)"
            />
            <AppSelect
              v-else-if="f.type === 'select'"
              v-model="bag(f)[f.key]"
              :label="label(f)"
              :items="items(f)"
              :clearable="f.key !== 'status'"
              :error-messages="error(f)"
            />
            <AppTextarea
              v-else-if="f.type === 'textarea'"
              v-model="bag(f)[f.key]"
              :label="label(f)"
              rows="4"
              :error-messages="error(f)"
            />
            <VSwitch
              v-else-if="f.type === 'switch'"
              v-model="bag(f)[f.key]"
              color="primary"
              :label="f.label"
              :error-messages="error(f)"
            />
            <!-- الرقم نص بلوحة أرقام: type=number يخفي القيم القديمة مثل «173+100» -->
            <AppTextField
              v-else-if="f.type === 'number'"
              :model-value="bag(f)[f.key]"
              inputmode="decimal"
              :label="label(f)"
              :error-messages="error(f)"
              @update:model-value="(v: string) => { bag(f)[f.key] = latinDigits(v ?? '') }"
            />
            <AppTextField
              v-else
              v-model="bag(f)[f.key]"
              :type="f.type === 'email' ? 'email' : 'text'"
              :dir="f.type === 'email' ? 'ltr' : undefined"
              :label="label(f)"
              :placeholder="f.type === 'email' ? 'name@example.com' : f.key === 'name' ? `أدخل ${f.label}` : undefined"
              :error-messages="error(f)"
            />
          </VCol>
        </slot>
      </template>
    </VRow>
    <div v-if="step === REVIEW" class="d-flex flex-column gap-3">
      <VCard v-for="section in review" :key="section.step" variant="outlined">
        <VCardText>
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-subtitle-2 text-medium-emphasis">{{ section.title }}</span>
            <VBtn variant="text" size="small" @click="step = section.step">
              تعديل
            </VBtn>
          </div>
          <div v-for="[label, value] in section.rows" :key="label" class="d-flex justify-space-between gap-4 py-1">
            <span class="text-body-2 text-medium-emphasis flex-shrink-0">{{ label }}</span>
            <span class="text-body-2 font-weight-medium wizard-value" dir="auto">{{ value }}</span>
          </div>
          <div v-if="!section.rows.length" class="text-body-2 text-disabled">
            لم تُضف
          </div>
        </VCardText>
      </VCard>
    </div>

    <template #footer-start>
      <VBtn v-if="step" variant="text" color="secondary" @click="step--">
        رجوع
      </VBtn>
      <VBtn v-else variant="text" color="secondary" @click="emit('close')">
        إلغاء
      </VBtn>
    </template>
    <template v-if="canSave && step < LAST" #footer-extra>
      <VBtn variant="tonal" @click="next(true)">
        {{ titles[step + 1] }}
      </VBtn>
    </template>
  </FormDialogShell>
</template>

<style scoped lang="scss">
.wizard-steps {
  display: flex;
  gap: 4px;
  overflow-x: auto;
}

.wizard-step {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  border-radius: 8px;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.8125rem;
  gap: 6px;
  padding-block: 8px;
  padding-inline: 10px;

  &:not(:disabled) {
    cursor: pointer;
  }

  &--active {
    background: rgba(var(--v-theme-primary), 0.1);
    color: rgb(var(--v-theme-primary));
    font-weight: 700;
  }
}

.wizard-value {
  min-inline-size: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
  text-align: end;
}
</style>
