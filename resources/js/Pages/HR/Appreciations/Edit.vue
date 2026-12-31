<script setup lang="ts">
import { ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  appreciation: {
    id: number
    user_id: number
    award_type_id: number
    award_name: string
    description: string
    value?: number | null
    award_date: string
    achievement: string
    notes?: string | null
    is_public?: boolean
  }
  awardTypes: Array<{ id: number; name: string }>
  employees: Array<{ id: number; name: string; employee_code?: string | null }>
}>()

const form = ref({
  user_id: props.appreciation?.user_id ?? '',
  award_type_id: props.appreciation?.award_type_id ?? '',
  award_name: props.appreciation?.award_name ?? '',
  description: props.appreciation?.description ?? '',
  value: props.appreciation?.value ?? null as number | null,
  award_date: props.appreciation?.award_date ? props.appreciation.award_date.slice(0, 10) : '',
  achievement: props.appreciation?.achievement ?? '',
  notes: props.appreciation?.notes ?? '',
  is_public: props.appreciation?.is_public ?? true,
})
watch(() => props.appreciation, (a) => {
  if (!a)
    return
  form.value = {
    user_id: a.user_id,
    award_type_id: a.award_type_id,
    award_name: a.award_name,
    description: a.description,
    value: a.value ?? null,
    award_date: a.award_date ? a.award_date.slice(0, 10) : '',
    achievement: a.achievement,
    notes: a.notes ?? '',
    is_public: a.is_public ?? true,
  }
}, { immediate: true })

const isSubmitting = ref(false)
const errors = ref<Record<string, string>>({})

function submit() {
  isSubmitting.value = true
  errors.value = {}
  window.axios.put(`/hr/appreciations/${props.appreciation?.id}`, form.value)
    .then(() => router.visit(`/hr/appreciations/${props.appreciation?.id}`))
    .catch((err) => {
      if (err.response?.data?.errors)
        errors.value = err.response.data.errors
    })
    .finally(() => { isSubmitting.value = false })
}
</script>

<template>
  <Head title="تعديل التقدير" />
  <div class="form-page" dir="rtl">
    <AppPageHeader
      title="تعديل التقدير"
      icon="tabler-edit"
    />
    <VCard class="pa-6">
      <VForm @submit.prevent="submit">
        <VRow>
          <VCol cols="12" md="6">
            <AppSelect v-model="form.user_id" :items="(employees || []).map(e => ({ title: employeeLabel(e), value: e.id }))" label="الموظف *" :error-messages="errors.user_id" required />
          </VCol>
          <VCol cols="12" md="6">
            <AppSelect v-model="form.award_type_id" :items="(awardTypes || []).map(t => ({ title: t.name, value: t.id }))" label="نوع التقدير *" :error-messages="errors.award_type_id" required />
          </VCol>
          <VCol cols="12">
            <AppTextField v-model="form.award_name" label="اسم التقدير *" :error-messages="errors.award_name" required />
          </VCol>
          <VCol cols="12">
            <AppTextarea v-model="form.description" label="الوصف *" :error-messages="errors.description" rows="3" required />
          </VCol>
          <VCol cols="12" md="6">
            <AppTextField v-model.number="form.value" type="number" label="القيمة" :error-messages="errors.value" />
          </VCol>
          <VCol cols="12" md="6">
            <AppDateTimePicker v-model="form.award_date" label="التاريخ *" :error-messages="errors.award_date" required />
          </VCol>
          <VCol cols="12">
            <AppTextField v-model="form.achievement" label="الإنجاز *" :error-messages="errors.achievement" required />
          </VCol>
          <VCol cols="12">
            <AppTextarea v-model="form.notes" label="ملاحظات" :error-messages="errors.notes" rows="2" />
          </VCol>
          <VCol cols="12">
            <VCheckbox v-model="form.is_public" label="عرض عام" />
          </VCol>
          <VCol cols="12" class="d-flex gap-3">
            <VBtn type="submit" color="primary" :loading="isSubmitting">
              حفظ
            </VBtn>
            <VBtn variant="outlined" @click="router.visit(`/hr/appreciations/${appreciation?.id}`)">
              إلغاء
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCard>
  </div>
</template>

<style scoped>
.form-page { padding: 24px; max-width: 900px; }
</style>
