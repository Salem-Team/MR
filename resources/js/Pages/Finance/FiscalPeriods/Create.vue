<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const { t } = useI18n()

const form = useForm({
  fiscal_year: new Date().getFullYear(),
  create_all_periods: false,
  period_name: '',
  start_date: '',
  end_date: '',
  period_number: 1,
})

function submit() {
  if (form.create_all_periods) {
    form.post('/finance/fiscal-periods', {
      preserveScroll: true,
    })
  }
  else {
    form.post('/finance/fiscal-periods', {
      preserveScroll: true,
    })
  }
}
</script>

<template>
  <Head :title="t('Add New Fiscal Period')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">إضافة فترة مالية جديدة</span>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/fiscal-periods')"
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
                <AppTextField
                  v-model.number="form.fiscal_year"
                  label="السنة المالية *"
                  type="number"
                  min="2020"
                  max="2100"
                  :error-messages="form.errors.fiscal_year"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VCheckbox
                  v-model="form.create_all_periods"
                  label="إنشاء جميع الفترات للعام (12 فترة)"
                  :error-messages="form.errors.create_all_periods"
                />
              </VCol>

              <template v-if="!form.create_all_periods">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.period_name"
                    label="اسم الفترة *"
                    placeholder="مثال: يناير 2024"
                    :error-messages="form.errors.period_name"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.period_number"
                    label="رقم الفترة *"
                    type="number"
                    min="1"
                    max="12"
                    :error-messages="form.errors.period_number"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="تاريخ البداية *"
                    :error-messages="form.errors.start_date"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="تاريخ النهاية *"
                    :error-messages="form.errors.end_date"
                  />
                </VCol>
              </template>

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
                    @click="$inertia.visit('/finance/fiscal-periods')"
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
