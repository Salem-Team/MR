<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { expenseCategoryLabel } from '@/utils/financeLabels'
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
  stats?: {
    total: number
    draft: number
    pending: number
    approved: number
    paid: number
    rejected: number
  }
  categories?: Array<string>
  filters: {
    search?: string
    status?: string
    category?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.expenses.create',
    edit: 'finance.expenses.edit',
    delete: 'finance.expenses.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

/** إن قطع التزامن أو ناقص props بعد تنقل/إنتاج، لا نكسر العرض (شاشة بيضاء) */
const statsSafe = computed(() => ({
  total: props.stats?.total ?? 0,
  draft: props.stats?.draft ?? 0,
  pending: props.stats?.pending ?? 0,
  approved: props.stats?.approved ?? 0,
  paid: props.stats?.paid ?? 0,
  rejected: props.stats?.rejected ?? 0,
}))

const categorySelectItems = computed(() => (props.categories ?? []).map(c => ({ title: expenseCategoryLabel(c), value: c })))

const headers = [
  { title: 'رقم المصروف', key: 'expense_number', sortable: true },
  { title: 'الفئة', key: 'category', sortable: true },
  { title: 'الوصف', key: 'description', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'طريقة الدفع', key: 'payment_method', sortable: true },
  { title: 'تاريخ المصروف', key: 'expense_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedCategory = ref(props.filters?.category || '')
const itemsPerPage = ref(props.expenses?.per_page || 15)
const page = ref((props.expenses?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.expenses?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const expensesList = computed(() => {
  if (!props.expenses?.data)
    return []
  return props.expenses.data.map((expense: any) => ({
    ...expense,
    status_color: getStatusColor(expense.status),
    status_label: getStatusLabel(expense.status),
  }))
})

const totalExpenses = computed(() => {
  return props.expenses?.total || 0
})

const expensesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalExpenses.value / per))
})

function goToExpensesPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/expenses', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    category: selectedCategory.value || undefined,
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

  router.get('/finance/expenses', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    category: selectedCategory.value || undefined,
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
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'مرفوض', value: 'rejected' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    pending: 'warning',
    approved: 'info',
    paid: 'success',
    rejected: 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    pending: 'قيد المراجعة',
    approved: 'موافق عليه',
    paid: 'مدفوعة',
    rejected: 'مرفوض',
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

async function deleteExpense(expenseId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المصروف؟')) {
    router.delete(`/finance/expenses/${expenseId}`, {
      preserveScroll: true,
    })
  }
}

const hasExpensesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedCategory.value),
)

function resetExpensesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedCategory.value = ''
  page.value = 0
  router.get('/finance/expenses', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyExpensesDescription = computed(() =>
  hasExpensesFilters.value
    ? 'لا توجد مصروفات تطابق البحث أو الحالة أو الفئة. جرّب تعديل المرشحات أو مسحها.'
    : 'لا توجد مصروفات مسجّلة بعد. سجّل أول مصروف لمتابعة الموافقات والدفع من مكان واحد.',
)
const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `حالة المصروف: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedCategory.value && { label: `الفئة: ${(categorySelectItems.value as any[]).find(o => (o?.value ?? o) == selectedCategory.value)?.title ?? selectedCategory.value}`, clear: () => { selectedCategory.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Expenses')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="المصروفات"
      icon="tabler-cash"
    >
      <template #actions>
        <TechnicalOfficeImportButton
          v-if="canCreate"
          url="/finance/expenses/import"
          template-url="/finance/expenses/import/template"
        />
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/expenses/create')"
        >
          تسجيل مصروف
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
                  إجمالي المصروفات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ statsSafe.total }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-cash"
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
                  قيد المراجعة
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
                  موافق عليها
                </p>
                <h3 class="text-h5 font-weight-bold text-info">
                  {{ statsSafe.approved }}
                </h3>
              </div>
              <VAvatar
                color="info"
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
                  مدفوعة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ statsSafe.paid }}
                </h3>
              </div>
              <VAvatar
                color="success"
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

      <!-- Expenses Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة المصروفات"
          :chips="filterChips"
          @reset="resetExpensesFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن مصروف..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن مصروف..."
                prepend-inner-icon="tabler-search"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>
          <template #filters>
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedStatus"
                :items="statusOptions"
                placeholder="حالة المصروف"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedCategory"
                :items="categorySelectItems"
                placeholder="الفئة"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>

            <!-- &lt;920px: بطاقات + ترقيم -->
            <div
              v-if="showMobileCards"
              class="expenses-mobile-stack"
            >
              <template v-if="expensesList.length">
                <VCard
                  v-for="item in expensesList"
                  :key="item.id"
                  variant="outlined"
                  class="expense-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/expenses/${item.id}`"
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
                    <div class="text-caption text-medium-emphasis mb-1">
                      {{ expenseCategoryLabel(item.category) }}
                    </div>
                    <p
                      v-if="item.description"
                      class="text-body-2 expense-desc-clamp mb-2"
                    >
                      {{ item.description }}
                    </p>
                    <div class="text-h6 font-weight-bold text-primary">
                      {{ formatCurrency(item.amount, item.currency) }}
                    </div>
                    <div class="text-caption text-medium-emphasis mt-1">
                      {{ item.expense_date ? formatDate(item.expense_date) : '—' }}
                      <span v-if="item.payment_method_label"> · {{ item.payment_method_label }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 expense-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/expenses/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/expenses/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete"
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
                title="لا توجد مصروفات"
                :description="emptyExpensesDescription"
                icon="tabler-receipt-off"
              >
                <VBtn
                  v-if="hasExpensesFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetExpensesFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/expenses/create')"
                >
                  تسجيل مصروف
                </VBtn>
              </DsEmptyState>
              <div
                v-if="expensesList.length && expensesTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="expensesTotalPages"
                  @update:model-value="goToExpensesPage"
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
              :items="expensesList"
              :items-length="totalExpenses"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.expense_number="{ item }">
                <Link
                  :href="`/finance/expenses/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.expense_number }}
                </Link>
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

              <template #item.category="{ item }">
                {{ expenseCategoryLabel(item.category) }}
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

              <template #item.payment_method="{ item }">
                {{ item.payment_method_label || '—' }}
              </template>

              <template #item.expense_date="{ item }">
                {{ item.expense_date ? formatDate(item.expense_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/expenses/${item.id}`"
                  :edit-url="canEdit ? `/finance/expenses/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete"
                  external-confirm
                  @delete="deleteExpense(item.id)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد مصروفات"
                  :description="emptyExpensesDescription"
                  icon="tabler-receipt-off"
                >
                  <VBtn
                    v-if="hasExpensesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetExpensesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/expenses/create')"
                  >
                    تسجيل مصروف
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
.expense-mobile-card {
  border-radius: 12px;
}
.expense-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.expense-desc-clamp {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
