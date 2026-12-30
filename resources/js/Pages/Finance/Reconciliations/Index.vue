<script setup lang="ts">
import { usePermission } from '@/composables/usePermission'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'

const canCreate = usePermission().hasPermission('finance.reconciliations.create')
const props = defineProps<{
  reconciliations: any
  stats: {
    total_reconciliations: number
    pending: number
    reconciled: number
    needs_adjustment: number
  }
  filters: {
    type?: string
    status?: string
    date_from?: string
    date_to?: string
    sort?: string
    direction?: string
  }
}>()

const { t } = useI18n()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'نوع التسوية', key: 'reconciliation_type', sortable: true },
  { title: 'التاريخ', key: 'reconciliation_date', sortable: true },
  { title: 'الرصيد النظامي', key: 'system_balance', sortable: true },
  { title: 'الرصيد الفعلي', key: 'actual_balance', sortable: true },
  { title: 'الفرق', key: 'difference', sortable: true },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const selectedType = ref(props.filters?.type || '')
const selectedStatus = ref(props.filters?.status || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.reconciliations?.per_page || 15)
const page = ref((props.reconciliations?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'reconciliation_date')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.reconciliations?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const reconciliationsList = computed(() => {
  if (!props.reconciliations?.data)
    return []
  return props.reconciliations.data.map((reconciliation: any) => ({
    ...reconciliation,
    status_color: getStatusColor(reconciliation.status),
    status_label: getStatusLabel(reconciliation.status),
  }))
})

const totalReconciliations = computed(() => {
  return props.reconciliations?.total || 0
})

const reconTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalReconciliations.value / per))
})

function getReconciliationTypeLabel(type: string) {
  const labels: Record<string, string> = {
    Bank: 'بنكي',
    Client: 'عميل',
    Vendor: 'مورد',
  }
  return labels[type] || type || '—'
}

function goToReconPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/reconciliations', {
    type: selectedType.value || undefined,
    status: selectedStatus.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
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

  router.get('/finance/reconciliations', {
    type: selectedType.value || undefined,
    status: selectedStatus.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
    sort: sortBy.value,
    direction: orderBy.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const typeOptions = [
  { title: 'الكل', value: '' },
  { title: 'بنكي', value: 'Bank' },
  { title: 'عميل', value: 'Client' },
  { title: 'مورد', value: 'Vendor' },
]

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'Pending' },
  { title: 'مصالحة', value: 'Reconciled' },
  { title: 'يحتاج تعديل', value: 'Adjustments Needed' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    'Pending': 'warning',
    'Reconciled': 'success',
    'Adjustments Needed': 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    'Pending': 'قيد الانتظار',
    'Reconciled': 'مصالحة',
    'Adjustments Needed': 'يحتاج تعديل',
  }
  return labels[status] || 'غير محدد'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const hasReconciliationsFilters = computed(() =>
  !!(selectedType.value || selectedStatus.value || dateFrom.value || dateTo.value),
)

function resetReconciliationsFilters() {
  selectedType.value = ''
  selectedStatus.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 0
  router.get('/finance/reconciliations', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyReconciliationsDescription = computed(() =>
  hasReconciliationsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع النطاق الزمني أو مسح المرشحات لإظهار كل التسويات.'
    : 'لم تُسجَّل أي تسويات بعد. يمكنك إضافة أول تسوية ومتابعة الفروقات من هذه القائمة.',
)
const reload = () => updateOptions({ page: 0, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  selectedType.value && { label: `نوع التسوية: ${(typeOptions as any[]).find(o => (o?.value ?? o) == selectedType.value)?.title ?? selectedType.value}`, clear: () => { selectedType.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  dateFrom.value && { label: `من: ${dateFrom.value}`, clear: () => { dateFrom.value = ''; reload() } },
  dateTo.value && { label: `إلى: ${dateTo.value}`, clear: () => { dateTo.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Bank Reconciliation')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="التسويات"
      icon="tabler-scale"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/reconciliations/create')"
        >
          إضافة تسوية
        </VBtn>

      </template>
    </AppPageHeader>

    <VRow>
      <!-- Statistics Cards -->
      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  إجمالي التسويات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total_reconciliations }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-adjustments"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  قيد الانتظار
                </p>
                <h3 class="text-h5 font-weight-bold text-warning">
                  {{ stats.pending }}
                </h3>
              </div>
              <VAvatar
                color="warning"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-clock"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  مصالحة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.reconciled }}
                </h3>
              </div>
              <VAvatar
                color="success"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-check"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  يحتاج تعديل
                </p>
                <h3 class="text-h5 font-weight-bold text-error">
                  {{ stats.needs_adjustment }}
                </h3>
              </div>
              <VAvatar
                color="error"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-alert-circle"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Reconciliations Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة التسويات"
          :chips="filterChips"
          @reset="resetReconciliationsFilters"
        >
          <template #filters>
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedType"
                :items="typeOptions"
                placeholder="نوع التسوية"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedStatus"
                :items="statusOptions"
                placeholder="الحالة"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppDateTimePicker
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="dateFrom"
                label="من تاريخ"
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppDateTimePicker
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="dateTo"
                label="إلى تاريخ"
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>

            <div
              v-if="showMobileCards"
              class="recon-mobile-stack"
            >
              <template v-if="reconciliationsList.length">
                <VCard
                  v-for="item in reconciliationsList"
                  :key="item.id"
                  variant="outlined"
                  class="recon-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <span class="text-body-1 font-weight-bold">{{ getReconciliationTypeLabel(item.reconciliation_type) }}</span>
                      <VChip
                        :color="item.status_color"
                        size="small"
                        label
                        class="flex-shrink-0"
                      >
                        {{ item.status_label }}
                      </VChip>
                    </div>
                    <div class="text-caption text-medium-emphasis mb-3">
                      {{ formatDate(item.reconciliation_date) }}
                    </div>
                    <div class="text-body-2 mb-1">
                      نظام: {{ formatCurrency(item.system_balance || 0) }}
                    </div>
                    <div class="text-body-2 mb-1">
                      فعلي: {{ formatCurrency(item.actual_balance || 0) }}
                    </div>
                    <div
                      class="text-body-2 font-weight-medium"
                      :class="Math.abs(item.difference || 0) > 0.01 ? 'text-error' : 'text-success'"
                    >
                      فرق: {{ formatCurrency(item.difference || 0) }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/reconciliations/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                    </div>
                  </VCardText>
                </VCard>
              </template>
              <DsEmptyState
                v-else
                compact
                title="لا توجد تسويات"
                :description="emptyReconciliationsDescription"
                icon="tabler-adjustments-off"
              >
                <VBtn
                  v-if="hasReconciliationsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetReconciliationsFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/reconciliations/create')"
                >
                  إضافة تسوية
                </VBtn>
              </DsEmptyState>
              <div
                v-if="reconciliationsList.length && reconTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="reconTotalPages"
                  @update:model-value="goToReconPage"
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
              :items="reconciliationsList"
              :items-length="totalReconciliations"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.reconciliation_date="{ item }">
                {{ formatDate(item.reconciliation_date) }}
              </template>

              <template #item.system_balance="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.system_balance || 0) }}
                </span>
              </template>

              <template #item.actual_balance="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.actual_balance || 0) }}
                </span>
              </template>

              <template #item.difference="{ item }">
                <span
                  class="font-weight-medium"
                  :class="Math.abs(item.difference || 0) > 0.01 ? 'text-error' : 'text-success'"
                >
                  {{ formatCurrency(item.difference || 0) }}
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

              <template #item.actions="{ item }">
                <AppCrudActions
                  :show-url="`/finance/reconciliations/${item.id}`"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد تسويات"
                  :description="emptyReconciliationsDescription"
                  icon="tabler-adjustments-off"
                >
                  <VBtn
                    v-if="hasReconciliationsFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetReconciliationsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/reconciliations/create')"
                  >
                    إضافة تسوية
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
.recon-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
