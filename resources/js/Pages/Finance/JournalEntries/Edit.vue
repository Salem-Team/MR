<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import DistributeLineDialog from '@/components/finance/DistributeLineDialog.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { useDialog } from '@/composables/useDialog'
import { analysisTypeOptions, attributeLabel } from '@/utils/accountAttributes'

const props = defineProps<{
  entry: {
    id: number
    entry_number: string
    entry_date: string
    description: string
    narration: string | null
    branch_id: number | null
    status: string
    lines: Array<{
      id: number
      account_id: number
      account: {
        account_code: string
        account_name: string
      }
      description: string
      debit_amount: number
      credit_amount: number
      notes: string | null
      line_order: number
    }>
  }
  accounts: Array<{ id: number; account_code: string; account_name: string; account_type: string; analysis_type?: string }>
  canLineActions?: boolean
  branches?: { selected: number | null; locked: boolean; options: Array<{ id: number; name: string }> } | null
  costCenters?: Array<{ id: number; code: string; name: string; project_id: number | null }>
  suppliers?: Array<{ id: number; name: string }>
  clients?: Array<{ id: number; name: string }>
  analyses?: Array<{ id: number; account_id: number; label: string }>
}>()
const { t } = useI18n()

const analysesOf = (accountId: number | null) =>
  (props.analyses ?? []).filter(a => a.account_id === accountId).map(a => ({ title: a.label, value: a.id }))

// حساب بلا تحليلات مفصّلة: نعرض نوع تحليله المحدد في الدليل
const analysisTypeOf = (accountId: number | null) =>
  attributeLabel(analysisTypeOptions, props.accounts.find(a => a.id === accountId)?.analysis_type)
const { showAlert } = useDialog()

const form = useForm({
  entry_date: props.entry.entry_date,
  description: props.entry.description,
  narration: props.entry.narration || '',
  branch_id: (props.entry.branch_id) as number | null,
  lines: props.entry.lines.map(line => ({
    id: line.id,
    account_id: line.account_id,
    description: line.description,
    debit_amount: line.debit_amount,
    credit_amount: line.credit_amount,
    notes: line.notes || '',
    line_order: line.line_order,
    cost_center_id: (line as any).cost_center_id ?? null,
    supplier_id: (line as any).supplier_id ?? null,
    client_id: (line as any).client_id ?? null,
    analysis_id: (line as any).analysis_id ?? null,
    tax_rate: (line as any).tax_rate ?? null,
    tax_amount: (line as any).tax_amount ?? null,
  })),
})

const calculatedTotalDebit = computed(() => {
  return form.lines.reduce((sum, line) => sum + (Number(line.debit_amount) || 0) + (Number(line.debit_amount) > 0 ? Number(line.tax_amount) || 0 : 0), 0)
})

const calculatedTotalCredit = computed(() => {
  return form.lines.reduce((sum, line) => sum + (Number(line.credit_amount) || 0) + (Number(line.credit_amount) > 0 ? Number(line.tax_amount) || 0 : 0), 0)
})

const isBalanced = computed(() => {
  return Math.abs(calculatedTotalDebit.value - calculatedTotalCredit.value) < 0.01
})

// مبلغ السطر صافٍ، والضريبة تُضاف كسطر مستقل على حساب الضريبة عند الحفظ
function applyTaxRate(line: any) {
  if (line.tax_rate !== null && line.tax_rate !== '' && line.tax_rate !== undefined)
    line.tax_amount = Math.round(((Number(line.debit_amount) || Number(line.credit_amount) || 0) * Number(line.tax_rate))) / 100
}

function addLine() {
  form.lines.push({
    id: 0,
    account_id: null,
    description: '',
    debit_amount: 0,
    credit_amount: 0,
    notes: '',
    line_order: form.lines.length + 1,
    cost_center_id: null,
    supplier_id: null,
    client_id: null,
    analysis_id: null,
    tax_rate: null,
    tax_amount: null,
  })
}

const distributing = ref<number | null>(null)

function applyDistribution(lines: any[]) {
  form.lines.splice(distributing.value!, 1, ...lines)
  form.lines.forEach((line, idx) => {
    line.line_order = idx + 1
  })
  distributing.value = null
}

// ترتيب البنود بالسحب من المقبض، أو بالسهمين من لوحة المفاتيح
const draggedLine = ref<number | null>(null)
const overLine = ref<number | null>(null)
function moveLine(from: number | null, to: number) {
  if (from !== null && from !== to && to >= 0 && to < form.lines.length) {
    form.lines.splice(to, 0, ...form.lines.splice(from, 1))
    form.lines.forEach((line, idx) => {
      line.line_order = idx + 1
    })
  }
  draggedLine.value = overLine.value = null
}

function removeLine(index: number) {
  form.lines.splice(index, 1)
  form.lines.forEach((line, idx) => {
    line.line_order = idx + 1
  })
}

function formatNumber(num: number) {
  return Number.parseFloat(String(num)).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function submit() {
  if (!isBalanced.value) {
    showAlert('يجب أن يكون إجمالي المدين مساوياً لإجمالي الدائن', 'error')
    return
  }

  const linesToSubmit = form.lines.map((line, index) => ({
    id: line.id || null,
    account_id: line.account_id,
    description: line.description,
    debit_amount: Number.parseFloat(String(line.debit_amount)) || 0,
    credit_amount: Number.parseFloat(String(line.credit_amount)) || 0,
    notes: line.notes,
    line_order: index + 1,
    cost_center_id: line.cost_center_id,
    supplier_id: line.supplier_id,
    client_id: line.client_id,
    analysis_id: line.analysis_id,
    tax_rate: line.tax_rate || null,
    tax_amount: line.tax_amount || null,
  }))

  form.transform(data => ({
    ...data,
    lines: linesToSubmit,
  })).put(`/finance/journal-entries/${props.entry.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Journal Entry')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل القيد - {{ entry.entry_number }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/journal-entries/${entry.id}`)"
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
          <VAlert
            v-if="entry.status === 'posted'"
            type="warning"
            variant="tonal"
            class="mb-4"
          >
            هذا القيد مرحل ولا يمكن تعديله
          </VAlert>

          <VForm
            v-else
            @submit.prevent="submit"
          >
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.entry_date"
                  label="تاريخ القيد *"
                  :error-messages="form.errors.entry_date"
                />
              </VCol>

              <VCol
                v-if="branches"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.branch_id"
                  :items="branches.options"
                  item-title="name"
                  item-value="id"
                  label="الفرع"
                  placeholder="حسب مركز التكلفة"
                  clearable
                  :readonly="branches.locked"
                  :error-messages="form.errors.branch_id"
                />
              </VCol>

              <VCol cols="12">
                <AppTextField
                  v-model="form.description"
                  label="الوصف *"
                  placeholder="وصف القيد"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.narration"
                  label="الشرح"
                  placeholder="شرح إضافي للقيد"
                  rows="3"
                  :error-messages="form.errors.narration"
                />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <!-- Journal Entry Lines -->
            <VRow>
              <VCol cols="12">
                <div class="d-flex align-center justify-space-between mb-4">
                  <h3 class="text-h6">
                    بنود القيد
                  </h3>
                  <VBtn
                    v-if="props.canLineActions"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="addLine"
                  >
                    إضافة بند
                  </VBtn>
                </div>

                <VTable>
                  <thead>
                    <tr>
                      <th aria-label="الترتيب" />
                      <th>الحساب <span class="required-star">*</span></th>
                      <th>التحليل (عام › خاص)</th>
                      <th>الوصف</th>
                      <th>مدين</th>
                      <th>دائن</th>
                      <th>ضريبة % (اختياري)</th>
                      <th>قيمة الضريبة (اختياري)</th>
                      <th>ملاحظات</th>
                      <th>مركز التكلفة (المشروع)</th>
                      <th>المورد</th>
                      <th>العميل</th>
                      <th v-if="props.canLineActions">
                        الإجراءات
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="(line, index) in form.lines"
                      :key="index"
                      :class="{ 'line-over': overLine === index && draggedLine !== index }"
                      @dragover="event => { if (draggedLine !== null) { event.preventDefault(); overLine = index } }"
                      @drop.prevent="moveLine(draggedLine, index)"
                    >
                      <td class="px-1">
                        <button
                          type="button"
                          class="line-handle"
                          draggable="true"
                          title="اسحب لترتيب البند"
                          :aria-label="`ترتيب البند ${index + 1}: السهم لأعلى أو لأسفل`"
                          @dragstart="draggedLine = index"
                          @dragend="draggedLine = overLine = null"
                          @keydown.up.prevent="moveLine(index, index - 1)"
                          @keydown.down.prevent="moveLine(index, index + 1)"
                        >
                          <VIcon icon="tabler-grip-vertical" size="18" />
                        </button>
                      </td>
                      <td style="min-inline-size: 240px;">
                        <AppSelect
                          v-model="line.account_id"
                          :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                          density="compact"
                          hide-details
                          :error-messages="form.errors[`lines.${index}.account_id`]"
                          @update:model-value="line.analysis_id = null"
                        />
                      </td>
                      <td style="min-inline-size: 200px;">
                        <AppSelect
                          v-if="analysesOf(line.account_id).length"
                          v-model="line.analysis_id"
                          :items="analysesOf(line.account_id)"
                          density="compact"
                          clearable
                          hide-details
                          aria-label="التحليل"
                          :error-messages="form.errors[`lines.${index}.analysis_id`]"
                        />
                        <span v-else-if="line.account_id">{{ analysisTypeOf(line.account_id) }}</span>
                      </td>
                      <td style="min-inline-size: 180px;">
                        <AppTextField
                          v-model="line.description"
                          density="compact"
                          hide-details
                          :error-messages="form.errors[`lines.${index}.description`]"
                        />
                      </td>
                      <td style="min-inline-size: 130px;">
                        <AppTextField
                          v-model.number="line.debit_amount"
                          type="number"
                          step="0.01"
                          min="0"
                          density="compact"
                          hide-details
                          :error-messages="form.errors[`lines.${index}.debit_amount`]"
                          @update:model-value="line.credit_amount = 0; applyTaxRate(line)"
                        />
                      </td>
                      <td style="min-inline-size: 130px;">
                        <AppTextField
                          v-model.number="line.credit_amount"
                          type="number"
                          step="0.01"
                          min="0"
                          density="compact"
                          hide-details
                          :error-messages="form.errors[`lines.${index}.credit_amount`]"
                          @update:model-value="line.debit_amount = 0; applyTaxRate(line)"
                        />
                      </td>
                      <td style="min-inline-size: 90px;">
                        <AppTextField
                          v-model="line.tax_rate"
                          type="number"
                          step="0.01"
                          min="0"
                          max="100"
                          density="compact"
                          hide-details
                          aria-label="ضريبة %"
                          :error-messages="form.errors[`lines.${index}.tax_rate`]"
                          @update:model-value="line.tax_amount = null; applyTaxRate(line)"
                        />
                      </td>
                      <td style="min-inline-size: 110px;">
                        <AppTextField
                          v-model="line.tax_amount"
                          type="number"
                          step="0.01"
                          min="0"
                          density="compact"
                          hide-details
                          aria-label="قيمة الضريبة"
                          :error-messages="form.errors[`lines.${index}.tax_amount`]"
                        />
                      </td>
                      <td style="min-inline-size: 160px;">
                        <AppTextField
                          v-model="line.notes"
                          density="compact"
                          hide-details
                          :error-messages="form.errors[`lines.${index}.notes`]"
                        />
                      </td>
                      <td style="min-inline-size: 180px;">
                        <AppSelect
                          v-model="line.cost_center_id"
                          :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
                          density="compact"
                          clearable
                          hide-details
                          aria-label="مركز التكلفة"
                          :error-messages="form.errors[`lines.${index}.cost_center_id`]"
                        />
                      </td>
                      <td style="min-inline-size: 180px;">
                        <AppAutocomplete
                          v-model="line.supplier_id"
                          :items="suppliers ?? []"
                          item-title="name"
                          item-value="id"
                          density="compact"
                          clearable
                          hide-details
                          aria-label="المورد"
                          :error-messages="form.errors[`lines.${index}.supplier_id`]"
                        />
                      </td>
                      <td style="min-inline-size: 180px;">
                        <AppAutocomplete
                          v-model="line.client_id"
                          :items="clients ?? []"
                          item-title="name"
                          item-value="id"
                          density="compact"
                          clearable
                          hide-details
                          aria-label="العميل"
                          :error-messages="form.errors[`lines.${index}.client_id`]"
                        />
                      </td>
                      <td v-if="props.canLineActions">
                        <VBtn
                          v-if="line.account_id && (Number(line.debit_amount) || Number(line.credit_amount))"
                          icon
                          size="small"
                          variant="text"
                          title="توزيع بنسبة أو بقيمة"
                          aria-label="توزيع بنسبة أو بقيمة"
                          @click="distributing = index"
                        >
                          <VIcon icon="tabler-arrows-split" />
                        </VBtn>
                        <VBtn
                          v-if="form.lines.length > 2"
                          icon
                          size="small"
                          color="error"
                          variant="text"
                          @click="removeLine(index)"
                        >
                          <VIcon icon="tabler-trash" />
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </VCol>
            </VRow>

            <!-- Totals Summary -->
            <VRow class="mt-4">
              <VCol
                cols="12"
                md="6"
                offset-md="6"
              >
                <VCard variant="outlined">
                  <VCardText>
                    <div class="d-flex justify-space-between mb-2">
                      <span>إجمالي المدين:</span>
                      <span class="font-weight-medium text-success">
                        {{ formatNumber(calculatedTotalDebit) }} EGP
                      </span>
                    </div>
                    <div class="d-flex justify-space-between mb-2">
                      <span>إجمالي الدائن:</span>
                      <span class="font-weight-medium text-error">
                        {{ formatNumber(calculatedTotalCredit) }} EGP
                      </span>
                    </div>
                    <VDivider class="my-2" />
                    <div class="d-flex justify-space-between">
                      <span>الفرق:</span>
                      <span
                        class="font-weight-bold"
                        :class="isBalanced ? 'text-success' : 'text-error'"
                      >
                        {{ formatNumber(Math.abs(calculatedTotalDebit - calculatedTotalCredit)) }} EGP
                      </span>
                    </div>
                    <VAlert
                      v-if="!isBalanced"
                      type="error"
                      variant="tonal"
                      class="mt-2"
                    >
                      القيد غير متوازن! يجب أن يكون إجمالي المدين مساوياً لإجمالي الدائن
                    </VAlert>
                    <VAlert
                      v-else
                      type="success"
                      variant="tonal"
                      class="mt-2"
                    >
                      القيد متوازن ✓
                    </VAlert>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <!-- Submit Buttons -->
            <VRow>
              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                    :disabled="!isBalanced || form.lines.length < 2"
                  >
                    حفظ
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="$inertia.visit(`/finance/journal-entries/${entry.id}`)"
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

  <DistributeLineDialog
    v-if="distributing !== null"
    :line="form.lines[distributing]"
    :cost-centers="costCenters"
    :analyses="analyses"
    @close="distributing = null"
    @apply="applyDistribution"
  />
</template>

<style scoped>
.line-handle {
  padding: 0.25rem;
  cursor: grab;
}

.line-over td {
  border-block-start: 2px solid rgb(var(--v-theme-primary)) !important;
}
</style>
