<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  course: any
  nominations: any[]
  employees: { id: number; name: string }[]
  can: { manage: boolean; see_cost: boolean }
}>()

const STATUSES: Record<string, { title: string; color: string }> = {
  pending: { title: 'بانتظار الاعتماد', color: 'warning' },
  approved: { title: 'معتمد', color: 'success' },
  rejected: { title: 'مرفوض', color: 'error' },
}

const form = useForm({ user_ids: [] as number[] })
const nominateError = computed(() => Object.values(form.errors)[0])

function nominate() {
  form.post(`/hr/training/${props.course.id}/nominations`, { preserveScroll: true, onSuccess: () => form.reset() })
}

const processing = ref(false)
const lock = { preserveScroll: true, onStart: () => { processing.value = true }, onFinish: () => { processing.value = false } }
const approve = (id: number) => router.post(`/hr/training/nominations/${id}/approve`, {}, lock)
const withdraw = (id: number) => router.delete(`/hr/training/nominations/${id}`, lock)

const rejecting = ref<any>(null)
const rejectForm = useForm({ rejection_reason: '' })

function openReject(row: any) {
  rejectForm.reset()
  rejectForm.clearErrors()
  rejecting.value = row
}

function reject() {
  rejectForm.post(`/hr/training/nominations/${rejecting.value.id}/reject`, { preserveScroll: true, onSuccess: () => { rejecting.value = null } })
}

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => props.nominations.filter(r => r.can_decide && r.status === 'pending').map(r => r.id))
</script>

<template>
  <div class="inertia-hr-page">
    <Head :title="course.title" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader :title="course.title" icon="tabler-school">
        <template #actions>
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-arrow-narrow-right" @click="router.visit('/hr/training')">
            رجوع
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard class="mb-4">
        <VCardText>
          <p><strong>الجهة:</strong> {{ course.provider || '-' }}</p>
          <p>
            <strong>التاريخ:</strong> <bdi dir="ltr">{{ course.starts_on }}</bdi>
            <template v-if="course.ends_on"> إلى <bdi dir="ltr">{{ course.ends_on }}</bdi></template>
          </p>
          <p v-if="can.see_cost"><strong>تكلفة الفرد:</strong> {{ Number(course.cost_per_person).toLocaleString('en-US') }}</p>
          <p v-if="course.description" class="mb-0">{{ course.description }}</p>
        </VCardText>
      </VCard>

      <VCard v-if="employees.length" title="ترشيح موظفين" class="mb-4">
        <VCardText>
          <VForm class="d-flex flex-wrap gap-3 align-start" @submit.prevent="nominate">
            <VAutocomplete
              v-model="form.user_ids"
              :items="employees"
              :item-title="employeeLabel"
              item-value="id"
              label="الموظفون"
              multiple
              chips
              closable-chips
              :error-messages="nominateError"
              style="min-inline-size: 260px;"
            />
            <VBtn type="submit" color="primary" :loading="form.processing" :disabled="!form.user_ids.length">ترشيح</VBtn>
          </VForm>
        </VCardText>
      </VCard>

      <VCard title="الترشيحات">
        <BulkApproveBar v-model="selected" reason-required :ids="approvableIds" url="/hr/training/nominations/bulk-approve" />
        <VTable v-if="nominations.length">
          <thead>
            <tr>
              <th>الكود</th>
              <th>الموظف</th>
              <th>الموبايل</th>
              <th>القسم</th>
              <th>رشّحه</th>
              <th>الحالة</th>
              <th v-if="can.manage">المصروف</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in nominations" :key="row.id">
              <td>{{ row.employee_code || '—' }}</td>
              <td class="font-weight-medium">
                {{ row.employee }}
                <div v-if="row.email" class="text-caption text-disabled">
                  {{ row.email }}
                </div>
              </td>
              <td><bdi dir="ltr">{{ row.phone || '—' }}</bdi></td>
              <td>{{ row.department || '-' }}</td>
              <td>{{ row.nominated_by || '-' }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="STATUSES[row.status]?.color">{{ STATUSES[row.status]?.title }}</VChip>
                <div v-if="row.rejection_reason" class="text-caption text-error">{{ row.rejection_reason }}</div>
              </td>
              <td v-if="can.manage">{{ row.expense_status || '-' }}</td>
              <td class="text-end">
                <VCheckbox v-if="approvableIds.includes(row.id)" v-model="selected" :value="row.id" class="d-inline-flex align-middle me-2" density="compact" hide-details aria-label="تحديد للموافقة" />
                <VBtn v-if="row.can_decide && row.status === 'pending'" size="small" variant="tonal" color="success" class="ma-1" :disabled="processing" @click="approve(row.id)">
                  اعتماد
                </VBtn>
                <VBtn v-if="row.can_decide && row.status !== 'rejected'" size="small" variant="tonal" color="error" class="ma-1" @click="openReject(row)">
                  {{ row.status === 'approved' ? 'إلغاء' : 'رفض' }}
                </VBtn>
                <VBtn v-if="row.can_withdraw && !row.can_decide" size="small" variant="tonal" color="secondary" :disabled="processing" @click="withdraw(row.id)">
                  سحب
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد ترشيحات" icon="tabler-users" />
      </VCard>
    </div>

    <VDialog :model-value="rejecting !== null" max-width="480" @update:model-value="rejecting = null">
      <VCard dir="rtl" :title="rejecting?.status === 'approved' ? 'إلغاء الترشيح' : 'رفض الترشيح'">
        <VCardText>
          <VForm @submit.prevent="reject">
            <VTextarea v-model="rejectForm.rejection_reason" label="السبب *" rows="3" :error-messages="rejectForm.errors.rejection_reason" />
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="error" :loading="rejectForm.processing">تأكيد</VBtn>
              <VBtn variant="tonal" color="secondary" @click="rejecting = null">رجوع</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
