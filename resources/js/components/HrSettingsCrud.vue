<script setup lang="ts">
import { ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useDialog } from '@/composables/useDialog'

// جدول بإضافة وتعديل وحذف في نافذة، على مسارات المورد الأصلية
export interface CrudField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'number' | 'time' | 'color' | 'switch' | 'select'
  items?: Array<{ value: string | number | null; title: string }>
  multiple?: boolean
  default?: any
  disabled?: boolean
  placeholder?: string
  hint?: string
}

const props = defineProps<{
  title: string
  url: string
  rows: any[]
  columns: Array<{ title: string; value: (row: any) => unknown }>
  fields: CrudField[]
  can: { create: boolean; edit: boolean; delete: boolean }
  payload?: (data: Record<string, any>) => Record<string, any>
  noDetails?: boolean
}>()

const { showConfirmDelete } = useDialog()

const dialog = ref(false)
const editingId = ref<number | null>(null)
const empty = (): Record<string, any> => Object.fromEntries(props.fields.map(f => [f.key, f.default ?? (f.type === 'switch' ? true : f.multiple ? [] : f.type === 'select' ? null : '')]))
const form = useForm<Record<string, any>>(empty())

function open(row?: any) {
  const blank = empty()

  editingId.value = row?.id ?? null
  form.clearErrors()
  Object.assign(form, row ? Object.fromEntries(props.fields.map(f => [f.key, row[f.key] ?? blank[f.key]])) : blank)
  dialog.value = true
}

function save() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }

  form.transform(data => props.payload?.(data) ?? data)
  if (editingId.value)
    form.put(`${props.url}/${editingId.value}`, options)
  else
    form.post(props.url, options)
}

async function remove(row: any) {
  if (await showConfirmDelete(`حذف «${row.name_ar || row.name}»؟`))
    router.delete(`${props.url}/${row.id}`, { preserveScroll: true })
}
</script>

<template>
  <VCard class="mb-4">
    <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
      <span>{{ title }}</span>
      <VBtn
        v-if="can.create"
        prepend-icon="tabler-plus"
        @click="open()"
      >
        إضافة
      </VBtn>
    </VCardTitle>
    <VTable>
      <thead>
        <tr>
          <th
            v-for="c in columns"
            :key="c.title"
          >
            {{ c.title }}
          </th>
          <th>إجراءات</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="row in rows"
          :key="row.id"
        >
          <td
            v-for="c in columns"
            :key="c.title"
          >
            {{ c.value(row) }}
          </td>
          <td class="text-no-wrap">
            <Link
              v-if="!noDetails"
              :href="`${url}/${row.id}`"
              class="me-2"
            >
              التفاصيل
            </Link>
            <VBtn
              v-if="can.edit"
              icon="tabler-edit"
              variant="text"
              size="small"
              aria-label="تعديل"
              @click="open(row)"
            />
            <VBtn
              v-if="can.delete"
              icon="tabler-trash"
              variant="text"
              size="small"
              color="error"
              aria-label="حذف"
              @click="remove(row)"
            />
          </td>
        </tr>
        <tr v-if="!rows.length">
          <td
            :colspan="columns.length + 1"
            class="text-center text-medium-emphasis"
          >
            لا توجد بيانات بعد
          </td>
        </tr>
      </tbody>
    </VTable>

    <VDialog
      v-model="dialog"
      max-width="560"
    >
      <VCard
        dir="rtl"
        :title="`${editingId ? 'تعديل' : 'إضافة'} - ${title}`"
      >
        <VForm @submit.prevent="save">
          <VCardText>
            <FormFeedbackSummary :inertia-form="form" />
            <VRow>
              <VCol
                v-for="f in fields"
                :key="f.key"
                cols="12"
                :sm="f.type === 'textarea' ? 12 : 6"
              >
                <VSwitch
                  v-if="f.type === 'switch'"
                  v-model="form[f.key]"
                  :label="f.label"
                  hide-details="auto"
                  :error-messages="form.errors[f.key]"
                />
                <AppSelect
                  v-else-if="f.type === 'select'"
                  v-model="form[f.key]"
                  :label="f.label"
                  :items="f.items"
                  :multiple="f.multiple"
                  :chips="f.multiple"
                  :error-messages="form.errors[f.key]"
                />
                <AppTextarea
                  v-else-if="f.type === 'textarea'"
                  v-model="form[f.key]"
                  :label="f.label"
                  rows="2"
                  :error-messages="form.errors[f.key]"
                />
                <AppTextField
                  v-else
                  v-model="form[f.key]"
                  :label="f.label"
                  :type="f.type ?? 'text'"
                  :disabled="f.disabled"
                  :placeholder="f.placeholder"
                  :hint="f.hint"
                  :persistent-hint="!!f.hint"
                  :error-messages="form.errors[f.key]"
                />
              </VCol>
            </VRow>
          </VCardText>
          <VCardActions class="px-4 pb-4">
            <VBtn
              type="submit"
              color="primary"
              variant="flat"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
            <VBtn @click="dialog = false">
              إلغاء
            </VBtn>
          </VCardActions>
        </VForm>
      </VCard>
    </VDialog>
  </VCard>
</template>
