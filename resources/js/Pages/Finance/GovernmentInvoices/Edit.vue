<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  governmentInvoice: {
    id: number
    invoice_number: string
    government_entity: string
    items: Array<{ description?: string; quantity?: number; rate?: number; amount?: number }>
    tax_rate: number
    currency: string
    status: string
    invoice_date: string
    due_date: string | null
    description: string | null
    notes: string | null
  }
}>()

const { t } = useI18n()

function itemsWithAmount(items: Array<{ description?: string; quantity?: number; rate?: number; amount?: number }>) {
  return (items || []).map(item => ({
    description: item.description ?? '',
    quantity: item.quantity ?? 1,
    rate: item.rate ?? 0,
    amount: (item.quantity ?? 0) * (item.rate ?? 0),
  }))
}

const form = useForm({
  government_entity: props.governmentInvoice.government_entity,
  invoice_number: props.governmentInvoice.invoice_number ?? '',
  currency: props.governmentInvoice.currency,
  items: itemsWithAmount(props.governmentInvoice.items),
  tax_rate: props.governmentInvoice.tax_rate,
  status: props.governmentInvoice.status,
  invoice_date: props.governmentInvoice.invoice_date,
  due_date: props.governmentInvoice.due_date ?? '',
  description: props.governmentInvoice.description ?? '',
  notes: props.governmentInvoice.notes ?? '',
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
]

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'مقدمة', value: 'submitted' },
]

function addItem() {
  form.items.push({ description: '', quantity: 1, rate: 0, amount: 0 })
}

function removeItem(index: number) {
  form.items.splice(index, 1)
  calculateTotals()
}

function calculateItemAmount(item: { quantity: number; rate: number; amount: number }) {
  item.amount = item.quantity * item.rate
  calculateTotals()
}

const subtotal = computed(() => form.items.reduce((sum, item) => sum + (item.amount || 0), 0))
const taxAmount = computed(() => subtotal.value * (form.tax_rate / 100))
const total = computed(() => subtotal.value + taxAmount.value)
const canSubmitInvoice = computed(() => {
  return !!String(form.government_entity || '').trim() && !!form.items.length
})

function calculateTotals() {
  void subtotal.value
  void taxAmount.value
  void total.value
}

function submit() {
  form.put(`/finance/government-invoices/${props.governmentInvoice.id}`, { preserveScroll: true })
}

onMounted(() => {
  if (form.items.length === 0)
    addItem()
})
</script>

<template>
  <Head :title="t('Edit Government Invoice')" />

  <VRow>
    <VCol cols="12">
      <VCard class="gov-invoice-hero mb-4">
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 mb-1">
              تعديل الفاتورة الحكومية {{ governmentInvoice.invoice_number }}
            </h2>
            <p class="text-body-2 text-medium-emphasis mb-0">
              حدّث البيانات والبنود مع مراجعة الإجمالي قبل الحفظ.
            </p>
          </div>
          <VBtn variant="text" :href="`/finance/government-invoices/${governmentInvoice.id}`">
            <VIcon icon="tabler-arrow-right" start />
            رجوع
          </VBtn>
        </VCardText>
      </VCard>

      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h6">بيانات الفاتورة</span>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VAlert type="info" variant="tonal" class="mb-4" icon="tabler-info-circle">
              عدّل البنود المطلوبة ثم احفظ لتحديث الفاتورة الحكومية.
            </VAlert>

            <VRow class="section-card-wrap">
              <VCol cols="12">
                <h3 class="section-title mb-1">البيانات الأساسية</h3>
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.government_entity" label="الجهة الحكومية" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.invoice_number" label="رقم الفاتورة" />
              </VCol>
              <VCol cols="12" md="3">
                <AppDateTimePicker v-model="form.invoice_date" label="تاريخ الفاتورة" />
              </VCol>
              <VCol cols="12" md="3">
                <AppDateTimePicker v-model="form.due_date" label="تاريخ الاستحقاق" />
              </VCol>
              <VCol cols="12" md="3">
                <AppSelect
                  v-model="form.currency"
                  :items="currencyOptions"
                  label="العملة"
                />
              </VCol>
              <VCol cols="12" md="3">
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.description" label="الوصف" rows="3" />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <div class="d-flex justify-space-between align-center mb-4">
              <h6>الأصناف</h6>
              <VBtn color="primary" prepend-icon="tabler-plus" @click="addItem">
                إضافة صنف
              </VBtn>
            </div>

            <div class="line-items-table-wrap">
              <VTable>
                <thead>
                  <tr>
                    <th>الوصف</th>
                    <th>الكمية</th>
                    <th>السعر</th>
                    <th>المبلغ</th>
                    <th>الإجراءات</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, index) in form.items" :key="index">
                    <td><AppTextField v-model="item.description" density="compact" hide-details /></td>
                    <td>
                      <AppTextField
                        v-model.number="item.quantity"
                        type="number"
                        density="compact"
                        hide-details
                        @update:model-value="calculateItemAmount(item)"
                      />
                    </td>
                    <td>
                      <AppTextField
                        v-model.number="item.rate"
                        type="number"
                        density="compact"
                        hide-details
                        @update:model-value="calculateItemAmount(item)"
                      />
                    </td>
                    <td>{{ (item.amount ?? 0).toFixed(2) }}</td>
                    <td>
                      <VBtn icon size="small" color="error" variant="text" @click="removeItem(index)">
                        <VIcon icon="tabler-trash" />
                      </VBtn>
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>
            <DsEmptyState
              v-if="!form.items.length"
              compact
              class="mt-4"
              title="أضف بنود الفاتورة"
              description="لا يمكن الحفظ بدون بند واحد على الأقل."
              icon="tabler-list-details"
            />

            <VRow class="mt-4">
              <VCol cols="12" md="6" offset-md="6">
                <div class="d-flex justify-space-between align-center mb-2">
                  <span>الضريبة (%):</span>
                  <AppTextField
                    v-model.number="form.tax_rate"
                    type="number"
                    step="0.01"
                    min="0"
                    max="100"
                    density="compact"
                    class="col-min-120"
                    hide-details
                  />
                </div>
                <div class="d-flex justify-space-between mb-2">
                  <span>المجموع الفرعي:</span>
                  <span>{{ subtotal.toFixed(2) }} {{ form.currency }}</span>
                </div>
                <div class="d-flex justify-space-between mb-2">
                  <span>الضريبة ({{ form.tax_rate }}%):</span>
                  <span>{{ taxAmount.toFixed(2) }} {{ form.currency }}</span>
                </div>
                <VDivider class="my-2" />
                <div class="d-flex justify-space-between font-weight-bold">
                  <span>الإجمالي:</span>
                  <span>{{ total.toFixed(2) }} {{ form.currency }}</span>
                </div>
              </VCol>
            </VRow>

            <VRow class="mt-4">
              <VCol cols="12">
                <AppTextarea v-model="form.notes" label="ملاحظات" rows="3" />
              </VCol>
            </VRow>

            <div class="d-flex flex-wrap align-center justify-space-between gap-3 mt-4">
              <span class="text-body-2 text-medium-emphasis">
                سيتم تحديث الفاتورة والبنود الحالية بعد الحفظ.
              </span>
              <div class="d-flex gap-3">
                <VBtn variant="outlined" :href="`/finance/government-invoices/${governmentInvoice.id}`">
                  إلغاء
                </VBtn>
                <VBtn type="submit" color="primary" :disabled="!canSubmitInvoice">
                  حفظ التعديلات
                </VBtn>
              </div>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.gov-invoice-hero {
  border: 1px solid rgba(var(--v-border-color), .5);
  background: linear-gradient(135deg, rgba(var(--v-theme-warning), .08), rgba(var(--v-theme-surface), .95));
}

.section-card-wrap {
  border: 1px solid rgba(var(--v-border-color), .35);
  border-radius: 12px;
  padding: .5rem;
  margin-inline: 0;
}

.section-title {
  font-size: 1rem;
  font-weight: 700;
}

.line-items-table-wrap {
  overflow-x: auto;
}
</style>
