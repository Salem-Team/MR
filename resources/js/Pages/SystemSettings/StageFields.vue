<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'
import AppPageHeader from '@/components/AppPageHeader.vue'
import StageFieldRows, { toFields, toRows } from '@/components/StageFieldRows.vue'
import { type StageRole, roleAfterDepartment, rolesFor } from '@/utils/stageRoles'
import type { StageField, StageFieldRow } from '@/components/StageFieldRows.vue'

interface Condition { key: string; default: string; label: string; on: boolean; sensitive: boolean }
interface Stage { key: string; label: string; shared: boolean; custom: boolean; role: string; department: string | null; fields: StageField[]; conditions: Condition[] }
interface Item { value: string; title: string }

const props = defineProps<{
  stages: Stage[]
  types: Item[]
  states: Item[]
  departments: Item[]
  roles: StageRole[]
  client: { id: number; name: string } | null
  clients: Array<{ id: number; name: string }>
  can: { add: boolean; edit: boolean; delete: boolean }
  frozen: number
}>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const asked = new URLSearchParams(window.location.search).get('stage')
// '' = مرحلة جديدة (لكل العملاء أو للعميل المختار)
const selected = ref(props.stages.find(s => s.key === asked)?.key ?? props.stages[0]?.key ?? '')
const creating = computed(() => !selected.value && props.can.add)
const tab = ref(selected.value ? 'fields' : 'settings')
const role = ref<string | null>(null)
const fields = ref<StageFieldRow[]>([])
const conditions = ref<Condition[]>([])
const error = ref('')
const busy = ref(false)
const name = ref('')
const department = ref<string | null>(null)
// عملاء محددين للمرحلة الجديدة؛ فارغ = كل العملاء
const chosen = ref<number[]>([])
const index = computed(() => props.stages.findIndex(s => s.key === selected.value))

function load() {
  const stage = props.stages.find(s => s.key === selected.value)

  fields.value = toRows(stage?.fields ?? [])
  conditions.value = (stage?.conditions ?? []).map(c => ({ ...c }))
  name.value = stage?.label ?? ''
  department.value = stage?.department ?? null
  role.value = stage?.role ?? null
  chosen.value = []
  error.value = ''
}
// لا نعيد التحميل مع كل رد: خطأ الحفظ أو حفظ الاسم كان يمسح الحقول غير المحفوظة
load()

const dirty = computed(() => {
  const stage = props.stages[index.value]
  if (!stage)
    return creating.value && !!(name.value || department.value || role.value || fields.value.length || chosen.value.length)

  return name.value !== stage.label || department.value !== stage.department || role.value !== stage.role
    || JSON.stringify(toFields(fields.value)) !== JSON.stringify(toFields(toRows(stage.fields)))
    || JSON.stringify(conditions.value) !== JSON.stringify(stage.conditions)
})
const mayLeave = () => !dirty.value || confirm('فيه تعديلات لم تُحفظ وستضيع. متأكد؟')

function open(key: string) {
  selected.value = key
  tab.value = key ? 'fields' : 'settings'
  load()
}
function select(key: string) {
  if (key !== selected.value && mayLeave())
    open(key)
}
const cancel = () => creating.value ? open(props.stages[0]?.key ?? '') : load()

// في رحلة العميل: المرحلة المشتركة تُقرأ فقط، واسمها وترتيبها وحذفها يخصه وحده
const shared = computed(() => !!props.stages[index.value]?.shared)
const editShared = () => mayLeave() && router.visit(`${ROUTES.SYSTEM_SETTINGS}/stage-fields?stage=${selected.value}`)
// دور المرحلة الأساسية ثابت
const editsRole = computed(() => !selected.value || !!props.stages[index.value]?.custom)
const setDepartment = (value: string | null) => {
  department.value = value
  if (editsRole.value)
    role.value = roleAfterDepartment(props.roles, value, role.value)
}
const pickClient = (id: number | null) => mayLeave() && router.visit(`${ROUTES.SYSTEM_SETTINGS}/stage-fields${id ? `?client=${id}` : ''}`)
const back = () => mayLeave() && router.visit(ROUTES.SYSTEM_SETTINGS)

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
const rename = () => router.put(shared.value ? `/leads/${props.client!.id}/workflow/stages/${selected.value}` : `${ROUTES.SYSTEM_SETTINGS}/stage-fields/${selected.value}/name`, { name: name.value }, options)

function moveStage(from: number, by: number) {
  const keys = props.stages.map(s => s.key)

  keys.splice(from + by, 0, ...keys.splice(from, 1))
  router.post(props.client ? `/leads/${props.client.id}/workflow/stages/order` : `${ROUTES.SYSTEM_SETTINGS}/stage-fields-order`, { keys }, options)
}

function create() {
  const known = props.stages.map(s => s.key)

  router.post(props.client ? `/leads/${props.client.id}/workflow/stages` : `${ROUTES.SYSTEM_SETTINGS}/stage-fields`, { name: name.value, role: role.value, department: department.value, icon: 'tabler-flag', fields: toFields(fields.value), ...(chosen.value.length ? { client_ids: chosen.value } : {}) }, {
    ...options,
    onSuccess: () => {
      open(props.stages.find(s => !known.includes(s.key))?.key ?? props.stages[0]?.key ?? '')
    },
  })
}

function removeStage(stage: Stage) {
  const where = props.client ? `رحلة ${props.client.name}` : 'رحلة كل العملاء'
  if (!confirm(`حذف «${stage.label}» من ${where}؟`))
    return
  router.delete(props.client ? `/leads/${props.client.id}/workflow/stages/${stage.key}` : `${ROUTES.SYSTEM_SETTINGS}/stage-fields/${stage.key}`, {
    ...options,
    onSuccess: () => {
      // المحددة اتحذفت فقط: غيرها يحتفظ بتعديلاته
      if (!props.stages.some(s => s.key === selected.value))
        open(props.stages[0]?.key ?? '')
    },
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
    // الاسم له زر حفظ مستقل؛ ما كُتب ولم يُحفظ يبقى
    onSuccess: () => {
      const typed = name.value

      load()
      name.value = typed
    },
    onError: (e) => { error.value = Object.values(e)[0] as string },
    onFinish: () => { busy.value = false },
  })
}
</script>

<template>
  <Head title="حقول مراحل الرحلة" />
  <div dir="rtl">
    <AppPageHeader title="حقول مراحل الرحلة" icon="tabler-forms">
      <template #meta>
        <p>الحقول التي يملأها مسؤول المرحلة، وشروط إنهائها</p>
      </template>
      <template #actions>
        <VBtn prepend-icon="tabler-arrow-right" @click="back">
          الإعدادات
        </VBtn>
        <VBtn v-if="can.add" class="bg-white" prepend-icon="tabler-plus" :disabled="busy" @click="select('')">
          إضافة مرحلة
        </VBtn>
      </template>
      <template #after>
        <AppAutocomplete :model-value="client?.id ?? null" :items="clients" item-title="name" item-value="id" label="الرحلة" placeholder="كل العملاء (الافتراضية)" persistent-placeholder clearable @update:model-value="pickClient" />
      </template>
    </AppPageHeader>

    <div class="d-flex flex-column gap-4">
      <VAlert v-if="flashSuccess" type="success" variant="tonal" density="compact">
        {{ flashSuccess }}
      </VAlert>
      <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert">
        {{ error }}
      </VAlert>
      <VAlert :type="client ? 'info' : 'warning'" variant="tonal" density="compact">
        {{ client ? `هذه رحلة ${client.name}: تغيير الأسماء والترتيب والحذف والإضافة هنا يخصه وحده.` : 'التعديل هنا يسري على كل العملاء. لإضافة مرحلة لعميل واحد اختر العميل، ولأكثر من عميل اضغط «إضافة مرحلة» وحددهم.' }}
      </VAlert>

      <VRow>
        <VCol cols="12" md="4">
          <ol class="d-flex flex-column gap-2 pa-0" aria-label="مراحل الرحلة">
            <VCard v-for="(s, i) in stages" :key="s.key" tag="li" variant="outlined" :color="s.key === selected ? 'primary' : undefined" class="d-flex align-center gap-1 pe-1">
              <button type="button" class="flex-grow-1 text-start pa-3" :aria-current="s.key === selected ? 'true' : undefined" @click="select(s.key)">
                {{ i + 1 }}. {{ s.label }}
              </button>
              <template v-if="can.edit">
                <VBtn icon="tabler-arrow-up" variant="text" size="x-small" :aria-label="`تقديم ${s.label}`" :disabled="busy || i <= frozen" @click="moveStage(i, -1)" />
                <VBtn icon="tabler-arrow-down" variant="text" size="x-small" :aria-label="`تأخير ${s.label}`" :disabled="busy || i < frozen || i === stages.length - 1" @click="moveStage(i, 1)" />
              </template>
              <VBtn v-if="can.delete && s.key !== 'data'" icon="tabler-trash" variant="text" size="x-small" color="error" :aria-label="client ? `حذف ${s.label}` : `حذف ${s.label} من كل العملاء`" :disabled="busy" @click="removeStage(s)" />
            </VCard>
          </ol>
        </VCol>

        <VCol cols="12" md="8">
          <VCard v-if="selected || creating" :title="creating ? 'مرحلة جديدة' : stages[index]?.label">
            <VTabs v-model="tab">
              <VTab value="fields">
                البيانات والحقول
              </VTab>
              <VTab value="settings">
                الإعدادات
              </VTab>
            </VTabs>
            <VDivider />

            <VAlert v-if="shared" type="info" variant="tonal" density="compact" class="ma-4 mb-0">
              مرحلة مشتركة: حقولها وقسمها ودورها وشروطها تسري على كل العملاء، وتظهر هنا للقراءة فقط.
              <VBtn variant="outlined" size="small" class="d-flex mt-2" @click="editShared">
                تعديلها لكل العملاء
              </VBtn>
            </VAlert>

            <VCardText v-show="tab === 'fields'" class="d-flex flex-column gap-4">
              <StageFieldRows v-model="fields" :types="types" :states="states" :readonly="shared" />
            </VCardText>

            <VCardText v-show="tab === 'settings'" class="d-flex flex-column gap-4">
              <AppTextField v-if="creating" v-model="name" label="اسم المرحلة *" :maxlength="60" />
              <AppAutocomplete v-if="creating && !client" v-model="chosen" :items="clients" item-title="name" item-value="id" label="تضاف لعملاء محددين" placeholder="كل العملاء" persistent-placeholder multiple chips closable-chips clearable />
              <div v-else class="d-flex flex-wrap align-end gap-2">
                <AppTextField v-model="name" :label="client ? 'اسم المرحلة' : 'اسم المرحلة الافتراضي'" :maxlength="60" class="flex-grow-1" @keyup.enter="rename" />
                <VBtn variant="tonal" :loading="busy" :disabled="!name.trim()" @click="rename">
                  حفظ الاسم
                </VBtn>
              </div>
              <p v-if="!client && !creating" class="text-body-2 text-medium-emphasis">
                الاسم والترتيب هنا للعملاء الذين لم يُعدَّل لهم من صفحتهم.
              </p>

              <AppSelect
                :model-value="department"
                :items="[...departments, { value: null, title: 'بدون قسم (تصل لصاحب الدور مباشرة)' }]"
                label="القسم المسؤول"
                :readonly="shared"
                :hint="`لما الدور ييجي على المرحلة دي، تتسند لمدير القسم وهو يوزعها.${client ? '' : ' يسري على كل العملاء من أول انتقال جديد.'}`"
                persistent-hint
                @update:model-value="setDepartment"
              />
              <AppSelect v-if="editsRole" v-model="role" :items="rolesFor(roles, department, role)" label="الدور المسؤول *" :readonly="shared" />

              <template v-if="conditions.length">
                <h3 class="text-subtitle-1">
                  شروط الإنهاء الأساسية
                </h3>
                <div v-for="c in conditions" :key="c.key" class="d-flex flex-wrap align-center gap-3">
                  <VSwitch :model-value="c.on" :aria-label="`تفعيل شرط ${c.default}`" :readonly="shared" hide-details @update:model-value="toggle(c, !!$event)" />
                  <AppTextField v-model="c.label" :placeholder="c.default" :aria-label="`اسم شرط ${c.default}`" :maxlength="100" :readonly="shared" class="flex-grow-1" />
                </div>
              </template>
            </VCardText>

            <VCardActions v-if="!shared">
              <VSpacer />
              <VBtn variant="text" :disabled="busy || (!creating && !dirty)" @click="cancel">
                إلغاء
              </VBtn>
              <VBtn color="primary" variant="flat" :loading="busy" :disabled="(creating && !name.trim()) || (editsRole && !role)" @click="creating ? create() : save()">
                {{ creating ? (client ? `إضافة المرحلة إلى ${client.name}` : chosen.length ? `إضافة المرحلة إلى ${chosen.length} عميل` : 'إضافة المرحلة لكل العملاء') : 'حفظ' }}
              </VBtn>
            </VCardActions>
          </VCard>
          <p v-else class="text-body-2 text-medium-emphasis">
            لا توجد مراحل.
          </p>
        </VCol>
      </VRow>
    </div>
  </div>
</template>
