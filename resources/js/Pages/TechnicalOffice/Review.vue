<script setup lang="ts">
import MaterialPicker, { type StockOption, type WarehouseOption, findStock } from '@/components/MaterialPicker.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import DsFieldList from '@/components/ds/DsFieldList.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { usePermission } from '@/composables/usePermission'
import { telHref } from '@/utils/phoneLinks'

type Material = { id: number; name: string; spec: string | null; quantity: number; unit: string; availability: string; available_qty: number; missing: number; supply_order_id: number | null; note: string | null; warehouse_id?: number | null; warehouse?: string | null }

const { hasAnyPermission } = usePermission()
const can = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])

const props = defineProps<{
  client: { id: number; name: string; phone: string | null; unit_type: string | null; unit_location: string | null; unit_finishing: string | null; unit_area: string | null }
  engineer: string | null
  visitFiles: Array<{ id: number; name: string; file_type: string | null; url: string }>
  documents: Array<{ id: number; name: string; file_type: string | null; url: string }>
  activities: Array<{ id: number; description: string; created_at: string }>
  materials: Material[]
  stockItems: StockOption[]
  warehouses: WarehouseOption[]
  summary: { total: number; available: number; partial: number; unavailable: number }
  supplyOrders: Array<{ id: number; number: string; status: string; materials_count: number; requested_at: string | null }>
  canComplete: boolean
  stages: Array<{ key: string; label: string; status: 'done' | 'current' | 'upcoming' }>
}>()

const base = `/technical-office/${props.client.id}`
const tab = ref('stock')
const search = ref('')
const shown = computed(() => props.materials.filter(m => !search.value || `${m.name} ${m.spec ?? ''}`.includes(search.value)))

const AVAIL: Record<string, { label: string; color: string }> = {
  available: { label: 'متوفر', color: 'success' },
  partial: { label: 'متوفر جزئياً', color: 'warning' },
  unavailable: { label: 'غير متوفر', color: 'error' },
}
const ORDER: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
  cancelled: { label: 'ملغي', color: 'secondary' },
}

const dialog = ref(false)
const editId = ref<number | null>(null)
const errors = ref<Record<string, string>>({})
const blank = () => ({ warehouse_id: null as number | null, name: '', spec: '', quantity: 1, unit: '', availability: 'unavailable', available_qty: 0, note: '' })
const form = ref<Record<string, any>>(blank())

// الخامة المختارة من المخزن تحدد الوحدة والمتاح؛ الخادم يعيد الحساب عند الحفظ
// صنف بلا وحدة لا يطابقه الخادم فيبقى التوفر يدوياً
const stock = computed(() => form.value.unit ? findStock(props.stockItems, form.value.name, form.value.unit, form.value.warehouse_id) : null)
const pickStock = (o: StockOption | null) => {
  form.value.name = o?.name ?? ''
  form.value.unit = o?.unit ?? ''
  form.value.spec = o?.spec ?? ''
}
watchEffect(() => {
  if (!stock.value)
    return
  const saved = props.materials.find(m => m.id === editId.value)
  const own = saved && saved.name === stock.value.name && (saved as any).warehouse_id === form.value.warehouse_id ? Number((saved as any).reserved_qty || 0) : 0
  const qty = Number(form.value.quantity || 0)
  const free = Math.min(qty, stock.value.free + own)
  form.value.available_qty = free
  form.value.availability = free <= 0 ? 'unavailable' : free >= qty ? 'available' : 'partial'
})

const availQty = computed(() => form.value.availability === 'available' ? form.value.quantity : form.value.availability === 'unavailable' ? 0 : form.value.available_qty)
const missingQty = computed(() => Math.max(0, Number(form.value.quantity || 0) - Number(availQty.value || 0)))

const openDialog = (m?: Material) => {
  editId.value = m?.id ?? null
  form.value = m ? { ...m } : blank()
  errors.value = {}
  dialog.value = true
}
const save = () => {
  const opts = { preserveScroll: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { dialog.value = false } }
  if (editId.value)
    router.patch(`${base}/materials/${editId.value}`, form.value, opts)
  else
    router.post(`${base}/materials`, form.value, opts)
}

const orderErrors = ref('')
const requestOrder = () => router.post(`${base}/supply-order`, {}, { preserveScroll: true, onError: (e) => { orderErrors.value = Object.values(e)[0] as string } })
const complete = () => router.post(`${base}/complete`) // يعيد التوجيه للقائمة؛ back() كان يعيد لصفحة لم تعد متاحة (403) بعد إغلاق المرحلة
const hasShortageWithoutOrder = computed(() => props.materials.some(m => m.availability !== 'available' && !m.supply_order_id))
const stageColor = (s: string) => (s === 'done' ? 'success' : s === 'current' ? 'primary' : 'secondary')
const stageLabel = (s: string) => (s === 'done' ? 'مكتملة' : s === 'current' ? 'جاري العمل' : 'قادم')
const stageIcon = (s: string) => (s === 'done' ? 'tabler-circle-check' : s === 'current' ? 'tabler-progress' : 'tabler-circle-dashed')

const clientFields = computed(() => [
  { key: 'phone', label: 'الهاتف', value: props.client.phone, ltr: true },
  { key: 'location', label: 'الموقع', value: props.client.unit_location },
  { key: 'area', label: 'المساحة', value: props.client.unit_area },
  { key: 'type', label: 'نوع الوحدة', value: props.client.unit_type },
  { key: 'finishing', label: 'حالة الوحدة', value: props.client.unit_finishing },
])
const figures = computed(() => [
  { label: 'إجمالي الخامات', value: props.summary.total, color: '' },
  { label: 'متوفر', value: props.summary.available, color: 'text-success' },
  { label: 'متوفر جزئياً', value: props.summary.partial, color: 'text-warning' },
  { label: 'غير متوفر', value: props.summary.unavailable, color: 'text-error' },
])
</script>

<template>
  <Head :title="`الدراسة الفنية - ${client.name}`" />

  <div class="premium-page-container" dir="rtl">
    <AppPageHeader variant="ink" :title="client.name" subtitle="الدراسة الفنية">
      <template #actions>
        <VBtn variant="text" color="secondary" prepend-icon="tabler-arrow-right" @click="router.visit('/technical-office')">رجوع</VBtn>
        <VBtn v-if="can('add')" color="primary" variant="tonal" prepend-icon="tabler-truck-delivery" :disabled="!hasShortageWithoutOrder" @click="requestOrder">طلب أمر توريد</VBtn>
        <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog()">إضافة خامة</VBtn>
      </template>
      <template v-if="can('export') || can('import')" #after>
        <div class="d-flex flex-wrap align-center justify-end gap-2">
          <VBtn v-if="can('export')" variant="tonal" color="secondary" prepend-icon="tabler-file-export" :href="`${base}/export`">تصدير Excel</VBtn>
          <TechnicalOfficeImportButton v-if="can('import')" :url="`${base}/import`" :template-url="`${base}/template`" />
        </div>
      </template>
    </AppPageHeader>
    <VAlert v-if="orderErrors" type="error" variant="tonal" class="mb-4" closable @click:close="orderErrors = ''">{{ orderErrors }}</VAlert>

    <VCard class="mb-4 pa-4">
      <ol class="d-flex flex-wrap gap-4 pa-0 ma-0" style="list-style: none" aria-label="مراحل سير العمل">
        <li v-for="s in stages" :key="s.key" class="d-flex align-center gap-2 flex-grow-1" :aria-current="s.status === 'current' ? 'step' : undefined">
          <VIcon :icon="stageIcon(s.status)" :color="stageColor(s.status)" size="28" />
          <div>
            <div class="font-weight-medium">{{ s.label }}</div>
            <div class="text-caption text-medium-emphasis">{{ stageLabel(s.status) }}</div>
          </div>
        </li>
      </ol>
    </VCard>

    <VRow>
      <VCol cols="12" md="3">
        <VCard title="بيانات العميل">
          <VCardText>
            <DsFieldList :items="clientFields">
              <template v-if="telHref(client.phone)" #phone>
                <a :href="telHref(client.phone)!" class="d-inline-block py-3 py-md-0 text-primary text-decoration-none"><bdi dir="ltr">{{ client.phone }}</bdi></a>
              </template>
            </DsFieldList>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="9">
        <VTabs v-model="tab" class="mb-4">
          <VTab value="stock">مطابقة المخزون</VTab>
          <VTab value="visit">تفاصيل المعاينة</VTab>
          <VTab value="files">المرفقات</VTab>
          <VTab value="log">سجل العميل</VTab>
        </VTabs>

        <template v-if="tab === 'stock'">
          <VRow dense class="mb-2">
            <VCol v-for="f in figures" :key="f.label" cols="6" sm="3">
              <VCard class="pa-3">
                <div class="text-caption text-medium-emphasis">{{ f.label }}</div>
                <div class="text-h5 font-weight-bold" :class="f.color">{{ f.value }}</div>
              </VCard>
            </VCol>
          </VRow>

          <VCard class="mb-4">
            <VCardTitle>حصر الخامات المطلوبة (BOQ)</VCardTitle>
            <VCardText v-if="materials.length" class="pb-2">
              <VTextField v-model="search" placeholder="بحث داخل الدراسة" aria-label="بحث داخل الدراسة" prepend-inner-icon="tabler-search" density="compact" hide-details clearable @click:clear="search = ''" />
            </VCardText>
            <VTable v-if="shown.length" v-mobile-cards>
              <thead>
                <tr><th>#</th><th>الخامة</th><th>الوحدة</th><th>الكمية المطلوبة</th><th>الكمية المتاحة</th><th>الناقص</th><th>حالة التوفر</th><th /></tr>
              </thead>
              <tbody>
                <tr v-for="(m, i) in shown" :key="m.id">
                  <td>{{ i + 1 }}</td>
                  <td>{{ m.name }}<div v-if="m.spec" class="text-caption text-medium-emphasis">{{ m.spec }}</div><div v-if="m.warehouse" class="text-caption text-medium-emphasis">{{ m.warehouse }}</div></td>
                  <td>{{ m.unit }}</td><td>{{ m.quantity }}</td><td>{{ m.available_qty }}</td>
                  <td><VChip :color="m.missing ? 'error' : 'success'" size="small" variant="tonal">{{ m.missing }}</VChip></td>
                  <td><VChip :color="AVAIL[m.availability]?.color" size="small">{{ AVAIL[m.availability]?.label }}</VChip></td>
                  <td><VBtn icon="tabler-edit" size="small" variant="text" aria-label="تعديل" @click="openDialog(m)" /></td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else-if="materials.length" compact title="لا توجد نتائج مطابقة للبحث" icon="tabler-search-off">
              <VBtn variant="tonal" @click="search = ''">مسح البحث</VBtn>
            </DsEmptyState>
            <DsEmptyState v-else compact title="لا توجد خامات بعد" icon="tabler-package-off">
              <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog()">إضافة خامة</VBtn>
            </DsEmptyState>
          </VCard>

          <VRow>
            <VCol cols="12">
              <VCard>
                <VCardTitle>أوامر التوريد للعميل</VCardTitle>
                <VTable v-mobile-cards v-if="supplyOrders.length">
                  <thead><tr><th>رقم الأمر</th><th>عدد الخامات</th><th>تاريخ الطلب</th><th>الحالة</th></tr></thead>
                  <tbody>
                    <tr v-for="o in supplyOrders" :key="o.id">
                      <td>{{ o.number }}</td><td>{{ o.materials_count }}</td><td>{{ o.requested_at }}</td>
                      <td><VChip :color="ORDER[o.status]?.color" size="small">{{ ORDER[o.status]?.label }}</VChip></td>
                    </tr>
                  </tbody>
                </VTable>
                <VCardText v-else class="text-medium-emphasis">لا توجد أوامر توريد</VCardText>
              </VCard>
            </VCol>
          </VRow>
        </template>

        <VCard v-else-if="tab === 'visit'">
          <VCardText>
            <div class="mb-3">مهندس المعاينة: <strong>{{ engineer || '—' }}</strong></div>
            <VList v-if="visitFiles.length">
              <VListItem v-for="f in visitFiles" :key="f.id" :title="f.name" :subtitle="f.file_type" :href="f.url" target="_blank" prepend-icon="tabler-file" />
            </VList>
            <div v-else class="text-medium-emphasis">لا توجد ملفات معاينة</div>
          </VCardText>
        </VCard>

        <VCard v-else-if="tab === 'files'">
          <VList v-if="documents.length">
            <VListItem v-for="f in documents" :key="f.id" :title="f.name" :subtitle="f.file_type" :href="f.url" target="_blank" prepend-icon="tabler-paperclip" />
          </VList>
          <VCardText v-else class="text-medium-emphasis">لا توجد مرفقات</VCardText>
        </VCard>

        <VCard v-else>
          <VList v-if="activities.length">
            <VListItem v-for="a in activities" :key="a.id" :title="a.description" :subtitle="a.created_at" />
          </VList>
          <VCardText v-else class="text-medium-emphasis">لا يوجد سجل</VCardText>
        </VCard>

        <VCard class="mt-4 pa-4 d-flex flex-wrap align-center justify-space-between gap-3">
          <VBtn variant="outlined" prepend-icon="tabler-device-floppy" @click="router.visit('/technical-office')">حفظ كمسودة</VBtn>
          <div class="d-flex flex-wrap align-center justify-end gap-3">
            <div v-if="!canComplete" id="approve-blocked-reason" class="d-flex align-center gap-2 text-body-2 text-error">
              <VIcon icon="tabler-alert-circle" size="20" />
              {{ materials.length ? 'لا يمكن الاعتماد: يوجد خامات ناقصة بدون أمر توريد' : 'لا يمكن الاعتماد: أضف خامة واحدة على الأقل' }}
            </div>
            <VBtn v-if="can('complete')" color="primary" prepend-icon="tabler-check" :disabled="!canComplete" :aria-describedby="canComplete ? undefined : 'approve-blocked-reason'" @click="complete">اعتماد الدراسة الفنية</VBtn>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="dialog" max-width="520">
      <VCard :title="editId ? 'تعديل خامة' : 'إضافة خامة'">
        <VCardText class="d-flex flex-column gap-3">
          <MaterialPicker v-model:warehouse-id="form.warehouse_id" :options="stockItems" :warehouses="warehouses" :warehouse-error="errors.warehouse_id" :name="form.name" :unit="form.unit" :error="errors.name" @select="pickStock" />
          <VTextField v-model="form.spec" label="المواصفات (اختياري)" placeholder="اللون، المقاس، الماركة" :error-messages="errors.spec" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.unit" label="الوحدة" :readonly="!!stock?.unit" :error-messages="errors.unit" />
            <VTextField v-model="form.quantity" type="number" label="الكمية المطلوبة" :error-messages="errors.quantity" />
          </div>
          <VSelect v-model="form.availability" :readonly="!!stock" label="حالة التوفر" :items="Object.entries(AVAIL).map(([value, v]) => ({ value, title: v.label }))" :error-messages="errors.availability" />
          <div class="d-flex gap-3">
            <VTextField type="number" label="الكمية المتاحة" :disabled="!!stock || form.availability !== 'partial'" :model-value="availQty" :error-messages="errors.available_qty" @update:model-value="form.available_qty = $event" />
            <VTextField label="الناقص" :model-value="missingQty" readonly />
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="dialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" @click="save">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
