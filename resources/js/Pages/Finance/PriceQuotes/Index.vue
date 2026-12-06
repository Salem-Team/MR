<script setup lang="ts">
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  quotes: any
  stats?: {
    total: number
    draft: number
    sent: number
    accepted: number
    rejected: number
    expired: number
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
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.price_quotes.create',
    edit: 'finance.price_quotes.edit',
    delete: 'finance.price_quotes.delete',
  },
  () => props.can,
)
const { showConfirmDelete, showAlert } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم العرض', key: 'quote_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ العرض', key: 'quote_date', sortable: true },
  { title: 'الانتهاء', key: 'expiry_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const itemsPerPage = ref(props.quotes?.per_page || 15)
const page = ref((props.quotes?.current_page || 1) - 1)
const sortBy = ref<{ key: string; order: 'asc' | 'desc' }[]>([
  { key: props.filters?.sort || 'created_at', order: (props.filters?.direction || 'desc') as 'asc' | 'desc' },
])

watch(() => props.quotes?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const quotesList = computed(() => {
  if (!props.quotes?.data)
    return []
  return props.quotes.data.map((q: any) => ({
    ...q,
    amount: q.total ?? q.amount ?? 0,
    status_color: getStatusColor(q.status),
    status_label: getStatusLabel(q.status),
  }))
})

const totalQuotes = computed(() => props.quotes?.total || 0)

const quotesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalQuotes.value / per))
})

function goToPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'
  router.get('/finance/price-quotes', {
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

  router.get('/finance/price-quotes', {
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
  { title: 'مقبولة', value: 'accepted' },
  { title: 'مرفوضة', value: 'rejected' },
  { title: 'منتهية', value: 'expired' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    accepted: 'success',
    rejected: 'error',
    expired: 'default',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    sent: 'مرسلة',
    accepted: 'مقبولة',
    rejected: 'مرفوضة',
    expired: 'منتهية',
  }
  return labels[status] || 'غير محدد'
}

async function confirmDelete(item: { id: number; quote_number: string }) {
  if (!(await showConfirmDelete(`حذف عرض السعر ${item.quote_number}؟`)))
    return
  router.delete(`/finance/price-quotes/${item.id}`, {
    preserveScroll: true,
    onError: (errors: any) => {
      if (errors?.message)
        showAlert(errors.message, 'error')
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

const hasQuotesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedClient.value),
)

function resetQuotesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  page.value = 0
  const sortKey = sortBy.value[0]?.key || 'created_at'
  const sortOrder = sortBy.value[0]?.order || 'desc'
  router.get('/finance/price-quotes', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortKey,
    direction: sortOrder,
  }, { preserveState: true, preserveScroll: true })
}

const emptyQuotesDescription = computed(() =>
  hasQuotesFilters.value
    ? 'لا توجد عروض أسعار تطابق المرشحات. جرّب مسح البحث أو تغيير الحالة أو العميل.'
    : 'لا توجد عروض أسعار بعد. أنشئ أول عرض لمشاركته مع العميل ومتابعة القبول أو الرفض.',
)
</script>

<template>
  <Head title="عروض الأسعار" />

  <div
    class="index-page-layout"
    dir="rtl"
  >
    <VRow>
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
                  إجمالي العروض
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

      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-3">
            <div>
              <div class="text-h6 font-weight-bold">
                عروض الأسعار (عرض سعر تفصيلي)
              </div>
              <div class="text-caption text-medium-emphasis">
                دمج التقديرات والمقترحات — جدول بنود وضرائب اختيارية
              </div>
            </div>
            <VBtn
              v-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/finance/price-quotes/create')"
            >
              إنشاء عرض سعر
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model="search"
                  placeholder="بحث برقم العرض أو العميل..."
                  prepend-inner-icon="tabler-search"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                />
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  placeholder="الحالة"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                />
              </VCol>
              <VCol
                v-if="clients"
                cols="12"
                md="4"
              >
                <AppSelect
                  v-model="selectedClient"
                  :items="clients.map(c => ({ title: c.name, value: c.id }))"
                  placeholder="العميل"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy })"
                />
              </VCol>
            </VRow>

            <div
              v-if="showMobileCards"
              class="pq-mobile-stack"
            >
              <template v-if="quotesList.length">
                <VCard
                  v-for="item in quotesList"
                  :key="item.id"
                  variant="outlined"
                  class="pq-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/price-quotes/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.quote_number }}
                      </Link>
                      <VChip
                        :color="item.status_color"
                        size="small"
                        label
                        class="flex-shrink-0"
                      >
                        {{ item.status_label }}
                      </VChip>
                    </div>
                    <div class="text-body-2 font-weight-medium mb-2">
                      {{ item.client_name || '—' }}
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mb-2">
                      {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      <span>العرض: {{ item.quote_date ? formatDate(item.quote_date) : '—' }}</span>
                      <span class="mx-1">·</span>
                      <span>انتهاء: {{ item.expiry_date ? formatDate(item.expiry_date) : '—' }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 pq-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/price-quotes/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit && ['draft', 'sent'].includes(item.status)"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/price-quotes/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete && ['draft', 'sent'].includes(item.status)"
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
                title="لا توجد عروض أسعار"
                :description="emptyQuotesDescription"
                icon="tabler-file-dollar"
              >
                <VBtn
                  v-if="hasQuotesFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetQuotesFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/price-quotes/create')"
                >
                  إنشاء عرض سعر
                </VBtn>
              </DsEmptyState>
              <div
                v-if="quotesList.length && quotesTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <VPagination
                  :model-value="page + 1"
                  :length="quotesTotalPages"
                  :total-visible="5"
                  rounded="circle"
                  @update:model-value="goToPage"
                />
              </div>
            </div>

            <VDataTableServer
              v-else
              v-model:page="page"
              v-model:items-per-page="itemsPerPage"
              v-model:sort-by="sortBy"
              :headers="headers"
              :items="quotesList"
              :items-length="totalQuotes"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.quote_number="{ item }">
                <Link
                  :href="`/finance/price-quotes/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.quote_number }}
                </Link>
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
                  {{ item.status_label }}
                </VChip>
              </template>

              <template #item.quote_date="{ item }">
                {{ item.quote_date ? formatDate(item.quote_date) : '-' }}
              </template>

              <template #item.expiry_date="{ item }">
                {{ item.expiry_date ? formatDate(item.expiry_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <div class="d-flex gap-2">
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    @click="router.visit(`/finance/price-quotes/${item.id}`)"
                  >
                    <VIcon icon="tabler-eye" />
                  </VBtn>
                  <VBtn
                    v-if="canEdit && ['draft', 'sent'].includes(item.status)"
                    icon
                    size="small"
                    variant="text"
                    @click="router.visit(`/finance/price-quotes/${item.id}/edit`)"
                  >
                    <VIcon icon="tabler-edit" />
                  </VBtn>
                  <VBtn
                    v-if="canDelete && ['draft', 'sent'].includes(item.status)"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="confirmDelete(item)"
                  >
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد عروض أسعار"
                  :description="emptyQuotesDescription"
                  icon="tabler-file-dollar"
                >
                  <VBtn
                    v-if="hasQuotesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetQuotesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/price-quotes/create')"
                  >
                    إنشاء عرض سعر
                  </VBtn>
                </DsEmptyState>
              </template>
            </VDataTableServer>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.pq-mobile-card {
  border-radius: 12px;
}
.pq-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
