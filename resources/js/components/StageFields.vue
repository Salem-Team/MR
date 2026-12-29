<script setup lang="ts">
import { computed, ref, watch } from 'vue'

export interface StageField { id: string; label: string; type: string; state: string; options: string[] }
interface FileRef { id: number; name: string; url: string }

const props = defineProps<{
  fields: StageField[]
  values?: Record<string, any>
  editable?: boolean
  busy?: boolean
  submit?: (data: Record<string, unknown>) => Promise<boolean>
}>()

const isFile = (f: StageField) => f.type === 'files' || f.type === 'video'
const form = ref<Record<string, any>>({})
const files = ref<Record<string, File[]>>({})
const removed = ref<number[]>([])
const dirty = ref(new Set<string>())

function reset() {
  // الحفظ عبر multipart يعيد المربع '1'/'0'
  form.value = Object.fromEntries(props.fields.filter(f => !isFile(f)).map((f) => {
    const v = props.values?.[f.id] ?? null

    return [f.id, f.type === 'checkbox' ? !!Number(v) : v]
  }))
  files.value = {}
  removed.value = []
  dirty.value = new Set()
}
// القيم المحفوظة فقط تعيد ضبط الفورم، لا كل تحديث للصفحة
watch(() => JSON.stringify([props.fields, props.values]), reset, { immediate: true })

function set(id: string, value: unknown) {
  form.value[id] = value
  dirty.value.add(id)
}
const filesOf = (f: StageField): FileRef[] => (props.values?.[f.id] ?? []).filter((d: FileRef) => !removed.value.includes(d.id))
function pick(id: string, value: File | File[] | null | undefined) { files.value[id] = [value ?? []].flat() }

const changed = computed(() => dirty.value.size > 0 || removed.value.length > 0 || Object.values(files.value).some(f => f.length))

// ترجع true لو لا يوجد ما يُحفظ أو نجح الحفظ
async function save() {
  if (!props.editable || !changed.value || !props.submit)
    return true
  const ok = await props.submit({
    values: Object.fromEntries([...dirty.value].map(id => [id, form.value[id] ?? ''])),
    files: Object.fromEntries(Object.entries(files.value).filter(([, f]) => f.length)),
    remove: removed.value,
  })
  if (ok)
    reset()

  return ok
}
defineExpose({ save })

function display(f: StageField) {
  const v = props.values?.[f.id]
  if (f.type === 'checkbox')
    return Number(v) ? 'نعم' : 'لا'

  return v === null || v === undefined || v === '' ? '—' : String(v)
}
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <template v-for="f in fields" :key="f.id">
      <div v-if="isFile(f)">
        <p class="text-body-2 mb-1">
          {{ f.label }}{{ editable && f.state === 'required' ? ' *' : '' }}
        </p>
        <div class="d-flex flex-wrap gap-2 mb-1">
          <VChip v-for="d in filesOf(f)" :key="d.id" :href="d.url" target="_blank" rel="noopener" :closable="editable" :close-label="`إزالة ${d.name}`" @click:close.prevent="removed.push(d.id)">
            {{ d.name }}
          </VChip>
          <span v-if="!editable && !filesOf(f).length" class="text-body-2 text-medium-emphasis">—</span>
        </div>
        <VFileInput v-if="editable" :model-value="files[f.id] ?? []" multiple :accept="f.type === 'video' ? '.mp4,.mov,.webm,.m4v' : undefined" :aria-label="f.label" placeholder="اختر ملفاً" hide-details @update:model-value="pick(f.id, $event)" />
      </div>
      <div v-else-if="!editable" class="d-flex flex-wrap gap-2 text-body-2">
        <span class="text-medium-emphasis">{{ f.label }}:</span>
        <a v-if="f.type === 'link' && /^https?:\/\//i.test(display(f))" :href="display(f)" target="_blank" rel="noopener noreferrer" dir="ltr">{{ display(f) }}</a>
        <span v-else>{{ display(f) }}</span>
      </div>
      <VCheckbox v-else-if="f.type === 'checkbox'" :model-value="!!form[f.id]" :label="f.state === 'required' ? `${f.label} *` : f.label" hide-details @update:model-value="set(f.id, !!$event)" />
      <AppSelect v-else-if="f.type === 'choice'" :model-value="form[f.id]" :items="f.options" :label="f.state === 'required' ? `${f.label} *` : f.label" clearable @update:model-value="set(f.id, $event)" />
      <AppDateTimePicker v-else-if="f.type === 'datetime'" :model-value="form[f.id] ?? ''" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" :label="f.state === 'required' ? `${f.label} *` : f.label" @update:model-value="set(f.id, $event)" />
      <AppTextField v-else :model-value="form[f.id]" :type="['number', 'money'].includes(f.type) ? 'number' : 'text'" :label="f.state === 'required' ? `${f.label} *` : f.label" :suffix="f.type === 'money' ? 'ج.م' : undefined" :hint="f.type === 'money' ? 'يصل للمحاسب ليؤكد استلامه' : undefined" :persistent-hint="f.type === 'money'" :placeholder="f.type === 'location' ? 'رابط خرائط أو عنوان' : f.type === 'link' ? 'https://' : undefined" @update:model-value="set(f.id, $event)" />
    </template>
    <VBtn v-if="editable" variant="tonal" class="align-self-start" :disabled="!changed || busy" @click="save">
      حفظ البيانات
    </VBtn>
  </div>
</template>
