<script lang="ts">
export interface StageField { id?: string | null; label: string; type: string; state: string; options: string[] }
export type StageFieldRow = StageField & { text: string; saved?: string }

export const toRows = (fields: StageField[]): StageFieldRow[] => fields.map(f => ({ ...f, saved: f.type, text: (f.options ?? []).join('\n') }))
export const toFields = (rows: StageFieldRow[]): StageField[] => rows.map(({ text, saved: _saved, ...f }) => ({
  ...f,
  options: f.type === 'choice' ? text.split('\n').map(o => o.trim()).filter(Boolean) : [],
}))
</script>

<script setup lang="ts">
defineProps<{ types: Array<{ value: string; title: string }>; states: Array<{ value: string; title: string }>; readonly?: boolean }>()

const rows = defineModel<StageFieldRow[]>({ required: true })

const add = () => rows.value.push({ id: null, label: '', type: 'text', state: 'optional', options: [], text: '' })
// المبلغ المحفوظ مربوط بالحسابات فلا يتغير نوعه؛ غيره يبدأ بقيم فارغة بعد تأكيد
function setType(f: StageFieldRow, type: string) {
  if (f.id && f.type === f.saved && type !== f.saved && !confirm(`تغيير نوع «${f.label}»: القيم المسجلة سابقاً تبقى محفوظة لكنها لن تظهر في الحقل، ويبدأ فارغاً. متأكد؟`))
    return
  f.type = type
}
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
    <div class="d-flex flex-wrap align-end gap-2">
      <AppTextField v-model="f.label" label="اسم الحقل" :maxlength="100" :readonly="readonly" style="flex: 3 1 12rem;" />
      <AppSelect :model-value="f.type" :items="types" label="النوع" :disabled="!!f.id && f.saved === 'money'" :readonly="readonly" style="flex: 2 1 10rem;" @update:model-value="setType(f, $event)" />
      <AppSelect v-model="f.state" :items="states" label="الحالة" :readonly="readonly" style="flex: 1 1 7rem;" />
      <div v-if="!readonly" class="d-flex gap-1 ms-auto">
        <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="تحريك لأعلى" :disabled="i === 0" @click="move(i, -1)" />
        <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="تحريك لأسفل" :disabled="i === rows.length - 1" @click="move(i, 1)" />
        <VBtn icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف الحقل" @click="rows.splice(i, 1)" />
      </div>
    </div>
    <AppTextarea v-if="f.type === 'choice'" v-model="f.text" label="الاختيارات (كل اختيار في سطر)" rows="3" :readonly="readonly" />
  </div>
  <VBtn v-if="!readonly" variant="tonal" prepend-icon="tabler-plus" class="align-self-start" @click="add">
    إضافة حقل
  </VBtn>
</template>
