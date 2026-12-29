<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  center: { id: number; code: string; name: string; project_id: number | null; branch_id: number | null; is_active: boolean } | null
  branches: Array<{ id: number; name: string }>
}>()

const lists = [
  { key: 'sub_statements', label: 'البيان الفرعي', hint: 'مثال: مرحلة تأسيس السباكة' },
  { key: 'expense_types', label: 'نوع الصرف', hint: 'مثال: أعمال تركيب، توريد وتركيب' },
  { key: 'spend_parties', label: 'جهة الصرف', hint: 'مثال: فاتورة، كشف أعمال' },
] as const

const title = props.center ? 'تعديل مركز تكلفة' : 'إضافة مركز تكلفة'

const form = useForm({
  code: props.center?.code ?? '',
  name: props.center?.name ?? '',
  branch_id: props.center?.branch_id ?? null,
  is_active: props.center?.is_active ?? true,
  sub_statements: [...(props.center?.sub_statements ?? [])],
  expense_types: [...(props.center?.expense_types ?? [])],
  spend_parties: [...(props.center?.spend_parties ?? [])],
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
                :label="center?.project_id ? 'الكود' : 'الكود *'"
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
                :label="center?.project_id ? 'الاسم' : 'الاسم *'"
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
            <VCol
              v-for="list in lists"
              :key="list.key"
              cols="12"
              md="4"
            >
              <div class="text-subtitle-2 mb-2">
                {{ list.label }}
              </div>
              <div
                v-for="(_, i) in form[list.key]"
                :key="i"
                class="d-flex align-start gap-2 mb-2"
              >
                <AppTextField
                  v-model="form[list.key][i]"
                  :placeholder="list.hint"
                  :aria-label="list.label"
                  maxlength="255"
                  :error-messages="(form.errors as Record<string, string>)[`${list.key}.${i}`]"
                />
                <VBtn
                  icon="tabler-trash"
                  variant="text"
                  color="error"
                  size="small"
                  :aria-label="`حذف من ${list.label}`"
                  @click="form[list.key].splice(i, 1)"
                />
              </div>
              <VBtn
                variant="tonal"
                size="small"
                prepend-icon="tabler-plus"
                @click="form[list.key].push('')"
              >
                إضافة
              </VBtn>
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
