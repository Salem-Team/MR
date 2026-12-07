<script setup lang="ts">
import MobileFilters from '@/components/MobileFilters.vue'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport, openExportInNewTab } from '@/utils/listExport'
import { usePermissionStore } from '@/stores/permissionStore'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  invoices: any
  stats: {
    total: number
    draft: number
    sent: number
    paid: number
    overdue: number
    cancelled: number
    partially_paid: number
  }
  clients: Array<{ id: number; name: string; email: string }>
  filters: {
    search?: string
    status?: string
    client_id?: number
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean; export?: boolean }
}>()
const { t } = useI18n()
const { showConfirmDelete } = useDialog()
/** توحيد breakpoint مع السايدبار والشريط السفلي (920px) */
const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const permissionStore = usePermissionStore()

const { canCreate, canEdit, canDelete, isSuperAdmin } = useCrudCan(
  { create: 'finance.invoices.create', edit: 'finance.invoices.edit', delete: 'finance.invoices.delete' },
  () => props.can,
)

const canExport = computed(
  () =>
    isSuperAdmin.value
    || Boolean(props.can?.export)
    || permissionStore.hasPermission('finance.invoices.export'),
)

const headers = [
  { title: 'رقم الفاتورة', key: 'invoice_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ الفاتورة', key: 'invoice_date', sortable: true },
  { title: 'تاريخ الاستحقاق', key: 'due_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const itemsPerPage = ref(props.invoices?.per_page || 15)
const page = ref((props.invoices?.current_page || 1) - 1)
const sortBy = ref<{ key: string; order: 'asc' | 'desc' }[]>([
  { key: props.filters?.sort || 'created_at', order: (props.filters?.direction || 'desc') as 'asc' | 'desc' },
])

watch(() => props.invoices?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const invoicesList = computed(() => {
  const data = props.invoices?.data
  if (!data || !Array.isArray(data))
    return []
  return data.map((invoice: any) => ({
    ...invoice,
    status_color: getStatusColor(invoice.status),
    status_label: getStatusLabel(invoice.status),
  }))
})

const totalInvoices = computed(() => {
  return props.invoices?.total || 0
})

const invoicesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalInvoices.value / per))
})

function goToInvoicesPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'
  router.get('/finance/invoices', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
    sort: sortKey,
    direction: sortOrder,
  }, { preserveState: true, preserveScroll: true })
}

function updateOptions(options: any) {
  if (options.sortBy && Array.isArray(options.sortBy) && options.sortBy.length > 0)
    sortBy.value = options.sortBy

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage

  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'

  router.get('/finance/invoices', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    page: options.page + 1,
    per_page: options.itemsPerPage,
    sort: sortKey,
    direction: sortOrder,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'مرسلة', value: 'sent' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'مدفوعة جزئياً', value: 'partially_paid' },
  { title: 'متأخرة', value: 'overdue' },
  { title: 'ملغاة', value: 'cancelled' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    paid: 'success',
    partially_paid: 'warning',
    overdue: 'error',
    cancelled: 'default',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    sent: 'مرسلة',
    paid: 'مدفوعة',
    partially_paid: 'مدفوعة جزئياً',
    overdue: 'متأخرة',
    cancelled: 'ملغاة',
  }
  return labels[status] || 'غير محدد'
}

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

async function deleteInvoice(invoiceId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الفاتورة؟')) {
    router.delete(`/finance/invoices/${invoiceId}`, {
      preserveScroll: true,
    })
  }
}

function downloadPdf(invoiceId: number) {
  openExportInNewTab(`/finance/invoices/${invoiceId}/export`, {})
}

const hasInvoiceFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedClient.value
  ),
)

const activeFiltersCount = computed(() => {
  let count = 0
  if (String(search.value || '').trim())
    count += 1
  if (selectedStatus.value)
    count += 1
  if (selectedClient.value)
    count += 1
  return count
})

const quickStats = computed(() => {
  const openInvoices = (props.stats?.draft || 0) + (props.stats?.sent || 0) + (props.stats?.partially_paid || 0) + (props.stats?.overdue || 0)

  return [
    { key: 'total', label: 'إجمالي الفواتير', value: props.stats?.total || 0, icon: 'tabler-file-invoice', color: 'primary' },
    { key: 'open', label: 'قيد المتابعة', value: openInvoices, icon: 'tabler-hourglass-high', color: 'info' },
    { key: 'paid', label: 'مدفوعة', value: props.stats?.paid || 0, icon: 'tabler-circle-check', color: 'success' },
    { key: 'overdue', label: 'متأخرة', value: props.stats?.overdue || 0, icon: 'tabler-alert-triangle', color: 'error' },
  ]
})

function resetInvoiceFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  page.value = 0
  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'
  router.get('/finance/invoices', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortKey,
    direction: sortOrder,
  }, { preserveState: true, preserveScroll: true })
}

const emptyInvoicesDescription = computed(() =>
  hasInvoiceFilters.value
    ? 'لم نجد فواتير تطابق البحث أو المرشحات. جرّب مسح الفلاتر.'
    : 'لا توجد فواتير بعد. أنشئ أول فاتورة لتتبع المستحقات والمدفوعات.',
)

function exportInvoicesList(format: ListExportFormat) {
  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'
  goListExport('/finance/invoices/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    sort: sortKey,
    direction: sortOrder,
  })
}
</script>

<template>
  <Head :title="t('Invoices')" />

  <div class="premium-page-container finance-invoices-page" dir="rtl">
    <VRow class="match-height invoices-stats-row">
      <VCol
        v-for="item in quickStats"
        :key="item.key"
        cols="6"
        sm="6"
        md="3"
      >
        <VCard class="glass-card stat-card invoice-stat-card">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-70 invoice-stat-label">
                  {{ item.label }}
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value">
                  {{ item.value }}
                </h3>
              </div>
              <VAvatar
                :color="item.color"
                variant="tonal"
                size="38"
              >
                <VIcon :icon="item.icon" size="20" />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="invoices-table-row">
      <VCol cols="12">
        <VCard class="glass-card table-wrapper-card invoices-main-card">
          <VCardText class="invoice-page-header pa-4 pa-sm-6 pb-3">
            <div class="invoice-header-top d-flex flex-column flex-md-row align-stretch align-md-start justify-space-between gap-4">
              <div class="invoice-header-titles min-w-0 flex-grow-1">
                <h1 class="text-h5 text-sm-h4 font-weight-bold mb-1">
                  قائمة الفواتير
                </h1>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  عرض سريع ومنظم للفواتير مع أدوات تصفية مباشرة
                </p>
              </div>
              <div class="invoice-header-actions d-flex flex-column flex-sm-row flex-md-row gap-2 flex-shrink-0 align-stretch">
                <VMenu v-if="canExport" location="bottom" :close-on-content-click="true">
                  <template #activator="{ props: menuProps }">
                    <VBtn
                      v-bind="menuProps"
                      variant="tonal"
                      color="secondary"
                      prepend-icon="tabler-download"
                      class="premium-btn invoice-action-btn"
                    >
                      تصدير القائمة
                    </VBtn>
                  </template>
                  <VList density="compact" class="invoice-export-menu">
                    <VListItem @click="exportInvoicesList('pdf')">
                      <VListItemTitle>PDF</VListItemTitle>
                    </VListItem>
                    <VListItem @click="exportInvoicesList('excel')">
                      <VListItemTitle>Excel</VListItemTitle>
                    </VListItem>
                    <VListItem @click="exportInvoicesList('csv')">
                      <VListItemTitle>CSV</VListItemTitle>
                    </VListItem>
                    <VListItem @click="exportInvoicesList('print')">
                      <VListItemTitle>طباعة</VListItemTitle>
                    </VListItem>
                  </VList>
                </VMenu>
                <VBtn
                  v-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  class="premium-btn invoice-action-btn invoice-create-btn"
                  @click="router.visit('/finance/invoices/create')"
                >
                  إنشاء فاتورة
                </VBtn>
              </div>
            </div>
          </VCardText>

          <VCardText class="invoice-card-body pa-3 pa-sm-6 pt-0">
            <div class="filter-glass-container invoice-filters mb-4 mb-sm-6 mt-0 mt-sm-2">
              <MobileFilters :count="activeFiltersCount">
              <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-4">
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-filter" size="18" class="text-medium-emphasis" />
                  <span class="text-body-2 text-medium-emphasis">تصفية النتائج</span>
                  <VChip
                    v-if="activeFiltersCount"
                    size="small"
                    color="primary"
                    variant="tonal"
                  >
                    {{ activeFiltersCount }} فلاتر نشطة
                  </VChip>
                </div>
                <VBtn
                  v-if="hasInvoiceFilters"
                  variant="text"
                  color="secondary"
                  prepend-icon="tabler-eraser"
                  @click="resetInvoiceFilters"
                >
                  مسح الفلاتر
                </VBtn>
              </div>

              <VRow dense class="ma-0">
                <VCol cols="12" md="4" class="px-0 px-sm-2 pb-2 pb-md-0">
                  <AppTextField
                    v-model="search"
                    placeholder="ابحث برقم الفاتورة أو اسم العميل"
                    prepend-inner-icon="tabler-search"
                    class="premium-search"
                    clearable
                    @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                  />
                </VCol>
                <VCol cols="12" md="4" class="px-0 px-sm-2 pb-2 pb-md-0">
                  <AppSelect
                    v-model="selectedStatus"
                    :items="statusOptions"
                    placeholder="تصفية حسب الحالة"
                    prepend-inner-icon="tabler-filter"
                    clearable
                    @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                  />
                </VCol>
                <VCol cols="12" md="4" class="px-0 px-sm-2">
                  <AppSelect
                    v-model="selectedClient"
                    :items="clients.map(c => ({ title: c.name, value: c.id }))"
                    placeholder="تصفية حسب العميل"
                    prepend-inner-icon="tabler-user"
                    clearable
                    @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                  />
                </VCol>
              </VRow>
              </MobileFilters>
            </div>

            <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-4">
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ totalInvoices }} نتيجة
              </p>
            </div>

            <div
              v-if="showMobileCards"
              class="invoices-mobile-wrap"
            >
              <div
                v-if="invoicesList.length"
                class="invoices-mobile-stack"
                role="list"
                aria-label="قائمة الفواتير"
              >
                <VCard
                  v-for="item in invoicesList"
                  :key="item.id"
                  class="invoice-mobile-card mb-4"
                  variant="flat"
                  elevation="1"
                  role="listitem"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/invoices/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none invoice-mobile-number"
                      >
                        <VIcon icon="tabler-file-text" size="18" class="me-1" />
                        {{ item.invoice_number }}
                      </Link>
                      <VChip
                        :color="item.status_color"
                        size="small"
                        class="font-weight-bold flex-shrink-0"
                        variant="elevated"
                      >
                        {{ item.status_label }}
                      </VChip>
                    </div>
                    <div class="text-body-1 font-weight-medium">
                      {{ item.client_name }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ item.client_email }}
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mt-2">
                      {{ formatCurrency(item.amount, item.currency) }}
                    </div>
                    <div class="d-flex flex-wrap gap-3 mt-2 text-caption text-medium-emphasis">
                      <span><VIcon icon="tabler-calendar" size="14" class="me-1 opacity-60" />{{ item.invoice_date ? formatDate(item.invoice_date) : '—' }}</span>
                      <span :class="{ 'text-error font-weight-bold': item.status === 'overdue' }">
                        <VIcon icon="tabler-calendar-time" size="14" class="me-1 opacity-60" />{{ item.due_date ? formatDate(item.due_date) : '—' }}
                      </span>
                    </div>
                    <div class="invoice-mobile-actions invoice-mobile-actions-grid mt-4 pt-4">
                      <VBtn
                        class="invoice-mobile-action-btn"
                        variant="flat"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/invoices/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit"
                        class="invoice-mobile-action-btn"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/invoices/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        class="invoice-mobile-action-btn"
                        variant="tonal"
                        color="success"
                        prepend-icon="tabler-download"
                        @click="downloadPdf(item.id)"
                      >
                        PDF
                      </VBtn>
                      <VBtn
                        v-if="canDelete"
                        class="invoice-mobile-action-btn"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deleteInvoice(item.id)"
                      >
                        حذف
                      </VBtn>
                    </div>
                  </VCardText>
                </VCard>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد فواتير"
                :description="emptyInvoicesDescription"
                icon="tabler-file-off"
              >
                <VBtn
                  v-if="hasInvoiceFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetInvoiceFilters"
                >
                  إعادة تعيين الفلاتر
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/invoices/create')"
                >
                  إنشاء فاتورة
                </VBtn>
              </DsEmptyState>
              <div
                v-if="invoicesList.length && invoicesTotalPages > 1"
                class="invoice-mobile-pagination d-flex justify-center pt-4 pb-2"
              >
                <VPagination
                  :model-value="page + 1"
                  :length="invoicesTotalPages"
                  :total-visible="7"
                  rounded="circle"
                  @update:model-value="goToInvoicesPage"
                />
              </div>
            </div>

            <div v-else class="invoices-table-shell">
              <VDataTableServer
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                v-model:sort-by="sortBy"
                :headers="headers"
                :items="invoicesList"
                :items-length="totalInvoices"
                :loading="false"
                class="premium-table invoices-data-table"
                @update:options="updateOptions"
              >
                <template #item.invoice_number="{ item }">
                  <div class="d-flex align-center">
                    <VIcon icon="tabler-file-text" size="18" class="me-2 text-primary" />
                    <Link
                      :href="`/finance/invoices/${item.id}`"
                      class="text-primary font-weight-bold text-decoration-none hover-underline"
                    >
                      {{ item.invoice_number }}
                    </Link>
                  </div>
                </template>

                <template #item.client_name="{ item }">
                  <div class="d-flex flex-column">
                    <span class="text-high-emphasis font-weight-medium">{{ item.client_name }}</span>
                    <span class="text-caption opacity-70">{{ item.client_email }}</span>
                  </div>
                </template>

                <template #item.amount="{ item }">
                  <span class="text-h6 font-weight-bold text-primary">
                    {{ formatCurrency(item.amount, item.currency) }}
                  </span>
                </template>

                <template #item.status="{ item }">
                  <VChip
                    :color="item.status_color"
                    size="small"
                    class="status-chip font-weight-bold"
                    variant="elevated"
                  >
                    {{ item.status_label }}
                  </VChip>
                </template>

                <template #item.invoice_date="{ item }">
                  <div class="d-flex align-center">
                    <VIcon icon="tabler-calendar" size="16" class="me-1 opacity-50" />
                    <span>{{ item.invoice_date ? formatDate(item.invoice_date) : '-' }}</span>
                  </div>
                </template>

                <template #item.due_date="{ item }">
                  <div class="d-flex align-center" :class="{ 'text-error font-weight-bold': item.status === 'overdue' }">
                    <VIcon icon="tabler-calendar-time" size="16" class="me-1 opacity-50" />
                    <span>{{ item.due_date ? formatDate(item.due_date) : '-' }}</span>
                  </div>
                </template>

                <template #item.actions="{ item }">
                  <div class="d-flex gap-1 justify-center">
                    <VTooltip text="عرض">
                      <template #activator="{ props }">
                        <VBtn icon v-bind="props" size="x-small" variant="text" color="primary" @click="router.visit(`/finance/invoices/${item.id}`)">
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                      </template>
                    </VTooltip>

                    <VTooltip v-if="canEdit" text="تعديل">
                      <template #activator="{ props }">
                        <VBtn icon v-bind="props" size="x-small" variant="text" color="info" @click="router.visit(`/finance/invoices/${item.id}/edit`)">
                          <VIcon icon="tabler-edit" size="20" />
                        </VBtn>
                      </template>
                    </VTooltip>

                    <VTooltip text="تحميل PDF">
                      <template #activator="{ props }">
                        <VBtn icon v-bind="props" size="x-small" variant="text" color="success" @click="downloadPdf(item.id)">
                          <VIcon icon="tabler-download" size="20" />
                        </VBtn>
                      </template>
                    </VTooltip>

                    <VTooltip v-if="canDelete" text="حذف">
                      <template #activator="{ props }">
                        <VBtn icon v-bind="props" size="x-small" variant="text" color="error" @click="deleteInvoice(item.id)">
                          <VIcon icon="tabler-trash" size="20" />
                        </VBtn>
                      </template>
                    </VTooltip>
                  </div>
                </template>

                <template #no-data>
                  <DsEmptyState
                    compact
                    title="لا توجد فواتير"
                    :description="emptyInvoicesDescription"
                    icon="tabler-file-off"
                  >
                    <VBtn
                      v-if="hasInvoiceFilters"
                      variant="tonal"
                      color="secondary"
                      @click="resetInvoiceFilters"
                    >
                      إعادة تعيين الفلاتر
                    </VBtn>
                    <VBtn
                      v-else-if="canCreate"
                      color="primary"
                      variant="flat"
                      prepend-icon="tabler-plus"
                      @click="router.visit('/finance/invoices/create')"
                    >
                      إنشاء فاتورة
                    </VBtn>
                  </DsEmptyState>
                </template>
              </VDataTableServer>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.invoices-mobile-wrap {
  max-width: 100%;
  overflow-x: auto;
  overflow-y: visible;
  -webkit-overflow-scrolling: touch;
}

.invoices-stats-row {
  @media (max-width: 919.98px) {
    margin-inline: -2px;
  }
}

.invoices-table-row {
  width: 100%;
  max-width: 100%;
}

.invoices-table-row > :deep(.v-col) {
  max-width: 100%;
}

.invoice-stat-label {
  font-size: 0.65rem;
  line-height: 1.2;
  @media (min-width: 600px) {
    font-size: inherit;
  }
}

.invoice-stat-card :deep(.v-icon) {
  flex-shrink: 0;
}

@media (max-width: 919.98px) {
  .finance-invoices-page .invoice-header-actions {
    width: 100%;
    max-width: 100%;
  }

  .finance-invoices-page .invoice-action-btn {
    width: 100%;
    min-height: 48px;
    justify-content: center;
  }

  .finance-invoices-page .invoice-create-btn {
    order: -1;
  }

  .finance-invoices-page .invoice-filters.filter-glass-container {
    padding: 12px;
  }
}

@media (min-width: 920px) {
  .invoice-header-actions {
    min-width: min-content;
  }
}

.invoice-mobile-card {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-border-color), 0.2);
  transition: box-shadow 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(var(--v-theme-on-surface), 0.08);
  }
}

.invoice-mobile-number {
  word-break: break-word;
  min-width: 0;
}

.invoice-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), 0.35);
}

.invoice-mobile-actions-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  align-items: stretch;
}

.invoice-mobile-action-btn {
  min-height: 44px;
  font-weight: 600;
}

.invoices-table-shell {
  width: 100%;
  max-width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.invoices-data-table {
  width: 100%;
  min-width: 720px;
}

@media (min-width: 920px) {
  .invoices-data-table :deep(table) {
    width: 100%;
    min-width: 100%;
  }
}

.invoice-mobile-pagination :deep(.v-pagination__list) {
  flex-wrap: wrap;
  justify-content: center;
  gap: 4px;
}
</style>
