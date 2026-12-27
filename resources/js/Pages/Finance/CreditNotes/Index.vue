<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  creditNotes: any
  stats?: {
    total: number
    draft: number
    issued: number
    applied: number
    cancelled: number
  }
  clients?: Array<{ id: number; name: string; email: string }>
  filters?: {
    search?: string
    status?: string
    client_id?: number
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.credit_notes.create',
    edit: 'finance.credit_notes.edit',
    delete: 'finance.credit_notes.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete, showAlert } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم إشعار الائتمان', key: 'credit_note_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'الفاتورة', key: 'invoice_number' },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ الإصدار', key: 'issue_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const itemsPerPage = ref(props.creditNotes?.per_page || 15)
const page = ref((props.creditNotes?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.creditNotes?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const creditNotesList = computed(() => {
  if (!props.creditNotes?.data)
    return []
  return props.creditNotes.data.map((creditNote: any) => ({
    ...creditNote,
    status_color: getStatusColor(creditNote.status),
    status_label: getStatusLabel(creditNote.status),
  }))
})

const totalCreditNotes = computed(() => {
  return props.creditNotes?.total || 0
})

const creditNotesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalCreditNotes.value / per))
})

function goToCreditNotesPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/credit-notes', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

function updateOptions(options: any) {
  if (options.sortBy && options.sortBy.length > 0) {
    sortBy.value = options.sortBy[0]?.key
    orderBy.value = options.sortBy[0]?.order
  }

  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/finance/credit-notes', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
    sort: sortBy.value,
    direction: orderBy.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'صادرة', value: 'issued' },
  { title: 'مطبقة', value: 'applied' },
  { title: 'ملغاة', value: 'cancelled' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    issued: 'info',
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    applied: 'success',
    cancelled: 'default',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    issued: 'صادرة',
    pending: 'قيد المراجعة',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    applied: 'مطبقة',
    cancelled: 'ملغاة',
  }
  return labels[status] || 'غير محدد'
}

async function confirmDelete(item: { id: number; credit_note_number: string }) {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف إشعار الائتمان ${item.credit_note_number}؟`)))
    return
  router.delete(`/finance/credit-notes/${item.id}`, {
    preserveScroll: true,
    onError: (errors: any) => {
      if (errors?.delete)
        showAlert(errors.delete, 'error')
    },
  })
}

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

const hasCreditNotesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedClient.value),
)

function resetCreditNotesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  page.value = 0
  router.get('/finance/credit-notes', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyCreditNotesDescription = computed(() =>
  hasCreditNotesFilters.value
    ? 'لا توجد إشعارات تطابق البحث أو العميل أو الحالة. جرّب مسح المرشحات أو توسيع المعايير.'
    : 'لا توجد إشعارات دائنة بعد. أنشئ أول إشعار لربطه بالفواتير وتسوية المبالغ مع العملاء.',
)
const reload = () => updateOptions({ page: 0, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `حالة الإشعار: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedClient.value && { label: `العميل: ${((props.clients ?? []).map(c => ({ title: c.name, value: c.id })) as any[]).find(o => (o?.value ?? o) == selectedClient.value)?.title ?? selectedClient.value}`, clear: () => { selectedClient.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Credit Notes')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="إشعارات الائتمان"
      icon="tabler-receipt-refund"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/credit-notes/create')"
        >
          إنشاء إشعار ائتمان
        </VBtn>

      </template>
    </AppPageHeader>

    <VRow>
      <!-- Statistics Cards -->
      <VCol
        v-if="stats"
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  إجمالي إشعارات الائتمان
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total || 0 }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-file-invoice"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Credit Notes Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة إشعارات الائتمان"
          :chips="filterChips"
          @reset="resetCreditNotesFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن إشعار ائتمان..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن إشعار ائتمان..."
                prepend-inner-icon="tabler-search"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>
          <template #filters>
              <AppSelect
                v-if="statusOptions"
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedStatus"
                :items="statusOptions"
                placeholder="حالة الإشعار"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                v-if="clients"
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedClient"
                :items="clients.map(c => ({ title: c.name, value: c.id }))"
                placeholder="العميل"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>

            <div
              v-if="showMobileCards"
              class="cn-mobile-stack"
            >
              <template v-if="creditNotesList.length">
                <VCard
                  v-for="item in creditNotesList"
                  :key="item.id"
                  variant="outlined"
                  class="cn-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/credit-notes/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.credit_note_number || `CN-${item.id}` }}
                      </Link>
                      <VChip
                        :color="item.status_color"
                        size="small"
                        label
                        class="flex-shrink-0"
                      >
                        {{ item.status_label || item.status }}
                      </VChip>
                    </div>
                    <div class="text-body-2 font-weight-medium mb-1">
                      {{ item.client_name || '—' }}
                    </div>
                    <div class="text-caption text-medium-emphasis mb-2">
                      <template v-if="item.invoice_id">
                        <Link
                          :href="`/finance/invoices/${item.invoice_id}`"
                          class="text-primary text-decoration-none"
                        >
                          {{ item.invoice_number || '—' }}
                        </Link>
                      </template>
                      <span v-else>—</span>
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mb-1">
                      {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ item.issue_date ? formatDate(item.issue_date) : '—' }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/credit-notes/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="['draft', 'pending'].includes(item.status) && canEdit"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/credit-notes/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="['draft', 'pending'].includes(item.status) && canDelete"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="confirmDelete(item)"
                      >
                        حذف
                      </VBtn>
                    </div>
                  </VCardText>
                </VCard>
              </template>
              <DsEmptyState
                v-else
                compact
                title="لا توجد إشعارات دائنة"
                :description="emptyCreditNotesDescription"
                icon="tabler-file-minus"
              >
                <VBtn
                  v-if="hasCreditNotesFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetCreditNotesFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/credit-notes/create')"
                >
                  إنشاء إشعار دائن
                </VBtn>
              </DsEmptyState>
              <div
                v-if="creditNotesList.length && creditNotesTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="creditNotesTotalPages"
                  @update:model-value="goToCreditNotesPage"
                />
              </div>
            </div>

            <!-- Data Table -->
            <VDataTableServer
              v-else
              :page="page + 1" @update:page="(v: number) => page = v - 1"
              v-model:items-per-page="itemsPerPage"
              :sort-by="[{ key: sortBy, order: orderBy }]"
              must-sort
              :headers="headers"
              :items="creditNotesList"
              :items-length="totalCreditNotes"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.credit_note_number="{ item }">
                <Link
                  :href="`/finance/credit-notes/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.credit_note_number || `CN-${item.id}` }}
                </Link>
              </template>

              <template #item.invoice_number="{ item }">
                <Link
                  v-if="item.invoice_id"
                  :href="`/finance/invoices/${item.invoice_id}`"
                  class="text-primary"
                >
                  {{ item.invoice_number || '-' }}
                </Link>
                <span v-else>-</span>
              </template>

              <template #item.amount="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                </span>
              </template>

              <template #item.status="{ item }">
                <VChip
                  :color="item.status_color"
                  size="small"
                  label
                >
                  {{ item.status_label || item.status }}
                </VChip>
              </template>

              <template #item.issue_date="{ item }">
                {{ item.issue_date ? formatDate(item.issue_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/credit-notes/${item.id}`"
                  :edit-url="['draft', 'pending'].includes(item.status) && canEdit ? `/finance/credit-notes/${item.id}/edit` : undefined"
                  :show-delete-button="['draft', 'pending'].includes(item.status) && canDelete"
                  external-confirm
                  @delete="confirmDelete(item)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد إشعارات دائنة"
                  :description="emptyCreditNotesDescription"
                  icon="tabler-file-minus"
                >
                  <VBtn
                    v-if="hasCreditNotesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetCreditNotesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/credit-notes/create')"
                  >
                    إنشاء إشعار دائن
                  </VBtn>
                </DsEmptyState>
              </template>
            </VDataTableServer>
        </DsTableCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.cn-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
