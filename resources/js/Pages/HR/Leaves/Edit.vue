<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { visitOptionsWithOptionalFile } from '@/composables/useVisitOptionsWithOptionalFile'
import { safeRoute } from '@/utils/route'

const props = defineProps<{
  leave: {
    id: number
    leave_type_id: number
    start_date: string
    end_date: string
    reason: string
    attachment: string | null
    is_paid: boolean
  }
  leaveTypes: Array<{ id: number; name: string; name_ar: string | null }>
}>()

const attachmentFiles = ref<File[]>([])

const form = useForm({
  leave_type_id: props.leave.leave_type_id,
  start_date: props.leave.start_date,
  end_date: props.leave.end_date,
  reason: props.leave.reason,
  attachment: null as File | null,
  is_paid: props.leave.is_paid,
})

function handleFileChange(files: File | File[]) {
  const fileArray = Array.isArray(files) ? files : [files]
  if (fileArray && fileArray.length > 0) {
    form.attachment = fileArray[0]
    attachmentFiles.value = fileArray
  }
  else {
    form.attachment = null
    attachmentFiles.value = []
  }
}

const leaveTypeItems = computed(() =>
  props.leaveTypes.map(lt => ({ title: lt.name_ar || lt.name, value: lt.id })),
)

function submit() {
  form.post(
    safeRoute('hr.leaves.update', { leave: props.leave.id }),
    visitOptionsWithOptionalFile(form.attachment, {
      preserveScroll: true,
      _method: 'put',
    }),
  )
}
</script>

<template>
  <Head title="تعديل طلب إجازة" />

  <VContainer fluid class="fill-height justify-center pa-0 page-content-shell leaves-form-page">
    <VRow justify="center">
      <VCol cols="12" md="10" lg="8">
        <VCard class="pa-2 premium-form-card" elevation="0">
          <VCardTitle class="px-6 pt-6 pb-2 d-flex align-center justify-space-between">
            <span class="text-h5 font-weight-bold">تعديل طلب إجازة</span>
            <VBtn
              variant="text"
              color="secondary"
              prepend-icon="tabler-arrow-left"
              @click="router.visit(safeRoute('hr.leaves.show', { leave: leave.id }))"
            >
              رجوع
            </VBtn>
          </VCardTitle>

          <VDivider class="mx-6 my-2" />

          <VCardText class="px-6 py-4">
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.leave_type_id"
                    :items="leaveTypeItems"
                    label="نوع الإجازة *"
                    placeholder="اختر نوع الإجازة"
                    required
                    :error-messages="form.errors.leave_type_id"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <div class="d-flex h-100 align-center">
                    <VCheckbox
                      v-model="form.is_paid"
                      label="إجازة مدفوعة الأجر"
                      color="primary"
                      hide-details
                    />
                  </div>
                </VCol>

                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="من تاريخ *"
                    placeholder="YYYY-MM-DD"
                    required
                    :error-messages="form.errors.start_date"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="إلى تاريخ *"
                    placeholder="YYYY-MM-DD"
                    required
                    :error-messages="form.errors.end_date"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.reason"
                    label="سبب الإجازة *"
                    placeholder="يرجى توضيح سبب طلب الإجازة..."
                    required
                    rows="4"
                    :error-messages="form.errors.reason"
                    auto-grow
                  />
                </VCol>

                <VCol cols="12">
                  <VFileInput
                    v-model="attachmentFiles"
                    label="تحديث المرفق (اختياري)"
                    placeholder="قم بإرفاق ملف لاستبدال المرفق الحالي"
                    prepend-icon=""
                    prepend-inner-icon="tabler-paperclip"
                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                    :error-messages="form.errors.attachment"
                    show-size
                    variant="outlined"
                    @update:model-value="handleFileChange"
                  />
                  <div v-if="leave.attachment" class="mt-2 d-flex align-center gap-2 px-3 py-2 bg-var-theme-background rounded border-dashed">
                    <VIcon icon="tabler-file" size="20" class="text-medium-emphasis" />
                    <span class="text-caption text-medium-emphasis">المرفق الحالي: <a :href="`/storage/${leave.attachment}`" target="_blank" class="text-primary text-decoration-none">عرض الملف</a></span>
                  </div>
                </VCol>

                <VCol v-if="Object.keys(form.errors).length > 0" cols="12">
                  <VAlert type="error" variant="tonal" border="start" density="compact" class="mb-0">
                    <div v-for="(error, key) in form.errors" :key="key" class="text-caption">
                      {{ Array.isArray(error) ? error.join(', ') : error }}
                    </div>
                  </VAlert>
                </VCol>

                <VCol cols="12" class="mt-4">
                  <div class="d-flex gap-4 justify-end">
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      size="large"
                      @click="router.visit(safeRoute('hr.leaves.show', { leave: leave.id }))"
                    >
                      إلغاء
                    </VBtn>
                    <VBtn
                      type="submit"
                      color="primary"
                      size="large"
                      :loading="form.processing"
                      prepend-icon="tabler-device-floppy"
                    >
                      حفظ التغييرات
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </VContainer>
</template>

<style lang="scss" scoped>
.leaves-form-page {
  padding-block: clamp(0.5rem, 2vw, 1.25rem);
}

.premium-form-card {
    border-radius: 16px;
    box-shadow: 0 4px 24px -4px rgba(var(--v-theme-on-surface), 0.08) !important;
}

.border-dashed {
    border: 1px dashed rgba(var(--v-border-color), 1);
}
</style>
