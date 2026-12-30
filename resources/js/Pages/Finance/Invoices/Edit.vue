<script setup lang="ts">
import { computed, ref } from 'vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { useDialog } from '@/composables/useDialog'
import TaxInvoiceFields from '@/components/finance/TaxInvoiceFields.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  costCenters?: { id: number; code: string; name: string }[]
  invoice: {
    id: number
    invoice_number: string
    client_id: number | null
    client_name: string
    client_email: string | null
    client_phone: string | null
    client_address: string | null
    is_tax_invoice: boolean
    client_tax_number: string | null
    client_commercial_register: string | null
    retention_percent: number
    contract_id: number | null
    project_id: number | null
    items: Array<{ description: string; details?: string | null; quantity: number; rate: number; amount: number }>
    tax_rate: number
    currency: string
    exchange_rate: number
    status: string
    invoice_date: string
    due_date: string | null
    description: string | null
    notes: string | null
  }
  clients: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null; tax_number?: string | null }>
  contracts: Array<{ id: number; contract_number: string; subject: string; client_id: number; status: string }>
  projects: Array<{ id: number; code: string; name: string; client_id: number; status: string }>
}>()
const { t } = useI18n()
const { showAlert } = useDialog()

const form = useForm({
  cost_center_id: (props.invoice as any).cost_center_id as number | null,
  client_id: props.invoice.client_id,
  client_name: props.invoice.client_name || '',
  client_email: props.invoice.client_email || '',
  client_phone: props.invoice.client_phone || '',
  client_address: props.invoice.client_address || '',
  client_tax_number: props.invoice.client_tax_number || '',
  client_commercial_register: props.invoice.client_commercial_register || '',
  retention_percent: props.invoice.retention_percent,
  contract_id: props.invoice.contract_id,
  project_id: props.invoice.project_id,
  currency: props.invoice.currency,
  exchange_rate: Number(props.invoice.exchange_rate) === 1 ? null : props.invoice.exchange_rate, // 1 = لم يُكتب سعر بعد
  items: (props.invoice.items && Array.isArray(props.invoice.items)
    ? props.invoice.items.map(i => ({
      description: i.description || '',
      details: i.details || '',
      quantity: Number(i.quantity) || 0,
      rate: Number(i.rate) || 0,
      amount: Number(i.amount) || 0,
    }))
    : []) as Array<{ description: string; details?: string | null; quantity: number; rate: number; amount: number }>,
  tax_rate: Number(props.invoice.tax_rate) || 0,
  status: props.invoice.status,
  invoice_date: props.invoice.invoice_date || new Date().toLocaleDateString('en-CA'),
  due_date: props.invoice.due_date || '',
  description: props.invoice.description || '',
  notes: props.invoice.notes || '',
  fiscal_period_id: null as number | null,
})

const filteredContracts = computed(() => {
  if (!form.client_id)
    return props.contracts
  return props.contracts.filter(c => c.client_id === form.client_id)
})

const filteredProjects = computed(() => {
  if (!form.client_id)
    return props.projects
  return props.projects.filter(p => p.client_id === form.client_id)
})

const calculatedSubtotal = computed(() => {
  if (!form.items || form.items.length === 0)
    return 0
  return form.items.reduce((sum, item) => sum + (Number.parseFloat(String(item.amount)) || 0), 0)
})

const calculatedTaxAmount = computed(() => {
  const taxRate = Number.parseFloat(String(form.tax_rate)) || 0
  return (calculatedSubtotal.value * taxRate) / 100
})

const calculatedRetention = computed(() => (calculatedSubtotal.value * (Number(form.retention_percent) || 0)) / 100)

const calculatedTotal = computed(() => {
  return calculatedSubtotal.value + calculatedTaxAmount.value - calculatedRetention.value
})

const canSubmitInvoice = computed(() => {
  return !!String(form.client_name || '').trim() && !!form.items?.length
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'ريال سعودي (SAR)', value: 'SAR' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

/** الضريبية بعد إصدارها: الحالة والاستحقاق والملاحظات فقط */
const locked = computed(() => props.invoice.is_tax_invoice && props.invoice.status !== 'draft')

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'مرسلة', value: 'sent' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'مدفوعة جزئياً', value: 'partially_paid' },
  { title: 'متأخرة', value: 'overdue' },
  { title: 'ملغاة', value: 'cancelled' },
]

function addItem() {
  if (!form.items)
    form.items = []
  form.items.push({ description: '', quantity: 1, rate: 0, amount: 0 })
}

function removeItem(index: number) {
  form.items.splice(index, 1)
  calculateTotals()
}

function calculateItemAmount(index: number) {
  if (form.items[index]) {
    const quantity = Number.parseFloat(String(form.items[index].quantity)) || 0
    const rate = Number.parseFloat(String(form.items[index].rate)) || 0
    form.items[index].amount = quantity * rate
    calculateTotals()
  }
}

function calculateTotals() {}

function onClientChange() {
  if (form.client_id) {
    const client = props.clients.find(c => c.id === form.client_id)
    if (client) {
      form.client_name = client.name
      form.client_email = client.email || ''
      form.client_phone = client.phone || ''
      form.client_address = client.address || ''
      form.client_tax_number = client.tax_number || ''
    }
  }
  else {
    form.client_name = ''
    form.client_email = ''
    form.client_phone = ''
    form.client_address = ''
    form.client_tax_number = ''
  }
}

function formatNumber(num: number) {
  return Number.parseFloat(String(num)).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function submit() {
  if (!form.items || form.items.length === 0) {
    showAlert('يجب إضافة عنصر واحد على الأقل', 'error')
    return
  }
  const itemsToSubmit = form.items.map(item => ({
    description: item.description,
    details: item.details || null,
    quantity: Number.parseFloat(String(item.quantity)) || 0,
    rate: Number.parseFloat(String(item.rate)) || 0,
    amount: Number.parseFloat(String(item.amount)) || 0,
  }))
  form.transform(data => ({
    ...data,
    items: itemsToSubmit,
    subtotal: calculatedSubtotal.value,
    tax_amount: calculatedTaxAmount.value,
    total: calculatedTotal.value,
  })).put(`/finance/invoices/${props.invoice.id}`, {
    preserveScroll: true,
    onSuccess: () => router.visit(`/finance/invoices/${props.invoice.id}`),
  })
}

if (!form.items || form.items.length === 0)
  addItem()
</script>

<template>
  <Head :title="`تعديل فاتورة ${invoice.invoice_number}`" />

  <VRow>
    <VCol cols="12">
      <VCard class="invoice-edit-hero mb-4">
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 mb-1">
              تعديل الفاتورة {{ invoice.invoice_number }}
            </h2>
          </div>
          <VBtn variant="text" @click="router.visit(`/finance/invoices/${invoice.id}`)">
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
            <VAlert
              v-if="locked"
              type="warning"
              variant="tonal"
              class="mb-4"
            >
              الفاتورة الضريبية الصادرة لا تُعدَّل بنودها ولا بيانات العميل. يُحفظ هنا تغيير الحالة وتاريخ الاستحقاق والوصف والملاحظات فقط.
            </VAlert>
            <VAlert
              type="info"
              variant="tonal"
              class="mb-4"
              icon="tabler-info-circle"
            >
              عدّل البنود أو البيانات المطلوبة، ثم راجع الإجمالي قبل الحفظ.
            </VAlert>

            <VRow class="section-card-wrap" :inert="locked">
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  بيانات العميل والربط
                </h3>
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.client_id"
                  :items="clients.map(c => ({ title: c.name + (c.email ? ` (${c.email})` : ''), value: c.id }))"
                  label="اختر عميل موجود (اختياري)"
                  clearable
                  @update:model-value="onClientChange"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.contract_id"
                  :items="filteredContracts.map(c => ({ title: `${c.contract_number} - ${c.subject}`, value: c.id }))"
                  label="العقد (اختياري)"
                  clearable
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.project_id"
                  :items="filteredProjects.map(p => ({ title: `${p.code} - ${p.name}`, value: p.id }))"
                  label="المشروع (اختياري)"
                  clearable
                />
              </VCol>
              <VCol cols="12" md="6">
                <CostCenterSelect
                  v-model="form.cost_center_id"
                  :centers="costCenters"
                  :error-messages="form.errors.cost_center_id"
                />
              </VCol>

              <VCol cols="12" md="6">
                <AppTextField v-model="form.client_name" label="اسم العميل *" :error-messages="form.errors.client_name" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.client_email" label="البريد الإلكتروني" type="email" :error-messages="form.errors.client_email" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.client_phone" label="رقم الهاتف" :error-messages="form.errors.client_phone" />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect v-model="form.currency" :items="currencyOptions" label="العملة *" :error-messages="form.errors.currency" />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.client_address" label="العنوان" rows="2" :error-messages="form.errors.client_address" />
              </VCol>
              <TaxInvoiceFields v-if="invoice.is_tax_invoice" :form="form" />
            </VRow>
            <!-- خارج الجزء المقفول: السعر قيمة دفترية تُصحَّح حتى بعد إصدار الفاتورة الضريبية -->
            <VRow>
              <ExchangeRateField :form="form" :amount="calculatedTotal" />
            </VRow>

            <VDivider class="my-4" />

            <VRow>
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  التواريخ الأساسية
                </h3>
              </VCol>
              <VCol cols="12" md="6">
                <AppDateTimePicker v-model="form.invoice_date" label="تاريخ الفاتورة *" :error-messages="form.errors.invoice_date" />
              </VCol>
              <VCol cols="12" md="6">
                <AppDateTimePicker v-model="form.due_date" label="تاريخ الاستحقاق" :error-messages="form.errors.due_date" />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <VRow :inert="locked">
              <VCol cols="12">
                <div class="d-flex align-center justify-space-between mb-4">
                  <h3 class="text-h6">
                    عناصر الفاتورة
                  </h3>
                  <VBtn color="primary" prepend-icon="tabler-plus" @click="addItem">
                    إضافة عنصر
                  </VBtn>
                </div>
                <div class="line-items-table-wrap">
                  <VTable>
                    <thead>
                      <tr>
                        <th>{{ invoice.is_tax_invoice ? 'البند' : 'الوصف' }} <span class="required-star">*</span></th>
                        <th v-if="invoice.is_tax_invoice">الوصف</th>
                        <th>الكمية <span class="required-star">*</span></th>
                        <th>السعر <span class="required-star">*</span></th>
                        <th>المبلغ</th>
                        <th>الإجراءات</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(item, index) in form.items" :key="index">
                        <td>
                          <AppTextField v-model="item.description" placeholder="وصف العنصر" density="compact" hide-details />
                        </td>
                        <td v-if="invoice.is_tax_invoice">
                          <AppTextField
                            v-model="item.details"
                            placeholder="تفاصيل (اختياري)"
                            density="compact"
                            :error-messages="form.errors[`items.${index}.details`]"
                          />
                        </td>
                        <td>
                          <AppTextField
                            v-model.number="item.quantity"
                            type="number"
                            step="0.01"
                            min="0"
                            density="compact"
                            hide-details
                            @update:model-value="calculateItemAmount(index)"
                          />
                        </td>
                        <td>
                          <AppTextField
                            v-model.number="item.rate"
                            type="number"
                            step="0.01"
                            min="0"
                            density="compact"
                            hide-details
                            @update:model-value="calculateItemAmount(index)"
                          />
                        </td>
                        <td><span class="text-body-1 font-weight-medium">{{ formatNumber(item.amount || 0) }}</span></td>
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
                  v-if="!form.items || form.items.length === 0"
                  compact
                  class="mt-4"
                  title="لا بنود في الفاتورة"
                  description="أضف سطور البنود باستخدام «إضافة عنصر» أعلاه لحساب المجموع والضريبة."
                  icon="tabler-list-details"
                />
              </VCol>
            </VRow>

            <VRow v-if="form.items && form.items.length > 0" class="mt-4" :inert="locked">
              <VCol cols="12" md="6" offset-md="6">
                <VCard variant="outlined">
                  <VCardText>
                    <div class="d-flex justify-space-between mb-2">
                      <span>المجموع الفرعي:</span>
                      <span class="font-weight-medium">{{ formatNumber(calculatedSubtotal) }} {{ form.currency }}</span>
                    </div>
                    <div class="d-flex justify-space-between align-center mb-2">
                      <span>نسبة الضريبة (%):</span>
                      <AppTextField
                        v-model.number="form.tax_rate"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        density="compact"
                        class="col-min-120"
                        hide-details
                        @update:model-value="calculateTotals"
                      />
                    </div>
                    <div class="d-flex justify-space-between mb-2">
                      <span>مبلغ الضريبة:</span>
                      <span class="font-weight-medium">{{ formatNumber(calculatedTaxAmount) }} {{ form.currency }}</span>
                    </div>
                    <div v-if="invoice.is_tax_invoice" class="d-flex justify-space-between align-center mb-2">
                      <span>خصم ضمان أعمال (%):</span>
                      <AppTextField
                        v-model.number="form.retention_percent"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        density="compact"
                        class="col-min-120"
                        :error-messages="form.errors.retention_percent"
                      />
                    </div>
                    <div v-if="invoice.is_tax_invoice" class="d-flex justify-space-between mb-2">
                      <span>مبلغ خصم الضمان:</span>
                      <span class="font-weight-medium">{{ formatNumber(calculatedRetention) }} {{ form.currency }}</span>
                    </div>
                    <VDivider class="my-2" />
                    <div class="d-flex justify-space-between">
                      <span class="text-h6 font-weight-bold">الإجمالي:</span>
                      <span class="text-h6 font-weight-bold">{{ formatNumber(calculatedTotal) }} {{ form.currency }}</span>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <VRow>
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  معلومات إضافية
                </h3>
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect v-model="form.status" :items="statusOptions" label="الحالة *" :error-messages="form.errors.status" />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.description" label="الوصف" rows="4" :error-messages="form.errors.description" />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.notes" label="ملاحظات" rows="3" :error-messages="form.errors.notes" />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <VRow>
              <VCol cols="12">
                <div class="d-flex flex-wrap align-center justify-space-between gap-3">
                  <span class="text-body-2 text-medium-emphasis">
                    سيتم تحديث الفاتورة وحساب الإجماليات مباشرة بعد الحفظ.
                  </span>
                  <div class="d-flex gap-3">
                    <VBtn variant="tonal" color="secondary" @click="router.visit(`/finance/invoices/${invoice.id}`)">
                      إلغاء
                    </VBtn>
                    <VBtn type="submit" :loading="form.processing" :disabled="!canSubmitInvoice">
                      حفظ التعديلات
                    </VBtn>
                  </div>
                </div>
                <div class="mt-2">
                  <VBtn
                    v-if="!canSubmitInvoice"
                    variant="text"
                    color="warning"
                    prepend-icon="tabler-alert-circle"
                    class="px-0"
                  >
                    تأكد من إدخال اسم العميل وإضافة بند واحد على الأقل
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.invoice-edit-hero {
  border: 1px solid rgba(var(--v-border-color), .5);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), .08), rgba(var(--v-theme-surface), .95));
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
