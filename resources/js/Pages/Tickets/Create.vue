<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  agents: Array<{ id: number; name: string }>
  types: Array<{ value: string; label: string }>
  priorities: Array<{ value: string; label: string }>
}>()

const form = useForm({
  subject: '',
  description: '',
  priority: 'medium',
  type: '',
  category: '',
  assigned_to: null as number | null,
})

function submit() {
  form.post('/tickets', {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
    },
  })
}
</script>

<template>
  <Head title="إنشاء شكوى جديدة" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إنشاء شكوى جديدة</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="form.subject"
                  label="الموضوع"
                  required
                  :error-messages="form.errors.subject"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  required
                  rows="6"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.priority"
                  :items="props.priorities"
                  item-title="label"
                  label="الأولوية"
                  required
                  :error-messages="form.errors.priority"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.type"
                  :items="[{ label: 'اختر النوع', value: '' }, ...props.types]"
                  item-title="label"
                  label="النوع"
                  :error-messages="form.errors.type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.category"
                  label="الفئة"
                  :error-messages="form.errors.category"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.assigned_to"
                  :items="[{ title: 'غير معين', value: null }, ...props.agents.map(a => ({ title: a.name, value: a.id }))]"
                  label="تعيين لوكيل"
                  :error-messages="form.errors.assigned_to"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    إرسال الشكوى
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit('/tickets')"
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
