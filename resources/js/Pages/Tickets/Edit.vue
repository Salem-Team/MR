<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  ticket: {
    id: number
    ticketNumber: string
    subject: string
    description: string
    status: string
    priority: string
    type: string
    category: string
    assigned_to: number | null
    client_id: number | null
  }
  agents: Array<{ id: number; name: string }>
  types: Array<{ value: string; label: string }>
  priorities: Array<{ value: string; label: string }>
}>()

const form = useForm({
  subject: props.ticket.subject,
  description: props.ticket.description,
  status: props.ticket.status,
  priority: props.ticket.priority,
  type: props.ticket.type,
  category: props.ticket.category,
  assigned_to: props.ticket.assigned_to,
  client_id: props.ticket.client_id,
})

function submit() {
  form.put(`/tickets/${props.ticket.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/tickets/${props.ticket.id}`)
    },
  })
}
</script>

<template>
  <Head :title="`تعديل شكوى #${ticket.ticketNumber}`" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>تعديل شكوى #{{ ticket.ticketNumber }}</VCardTitle>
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
                  rows="6"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'مفتوحة', value: 'open' },
                    { title: 'معلقة', value: 'pending' },
                    { title: 'محلولة', value: 'resolved' },
                    { title: 'مغلقة', value: 'closed' },
                  ]"
                  label="الحالة"
                  required
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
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
                md="4"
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
                    حفظ التغييرات
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit(`/tickets/${ticket.id}`)"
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
