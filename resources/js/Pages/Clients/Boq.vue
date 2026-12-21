<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'

interface Item { group_no: number; group_name: string; code: string; description: string; unit: string; qty: number | string; unit_price: number | string }
interface Group { name: string; items: Item[] }

const props = defineProps<{
  client: { id: number; name: string; phone?: string; address?: string; project_name?: string; cost_type?: string }
  boq: any | null
  trades: string[]
  canEdit: boolean
}>()

const b = props.boq ?? {}
const toGroups = (items: any[]): Group[] => {
  const map = new Map<number, Group>()
  for (const i of items ?? []) {
    if (!map.has(i.group_no)) map.set(i.group_no, { name: i.group_name ?? '', items: [] })
    map.get(i.group_no)!.items.push({ ...i })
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
const addItem = (g: Group) => g.items.push({ group_no: 0, group_name: '', code: '', description: '', unit: '', qty: 1, unit_price: 0 })
const removeGroup = (gi: number) => groups.value.splice(gi, 1)

function save() {
  header.transform((d) => ({
    ...d,
    items: groups.value.flatMap((g, gi) => g.items.map((i) => ({
      group_no: gi + 1, group_name: g.name, code: i.code, description: i.description, unit: i.unit, qty: n(i.qty), unit_price: n(i.unit_price),
    }))),
  })).put(route('clients.boq.update', props.client.id), { preserveScroll: true })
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

    </AppPageHeader>

    <VRow class="mt-2">
      <VCol cols="12" md="8">
        <VCard class="pa-4 mb-4">
          <VRow dense>
            <VCol cols="12" sm="3"><VTextField v-model="header.number" label="رقم المقايسة" :readonly="!canEdit" :error-messages="header.errors.number" /></VCol>
            <VCol cols="12" sm="3"><VTextField v-model="header.issued_at" type="date" label="التاريخ" :readonly="!canEdit" :error-messages="header.errors.issued_at" /></VCol>
            <VCol cols="12" sm="3"><VSelect v-model="header.status" label="الحالة" :items="[{ title: 'مبدئية', value: 'draft' }, { title: 'نهائية', value: 'issued' }]" :readonly="!canEdit" /></VCol>
            <VCol cols="12" sm="3"><VTextField v-model.number="header.supervision_pct" type="number" min="0" label="نسبة الإشراف %" :readonly="!canEdit" /></VCol>
          </VRow>
        </VCard>

        <datalist id="boq-trades"><option v-for="t in trades" :key="t" :value="t" /></datalist>

        <VCard v-for="(g, gi) in groups" :key="gi" class="pa-4 mb-4">
          <div class="d-flex align-center ga-2 mb-3">
            <span class="text-h6 font-weight-bold text-primary">{{ gi + 1 }}.</span>
            <VTextField v-model="g.name" list="boq-trades" density="compact" hide-details label="اسم المجموعة" :readonly="!canEdit" />
            <VBtn v-if="canEdit" icon="tabler-trash" variant="text" color="error" size="small" aria-label="حذف المجموعة" @click="removeGroup(gi)" />
          </div>
          <div class="overflow-x-auto">
            <table class="w-100" style="min-width: 720px">
              <thead>
                <tr class="text-body-2 text-medium-emphasis">
                  <th class="text-start pa-1">كود البند</th><th class="text-start pa-1">وصف الأعمال</th><th class="text-start pa-1">الوحدة</th>
                  <th class="text-start pa-1">الكمية</th><th class="text-start pa-1">سعر الوحدة</th><th class="text-start pa-1">الإجمالي</th><th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(it, ii) in g.items" :key="ii">
                  <td class="pa-1" style="width: 90px"><VTextField v-model="it.code" density="compact" hide-details :readonly="!canEdit" /></td>
                  <td class="pa-1"><VTextField v-model="it.description" density="compact" hide-details :readonly="!canEdit" /></td>
                  <td class="pa-1" style="width: 90px"><VTextField v-model="it.unit" density="compact" hide-details :readonly="!canEdit" /></td>
                  <td class="pa-1" style="width: 100px"><VTextField v-model="it.qty" type="number" min="0" density="compact" hide-details :readonly="!canEdit" /></td>
                  <td class="pa-1" style="width: 120px"><VTextField v-model="it.unit_price" type="number" min="0" density="compact" hide-details :readonly="!canEdit" /></td>
                  <td class="pa-1 font-weight-bold" style="width: 130px">{{ money(n(it.qty) * n(it.unit_price)) }}</td>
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

      <VCol cols="12" md="4" class="order-first order-md-last">
        <div class="boq-summary">
        <VCard class="pa-4 mb-4">
          <div class="text-h6 font-weight-bold text-primary mb-3">ملخص المقايسة</div>
          <div class="d-flex justify-space-between mb-2"><span>إجمالي البنود</span><b>{{ money(subtotal) }}</b></div>
          <div class="d-flex align-center justify-space-between mb-2 ga-2">
            <span>المصاريف الإدارية</span>
            <VTextField v-model.number="header.admin_pct" type="number" min="0" suffix="%" density="compact" hide-details style="max-width: 90px" :readonly="!canEdit" />
            <b>{{ money(admin) }}</b>
          </div>
          <div class="d-flex align-center justify-space-between mb-2 ga-2">
            <span>ضريبة القيمة المضافة</span>
            <VTextField v-model.number="header.vat_pct" type="number" min="0" suffix="%" density="compact" hide-details style="max-width: 90px" :readonly="!canEdit" />
            <b>{{ money(vat) }}</b>
          </div>
          <div class="d-flex align-center justify-space-between mb-2 ga-2">
            <span>الخصم</span>
            <VTextField v-model.number="header.discount" type="number" min="0" density="compact" hide-details style="max-width: 130px" :readonly="!canEdit" />
          </div>
          <VDivider class="my-3" />
          <div class="d-flex justify-space-between text-h6 font-weight-bold text-primary"><span>الإجمالي النهائي</span><span>{{ money(total) }}</span></div>
        </VCard>

        <VCard class="pa-4 mb-4">
          <div class="text-h6 font-weight-bold text-primary mb-3">تفصيل حسب الأعمال</div>
          <div v-for="(g, gi) in groups" :key="gi" class="d-flex justify-space-between mb-1 text-body-2">
            <span>{{ gi + 1 }}. {{ g.name || '—' }}</span><span>{{ money(groupTotal(g)) }} ({{ share(g) }}%)</span>
          </div>
        </VCard>

        <div class="d-flex flex-column ga-2">
          <VBtn v-if="canEdit" color="primary" :loading="header.processing" prepend-icon="tabler-device-floppy" @click="save">حفظ</VBtn>
          <VBtn variant="outlined" color="primary" prepend-icon="tabler-file-export" @click="exportOpen = true">تصدير المقايسة</VBtn>
          <VBtn variant="text" color="warning" prepend-icon="tabler-lock" @click="guideOpen = true">دليل الحسابات (داخلي)</VBtn>
        </div>
        </div>
      </VCol>
    </VRow>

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

    <VDialog v-model="guideOpen" max-width="480">
      <VCard>
        <VCardItem prepend-icon="tabler-download">
          <VCardTitle class="font-weight-bold">تصدير دليل الحسابات</VCardTitle>
          <template #append><VBtn icon="tabler-x" variant="text" size="small" aria-label="إغلاق" @click="guideOpen = false" /></template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <VAlert type="warning" variant="tonal" density="compact" class="mb-4">للاستخدام الداخلي فقط، لا يُرسل للعميل.</VAlert>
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
@media (min-width: 960px) {
  .boq-summary { position: sticky; top: 80px; max-height: calc(100vh - 100px); overflow-y: auto; }
}
</style>
