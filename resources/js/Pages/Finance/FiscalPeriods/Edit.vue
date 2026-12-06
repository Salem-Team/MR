<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  period: {
    id: number
    period_name: string
    start_date: string
    end_date: string
    fiscal_year: number
    period_number: number
    status: string
    notes: string | null
  }
}>()

const { t } = useI18n()

const form = useForm({
  period_name: props.period.period_name,
  start_date: props.period.start_date,
  end_date: props.period.end_date,
  notes: props.period.notes || '',
})

function submit() {
  form.put(`/finance/fiscal-periods/${props.period.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Fiscal Period')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل الفترة المالية - {{ period.period_name }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/fiscal-periods/${period.id}`)"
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
            v-if="period.status === 'Closed'"
            type="warning"
            variant="tonal"
            class="mb-4"
          >
            هذه الفترة مغلقة ولا يمكن تعديلها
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
                    @click="$inertia.visit(`/finance/fiscal-periods/${period.id}`)"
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
