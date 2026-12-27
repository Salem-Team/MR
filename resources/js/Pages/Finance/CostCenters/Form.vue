<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  center: { id: number; code: string; name: string; project_id: number | null; branch_id: number | null; is_active: boolean } | null
  branches: Array<{ id: number; name: string }>
}>()

const title = props.center ? 'تعديل مركز تكلفة' : 'إضافة مركز تكلفة'

const form = useForm({
  code: props.center?.code ?? '',
  name: props.center?.name ?? '',
  branch_id: props.center?.branch_id ?? null,
  is_active: props.center?.is_active ?? true,
})

function submit() {
  if (props.center)
    form.put(`/finance/cost-centers/${props.center.id}`)
  else
    form.post('/finance/cost-centers')
}
</script>

<template>
  <Head :title="title" />

  <div dir="rtl">
    <VCard>
      <VCardTitle>{{ title }}</VCardTitle>
      <VDivider />
      <VCardText>
        <VForm @submit.prevent="submit">
          <FormFeedbackSummary :inertia-form="form" />
          <VAlert
            v-if="center?.project_id"
            type="info"
            variant="tonal"
            class="mb-4"
          >
            هذا مركز تكلفة مشروع: الكود والاسم والفرع يتبعون المشروع.
          </VAlert>
          <VRow>
            <VCol
              cols="12"
              md="4"
            >
              <AppTextField
                v-model="form.code"
                label="الكود"
                :disabled="!!center?.project_id"
                :error-messages="form.errors.code"
              />
            </VCol>
            <VCol
              cols="12"
              md="8"
            >
              <AppTextField
                v-model="form.name"
                label="الاسم"
                :disabled="!!center?.project_id"
                :error-messages="form.errors.name"
              />
            </VCol>
            <VCol
              v-if="branches.length"
              cols="12"
              md="4"
            >
              <AppSelect
                v-model="form.branch_id"
                :items="branches"
                item-title="name"
                item-value="id"
                label="الفرع"
                placeholder="كل الفروع"
                clearable
                :disabled="!!center?.project_id"
                :error-messages="form.errors.branch_id"
              />
            </VCol>
            <VCol cols="12">
              <VSwitch
                v-model="form.is_active"
                label="نشط"
                color="primary"
              />
            </VCol>
            <VCol
              cols="12"
              class="d-flex gap-3"
            >
              <VBtn
                type="submit"
                :loading="form.processing"
              >
                حفظ
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                @click="router.visit('/finance/cost-centers')"
              >
                إلغاء
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </div>
</template>
