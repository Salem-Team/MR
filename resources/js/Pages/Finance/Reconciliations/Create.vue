<script setup lang="ts">
import { computed } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  type: string
  entities: Array<{ id: number; [key: string]: any }>
}>()

const { t } = useI18n()

const form = useForm({
  reconciliation_type: props.type,
  reconciliation_date: new Date().toLocaleDateString('en-CA'),
  entity_type: '',
  entity_id: null as number | null,
  account_id: null as number | null,
  system_balance: 0,
  actual_balance: 0,
  notes: '',
})

const typeOptions = [
  { title: 'بنكي', value: 'Bank' },
  { title: 'عميل', value: 'Customer' },
  { title: 'مورد', value: 'Vendor' },
  { title: 'حساب', value: 'Account' },
]

const calculatedDifference = computed(() => {
  return form.actual_balance - form.system_balance
})

function submit() {
  form.post('/finance/reconciliations', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Add New Reconciliation')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">إضافة تسوية جديدة</span>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/reconciliations')"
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
                <AppSelect
                  v-model="form.reconciliation_type"
                  :items="typeOptions"
                  label="نوع التسوية *"
                  :error-messages="form.errors.reconciliation_type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.reconciliation_date"
                  label="تاريخ التسوية *"
                  :error-messages="form.errors.reconciliation_date"
                />
              </VCol>

              <VCol
                v-if="entities && entities.length > 0"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.entity_id"
                  :items="entities.map(e => ({ title: e.account_name || e.name || e.account_code, value: e.id }))"
                  label="الكيان"
                  clearable
                  :error-messages="form.errors.entity_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.system_balance"
                  label="الرصيد النظامي"
                  hint="يُحسب من الدفاتر للحساب البنكي المربوط"
                  persistent-hint
                  type="number"
                  step="0.01"
                  placeholder="0.00"
                  :error-messages="form.errors.system_balance"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.actual_balance"
                  label="الرصيد الفعلي *"
                  type="number"
                  step="0.01"
                  placeholder="0.00"
                  :error-messages="form.errors.actual_balance"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardText>
                    <div class="mb-2">
                      <strong>الفرق:</strong>
                      <span
                        class="font-weight-bold text-h6"
                        :class="Math.abs(calculatedDifference) > 0.01 ? 'text-error' : 'text-success'"
                      >
                        {{ calculatedDifference.toLocaleString('ar-SA', { minimumFractionDigits: 2 }) }} EGP
                      </span>
                    </div>
                    <VAlert
                      v-if="Math.abs(calculatedDifference) > 0.01"
                      type="warning"
                      variant="tonal"
                      class="mt-2"
                    >
                      يوجد فرق بين الرصيدين! قد تحتاج إلى تعديل
                    </VAlert>
                  </VCardText>
                </VCard>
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

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    حفظ
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="$inertia.visit('/finance/reconciliations')"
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
</template>
