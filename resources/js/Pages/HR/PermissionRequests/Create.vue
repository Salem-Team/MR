<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { visitOptionsWithOptionalFile } from '@/composables/useVisitOptionsWithOptionalFile'

const props = defineProps<{
  requestTypes: Record<string, string>
}>()

const form = useForm({
  type: '',
  title: '',
  description: '',
  start_date: '',
  end_date: '',
  start_time: '',
  end_time: '',
  attachment: null as File | null,
})

const requestTypeOptions = computed(() => {
  return Object.entries(props.requestTypes).map(([value, title]) => ({
    title,
    value,
  }))
})

const showDateFields = computed(() => {
  return ['early_leave', 'late_arrival', 'work_from_home', 'overtime', 'meeting_permission'].includes(form.type)
})

const showTimeFields = computed(() => {
  return ['early_leave', 'late_arrival', 'work_from_home', 'overtime', 'meeting_permission', 'training'].includes(form.type)
})

function submit() {
  form.post(
    '/hr/permission-requests',
    visitOptionsWithOptionalFile(form.attachment, {
      preserveScroll: true,
      onSuccess: () => {
        form.reset()
        router.visit('/hr/permission-requests')
      },
    }),
  )
}
</script>

<template>
  <Head title="تقديم طلب إذن جديد" />

  <div class="permission-request-create" dir="rtl">
    <!-- Header -->
    <div class="d-flex align-center gap-4 mb-8">
      <VBtn
        icon="tabler-arrow-right"
        variant="tonal"
        color="secondary"
        rounded="lg"
        @click="router.visit('/hr/permission-requests')"
      />
      <div>
        <h1 class="text-h3 font-weight-bold mb-1 gradient-text">
          طلب إذن جديد
        </h1>
        <p class="text-subtitle-1 text-medium-emphasis">
          يرجى ملء النموذج أدناه لتقديم طلب إذن أو تصريح جديد
        </p>
      </div>
    </div>

    <VRow justify="center">
      <VCol cols="12" lg="10">
        <VCard class="glass-card mb-6 overflow-hidden">
          <!-- Card Header Decor -->
          <div class="header-decor" />

          <VCardText class="pt-8 px-8">
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- Basic Info Segment -->
                <VCol cols="12" class="mb-2">
                  <div class="d-flex align-center gap-2 mb-4">
                    <div class="segment-indicator primary" />
                    <h3 class="text-h6 font-weight-bold">
                      المعلومات الأساسية
                    </h3>
                  </div>
                </VCol>

                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.type"
                    :items="requestTypeOptions"
                    label="نوع الإذن *"
                    placeholder="اختر نوع الإذن"
                    required
                    :error-messages="form.errors.type"
                    class="custom-field"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.title"
                    label="عنوان الطلب *"
                    placeholder="مثال: إذن خروج مبكر لسبب طارئ"
                    required
                    :error-messages="form.errors.title"
                    class="custom-field"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description"
                    label="التفاصيل / السبب *"
                    placeholder="يرجى كتابة سبب طلب الإذن بالتفصيل..."
                    required
                    rows="4"
                    :error-messages="form.errors.description"
                    class="custom-field"
                  />
                </VCol>

                <!-- Time/Date Segment -->
                <VCol v-if="showDateFields || showTimeFields" cols="12" class="mt-4 mb-2">
                  <div class="d-flex align-center gap-2 mb-4">
                    <div class="segment-indicator warning" />
                    <h3 class="text-h6 font-weight-bold">
                      التوقيت والتاريخ
                    </h3>
                  </div>
                </VCol>

                <VCol v-if="showDateFields" cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="من تاريخ"
                    placeholder="اختر تاريخ البدء"
                    :config="{ dateFormat: 'Y-m-d' }"
                    :error-messages="form.errors.start_date"
                    class="custom-field"
                  />
                </VCol>

                <VCol v-if="showDateFields" cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="إلى تاريخ"
                    placeholder="اختر تاريخ الانتهاء"
                    :config="{ dateFormat: 'Y-m-d' }"
                    :error-messages="form.errors.end_date"
                    class="custom-field"
                  />
                </VCol>

                <VCol v-if="showTimeFields" cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    label="من وقت"
                    :error-messages="form.errors.start_time"
                    class="custom-field"
                  />
                </VCol>

                <VCol v-if="showTimeFields" cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    label="إلى وقت"
                    :error-messages="form.errors.end_time"
                    class="custom-field"
                  />
                </VCol>

                <!-- Attachments Segment -->
                <VCol cols="12" class="mt-4 mb-2">
                  <div class="d-flex align-center gap-2 mb-4">
                    <div class="segment-indicator success" />
                    <h3 class="text-h6 font-weight-bold">
                      المرفقات والمستندات
                    </h3>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="upload-zone rounded-lg border-dashed p-6 text-center mb-2">
                    <VFileInput
                      v-model="form.attachment"
                      label="المرفق (اختياري)"
                      placeholder="اضغط هنا لرفع الملفات"
                      accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                      prepend-icon="tabler-upload"
                      variant="plain"
                      class="custom-file-input"
                      :error-messages="form.errors.attachment"
                    />
                    <div class="text-caption text-medium-emphasis mt-1">
                      الملفات المسموح بها: PDF, JPG, PNG, DOCX (الحد الأقصى 5 ميجابايت)
                    </div>
                  </div>
                </VCol>

                <VCol cols="12" class="mt-8">
                  <div class="d-flex gap-4">
                    <VBtn
                      type="submit"
                      size="large"
                      color="primary"
                      class="glass-button elevated px-8"
                      :loading="form.processing"
                    >
                      إرسال الطلب
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      size="large"
                      class="rounded-lg px-8"
                      @click="router.visit('/hr/permission-requests')"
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

      <!-- Help Column -->
      <VCol v-if="false" cols="12" md="4">
        <!-- Optional help info here -->
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.permission-request-create {
  padding: 1rem;
}

.gradient-text {
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-primary) 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  display: inline-block;
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
  border-radius: 20px !important;
  box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.08) !important;
  position: relative;
}

.header-decor {
  height: 6px;
  background: linear-gradient(90deg, var(--brand-primary) 0%, var(--brand-accent) 100%);
  width: 100%;
}

.segment-indicator {
  width: 12px;
  height: 12px;
  border-radius: 4px;

  &.primary { background-color: rgb(var(--v-theme-primary)); }
  &.warning { background-color: rgb(var(--v-theme-warning)); }
  &.success { background-color: rgb(var(--v-theme-success)); }
}

.glass-button {
  background: rgba(var(--v-theme-primary), 0.9) !important;
  color: white !important;
  border-radius: 12px !important;
  text-transform: none !important;
  font-weight: 600 !important;

  &.elevated {
    box-shadow: 0 4px 14px 0 rgba(var(--v-theme-primary), 0.39) !important;
  }

  &:hover {
    transform: translateY(-2px);
  }
}

.upload-zone {
  background: rgba(var(--v-theme-on-surface), 0.02);
  border: 2px dashed rgba(var(--v-theme-primary), 0.1);
  transition: all 0.3s ease;

  &:hover {
    border-color: rgba(var(--v-theme-primary), 0.3);
    background: rgba(var(--v-theme-primary), 0.04);
  }
}

.custom-field {
  :deep(.v-field) {
    border-radius: 12px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
  }
}
</style>
