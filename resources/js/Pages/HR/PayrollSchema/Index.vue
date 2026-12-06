<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface Incentive { label: string; amount: number | null }
interface SchemaRow {
  id: number
  name: string
  name_ar: string | null
  is_default: boolean
  late_deduction_type: string
  late_deduction_value: number
  late_grace_minutes: number
  late_strict_mode: boolean
  transport_allowance_default: number
  misconduct_deduction_default: number
  leave_deduction_daily_ratio: number
  bonus_default: number
  incentive_items: Incentive[]
  users_count: number
}

const props = defineProps<{
  schemas: SchemaRow[]
}>()

const dialog = ref(false)
const editingId = ref<number | null>(null)

function emptyForm() {
  return {
    name: '',
    name_ar: '',
    is_default: false,
    late_deduction_type: 'per_occurrence',
    late_deduction_value: 10,
    late_grace_minutes: 0,
    late_strict_mode: false,
    transport_allowance_default: 0,
    misconduct_deduction_default: 0,
    leave_deduction_daily_ratio: 0.0333,
    bonus_default: 0,
    incentive_items: [] as Incentive[],
  }
}

const form = useForm(emptyForm())

const lateTypeOptions = [
  { title: 'لكل مرة تأخير', value: 'per_occurrence' },
  { title: 'لكل دقيقة تأخير', value: 'per_minute' },
]

const titleText = computed(() => (editingId.value ? 'تعديل قالب المرتبات' : 'قالب مرتبات جديد'))

function openCreate() {
  editingId.value = null
  form.defaults(emptyForm())
  form.reset()
  dialog.value = true
}

function openEdit(row: SchemaRow) {
  editingId.value = row.id
  const items = (row.incentive_items || []).map(i => ({
    label: i.label || '',
    amount: i.amount ?? 0,
  }))
  form.defaults({
    name: row.name,
    name_ar: row.name_ar || '',
    is_default: row.is_default,
    late_deduction_type: row.late_deduction_type,
    late_deduction_value: row.late_deduction_value,
    late_grace_minutes: row.late_grace_minutes ?? 0,
    late_strict_mode: !!row.late_strict_mode,
    transport_allowance_default: row.transport_allowance_default,
    misconduct_deduction_default: row.misconduct_deduction_default,
    leave_deduction_daily_ratio: row.leave_deduction_daily_ratio,
    bonus_default: row.bonus_default ?? 0,
    incentive_items: items.length ? items : [],
  })
  form.reset()
  dialog.value = true
}

function addIncentiveRow() {
  form.incentive_items = [...form.incentive_items, { label: '', amount: null }]
}

function removeIncentiveRow(i: number) {
  form.incentive_items = form.incentive_items.filter((_, idx) => idx !== i)
}

function submitForm() {
  form.incentive_items = form.incentive_items
    .filter(r => r.label?.trim() && r.amount != null && Number(r.amount) >= 0)
    .map(r => ({ label: r.label.trim(), amount: Number(r.amount) }))
  const opts = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/payroll-schema/${editingId.value}`, opts)
  else
    form.post('/hr/payroll-schema', opts)
}

function setDefault(row: SchemaRow) {
  router.post(`/hr/payroll-schema/${row.id}/set-default`, {}, { preserveScroll: true })
}

function destroyRow(row: SchemaRow) {
  if (!confirm(`حذف القالب «${row.name_ar || row.name}»؟`))
    return
  router.delete(`/hr/payroll-schema/${row.id}`, { preserveScroll: true })
}

watch(dialog, (v) => {
  if (!v) {
    editingId.value = null
    form.clearErrors()
  }
})

const hasPayrollSchemaFilters = computed(() => false)

function resetPayrollSchemaFilters() {
  router.get('/hr/payroll-schema', {}, { preserveState: true, preserveScroll: true })
}

const emptyPayrollSchemaDescription = computed(() =>
  'لم تُعرَّف أي قوالب سكيما مرتبات بعد. أنشئ قالباً لربط الموظفين بقواعد البدلات والخصومات والحوافز.',
)
</script>

<template>
  <Head title="قوالب سكيما المرتبات" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      variant="gradient"
      title="قوالب سكيما المرتبات"
      subtitle="عرّف عدة قوالب (بدلات، حوافز شهرية ثابتة، بنود تشجيعية، وقواعد خصم). الموظف يُربط بقالب أو بإعداد مخصص من شاشة إضافة/تعديل الموظف."
      icon="tabler-calculator"
    >
      <template #actions>
        <div class="d-flex gap-2 flex-wrap">
          <VBtn color="primary" prepend-icon="tabler-plus" @click="openCreate">
            قالب جديد
          </VBtn>
          <VBtn variant="tonal" class="glass-btn-compact" @click="router.visit('/hr/salaries/inventory')">
            <VIcon icon="tabler-file-analytics" start />
            جرد المرتبات
          </VBtn>
          <VBtn variant="tonal" class="glass-btn-compact" @click="router.visit('/hr/salaries')">
            <VIcon icon="tabler-arrow-right" start />
            رجوع للمرتبات
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <VCard class="glass-morph mt-4" elevation="0">
      <VCardTitle class="pa-4 d-flex align-center gap-2">
        <VIcon icon="tabler-template" color="primary" />
        القوالب الحالية
      </VCardTitle>
      <VDivider />
      <VDataTable
        :items="schemas"
        :headers="[
          { title: 'الاسم', key: 'name_ar', sortable: true },
          { title: 'المعرّف', key: 'name', sortable: true },
          { title: 'مرونة التأخير', key: 'late_policy' },
          { title: 'بدل نقل', key: 'transport_allowance_default' },
          { title: 'حافز افتراضي', key: 'bonus_default' },
          { title: 'موظفين', key: 'users_count', sortable: true },
          { title: 'افتراضي', key: 'is_default' },
          { title: 'إجراءات', key: 'actions', sortable: false },
        ]"
        class="text-no-wrap"
      >
        <template #item.late_policy="{ item }">
          <VChip size="small" variant="tonal" :color="item.late_strict_mode ? 'error' : 'info'">
            {{ item.late_strict_mode ? 'التزام بالدقيقة' : `سماح ${item.late_grace_minutes || 0} دقيقة` }}
          </VChip>
        </template>
        <template #item.name_ar="{ item }">
          <span class="font-weight-medium">{{ item.name_ar || '—' }}</span>
        </template>
        <template #item.transport_allowance_default="{ item }">
          {{ Number(item.transport_allowance_default).toLocaleString('ar-EG') }}
        </template>
        <template #item.bonus_default="{ item }">
          {{ Number(item.bonus_default || 0).toLocaleString('ar-EG') }}
        </template>
        <template #item.users_count="{ item }">
          <VChip size="small" variant="tonal">
            {{ item.users_count }}
          </VChip>
        </template>
        <template #item.is_default="{ item }">
          <VChip v-if="item.is_default" color="success" size="small" variant="flat">
            افتراضي
          </VChip>
          <span v-else class="text-medium-emphasis">—</span>
        </template>
        <template #item.actions="{ item }">
          <div class="d-flex gap-1 flex-wrap justify-end">
            <VBtn size="small" variant="tonal" color="primary" prepend-icon="tabler-pencil" @click="openEdit(item)">
              تعديل
            </VBtn>
            <VBtn
              v-if="!item.is_default"
              size="small"
              variant="text"
              color="secondary"
              prepend-icon="tabler-star"
              @click="setDefault(item)"
            >
              افتراضي
            </VBtn>
            <VBtn
              v-if="!item.is_default"
              size="small"
              variant="text"
              color="error"
              prepend-icon="tabler-trash"
              @click="destroyRow(item)"
            >
              حذف
            </VBtn>
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد قوالب سكيما"
            :description="emptyPayrollSchemaDescription"
            icon="tabler-template"
          >
            <VBtn
              v-if="hasPayrollSchemaFilters"
              variant="tonal"
              color="secondary"
              @click="resetPayrollSchemaFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else
              color="primary"
              prepend-icon="tabler-plus"
              @click="openCreate"
            >
              قالب جديد
            </VBtn>
          </DsEmptyState>
        </template>
      </VDataTable>
    </VCard>

    <VDialog v-model="dialog" max-width="720" scrollable>
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between pa-4">
          <span>{{ titleText }}</span>
          <VBtn icon variant="text" @click="dialog = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VForm @submit.prevent="submitForm">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol cols="12" md="6">
                <VTextField v-model="form.name_ar" label="اسم القالب (عربي)" variant="outlined" density="comfortable" :error-messages="form.errors.name_ar" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.name" label="المعرف (إنجليزي)" variant="outlined" density="comfortable" :error-messages="form.errors.name" hint="للمطورين والتقارير" />
              </VCol>
              <VCol cols="12">
                <VCheckbox v-model="form.is_default" label="جعل هذا القالب هو الافتراضي للمستأجر (يُلغي الافتراضي السابق)" density="comfortable" hide-details />
              </VCol>
              <VCol cols="12" md="6">
                <VSelect v-model="form.late_deduction_type" :items="lateTypeOptions" label="نوع خصم التأخير" variant="outlined" density="comfortable" :error-messages="form.errors.late_deduction_type" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="form.late_deduction_value" label="قيمة خصم التأخير (جنيه)" type="number" min="0" step="0.01" variant="outlined" density="comfortable" :error-messages="form.errors.late_deduction_value" />
              </VCol>
              <VCol cols="12" md="6">
                <VSelect
                  v-model.number="form.late_grace_minutes"
                  :items="[
                    { title: 'بدون سماح', value: 0 },
                    { title: '30 دقيقة', value: 30 },
                    { title: '60 دقيقة (ساعة)', value: 60 },
                    { title: '120 دقيقة (ساعتان)', value: 120 },
                  ]"
                  label="مرونة التأخير (سماح)"
                  variant="outlined"
                  density="comfortable"
                  :disabled="form.late_strict_mode"
                  :error-messages="form.errors.late_grace_minutes"
                />
              </VCol>
              <VCol cols="12" md="6" class="d-flex align-center">
                <VCheckbox
                  v-model="form.late_strict_mode"
                  label="التزام بالدقيقة (بدون سماح)"
                  density="comfortable"
                  hide-details
                />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="form.transport_allowance_default" label="بدل النقل الافتراضي (جنيه)" type="number" min="0" step="0.01" variant="outlined" density="comfortable" :error-messages="form.errors.transport_allowance_default" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="form.bonus_default" label="حافز / مكافأة شهرية ثابتة من القالب (جنيه)" type="number" min="0" step="0.01" variant="outlined" density="comfortable" :error-messages="form.errors.bonus_default" hint="يُضاف شهرياً لبند المكافآت عند احتساب المرتب" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="form.misconduct_deduction_default" label="خصم سوء السلوك الافتراضي (جنيه)" type="number" min="0" step="0.01" variant="outlined" density="comfortable" :error-messages="form.errors.misconduct_deduction_default" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="form.leave_deduction_daily_ratio" label="نسبة يوم لخصم الإجازة غير المدفوعة (من الراتب الأساسي)" type="number" min="0" max="1" step="0.0001" variant="outlined" density="comfortable" :error-messages="form.errors.leave_deduction_daily_ratio" hint="مثال 0.0333 ≈ 1/30" />
              </VCol>
              <VCol cols="12">
                <div class="d-flex align-center justify-space-between mb-2">
                  <span class="text-subtitle-2 font-weight-bold">بدلات / حوافز إضافية من القالب (بنود مع عنوان)</span>
                  <VBtn size="small" variant="tonal" prepend-icon="tabler-plus" @click="addIncentiveRow">
                    بند
                  </VBtn>
                </div>
                <VTable v-if="form.incentive_items.length" density="compact" class="rounded border">
                  <thead>
                    <tr>
                      <th>البيان</th>
                      <th class="text-end">
                        المبلغ (جنيه)
                      </th>
                      <th class="text-end" style="width: 48px" />
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in form.incentive_items" :key="idx">
                      <td>
                        <VTextField v-model="row.label" density="compact" variant="solo-filled" hide-details placeholder="مثال: بدل طبيعة عمل" />
                      </td>
                      <td>
                        <VTextField v-model.number="row.amount" type="number" min="0" density="compact" variant="solo-filled" hide-details class="text-end" />
                      </td>
                      <td class="text-end">
                        <VBtn icon size="small" variant="text" color="error" @click="removeIncentiveRow(idx)">
                          <VIcon icon="tabler-x" size="20" />
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
                <p v-else class="text-body-2 text-medium-emphasis mb-0">
                  لا توجد بنود إضافية — استخدم «بند» لإضافة بدل مسمى (يظهر في تفصيل المرتب).
                </p>
              </VCol>
            </VRow>
            <div class="d-flex justify-end gap-2 mt-4">
              <VBtn variant="text" @click="dialog = false">
                إلغاء
              </VBtn>
              <VBtn type="submit" color="primary" :loading="form.processing">
                حفظ
              </VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.glass-morph {
  background: rgba(var(--v-theme-surface), 0.72) !important;
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), 0.12);
  border-radius: 16px;
}
.glass-btn-compact {
  border: 1px solid rgba(var(--v-border-color), 0.15);
}
</style>
