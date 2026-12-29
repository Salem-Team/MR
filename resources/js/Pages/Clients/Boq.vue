<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import axios from 'axios'

interface Item { group_no: number; group_name: string; code: string; sub_statement: string; notes: string; extra: Record<string, string>; description: string; unit: string; qty: number | string; unit_price: number | string }
interface Col { key: string; label: string; type: string; visible: boolean; order: number; system: boolean; default: string }
type Perms = Record<'add' | 'edit' | 'delete', boolean>
interface Group { name: string; items: Item[] }

const props = defineProps<{
  client: { id: number; name: string; phone?: string; address?: string; project_name?: string; work_type?: string; cost_type?: string }
  boq: any | null
  trades: string[]
  canEdit: boolean
  canGuide: boolean
  contractDocumentUrl?: string | null
  columns: Col[]
  guideColumns: Col[]
  columnPerms: { boq: Perms; boq_guide: Perms }
}>()

const b = props.boq ?? {}
const toGroups = (items: any[]): Group[] => {
  const map = new Map<number, Group>()
  for (const i of items ?? []) {
    if (!map.has(i.group_no)) map.set(i.group_no, { name: i.group_name ?? '', items: [] })
    map.get(i.group_no)!.items.push({ ...i, sub_statement: i.sub_statement ?? '', notes: i.notes ?? '', extra: { ...(i.extra ?? {}) } })
  }
  return [...map.entries()].sort((x, y) => x[0] - y[0]).map(([, g]) => g)
}
const groups = ref<Group[]>(toGroups(b.items))
const header = useForm({
  number: b.number ?? '',
  issued_at: (b.issued_at ?? '').slice(0, 10),
  status: b.status ?? 'draft',
  admin_pct: Number(b.admin_pct ?? 10),
  vat_pct: Number(b.vat_pct ?? 14),
  discount: Number(b.discount ?? 0),
  supervision_pct: Number(b.supervision_pct ?? 0),
  notes: b.notes ?? '',
  work_type: props.client.work_type ?? '',
  project_name: props.client.project_name ?? '',
})

const n = (v: unknown) => Number(v) || 0
const money = (v: number) => `${v.toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`
const groupTotal = (g: Group) => g.items.reduce((s, i) => s + n(i.qty) * n(i.unit_price), 0)
const subtotal = computed(() => groups.value.reduce((s, g) => s + groupTotal(g), 0))
const admin = computed(() => subtotal.value * n(header.admin_pct) / 100)
const vat = computed(() => (subtotal.value + admin.value) * n(header.vat_pct) / 100)
const total = computed(() => subtotal.value + admin.value + vat.value - n(header.discount))
const share = (g: Group) => (subtotal.value ? Math.round((groupTotal(g) / subtotal.value) * 100) : 0)

const addGroup = () => groups.value.push({ name: '', items: [] })
const addItem = (g: Group) => g.items.push({ group_no: 0, group_name: '', code: '', sub_statement: '', notes: '', extra: {}, description: '', unit: '', qty: 1, unit_price: 0 })
const removeGroup = (gi: number) => groups.value.splice(gi, 1)

function save() {
  header.transform((d) => ({
    ...d,
    items: groups.value.flatMap((g, gi) => g.items.map((i) => ({
      group_no: gi + 1, group_name: g.name, code: i.code, sub_statement: i.sub_statement, notes: i.notes, extra: i.extra, description: i.description, unit: i.unit, qty: n(i.qty), unit_price: n(i.unit_price),
    }))),
  })).put(route('clients.boq.update', props.client.id), { preserveScroll: true })
}

const colDefs = ref<Record<string, Col[]>>({ boq: props.columns, boq_guide: props.guideColumns })
const visCols = computed(() => colDefs.value.boq.filter((c) => c.visible))
const mgrScope = ref<'boq' | 'boq_guide' | null>(null)
const mgrCols = ref<Col[]>([])
const mgrError = ref('')
const mgrPerms = computed(() => (mgrScope.value ? props.columnPerms[mgrScope.value] : { add: false, edit: false, delete: false }))
const canManage = (s: 'boq' | 'boq_guide') => Object.values(props.columnPerms[s]).some(Boolean)
function openMgr(s: 'boq' | 'boq_guide') { mgrScope.value = s; mgrCols.value = colDefs.value[s].map((c) => ({ ...c })); mgrError.value = '' }
function mgrMove(i: number, d: number) { const j = i + d; if (j < 0 || j >= mgrCols.value.length) return; const l = mgrCols.value; [l[i], l[j]] = [l[j], l[i]] }
function mgrAdd() { mgrCols.value.push({ key: `c_${Math.random().toString(36).slice(2, 10)}`, label: '', type: 'text', visible: true, order: 99, system: false, default: '' }) }
async function mgrSave() {
  try {
    const { data } = await axios.put(route('clients.boq.columns', props.client.id), { scope: mgrScope.value, columns: mgrCols.value })
    colDefs.value[mgrScope.value!] = data.columns
    mgrScope.value = null
  } catch (e: any) { mgrError.value = e?.response?.data?.message ?? 'تعذر الحفظ' }
}

const sectionOptions = [
  { key: 'company', label: 'بيانات الشركة', hint: 'الشعار واسم الشركة', icon: 'tabler-building' },
  { key: 'project', label: 'بيانات المشروع', hint: 'اسم المشروع، العميل، الموقع', icon: 'tabler-folder' },
  { key: 'items', label: 'تفاصيل بنود الأعمال', hint: 'الكود، الوصف، الوحدة، الكمية، السعر', icon: 'tabler-list-details' },
  { key: 'group_totals', label: 'إجماليات المجموعات', hint: 'إجمالي كل مجموعة أعمال', icon: 'tabler-stack-2' },
  { key: 'taxes', label: 'الضرائب', hint: 'المصاريف الإدارية وضريبة القيمة المضافة', icon: 'tabler-percentage' },
  { key: 'discount', label: 'الخصومات', hint: 'إظهار قيمة الخصم إن وجد', icon: 'tabler-tag' },
]
const formatOptions = [
  { value: 'pdf', label: 'PDF', hint: 'ملف جاهز للطباعة', icon: 'tabler-file-type-pdf' },
  { value: 'excel', label: 'Excel', hint: 'ملف قابل للتعديل', icon: 'tabler-file-spreadsheet' },
]
const exportOpen = ref(false)
const guideOpen = ref(false)
const guideViewOpen = ref(false)
const guideViewUrl = computed(() => `${route('clients.boq.guide', props.client.id)}?format=view`)
const format = ref<'pdf' | 'excel'>('pdf')
const sections = ref(sectionOptions.map((s) => s.key))

function toggleSection(k: string) { sections.value = sections.value.includes(k) ? sections.value.filter((s) => s !== k) : [...sections.value, k] }
function download(url: string) { window.location.href = url }
function doExport() {
  const q = new URLSearchParams({ format: format.value })
  sections.value.forEach((s) => q.append('sections[]', s))
  download(`${route('clients.boq.export', props.client.id)}?${q}`)
  exportOpen.value = false
}
function doGuide() {
  download(`${route('clients.boq.guide', props.client.id)}?format=${format.value}`)
  guideOpen.value = false
}
</script>

<template>
  <Head :title="`مقايسة - ${client.name}`" />
  <div class="premium-page-container" dir="rtl">
    <AppPageHeader :title="`مقايسة أعمال وتشطيبات - ${client.name}`" variant="gradient">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit(`/leads/${client.id}?tab=journey`)">العميل</VBtn>
      </template>
      <template v-if="contractDocumentUrl" #actions>
        <VBtn color="primary" variant="flat" prepend-icon="tabler-file-text" @click="contractDocumentUrl.includes('/boq-contract/') ? router.post(contractDocumentUrl) : router.visit(contractDocumentUrl)">{{ client.cost_type === 'cost_plus' ? 'عقد Cost Plus' : 'عقد المقايسة' }}</VBtn>
      </template>
    </AppPageHeader>

    <VRow class="mt-2">
      <VCol cols="12" lg="8">
        <VCard class="pa-4 mb-4">
          <VRow dense>
            <VCol cols="12" sm="3"><VTextField v-model="header.number" label="رقم المقايسة" :readonly="!canEdit" :error-messages="header.errors.number" /></VCol>
            <VCol cols="12" sm="3"><VTextField v-model="header.issued_at" type="date" label="التاريخ" :readonly="!canEdit" :error-messages="header.errors.issued_at" /></VCol>
            <VCol cols="12" sm="3"><VSelect v-model="header.status" label="الحالة *" :items="[{ title: 'مبدئية', value: 'draft' }, { title: 'نهائية', value: 'issued' }]" :readonly="!canEdit" /></VCol>
            <VCol cols="12" sm="3"><VTextField v-model.number="header.supervision_pct" type="number" min="0" label="نسبة الإشراف %" :readonly="!canEdit" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="header.work_type" label="نوع العمل" :readonly="!canEdit" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="header.project_name" label="اسم المشروع" :readonly="!canEdit" /></VCol>
          </VRow>
        </VCard>

        <datalist id="boq-trades"><option v-for="t in trades" :key="t" :value="t" /></datalist>

        <VCard v-for="(g, gi) in groups" :key="gi" class="pa-4 mb-4">
          <div class="d-flex align-center ga-2 mb-3">
            <span class="text-h6 font-weight-bold text-primary">{{ gi + 1 }}.</span>
            <VTextField v-model="g.name" list="boq-trades" density="compact" hide-details label="اسم المجموعة *" :readonly="!canEdit" :error="!!Object.keys(header.errors).length && !g.name" />
            <VBtn v-if="canEdit" icon="tabler-trash" variant="text" color="error" size="small" aria-label="حذف المجموعة" @click="removeGroup(gi)" />
          </div>
          <div class="overflow-x-auto">
            <table class="w-100" style="min-width: 720px">
              <thead>
                <tr class="text-body-2 text-medium-emphasis">
                  <th v-for="c in visCols" :key="c.key" class="text-start pa-1">{{ c.label }} <span v-if="['description', 'unit', 'qty', 'rate'].includes(c.key)" class="required-star">*</span></th><th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(it, ii) in g.items" :key="ii">
                  <td v-for="c in visCols" :key="c.key" class="pa-1" :style="{ minWidth: c.key === 'description' ? '220px' : '90px' }">
                    <template v-if="c.key === 'seq'">{{ gi + 1 }}.{{ ii + 1 }}</template>
                    <template v-else-if="c.key === 'account'">{{ ii === 0 ? g.name : '' }}</template>
                    <span v-else-if="c.key === 'total'" class="font-weight-bold">{{ money(n(it.qty) * n(it.unit_price)) }}</span>
                    <VTextField v-else-if="c.key === 'qty'" v-model="it.qty" type="number" min="0" density="compact" hide-details :readonly="!canEdit" />
                    <VTextField v-else-if="c.key === 'rate'" v-model="it.unit_price" type="number" min="0" density="compact" hide-details :readonly="!canEdit" />
                    <VTextField v-else-if="['sub_statement', 'description', 'unit', 'notes'].includes(c.key)" v-model="(it as any)[c.key]" density="compact" hide-details :readonly="!canEdit" />
                    <VTextField v-else v-model="it.extra[c.key]" :type="c.type === 'number' || c.type === 'money' ? 'number' : c.type === 'date' ? 'date' : 'text'" density="compact" hide-details :readonly="!canEdit" />
                  </td>
                  <td class="pa-1" style="width: 40px"><VBtn v-if="canEdit" icon="tabler-x" variant="text" size="x-small" color="error" aria-label="حذف البند" @click="g.items.splice(ii, 1)" /></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="d-flex align-center justify-space-between mt-3">
            <VBtn v-if="canEdit" variant="tonal" size="small" prepend-icon="tabler-plus" @click="addItem(g)">إضافة بند</VBtn><span v-else />
            <span class="font-weight-bold">إجمالي المجموعة: {{ money(groupTotal(g)) }}</span>
          </div>
        </VCard>

        <VBtn v-if="canEdit" variant="outlined" color="primary" prepend-icon="tabler-plus" @click="addGroup">إضافة مجموعة</VBtn>
      </VCol>

      <VCol cols="12" lg="4" class="order-first order-lg-last">
        <div class="boq-summary">
        <VCard class="pa-4 mb-4">
          <div class="text-h6 font-weight-bold text-primary mb-4">ملخص المقايسة</div>
          <div class="sum-row"><span class="text-medium-emphasis">إجمالي البنود</span><b class="text-no-wrap">{{ money(subtotal) }}</b></div>
          <div class="sum-row">
            <span class="text-medium-emphasis">المصاريف الإدارية <span class="required-star">*</span></span><b class="text-no-wrap">{{ money(admin) }}</b>
            <VTextField v-model.number="header.admin_pct" class="sum-input" type="number" min="0" suffix="%" density="compact" hide-details aria-label="نسبة المصاريف الإدارية" :readonly="!canEdit" />
          </div>
          <div class="sum-row">
            <span class="text-medium-emphasis">ضريبة القيمة المضافة <span class="required-star">*</span></span><b class="text-no-wrap">{{ money(vat) }}</b>
            <VTextField v-model.number="header.vat_pct" class="sum-input" type="number" min="0" suffix="%" density="compact" hide-details aria-label="نسبة الضريبة" :readonly="!canEdit" />
          </div>
          <div class="sum-row">
            <span class="text-medium-emphasis">الخصم</span><b class="text-no-wrap text-error">- {{ money(n(header.discount)) }}</b>
            <VTextField v-model.number="header.discount" class="sum-input" type="number" min="0" suffix="ج.م" density="compact" hide-details aria-label="قيمة الخصم" :readonly="!canEdit" />
          </div>
          <div class="sum-total mt-4 pa-3 rounded-lg">
            <span class="font-weight-medium">الإجمالي النهائي</span>
            <span class="text-h5 font-weight-bold text-no-wrap">{{ money(total) }}</span>
          </div>
        </VCard>

        <VCard class="pa-4 mb-4">
          <div class="text-h6 font-weight-bold text-primary mb-3">تفصيل حسب الأعمال</div>
          <div v-if="!groups.length" class="text-body-2 text-medium-emphasis">لا توجد مجموعات بعد</div>
          <div v-for="(g, gi) in groups" :key="gi" class="mb-3">
            <div class="d-flex justify-space-between align-center ga-2 text-body-2">
              <span class="text-truncate">{{ gi + 1 }}. {{ g.name || '—' }}</span>
              <span class="text-no-wrap"><b>{{ money(groupTotal(g)) }}</b> <span class="text-medium-emphasis">· {{ share(g) }}%</span></span>
            </div>
            <VProgressLinear :model-value="Number(share(g)) || 0" color="primary" height="6" rounded class="mt-1" />
          </div>
        </VCard>

        <div class="d-flex flex-column ga-2">
          <VAlert v-if="Object.keys(header.errors).length" type="error" variant="tonal" density="compact">لم تُحفظ المقايسة: {{ Object.values(header.errors)[0] }}</VAlert>
          <VBtn v-if="canEdit" color="primary" :loading="header.processing" prepend-icon="tabler-device-floppy" @click="save">حفظ</VBtn>
          <VBtn variant="outlined" color="primary" prepend-icon="tabler-file-export" @click="exportOpen = true">تصدير المقايسة</VBtn>
          <VBtn v-if="canGuide" variant="text" color="warning" prepend-icon="tabler-eye" @click="guideViewOpen = true">عرض دليل الحسابات</VBtn>
          <VBtn v-if="canGuide" variant="text" color="warning" prepend-icon="tabler-lock" @click="guideOpen = true">دليل الحسابات</VBtn>
          <VBtn v-if="canManage('boq')" variant="text" prepend-icon="tabler-columns" @click="openMgr('boq')">أعمدة المقايسة</VBtn>
          <VBtn v-if="canGuide && canManage('boq_guide')" variant="text" color="warning" prepend-icon="tabler-columns" @click="openMgr('boq_guide')">أعمدة دليل الحسابات</VBtn>
        </div>
        </div>
      </VCol>
    </VRow>

    <VDialog :model-value="!!mgrScope" max-width="720" @update:model-value="mgrScope = null">
      <VCard>
        <VCardItem prepend-icon="tabler-columns">
          <VCardTitle class="font-weight-bold">{{ mgrScope === 'boq' ? 'أعمدة المقايسة' : 'أعمدة دليل الحسابات' }}</VCardTitle>
          <template #append><VBtn icon="tabler-x" variant="text" size="small" aria-label="إغلاق" @click="mgrScope = null" /></template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <VAlert v-if="mgrError" type="error" variant="tonal" density="compact" class="mb-3">{{ mgrError }}</VAlert>
          <div v-for="(c, i) in mgrCols" :key="c.key" class="d-flex align-center ga-2 mb-2">
            <VTextField v-model="c.label" density="compact" hide-details label="اسم العمود *" :readonly="c.system ? !mgrPerms.edit : !(mgrPerms.edit || (mgrPerms.add && !colDefs[mgrScope!].some((o) => o.key === c.key)))" />
            <VSelect v-if="!c.system && !colDefs[mgrScope!].some((o) => o.key === c.key)" v-model="c.type" density="compact" hide-details style="max-width: 130px" :items="[{ title: 'نص', value: 'text' }, { title: 'رقم', value: 'number' }, { title: 'مبلغ', value: 'money' }, { title: 'تاريخ', value: 'date' }]" />
            <VCheckbox v-model="c.visible" hide-details density="compact" label="إظهار" :disabled="!mgrPerms.edit" style="flex: none" />
            <VBtn icon="tabler-arrow-up" variant="text" size="x-small" :disabled="!mgrPerms.edit || i === 0" aria-label="أعلى" @click="mgrMove(i, -1)" />
            <VBtn icon="tabler-arrow-down" variant="text" size="x-small" :disabled="!mgrPerms.edit || i === mgrCols.length - 1" aria-label="أسفل" @click="mgrMove(i, 1)" />
            <VBtn v-if="!c.system && mgrPerms.delete" icon="tabler-trash" variant="text" size="x-small" color="error" aria-label="حذف العمود" @click="mgrCols.splice(i, 1)" />
          </div>
          <VBtn v-if="mgrPerms.add" variant="tonal" size="small" prepend-icon="tabler-plus" @click="mgrAdd">إضافة عمود</VBtn>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VBtn variant="outlined" @click="mgrScope = null">إلغاء</VBtn>
          <VBtn class="flex-grow-1" color="primary" variant="flat" @click="mgrSave">حفظ الأعمدة</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="exportOpen" max-width="520">
      <VCard>
        <VCardItem prepend-icon="tabler-download">
          <VCardTitle class="font-weight-bold">تصدير المقايسة</VCardTitle>
          <template #append><VBtn icon="tabler-x" variant="text" size="small" aria-label="إغلاق" @click="exportOpen = false" /></template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <div class="text-subtitle-2 font-weight-bold mb-2">صيغة التصدير</div>
          <VRadioGroup v-model="format" hide-details class="mb-4">
            <div class="d-flex ga-3">
              <VCard v-for="f in formatOptions" :key="f.value" :color="format === f.value ? 'primary' : undefined" :variant="format === f.value ? 'tonal' : 'outlined'" class="flex-1-1 pa-3 cursor-pointer" @click="format = f.value as 'pdf' | 'excel'">
                <div class="d-flex align-center ga-2"><VIcon :icon="f.icon" size="28" /><div><div class="font-weight-bold">{{ f.label }}</div><div class="text-caption text-medium-emphasis">{{ f.hint }}</div></div><VSpacer /><VRadio :value="f.value" hide-details /></div>
              </VCard>
            </div>
          </VRadioGroup>
          <div class="text-subtitle-2 font-weight-bold mb-2">محتوى الملف</div>
          <VList density="compact" lines="two" class="pa-0">
            <VListItem v-for="s in sectionOptions" :key="s.key" :prepend-icon="s.icon" :title="s.label" :subtitle="s.hint" rounded @click="toggleSection(s.key)">
              <template #append><VCheckbox :model-value="sections.includes(s.key)" hide-details density="compact" readonly /></template>
            </VListItem>
          </VList>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VBtn variant="outlined" @click="exportOpen = false">إلغاء</VBtn>
          <VBtn class="flex-grow-1" size="large" color="primary" variant="flat" append-icon="tabler-download" @click="doExport">تصدير الملف</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-if="canGuide" v-model="guideViewOpen" max-width="1200">
      <VCard>
        <VCardItem prepend-icon="tabler-lock">
          <VCardTitle class="font-weight-bold">دليل الحسابات</VCardTitle>
          <template #append><VBtn icon="tabler-x" variant="text" size="small" aria-label="إغلاق" @click="guideViewOpen = false" /></template>
        </VCardItem>
        <VDivider />
        <iframe v-if="guideViewOpen" :src="guideViewUrl" style="width:100%;height:75vh;border:0" />
      </VCard>
    </VDialog>

    <VDialog v-if="canGuide" v-model="guideOpen" max-width="480">
      <VCard>
        <VCardItem prepend-icon="tabler-download">
          <VCardTitle class="font-weight-bold">تصدير دليل الحسابات</VCardTitle>
          <template #append><VBtn icon="tabler-x" variant="text" size="small" aria-label="إغلاق" @click="guideOpen = false" /></template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <div class="text-subtitle-2 font-weight-bold mb-2">صيغة التصدير</div>
          <VRadioGroup v-model="format" hide-details>
            <div class="d-flex ga-3">
              <VCard v-for="f in formatOptions" :key="f.value" :color="format === f.value ? 'primary' : undefined" :variant="format === f.value ? 'tonal' : 'outlined'" class="flex-1-1 pa-3 cursor-pointer" @click="format = f.value as 'pdf' | 'excel'">
                <div class="d-flex align-center ga-2"><VIcon :icon="f.icon" size="28" /><div><div class="font-weight-bold">{{ f.label }}</div><div class="text-caption text-medium-emphasis">{{ f.hint }}</div></div><VSpacer /><VRadio :value="f.value" hide-details /></div>
              </VCard>
            </div>
          </VRadioGroup>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VBtn variant="outlined" @click="guideOpen = false">إلغاء</VBtn>
          <VBtn class="flex-grow-1" size="large" color="primary" variant="flat" append-icon="tabler-download" @click="doGuide">تصدير الملف</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
/* sticky beside the items on desktop; stacked above them on small screens */
@media (min-width: 1280px) {
  .boq-summary { position: sticky; top: 80px; max-height: calc(100vh - 100px); overflow-y: auto; }
}
.sum-row { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 4px 12px; padding: 8px 0; border-bottom: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity)); }
.sum-input { grid-column: 1 / -1; max-width: 160px; }
.sum-total { display: flex; justify-content: space-between; align-items: center; gap: 12px; background: rgb(var(--v-theme-primary)); color: rgb(var(--v-theme-on-primary)); }
.sum-total > span { color: inherit !important; }
/* tablet / small laptop: summary and breakdown side by side above the items */
@media (min-width: 700px) and (max-width: 1279px) {
  .boq-summary { display: grid; grid-template-columns: 1fr 1fr; column-gap: 16px; align-items: start; }
  .boq-summary > :last-child { grid-column: 1 / -1; flex-direction: row !important; flex-wrap: wrap; }
}
</style>
