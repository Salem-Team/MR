<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  requests: any
  can: { generate: boolean }
}>()

const dialog = ref(false)
const lastMonth = new Date(new Date().getFullYear(), new Date().getMonth() - 1, 1)
const form = useForm({
  month: lastMonth.getMonth() + 1,
  year: lastMonth.getFullYear(),
})

function generate() {
  form.post('/hr/overtime/generate', { preserveScroll: true, onSuccess: () => { dialog.value = false } })
}

const rejectUrl = ref<string | null>(null)
const rejectForm = useForm({ rejection_reason: '' })

function openReject(row: any) {
  rejectForm.reset()
  rejectForm.clearErrors()
  rejectUrl.value = `/hr/overtime/${row.id}/${row.can_manager_act ? 'manager-reject' : 'reject'}`
}

function reject() {
  rejectForm.post(rejectUrl.value!, { preserveScroll: true, onSuccess: () => { rejectUrl.value = null } })
}

const processing = ref(false)

function approve(row: any) {
  router.post(`/hr/overtime/${row.id}/${row.can_manager_act ? 'manager-approve' : 'approve'}`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}

function hours(minutes: number) {
  return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`
}

function statusText(row: any) {
  if (row.status === 'approved')
    return 'معتمد'
  if (row.status === 'rejected')
    return 'مرفوض'

  return row.awaits_manager ? 'بانتظار المدير' : 'بانتظار HR'
}

function goToPage(page: number) {
  router.get('/hr/overtime', { page }, { preserveState: true })
}

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => props.requests.data.filter((r: any) => r.can_manager_act || r.can_hr_act).map((r: any) => r.id))
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="الساعات الإضافية" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="الساعات الإضافية" icon="tabler-clock-plus">
        <template #actions>
          <VBtn v-if="can.generate" color="primary" prepend-icon="tabler-refresh" @click="dialog = true">
            تجميع من الحضور
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard>
        <BulkApproveBar v-model="selected" reason-required :ids="approvableIds" url="/hr/overtime/bulk-approve" />
        <VTable v-if="requests.data.length">
          <thead>
            <tr>
              <th>الكود</th>
              <th>الموظف</th>
              <th>الموبايل</th>
              <th>الشهر</th>
              <th>الساعات</th>
              <th>سعر الساعة</th>
              <th>المبلغ</th>
              <th>الحالة</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in requests.data" :key="row.id">
              <td>{{ row.user?.employee_code || '—' }}</td>
              <td class="font-weight-medium">
                {{ row.user?.name ?? '-' }}
                <div v-if="row.user?.email" class="text-caption text-disabled">
                  {{ row.user?.email }}
                </div>
              </td>
              <td><bdi dir="ltr">{{ row.user?.phone || '—' }}</bdi></td>
              <td>{{ row.month }}/{{ row.year }}</td>
              <td>{{ hours(row.minutes) }}</td>
              <td>{{ row.hour_rate ?? '-' }}</td>
              <td>{{ row.amount ?? '-' }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="row.status === 'approved' ? 'success' : row.status === 'rejected' ? 'error' : 'warning'">
                  {{ statusText(row) }}
                </VChip>
                <div v-if="row.rejection_reason" class="text-caption text-error">سبب الرفض: {{ row.rejection_reason }}</div>
              </td>
              <td class="text-end text-no-wrap">
                <template v-if="row.can_manager_act || row.can_hr_act">
                  <VCheckbox v-if="approvableIds.includes(row.id)" v-model="selected" :value="row.id" class="d-inline-flex align-middle me-2" density="compact" hide-details aria-label="تحديد للموافقة" />
                  <VBtn icon size="small" variant="tonal" color="success" class="me-2" aria-label="موافقة" :disabled="processing" @click="approve(row)">
                    <VIcon size="18" icon="tabler-check" />
                  </VBtn>
                  <VBtn icon size="small" variant="tonal" color="error" aria-label="رفض" @click="openReject(row)">
                    <VIcon size="18" icon="tabler-x" />
                  </VBtn>
                </template>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد طلبات" icon="tabler-clock-plus" />

        <div v-if="requests.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="requests.current_page" :length="requests.last_page" @update:model-value="goToPage" />
        </div>
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="480">
      <VCard dir="rtl" title="تجميع الساعات الإضافية">
        <VCardText>
          <VForm @submit.prevent="generate">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="6">
                <AppTextField v-model.number="form.month" type="number" min="1" max="12" label="الشهر *" :error-messages="form.errors.month" />
              </VCol>
              <VCol cols="6">
                <AppTextField v-model.number="form.year" type="number" label="السنة *" :error-messages="form.errors.year" />
              </VCol>
            </VRow>
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="primary" :loading="form.processing">تجميع</VBtn>
              <VBtn variant="tonal" color="secondary" @click="dialog = false">إلغاء</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog :model-value="rejectUrl !== null" max-width="480" @update:model-value="rejectUrl = null">
      <VCard dir="rtl" title="رفض الطلب">
        <VCardText>
          <VForm @submit.prevent="reject">
            <AppTextarea v-model="rejectForm.rejection_reason" label="سبب الرفض *" rows="3" :error-messages="rejectForm.errors.rejection_reason" />
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="error" :loading="rejectForm.processing">رفض</VBtn>
              <VBtn variant="tonal" color="secondary" @click="rejectUrl = null">إلغاء</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
