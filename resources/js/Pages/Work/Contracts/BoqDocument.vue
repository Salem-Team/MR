<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDialog } from '@/composables/useDialog'

interface Section { heading: string; body: string }
interface Doc { title: string; basmala: string; sign_first: string; sign_second: string; fields: Record<string, string>; sections: Section[] }

const props = defineProps<{
  contract: { id: number; contract_number: string; client_id: number | null; client_name?: string | null }
  document: Doc
  auto: Record<string, string>
  values: Record<string, string>
  canEdit: boolean
  canSaveTemplate: boolean
}>()

const { showConfirm: confirm } = useDialog()
const base = `/work/contracts/${props.contract.id}/boq-document`
const form = useForm<Doc>(JSON.parse(JSON.stringify(props.document)))
const tab = ref('data')
const previewKey = ref(0)
const busy = ref(false)

interface Field { key: string; label: string; type?: string; md?: number; hint?: string }
const groups: { title: string; icon: string; fields: Field[] }[] = [
  {
    title: 'العقد والمبالغ',
    icon: 'tabler-cash',
    fields: [
      { key: 'date', label: 'تاريخ العقد', type: 'date' },
      { key: 'total', label: 'إجمالي المقايسة (جنيه)', type: 'number' },
      { key: 'amount_words', label: 'المبلغ كتابةً', md: 12, hint: 'اتركه فارغاً ليُكتب تلقائياً من الإجمالي' },
      { key: 'pct1', label: 'الدفعة المقدمة %', type: 'number' },
      { key: 'pct2', label: 'الدفعة الثانية %', type: 'number' },
      { key: 'stage_item', label: 'الدفعة الثانية عند بند رقم', md: 12 },
    ],
  },
  {
    title: 'العميل (الطرف الثاني)',
    icon: 'tabler-user',
    fields: [
      { key: 'client_name', label: 'الاسم' },
      { key: 'client_nationality', label: 'الجنسية' },
      { key: 'client_id_number', label: 'الرقم القومي / جواز السفر' },
      { key: 'client_phone', label: 'الهاتف' },
      { key: 'client_email', label: 'البريد الإلكتروني' },
      { key: 'client_address', label: 'العنوان' },
    ],
  },
  {
    title: 'الوحدة',
    icon: 'tabler-home',
    fields: [
      { key: 'unit_number', label: 'رقم الوحدة' },
      { key: 'floor', label: 'الدور' },
      { key: 'unit_address', label: 'عنوان العقار', md: 12 },
    ],
  },
  {
    title: 'المدة والغرامات والضمان',
    icon: 'tabler-clock',
    fields: [
      { key: 'duration', label: 'مدة التنفيذ' },
      { key: 'snag_days', label: 'مهلة تدارك الملاحظات (يوم)' },
      { key: 'company_penalty', label: 'غرامة تأخير الشركة / يوم' },
      { key: 'client_penalty', label: 'غرامة تأخير العميل / يوم' },
      { key: 'warranty_years', label: 'الضمان (سنوات)' },
      { key: 'notice_days', label: 'مهلة تصحيح الإخلال (يوم)' },
    ],
  },
  {
    title: 'الشركة (الطرف الأول)',
    icon: 'tabler-building',
    fields: [
      { key: 'company_name', label: 'اسم الشركة', md: 12 },
      { key: 'company_register', label: 'السجل التجاري' },
      { key: 'company_tax_card', label: 'البطاقة الضريبية' },
      { key: 'company_address', label: 'المقر', md: 12 },
      { key: 'company_rep_name', label: 'ممثل الشركة' },
      { key: 'company_rep_title', label: 'صفته' },
      { key: 'company_rep_national_id', label: 'رقمه القومي' },
      { key: 'company_rep_phone', label: 'هاتفه' },
      { key: 'company_rep_nationality', label: 'جنسيته' },
      { key: 'company_rep_religion', label: 'ديانته' },
    ],
  },
]

// المحرر يعرض القيم مكان {key}؛ السطر الذي لم يتغيّر يظل مربوطاً بالبيانات، والمعدّل يُحفظ كما كُتب
const shown = (text: string) => text.replace(/\{(\w+)\}/g, (m, k) => (k in props.values ? props.values[k] || '....................' : m))
function setBody(section: Section, text: string) {
  const old = section.body.split('\n')
  let next = 0
  section.body = text.split('\n').map((line) => {
    const i = old.findIndex((o, at) => at >= next && shown(o) === line)
    if (i < 0)
      return line
    next = i + 1

    return old[i]
  }).join('\n')
}

const money = (n: number) => n.toLocaleString('en-US', { maximumFractionDigits: 2 })
const payments = computed(() => {
  const total = Number(form.fields.total) || 0
  if (!total)
    return []
  const a1 = Math.round(total * (Number(form.fields.pct1) || 0)) / 100
  const a2 = Math.round(total * (Number(form.fields.pct2) || 0)) / 100

  return [['المقدمة', a1], ['الثانية', a2], ['الثالثة', Math.max(0, total - a1 - a2)]] as [string, number][]
})

function save(then?: () => void) {
  form.put(base, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      form.defaults()
      previewKey.value++
      then?.()
    },
  })
}
// الطباعة والحفظ في المستندات يعملان على المحفوظ، فنحفظ التعديلات أولاً
const whenSaved = (then: () => void) => (props.canEdit && form.isDirty ? save(then) : then())
const downloadPdf = () => whenSaved(() => { window.location.href = `${base}/pdf` })
function saveToClient() {
  return whenSaved(() => router.post(`${base}/client-document`, {}, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { busy.value = true },
    onFinish: () => { busy.value = false },
  }))
}

async function pull() {
  if (!await confirm({ title: 'سحب البيانات', message: 'سيتم استبدال بيانات العميل والإجمالي والتاريخ بأحدث ما في ملف العميل والمقايسة.' }))
    return
  router.reload({
    only: ['auto'],
    onSuccess: () => {
      for (const [key, value] of Object.entries(props.auto)) {
        if (value !== '')
          form.fields[key] = value
      }

      form.fields.amount_words = ''
    },
  })
}

async function saveTemplate() {
  if (!await confirm({ title: 'حفظ كقالب افتراضي', message: 'ستستخدم العقود الجديدة هذه العناوين والبنود وبيانات الشركة.' }))
    return
  form.put(`${base}/template`, { preserveScroll: true, preserveState: true })
}

function move(i: number, step: number) {
  const [section] = form.sections.splice(i, 1)
  form.sections.splice(i + step, 0, section)
}
async function removeSection(i: number) {
  if (await confirm({ title: 'حذف البند', message: `حذف «${form.sections[i].heading || 'المقدمة'}» من العقد؟` }))
    form.sections.splice(i, 1)
}
</script>

<template>
  <Head :title="`عقد المقايسة - ${contract.contract_number}`" />
  <div dir="rtl">
    <AppPageHeader title="عقد المقايسة" icon="tabler-file-text">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit(`/work/contracts/${contract.id}`)">
          العقد
        </VBtn>
      </template>
      <template #meta>
        <p>{{ contract.client_name }} · #{{ contract.contract_number }}</p>
      </template>
      <template #actions>
        <VBtn v-if="canEdit" color="primary" variant="flat" prepend-icon="tabler-device-floppy" :loading="form.processing" @click="save()">
          حفظ
        </VBtn>
        <VBtn prepend-icon="tabler-download" @click="downloadPdf">
          تحميل PDF
        </VBtn>
        <VBtn v-if="canEdit && contract.client_id" prepend-icon="tabler-folder-plus" :loading="busy" @click="saveToClient">
          حفظ في مستندات العميل
        </VBtn>
        <VBtn v-if="canEdit" prepend-icon="tabler-refresh" @click="pull">
          سحب البيانات
        </VBtn>
        <VBtn v-if="canSaveTemplate" prepend-icon="tabler-template" @click="saveTemplate">
          حفظ كقالب افتراضي
        </VBtn>
      </template>
    </AppPageHeader>

    <VAlert v-if="Object.keys(form.errors).length" type="error" variant="tonal" class="mb-4">
      {{ Object.values(form.errors)[0] }}
    </VAlert>

    <VRow>
      <VCol cols="12" lg="5">
        <VTabs v-model="tab" color="primary" class="mb-3" grow>
          <VTab value="data" prepend-icon="tabler-forms">
            البيانات
          </VTab>
          <VTab value="text" prepend-icon="tabler-list-details">
            العناوين والبنود
          </VTab>
        </VTabs>

        <VWindow v-model="tab">
          <VWindowItem value="data">
            <VCard v-for="group in groups" :key="group.title" class="pa-4 mb-3">
              <div class="d-flex align-center gap-2 font-weight-bold mb-3">
                <VIcon :icon="group.icon" size="20" />{{ group.title }}
              </div>
              <VRow dense>
                <VCol v-for="f in group.fields" :key="f.key" cols="12" :sm="f.md ?? 6">
                  <VTextField v-model="form.fields[f.key]" :label="f.label" :type="f.type ?? 'text'" :hint="f.hint" :persistent-hint="!!f.hint" :readonly="!canEdit" density="compact" hide-details="auto" />
                </VCol>
              </VRow>
              <div v-if="group.fields.some(f => f.key === 'total') && payments.length" class="d-flex flex-wrap gap-2 mt-3">
                <VChip v-for="[label, amount] in payments" :key="label" color="primary" variant="tonal">
                  {{ label }}: {{ money(amount) }}
                </VChip>
              </div>
            </VCard>
          </VWindowItem>

          <VWindowItem value="text">
            <VCard class="pa-4 mb-3">
              <VRow dense>
                <VCol cols="12">
                  <VTextField v-model="form.title" label="عنوان العقد" :readonly="!canEdit" density="compact" hide-details />
                </VCol>
                <VCol cols="12">
                  <VTextField v-model="form.basmala" label="السطر الافتتاحي" :readonly="!canEdit" density="compact" hide-details />
                </VCol>
                <VCol cols="6">
                  <VTextField v-model="form.sign_first" label="توقيع أول" :readonly="!canEdit" density="compact" hide-details />
                </VCol>
                <VCol cols="6">
                  <VTextField v-model="form.sign_second" label="توقيع ثانٍ" :readonly="!canEdit" density="compact" hide-details />
                </VCol>
              </VRow>
              <p class="text-caption text-medium-emphasis mt-3 mb-0">
                البيانات تظهر في النص من تبويب البيانات، والسطر الذي تعدّله يُحفظ كما تكتبه. التنسيق تلقائي: سطر يبدأ بـ «- » بند مرقّم، و«اسم : قيمة» صف في جدول، وسطر قصير ينتهي بـ «:» عنوان فرعي.
              </p>
            </VCard>
            <VExpansionPanels variant="accordion">
              <VExpansionPanel v-for="(section, i) in form.sections" :key="i">
                <VExpansionPanelTitle>{{ section.heading || 'المقدمة والأطراف' }}</VExpansionPanelTitle>
                <VExpansionPanelText>
                  <VTextField v-model="section.heading" label="العنوان" :readonly="!canEdit" density="compact" class="mb-3" hide-details />
                  <VTextarea :model-value="shown(section.body)" @update:model-value="setBody(section, $event)" label="النص" :readonly="!canEdit" auto-grow rows="4" hide-details />
                  <div v-if="canEdit" class="d-flex justify-end gap-1 mt-2">
                    <VBtn icon="tabler-arrow-up" variant="text" size="small" :disabled="i === 0" aria-label="نقل لأعلى" @click="move(i, -1)" />
                    <VBtn icon="tabler-arrow-down" variant="text" size="small" :disabled="i === form.sections.length - 1" aria-label="نقل لأسفل" @click="move(i, 1)" />
                    <VBtn icon="tabler-trash" variant="text" size="small" color="error" aria-label="حذف البند" @click="removeSection(i)" />
                  </div>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
            <VBtn v-if="canEdit" variant="outlined" color="primary" prepend-icon="tabler-plus" block class="mt-3" @click="form.sections.push({ heading: 'بند جديد', body: '' })">
              إضافة بند
            </VBtn>
          </VWindowItem>
        </VWindow>
      </VCol>

      <VCol cols="12" lg="7">
        <VCard class="preview">
          <div class="d-flex align-center justify-space-between px-4 py-2">
            <span class="font-weight-bold">معاينة المستند</span>
            <VChip v-if="form.isDirty" color="warning" size="small" variant="tonal">
              احفظ لتحديث المعاينة
            </VChip>
          </div>
          <iframe :key="previewKey" :src="`${base}/preview`" title="معاينة عقد المقايسة" />
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.preview { position: sticky; top: 80px; }
.preview iframe { display: block; inline-size: 100%; block-size: 75vh; border: 0; background: #fff; }
</style>
