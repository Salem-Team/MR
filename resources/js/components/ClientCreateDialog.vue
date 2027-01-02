<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3'
import { costTypeItems, entryItems } from '@/utils/journeyEntry'
import { computed, ref, watch } from 'vue'
import FormWizard from '@/components/FormWizard.vue'
import AssigneePicker from '@/components/AssigneePicker.vue'
import { assigneeIds, assigneePayload } from '@/utils/assignees'
import { toPickerDateTime } from '@/utils/date'
import { dialCountries, fullPhone, splitPhone } from '@/utils/dialCodes'
import { customInitial } from '@/utils/clientForm'
import type { ClientForm, ClientFormField } from '@/utils/clientForm'

const props = withDefaults(defineProps<{
  /** الخطوات والحقول من إعدادات CRM */
  client_form: ClientForm
  /** فتحت من صفحة «عميل محتمل»: يحفظ بقواعد فورم الليد */
  lead?: boolean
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

const journeyEntries = [{ title: 'مفيش حاجة', value: null }, ...entryItems]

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
  custom_fields: customInitial(props.client_form, client?.custom_fields),
  // يُرسل في التعديل فقط: غيابه من طلب التحديث يمسح الموعد
  // حساب البوابة عند الإنشاء فقط — المالك طلب ألا يُزال هذا الخيار أبداً
  ...(client
    ? { follow_up_at: toPickerDateTime(client.follow_up_at), portal_password: '', portal_password_confirmation: '' }
    : { journey_entry: null as string | null, journey_cost_type: null as string | null, create_portal_account: false, portal_force_password_change: true, portal_password: '', portal_password_confirmation: '' }),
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

// حقول «العميل معاه إيه؟» خارج تعريف الفورم، فتضاف للمراجعة يدوياً
const journeyRows = computed<Array<[string, unknown]>>(() => {
  const { journey_entry: entry, journey_cost_type: cost } = form as any

  return entry
    ? [['العميل معاه إيه؟', titleOf(entryItems, entry)], ['طريقة التسعير', entry === '2d3d' && cost ? titleOf(costTypeItems, cost) : '']]
    : []
})

function reviewRows(f: ClientFormField): Array<[string, unknown]> | undefined {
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
}

function submit(onError: (errors: Record<string, string>) => void) {
  form
    .transform(data => client || !props.lead ? data : { ...data, form: 'lead' })
    .submit(client ? 'put' : 'post', client ? `/leads/${client.id}` : '/leads', { preserveScroll: true, onError })
}
</script>

<template>
  <FormWizard
    :definition="client_form"
    :form="form"
    :editing="!!client"
    :title="client ? 'تعديل العميل' : lead ? 'عميل محتمل جديد' : 'عميل جديد'"
    :subtitle="client ? client.name : 'جهّز العميل لفريق المبيعات.'"
    :submit-label="client ? 'حفظ التغييرات' : 'حفظ العميل'"
    :items="itemsOf"
    :rows="reviewRows"
    :extra-rows="journeyRows"
    :companions="companions"
    @close="close"
    @submit="submit"
  >
    <template v-if="!client && can_helpers" #first-step>
      <VCol cols="12" md="6">
        <AppSelect v-model="(form as any).journey_entry" :items="journeyEntries" label="العميل معاه إيه؟" :error-messages="(form.errors as any).journey_entry" />
      </VCol>
      <VCol v-if="(form as any).journey_entry === '2d3d'" cols="12" md="6">
        <AppSelect v-model="(form as any).journey_cost_type" :items="costTypeItems" label="طريقة التسعير *" :error-messages="(form.errors as any).journey_cost_type" />
      </VCol>
    </template>
    <template #portal="{ f }">
      <template v-if="client">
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
      <template v-else>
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
    </template>
    <template #phone="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppTextField
          v-model="localPhone"
          class="phone-field"
          type="tel"
          :label="label"
          :placeholder="country?.example"
          :error-messages="error"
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
      </VCol>
    </template>
    <template #stage="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppSelect
          v-model="form.lead_status_id"
          :label="label"
          :items="props.lead_statuses"
          item-title="label"
          item-value="id"
          clearable
          :error-messages="error"
        />
      </VCol>
      <VCol v-if="subStatuses.length" cols="12">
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
      <VCol v-if="isLostStage" cols="12">
        <AppCombobox
          v-model="form.loss_reason"
          label="سبب الخسارة *"
          :items="props.crm_options?.loss_reason ?? []"
          placeholder="اختر سببًا أو اكتبه"
          clearable
          :error-messages="form.errors.loss_reason"
        />
      </VCol>
    </template>
    <template #branch="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppSelect
          v-model="form.branch_id"
          :label="label"
          placeholder="اختر الفرع"
          :items="branchOptions"
          :disabled="props.branch_selection_locked"
          :hint="props.branch_selection_locked ? 'مقفل حسب صلاحياتك كمدير فرع' : ''"
          :persistent-hint="Boolean(props.branch_selection_locked)"
          :error-messages="error"
        />
      </VCol>
    </template>
    <template #assignee="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <VMenu location="bottom" :close-on-content-click="false">
          <template #activator="{ props: menuProps }">
            <AppTextField
              v-bind="menuProps"
              :model-value="assigneeNames"
              :label="label"
              placeholder="غير مسند"
              append-inner-icon="tabler-chevron-down"
              readonly
              :error-messages="error || Object.entries(form.errors).find(([k]) => k.startsWith('helper_ids'))?.[1]"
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
      </VCol>
    </template>
  </FormWizard>
</template>

<style scoped lang="scss">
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
</style>
