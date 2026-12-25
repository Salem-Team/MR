<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'
import AssigneePicker from '@/components/AssigneePicker.vue'
import { assigneeIds, assigneePayload } from '@/utils/assignees'
import { toPickerDateTime } from '@/utils/date'
import { dialCountries, fullPhone, splitPhone } from '@/utils/dialCodes'
import type { ClientForm, ClientFormField } from '@/utils/clientForm'

const props = withDefaults(defineProps<{
  /** الخطوات والحقول من إعدادات CRM */
  client_form: ClientForm
  /** وجوده يحوّل الفورم إلى وضع التعديل */
  client?: Record<string, any> | null
  branches?: Array<{ id: number; name: string; code?: string | null }>
  lead_statuses?: Array<{ id: number; name: string; label: string; is_default?: boolean; key?: string; sub_statuses?: Array<{ id: number; name: string }> }>
  sales_users?: Array<{ id: number; name: string; is_sales?: boolean }>
  crm_options?: Record<'lead_source' | 'loss_reason' | 'priority' | 'unit_type' | 'unit_finishing', string[]> & { area?: string[] }
  branch_selection_locked?: boolean
  locked_branch_id?: number | null
  default_assignee_id?: number | null
  can_helpers?: boolean
}>(), {
  client: null,
  branches: () => [],
  lead_statuses: () => [],
  sales_users: () => [],
  branch_selection_locked: false,
  locked_branch_id: null,
  default_assignee_id: null,
  can_helpers: false,
})

const emit = defineEmits<{ close: [] }>()

const client = props.client

function close() {
  if (!client)
    return emit('close')

  // إزالة ?edit من الرابط تُغلق الفورم وتبقي الصفحة كما هي
  const url = new URL(window.location.href)

  url.searchParams.delete('edit')
  router.visit(url, { only: ['edit_form'], preserveState: true, preserveScroll: true, replace: true })
}

const isLostStage = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.key === 'lost')

const form = useForm({
  branch_id: props.locked_branch_id ?? (client ? client.branch_id : props.branches[0]?.id) ?? null as number | null,
  name: client?.name ?? '',
  phone: client?.phone ?? '',
  email: client?.email ?? '',
  status: client?.status ?? 'active',
  notes: client?.notes ?? '',
  unit_type: client?.unit_type ?? '',
  unit_location: client?.unit_location ?? '',
  unit_finishing: client?.unit_finishing ?? '',
  unit_area: client?.unit_area ?? '',
  lead_status_id: (client ? client.lead_status_id : props.lead_statuses.find(s => s.is_default)?.id) ?? null as number | null,
  lead_sub_status_id: client?.lead_sub_status_id ?? null as number | null,
  loss_reason: client?.loss_reason ?? '',
  source: client?.source ?? null as string | null,
  priority: client?.priority ?? null as string | null,
  assigned_to: client ? client.assigned_to : props.default_assignee_id,
  helper_ids: (client?.helper_ids ?? []) as number[],
  custom_fields: Object.fromEntries(props.client_form.fields.filter(f => f.custom && f.visible)
    .map(f => [f.key, client?.custom_fields?.[f.key] ?? (f.type === 'switch' ? false : '')])) as Record<string, any>,
  // يُرسل في التعديل فقط: غيابه من طلب التحديث يمسح الموعد
  // حساب البوابة عند الإنشاء فقط — المالك طلب ألا يُزال هذا الخيار أبداً
  ...(client
    ? { follow_up_at: toPickerDateTime(client.follow_up_at), portal_password: '', portal_password_confirmation: '' }
    : { create_portal_account: false, portal_force_password_change: true, portal_password: '', portal_password_confirmation: '' }),
})

const latinDigits = (v: string) => v.replace(/[٠-٩]/g, d => String(d.charCodeAt(0) - 0x0660))

const savedPhone = splitPhone(client?.phone)
const dialCode = ref(savedPhone.code)
const localPhone = ref(savedPhone.local)
watch([dialCode, localPhone], () => { form.phone = fullPhone(dialCode.value, localPhone.value) })
const country = computed(() => dialCountries.find(c => c.value === dialCode.value))

// الرقم لا يتجاوز عدد أرقام الدولة (طول المثال بدون صفر البداية، +1 لو كُتب الصفر). المكتوب بـ + أو 00 دولي فلا يُقيّد.
watch([localPhone, dialCode], () => {
  const raw = latinDigits(localPhone.value)
  if (/^\s*(\+|00)/.test(raw))
    return
  const digits = raw.replace(/\D/g, '')
  const max = (country.value?.example.replace(/\D/g, '').length ?? 15) + (digits.startsWith('0') ? 1 : 0)
  const limited = digits.slice(0, max)
  if (limited !== localPhone.value)
    localPhone.value = limited
})

const subStatuses = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.sub_statuses ?? [])
watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

// القيمة المخزنة 'حملة' تُعرض «حملات إعلانية»؛ وقيمة العميل الحالية تبقى قابلة للاختيار حتى لو عُطلت
function optionItems(names: string[] = [], current?: string | null) {
  return [...new Set([...names, ...(current ? [current] : [])])].map(v => ({ title: v === 'حملة' ? 'حملات إعلانية' : v, value: v }))
}
const sourceOptions = optionItems(props.crm_options?.lead_source, client?.source)
const priorityOptions = optionItems(props.crm_options?.priority, client?.priority)
const page = usePage<{ areas?: string[] }>()
const locationOptions = computed(() => optionItems(props.crm_options?.area ?? page.props.areas ?? [], form.unit_location || null).map(o => o.value))

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'عميل محتمل', value: 'prospect' },
]

const branchOptions = computed(() => props.branches.map(branch => ({
  title: branch.code ? `${branch.name} (${branch.code})` : branch.name,
  value: branch.id,
})))

const assigneeNames = computed(() => assigneeIds(form.assigned_to, form.helper_ids)
  .map(id => props.sales_users.find(u => u.id === id)?.name ?? `موظف #${id}`).join('، '))

// اختيار «مسؤول المبيعات» من المبيعات فقط (مع المسند حالياً)؛ وبدون أي دور مبيعات تبقى القائمة كاملة
const salesOptions = computed(() => {
  if (!props.sales_users.some(u => u.is_sales))
    return props.sales_users
  const chosen = assigneeIds(form.assigned_to, form.helper_ids)

  return props.sales_users.filter(u => u.is_sales || chosen.includes(u.id))
})

const visibleFields = props.client_form.fields.filter(f => f.visible && (client || f.key !== 'follow_up_at'))
// خطوة بلا حقول ظاهرة لا تُعرض
const steps = props.client_form.steps
  .map(s => ({ title: s.title, fields: visibleFields.filter(f => f.step === s.key) }))
  .filter(s => s.fields.length)
const titles = [...steps.map(s => s.title), ...(props.client_form.review ? ['المراجعة'] : [])]
const REVIEW = steps.length
const LAST = titles.length - 1
const step = ref(0)

const labelOf = (f: ClientFormField) => `${f.label}${f.required ? ' *' : ''}`
const bag = (f: ClientFormField): Record<string, any> => f.custom ? form.custom_fields : form
const errorOf = (f: ClientFormField) => (form.errors as Record<string, string>)[f.custom ? `custom_fields.${f.key}` : f.key] || missing.value[f.key]

// حقول الطلب التابعة لحقل واحد في الفورم: للرجوع لأول خطأ يرجعه السيرفر
const companions: Record<string, string[]> = {
  lead_status_id: ['lead_sub_status_id', 'loss_reason'],
  assigned_to: ['helper_ids'],
  portal: ['create_portal_account', 'portal_password', 'portal_password_confirmation'],
}

function itemsOf(f: ClientFormField): any[] {
  switch (f.key) {
    case 'unit_type': return optionItems(props.crm_options?.unit_type, client?.unit_type).map(o => o.value)
    case 'unit_finishing': return optionItems(props.crm_options?.unit_finishing, client?.unit_finishing).map(o => o.value)
    case 'unit_location': return locationOptions.value
    case 'source': return sourceOptions
    case 'priority': return priorityOptions
    case 'status': return statusOptions
    default: return optionItems(f.options, client?.custom_fields?.[f.key])
  }
}

function titleOf(items: Array<{ title: string; value: unknown }>, value: unknown) {
  return items.find(i => i.value === value)?.title ?? value
}

function reviewRows(f: ClientFormField): Array<[string, unknown]> {
  switch (f.key) {
    case 'lead_status_id': return [
      [f.label, props.lead_statuses.find(s => s.id === form.lead_status_id)?.label],
      ['الحالة الفرعية', subStatuses.value.find(s => s.id === form.lead_sub_status_id)?.name],
      ['سبب الخسارة', isLostStage.value ? form.loss_reason : ''],
    ]
    case 'branch_id': return [[f.label, titleOf(branchOptions.value, form.branch_id)]]
    case 'assigned_to': return [[f.label, assigneeNames.value]]
    case 'portal': return [[f.label, (form as any).create_portal_account ? 'مفعّل' : '']]
  }
  const value = bag(f)[f.key]
  if (f.type === 'switch')
    return [[f.label, value ? 'نعم' : '']]

  return [[f.label, f.type === 'select' ? titleOf(itemsOf(f), value) : value]]
}

const review = computed(() => steps.map((s, i) => ({ step: i, title: s.title, rows: s.fields.flatMap(reviewRows).filter(([, v]) => v) })))

const missing = ref<Record<string, string>>({})

/** يرجع true لو كل الحقول الإجبارية في الخطوة الحالية مكتملة. */
function checkStep() {
  missing.value = Object.fromEntries((steps[step.value]?.fields ?? [])
    .filter(f => f.required && !String(bag(f)[f.key] ?? '').trim())
    .map(f => [f.key, `حقل ${f.label} مطلوب`]))

  return !Object.keys(missing.value).length
}

function submit() {
  if (!checkStep())
    return
  if (step.value < LAST) {
    step.value++

    return
  }

  form.submit(client ? 'put' : 'post', client ? `/leads/${client.id}` : '/leads', {
    preserveScroll: true,
    onError: (errors) => {
      const keys = Object.keys(errors).map(k => k.replace('custom_fields.', '').split('.')[0])
      const bad = steps.findIndex(s => s.fields.some(f => [f.key, ...(companions[f.key] ?? [])].some(k => keys.includes(k))))
      if (bad >= 0)
        step.value = bad
    },
  })
}
</script>

<template>
  <VDialog :model-value="true" max-width="720" scrollable persistent no-click-animation class="client-wizard-overlay" @click:outside="close" @keydown.esc="close">
    <VCard tag="form" class="client-wizard" dir="rtl" novalidate @submit.prevent="submit">
      <div class="d-flex align-start gap-3 pa-4 pa-sm-6">
        <div class="flex-grow-1">
          <h2 class="text-h6 font-weight-bold mb-1">
            {{ client ? 'تعديل العميل' : 'عميل جديد' }}
          </h2>
          <p class="text-body-2 text-medium-emphasis mb-0">
            {{ client ? client.name : 'جهّز العميل لفريق المبيعات.' }}
          </p>
        </div>
        <VBtn icon="tabler-x" variant="outlined" color="secondary" size="small" rounded="lg" aria-label="إغلاق" @click="close" />
      </div>
      <VDivider />

      <VCardText class="pa-4 pa-sm-6">
        <div class="wizard-steps mb-5">
          <button
            v-for="(title, i) in titles"
            :key="i"
            type="button"
            class="wizard-step"
            :class="{ 'wizard-step--active': i === step }"
            :disabled="!client && i > step"
            :aria-current="i === step ? 'step' : undefined"
            @click="step = i"
          >
            <VIcon :icon="i < step ? 'tabler-circle-check' : i === step ? 'tabler-circle-dot' : 'tabler-circle'" size="16" />
            {{ title }}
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
          <template v-for="f in s.fields" :key="f.key">
            <template v-if="f.key === 'portal' && client">
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="(form as any).portal_password"
                  label="كلمة مرور دخول العميل (اختياري)"
                  type="password"
                  autocomplete="new-password"
                  placeholder="اتركه فارغاً إن لم ترغب بالتغيير"
                  hint="تُنشئ حساب الدخول إن لم يوجد: بالبريد، أو برقم الهاتف لو البريد فارغ"
                  persistent-hint
                  :error-messages="(form.errors as any).portal_password"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="(form as any).portal_password_confirmation"
                  label="تأكيد كلمة المرور"
                  type="password"
                  autocomplete="new-password"
                  :error-messages="(form.errors as any).portal_password_confirmation"
                />
              </VCol>
            </template>
            <template v-else-if="f.key === 'portal'">
              <VCol cols="12">
                <VSwitch
                  v-model="(form as any).create_portal_account"
                  color="primary"
                  :label="f.label"
                  hint="يُنشأ مستخدم بدور «عميل» ويدخل بالبريد الإلكتروني، أو برقم الهاتف لو البريد فارغ"
                  persistent-hint
                  :error-messages="(form.errors as any).create_portal_account"
                />
              </VCol>
              <template v-if="(form as any).create_portal_account">
                <VCol cols="12">
                  <VSwitch
                    v-model="(form as any).portal_force_password_change"
                    color="primary"
                    label="إجبار العميل على تغيير كلمة المرور عند أول تسجيل دخول"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="(form as any).portal_password"
                    label="كلمة المرور *"
                    type="password"
                    autocomplete="new-password"
                    placeholder="8 أحرف على الأقل، حرف كبير وصغير ورقم"
                    :error-messages="(form.errors as any).portal_password"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="(form as any).portal_password_confirmation"
                    label="تأكيد كلمة المرور *"
                    type="password"
                    autocomplete="new-password"
                    :error-messages="(form.errors as any).portal_password_confirmation"
                  />
                </VCol>
              </template>
            </template>
            <VCol v-else cols="12" :md="f.half ? 6 : 12">
              <AppTextField
                v-if="f.key === 'phone'"
                v-model="localPhone"
                class="phone-field"
                type="tel"
                :label="labelOf(f)"
                :placeholder="country?.example"
                :error-messages="errorOf(f)"
              >
                <template #prepend-inner>
                  <VMenu max-height="320">
                    <template #activator="{ props: menu }">
                      <button v-bind="menu" type="button" class="phone-country" :aria-label="`كود الدولة: ${country?.title}`" @click.stop @mousedown.stop>
                        <img :src="country?.flag" alt="" width="24" height="16">
                        <VIcon icon="tabler-chevron-down" size="16" />
                      </button>
                    </template>
                    <VList density="compact">
                      <VListItem v-for="c in dialCountries" :key="c.value" :title="c.title" :active="c.value === dialCode" @click="dialCode = c.value">
                        <template #prepend>
                          <img :src="c.flag" alt="" width="24" height="16" class="me-3">
                        </template>
                      </VListItem>
                    </VList>
                  </VMenu>
                  <span class="phone-code text-body-2 text-medium-emphasis"><bdi dir="ltr">{{ dialCode }}</bdi></span>
                </template>
              </AppTextField>
              <AppSelect
                v-else-if="f.key === 'lead_status_id'"
                v-model="form.lead_status_id"
                :label="labelOf(f)"
                :items="props.lead_statuses"
                item-title="label"
                item-value="id"
                clearable
                :error-messages="errorOf(f)"
              />
              <AppSelect
                v-else-if="f.key === 'branch_id'"
                v-model="form.branch_id"
                :label="labelOf(f)"
                placeholder="اختر الفرع"
                :items="branchOptions"
                :disabled="props.branch_selection_locked"
                :hint="props.branch_selection_locked ? 'مقفل حسب صلاحياتك كمدير فرع' : ''"
                :persistent-hint="Boolean(props.branch_selection_locked)"
                :error-messages="errorOf(f)"
              />
              <VMenu v-else-if="f.key === 'assigned_to'" location="bottom" :close-on-content-click="false">
                <template #activator="{ props: menuProps }">
                  <AppTextField
                    v-bind="menuProps"
                    :model-value="assigneeNames"
                    :label="labelOf(f)"
                    placeholder="غير مسند"
                    append-inner-icon="tabler-chevron-down"
                    readonly
                    :error-messages="errorOf(f) || Object.entries(form.errors).find(([k]) => k.startsWith('helper_ids'))?.[1]"
                  />
                </template>
                <template #default="{ isActive }">
                  <AssigneePicker
                    :users="salesOptions"
                    :model-value="assigneeIds(form.assigned_to, props.can_helpers ? form.helper_ids : [])"
                    :single="!props.can_helpers"
                    @save="(ids) => { isActive.value = false; Object.assign(form, assigneePayload(ids)) }"
                  />
                </template>
              </VMenu>
              <AppDateTimePicker
                v-else-if="f.type === 'datetime' || f.type === 'date'"
                v-model="bag(f)[f.key]"
                :label="labelOf(f)"
                :config="{ enableTime: f.type === 'datetime' }"
                clearable
                :error-messages="errorOf(f)"
              />
              <AppCombobox
                v-else-if="f.type === 'combobox'"
                v-model="bag(f)[f.key]"
                :label="labelOf(f)"
                :items="itemsOf(f)"
                clearable
                :error-messages="errorOf(f)"
              />
              <AppSelect
                v-else-if="f.type === 'select'"
                v-model="bag(f)[f.key]"
                :label="labelOf(f)"
                :items="itemsOf(f)"
                :clearable="f.key !== 'status'"
                :error-messages="errorOf(f)"
              />
              <AppTextarea
                v-else-if="f.type === 'textarea'"
                v-model="bag(f)[f.key]"
                :label="labelOf(f)"
                rows="4"
                :error-messages="errorOf(f)"
              />
              <VSwitch
                v-else-if="f.type === 'switch'"
                v-model="bag(f)[f.key]"
                color="primary"
                :label="f.label"
                :error-messages="errorOf(f)"
              />
              <!-- الرقم نص بلوحة أرقام: type=number يخفي القيم القديمة مثل «173+100» -->
              <AppTextField
                v-else-if="f.type === 'number'"
                :model-value="bag(f)[f.key]"
                inputmode="decimal"
                :label="labelOf(f)"
                :error-messages="errorOf(f)"
                @update:model-value="(v: string) => { bag(f)[f.key] = latinDigits(v ?? '') }"
              />
              <AppTextField
                v-else
                v-model="bag(f)[f.key]"
                :type="f.type === 'email' ? 'email' : 'text'"
                :dir="f.type === 'email' ? 'ltr' : undefined"
                :label="labelOf(f)"
                :placeholder="f.type === 'email' ? 'name@example.com' : f.key === 'name' ? `أدخل ${f.label}` : undefined"
                :error-messages="errorOf(f)"
              />
            </VCol>
            <VCol v-if="f.key === 'lead_status_id' && subStatuses.length" cols="12">
              <AppSelect
                v-model="form.lead_sub_status_id"
                label="الحالة الفرعية (اختياري)"
                :items="subStatuses"
                item-title="name"
                item-value="id"
                clearable
                :error-messages="form.errors.lead_sub_status_id"
              />
            </VCol>
            <VCol v-if="f.key === 'lead_status_id' && isLostStage" cols="12">
              <AppCombobox
                v-model="form.loss_reason"
                label="سبب الخسارة"
                :items="props.crm_options?.loss_reason ?? []"
                placeholder="اختر سببًا أو اكتبه"
                clearable
                :error-messages="form.errors.loss_reason"
              />
            </VCol>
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
      </VCardText>

      <VDivider />
      <div class="wizard-footer d-flex align-center gap-2 pa-4">
        <VBtn v-if="step" variant="text" color="secondary" @click="step--">
          رجوع
        </VBtn>
        <VBtn v-else variant="text" color="secondary" @click="close">
          إلغاء
        </VBtn>
        <VSpacer />
        <VBtn type="submit" color="primary" :loading="form.processing">
          {{ step === LAST ? (client ? 'حفظ التغييرات' : 'حفظ العميل') : 'متابعة' }}
        </VBtn>
      </div>
    </VCard>
  </VDialog>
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

.phone-field :deep(input) {
  direction: ltr;
  text-align: left;
}

/* ثلاثة أجزاء منفصلة: العلم ثم كود الدولة ثم الرقم */
.phone-field :deep(.v-field) {
  overflow: hidden;
  padding-inline-start: 0;
}

.phone-field :deep(.v-field__prepend-inner) {
  align-items: stretch;
  align-self: stretch;
  padding-block: 0;
}

.phone-country {
  display: flex;
  align-items: center;
  background: rgba(var(--v-theme-on-surface), 0.08);
  border-inline-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  cursor: pointer;
  gap: 6px;
  padding-inline: 12px;
}

.phone-code {
  display: flex;
  align-items: center;
  border-inline-end: 1px solid rgba(var(--v-theme-on-surface), 0.24);
  padding-inline: 12px;
}

.wizard-footer {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.wizard-value {
  min-inline-size: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
  text-align: end;
}
</style>

<style lang="scss">
.client-wizard-overlay > .v-overlay__scrim {
  backdrop-filter: blur(6px);
}
</style>
