<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'
import StageFieldRows, { toFields, toRows } from '@/components/StageFieldRows.vue'
import { type StageRole, roleAfterDepartment, rolesFor } from '@/utils/stageRoles'
import type { StageField, StageFieldRow } from '@/components/StageFieldRows.vue'

interface Condition { key: string; default: string; label: string; on: boolean; sensitive: boolean }
interface Stage { key: string; label: string; custom: boolean; role: string; department: string | null; fields: StageField[]; conditions: Condition[] }
interface Item { value: string; title: string }

const props = defineProps<{
  stages: Stage[]
  types: Item[]
  states: Item[]
  departments: Item[]
  roles: StageRole[]
  client: { id: number; name: string } | null
  clients: Array<{ id: number; name: string }>
  can: { add: boolean; delete: boolean }
}>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const asked = new URLSearchParams(window.location.search).get('stage')
// مع عميل مختار: مراحله الخاصة، و'' = مرحلة جديدة له
const selected = ref(props.stages.find(s => s.key === asked)?.key ?? props.stages[0]?.key ?? '')
const stageItems = computed(() => props.client && props.can.add ? [...props.stages, { key: '', label: '+ مرحلة جديدة' }] : props.stages)
const role = ref<string | null>(null)
const fields = ref<StageFieldRow[]>([])
const conditions = ref<Condition[]>([])
const error = ref('')
const busy = ref(false)
const name = ref('')
const department = ref<string | null>(null)
const index = computed(() => props.stages.findIndex(s => s.key === selected.value))

function load() {
  const stage = props.stages.find(s => s.key === selected.value)

  fields.value = toRows(stage?.fields ?? [])
  conditions.value = (stage?.conditions ?? []).map(c => ({ ...c }))
  name.value = stage?.label ?? ''
  department.value = stage?.department ?? null
  role.value = stage?.role ?? null
  error.value = ''
}
// لا نعيد التحميل مع كل رد: خطأ الحفظ أو حفظ الاسم كان يمسح الحقول غير المحفوظة
watch(selected, load, { immediate: true })

// دور المرحلة الأساسية ثابت
const editsRole = computed(() => !selected.value || !!props.stages[index.value]?.custom)
const setDepartment = (value: string | null) => {
  department.value = value
  if (editsRole.value)
    role.value = roleAfterDepartment(props.roles, value, role.value)
}
const pickClient = (id: number | null) => router.visit(`${ROUTES.SYSTEM_SETTINGS}/stage-fields${id ? `?client=${id}` : ''}`)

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

function create() {
  const known = props.stages.map(s => s.key)

  router.post(`/leads/${props.client!.id}/workflow/stages`, { name: name.value, role: role.value, department: department.value, icon: 'tabler-flag', fields: toFields(fields.value) }, {
    ...options,
    onSuccess: () => {
      selected.value = props.stages.find(s => !known.includes(s.key))?.key ?? selected.value
    },
  })
}

function removeStage() {
  const where = props.client ? `رحلة ${props.client.name}` : 'رحلة كل العملاء'
  if (!confirm(`حذف «${name.value}» من ${where}؟`))
    return
  router.delete(props.client ? `/leads/${props.client.id}/workflow/stages/${selected.value}` : `${ROUTES.SYSTEM_SETTINGS}/stage-fields/${selected.value}`, {
    ...options,
    onSuccess: () => { selected.value = props.stages[0]?.key ?? '' },
  })
}

function save() {
  error.value = ''
  busy.value = true
  router.put(`${ROUTES.SYSTEM_SETTINGS}/stage-fields/${selected.value}`, {
    fields: toFields(fields.value),
    department: department.value,
    ...(editsRole.value ? { role: role.value } : {}),
    conditions: conditions.value.map(({ key, label, on }) => ({ key, label: label.trim(), on })),
  }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: load,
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
        <AppAutocomplete :model-value="client?.id ?? null" :items="clients" item-title="name" item-value="id" label="العميل" placeholder="كل العملاء (الإعداد الافتراضي)" clearable @update:model-value="pickClient" />
        <VAlert :type="client ? 'info' : 'warning'" variant="tonal" density="compact">
          {{ client ? `المراحل هنا تخص ${client.name} وحده، ولا تظهر عند أي عميل آخر.` : 'التعديل هنا يسري على كل العملاء. لإضافة مرحلة لعميل واحد اختر العميل.' }}
        </VAlert>
        <AppSelect v-model="selected" :items="stageItems" item-title="label" item-value="key" label="المرحلة" />

        <template v-if="!selected">
          <AppTextField v-model="name" label="اسم المرحلة *" :maxlength="60" />
        </template>
        <div v-else class="d-flex flex-wrap align-end gap-2">
          <AppTextField v-model="name" :label="client ? 'اسم المرحلة' : 'اسم المرحلة الافتراضي'" :maxlength="60" class="flex-grow-1" @keyup.enter="rename" />
          <VBtn variant="tonal" :loading="busy" :disabled="!name.trim()" @click="rename">
            حفظ الاسم
          </VBtn>
          <VBtn v-if="!client" icon="tabler-arrow-up" variant="text" size="small" aria-label="تقديم المرحلة في الترتيب الافتراضي" :disabled="busy || index < 2" @click="moveStage(-1)" />
          <VBtn v-if="!client" icon="tabler-arrow-down" variant="text" size="small" aria-label="تأخير المرحلة في الترتيب الافتراضي" :disabled="busy || index < 1 || index === stages.length - 1" @click="moveStage(1)" />
        </div>
        <p v-if="!client" class="text-body-2 text-medium-emphasis">
          المرحلة رقم {{ index + 1 }} من {{ stages.length }}. الاسم والترتيب هنا للعملاء الذين لم يُعدَّل لهم من صفحتهم.
        </p>

        <AppSelect
          :model-value="department"
          :items="[...departments, { value: null, title: 'بدون قسم (تصل لصاحب الدور مباشرة)' }]"
          label="القسم المسؤول"
          :hint="`لما الدور ييجي على المرحلة دي، تتسند لمدير القسم وهو يوزعها.${client ? '' : ' يسري على كل العملاء من أول انتقال جديد.'}`"
          persistent-hint
          @update:model-value="setDepartment"
        />
        <AppSelect v-if="editsRole" v-model="role" :items="rolesFor(roles, department, role)" label="الدور المسؤول *" />

        <template v-if="conditions.length">
          <h3 class="text-subtitle-1">
            شروط الإنهاء الأساسية
          </h3>
          <div v-for="c in conditions" :key="c.key" class="d-flex flex-wrap align-center gap-3">
            <VSwitch :model-value="c.on" :aria-label="`تفعيل شرط ${c.default}`" hide-details @update:model-value="toggle(c, !!$event)" />
            <AppTextField v-model="c.label" :placeholder="c.default" :aria-label="`اسم شرط ${c.default}`" :maxlength="100" class="flex-grow-1" />
          </div>
        </template>

        <StageFieldRows v-model="fields" :types="types" :states="states" />
      </VCardText>
      <VCardActions>
        <VBtn v-if="can.delete && stages[index]?.custom" color="error" variant="text" prepend-icon="tabler-trash" :disabled="busy" @click="removeStage">
          {{ client ? 'حذف المرحلة' : 'حذف من كل العملاء' }}
        </VBtn>
        <VSpacer />
        <VBtn color="primary" variant="flat" :loading="busy" :disabled="(!selected && !name.trim()) || (editsRole && !role)" @click="selected ? save() : create()">
          {{ selected ? 'حفظ' : `إضافة المرحلة إلى ${client?.name}` }}
        </VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
