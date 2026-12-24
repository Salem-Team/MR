<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { useDisplay } from 'vuetify'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'
import DsFieldList from '@/components/ds/DsFieldList.vue'

const props = defineProps<{
  tab: string
  orders: { data: any[]; total: number; current_page?: number; per_page?: number; last_page?: number }
  suppliers: { data: any[]; total: number; current_page?: number; per_page?: number; last_page?: number }
  supplierOptions: { id: number; name: string }[]
  projects?: { id: number; name: string; client_id: number }[]
  orderStats?: {
    total: number
    received: number
    in_progress: number
    delayed: number
  }
  filters: { search?: string; status?: string; s_search?: string; s_status?: string }
}>()
const { hasPermission, hasAnyPermission } = usePermission()
const { showConfirmDelete } = useDialog()
const nf = new Intl.NumberFormat('ar-EG')
const canOpenShortages = computed(() =>
  hasAnyPermission(['workflow.materials.manage', 'workflow.materials.view', 'workflow.materials.add']),
)

const tab = ref(props.tab)
watch(() => props.tab, (v) => { tab.value = v })
onMounted(() => {
  if (!new URLSearchParams(window.location.search).has('tab'))
    router.get('/inventory/supply', { ...Object.fromEntries(new URLSearchParams(window.location.search)), tab: props.tab }, { replace: true, preserveState: true, preserveScroll: true })
})
const pageTitle = computed(() => (tab.value === 'suppliers' ? 'الموردون' : 'أوامر التوريد'))
const search = ref(props.filters?.search || '')
const status = ref(props.filters?.status || '')
const sSearch = ref(props.filters?.s_search || '')
const sStatus = ref(props.filters?.s_status || '')
const error = ref('')

const statusMap: Record<string, { title: string; color: string; icon: string }> = {
  requested: { title: 'مطلوب', color: 'warning', icon: 'tabler-clock' },
  ordered: { title: 'قيد التوريد', color: 'warning', icon: 'tabler-truck-delivery' },
  received: { title: 'تم الاستلام', color: 'success', icon: 'tabler-circle-check' },
  cancelled: { title: 'ملغي', color: 'secondary', icon: 'tabler-x' },
  delayed: { title: 'متأخر', color: 'error', icon: 'tabler-clock-exclamation' },
  in_progress: { title: 'قيد التوريد', color: 'warning', icon: 'tabler-truck-delivery' },
}

const orderStats = computed(() => props.orderStats ?? {
  total: 0,
  received: 0,
  in_progress: 0,
  delayed: 0,
})

const kpiCards = computed(() => [
  { key: '', title: 'إجمالي الأوامر', value: orderStats.value.total },
  { key: 'received', title: 'تم الاستلام', value: orderStats.value.received },
  { key: 'in_progress', title: 'قيد التوريد', value: orderStats.value.in_progress },
  { key: 'delayed', title: 'متأخرة', value: orderStats.value.delayed },
])

const panelFiltersCount = computed(() => (tab.value === 'orders' ? status.value : sStatus.value) ? 1 : 0)
const showFilters = ref(panelFiltersCount.value > 0)
const supplierStatusItems = [{ title: 'الكل', value: '' }, { title: 'نشط', value: 'active' }, { title: 'غير نشط', value: 'inactive' }]

const orderHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'رقم الأمر', key: 'number', width: '140px' },
  { title: 'التاريخ', key: 'requested_at', width: '120px' },
  { title: 'عدد الأصناف', key: 'materials_count', width: '110px' },
  { title: 'المورد', key: 'supplier' },
  { title: 'العميل', key: 'client' },
  { title: 'الحالة', key: 'status', width: '140px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '90px', align: 'center' as const },
]
const supplierHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'الاسم', key: 'name' },
  { title: 'جهة الاتصال', key: 'contact_person' },
  { title: 'الهاتف', key: 'phone' },
  { title: 'التصنيف', key: 'category' },
  { title: 'الأوامر', key: 'supply_orders_count', width: '100px' },
  { title: 'الحالة', key: 'status', width: '120px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '90px', align: 'center' as const },
]

const statusFilterItems = [
  { title: 'الكل', value: '' },
  { title: 'مطلوب', value: 'requested' },
  { title: 'قيد التوريد', value: 'in_progress' },
  { title: 'تم الطلب', value: 'ordered' },
  { title: 'تم الاستلام', value: 'received' },
  { title: 'متأخرة', value: 'delayed' },
  { title: 'ملغي', value: 'cancelled' },
]

let searchTimer: ReturnType<typeof setTimeout>
watch(sSearch, () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => visit(), 400) })

function visit(extra: Record<string, unknown> = {}) {
  router.get('/inventory/supply', {
    tab: tab.value,
    search: search.value || undefined,
    status: status.value || undefined,
    s_search: sSearch.value || undefined,
    s_status: sStatus.value || undefined,
    ...extra,
  }, { preserveState: true, preserveScroll: true })
}

function selectKpi(key: string) {
  if (tab.value !== 'orders')
    tab.value = 'orders'

  if (!key)
    status.value = ''

  else if (status.value === key)
    status.value = ''

  else
    status.value = key

  visit({ tab: 'orders', status: status.value || undefined })
}

function orderStatusMeta(item: { status: string; is_delayed?: boolean }) {
  if (item.is_delayed)
    return statusMap.delayed
  return statusMap[item.status] || { title: item.status, color: 'secondary', icon: 'tabler-circle' }
}

function rowIndex(index: number, page = 1, perPage = 15) {
  return (page - 1) * perPage + index + 1
}

const opts = {
  preserveScroll: true,
  onStart: () => { error.value = '' },
  onError: (e: Record<string, string>) => { error.value = Object.values(e)[0] || 'حدث خطأ' },
}

const hasOrderFilters = computed(() =>
  !!(String(search.value || '').trim() || status.value),
)

function resetOrderFilters() {
  search.value = ''
  status.value = ''
  visit({ search: undefined, status: undefined })
}

const emptyOrdersDescription = computed(() =>
  hasOrderFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات.'
    : 'تُنشأ الأوامر من المكتب الفني للخامات الناقصة.',
)

// ── الموردون ──
const supplierDialog = ref(false)
const editingSupplier = ref<number | null>(null)
const sForm = useForm({ name: '', phone: '', email: '', contact_person: '', category: '', address: '', notes: '', status: 'active' })

function openSupplier(s?: any) {
  sForm.reset()
  sForm.clearErrors()
  editingSupplier.value = s?.id ?? null
  if (s)
    sForm.defaults({ name: s.name, phone: s.phone || '', email: s.email || '', contact_person: s.contact_person || '', category: s.category || '', address: s.address || '', notes: s.notes || '', status: s.status }).reset()
  supplierDialog.value = true
}

function saveSupplier() {
  const o = { preserveScroll: true, onSuccess: () => { supplierDialog.value = false } }
  if (editingSupplier.value)
    sForm.put(`/inventory/supply/suppliers/${editingSupplier.value}`, o)
  else
    sForm.post('/inventory/supply/suppliers', o)
}

async function deleteSupplier(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المورد؟'))
    router.delete(`/inventory/supply/suppliers/${id}`, opts)
}

// ── الأوامر ──
const orderDialog = ref(false)
const { xs } = useDisplay()
const current = ref<any>(null)
const oForm = useForm({ supplier_id: null as number | null, project_id: null as number | null, notes: '' })
const canEditSupplier = computed(() => ['requested', 'ordered'].includes(current.value?.status))

// المورد والملاحظات حقول في النموذج عند صلاحية التعديل، فلا تتكرر هنا
const orderFields = computed(() => [
  { key: 'requested_at', label: 'التاريخ', value: current.value?.requested_at },
  ...(hasPermission('warehouses.supply_orders.edit')
    ? []
    : [
        { key: 'supplier', label: 'المورد', value: current.value?.supplier },
        { key: 'notes', label: 'ملاحظات', value: current.value?.notes, wide: true },
      ]),
])

function openOrder(o: any) {
  current.value = o
  oForm.defaults({ supplier_id: o.supplier_id, project_id: o.project_id, notes: o.notes || '' }).reset()
  oForm.clearErrors()
  orderDialog.value = true
}

function saveOrder() {
  oForm.put(`/inventory/supply/orders/${current.value.id}`, { preserveScroll: true, onSuccess: () => { orderDialog.value = false } })
}

async function cancelOrder(o: any) {
  if (await showConfirmDelete('سيتم إلغاء أمر التوريد وتحرير الحجز. هل أنت متأكد؟'))
    router.post(`/inventory/supply/orders/${o.id}/cancel`, {}, opts)
}

async function deleteOrder(o: any) {
  if (await showConfirmDelete('هل أنت متأكد من حذف أمر التوريد؟'))
    router.delete(`/inventory/supply/orders/${o.id}`, opts)
}

function receiveOrder(o: any) {
  router.patch(`/finance/supply-orders/${o.id}/receive`, {}, opts)
}
</script>

<template>
  <Head :title="pageTitle" />

  <div class="supply-page premium-page-container inv-ui" dir="rtl">
    <!-- العنوان -->
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        :title="pageTitle"
        icon="tabler-shopping-cart"
      >
        <template #actions>
          <VBtn v-if="tab === 'suppliers'" variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" href="/inventory/supply/suppliers/export">
            تصدير Excel
          </VBtn>
          <TechnicalOfficeImportButton
            v-if="tab === 'suppliers' && hasPermission('warehouses.suppliers.create')" color="white" class="header-btn"
            url="/inventory/supply/suppliers/import" template-url="/inventory/supply/suppliers/template"
          />
          <VBtn
            v-if="tab === 'orders' && canOpenShortages"
            color="white"
            class="header-btn"
            prepend-icon="tabler-plus"
            @click="router.visit('/inventory/shortages')"
          >
            إضافة أمر توريد
          </VBtn>
          <VBtn
            v-if="tab === 'suppliers' && hasPermission('warehouses.suppliers.create')"
            color="white"
            class="header-btn"
            prepend-icon="tabler-plus"
            @click="openSupplier()"
          >
            إضافة مورد
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      closable
      class="mb-4"
      @click:close="error = ''"
    >
      {{ error }}
    </VAlert>

    <template v-if="tab === 'orders'">
      <VCard
        class="supply-table-card"
        variant="flat"
      >
        <div class="inv-toolbar d-flex flex-wrap align-center gap-3 pa-3">
          <div class="d-flex align-center gap-2 me-auto">
            <VIcon icon="tabler-table" color="primary" />
            <h2 class="text-h6 font-weight-bold mb-0">
              قائمة أوامر التوريد
            </h2>
          </div>
          <VTextField
            v-model="search"
            placeholder="بحث عن أمر توريد، مورد، أو صنف..."
            aria-label="بحث عن أمر توريد، مورد، أو صنف..."
            prepend-inner-icon="tabler-search"
            hide-details
            density="compact"
            variant="outlined"
            rounded="lg"
            class="inv-toolbar__search"
            clearable
            @keyup.enter="visit()"
            @click:clear="search = ''; visit()"
          />

          <VBadge :model-value="panelFiltersCount > 0" :content="panelFiltersCount" color="error">
            <VBtn
              variant="tonal"
              color="secondary"
              prepend-icon="tabler-filter"
              :aria-expanded="showFilters"
              aria-controls="supply-filter-panel"
              @click="showFilters = !showFilters"
            >
              فلاتر
            </VBtn>
          </VBadge>
        </div>
        <VDivider />
        <div v-show="showFilters" id="supply-filter-panel">
          <div class="d-flex flex-wrap flex-sm-nowrap align-center gap-3 pa-3">
            <VSelect
              v-model="status"
              :items="statusFilterItems"
              aria-label="الحالة"
              hide-details
              density="compact"
              variant="outlined"
              rounded="lg"
              placeholder="الحالة"
              style="min-inline-size: 160px; max-inline-size: 200px"
              @update:model-value="visit()"
            />
          </div>
          <VDivider />
        </div>
        <div v-if="hasOrderFilters" class="d-flex flex-wrap align-center gap-2 ma-3 pa-2 border border-dashed rounded-lg">
          <span class="text-caption font-weight-bold">الفلاتر المطبقة:</span>
          <VChip v-if="String(search || '').trim()" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-search" @click:close="search = ''; visit()">
            بحث: {{ search }}
          </VChip>
          <VChip v-if="status" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-filter" @click:close="status = ''; visit()">
            الحالة: {{ statusFilterItems.find(i => i.value === status)?.title }}
          </VChip>
          <VBtn variant="text" color="secondary" size="small" prepend-icon="tabler-filter-off" @click="resetOrderFilters">
            مسح الفلاتر
          </VBtn>
        </div>
        <div class="inv-toolbar d-flex flex-wrap align-center gap-2 pa-3">
          <VChip
            v-for="card in kpiCards"
            :key="card.key || 'total'"
            color="primary"
            role="button"
            :variant="(card.key ? status === card.key : !status) ? 'flat' : 'outlined'"
            :prepend-icon="(card.key ? status === card.key : !status) ? 'tabler-check' : undefined"
            :aria-pressed="card.key ? status === card.key : !status"
            @click="selectKpi(card.key)"
          >
            {{ card.title }} ({{ nf.format(card.value) }})
          </VChip>
        </div>
        <VDivider />
        <VCardText class="pa-4 pb-2">
          <VDataTableServer
            v-mobile-cards
            :headers="orderHeaders"
            :items="orders?.data || []"
            :items-length="orders?.total || 0"
            :page="orders?.current_page || 1"
            :items-per-page="orders?.per_page || 15"
            item-value="id"
            class="supply-table text-no-wrap"
            dir="rtl"
          >
            <template #item.index="{ index }">
              <span class="text-medium-emphasis">{{ rowIndex(index, orders?.current_page, orders?.per_page) }}</span>
            </template>

            <template #item.number="{ item }">
              <span class="font-weight-medium">{{ item.number }}</span>
            </template>

            <template #item.requested_at="{ item }">
              <span class="text-body-2 text-medium-emphasis">{{ item.requested_at || '—' }}</span>
            </template>

            <template #item.materials_count="{ item }">
              <span class="text-body-2">{{ nf.format(item.materials_count ?? 0) }}</span>
            </template>

            <template #item.supplier="{ item }">
              <span class="text-body-2">{{ item.supplier || '—' }}</span>
            </template>

            <template #item.client="{ item }">
              <span class="text-body-2">{{ item.client || '—' }}</span>
            </template>

            <template #item.status="{ item }">
              <VChip
                :color="orderStatusMeta(item).color"
                :prepend-icon="orderStatusMeta(item).icon"
                size="small"
                variant="tonal"
                label
              >
                {{ orderStatusMeta(item).title }}
              </VChip>
            </template>

            <template #item.actions="{ item }">
              <div class="d-flex align-center justify-center gap-1">
                <VBtn
                  icon
                  size="small"
                  variant="text"
                  color="secondary"
                  aria-label="عرض"
                  @click="openOrder(item)"
                >
                  <VIcon icon="tabler-eye" size="20" />
                </VBtn>
                <VBtn
                  v-if="item.status === 'ordered' && hasPermission('finance.price_quotes.view')"
                  icon
                  size="small"
                  variant="text"
                  color="secondary"
                  aria-label="استلام"
                  @click="receiveOrder(item)"
                >
                  <VIcon icon="tabler-package-import" size="20" />
                </VBtn>
                <VBtn
                  v-if="item.status === 'requested' && hasPermission('warehouses.supply_orders.edit')"
                  icon
                  size="small"
                  variant="text"
                  color="warning"
                  aria-label="إلغاء"
                  @click="cancelOrder(item)"
                >
                  <VIcon icon="tabler-circle-x" size="20" />
                </VBtn>
                <VBtn
                  v-if="item.status === 'cancelled' && hasPermission('warehouses.supply_orders.delete')"
                  icon
                  size="small"
                  variant="text"
                  color="error"
                  aria-label="حذف"
                  @click="deleteOrder(item)"
                >
                  <VIcon icon="tabler-trash" size="20" />
                </VBtn>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد أوامر توريد"
                :description="emptyOrdersDescription"
                icon="tabler-truck-delivery"
              >
                <VBtn
                  v-if="hasOrderFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetOrderFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canOpenShortages"
                  color="grey-darken-4"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/inventory/shortages')"
                >
                  من النواقص
                </VBtn>
              </DsEmptyState>
            </template>

            <template #bottom>
              <div class="d-flex justify-center pa-4 pt-2">
                <InventoryPagination
                  :model-value="orders?.current_page || 1"
                  :length="orders?.last_page || 1"
                  @update:model-value="(p: number) => visit({ orders_page: p })"
                />
              </div>
            </template>
          </VDataTableServer>
        </VCardText>
      </VCard>
    </template>

    <template v-else>
      <VCard
        class="supply-table-card"
        variant="flat"
      >
        <div class="inv-toolbar d-flex flex-wrap align-center gap-3 pa-3">
          <div class="d-flex align-center gap-2 me-auto">
            <VIcon icon="tabler-table" color="primary" />
            <h2 class="text-h6 font-weight-bold mb-0">
              قائمة الموردين
            </h2>
          </div>
          <VTextField
            v-model="sSearch"
            placeholder="بحث (اسم، هاتف، تصنيف)"
            aria-label="بحث (اسم، هاتف، تصنيف)"
            prepend-inner-icon="tabler-search"
            hide-details
            density="compact"
            variant="outlined"
            rounded="lg"
            class="inv-toolbar__search"
            clearable
            @keyup.enter="visit()"
            @click:clear="sSearch = ''; visit()"
          />

          <VBadge :model-value="panelFiltersCount > 0" :content="panelFiltersCount" color="error">
            <VBtn
              variant="tonal"
              color="secondary"
              prepend-icon="tabler-filter"
              :aria-expanded="showFilters"
              aria-controls="supply-filter-panel"
              @click="showFilters = !showFilters"
            >
              فلاتر
            </VBtn>
          </VBadge>
        </div>
        <VDivider />
        <div v-show="showFilters" id="supply-filter-panel">
          <div class="d-flex flex-wrap align-center gap-3 pa-3">
            <VSelect
              v-model="sStatus"
              :items="supplierStatusItems"
              aria-label="الحالة"
              hide-details
              density="compact"
              variant="outlined"
              rounded="lg"
              placeholder="الحالة"
              style="min-inline-size: 160px; max-inline-size: 200px"
              @update:model-value="visit()"
            />
          </div>
          <VDivider />
        </div>
        <div v-if="String(sSearch || '').trim() || sStatus" class="d-flex flex-wrap align-center gap-2 ma-3 pa-2 border border-dashed rounded-lg">
          <span class="text-caption font-weight-bold">الفلاتر المطبقة:</span>
          <VChip v-if="String(sSearch || '').trim()" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-search" @click:close="sSearch = ''; visit()">
            بحث: {{ sSearch }}
          </VChip>
          <VChip v-if="sStatus" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-filter" @click:close="sStatus = ''; visit()">
            الحالة: {{ supplierStatusItems.find(i => i.value === sStatus)?.title }}
          </VChip>
        </div>
        <VCardText class="pa-4 pb-2">
          <VDataTableServer
            v-mobile-cards
            :headers="supplierHeaders"
            :items="suppliers?.data || []"
            :items-length="suppliers?.total || 0"
            :page="suppliers?.current_page || 1"
            :items-per-page="suppliers?.per_page || 15"
            item-value="id"
            class="supply-table text-no-wrap"
            dir="rtl"
          >
            <template #item.index="{ index }">
              <span class="text-medium-emphasis">{{ rowIndex(index, suppliers?.current_page, suppliers?.per_page) }}</span>
            </template>

            <template #item.name="{ item }">
              <span class="font-weight-medium">{{ item.name }}</span>
            </template>

            <template #item.contact_person="{ item }">
              {{ item.contact_person || '—' }}
            </template>

            <template #item.phone="{ item }">
              {{ item.phone || '—' }}
            </template>

            <template #item.category="{ item }">
              {{ item.category || '—' }}
            </template>

            <template #item.supply_orders_count="{ item }">
              <span class="text-body-2">{{ nf.format(item.supply_orders_count ?? 0) }}</span>
            </template>

            <template #item.status="{ item }">
              <VChip
                :color="item.status === 'active' ? 'success' : 'secondary'"
                size="small"
                variant="tonal"
                label
              >
                {{ item.status === 'active' ? 'نشط' : 'غير نشط' }}
              </VChip>
            </template>

            <template #item.actions="{ item }">
              <div class="d-flex align-center justify-center gap-1">
                <VBtn
                  v-if="hasPermission('warehouses.suppliers.edit')"
                  icon
                  size="small"
                  variant="text"
                  color="secondary"
                  aria-label="تعديل"
                  @click="openSupplier(item)"
                >
                  <VIcon icon="tabler-edit" size="20" />
                </VBtn>
                <VBtn
                  v-if="hasPermission('warehouses.suppliers.delete')"
                  icon
                  size="small"
                  variant="text"
                  color="error"
                  aria-label="حذف"
                  @click="deleteSupplier(item.id)"
                >
                  <VIcon icon="tabler-trash" size="20" />
                </VBtn>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا يوجد موردون"
                description="لم يُضَف أي مورد بعد."
                icon="tabler-truck"
              >
                <VBtn
                  v-if="hasPermission('warehouses.suppliers.create')"
                  color="grey-darken-4"
                  prepend-icon="tabler-plus"
                  @click="openSupplier()"
                >
                  إضافة مورد
                </VBtn>
              </DsEmptyState>
            </template>

            <template #bottom>
              <div class="d-flex justify-center pa-4 pt-2">
                <InventoryPagination
                  :model-value="suppliers?.current_page || 1"
                  :length="suppliers?.last_page || 1"
                  @update:model-value="(p: number) => visit({ suppliers_page: p })"
                />
              </div>
            </template>
          </VDataTableServer>
        </VCardText>
      </VCard>
    </template>

    <FormDialogShell
      v-if="supplierDialog"
      :title="editingSupplier ? 'تعديل مورد' : 'إضافة مورد'"
      :loading="sForm.processing"
      max-width="560"
      @close="supplierDialog = false"
      @submit="saveSupplier"
    >
      <FormSection title="بيانات المورد">
        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.name"
            label="اسم المورد"
            required
            :error-messages="sForm.errors.name"
          />
        </VCol>

        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.category"
            label="التصنيف (اختياري)"
            :error-messages="sForm.errors.category"
          />
        </VCol>
      </FormSection>

      <FormSection title="التواصل">
        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.contact_person"
            label="جهة الاتصال (اختياري)"
            :error-messages="sForm.errors.contact_person"
          />
        </VCol>

        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.phone"
            label="الهاتف (اختياري)"
            inputmode="tel"
            :error-messages="sForm.errors.phone"
          />
        </VCol>

        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.email"
            label="البريد الإلكتروني (اختياري)"
            inputmode="email"
            :error-messages="sForm.errors.email"
          />
        </VCol>

        <VCol cols="12" md="6">
          <AppTextField
            v-model="sForm.address"
            label="العنوان (اختياري)"
            :error-messages="sForm.errors.address"
          />
        </VCol>
      </FormSection>

      <FormSection title="الحالة والملاحظات">
        <VCol cols="12">
          <AppSelect
            v-model="sForm.status"
            label="الحالة"
            :items="[{ title: 'نشط', value: 'active' }, { title: 'غير نشط', value: 'inactive' }]"
            :error-messages="sForm.errors.status"
          />
        </VCol>

        <VCol cols="12">
          <AppTextarea
            v-model="sForm.notes"
            label="ملاحظات (اختياري)"
            rows="2"
            :error-messages="sForm.errors.notes"
          />
        </VCol>
      </FormSection>
    </FormDialogShell>

    <VDialog
      v-model="orderDialog"
      max-width="640"
      :fullscreen="xs"
      scrollable
    >
      <VCard
        v-if="current"
        class="supply-order-dialog"
        dir="rtl"
      >
        <VCardItem>
          <VCardTitle class="d-flex flex-wrap align-center gap-2">
            أمر التوريد {{ current.number }}
            <VChip
              :color="orderStatusMeta(current).color"
              :prepend-icon="orderStatusMeta(current).icon"
              size="small"
              variant="tonal"
            >
              {{ orderStatusMeta(current).title }}
            </VChip>
          </VCardTitle>
          <VCardSubtitle>العميل: {{ current.client || '—' }}</VCardSubtitle>
          <template #append>
            <VBtn
              icon
              variant="text"
              aria-label="إغلاق"
              @click="orderDialog = false"
            >
              <VIcon icon="tabler-x" />
            </VBtn>
          </template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <DsFieldList
            :items="orderFields"
            class="mb-4"
          />
          <VTable
            v-if="current.materials?.length"
            v-mobile-cards
            density="compact"
            class="mb-4"
          >
            <thead>
              <tr>
                <th>الخامة</th>
                <th>الكمية</th>
                <th>الوحدة</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="m in current.materials"
                :key="m.id"
              >
                <td>{{ m.name }}</td>
                <td>{{ m.quantity }}</td>
                <td>{{ m.unit || '—' }}</td>
              </tr>
            </tbody>
          </VTable>
          <DsEmptyState
            v-else
            compact
            title="لا توجد خامات"
            icon="tabler-packages"
          />
          <form
            v-if="hasPermission('warehouses.supply_orders.edit')"
            id="supply-order-form"
            class="d-flex flex-column gap-4"
            @submit.prevent="saveOrder"
          >
            <AppSelect
              v-model="oForm.supplier_id"
              label="المورد"
              :items="supplierOptions"
              item-title="name"
              item-value="id"
              clearable
              :disabled="!canEditSupplier"
              :error-messages="oForm.errors.supplier_id"
            />
            <AppSelect
              v-model="oForm.project_id"
              label="المشروع"
              :items="(projects ?? []).filter(p => p.client_id === current?.client_id)"
              item-title="name"
              item-value="id"
              clearable
              no-data-text="لا توجد مشاريع لهذا العميل"
              :error-messages="oForm.errors.project_id"
            />
            <AppTextarea
              v-model="oForm.notes"
              label="ملاحظات (اختياري)"
              rows="2"
              :error-messages="oForm.errors.notes"
            />
          </form>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn
            variant="tonal"
            @click="orderDialog = false"
          >
            إغلاق
          </VBtn>
          <VBtn
            v-if="hasPermission('warehouses.supply_orders.edit')"
            type="submit"
            form="supply-order-form"
            variant="flat"
            color="primary"
            :loading="oForm.processing"
          >
            حفظ
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.supply-page {
  min-block-size: 100%;
}

.supply-table-card {
  border: 1px solid rgba(var(--v-border-color), 0.14);
  border-radius: 16px !important;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
}

.supply-table :deep(th) {
  font-weight: 600 !important;
  white-space: nowrap;
}

@media (max-width: 599px) {
  .supply-order-dialog :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}

.inv-toolbar__search {
  flex: 0 1 320px;
}

@media (max-width: 599px) {
  .inv-toolbar__search {
    flex-basis: 100%;
  }

  .inv-toolbar :deep(.v-btn),
  .inv-toolbar :deep(.v-chip) {
    min-block-size: 44px;
  }
}
</style>
