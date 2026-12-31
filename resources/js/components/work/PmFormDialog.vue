<script setup lang="ts">
import { watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

export interface PmField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date' | 'number' | 'file'
  required?: boolean
  full?: boolean
  items?: { id: number | string; name: string }[] | ((data: Record<string, any>) => { id: number | string; name: string }[])
  hint?: string
}

// نافذة إضافة/تعديل بنفس شكل «عميل جديد»؛ التحقق كله من الخادم
const props = defineProps<{
  title: string
  url: string | ((data: Record<string, any>) => string)
  method?: 'post' | 'put'
  fields: PmField[]
  initial: Record<string, any>
  /** حقول مشتقة تُرسل مع النموذج (مثل عميل المشروع) */
  extend?: (data: Record<string, any>) => Record<string, any>
}>()

const emit = defineEmits<{ close: [] }>()
const form = useForm<Record<string, any>>({ ...props.initial })

const itemsOf = (f: PmField) => typeof f.items === 'function' ? f.items(form.data()) : f.items ?? []

// اختيار لم يعد ضمن قائمته (مثل مسؤول ليس في فريق المشروع الجديد) يُمسح
watch(() => props.fields.map(f => typeof f.items === 'function' ? itemsOf(f).map(i => i.id).join() : ''), () => {
  for (const f of props.fields) {
    if (typeof f.items === 'function' && form[f.key] && !itemsOf(f).some(i => i.id === form[f.key]))
      form[f.key] = null
  }
})

function submit() {
  // بعض الروابط تُبنى من قيمة الحقل (/assets/{id}/assign)، فالإرسال بحقل فارغ يعطي 404
  form.clearErrors()
  const missing = props.fields.filter(f => f.required && (form[f.key] === null || form[f.key] === ''))
  missing.forEach(f => form.setError(f.key, `${f.label} مطلوب.`))
  if (missing.length)
    return

  const url = typeof props.url === 'function' ? props.url(form.data()) : props.url

  // stay: يبقى في نفس الصفحة والتبويب بعد الحفظ
  form.transform(data => ({ ...data, ...props.extend?.(data), stay: 1 }))[props.method ?? 'post'](url, {
    preserveScroll: true,
    onSuccess: () => emit('close'),
  })
}
</script>

<template>
  <FormDialogShell :title="title" :loading="form.processing" @close="emit('close')" @submit="submit">
    <FormFeedbackSummary :inertia-form="form" form-scoped />
    <VRow>
      <VCol v-for="f in fields" :key="f.key" cols="12" :sm="f.full ? 12 : 6">
        <AppAutocomplete
          v-if="f.type === 'select'"
          v-model="form[f.key]"
          :items="itemsOf(f)"
          item-title="name"
          item-value="id"
          :label="f.required ? `${f.label} *` : f.label"
          :hint="f.hint"
          :persistent-hint="!!f.hint"
          :error-messages="form.errors[f.key]"
        />
        <AppDateTimePicker
          v-else-if="f.type === 'date'"
          v-model="form[f.key]"
          :label="f.required ? `${f.label} *` : f.label"
          :error-messages="form.errors[f.key]"
        />
        <AppFileInput
          v-else-if="f.type === 'file'"
          :label="f.required ? `${f.label} *` : f.label"
          accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx"
          :hint="f.hint"
          persistent-hint
          :error-messages="form.errors[f.key]"
          @update:model-value="(v: File | File[] | null) => form[f.key] = Array.isArray(v) ? v[0] ?? null : v"
        />
        <AppTextField
          v-else
          v-model="form[f.key]"
          :type="f.type ?? 'text'"
          :label="f.required ? `${f.label} *` : f.label"
          :error-messages="form.errors[f.key]"
        />
      </VCol>
    </VRow>
  </FormDialogShell>
</template>
