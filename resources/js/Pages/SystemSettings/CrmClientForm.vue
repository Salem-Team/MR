<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'
import type { ClientForm, ClientFormField } from '@/utils/clientForm'

const props = defineProps<{ slug: string; title: string; back: { module: string; title: string }; form: ClientForm; defaults: ClientForm; lists: Record<string, string[]>; canEdit: boolean }>()

definePage({ meta: { layout: 'default' } })

const { showConfirmDelete } = useDialog()
const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const copy = (value: ClientForm): ClientForm => JSON.parse(JSON.stringify(value))
const copyLists = (): Record<string, string[]> => JSON.parse(JSON.stringify(props.lists))
const form = useForm({ ...copy(props.form), lists: copyLists() })
const errorText = ref('')

const typeLabels: Record<string, string> = {
  text: 'نص قصير',
  textarea: 'نص طويل',
  number: 'رقم',
  date: 'تاريخ',
  select: 'قائمة اختيار',
  combobox: 'قائمة مع كتابة حرة',
  switch: 'نعم / لا',
  phone: 'هاتف',
  email: 'بريد إلكتروني',
  stage: 'مراحل المتابعة',
  branch: 'الفروع',
  assignee: 'الموظفون',
  datetime: 'تاريخ ووقت',
  portal: 'حساب دخول',
  code: 'كود تلقائي',
  client: 'العملاء',
  employee: 'الموظفون',
  employees: 'الموظفون (أكثر من واحد)',
  money: 'مبلغ',
  files: 'ملفات',
}
const customTypes = ['text', 'textarea', 'number', 'date', 'select', 'switch']
/** الحقول الأساسية التي تُعدَّل اختياراتها من هنا مباشرة */
const defaultOptions = Object.fromEntries(props.defaults.fields.filter(f => f.options.length).map(f => [f.key, f.options]))
const stepItems = computed(() => form.steps.map(s => ({ title: s.title || 'بدون اسم', value: s.key })))
const fieldsOf = (step: string) => form.fields.filter(f => f.step === step)
const newKey = (prefix: string) => prefix + Math.random().toString(36).slice(2, 10)

function moveStep(index: number, by: number) {
  const [step] = form.steps.splice(index, 1)

  form.steps.splice(index + by, 0, step)
}

function moveField(field: ClientFormField, by: number) {
  const siblings = fieldsOf(field.step)
  const a = form.fields.indexOf(field)
  const b = form.fields.indexOf(siblings[siblings.indexOf(field) + by])

  ;[form.fields[a], form.fields[b]] = [form.fields[b], form.fields[a]]
}

function removeStep(index: number) {
  const [step] = form.steps.splice(index, 1)
  const target = form.steps[Math.max(0, index - 1)].key

  // حقول الخطوة المحذوفة تنتقل ولا تضيع
  fieldsOf(step.key).forEach((f) => { f.step = target })
}

function addField(step: string) {
  form.fields.push({ key: newKey('c_'), label: '', type: 'text', types: customTypes, step, required: false, visible: true, half: false, options: [], custom: true, locked: [], edit_only: false })
}
async function removeField(field: ClientFormField) {
  if (await showConfirmDelete(`هل تريد حذف الحقل «${field.label || 'بدون اسم'}»؟ لن يظهر في الفورم ولا في صفحة التفاصيل. لإيقافه مؤقتاً أخفِه بدلاً من حذفه.`))
    form.fields.splice(form.fields.indexOf(field), 1)
}

/** الخطوات والحقول الأساسية ترجع للافتراضي، والحقول المضافة تبقى في آخر خطوة. */
function restoreDefaults() {
  const defaults = copy(props.defaults)
  const last = defaults.steps[defaults.steps.length - 1].key
  const custom = form.fields.filter(f => f.custom).map(f => ({ ...f, step: last }))

  form.steps = defaults.steps
  form.review = defaults.review
  form.fields = [...defaults.fields, ...custom]
}

function fieldError(field: ClientFormField) {
  const prefix = `fields.${form.fields.indexOf(field)}.`

  return Object.entries(form.errors).find(([k]) => k.startsWith(prefix))?.[1]
}

const listError = (key: string) => Object.entries(form.errors).find(([k]) => k === `lists.${key}` || k.startsWith(`lists.${key}.`))?.[1]

function save() {
  errorText.value = ''
  form.transform(data => ({
    ...data,
    // القائمة التي لم تتغير لا تُرسل، حتى لا تلغي تعديلاً تم من صفحة أخرى
    lists: Object.fromEntries(Object.entries(data.lists).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(props.lists[k]))),
  })).put(`${ROUTES.SYSTEM_SETTINGS}/${props.slug}-form`, {
    preserveScroll: true,
    onSuccess: () => { Object.assign(form, copy(props.form), { lists: copyLists() }) },
    onError: (errors) => { errorText.value = Object.values(errors)[0] },
  })
}
</script>

<template>
  <Head :title="title" />
  <div dir="rtl">
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/${back.module}`)"
    >
      {{ back.title }}
    </VBtn>

    <VCard class="mb-4">
      <VCardText class="d-flex align-center flex-wrap gap-3">
        <div class="flex-grow-1">
          <h1 class="text-h5 mb-1">
            {{ title }}
          </h1>
          <p class="text-medium-emphasis mb-0">
            يتحكم في فورم الإضافة والتعديل: الخطوات، وترتيب الحقول، ونوعها، والإجباري منها.
            <template v-if="slug === 'crm-lead'">
              يُستخدم من صفحة «عميل محتمل» ولتعديل العميل حتى يصل لمرحلة المعاينة. اختيارات القوائم الأساسية مشتركة مع فورم العميل.
            </template>
          </p>
        </div>
        <VBtn v-if="canEdit" variant="text" @click="restoreDefaults">
          استعادة الافتراضي
        </VBtn>
        <VBtn v-if="canEdit" color="primary" :loading="form.processing" @click="save">
          حفظ
        </VBtn>
      </VCardText>
    </VCard>

    <VAlert v-if="errorText" type="error" variant="tonal" class="mb-4">
      {{ errorText }}
    </VAlert>
    <VAlert v-else-if="flashSuccess && !form.isDirty" type="success" variant="tonal" class="mb-4">
      {{ flashSuccess }}
    </VAlert>

    <fieldset :disabled="!canEdit" class="form-builder">
      <VCard v-for="(step, i) in form.steps" :key="step.key" class="mb-4" :data-step="step.key">
        <VCardText>
          <div class="d-flex align-end gap-2 mb-4">
            <AppTextField
              v-model="step.title"
              :label="`اسم الخطوة ${i + 1}`"
              maxlength="50"
              :disabled="!canEdit"
              :error-messages="(form.errors as any)[`steps.${i}.title`]"
            />
            <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="نقل الخطوة لأعلى" :disabled="i === 0" @click="moveStep(i, -1)" />
            <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="نقل الخطوة لأسفل" :disabled="i === form.steps.length - 1" @click="moveStep(i, 1)" />
            <VBtn icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف الخطوة" :disabled="form.steps.length === 1" @click="removeStep(i)" />
          </div>

          <div
            v-for="(field, n) in fieldsOf(step.key)"
            :key="field.key"
            class="field-row"
            :class="{ 'field-row--hidden': !field.visible }"
            :data-field="field.key"
          >
            <div class="field-main">
              <AppTextField v-model="field.label" label="اسم الحقل" maxlength="100" :disabled="!canEdit" :error-messages="fieldError(field)" />
              <AppSelect
                v-model="field.type"
                label="النوع"
                :items="field.types.map(t => ({ title: typeLabels[t] ?? t, value: t }))"
                :disabled="!canEdit || field.types.length < 2"
              />
              <AppSelect v-model="field.step" label="الخطوة" :items="stepItems" :disabled="!canEdit" />
            </div>
            <AppCombobox
              v-if="field.type === 'select' && (field.custom || defaultOptions[field.key])"
              v-model="field.options"
              class="mt-3"
              label="اختيارات القائمة (اكتب الاختيار ثم Enter)"
              multiple
              chips
              closable-chips
              :disabled="!canEdit"
            />
            <AppCombobox
              v-else-if="form.lists[field.key] && field.type !== 'text'"
              v-model="form.lists[field.key]"
              class="mt-3"
              label="اختيارات القائمة (اكتب الاختيار ثم Enter)"
              :hint="field.key === 'unit_location' ? 'مناطق مهندسي الموقع تُضاف للقائمة تلقائياً' : undefined"
              persistent-hint
              multiple
              chips
              closable-chips
              :disabled="!canEdit"
              :error-messages="listError(field.key)"
            />
            <div class="d-flex align-center flex-wrap gap-4 mt-2">
              <VSwitch v-model="field.visible" label="ظاهر" hide-details :disabled="!canEdit || field.locked.includes('visible')" />
              <VSwitch
                v-if="field.type !== 'switch'"
                v-model="field.required"
                label="إجباري"
                hide-details
                :disabled="!canEdit || !field.visible || field.locked.includes('required')"
              />
              <VSwitch v-if="field.type !== 'portal'" v-model="field.half" label="نصف عرض" hide-details :disabled="!canEdit" />
              <span v-if="field.edit_only" class="text-caption text-medium-emphasis">يظهر عند التعديل فقط</span>
              <VSpacer />
              <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="نقل الحقل لأعلى" :disabled="n === 0" @click="moveField(field, -1)" />
              <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="نقل الحقل لأسفل" :disabled="n === fieldsOf(step.key).length - 1" @click="moveField(field, 1)" />
              <VBtn v-if="field.custom" icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف الحقل" @click="removeField(field)" />
            </div>
          </div>
          <p v-if="!fieldsOf(step.key).length" class="text-medium-emphasis">
            الخطوة فارغة ولن تظهر في الفورم.
          </p>

          <VBtn v-if="canEdit" variant="tonal" prepend-icon="tabler-plus" class="mt-4" @click="addField(step.key)">
            إضافة حقل
          </VBtn>
        </VCardText>
      </VCard>
    </fieldset>

    <VCard>
      <VCardText class="d-flex align-center flex-wrap gap-4">
        <VBtn v-if="canEdit" variant="tonal" prepend-icon="tabler-plus" :disabled="form.steps.length >= 10" @click="form.steps.push({ key: newKey('s_'), title: '' })">
          إضافة خطوة
        </VBtn>
        <VSwitch v-model="form.review" label="خطوة «المراجعة» قبل الحفظ" hide-details :disabled="!canEdit" />
        <VSpacer />
        <VBtn v-if="canEdit" color="primary" :loading="form.processing" @click="save">
          حفظ
        </VBtn>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.form-builder {
  border: 0;
  padding: 0;
  min-inline-size: 0;
}

.field-row {
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding-block: 16px;
}

.field-row--hidden .field-main {
  opacity: 0.55;
}

.field-main {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
}
</style>
