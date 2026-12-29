<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'

interface Field { id?: string | null; label: string; type: string; state: string; options: string[] }
interface Condition { key: string; default: string; label: string; on: boolean; sensitive: boolean }
interface Stage { key: string; label: string; fields: Field[]; conditions: Condition[] }
interface Item { value: string; title: string }

const props = defineProps<{ stages: Stage[]; types: Item[]; states: Item[] }>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const asked = new URLSearchParams(window.location.search).get('stage')
const selected = ref(props.stages.find(s => s.key === asked)?.key ?? props.stages[0]?.key)
const fields = ref<Array<Field & { text: string }>>([])
const conditions = ref<Condition[]>([])
const error = ref('')
const busy = ref(false)
const name = ref('')
const index = computed(() => props.stages.findIndex(s => s.key === selected.value))

function load() {
  const stage = props.stages.find(s => s.key === selected.value)

  fields.value = (stage?.fields ?? []).map(f => ({ ...f, text: (f.options ?? []).join('\n') }))
  conditions.value = (stage?.conditions ?? []).map(c => ({ ...c }))
  name.value = stage?.label ?? ''
  error.value = ''
}
watch([selected, () => props.stages], load, { immediate: true })

const add = () => fields.value.push({ id: null, label: '', type: 'text', state: 'optional', options: [], text: '' })
const move = (i: number, by: number) => fields.value.splice(i + by, 0, ...fields.value.splice(i, 1))

function toggle(c: Condition, on: boolean) {
  if (!on && c.sensitive && !confirm(`تحذير: إيقاف شرط «${c.label}» يسمح بنقل العملاء بدونه. متأكد؟`))
    return
  c.on = on
}

const options = {
  preserveScroll: true,
  preserveState: true,
  onStart: () => { error.value = ''; busy.value = true },
  onError: (e: Record<string, string>) => { error.value = Object.values(e)[0] },
  onFinish: () => { busy.value = false },
}

// الاسم والترتيب الافتراضيان: يتبعهما كل عميل لم يُخصص له
const rename = () => router.put(`${ROUTES.SYSTEM_SETTINGS}/stage-fields/${selected.value}/name`, { name: name.value }, options)

function moveStage(by: number) {
  const keys = props.stages.map(s => s.key)

  keys.splice(index.value + by, 0, ...keys.splice(index.value, 1))
  router.post(`${ROUTES.SYSTEM_SETTINGS}/stage-fields-order`, { keys }, options)
}

function save() {
  error.value = ''
  busy.value = true
  router.put(`${ROUTES.SYSTEM_SETTINGS}/stage-fields/${selected.value}`, {
    fields: fields.value.map(({ text, ...f }) => ({ ...f, options: f.type === 'choice' ? text.split('\n').map(o => o.trim()).filter(Boolean) : [] })),
    conditions: conditions.value.map(({ key, label, on }) => ({ key, label: label.trim(), on })),
  }, {
    preserveScroll: true,
    preserveState: true,
    onError: (e) => { error.value = Object.values(e)[0] as string },
    onFinish: () => { busy.value = false },
  })
}
</script>

<template>
  <Head title="حقول مراحل الرحلة" />
  <div dir="rtl">
    <VBtn variant="text" prepend-icon="tabler-arrow-right" class="mb-2" @click="router.visit(ROUTES.SYSTEM_SETTINGS)">
      الإعدادات
    </VBtn>
    <VCard title="حقول مراحل الرحلة" subtitle="الحقول التي يملأها مسؤول المرحلة، وشروط إنهائها">
      <VCardText class="d-flex flex-column gap-4">
        <VAlert v-if="flashSuccess" type="success" variant="tonal" density="compact">
          {{ flashSuccess }}
        </VAlert>
        <VAlert v-if="error" type="error" variant="tonal" density="compact">
          {{ error }}
        </VAlert>
        <AppSelect v-model="selected" :items="stages" item-title="label" item-value="key" label="المرحلة" />

        <div class="d-flex flex-wrap align-end gap-2">
          <AppTextField v-model="name" label="اسم المرحلة الافتراضي" :maxlength="60" class="flex-grow-1" @keyup.enter="rename" />
          <VBtn variant="tonal" :loading="busy" :disabled="!name.trim()" @click="rename">
            حفظ الاسم
          </VBtn>
          <VBtn icon="tabler-arrow-up" variant="text" size="small" aria-label="تقديم المرحلة في الترتيب الافتراضي" :disabled="busy || index < 2" @click="moveStage(-1)" />
          <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="تأخير المرحلة في الترتيب الافتراضي" :disabled="busy || index < 1 || index === stages.length - 1" @click="moveStage(1)" />
        </div>
        <p class="text-body-2 text-medium-emphasis">
          المرحلة رقم {{ index + 1 }} من {{ stages.length }}. الاسم والترتيب هنا للعملاء الذين لم يُعدَّل لهم من صفحتهم.
        </p>

        <template v-if="conditions.length">
          <h3 class="text-subtitle-1">
            شروط الإنهاء الأساسية
          </h3>
          <div v-for="c in conditions" :key="c.key" class="d-flex flex-wrap align-center gap-3">
            <VSwitch :model-value="c.on" :aria-label="`تفعيل شرط ${c.default}`" hide-details @update:model-value="toggle(c, !!$event)" />
            <AppTextField v-model="c.label" :placeholder="c.default" :aria-label="`اسم شرط ${c.default}`" :maxlength="100" class="flex-grow-1" />
          </div>
        </template>

        <h3 class="text-subtitle-1">
          الحقول
        </h3>
        <p v-if="!fields.length" class="text-body-2 text-medium-emphasis">
          لا توجد حقول لهذه المرحلة.
        </p>
        <div v-for="(f, i) in fields" :key="f.id ?? i" class="border rounded pa-3 d-flex flex-column gap-3">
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
            <VBtn icon="tabler-arrow-down" variant="text" size="small" aria-label="تحريك لأسفل" :disabled="i === fields.length - 1" @click="move(i, 1)" />
            <VBtn icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف الحقل" @click="fields.splice(i, 1)" />
          </div>
        </div>
        <VBtn variant="tonal" prepend-icon="tabler-plus" class="align-self-start" @click="add">
          إضافة حقل
        </VBtn>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" variant="flat" :loading="busy" @click="save">
          حفظ
        </VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
