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
  periods: any
  stats: {
    total_periods: number
    open_periods: number
    closed_periods: number
    current_period: any
    years: Array<number>
  }
  filters: {
    year?: number
    status?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.fiscal_periods.create',
    edit: 'finance.fiscal_periods.edit',
    delete: 'finance.fiscal_periods.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'اسم الفترة', key: 'period_name', sortable: true },
  { title: 'السنة المالية', key: 'fiscal_year', sortable: true },
  { title: 'رقم الفترة', key: 'period_number', sortable: true },
  { title: 'تاريخ البداية', key: 'start_date', sortable: true },
  { title: 'تاريخ النهاية', key: 'end_date', sortable: true },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const selectedYear = ref(props.filters?.year || '')
const selectedStatus = ref(props.filters?.status || '')
const itemsPerPage = ref(props.periods?.per_page || 15)
const page = ref((props.periods?.current_page || 1) - 1)
// VDataTableServer expects sortBy to be an array of { key, order }
const sortBy = ref<Array<{ key: string; order: 'asc' | 'desc' }>>([
  { key: props.filters?.sort || 'fiscal_year', order: (props.filters?.direction || 'desc') as 'asc' | 'desc' },
])

watch(() => props.periods?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const periodsList = computed(() => {
  if (!props.periods?.data)
    return []
  return props.periods.data.map((period: any) => ({
    ...period,
    status_color: getStatusColor(period.status),
    status_label: getStatusLabel(period.status),
  }))
})

const totalPeriods = computed(() => {
  return props.periods?.total || 0
})

const fiscalTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalPeriods.value / per))
})

function goToFiscalPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  const sort = sortBy.value[0]
  router.get('/finance/fiscal-periods', {
    year: selectedYear.value || undefined,
    status: selectedStatus.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
    sort: sort?.key,
    direction: sort?.order,
  }, { preserveState: true, preserveScroll: true })
}

function updateOptions(options: any) {
  if (options.sortBy && options.sortBy.length > 0)
    sortBy.value = options.sortBy.map((s: { key: string; order: string }) => ({ key: s.key, order: s.order as 'asc' | 'desc' }))

  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  const sort = sortBy.value[0]
  router.get('/finance/fiscal-periods', {
    year: selectedYear.value || undefined,
    status: selectedStatus.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
    sort: sort?.key,
    direction: sort?.order,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مفتوحة', value: 'Open' },
  { title: 'مغلقة', value: 'Closed' },
]

const yearOptions = computed(() => {
  return props.stats.years.map(year => ({ title: year.toString(), value: year }))
})

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    Open: 'success',
    Closed: 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    Open: 'مفتوحة',
    Closed: 'مغلقة',
  }
  return labels[status] || 'غير محدد'
}

async function deletePeriod(periodId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الفترة المالية؟')) {
    router.delete(`/finance/fiscal-periods/${periodId}`, {
      preserveScroll: true,
    })
  }
}

const hasFiscalPeriodsFilters = computed(() =>
  !!(selectedYear.value || selectedStatus.value),
)

function resetFiscalPeriodsFilters() {
  selectedYear.value = ''
  selectedStatus.value = ''
  page.value = 0
  const sort = sortBy.value[0]
  router.get('/finance/fiscal-periods', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sort?.key,
    direction: sort?.order,
  }, { preserveState: true, preserveScroll: true })
}

const emptyFiscalPeriodsDescription = computed(() =>
  hasFiscalPeriodsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الفترات المالية.'
    : 'لم تُعرَّف أي فترات مالية بعد. يمكنك إضافة أول فترة ومتابعة إغلاقها وفتحها من هذه القائمة.',
)
</script>

<template>
  <Head :title="t('Fiscal Periods')" />

  <div class="index-page-layout" dir="rtl">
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
                  إجمالي الفترات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total_periods }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-calendar"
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
                  مفتوحة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.open_periods }}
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
                  مغلقة
                </p>
                <h3 class="text-h5 font-weight-bold text-error">
                  {{ stats.closed_periods }}
                </h3>
              </div>
              <VAvatar
                color="error"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-lock"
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
                  الفترة الحالية
                </p>
                <h3 class="text-h6 font-weight-bold">
                  {{ stats.current_period?.period_name || 'لا توجد' }}
                </h3>
              </div>
              <VAvatar
                color="info"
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

      <!-- Periods Table -->
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>قائمة الفترات المالية</span>
            <VBtn
              v-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="$inertia.visit('/finance/fiscal-periods/create')"
            >
              إضافة فترة مالية
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="4"
              >
                <AppSelect
                  v-model="selectedYear"
                  :items="yearOptions"
                  placeholder="السنة المالية"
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
            </VRow>

            <div
              v-if="showMobileCards"
              class="fiscal-mobile-stack"
            >
              <template v-if="periodsList.length">
                <VCard
                  v-for="item in periodsList"
                  :key="item.id"
                  variant="outlined"
                  class="fiscal-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/fiscal-periods/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none min-width-0"
                      >
                        {{ item.period_name }}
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
                    <div class="text-caption text-medium-emphasis mb-2">
                      سنة {{ item.fiscal_year }} · فترة {{ item.period_number }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      {{ formatDate(item.start_date) }}
                      –
                      {{ formatDate(item.end_date) }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/fiscal-periods/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/fiscal-periods/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canEdit && item.status === 'Open'"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deletePeriod(item.id)"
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
                title="لا توجد فترات مالية"
                :description="emptyFiscalPeriodsDescription"
                icon="tabler-calendar-off"
              >
                <VBtn
                  v-if="hasFiscalPeriodsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetFiscalPeriodsFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/fiscal-periods/create')"
                >
                  إضافة فترة مالية
                </VBtn>
              </DsEmptyState>
              <div
                v-if="periodsList.length && fiscalTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="fiscalTotalPages"
                  @update:model-value="goToFiscalPage"
                />
              </div>
            </div>

            <!-- Data Table -->
            <VDataTableServer
              v-else
              :page="page + 1" @update:page="(v: number) => page = v - 1"
              v-model:items-per-page="itemsPerPage"
              v-model:sort-by="sortBy"
              :headers="headers"
              :items="periodsList"
              :items-length="totalPeriods"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.period_name="{ item }">
                <Link
                  :href="`/finance/fiscal-periods/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.period_name }}
                </Link>
              </template>

              <template #item.start_date="{ item }">
                {{ formatDate(item.start_date) }}
              </template>

              <template #item.end_date="{ item }">
                {{ formatDate(item.end_date) }}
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
                <div class="d-flex gap-2">
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/fiscal-periods/${item.id}`)"
                  >
                    <VIcon icon="tabler-eye" />
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/fiscal-periods/${item.id}/edit`)"
                  >
                    <VIcon icon="tabler-edit" />
                  </VBtn>
                  <VBtn
                    v-if="canEdit && item.status === 'Open'"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deletePeriod(item.id)"
                  >
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد فترات مالية"
                  :description="emptyFiscalPeriodsDescription"
                  icon="tabler-calendar-off"
                >
                  <VBtn
                    v-if="hasFiscalPeriodsFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetFiscalPeriodsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/fiscal-periods/create')"
                  >
                    إضافة فترة مالية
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
.fiscal-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
