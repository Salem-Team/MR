<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { useDialog } from '@/composables/useDialog'
import TaxInvoiceFields from '@/components/finance/TaxInvoiceFields.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  costCenters?: { id: number; code: string; name: string }[]
  clients: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null; tax_number?: string | null }>
  contracts: Array<{ id: number; contract_number: string; subject: string; client_id: number; status: string }>
  projects: Array<{ id: number; code: string; name: string; client_id: number; status: string }>
  preselected_client_id?: number | null
  tax_invoice?: { configured: boolean; tax_rate: number; retention_percent: number; currency: string } | null
}>()
const { t } = useI18n()
const { showAlert } = useDialog()
const submitAttempted = ref(false)

const form = useForm({
  cost_center_id: null as number | null,
  client_id: null as number | null,
  client_name: '',
  client_email: '',
  client_phone: '',
  client_address: '',
  contract_id: null as number | null,
  project_id: null as number | null,
  is_tax_invoice: !!props.tax_invoice,
  client_tax_number: '',
  client_commercial_register: '',
  retention_percent: props.tax_invoice?.retention_percent ?? 0,
  currency: props.tax_invoice?.currency ?? 'EGP',
  exchange_rate: null as number | null,
  items: [] as Array<{ description: string; details?: string | null; quantity: number; rate: number; amount: number }>,
  tax_rate: props.tax_invoice?.tax_rate ?? 0,
  status: 'draft',
  invoice_date: new Date().toLocaleDateString('en-CA'),
  due_date: '',
  description: '',
  notes: '',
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

const hasLineItemsErrors = computed(() => {
  return Object.keys(form.errors).some(key => key.startsWith('items.') || key === 'items')
})

const canSubmitInvoice = computed(() => {
  return !!String(form.client_name || '').trim() && !!form.items?.length && props.tax_invoice?.configured !== false
})

function applyInvoiceClientPreset() {
  const id = props.preselected_client_id
  if (!id)
    return
  const c = props.clients.find(x => x.id === id)
  if (!c)
    return
  form.client_id = c.id
  form.client_name = c.name
  form.client_email = c.email
  form.client_phone = c.phone ?? ''
  form.client_address = c.address ?? ''
  form.client_tax_number = c.tax_number ?? ''
  if (!String(form.description || '').trim())
    form.description = `فاتورة — ${c.name}`
}

applyInvoiceClientPreset()
watch(() => props.preselected_client_id, () => applyInvoiceClientPreset())

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'ريال سعودي (SAR)', value: 'SAR' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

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

  form.items.push({
    description: '',
    quantity: 1,
    rate: 0,
    amount: 0,
  })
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

function calculateTotals() {
  // Totals are calculated via computed properties
}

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
  submitAttempted.value = true
  if (!form.items || form.items.length === 0) {
    form.setError('items', 'يجب إضافة عنصر واحد على الأقل')
    showAlert('يجب إضافة عنصر واحد على الأقل', 'warning')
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
  })).post('/finance/invoices', {
    preserveScroll: true,
  })
}

// Add initial item on mount
addItem()
</script>

<template>
  <Head :title="t('Create New Invoice')" />

  <VRow>
    <VCol cols="12">
      <VCard class="invoice-create-hero mb-4">
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 mb-1">
              {{ tax_invoice ? 'إنشاء فاتورة ضريبية' : 'إنشاء فاتورة جديدة' }}
            </h2>
          </div>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/invoices')"
          >
            <VIcon
              icon="tabler-arrow-right"
              start
            />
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
              v-if="tax_invoice && !tax_invoice.configured"
              type="warning"
              variant="tonal"
              class="mb-4"
            >
              أكمل اسم المنشأة ورقمها الضريبي أولاً من
              <a href="/system/settings/modules/tax_invoice">إعدادات الفاتورة الضريبية</a>.
            </VAlert>
            <VAlert
              type="info"
              variant="tonal"
              class="mb-4"
              icon="tabler-info-circle"
            >
              ابدأ باختيار العميل، ثم أضف البنود، وبعدها راجع الإجمالي قبل الحفظ.
            </VAlert>

            <!-- Client Information -->
            <VRow class="section-card-wrap">
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  بيانات العميل والربط
                </h3>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  يمكنك اختيار عميل موجود وسيتم تعبئة بياناته تلقائياً.
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.client_id"
                  :items="clients.map(c => ({ title: c.name + (c.email ? ` (${c.email})` : ''), value: c.id }))"
                  label="اختر عميل موجود (اختياري)"
                  clearable
                  @update:model-value="onClientChange"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.contract_id"
                  :items="filteredContracts.map(c => ({ title: `${c.contract_number} - ${c.subject}`, value: c.id }))"
                  label="العقد (اختياري)"
                  clearable
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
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

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.client_name"
                  label="اسم العميل *"
                  placeholder="أدخل اسم العميل"
                  :error-messages="form.errors.client_name"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.client_email"
                  label="البريد الإلكتروني"
                  type="email"
                  placeholder="example@email.com"
                  :error-messages="form.errors.client_email"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.client_phone"
                  label="رقم الهاتف"
                  placeholder="+966501234567"
                  :error-messages="form.errors.client_phone"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.currency"
                  :items="currencyOptions"
                  label="العملة *"
                  :error-messages="form.errors.currency"
                />
              </VCol>
              <ExchangeRateField :form="form" :amount="calculatedTotal" />

              <VCol cols="12">
                <AppTextarea
                  v-model="form.client_address"
                  label="العنوان"
                  placeholder="عنوان العميل"
                  rows="2"
                  :error-messages="form.errors.client_address"
                />
              </VCol>
              <TaxInvoiceFields v-if="tax_invoice" :form="form" />
            </VRow>

            <VDivider class="my-4" />

            <!-- Invoice Dates -->
            <VRow>
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  التواريخ الأساسية
                </h3>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  حدّد تاريخ الإصدار وتاريخ الاستحقاق لمتابعة التحصيل بدقة.
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.invoice_date"
                  label="تاريخ الفاتورة *"
                  :error-messages="form.errors.invoice_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.due_date"
                  label="تاريخ الاستحقاق"
                  :error-messages="form.errors.due_date"
                />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <!-- Line Items -->
            <VRow class="section-card-wrap">
              <VCol cols="12">
                <div class="d-flex align-center justify-space-between mb-4">
                  <h3 class="text-h6">
                    عناصر الفاتورة
                  </h3>
                  <VBtn
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="addItem"
                  >
                    إضافة عنصر
                  </VBtn>
                </div>

                <VAlert
                  v-if="form.errors.items"
                  type="warning"
                  variant="tonal"
                  class="mb-4"
                >
                  {{ form.errors.items }}
                </VAlert>

                <div class="line-items-table-wrap">
                  <VTable>
                    <thead>
                      <tr>
                        <th>{{ tax_invoice ? 'البند' : 'الوصف' }} <span class="required-star">*</span></th>
                        <th v-if="tax_invoice">الوصف</th>
                        <th>الكمية <span class="required-star">*</span></th>
                        <th>السعر <span class="required-star">*</span></th>
                        <th>المبلغ</th>
                        <th>الإجراءات</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(item, index) in form.items"
                        :key="index"
                      >
                        <td>
                          <AppTextField
                            v-model="item.description"
                            placeholder="وصف العنصر"
                            density="compact"
                            :error-messages="form.errors[`items.${index}.description`]"
                          />
                        </td>
                        <td v-if="tax_invoice">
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
                            :error-messages="form.errors[`items.${index}.quantity`]"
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
                            :error-messages="form.errors[`items.${index}.rate`]"
                            @update:model-value="calculateItemAmount(index)"
                          />
                        </td>
                        <td>
                          <span class="text-body-1 font-weight-medium">
                            {{ formatNumber(item.amount || 0) }}
                          </span>
                        </td>
                        <td>
                          <VBtn
                            icon
                            size="small"
                            color="error"
                            variant="text"
                            @click="removeItem(index)"
                          >
                            <VIcon icon="tabler-trash" />
                          </VBtn>
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                </div>

                <DsEmptyState
                  v-if="(!form.items || form.items.length === 0) && submitAttempted"
                  compact
                  class="mt-4"
                  title="أضف بنود الفاتورة"
                  description="لا يمكن الإرسال بدون بنود — استخدم «إضافة عنصر» أعلاه."
                  icon="tabler-list-details"
                />
              </VCol>
            </VRow>

            <!-- Totals Summary -->
            <VRow
              v-if="form.items && form.items.length > 0"
              class="mt-4"
            >
              <VCol
                cols="12"
                md="6"
                offset-md="6"
              >
                <VCard variant="outlined" class="totals-premium-card">
                  <VCardText>
                    <div class="d-flex justify-space-between mb-2">
                      <span>المجموع الفرعي:</span>
                      <span class="font-weight-medium">
                        {{ formatNumber(calculatedSubtotal) }} {{ form.currency }}
                      </span>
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
                        :error-messages="form.errors.tax_rate"
                        @update:model-value="calculateTotals"
                      />
                    </div>
                    <div class="d-flex justify-space-between mb-2">
                      <span>مبلغ الضريبة:</span>
                      <span class="font-weight-medium">
                        {{ formatNumber(calculatedTaxAmount) }} {{ form.currency }}
                      </span>
                    </div>
                    <div v-if="tax_invoice" class="d-flex justify-space-between align-center mb-2">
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
                    <div v-if="tax_invoice" class="d-flex justify-space-between mb-2">
                      <span>مبلغ خصم الضمان:</span>
                      <span class="font-weight-medium">{{ formatNumber(calculatedRetention) }} {{ form.currency }}</span>
                    </div>
                    <VDivider class="my-2" />
                    <div class="d-flex justify-space-between">
                      <span class="text-h6 font-weight-bold">الإجمالي:</span>
                      <span class="text-h6 font-weight-bold">
                        {{ formatNumber(calculatedTotal) }} {{ form.currency }}
                      </span>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <!-- Additional Details -->
            <VRow>
              <VCol cols="12">
                <h3 class="section-title mb-1">
                  معلومات إضافية
                </h3>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  أضف الحالة والوصف والملاحظات لتوضيح الفاتورة للفريق والعميل.
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة *"
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  placeholder="وصف إضافي للفاتورة"
                  rows="4"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  placeholder="ملاحظات إضافية"
                  rows="3"
                  :error-messages="form.errors.notes"
                />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <!-- Submit Buttons -->
            <VRow>
              <VCol cols="12">
                <div class="d-flex flex-wrap align-center justify-space-between gap-3">
                  <span class="text-body-2 text-medium-emphasis">
                    سيتم حفظ الفاتورة مع جميع البنود والحسابات تلقائياً.
                  </span>
                  <div class="d-flex gap-3">
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      @click="$inertia.visit('/finance/invoices')"
                    >
                      إلغاء
                    </VBtn>
                    <VBtn
                      type="submit"
                      :loading="form.processing"
                      :disabled="!canSubmitInvoice"
                    >
                      حفظ الفاتورة
                    </VBtn>
                  </div>
                </div>
                <div class="d-flex gap-4 mt-2">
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
                <VAlert
                  v-if="hasLineItemsErrors"
                  type="warning"
                  variant="tonal"
                  class="mt-4"
                >
                  يوجد أخطاء في البنود. راجع الحقول المظللة داخل جدول العناصر.
                </VAlert>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.invoice-create-hero {
  border: 1px solid rgba(var(--v-border-color), .5);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), .08), rgba(var(--v-theme-surface), .95));
}

.section-card-wrap {
  border: 1px solid rgba(var(--v-border-color), .35);
  border-radius: 12px;
  padding: .5rem;
  margin-inline: 0;
}

.totals-premium-card {
  border-color: rgba(var(--v-theme-primary), .35);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), .06), rgba(var(--v-theme-surface), .95));
}

.section-title {
  font-size: 1rem;
  font-weight: 700;
}

.line-items-table-wrap {
  overflow-x: auto;
}
</style>
