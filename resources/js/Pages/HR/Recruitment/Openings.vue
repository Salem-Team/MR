<script setup lang="ts">
import { ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  openings: any
  departments: { id: number; name: string }[]
  designations: { id: number; name: string }[]
  can: { manage: boolean }
  embedded?: boolean
}>()

const statusOptions = [
  { value: 'open', title: 'مفتوحة' },
  { value: 'closed', title: 'مغلقة' },
]

const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = useForm({
  title: '',
  department_id: null as number | null,
  designation_id: null as number | null,
  description: '',
  status: 'open',
})

function open(row?: any) {
  editingId.value = row?.id ?? null
  form.clearErrors()
  form.title = row?.title ?? ''
  form.department_id = row?.department_id ?? null
  form.designation_id = row?.designation_id ?? null
  form.description = row?.description ?? ''
  form.status = row?.status ?? 'open'
  dialog.value = true
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/recruitment/openings/${editingId.value}`, options)
  else
    form.post('/hr/recruitment/openings', options)
}

function goToPage(page: number) {
  if (props.embedded)
    router.get('/hr/settings', { category: 'recruitment', page }, { preserveState: true, preserveScroll: true })
  else
    router.get('/hr/recruitment/openings', { page }, { preserveState: true })
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head v-if="!embedded" title="الوظائف المطلوبة" />

    <div :class="embedded ? '' : 'pa-4 pa-md-6'" dir="rtl">
      <AppPageHeader title="الوظائف المطلوبة" icon="tabler-briefcase">
        <template #actions>
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-users" @click="router.visit('/hr/recruitment/applicants')">
            المتقدمون
          </VBtn>
          <VBtn v-if="can.manage" color="primary" prepend-icon="tabler-plus" @click="open()">
            وظيفة مطلوبة
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard>
        <VTable v-if="openings.data.length">
          <thead>
            <tr>
              <th>الوظيفة</th>
              <th>القسم</th>
              <th>المسمى</th>
              <th>المتقدمون</th>
              <th>الحالة</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in openings.data" :key="row.id">
              <td class="font-weight-medium">{{ row.title }}</td>
              <td>{{ row.department?.name ?? '-' }}</td>
              <td>{{ row.designation?.name ?? '-' }}</td>
              <td>
                <VBtn variant="text" size="small" @click="router.visit(`/hr/recruitment/applicants?job_opening_id=${row.id}`)">
                  {{ row.applicants_count }}
                </VBtn>
              </td>
              <td>
                <VChip size="small" variant="tonal" :color="row.status === 'open' ? 'success' : 'secondary'">
                  {{ row.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                </VChip>
              </td>
              <td class="text-end">
                <VBtn v-if="can.manage" icon size="small" variant="tonal" color="warning" aria-label="تعديل" @click="open(row)">
                  <VIcon size="18" icon="tabler-edit" />
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد وظائف مطلوبة" icon="tabler-briefcase" />

        <div v-if="props.openings.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="openings.current_page" :length="openings.last_page" @update:model-value="goToPage" />
        </div>
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="640">
      <VCard dir="rtl" :title="editingId ? 'تعديل وظيفة' : 'وظيفة مطلوبة جديدة'">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12">
                <AppTextField v-model="form.title" label="اسم الوظيفة *" :error-messages="form.errors.title" />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect v-model="form.department_id" :items="departments" item-title="name" item-value="id" label="القسم" clearable :error-messages="form.errors.department_id" />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect v-model="form.designation_id" :items="designations" item-title="name" item-value="id" label="المسمى الوظيفي" clearable :error-messages="form.errors.designation_id" />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.description" label="الوصف" rows="3" :error-messages="form.errors.description" />
              </VCol>
              <VCol cols="12">
                <AppSelect v-model="form.status" :items="statusOptions" label="الحالة *" :error-messages="form.errors.status" />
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
