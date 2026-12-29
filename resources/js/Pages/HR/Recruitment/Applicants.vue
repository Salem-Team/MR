<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { useDebounceFn } from '@vueuse/core'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { APPLICANT_STATUSES, statusOptions } from './status'

const props = defineProps<{
  applicants: any
  openings: { id: number; title: string; status: string }[]
  filters: { search?: string; job_opening_id?: string; status?: string }
  can: { manage: boolean }
}>()

const search = ref(props.filters.search ?? '')
const openingId = ref(props.filters.job_opening_id ? Number(props.filters.job_opening_id) : null)
const status = ref(props.filters.status ?? null)
const openJobs = computed(() => props.openings.filter(o => o.status === 'open'))

function refresh(page = 1) {
  router.get('/hr/recruitment/applicants', {
    search: search.value || undefined,
    job_opening_id: openingId.value || undefined,
    status: status.value || undefined,
    page,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

watch([search, openingId, status], useDebounceFn(() => refresh(), 400))

const dialog = ref(false)
const form = useForm({
  job_opening_id: null as number | null,
  name: '',
  phone: '',
  email: '',
  notes: '',
  cv: null as File | File[] | null,
})

function open() {
  form.reset()
  form.clearErrors()
  form.job_opening_id = openJobs.value.some(o => o.id === openingId.value) ? openingId.value : null
  dialog.value = true
}

function submit() {
  form
    .transform(data => ({ ...data, cv: Array.isArray(data.cv) ? data.cv[0] ?? null : data.cv }))
    .post('/hr/recruitment/applicants', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => { dialog.value = false },
    })
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="المتقدمون للوظائف" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="المتقدمون للوظائف" icon="tabler-users">
        <template #actions>
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-briefcase" @click="router.visit('/hr/recruitment/openings')">
            الوظائف المطلوبة
          </VBtn>
          <VBtn v-if="can.manage" color="primary" prepend-icon="tabler-plus" @click="open">
            إضافة متقدم
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard>
        <VCardText>
          <VRow>
            <VCol cols="12" md="4">
              <VTextField v-model="search" label="بحث بالاسم أو الهاتف" prepend-inner-icon="tabler-search" clearable hide-details />
            </VCol>
            <VCol cols="12" md="4">
              <VSelect v-model="openingId" :items="openings" item-title="title" item-value="id" label="الوظيفة" clearable hide-details />
            </VCol>
            <VCol cols="12" md="4">
              <VSelect v-model="status" :items="statusOptions" label="الحالة" clearable hide-details />
            </VCol>
          </VRow>
        </VCardText>

        <VTable v-if="applicants.data.length">
          <thead>
            <tr>
              <th>الاسم</th>
              <th>الهاتف</th>
              <th>الوظيفة</th>
              <th>الحالة</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in applicants.data" :key="row.id">
              <td>
                <Link :href="`/hr/recruitment/applicants/${row.id}`" class="font-weight-medium">{{ row.name }}</Link>
              </td>
              <td><bdi dir="ltr">{{ row.phone }}</bdi></td>
              <td>{{ row.opening?.title }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="APPLICANT_STATUSES[row.status]?.color">
                  {{ APPLICANT_STATUSES[row.status]?.title ?? row.status }}
                </VChip>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا يوجد متقدمون" icon="tabler-users" />

        <div v-if="applicants.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="applicants.current_page" :length="applicants.last_page" @update:model-value="refresh" />
        </div>
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="640">
      <VCard dir="rtl" title="متقدم جديد">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12">
                <VSelect v-model="form.job_opening_id" :items="openJobs" item-title="title" item-value="id" label="الوظيفة *" :error-messages="form.errors.job_opening_id" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.name" label="الاسم *" :error-messages="form.errors.name" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.phone" label="الهاتف *" :error-messages="form.errors.phone" />
              </VCol>
              <VCol cols="12">
                <VTextField v-model="form.email" type="email" label="البريد الإلكتروني (اختياري)" :error-messages="form.errors.email" />
              </VCol>
              <VCol cols="12">
                <VFileInput
                  v-model="form.cv"
                  label="السيرة الذاتية (PDF أو Word، حتى 5 ميجابايت)"
                  accept=".pdf,.doc,.docx"
                  prepend-icon=""
                  prepend-inner-icon="tabler-paperclip"
                  :error-messages="form.errors.cv"
                />
              </VCol>
              <VCol cols="12">
                <VTextarea v-model="form.notes" label="ملاحظات" rows="3" :error-messages="form.errors.notes" />
              </VCol>
            </VRow>
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="primary" :loading="form.processing">حفظ</VBtn>
              <VBtn variant="tonal" color="secondary" @click="dialog = false">إلغاء</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
