<script setup lang="ts">
import { computed, onMounted } from 'vue'

interface SchemaOpt { id: number; name: string; name_ar: string | null; is_default: boolean }

const props = defineProps<{
  form: Record<string, any>
  payrollSchemas: SchemaOpt[]
}>()

const payrollSchemaOptions = computed(() => {
  const rows = props.payrollSchemas ?? []
  return [
    { title: '— القالب الافتراضي للشركة —', value: null },
    ...rows.map(s => ({
      title: `${s.name_ar || s.name}${s.is_default ? ' (افتراضي)' : ''}`,
      value: s.id,
    })),
  ]
})

const lateTypeOptions = [
  { title: 'لكل مرة تأخير', value: 'per_occurrence' },
  { title: 'لكل دقيقة تأخير', value: 'per_minute' },
]

function ensureCustomShape() {
  if (!props.form.payroll_custom_json || typeof props.form.payroll_custom_json !== 'object')
    props.form.payroll_custom_json = {}
  if (!Array.isArray(props.form.payroll_custom_json.incentive_items))
    props.form.payroll_custom_json.incentive_items = []
}

function addIncentive() {
  ensureCustomShape()
  props.form.payroll_custom_json.incentive_items.push({ label: '', amount: null })
}

function removeIncentive(i: number) {
  ensureCustomShape()
  props.form.payroll_custom_json.incentive_items = props.form.payroll_custom_json.incentive_items.filter((_: unknown, idx: number) => idx !== i)
}

onMounted(() => ensureCustomShape())
</script>

<template>
  <VCol cols="12">
    <VDivider class="my-2" />
    <div class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
      <VIcon icon="tabler-calculator" size="22" />
      سكيما المرتب (احتساب الرواتب)
    </div>
    <p class="text-body-2 text-medium-emphasis mb-2">
      حدّد قالب مرتب موحّد أو إعدادات مخصصة لكل موظف. يمكن دمج «تعديلات» خفيفة فوق القالب من اللوحة أدناه.
    </p>
  </VCol>
  <VCol cols="12">
    <VRadioGroup
      v-model="form.payroll_mode"
      density="comfortable"
      hide-details
      class="employee-payroll-block__mode-group"
    >
      <VRadio label="اتباع قالب مرتب" value="schema" class="employee-payroll-block__mode-radio" />
      <VRadio
        label="إعداد مخصص (فوق القيم الافتراضية ثم تعديلاتك)"
        value="custom"
        class="employee-payroll-block__mode-radio"
      />
    </VRadioGroup>
  </VCol>
  <VCol v-if="form.payroll_mode === 'schema'" cols="12" md="6">
    <AppSelect
      v-model="form.payroll_schema_id"
      :items="payrollSchemaOptions"
      item-title="title"
      item-value="value"
      label="قالب المرتب"
      variant="outlined"
      density="comfortable"
      clearable
      hint="فارغ = القالب الافتراضي للشركة. أنشئ قوالباً من: الموارد البشرية ← إعدادات سكيما المرتبات."
      persistent-hint
      prepend-inner-icon="tabler-template"
      :error-messages="form.errors.payroll_schema_id"
    />
  </VCol>
  <VCol cols="12">
    <VExpansionPanels variant="accordion" class="elevation-0 employee-payroll-block__panels">
      <VExpansionPanel>
        <VExpansionPanelTitle class="text-body-1 font-weight-medium">
          تعديلات مرتب لهذا الموظف (اختياري)
        </VExpansionPanelTitle>
        <VExpansionPanelText>
          <p class="text-body-2 text-medium-emphasis mb-4">
            أي قيمة تُدخل هنا تُدمَج فوق القالب عند احتساب المرتب (وضع «قالب» أو «مخصص»). اترك الحقول فارغة لتجاهلها.
          </p>
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField
                v-model.number="form.payroll_custom_json.transport_allowance_default"
                label="بدل نقل (تجاوز)"
                type="number"
                min="0"
                step="0.01"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model.number="form.payroll_custom_json.bonus_default"
                label="حافز شهري ثابت (تجاوز)"
                type="number"
                min="0"
                step="0.01"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model.number="form.payroll_custom_json.misconduct_deduction_default"
                label="خصم سوء سلوك افتراضي (تجاوز)"
                type="number"
                min="0"
                step="0.01"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model.number="form.payroll_custom_json.late_deduction_value"
                label="قيمة خصم التأخير (تجاوز)"
                type="number"
                min="0"
                step="0.01"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="form.payroll_custom_json.late_deduction_type"
                :items="lateTypeOptions"
                label="نوع خصم التأخير (تجاوز)"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model.number="form.payroll_custom_json.leave_deduction_daily_ratio"
                label="نسبة خصم يوم إجازة غير مدفوعة (تجاوز)"
                type="number"
                min="0"
                max="1"
                step="0.0001"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details="auto"
                hint="مثال: 0.0333"
              />
            </VCol>
            <VCol cols="12">
              <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-2 mb-3">
                <span class="text-subtitle-2">بدلات / حوافز باسم لكل موظف</span>
                <VBtn size="small" variant="tonal" prepend-icon="tabler-plus" class="align-self-stretch align-sm-auto" @click="addIncentive">
                  بند
                </VBtn>
              </div>
              <div v-if="(form.payroll_custom_json.incentive_items || []).length" class="employee-payroll-block__table-wrap">
                <VTable density="compact" class="employee-payroll-block__incentive-table rounded border">
                  <thead>
                    <tr>
                      <th>البيان</th>
                      <th class="text-end">
                        مبلغ
                      </th>
                      <th style="width:48px" />
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in form.payroll_custom_json.incentive_items" :key="idx">
                      <td>
                        <VTextField
                          v-model="row.label"
                          :name="`payroll_incentive_label_${idx}`"
                          density="compact"
                          variant="solo-filled"
                          hide-details
                          placeholder="مثال: بدل انتقال"
                        />
                      </td>
                      <td>
                        <VTextField
                          v-model.number="row.amount"
                          type="number"
                          min="0"
                          :name="`payroll_incentive_amount_${idx}`"
                          density="compact"
                          variant="solo-filled"
                          hide-details
                          class="text-end"
                        />
                      </td>
                      <td>
                        <VBtn icon size="small" variant="text" color="error" @click="removeIncentive(idx)">
                          <VIcon icon="tabler-x" size="20" />
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
              <p v-else class="text-body-2 text-medium-emphasis">
                لا توجد بنود — أضف بدلاً أو حافزاً مسمى يظهر في تفصيل المرتب.
              </p>
            </VCol>
          </VRow>
        </VExpansionPanelText>
      </VExpansionPanel>
    </VExpansionPanels>
  </VCol>
</template>

<style scoped lang="scss">
/* عمودي حتى شاشة واسعة — يوازن مع كتلة الوردية ويمنع راديوهات «طافية» بجانب النص */
.employee-payroll-block__mode-group {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
  width: 100%;
}

@media (min-width: 1400px) {
  .employee-payroll-block__mode-group {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px 28px;
  }
}

.employee-payroll-block__mode-radio {
  min-width: 0;
}

.employee-payroll-block__mode-radio :deep(.v-label) {
  white-space: normal;
  line-height: 1.45;
  padding-top: 2px;
}

.employee-payroll-block__table-wrap {
  width: 100%;
  max-width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  border-radius: 8px;
}

.employee-payroll-block__incentive-table {
  min-width: 280px;
}

.employee-payroll-block__panels {
  width: 100%;
  max-width: 100%;
  position: relative;
  z-index: 0;
  isolation: isolate;
}

.employee-payroll-block__panels :deep(.v-expansion-panel) {
  overflow: visible;
}
</style>
