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
  expenses: any
  stats: {
    total: number
    pending: number
    approved: number
    rejected: number
    reimbursed: number
    total_amount: number
    pending_amount: number
    approved_amount: number
    reimbursed_amount: number
  }
  categories: Array<string>
  employees: Array<string>
  filters: {
    search?: string
    status?: string
    category?: string
    employee?: string
    date_from?: string
    date_to?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.petty_cash.create',
    edit: 'finance.petty_cash.edit',
    delete: 'finance.petty_cash.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم المصروف', key: 'expense_number', sortable: true },
  { title: 'التاريخ', key: 'expense_date', sortable: true },
  { title: 'الموظف', key: 'employee_name', sortable: true },
  { title: 'الفئة', key: 'category', sortable: true },
  { title: 'الوصف', key: 'description', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedCategory = ref(props.filters?.category || '')
const selectedEmployee = ref(props.filters?.employee || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.expenses?.per_page || 15)
const page = ref((props.expenses?.current_page || 1) - 1)
const sortBy = ref(props.filters?.sort || 'expense_date')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.expenses?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const expensesList = computed(() => {
  if (!props.expenses?.data)
    return []
  return props.expenses.data
})

const totalExpenses = computed(() => {
  return props.expenses?.total || 0
})

const pettyTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalExpenses.value / per))
})

function goToPettyPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/petty-cash', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    category: selectedCategory.value || undefined,
    employee: selectedEmployee.value || undefined,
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

  router.get('/finance/petty-cash', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    category: selectedCategory.value || undefined,
    employee: selectedEmployee.value || undefined,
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

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
  { title: 'مسدد', value: 'reimbursed' },
]

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

async function deleteExpense(expenseId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المصروف؟')) {
    router.delete(`/finance/petty-cash/${expenseId}`, {
      preserveScroll: true,
    })
  }
}

const hasPettyFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedCategory.value
    || selectedEmployee.value || dateFrom.value || dateTo.value),
)

function resetPettyFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedCategory.value = ''
  selectedEmployee.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 0
  router.get('/finance/petty-cash', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyPettyDescription = computed(() =>
  hasPettyFilters.value
    ? 'لا توجد نثريات تطابق المرشحات الحالية. جرّب مسحها أو توسيع نطاق التاريخ.'
    : 'لا توجد مصروفات نثرية مسجّلة بعد. سجّل أول عملية لمتابعة الموافقات والتسوية.',
)
</script>

<template>
  <Head :title="t('Petty Cash')" />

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
                  إجمالي النثريات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-wallet"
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
                  إجمالي المبلغ
                </p>
                <h3 class="text-h5 font-weight-bold text-primary">
                  {{ formatCurrency(stats.total_amount) }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-currency-dollar"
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
                  مسدد
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.reimbursed }}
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

      <!-- Expenses Table -->
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>قائمة النثريات</span>
            <VBtn
              v-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="$inertia.visit('/finance/petty-cash/create')"
            >
              إضافة نثرية
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="3"
              >
                <AppTextField
                  v-model="search"
                  placeholder="ابحث عن نثرية..."
                  prepend-inner-icon="tabler-search"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  placeholder="الحالة"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedCategory"
                  :items="categories.map(c => ({ title: c, value: c }))"
                  placeholder="الفئة"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedEmployee"
                  :items="employees.map(e => ({ title: e, value: e }))"
                  placeholder="الموظف"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateFrom"
                  label="من تاريخ"
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateTo"
                  label="إلى تاريخ"
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
            </VRow>

            <div
              v-if="showMobileCards"
              class="petty-mobile-stack"
            >
              <template v-if="expensesList.length">
                <VCard
                  v-for="item in expensesList"
                  :key="item.id"
                  variant="outlined"
                  class="petty-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/petty-cash/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.expense_number }}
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
                      {{ item.expense_date ? formatDate(item.expense_date) : '—' }}
                      <span class="mx-1">·</span>
                      {{ item.employee_name || '—' }}
                    </div>
                    <div class="text-caption text-medium-emphasis mb-2">
                      {{ item.category || '—' }}
                    </div>
                    <p
                      v-if="item.description"
                      class="text-body-2 petty-desc-clamp mb-2"
                    >
                      {{ item.description }}
                    </p>
                    <div class="text-h6 font-weight-bold text-primary">
                      {{ formatCurrency(item.amount, item.currency) }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/petty-cash/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit && item.status === 'pending'"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/petty-cash/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete && item.status === 'pending'"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deleteExpense(item.id)"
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
                title="لا توجد نثريات"
                :description="emptyPettyDescription"
                icon="tabler-coins"
              >
                <VBtn
                  v-if="hasPettyFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetPettyFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/petty-cash/create')"
                >
                  إضافة نثرية
                </VBtn>
              </DsEmptyState>
              <div
                v-if="expensesList.length && pettyTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="pettyTotalPages"
                  @update:model-value="goToPettyPage"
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
              :items="expensesList"
              :items-length="totalExpenses"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.expense_number="{ item }">
                <Link
                  :href="`/finance/petty-cash/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.expense_number }}
                </Link>
              </template>

              <template #item.expense_date="{ item }">
                {{ item.expense_date ? formatDate(item.expense_date) : '-' }}
              </template>

              <template #item.description="{ item }">
                <span class="text-truncate d-inline-block text-truncate-max">
                  {{ item.description }}
                </span>
              </template>

              <template #item.amount="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.amount, item.currency) }}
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
                <div class="d-flex gap-2">
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/petty-cash/${item.id}`)"
                  >
                    <VIcon icon="tabler-eye" />
                  </VBtn>
                  <VBtn
                    v-if="canEdit && item.status === 'pending'"
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/petty-cash/${item.id}/edit`)"
                  >
                    <VIcon icon="tabler-edit" />
                  </VBtn>
                  <VBtn
                    v-if="canDelete && item.status === 'pending'"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deleteExpense(item.id)"
                  >
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد نثريات"
                  :description="emptyPettyDescription"
                  icon="tabler-coins"
                >
                  <VBtn
                    v-if="hasPettyFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetPettyFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/petty-cash/create')"
                  >
                    إضافة نثرية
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
.petty-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.petty-desc-clamp {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
