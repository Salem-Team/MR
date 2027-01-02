<script setup lang="ts">
import ReceiveOrderDialog from '@/components/inventory/ReceiveOrderDialog.vue'
import MaterialPicker, { type StockOption, type WarehouseOption, findStock } from '@/components/MaterialPicker.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { useBusy } from '@/composables/useBusy'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'

const { hasPermission, hasAnyPermission } = usePermission()
const can = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])

const props = defineProps<{
  suppliers: Array<{ id: number; name: string }>
  canCost: boolean
  shortages: Array<{ id: number; client_id: number; client: string | null; project: string | null; name: string; unit: string; quantity: number; missing: number; order_number: string | null; order_status: string | null }>
  orders: Array<{ id: number; number: string; client_id: number; client: string | null; status: string; supplier: string | null; is_delayed: boolean; can_act: boolean; can_edit: boolean; materials_count: number; supplier_id: number | null; requested_at: string | null; received_at: string | null; notes: string | null; materials: Array<{ id: number; name: string; unit: string; qty: number }> }>
  tab: 'shortages' | 'orders'
  clients: Array<{ id: number; name: string }>
  stockItems: StockOption[]
  warehouses: Array<WarehouseOption & { project_id: number | null }>
  projects: Array<{ id: number; name: string; client_id: number | null }>
}>()

const current = ref(props.tab)
watch(() => props.tab, v => { current.value = v })

const STATUS: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
  cancelled: { label: 'ملغي', color: 'secondary' },
}

// قائمة أوامر التوريد: نفس شكل صفحة المخزون، والفلترة على المتصفح
// shortcut: الخادم يرسل أحدث ٢٠٠ أمر فقط فالبحث والعدادات عليها؛ عند تجاوزها ننقلها للخادم
const nf = new Intl.NumberFormat('ar-EG')
const ORDER_ICON: Record<string, string> = { requested: 'tabler-clock', ordered: 'tabler-truck-delivery', received: 'tabler-circle-check', cancelled: 'tabler-x' }
const orderMeta = (o: { status: string; is_delayed: boolean }) => o.is_delayed
  ? { label: 'متأخر', color: 'error', icon: 'tabler-clock-exclamation' }
  : { label: o.status === 'ordered' ? 'قيد التوريد' : STATUS[o.status]?.label, color: STATUS[o.status]?.color, icon: ORDER_ICON[o.status] }
const isOpenStatus = (s: string) => ['requested', 'ordered'].includes(s)
const matchStatus = (o: (typeof props.orders)[number], f: string) =>
  f === 'delayed' ? o.is_delayed : f === 'in_progress' ? isOpenStatus(o.status) && !o.is_delayed : o.status === f
const search = ref<string | null>('')
const statusFilter = ref('')
const showFilters = ref(false)
const page = ref(1)
watch([search, statusFilter], () => { page.value = 1 })
const statusItems = [
  { title: 'الكل', value: '' }, { title: 'مطلوب', value: 'requested' }, { title: 'قيد التوريد', value: 'in_progress' },
  { title: 'تم الطلب', value: 'ordered' }, { title: 'تم الاستلام', value: 'received' }, { title: 'متأخرة', value: 'delayed' }, { title: 'ملغي', value: 'cancelled' },
]
const kpis = computed(() => {
  const count = (f: string) => props.orders.filter(o => matchStatus(o, f)).length
  return [
    { key: '', title: 'إجمالي الأوامر', value: props.orders.filter(o => o.status !== 'cancelled').length },
    { key: 'received', title: 'تم الاستلام', value: count('received') },
    { key: 'in_progress', title: 'قيد التوريد', value: count('in_progress') },
    { key: 'delayed', title: 'متأخرة', value: count('delayed') },
  ]
})
const hasFilters = computed(() => !!(search.value?.trim() || statusFilter.value))
const resetFilters = () => { search.value = ''; statusFilter.value = '' }
const filteredOrders = computed(() => {
  const q = search.value?.trim().toLowerCase()
  return props.orders.filter(o => (!statusFilter.value || matchStatus(o, statusFilter.value))
    && (!q || [o.number, o.client, o.supplier, ...o.materials.map(m => m.name)].some(t => t?.toLowerCase().includes(q))))
})
const pages = computed(() => Math.max(1, Math.ceil(filteredOrders.value.length / 15)))
watch(pages, v => { if (page.value > v) page.value = v })
const orderHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'رقم الأمر', key: 'number' },
  { title: 'التاريخ', key: 'requested_at' },
  { title: 'عدد الأصناف', key: 'materials_count' },
  { title: 'المورد', key: 'supplier' },
  { title: 'العميل', key: 'client' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'center' as const },
]

const { busy, once } = useBusy()
const setStatus = (id: number, status: 'cancelled') =>
  once(done => router.patch(`/technical-office/supply-orders/${id}`, { status }, { ...done, preserveScroll: true }))

// إضافة نقص: الحالة تُشتق من الكميات
const shortDialog = ref(false)
const errors = ref<Record<string, string>>({})
const blank = () => ({ client_id: null as number | null, project_id: null as number | null, name: '', warehouse_id: null as number | null, quantity: 1, unit: '' })
const form = ref<Record<string, any>>(blank())
const pickStock = (o: StockOption | null) => Object.assign(form.value, { name: o?.name ?? '', unit: o?.unit ?? '' })
const fromStock = computed(() => form.value.name ? findStock(props.stockItems, form.value.name, form.value.unit, form.value.warehouse_id) : null)
// عرض فقط: الخادم يحسب من المخزون، وغير الموجود = صفر
const available = computed(() => Math.min(Number(form.value.quantity || 0), fromStock.value?.free ?? 0))
const missing = computed(() => Math.max(0, Number(form.value.quantity || 0) - available.value))
const clientProjects = computed(() => props.projects.filter(p => p.client_id === form.value.client_id))
// المشروع: من المخزن المختار إن كان للعميل، وإلا مشروعه الوحيد
watch(() => [form.value.client_id, form.value.warehouse_id], () => {
  const mine = (id?: number | null) => clientProjects.value.some(p => p.id === id)
  const linked = props.warehouses.find(w => w.id === form.value.warehouse_id)?.project_id
  if (mine(linked)) form.value.project_id = linked
  else if (!mine(form.value.project_id)) form.value.project_id = clientProjects.value.length === 1 ? clientProjects.value[0].id : null
})
const openShort = () => { form.value = blank(); errors.value = {}; shortDialog.value = true }
const saveShort = () => once(done => router.post('/technical-office/shortages', form.value, { ...done, preserveScroll: true, onError: (e) => { errors.value = e }, onSuccess: () => { shortDialog.value = false } }))

// إضافة أمر توريد: خامات العميل الناقصة بدون أمر (الأمر يغطي كامل الناقص)
const orderDialog = ref(false)
const orderClient = ref<number | null>(null)
const picked = ref<Record<number, boolean>>({})
const orderErrors = ref('')
const clientShortages = computed(() => props.shortages.filter(s => s.client_id === orderClient.value && !s.order_number))
const openOrder = () => { orderClient.value = null; picked.value = {}; orderErrors.value = ''; orderDialog.value = true }
const pickClient = (id: number) => {
  orderClient.value = id
  picked.value = Object.fromEntries(props.shortages.filter(s => s.client_id === id && !s.order_number).map(s => [s.id, true]))
}
const saveOrder = () => once(done => router.post(`/technical-office/${orderClient.value}/supply-order`, {
  materials: clientShortages.value.filter(s => picked.value[s.id]).map(s => s.id),
}, { ...done, preserveScroll: true, onError: (e) => { orderErrors.value = Object.values(e)[0] as string }, onSuccess: () => { orderDialog.value = false } }))

type Order = (typeof props.orders)[number]

// الاستلام: مباشرة والدراسة مفتوحة، وبعد اعتمادها من طابور المالية
const { showConfirm } = useDialog()
const isOpen = (o: Order) => ['requested', 'ordered'].includes(o.status)
const receiveMode = (o: Order) => !isOpen(o) ? null : o.can_act && can('add') ? 'direct' : hasPermission('finance.price_quotes.view') ? 'finance' : null
const receiveTitle = (o: Order) => ({ direct: 'تم الاستلام', finance: 'استلام من المالية' })[receiveMode(o) as string] ?? (isOpen(o) ? 'الاستلام لدى المالية' : 'لا يوجد استلام')
const receive = async (o: Order) => {
  if (receiveMode(o) === 'finance')
    router.visit('/finance/workflow-queue')
  else
    receiving.value = o
}
const canCancel = (o: Order) => o.status === 'requested' && o.can_act && can('add')
const cancel = async (o: Order) => {
  if (await showConfirm({ title: 'إلغاء أمر التوريد', message: `إلغاء الأمر ${o.number}؟ ستعود خاماته إلى النواقص.`, confirmText: 'إلغاء الأمر', cancelText: 'رجوع', variant: 'danger' }))
    setStatus(o.id, 'cancelled')
}

const viewing = ref<Order | null>(null)
const receiving = ref<Order | null>(null)

// تعديل الأمر: خاماته الحالية + ناقص العميل الذي بلا أمر
const editing = ref<Order | null>(null)
const editLines = ref<Array<{ id: number; name: string; unit: string; qty: number; on: boolean; locked?: boolean }>>([])
const editNotes = ref('')
const editError = ref('')
const openEdit = (o: Order) => {
  editing.value = o
  editNotes.value = o.notes ?? ''
  editError.value = ''
  editLines.value = [
    ...o.materials.map(m => ({ ...m, on: true, locked: !o.can_act })),
    ...props.shortages.filter(s => s.client_id === o.client_id && !s.order_number).map(s => ({ id: s.id, name: s.name, unit: s.unit, qty: s.missing, on: false })),
  ]
}
const saveEdit = () => once(done => router.put(`/technical-office/supply-orders/${editing.value!.id}`, {
  notes: editNotes.value,
  materials: editLines.value.filter(l => l.on).map(l => ({ id: l.id, ordered_qty: l.qty })),
}, { ...done, preserveScroll: true, onError: (e) => { editError.value = Object.values(e)[0] as string }, onSuccess: () => { editing.value = null } }))
</script>

<template>
  <Head :title="current === 'orders' ? 'أوامر التوريد' : 'النواقص'" />

  <ReceiveOrderDialog v-if="receiving" :order="receiving" :suppliers="suppliers" :can-cost="canCost" :url="`/technical-office/supply-orders/${receiving.id}`" :data="{ status: 'received' }" @close="receiving = null" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" :title="current === 'orders' ? 'أوامر التوريد' : 'النواقص'" icon="tabler-alert-triangle">
        <template v-if="can('add')" #actions>
          <VBtn v-if="current === 'shortages'" variant="flat" color="white" prepend-icon="tabler-plus" @click="openShort">إضافة نقص</VBtn>
          <VBtn v-else variant="flat" color="white" prepend-icon="tabler-plus" @click="openOrder">إضافة أمر توريد</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VCard v-if="current === 'shortages'">
      <div class="d-flex flex-wrap align-center gap-3 pa-3">
        <div class="d-flex align-center gap-2 me-auto">
          <VIcon icon="tabler-table" color="primary" />
          <h2 class="text-h6 font-weight-bold mb-0">النواقص</h2>
        </div>
        <VBtn v-if="can('export')" variant="outlined" color="secondary" prepend-icon="tabler-file-export" href="/technical-office/shortages/export">تصدير Excel</VBtn>
        <TechnicalOfficeImportButton v-if="can('import')" url="/technical-office/shortages/import" template-url="/technical-office/shortages/template" />
      </div>
      <VDivider />
      <VTable v-mobile-cards>
        <thead>
          <tr><th>العميل</th><th>المشروع</th><th>الخامة</th><th>الوحدة</th><th>المطلوب</th><th>الناقص</th><th>أمر التوريد</th><th>الحالة</th></tr>
        </thead>
        <tbody>
          <tr v-for="s in shortages" :key="s.id">
            <td>{{ s.client }}</td><td>{{ s.project || '—' }}</td><td>{{ s.name }}</td><td>{{ s.unit }}</td><td>{{ s.quantity }}</td>
            <td><VChip color="error" size="small">{{ s.missing }}</VChip></td>
            <td>{{ s.order_number || '—' }}</td>
            <td><VChip v-if="s.order_status" :color="STATUS[s.order_status]?.color" size="small">{{ STATUS[s.order_status]?.label }}</VChip><span v-else>بدون أمر</span></td>
          </tr>
          <tr v-if="!shortages.length"><td colspan="8" class="text-center text-medium-emphasis pa-6">لا توجد نواقص</td></tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard v-else>
      <div class="orders-toolbar d-flex flex-wrap align-center gap-3 pa-3">
        <div class="d-flex align-center gap-2 me-auto">
          <VIcon icon="tabler-table" color="primary" />
          <h2 class="text-h6 font-weight-bold mb-0">قائمة أوامر التوريد</h2>
        </div>
        <VTextField v-model="search" placeholder="بحث برقم الأمر أو العميل أو المورد أو الصنف..." aria-label="بحث في أوامر التوريد" prepend-inner-icon="tabler-search" hide-details density="compact" variant="outlined" rounded="lg" class="orders-toolbar__search" clearable />
        <VBadge :model-value="!!statusFilter" :content="1" color="error">
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-filter" :aria-expanded="showFilters" aria-controls="orders-filter-panel" @click="showFilters = !showFilters">فلاتر</VBtn>
        </VBadge>
        <VBtn v-if="can('export')" variant="outlined" color="secondary" prepend-icon="tabler-file-export" href="/technical-office/supply-orders/export">تصدير Excel</VBtn>
        <TechnicalOfficeImportButton v-if="can('import')" url="/technical-office/supply-orders/import" template-url="/technical-office/supply-orders/template" />
      </div>
      <VDivider />
      <div v-show="showFilters" id="orders-filter-panel">
        <div class="pa-3">
          <VSelect v-model="statusFilter" :items="statusItems" aria-label="الحالة" hide-details density="compact" variant="outlined" rounded="lg" style="max-inline-size: 200px" />
        </div>
        <VDivider />
      </div>
      <div v-if="hasFilters" class="d-flex flex-wrap align-center gap-2 ma-3 pa-2 border border-dashed rounded-lg">
        <span class="text-caption font-weight-bold">الفلاتر المطبقة:</span>
        <VChip v-if="search?.trim()" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-search" @click:close="search = ''">بحث: {{ search }}</VChip>
        <VChip v-if="statusFilter" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-filter" @click:close="statusFilter = ''">الحالة: {{ statusItems.find(i => i.value === statusFilter)?.title }}</VChip>
        <VBtn variant="text" color="secondary" size="small" prepend-icon="tabler-filter-off" @click="resetFilters">مسح الفلاتر</VBtn>
      </div>
      <div class="orders-toolbar d-flex flex-wrap align-center gap-2 pa-3">
        <VChip
          v-for="k in kpis"
          :key="k.key || 'total'"
          color="primary"
          role="button"
          :variant="statusFilter === k.key ? 'flat' : 'outlined'"
          :prepend-icon="statusFilter === k.key ? 'tabler-check' : undefined"
          :aria-pressed="statusFilter === k.key"
          @click="statusFilter = statusFilter === k.key ? '' : k.key"
        >
          {{ k.title }} ({{ nf.format(k.value) }})
        </VChip>
      </div>
      <VDivider />
      <VCardText class="pa-4 pb-2">
        <VDataTable v-mobile-cards v-model:page="page" :headers="orderHeaders" :items="filteredOrders" :items-per-page="15" item-value="id" class="text-no-wrap" dir="rtl">
          <template #item.index="{ index }"><span class="text-medium-emphasis">{{ (page - 1) * 15 + index + 1 }}</span></template>
          <template #item.number="{ item }"><span class="font-weight-medium">{{ item.number }}</span></template>
          <template #item.requested_at="{ item }">{{ item.requested_at || '—' }}</template>
          <template #item.materials_count="{ item }">{{ nf.format(item.materials_count) }}</template>
          <template #item.supplier="{ item }">{{ item.supplier || '—' }}</template>
          <template #item.client="{ item }">{{ item.client || '—' }}</template>
          <template #item.status="{ item }">
            <VChip :color="orderMeta(item).color" :prepend-icon="orderMeta(item).icon" size="small" variant="tonal" label>{{ orderMeta(item).label }}</VChip>
            <div v-if="item.received_at" class="text-caption text-medium-emphasis">{{ item.received_at }}</div>
          </template>
          <template #item.actions="{ item: o }">
            <!-- نفس الأيقونات في كل صف؛ غير المتاح باهت والسبب في التلميح (على span لأن الزر المعطل لا يظهره) -->
            <div class="d-flex flex-nowrap justify-center gap-1">
              <span title="عرض"><VBtn icon="tabler-eye" size="small" variant="text" :aria-label="`عرض ${o.number}`" @click="viewing = o" /></span>
              <span :title="o.can_edit && can('add') ? 'تعديل' : 'لا يمكن التعديل'"><VBtn icon="tabler-edit" size="small" variant="text" :disabled="!(o.can_edit && can('add'))" :aria-label="`تعديل ${o.number}`" @click="openEdit(o)" /></span>
              <span :title="receiveTitle(o)"><VBtn icon="tabler-package-import" size="small" variant="text" color="success" :disabled="busy || !receiveMode(o)" :aria-label="`${receiveTitle(o)} ${o.number}`" @click="receive(o)" /></span>
              <span :title="canCancel(o) ? 'إلغاء الأمر' : 'لا يمكن الإلغاء'"><VBtn icon="tabler-x" size="small" variant="text" color="error" :disabled="busy || !canCancel(o)" :aria-label="`إلغاء ${o.number}`" @click="cancel(o)" /></span>
            </div>
          </template>
          <template #no-data>
            <DsEmptyState compact title="لا توجد أوامر توريد" :description="hasFilters ? 'لا توجد نتائج تطابق المرشحات الحالية.' : 'تُنشأ الأوامر من الخامات الناقصة.'" icon="tabler-truck-delivery">
              <VBtn v-if="hasFilters" variant="tonal" color="secondary" @click="resetFilters">مسح المرشحات</VBtn>
              <VBtn v-else-if="can('add')" color="grey-darken-4" prepend-icon="tabler-plus" @click="openOrder">إضافة أمر توريد</VBtn>
            </DsEmptyState>
          </template>
          <template #bottom>
            <div class="d-flex justify-center pa-4 pt-2">
              <InventoryPagination v-model="page" :length="pages" />
            </div>
          </template>
        </VDataTable>
      </VCardText>
    </VCard>

    <VDialog v-model="shortDialog" max-width="520">
      <VCard title="إضافة نقص">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect v-model="form.client_id" label="العميل *" :items="clients" item-title="name" item-value="id" no-data-text="لا يوجد عملاء في مرحلة الخامات" :error-messages="errors.client_id" />
          <VSelect v-model="form.project_id" label="المشروع" :items="clientProjects" item-title="name" item-value="id" no-data-text="لا توجد مشروعات لهذا العميل" clearable :error-messages="errors.project_id" />
          <MaterialPicker v-model:warehouse-id="form.warehouse_id" :options="stockItems" :warehouses="warehouses" :warehouse-error="errors.warehouse_id" :name="form.name" :unit="form.unit" :error="errors.name" @select="pickStock" />
          <VTextField v-model="form.unit" label="الوحدة *" :error-messages="errors.unit" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.quantity" type="number" label="المطلوب *" :error-messages="errors.quantity" />
            <VTextField :model-value="available" label="المتاح" readonly />
            <VTextField label="الناقص" :model-value="missing" readonly />
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="shortDialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :loading="busy" @click="saveShort">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog :model-value="!!viewing" max-width="640" @update:model-value="viewing = null">
      <VCard v-if="viewing" :title="`أمر التوريد ${viewing.number}`">
        <VCardText>
          <div class="d-flex flex-wrap align-center gap-3 mb-3">
            <span>{{ viewing.client }}</span>
            <VChip :color="STATUS[viewing.status]?.color" size="small">{{ STATUS[viewing.status]?.label }}</VChip>
            <span class="text-medium-emphasis">طُلب {{ viewing.requested_at }}</span>
            <span v-if="viewing.received_at" class="text-medium-emphasis">استُلم {{ viewing.received_at }}</span>
          </div>
          <VTable v-if="viewing.materials.length" density="compact">
            <thead><tr><th>الخامة</th><th>الوحدة</th><th>الكمية</th></tr></thead>
            <tbody><tr v-for="m in viewing.materials" :key="m.id"><td>{{ m.name }}</td><td>{{ m.unit }}</td><td>{{ m.qty }}</td></tr></tbody>
          </VTable>
          <div v-else class="text-medium-emphasis">{{ viewing.status === 'cancelled' ? 'أُلغي الأمر وعادت خاماته إلى النواقص' : 'لا توجد خامات على هذا الأمر' }}</div>
          <div v-if="viewing.notes" class="mt-3">ملاحظات: {{ viewing.notes }}</div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="viewing = null">إغلاق</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog :model-value="!!editing" max-width="560" @update:model-value="editing = null">
      <VCard v-if="editing" :title="`تعديل أمر التوريد ${editing.number}`">
        <VCardText class="d-flex flex-column gap-3">
          <VAlert v-if="editError" type="error" variant="tonal" density="compact">{{ editError }}</VAlert>
          <div v-for="l in editLines" :key="l.id" class="d-flex align-center gap-3">
            <VCheckbox v-model="l.on" :disabled="l.locked" :label="`${l.name} (${l.unit})`" hide-details class="flex-grow-1" />
            <VTextField v-model="l.qty" type="number" min="0" label="الكمية *" :disabled="!l.on" density="compact" hide-details style="max-inline-size: 120px" />
          </div>
          <VTextarea v-model="editNotes" label="ملاحظات" rows="2" maxlength="1000" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="editing = null">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :disabled="!editLines.some(l => l.on)" :loading="busy" @click="saveEdit">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="orderDialog" max-width="560">
      <VCard title="إضافة أمر توريد">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect :model-value="orderClient" label="العميل *" :items="clients" item-title="name" item-value="id" no-data-text="لا يوجد عملاء في مرحلة الخامات" @update:model-value="pickClient" />
          <VAlert v-if="orderErrors" type="error" variant="tonal" density="compact">{{ orderErrors }}</VAlert>
          <div v-for="s in clientShortages" :key="s.id" class="d-flex align-center gap-3">
            <VCheckbox v-model="picked[s.id]" :label="`${s.name} (${s.unit})`" hide-details class="flex-grow-1" />
            <VTextField label="الناقص" :model-value="s.missing" readonly density="compact" hide-details style="max-inline-size: 120px" />
          </div>
          <div v-if="orderClient && !clientShortages.length" class="text-medium-emphasis">لا توجد خامات ناقصة بدون أمر توريد لهذا العميل</div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="orderDialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :disabled="!clientShortages.some(s => picked[s.id])" :loading="busy" @click="saveOrder">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.orders-toolbar__search {
  flex: 0 1 320px;
}

@media (max-width: 599px) {
  .orders-toolbar__search {
    flex-basis: 100%;
  }

  .orders-toolbar :deep(.v-btn),
  .orders-toolbar :deep(.v-chip) {
    min-block-size: 44px;
  }
}
</style>
