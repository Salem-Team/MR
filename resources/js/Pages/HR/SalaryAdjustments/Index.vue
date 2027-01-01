<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  requests: any
  employees: { id: number; name: string }[]
  can: { create: boolean }
}>()

const typeOptions = [
  { value: 'addition', title: 'إضافة' },
  { value: 'deduction', title: 'خصم' },
]

const dialog = ref(false)
const form = useForm({
  user_id: null as number | null,
  type: 'addition',
  amount: null as number | null,
  month: new Date().getMonth() + 1,
  year: new Date().getFullYear(),
  months: 1,
  reason: '',
})

function openCreate() {
  form.reset()
  form.clearErrors()
  if (props.employees.length === 1)
    form.user_id = props.employees[0].id
  dialog.value = true
}

function submit() {
  form.post('/hr/salary-adjustments', { preserveScroll: true, onSuccess: () => { dialog.value = false } })
}

const rejectUrl = ref<string | null>(null)
const rejectForm = useForm({ rejection_reason: '' })

function openReject(row: any) {
  rejectForm.reset()
  rejectForm.clearErrors()
  rejectUrl.value = `/hr/salary-adjustments/${row.id}/${row.can_manager_act ? 'manager-reject' : 'reject'}`
}

function reject() {
  rejectForm.post(rejectUrl.value!, { preserveScroll: true, onSuccess: () => { rejectUrl.value = null } })
}

const processing = ref(false)

function approve(row: any) {
  router.post(`/hr/salary-adjustments/${row.id}/${row.can_manager_act ? 'manager-approve' : 'approve'}`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}

function postpone(row: any) {
  if (!confirm(`ترحيل خصم ${row.month}/${row.year} إلى ما بعد آخر قسط؟`))
    return
  router.post(`/hr/salary-adjustments/${row.id}/postpone`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}

function statusText(row: any) {
  if (row.status === 'approved')
    return 'معتمد'
  if (row.status === 'rejected')
    return 'مرفوض'

  return row.awaits_manager ? 'بانتظار المدير' : 'بانتظار HR'
}

function goToPage(page: number) {
  router.get('/hr/salary-adjustments', { page }, { preserveState: true })
}

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => props.requests.data.filter((r: any) => r.can_manager_act || r.can_hr_act).map((r: any) => r.id))
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="الإضافات والخصومات" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="الإضافات والخصومات" icon="tabler-plus-minus">
        <template #actions>
          <VBtn v-if="can.create" color="primary" prepend-icon="tabler-plus" @click="openCreate">
            طلب جديد
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard>
        <BulkApproveBar v-model="selected" reason-required :ids="approvableIds" url="/hr/salary-adjustments/bulk-approve" />
        <VTable v-if="requests.data.length">
          <thead>
            <tr>
              <th>الكود</th>
              <th>الموظف</th>
              <th>الموبايل</th>
              <th>النوع</th>
              <th>المبلغ</th>
              <th>الشهر</th>
              <th>السبب</th>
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
              <td>{{ row.type === 'addition' ? 'إضافة' : 'خصم' }}</td>
              <td>{{ row.amount }}</td>
              <td>
                {{ row.month }}/{{ row.year }}
                <div v-if="row.installment" class="text-caption text-medium-emphasis">قسط</div>
                <div v-if="row.original" class="text-caption text-warning">مرحّل من {{ row.original }}</div>
              </td>
              <td>
                {{ row.reason }}
                <div v-if="row.rejection_reason" class="text-caption text-error">سبب الرفض: {{ row.rejection_reason }}</div>
              </td>
              <td>
                <VChip size="small" variant="tonal" :color="row.status === 'approved' ? 'success' : row.status === 'rejected' ? 'error' : 'warning'">
                  {{ statusText(row) }}
                </VChip>
              </td>
              <td class="text-end text-no-wrap">
                <VBtn v-if="row.can_postpone" size="small" variant="text" class="me-2" :disabled="processing" @click="postpone(row)">
                  ترحيل
                </VBtn>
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
        <DsEmptyState v-else compact title="لا توجد طلبات" icon="tabler-plus-minus" />

        <div v-if="props.requests.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="requests.current_page" :length="requests.last_page" @update:model-value="goToPage" />
        </div>
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="640">
      <VCard dir="rtl" title="طلب إضافة أو خصم">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12" md="6">
                <AppAutocomplete v-model="form.user_id" :items="employees" :item-title="employeeLabel" item-value="id" label="الموظف *" :error-messages="form.errors.user_id" />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect v-model="form.type" :items="typeOptions" label="النوع *" :error-messages="form.errors.type" />
              </VCol>
              <VCol cols="12" md="4">
                <AppTextField v-model.number="form.amount" type="number" min="0" step="0.01" label="المبلغ *" :error-messages="form.errors.amount" />
              </VCol>
              <VCol cols="6" md="4">
                <AppTextField v-model.number="form.month" type="number" min="1" max="12" label="الشهر *" :error-messages="form.errors.month" />
              </VCol>
              <VCol cols="6" md="4">
                <AppTextField v-model.number="form.year" type="number" label="السنة *" :error-messages="form.errors.year" />
              </VCol>
              <VCol v-if="form.type === 'deduction'" cols="12" md="4">
                <AppTextField v-model.number="form.months" type="number" min="1" max="24" label="عدد أشهر الخصم" :error-messages="form.errors.months" />
              </VCol>
              <VCol cols="12">
                <AppTextarea v-model="form.reason" label="السبب *" rows="3" :error-messages="form.errors.reason" />
              </VCol>
            </VRow>
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="primary" :loading="form.processing">إرسال</VBtn>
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
