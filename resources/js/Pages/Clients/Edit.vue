<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { toPickerDateTime } from '@/utils/date'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = withDefaults(
  defineProps<{
    client: {
      id: number
      branch_id?: number | null
      name: string
      phone: string | null
      email?: string | null
      status: string
      notes: string | null
      unit_type: string | null
      unit_location: string | null
      unit_finishing: string | null
      unit_area: string | null
      follow_up_at: string | null
      lead_status_id?: number | null
      lead_sub_status_id?: number | null
      loss_reason?: string | null
      source?: string | null
      priority?: string | null
      assigned_to?: number | null
    }
    lead_statuses?: Array<{ id: number; name: string; label: string; key?: string; sub_statuses?: Array<{ id: number; name: string }> }>
    sales_users?: Array<{ id: number; name: string }>
    crm_options?: Record<'lead_source' | 'loss_reason' | 'priority' | 'area' | 'unit_type' | 'unit_finishing', string[]>
    branches?: Array<{ id: number; name: string; code?: string | null }>
    branch_selection_locked?: boolean
    locked_branch_id?: number | null
  }>(),
  {},
)

// القيمة المخزنة 'حملة' تُعرض «حملات إعلانية»؛ وقيمة العميل الحالية تبقى قابلة للاختيار حتى لو عُطلت
const optionItems = (names: string[] = [], current?: string | null) =>
  [...new Set([...names, ...(current ? [current] : [])])].map(v => ({ title: v === 'حملة' ? 'حملات إعلانية' : v, value: v }))
const sourceOptions = optionItems(props.crm_options?.lead_source, props.client.source)
const priorityOptions = optionItems(props.crm_options?.priority, props.client.priority)
// AppCombobox يعيد العنصر كاملاً عند استخدام كائنات، والمناطق نصوص فقط
const locationOptions = optionItems(props.crm_options?.area, props.client.unit_location).map(o => o.value)

const isLostStage = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.key === 'lost')

const form = useForm({
  branch_id: props.locked_branch_id ?? props.client.branch_id ?? null as number | null,
  name: props.client.name,
  phone: props.client.phone || '',
  email: props.client.email || '',
  status: props.client.status,
  notes: props.client.notes || '',
  unit_type: props.client.unit_type || '',
  unit_location: props.client.unit_location || '',
  unit_finishing: props.client.unit_finishing || '',
  unit_area: props.client.unit_area || '',
  lead_status_id: props.client.lead_status_id ?? null,
  lead_sub_status_id: props.client.lead_sub_status_id ?? null,
  loss_reason: props.client.loss_reason ?? '',
  source: props.client.source ?? null,
  priority: props.client.priority ?? null,
  assigned_to: props.client.assigned_to ?? null,
  follow_up_at: toPickerDateTime(props.client.follow_up_at),
})

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'عميل محتمل', value: 'prospect' },
]

const branchOptions = computed(() => [
  { title: 'بدون فرع', value: null as number | null },
  ...(props.branches || []).map(branch => ({
    title: branch.code ? `${branch.name} (${branch.code})` : branch.name,
    value: branch.id,
  })),
])

const subStatuses = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.sub_statuses ?? [])
watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

function submit() {
  form.put(`/leads/${props.client.id}`, {
    preserveScroll: true,
  })
}

const goBack = () => router.visit(`/leads/${props.client.id}`)
</script>

<template>
  <Head title="تعديل العميل" />

  <div class="edit-client-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="edit-client-card">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
            <span class="text-h5">تعديل العميل</span>
            <VBtn
              variant="text"
              @click="goBack"
            >
              <VIcon
                icon="tabler-arrow-right"
                start
              />
              رجوع
            </VBtn>
          </VCardTitle>

          <VDivider />

          <VCardText>
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.name"
                    label="اسم العميل *"
                    placeholder="أدخل اسم العميل"
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.lead_status_id"
                    label="مرحلة المتابعة"
                    :items="props.lead_statuses"
                    item-title="label"
                    item-value="id"
                    clearable
                    :error-messages="form.errors.lead_status_id"
                  />
                </VCol>
                <VCol v-if="subStatuses.length" cols="12" md="6">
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
                    label="سبب الخسارة"
                    :items="props.crm_options?.loss_reason ?? []"
                    placeholder="اختر سببًا أو اكتبه"
                    clearable
                    :error-messages="form.errors.loss_reason"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.source"
                    label="المصدر"
                    :items="sourceOptions"
                    clearable
                    :error-messages="form.errors.source"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.priority"
                    label="الأولوية"
                    :items="priorityOptions"
                    clearable
                    :error-messages="form.errors.priority"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.assigned_to"
                    label="مسؤول المبيعات"
                    :items="props.sales_users"
                    item-title="name"
                    item-value="id"
                    clearable
                    :error-messages="form.errors.assigned_to"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.phone"
                    type="tel"
                    label="رقم الهاتف"
                    placeholder="+20 123 456 7890"
                    :error-messages="form.errors.phone"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.email"
                    type="email"
                    dir="ltr"
                    label="البريد الإلكتروني"
                    placeholder="name@example.com"
                    :error-messages="form.errors.email"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_type"
                    label="نوع الوحدة"
                    :items="props.crm_options?.unit_type ?? []"
                    clearable
                    :error-messages="form.errors.unit_type"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_location"
                    label="مكان الوحدة"
                    :items="locationOptions"
                    clearable
                    :error-messages="form.errors.unit_location"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_finishing"
                    label="حالة الوحدة"
                    :items="props.crm_options?.unit_finishing ?? []"
                    clearable
                    :error-messages="form.errors.unit_finishing"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.unit_area"
                    label="مساحة الوحدة"
                    :error-messages="form.errors.unit_area"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="form.status"
                    label="الحالة *"
                    :items="statusOptions"
                    :error-messages="form.errors.status"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppDateTimePicker
                    v-model="form.follow_up_at"
                    label="موعد المتابعة (التقويم)"
                    :config="{ enableTime: true }"
                    clearable
                    :error-messages="form.errors.follow_up_at"
                  />
                  <div class="text-caption text-medium-emphasis mt-1">
                    يظهر في التقويم الموحد للفريق كحدث CRM.
                  </div>
                </VCol>

                <VCol id="admin-notes-section" cols="12">
                  <AppTextarea
                    v-model="form.notes"
                    label="الملاحظات"
                    placeholder="سجل داخلي للفريق (متابعة، تفضيلات، تحذيرات…) — لا يظهر للعميل"
                    rows="5"
                    :error-messages="form.errors.notes"
                  />
                </VCol>

                <VCol cols="12">
                  <div class="d-flex flex-wrap gap-4">
                    <VBtn
                      type="submit"
                      color="primary"
                      :loading="form.processing"
                      prepend-icon="tabler-device-floppy"
                    >
                      حفظ التغييرات
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      @click="goBack"
                    >
                      إلغاء
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.edit-client-card {
  border-radius: 16px;
}
</style>
