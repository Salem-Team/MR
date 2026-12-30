<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { GENDERS, MARITAL_STATUSES, ageFrom } from '@/utils/personProfile'
import { APPLICANT_STATUSES, statusOptions } from './status'

const props = defineProps<{
  applicant: any
  can: { manage: boolean; hire: boolean }
}>()

const form = useForm({ status: props.applicant.status as string, note: '' })

function submit() {
  form.put(`/hr/recruitment/applicants/${props.applicant.id}/status`, {
    preserveScroll: true,
    onSuccess: () => { form.note = '' },
  })
}

const label = (s: string) => APPLICANT_STATUSES[s]?.title ?? s
const formatDate = (d: string) => new Date(d).toLocaleString('ar-EG')
</script>

<template>
  <div class="inertia-hr-page">
    <Head :title="applicant.name" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader :title="applicant.name" icon="tabler-user">
        <template #actions>
          <VBtn v-if="can.hire" color="success" prepend-icon="tabler-user-plus" @click="router.visit(`/hr/employees/create?applicant=${applicant.id}`)">
            تعيين كموظف
          </VBtn>
          <VBtn v-if="applicant.has_cv" color="primary" prepend-icon="tabler-download" :href="`/hr/recruitment/applicants/${applicant.id}/cv`">
            تنزيل السيرة الذاتية
          </VBtn>
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-arrow-narrow-right" @click="router.visit('/hr/recruitment/applicants')">
            رجوع
          </VBtn>
        </template>
      </AppPageHeader>

      <VRow>
        <VCol cols="12" md="6">
          <VCard title="بيانات المتقدم">
            <VCardText>
              <p><strong>الوظيفة:</strong> {{ applicant.opening?.title }}</p>
              <p><strong>الهاتف:</strong> <bdi dir="ltr">{{ applicant.phone }}</bdi></p>
              <p><strong>تاريخ الميلاد:</strong> {{ applicant.date_of_birth || '-' }}<template v-if="ageFrom(applicant.date_of_birth) !== null"> ({{ ageFrom(applicant.date_of_birth) }} سنة)</template></p>
              <p><strong>سنوات الخبرة:</strong> {{ applicant.experience_years ?? '-' }}</p>
              <p><strong>الحالة الاجتماعية:</strong> {{ MARITAL_STATUSES[applicant.marital_status] ?? '-' }}</p>
              <p><strong>النوع:</strong> {{ GENDERS[applicant.gender] ?? '-' }}</p>
              <p><strong>البريد:</strong> {{ applicant.email || '-' }}</p>
              <p><strong>ملاحظات:</strong> {{ applicant.notes || '-' }}</p>
              <VChip variant="tonal" :color="APPLICANT_STATUSES[applicant.status]?.color">
                {{ label(applicant.status) }}
              </VChip>
            </VCardText>
          </VCard>

          <VCard v-if="can.manage" title="تغيير الحالة" class="mt-4">
            <VCardText>
              <VForm @submit.prevent="submit">
                <FormFeedbackSummary :inertia-form="form" />
                <VSelect v-model="form.status" :items="statusOptions" label="الحالة *" :error-messages="form.errors.status" class="mb-4" />
                <VTextarea v-model="form.note" label="ملاحظة (اختياري)" rows="2" :error-messages="form.errors.note" class="mb-4" />
                <VBtn type="submit" color="primary" :loading="form.processing" :disabled="form.status === applicant.status">
                  حفظ الحالة
                </VBtn>
              </VForm>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" md="6">
          <VCard title="سجل الحالة">
            <VList v-if="applicant.status_logs.length" lines="two">
              <VListItem v-for="log in applicant.status_logs" :key="log.id">
                <VListItemTitle>من «{{ label(log.from) }}» إلى «{{ label(log.to) }}»</VListItemTitle>
                <VListItemSubtitle>{{ log.user?.name ?? '-' }} - {{ formatDate(log.created_at) }}</VListItemSubtitle>
                <p v-if="log.note" class="text-body-2 mb-0">{{ log.note }}</p>
              </VListItem>
            </VList>
            <VCardText v-else>لم تتغير الحالة بعد.</VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>
  </div>
</template>
