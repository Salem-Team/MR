<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const { t } = useI18n()

const form = useForm({
  government_entity: '',
  invoice_number: '',
  currency: 'EGP',
  items: [] as Array<{ description: string; quantity: number; rate: number; amount: number }>,
  tax_rate: 0,
  status: 'draft',
  invoice_date: new Date().toISOString().split('T')[0],
  due_date: '',
  description: '',
  notes: '',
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

function calculateItemAmount(item: any) {
  item.amount = item.quantity * item.rate
  calculateTotals()
}

const subtotal = computed(() => {
  return form.items.reduce((sum, item) => sum + (item.amount || 0), 0)
})

const taxAmount = computed(() => {
  return subtotal.value * (form.tax_rate / 100)
})

const total = computed(() => {
  return subtotal.value + taxAmount.value
})

const canSubmitInvoice = computed(() => {
  return !!String(form.government_entity || '').trim() && !!form.items.length
})

function calculateTotals() {
  void subtotal.value
  void taxAmount.value
  void total.value
}

function submit() {
  form.post('/finance/government-invoices', {
    preserveScroll: true,
  })
}

addItem()
</script>

<template>
  <Head :title="t('Add New Government Invoice')" />

  <VRow>
    <VCol cols="12">
      <VCard class="gov-invoice-hero mb-4">
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 mb-1">
              إنشاء فاتورة حكومية جديدة
            </h2>
            <p class="text-body-2 text-medium-emphasis mb-0">
              أدخل بيانات الجهة ثم أضف البنود وسيتم حساب الإجماليات تلقائياً.
            </p>
          </div>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/government-invoices')"
          >
            <VIcon icon="tabler-arrow-right" start />
            رجوع
          </VBtn>
        </VCardText>
      </VCard>

      <VCard>
        <VCardTitle class="text-h6">
          بيانات الفاتورة
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VAlert type="info" variant="tonal" class="mb-4" icon="tabler-info-circle">
              الخطوات: بيانات الجهة، البنود، مراجعة الإجمالي، ثم الحفظ.
            </VAlert>

            <VRow class="section-card-wrap">
              <VCol cols="12">
                <h3 class="section-title mb-1">البيانات الأساسية</h3>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.government_entity"
                  label="الجهة الحكومية"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.invoice_number"
                  label="رقم الفاتورة"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.invoice_date"
                  label="تاريخ الفاتورة"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.due_date"
                  label="تاريخ الاستحقاق"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="form.currency"
                  :items="currencyOptions"
                  label="العملة"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  rows="3"
                />
              </VCol>
            </VRow>

            <VDivider class="my-4" />

            <div class="d-flex justify-space-between align-center mb-4">
              <h6>الأصناف</h6>
              <VBtn
                color="primary"
                prepend-icon="tabler-plus"
                @click="addItem"
              >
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
                  <tr
                    v-for="(item, index) in form.items"
                    :key="index"
                  >
                    <td>
                      <AppTextField
                        v-model="item.description"
                        density="compact"
                        hide-details
                      />
                    </td>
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
                    <td>{{ item.amount.toFixed(2) }}</td>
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
              v-if="!form.items.length"
              compact
              class="mt-4"
              title="أضف بنود الفاتورة"
              description="لا يمكن الحفظ بدون بند واحد على الأقل."
              icon="tabler-list-details"
            />

            <VRow class="mt-4">
              <VCol
                cols="12"
                md="6"
                offset-md="6"
              >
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
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                />
              </VCol>
            </VRow>

            <div class="d-flex flex-wrap align-center justify-space-between gap-3 mt-4">
              <span class="text-body-2 text-medium-emphasis">
                سيتم حفظ الفاتورة مع البنود والحسابات الحالية.
              </span>
              <div class="d-flex gap-3">
                <VBtn
                  variant="outlined"
                  @click="$inertia.visit('/finance/government-invoices')"
                >
                  إلغاء
                </VBtn>
                <VBtn
                  type="submit"
                  color="primary"
                  :disabled="!canSubmitInvoice"
                >
                  حفظ الفاتورة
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
