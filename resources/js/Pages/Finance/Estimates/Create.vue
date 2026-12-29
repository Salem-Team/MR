<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clients?: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null }>
}>()

const { t } = useI18n()

const form = useForm({
  client_id: null as number | null,
  client_name: '',
  client_email: '',
  client_phone: '',
  client_address: '',
  currency: 'EGP',
  items: [] as Array<{ description: string; quantity: number; rate: number; amount: number }>,
  tax_rate: 0,
  status: 'draft',
  estimate_date: new Date().toLocaleDateString('en-CA'),
  expiry_date: '',
  description: '',
  notes: '',
})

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

function calculateTotals() {
  // Trigger reactivity (touch refs)
  void subtotal.value
  void taxAmount.value
  void total.value
}

function submit() {
  form.post('/finance/estimates', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Add New Estimate')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إنشاء تقدير جديد</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.client_id"
                  :items="props.clients?.map(c => ({ title: c.name, value: c.id })) || []"
                  label="العميل *"
                  placeholder="اختر العميل"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.estimate_date"
                  label="تاريخ التقدير *"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.expiry_date"
                  label="تاريخ الانتهاء"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.currency"
                  label="العملة *"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'مسودة', value: 'draft' },
                    { title: 'مرسلة', value: 'sent' },
                  ]"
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

            <VTable>
              <thead>
                <tr>
                  <th>الوصف</th>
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

            <VRow class="mt-4">
              <VCol
                cols="12"
                md="6"
                offset-md="6"
              >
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

            <div class="d-flex gap-4 mt-4">
              <VBtn
                type="submit"
                color="primary"
              >
                حفظ
              </VBtn>
              <VBtn
                variant="outlined"
                @click="$inertia.visit('/finance/estimates')"
              >
                إلغاء
              </VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
