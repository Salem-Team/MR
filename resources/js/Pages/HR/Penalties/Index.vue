<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import PenaltyTable from './PenaltyTable.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useDialog } from '@/composables/useDialog'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  penalties: any
  types: { id: number; name: string; default_deduction: number | null; is_active: boolean; penalties_count: number }[]
  employees: { id: number; name: string }[]
  filters: { user_id?: string; penalty_type_id?: string }
  can: { manage: boolean; deduct: boolean }
}>()

const { showConfirmDelete } = useDialog()
const tab = ref('log')
const activeTypes = computed(() => props.types.filter(t => t.is_active))

const userId = ref(props.filters.user_id ? Number(props.filters.user_id) : null)
const typeId = ref(props.filters.penalty_type_id ? Number(props.filters.penalty_type_id) : null)

function refresh(page = 1) {
  router.get('/hr/penalties', { user_id: userId.value || undefined, penalty_type_id: typeId.value || undefined, page }, { preserveState: true, preserveScroll: true, replace: true })
}

const today = new Date().toLocaleDateString('en-CA')
const dialog = ref(false)
const form = useForm({
  user_id: null as number | null,
  penalty_type_id: null as number | null,
  penalty_date: today,
  reason: '',
  deduction: null as number | string | null,
})

function openCreate() {
  form.reset()
  form.clearErrors()
  form.user_id = props.employees.some(e => e.id === userId.value) ? userId.value : null
  dialog.value = true
}

function pickType(id: number) {
  if (props.can.deduct)
    form.deduction = props.types.find(t => t.id === id)?.default_deduction ?? null
}

function submit() {
  form.post('/hr/penalties', { preserveScroll: true, onSuccess: () => { dialog.value = false } })
}

async function remove(row: any) {
  if (await showConfirmDelete(`حذف عقوبة «${row.type}» من سجل ${row.user?.name}؟`))
    router.delete(`/hr/penalties/${row.id}`, { preserveScroll: true })
}

const typeDialog = ref(false)
const editingTypeId = ref<number | null>(null)
const typeForm = useForm({ name: '', default_deduction: null as number | string | null, is_active: true })

function openType(row?: any) {
  editingTypeId.value = row?.id ?? null
  typeForm.clearErrors()
  typeForm.name = row?.name ?? ''
  typeForm.default_deduction = row?.default_deduction ?? null
  typeForm.is_active = row?.is_active ?? true
  typeDialog.value = true
}

function submitType() {
  const options = { preserveScroll: true, onSuccess: () => { typeDialog.value = false } }
  if (editingTypeId.value)
    typeForm.put(`/hr/penalties/types/${editingTypeId.value}`, options)
  else
    typeForm.post('/hr/penalties/types', options)
}

async function removeType(row: any) {
  if (await showConfirmDelete(`حذف نوع «${row.name}»؟`))
    router.delete(`/hr/penalties/types/${row.id}`, { preserveScroll: true })
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="العقوبات" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="العقوبات" icon="tabler-gavel">
        <template #actions>
          <VBtn v-if="can.manage && tab === 'log'" color="primary" prepend-icon="tabler-plus" @click="openCreate">
            تسجيل عقوبة
          </VBtn>
          <VBtn v-if="can.manage && tab === 'types'" color="primary" prepend-icon="tabler-plus" @click="openType()">
            إضافة نوع
          </VBtn>
        </template>
      </AppPageHeader>

      <VTabs v-model="tab" class="mb-4">
        <VTab value="log">السجل</VTab>
        <VTab value="types">أنواع العقوبات</VTab>
      </VTabs>

      <VCard v-if="tab === 'log'">
        <VCardText>
          <VRow>
            <VCol cols="12" md="6">
              <VAutocomplete v-model="userId" :items="employees" :item-title="employeeLabel" item-value="id" label="الموظف" clearable hide-details @update:model-value="refresh()" />
            </VCol>
            <VCol cols="12" md="6">
              <VSelect v-model="typeId" :items="types" item-title="name" item-value="id" label="النوع" clearable hide-details @update:model-value="refresh()" />
            </VCol>
          </VRow>
        </VCardText>
        <PenaltyTable :rows="penalties.data" show-employee :can-remove="can.manage" @remove="remove" />
        <div v-if="penalties.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="penalties.current_page" :length="penalties.last_page" @update:model-value="refresh" />
        </div>
      </VCard>

      <VCard v-else>
        <VTable v-if="types.length">
          <thead>
            <tr>
              <th>النوع</th>
              <th>الخصم الافتراضي</th>
              <th>مرات الاستخدام</th>
              <th>الحالة</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in types" :key="row.id">
              <td class="font-weight-medium">{{ row.name }}</td>
              <td>{{ row.default_deduction ?? 'بدون خصم' }}</td>
              <td>{{ row.penalties_count }}</td>
              <td>
                <VChip size="small" variant="tonal" :color="row.is_active ? 'success' : 'secondary'">{{ row.is_active ? 'مفعّل' : 'موقوف' }}</VChip>
              </td>
              <td class="text-end">
                <template v-if="can.manage">
                  <VBtn icon size="small" variant="text" aria-label="تعديل" @click="openType(row)">
                    <VIcon size="18" icon="tabler-edit" />
                  </VBtn>
                  <VBtn icon size="small" variant="text" color="error" aria-label="حذف" @click="removeType(row)">
                    <VIcon size="18" icon="tabler-trash" />
                  </VBtn>
                </template>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد أنواع" icon="tabler-gavel" />
      </VCard>
    </div>

    <VDialog v-model="dialog" max-width="640">
      <VCard dir="rtl" title="تسجيل عقوبة">
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol cols="12" md="6">
                <VAutocomplete v-model="form.user_id" :items="employees" :item-title="employeeLabel" item-value="id" label="الموظف *" :error-messages="form.errors.user_id" />
              </VCol>
              <VCol cols="12" md="6">
                <VSelect v-model="form.penalty_type_id" :items="activeTypes" item-title="name" item-value="id" label="نوع العقوبة *" :error-messages="form.errors.penalty_type_id" @update:model-value="pickType" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model="form.penalty_date" type="date" :max="today" label="التاريخ *" :error-messages="form.errors.penalty_date" />
              </VCol>
              <VCol v-if="can.deduct" cols="12" md="6">
                <VTextField v-model="form.deduction" type="number" min="0" step="0.01" label="خصم من الراتب" hint="اتركه فارغاً إن كانت بلا خصم. الخصم يمر على اعتماد «الإضافات والخصومات»" persistent-hint :error-messages="form.errors.deduction" />
              </VCol>
              <VCol cols="12">
                <VTextarea v-model="form.reason" label="السبب *" rows="3" :error-messages="form.errors.reason" />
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

    <VDialog v-model="typeDialog" max-width="480">
      <VCard dir="rtl" :title="editingTypeId ? 'تعديل نوع' : 'نوع عقوبة جديد'">
        <VCardText>
          <VForm @submit.prevent="submitType">
            <FormFeedbackSummary :inertia-form="typeForm" />
            <VTextField v-model="typeForm.name" label="الاسم *" class="mb-4" :error-messages="typeForm.errors.name" />
            <VTextField v-model="typeForm.default_deduction" type="number" min="0" step="0.01" label="الخصم الافتراضي (اختياري)" class="mb-4" :error-messages="typeForm.errors.default_deduction" />
            <VSwitch v-model="typeForm.is_active" label="مفعّل" />
            <div class="d-flex gap-3 mt-4">
              <VBtn type="submit" color="primary" :loading="typeForm.processing">حفظ</VBtn>
              <VBtn variant="tonal" color="secondary" @click="typeDialog = false">إلغاء</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
