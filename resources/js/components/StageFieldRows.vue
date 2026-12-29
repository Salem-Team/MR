<script lang="ts">
export interface StageField { id?: string | null; label: string; type: string; state: string; options: string[] }
export type StageFieldRow = StageField & { text: string }

export const toRows = (fields: StageField[]): StageFieldRow[] => fields.map(f => ({ ...f, text: (f.options ?? []).join('\n') }))
export const toFields = (rows: StageFieldRow[]): StageField[] => rows.map(({ text, ...f }) => ({
  ...f,
  options: f.type === 'choice' ? text.split('\n').map(o => o.trim()).filter(Boolean) : [],
}))
</script>

<script setup lang="ts">
defineProps<{ types: Array<{ value: string; title: string }>; states: Array<{ value: string; title: string }> }>()

const rows = defineModel<StageFieldRow[]>({ required: true })

const add = () => rows.value.push({ id: null, label: '', type: 'text', state: 'optional', options: [], text: '' })
const move = (i: number, by: number) => rows.value.splice(i + by, 0, ...rows.value.splice(i, 1))
</script>

<template>
  <h3 class="text-subtitle-1">
    الحقول
  </h3>
  <p v-if="!rows.length" class="text-body-2 text-medium-emphasis">
    لا توجد حقول لهذه المرحلة.
  </p>
  <div v-for="(f, i) in rows" :key="f.id ?? i" class="border rounded pa-3 d-flex flex-column gap-3">
    <VRow dense>
      <VCol cols="12" md="5">
        <AppTextField v-model="f.label" label="اسم الحقل" :maxlength="100" />
      </VCol>
      <VCol cols="6" md="4">
        <AppSelect v-model="f.type" :items="types" label="النوع" :disabled="!!f.id" />
      </VCol>
      <VCol cols="6" md="3">
        <AppSelect v-model="f.state" :items="states" label="الحالة" />
      </VCol>
    </VRow>
    <AppTextarea v-if="f.type === 'choice'" v-model="f.text" label="الاختيارات (كل اختيار في سطر)" rows="3" />
    <div class="d-flex justify-end gap-1">
      <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="تحريك لأعلى" :disabled="i === 0" @click="move(i, -1)" />
      <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="تحريك لأسفل" :disabled="i === rows.length - 1" @click="move(i, 1)" />
      <VBtn icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف الحقل" @click="rows.splice(i, 1)" />
    </div>
  </div>
  <VBtn variant="tonal" prepend-icon="tabler-plus" class="align-self-start" @click="add">
    إضافة حقل
  </VBtn>
</template>
