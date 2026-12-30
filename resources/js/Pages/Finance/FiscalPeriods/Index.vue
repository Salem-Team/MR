<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { money as formatCurrency } from '@/components/finance/overviewFormat'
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
  can?: { create?: boolean; edit?: boolean; delete?: boolean; close?: boolean; undo_close?: boolean }
  years: Array<{
    fiscal_year: number
    start_date: string
    end_date: string
    revenue: number
    expenses: number
    net_income: number
    closing_entry: { id: number; entry_number: string } | null
    can_close: boolean
    can_undo: boolean
  }>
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
const { showConfirm, showConfirmDelete } = useDialog()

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
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref<Array<{ key: string; order: 'asc' | 'desc' }>>([
  { key: typeof props.filters?.sort === 'string' ? props.filters.sort : 'fiscal_year', order: (props.filters?.direction || 'desc') as 'asc' | 'desc' },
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

async function closeYear(year: { fiscal_year: number; net_income: number }) {
  const ok = await showConfirm({
    title: `إقفال السنة المالية ${year.fiscal_year}`,
    message: `سيُرحَّل صافي النتيجة (${formatCurrency(year.net_income)}) إلى الأرباح المرحلة، وتُغلق كل فترات السنة على الجميع. هل أنت متأكد؟`,
    confirmText: 'إقفال السنة',
    variant: 'warning',
  })
  if (ok)
    router.post(`/finance/fiscal-years/${year.fiscal_year}/close`, {}, { preserveScroll: true })
}

async function undoYearClose(year: number) {
  const ok = await showConfirm({
    title: `إلغاء إقفال السنة المالية ${year}`,
    message: 'سيُعكس قيد الإقفال بنفس تاريخه. الفترات تبقى مغلقة حتى تعيد فتح ما تحتاجه منها. هل أنت متأكد؟',
    confirmText: 'إلغاء الإقفال',
    variant: 'warning',
  })
  if (ok)
    router.post(`/finance/fiscal-years/${year}/undo-close`, {}, { preserveScroll: true })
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
const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: sortBy.value as any })

const filterChips = computed(() => [
  selectedYear.value && { label: `السنة المالية: ${(yearOptions.value as any[]).find(o => (o?.value ?? o) == selectedYear.value)?.title ?? selectedYear.value}`, clear: () => { selectedYear.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Fiscal Periods')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="الفترات المالية"
      icon="tabler-calendar"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/fiscal-periods/create')"
        >
          إضافة فترة مالية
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

      <VCol
        v-if="years.length"
        cols="12"
      >
        <VCard>
          <VCardTitle>الحسابات الختامية</VCardTitle>
          <VCardSubtitle>نتيجة كل سنة مالية وإقفالها في الأرباح المرحلة</VCardSubtitle>
          <VTable class="mt-2">
            <thead>
              <tr>
                <th>السنة المالية</th>
                <th>الإيرادات</th>
                <th>المصروفات</th>
                <th>صافي النتيجة</th>
                <th>الإجراءات</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="year in years"
                :key="year.fiscal_year"
              >
                <td>
                  <div class="d-flex align-center gap-2 font-weight-medium">
                    {{ year.fiscal_year }}
                    <VChip
                      :color="year.closing_entry ? 'error' : 'success'"
                      size="x-small"
                      label
                    >
                      {{ year.closing_entry ? 'مقفلة' : 'غير مقفلة' }}
                    </VChip>
                  </div>
                  <div class="text-caption text-medium-emphasis text-no-wrap">
                    {{ formatDate(year.start_date) }} – {{ formatDate(year.end_date) }}
                  </div>
                </td>
                <td class="text-no-wrap">
                  {{ formatCurrency(year.revenue) }}
                </td>
                <td class="text-no-wrap">
                  {{ formatCurrency(year.expenses) }}
                </td>
                <td
                  class="text-no-wrap font-weight-medium"
                  :class="year.net_income < 0 ? 'text-error' : 'text-success'"
                >
                  {{ formatCurrency(year.net_income) }}
                </td>
                <td>
                  <div class="d-flex flex-wrap gap-2 py-2">
                    <VBtn
                      v-if="year.can_close"
                      size="small"
                      color="error"
                      variant="tonal"
                      prepend-icon="tabler-lock"
                      @click="closeYear(year)"
                    >
                      إقفال السنة
                    </VBtn>
                    <VBtn
                      v-if="year.closing_entry"
                      size="small"
                      variant="tonal"
                      prepend-icon="tabler-file-text"
                      @click="router.visit(`/finance/journal-entries/${year.closing_entry.id}`)"
                    >
                      قيد الإقفال
                    </VBtn>
                    <VBtn
                      v-if="year.can_undo && can?.undo_close"
                      size="small"
                      color="warning"
                      variant="tonal"
                      prepend-icon="tabler-lock-open"
                      @click="undoYearClose(year.fiscal_year)"
                    >
                      إلغاء الإقفال
                    </VBtn>
                  </div>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>
      </VCol>

      <!-- Periods Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة الفترات المالية"
          :chips="filterChips"
          @reset="resetFiscalPeriodsFilters"
        >
          <template #filters>
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedYear"
                :items="yearOptions"
                placeholder="السنة المالية"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy })"
              />
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedStatus"
                :items="statusOptions"
                placeholder="الحالة"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy })"
              />
          </template>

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
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/fiscal-periods/${item.id}`"
                  :edit-url="canEdit ? `/finance/fiscal-periods/${item.id}/edit` : undefined"
                  :show-delete-button="canEdit && item.status === 'Open'"
                  external-confirm
                  @delete="deletePeriod(item.id)"
                />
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
        </DsTableCard>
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
