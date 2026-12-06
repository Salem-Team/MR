<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'

interface ClientFileType {
  id: number
  file_number: string
  funder_name: string | null
  honorarium_amount: number | null
  client: { id: number; name: string; company: string | null; email: string; phone: string | null } | null
}

interface EmployeeSummary {
  employee_id: number
  employee_name: string
  employee_email: string
  total_fees: number
  total_expenses: number
  total_amount: number
  custodies: Array<{
    id: number; code: string; amount: number
    total_expenses: number; status: string; status_label: string
    fees: number; expenses: number
  }>
}

const props = defineProps<{
  clientFile: ClientFileType
  totals: {
    total_fees: number
    total_expenses: number
    total_custody_amount: number
    honorarium_amount: number
    billed_fees: number
    billed_honorarium: number
    unbilled_fees: number
    unbilled_honorarium: number
    grand_total: number
  }
  employeeSummary: EmployeeSummary[]
  suggestedFeesTotal: number
  suggestedHonorariumTotal: number
}>()

const formatCurrency = (n: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', minimumFractionDigits: 2 }).format(n ?? 0)

const clientName = computed(() => {
  const c = props.clientFile.client
  if (c) return c.company ? `${c.name} — ${c.company}` : c.name
  return props.clientFile.funder_name || '—'
})

const form = useForm({
  fees_total: props.suggestedFeesTotal,
  honorarium_total: props.suggestedHonorariumTotal,
  invoice_date: new Date().toISOString().split('T')[0],
  due_date: '',
  notes: '',
  status: 'draft' as 'draft' | 'sent' | 'paid' | 'cancelled',
})

const totalAmount = computed(() => {
  return ((Number(form.fees_total) || 0) + (Number(form.honorarium_total) || 0))
})

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'مُرسلة', value: 'sent' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'ملغاة', value: 'cancelled' },
]

function useSuggestedValues() {
  form.fees_total = props.suggestedFeesTotal
  form.honorarium_total = props.suggestedHonorariumTotal
}

function submit() {
  form.post(`/finance/client-files/${props.clientFile.id}/invoices`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="`فاتورة جديدة — ملف ${clientFile.file_number}`" />
  <div class="invoice-create-page" dir="rtl">

    <!-- ─── Header ─────────────────────────────────────────────────── -->
    <VCard class="header-card mb-5" elevation="0">
      <VCardText class="pa-5">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn icon variant="tonal" color="primary" :href="`/finance/client-files/${clientFile.id}/invoices`">
              <VIcon icon="tabler-arrow-right" />
            </VBtn>
            <VAvatar color="primary" variant="tonal" size="52" rounded="lg">
              <VIcon icon="tabler-file-plus" size="28" />
            </VAvatar>
            <div>
              <h1 class="text-h5 font-weight-bold mb-1">
                إصدار فاتورة جديدة
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                ملف: <strong class="text-primary">{{ clientFile.file_number }}</strong> — {{ clientName }}
              </p>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow>
      <!-- ─── Form ───────────────────────────────────────────────────── -->
      <VCol cols="12" lg="7">
        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2">
            <VIcon icon="tabler-forms" start color="primary" />
            بيانات الفاتورة
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <VAlert type="info" variant="tonal" density="compact" rounded="lg" class="mb-4">
              <div class="text-body-2">
                <p class="mb-1">
                  <strong>الرسوم:</strong> مجموع رسوم العهدة (رسوم حكومية، مواصلات، وغيرها).
                </p>
                <p class="mb-0">
                  <strong>الأتعاب:</strong> الربح الذي تحدده الشركة مقابل الخدمة.
                </p>
              </div>
            </VAlert>

            <VForm @submit.prevent="submit">
              <!-- Fees + Honorarium Row -->
              <VRow>
                <VCol cols="12" sm="6">
                  <div class="amount-field-wrapper fees-wrapper pa-3 rounded-lg mb-2">
                    <div class="text-caption font-weight-bold text-error mb-2">
                      <VIcon icon="tabler-receipt" size="14" class="me-1" />
                      الرسوم
                    </div>
                    <AppTextField
                      v-model.number="form.fees_total"
                      label="إجمالي الرسوم *"
                      type="number"
                      min="0"
                      step="0.01"
                      suffix="ج.م"
                      density="compact"
                      :error-messages="form.errors.fees_total"
                    />
                    <p class="text-caption text-medium-emphasis mt-1">
                      غير مُفوتَر: {{ formatCurrency(totals.unbilled_fees) }}
                    </p>
                  </div>
                </VCol>

                <VCol cols="12" sm="6">
                  <div class="amount-field-wrapper honorarium-wrapper pa-3 rounded-lg mb-2">
                    <div class="text-caption font-weight-bold text-warning mb-2">
                      <VIcon icon="tabler-star" size="14" class="me-1" />
                      الأتعاب
                    </div>
                    <AppTextField
                      v-model.number="form.honorarium_total"
                      label="إجمالي الأتعاب *"
                      type="number"
                      min="0"
                      step="0.01"
                      suffix="ج.م"
                      density="compact"
                      :error-messages="form.errors.honorarium_total"
                    />
                    <p class="text-caption text-medium-emphasis mt-1">
                      الأتعاب المحددة: {{ formatCurrency(totals.honorarium_amount) }}
                    </p>
                  </div>
                </VCol>

                <!-- Total preview -->
                <VCol cols="12">
                  <VCard class="total-preview-card pa-4" color="primary" variant="tonal" elevation="0">
                    <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                      <div class="d-flex gap-4 flex-wrap">
                        <div>
                          <div class="text-caption text-medium-emphasis">رسوم</div>
                          <div class="text-body-1 font-weight-bold text-error">{{ formatCurrency(Number(form.fees_total) || 0) }}</div>
                        </div>
                        <div class="text-h5 font-weight-light align-self-center">+</div>
                        <div>
                          <div class="text-caption text-medium-emphasis">أتعاب</div>
                          <div class="text-body-1 font-weight-bold text-warning">{{ formatCurrency(Number(form.honorarium_total) || 0) }}</div>
                        </div>
                        <div class="text-h5 font-weight-light align-self-center">=</div>
                        <div>
                          <div class="text-caption text-medium-emphasis">الإجمالي</div>
                          <div class="text-h5 font-weight-bold text-primary">{{ formatCurrency(totalAmount) }}</div>
                        </div>
                      </div>
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-calculator"
                        @click="useSuggestedValues"
                      >
                        استخدام المقترح
                      </VBtn>
                    </div>
                  </VCard>
                </VCol>

                <!-- Dates -->
                <VCol cols="12" sm="6">
                  <AppDateTimePicker
                    v-model="form.invoice_date"
                    label="تاريخ الفاتورة *"
                    :error-messages="form.errors.invoice_date"
                  />
                </VCol>

                <VCol cols="12" sm="6">
                  <AppDateTimePicker
                    v-model="form.due_date"
                    label="تاريخ الاستحقاق"
                    :error-messages="form.errors.due_date"
                  />
                </VCol>

                <!-- Status -->
                <VCol cols="12" sm="6">
                  <AppSelect
                    v-model="form.status"
                    :items="statusOptions"
                    item-title="title"
                    item-value="value"
                    label="حالة الفاتورة"
                    :error-messages="form.errors.status"
                  />
                </VCol>

                <!-- Notes -->
                <VCol cols="12">
                  <AppTextarea
                    v-model="form.notes"
                    label="ملاحظات"
                    rows="3"
                    placeholder="أي ملاحظات على الفاتورة..."
                    :error-messages="form.errors.notes"
                  />
                </VCol>

                <!-- Actions -->
                <VCol cols="12">
                  <div class="d-flex gap-3 justify-end flex-wrap">
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      min-height="44"
                      :href="`/finance/client-files/${clientFile.id}/invoices`"
                    >
                      إلغاء
                    </VBtn>
                    <VBtn
                      type="submit"
                      color="primary"
                      min-height="44"
                      min-width="160"
                      :loading="form.processing"
                      :disabled="!totalAmount"
                    >
                      <VIcon icon="tabler-file-plus" start />
                      إصدار الفاتورة
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>

      <!-- ─── Side: Summaries ────────────────────────────────────────── -->
      <VCol cols="12" lg="5">
        <!-- Custody Totals -->
        <VCard class="content-card mb-4" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2">
            <VIcon icon="tabler-report-analytics" start color="info" />
            ملخص العهد
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <div class="totals-grid">
              <div class="total-row">
                <span class="total-label">رسوم العهد</span>
                <span class="total-value text-error">{{ formatCurrency(totals.total_fees) }}</span>
              </div>
              <div class="total-row">
                <span class="total-label">مصروفات التشغيل</span>
                <span class="total-value text-warning">{{ formatCurrency(totals.total_expenses) }}</span>
              </div>
              <div class="total-row">
                <span class="total-label">الأتعاب المحددة</span>
                <span class="total-value text-warning">{{ formatCurrency(totals.honorarium_amount) }}</span>
              </div>
              <VDivider class="my-2" />
              <div class="total-row font-weight-bold">
                <span class="total-label">الإجمالي الكلي</span>
                <span class="total-value text-primary text-h6">{{ formatCurrency(totals.grand_total) }}</span>
              </div>
              <VDivider class="my-2" />
              <div class="total-row text-success">
                <span class="total-label">مُفوتَر مسبقاً (رسوم)</span>
                <span class="total-value font-weight-medium">{{ formatCurrency(totals.billed_fees) }}</span>
              </div>
              <div class="total-row text-orange">
                <span class="total-label">غير مُفوتَر (رسوم)</span>
                <span class="total-value font-weight-bold">{{ formatCurrency(totals.unbilled_fees) }}</span>
              </div>
            </div>
          </VCardText>
        </VCard>

        <!-- Employees -->
        <VCard v-if="employeeSummary.length" class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2">
            <VIcon icon="tabler-users" start color="primary" />
            مصروفات الموظفين
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-3">
            <div v-for="emp in employeeSummary" :key="emp.employee_id" class="emp-summary-row d-flex align-center justify-space-between pa-2 rounded mb-2">
              <div class="d-flex align-center gap-2 min-w-0">
                <VAvatar color="primary" variant="tonal" size="32">
                  <VIcon icon="tabler-user" size="16" />
                </VAvatar>
                <div class="min-w-0">
                  <div class="text-body-2 font-weight-bold text-truncate">{{ emp.employee_name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ emp.custodies.length }} عهدة</div>
                </div>
              </div>
              <div class="text-end flex-shrink-0">
                <div class="text-body-2 font-weight-bold text-primary">{{ formatCurrency(emp.total_amount) }}</div>
                <div class="text-caption d-flex gap-2 justify-end">
                  <span class="text-error">{{ formatCurrency(emp.total_fees) }}</span>
                  <span class="text-warning">{{ formatCurrency(emp.total_expenses) }}</span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.invoice-create-page {
  padding: 12px;
  max-width: 100%;

  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) {
    padding: 20px;
    max-width: min(1200px, var(--app-content-max-width, 100%));
    margin-inline: auto;
  }
}

.header-card, .content-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
}

.header-card {
  background: linear-gradient(135deg,
    rgba(var(--v-theme-primary), 0.07) 0%,
    rgba(var(--v-theme-surface), 1) 60%
  );
}

.section-title { font-size: 0.9rem; font-weight: 700; }

.amount-field-wrapper {
  border: 1px solid rgba(var(--v-border-color), 0.15);
  background: rgba(var(--v-theme-surface-variant), 0.08);
}

.fees-wrapper { border-color: rgba(var(--v-theme-error), 0.2); background: rgba(var(--v-theme-error), 0.03); }
.honorarium-wrapper { border-color: rgba(var(--v-theme-warning), 0.2); background: rgba(var(--v-theme-warning), 0.03); }

.total-preview-card { border-radius: 12px !important; }

.totals-grid {
  .total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 0;
    .total-label { font-size: 0.875rem; color: rgba(var(--v-theme-on-surface), 0.65); }
    .total-value { font-size: 0.875rem; }
  }
}

.emp-summary-row {
  background: rgba(var(--v-theme-surface-variant), 0.1);
  border: 1px solid rgba(var(--v-border-color), 0.1);
  transition: background 0.15s;
  &:hover { background: rgba(var(--v-theme-primary), 0.04); }
}
</style>
