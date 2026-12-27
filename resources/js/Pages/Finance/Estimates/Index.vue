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
  estimates: any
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
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.estimates.create',
    edit: 'finance.estimates.edit',
    delete: 'finance.estimates.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete, showAlert } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم التقدير', key: 'estimate_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ التقدير', key: 'estimate_date', sortable: true },
  { title: 'تاريخ الانتهاء', key: 'expiry_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const itemsPerPage = ref(props.estimates?.per_page || 15)
const page = ref((props.estimates?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.estimates?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const estimatesList = computed(() => {
  if (!props.estimates?.data)
    return []
  return props.estimates.data.map((estimate: any) => ({
    ...estimate,
    status_color: getStatusColor(estimate.status),
    status_label: getStatusLabel(estimate.status),
  }))
})

const totalEstimates = computed(() => {
  return props.estimates?.total || 0
})

const estimatesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalEstimates.value / per))
})

function goToEstimatesPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/estimates', {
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

  router.get('/finance/estimates', {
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

async function confirmDelete(item: { id: number; estimate_number: string }) {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف التقدير ${item.estimate_number}؟`)))
    return
  router.delete(`/finance/estimates/${item.id}`, {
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

const hasEstimatesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedClient.value),
)

function resetEstimatesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  page.value = 0
  router.get('/finance/estimates', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyEstimatesDescription = computed(() =>
  hasEstimatesFilters.value
    ? 'لا توجد تقديرات تطابق المرشحات الحالية. جرّب مسحها أو توسيع البحث.'
    : 'لا توجد تقديرات مالية بعد. أنشئ أول تقديراً لمشاركته مع العميل ومتابعة حالته.',
)
const reload = () => updateOptions({ page: 0, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `حالة التقدير: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedClient.value && { label: `العميل: ${((props.clients ?? []).map(c => ({ title: c.name, value: c.id })) as any[]).find(o => (o?.value ?? o) == selectedClient.value)?.title ?? selectedClient.value}`, clear: () => { selectedClient.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Estimates')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="التقديرات"
      icon="tabler-calculator"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/estimates/create')"
        >
          إنشاء تقدير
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
                  إجمالي التقديرات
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
                  icon="tabler-file-estimate"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Estimates Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة التقديرات"
          :chips="filterChips"
          @reset="resetEstimatesFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن تقدير..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن تقدير..."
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
                placeholder="حالة التقدير"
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
              class="est-mobile-stack"
            >
              <template v-if="estimatesList.length">
                <VCard
                  v-for="item in estimatesList"
                  :key="item.id"
                  variant="outlined"
                  class="est-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/estimates/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.estimate_number || `EST-${item.id}` }}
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
                    <div class="text-body-2 font-weight-medium mb-2">
                      {{ item.client_name || '—' }}
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mb-2">
                      {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      <span>التقدير: {{ item.estimate_date ? formatDate(item.estimate_date) : '—' }}</span>
                      <span class="mx-1">·</span>
                      <span>انتهاء: {{ item.expiry_date ? formatDate(item.expiry_date) : '—' }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/estimates/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit && ['draft', 'sent'].includes(item.status)"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/estimates/${item.id}/edit`)"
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
                title="لا توجد تقديرات"
                :description="emptyEstimatesDescription"
                icon="tabler-calculator-off"
              >
                <VBtn
                  v-if="hasEstimatesFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetEstimatesFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/estimates/create')"
                >
                  إنشاء تقدير
                </VBtn>
              </DsEmptyState>
              <div
                v-if="estimatesList.length && estimatesTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="estimatesTotalPages"
                  @update:model-value="goToEstimatesPage"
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
              :items="estimatesList"
              :items-length="totalEstimates"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.estimate_number="{ item }">
                <Link
                  :href="`/finance/estimates/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.estimate_number || `EST-${item.id}` }}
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
                  {{ item.status_label || item.status }}
                </VChip>
              </template>

              <template #item.estimate_date="{ item }">
                {{ item.estimate_date ? formatDate(item.estimate_date) : '-' }}
              </template>

              <template #item.expiry_date="{ item }">
                {{ item.expiry_date ? formatDate(item.expiry_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/estimates/${item.id}`"
                  :edit-url="canEdit && ['draft', 'sent'].includes(item.status) ? `/finance/estimates/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete && ['draft', 'sent'].includes(item.status)"
                  external-confirm
                  @delete="confirmDelete(item)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد تقديرات"
                  :description="emptyEstimatesDescription"
                  icon="tabler-calculator-off"
                >
                  <VBtn
                    v-if="hasEstimatesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetEstimatesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/estimates/create')"
                  >
                    إنشاء تقدير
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
.est-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
