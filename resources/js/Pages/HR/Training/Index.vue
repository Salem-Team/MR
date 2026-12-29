<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useDialog } from '@/composables/useDialog'

defineProps<{
  courses: any
  budgets: { id: number; label: string; amount: number; remaining: number }[]
  can: { manage: boolean; see_cost: boolean }
}>()

const { showConfirmDelete } = useDialog()
const money = (v: number) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 })

const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = useForm({
  title: '',
  provider: '',
  description: '',
  starts_on: '',
  ends_on: '',
  cost_per_person: 0 as number | string,
  status: 'open',
})

function open(row?: any) {
  editingId.value = row?.id ?? null
  form.clearErrors()
  form.title = row?.title ?? ''
  form.provider = row?.provider ?? ''
  form.description = row?.description ?? ''
  form.starts_on = row?.starts_on ?? ''
  form.ends_on = row?.ends_on ?? ''
  form.cost_per_person = row?.cost_per_person ?? 0
  form.status = row?.status ?? 'open'
  dialog.value = true
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/training/${editingId.value}`, options)
  else
    form.post('/hr/training', options)
}

async function remove(row: any) {
  if (await showConfirmDelete(`حذف دورة «${row.title}»؟`))
    router.delete(`/hr/training/${row.id}`, { preserveScroll: true })
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="التدريب والدورات" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="التدريب والدورات" icon="tabler-school">
        <template #actions>
          <VBtn v-if="can.manage" color="primary" prepend-icon="tabler-plus" @click="open()">
            إضافة دورة
          </VBtn>
        </template>
      </AppPageHeader>

      <template v-if="can.manage && can.see_cost">
        <VRow v-if="budgets.length" class="mb-2">
          <VCol v-for="b in budgets" :key="b.id" cols="12" sm="6" md="3">
            <VCard>
              <VCardText>
                <div class="text-body-2 text-medium-emphasis">موازنة التدريب - {{ b.label }}</div>
                <div class="text-h6" :class="{ 'text-error': b.remaining <= 0 }">المتبقي {{ money(b.remaining) }}</div>
                <div class="text-body-2">من {{ money(b.amount) }}</div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
        <VAlert v-else type="info" variant="tonal" class="mb-4">
          لا توجد موازنة تدريب معتمدة. الدورات المدفوعة لا يُعتمد ترشيحها قبل أن تضيف الحسابات موازنة من نوع «التدريب» وتعتمدها.
        </VAlert>
      </template>

      <VCard>
        <VTable v-if="courses.data.length">
          <thead>
            <tr>
              <th>الدورة</th>
              <th>الجهة</th>
              <th>التاريخ</th>
              <th v-if="can.see_cost">تكلفة الفرد</th>
              <th>معتمد</th>
              <th>بانتظار الاعتماد</th>
              <th>الحالة</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in courses.data" :key="row.id">
              <td><Link :href="`/hr/training/${row.id}`" class="font-weight-medium">{{ row.title }}</Link></td>
              <td>{{ row.provider || '-' }}</td>
              <td><bdi dir="ltr">{{ row.starts_on }}</bdi></td>
              <td v-if="can.see_cost">{{ money(row.cost_per_person) }}</td>
              <td>{{ row.approved_count }}</td>
              <td>{{ row.pending_count }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="row.status === 'open' ? 'success' : 'secondary'">
                  {{ row.status === 'open' ? 'مفتوحة' : 'مغلقة' }}
                </VChip>
              </td>
              <td class="text-end">
                <VBtn size="small" variant="tonal" @click="router.visit(`/hr/training/${row.id}`)">
                  {{ row.status === 'open' ? 'ترشيح' : 'عرض' }}
                </VBtn>
                <template v-if="can.manage">
                  <VBtn icon size="small" variant="text" aria-label="تعديل" @click="open(row)">
                    <VIcon size="18" icon="tabler-edit" />
                  </VBtn>
                  <VBtn icon size="small" variant="text" color="error" aria-label="حذف" @click="remove(row)">
                    <VIcon size="18" icon="tabler-trash" />
                  </VBtn>
                </template>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد دورات" icon="tabler-school" />

        <div v-if="courses.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="courses.current_page" :length="courses.last_page" @update:model-value="page => router.get('/hr/training', { page }, { preserveState: true })" />
        </div>
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="640">
      <VCard dir="rtl" :title="editingId ? 'تعديل دورة' : 'دورة جديدة'">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12" md="6">
                <VTextField v-model="form.title" label="اسم الدورة *" :error-messages="form.errors.title" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.provider" label="الجهة المقدمة" :error-messages="form.errors.provider" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.starts_on" type="date" label="تبدأ في *" :error-messages="form.errors.starts_on" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.ends_on" type="date" label="تنتهي في" :error-messages="form.errors.ends_on" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.cost_per_person" type="number" min="0" step="0.01" label="تكلفة الفرد *" hint="صفر للدورة المجانية" persistent-hint :error-messages="form.errors.cost_per_person" />
              </VCol>
              <VCol cols="12" md="6">
                <VSelect v-model="form.status" :items="[{ value: 'open', title: 'مفتوحة للترشيح' }, { value: 'closed', title: 'مغلقة' }]" label="الحالة *" :error-messages="form.errors.status" />
              </VCol>
              <VCol cols="12">
                <VTextarea v-model="form.description" label="الوصف" rows="3" :error-messages="form.errors.description" />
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
