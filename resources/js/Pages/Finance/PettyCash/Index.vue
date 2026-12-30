<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { paymentMethodLabel } from '@/constants/paymentMethods'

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
  { title: 'طريقة الدفع', key: 'payment_method', sortable: false },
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
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'expense_date')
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
const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedCategory.value && { label: `الفئة: ${((props.categories ?? []).map(c => ({ title: c, value: c })) as any[]).find(o => (o?.value ?? o) == selectedCategory.value)?.title ?? selectedCategory.value}`, clear: () => { selectedCategory.value = ''; reload() } },
  selectedEmployee.value && { label: `الموظف: ${((props.employees ?? []).map(e => ({ title: e, value: e })) as any[]).find(o => (o?.value ?? o) == selectedEmployee.value)?.title ?? selectedEmployee.value}`, clear: () => { selectedEmployee.value = ''; reload() } },
  dateFrom.value && { label: `من: ${dateFrom.value}`, clear: () => { dateFrom.value = ''; reload() } },
  dateTo.value && { label: `إلى: ${dateTo.value}`, clear: () => { dateTo.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Petty Cash')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="النثريات"
      icon="tabler-wallet"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/petty-cash/create')"
        >
          إضافة نثرية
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
        <DsTableCard
          title="قائمة النثريات"
          :chips="filterChips"
          @reset="resetPettyFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن نثرية..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن نثرية..."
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
                placeholder="الحالة"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedCategory"
                :items="categories.map(c => ({ title: c, value: c }))"
                placeholder="الفئة"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedEmployee"
                :items="employees.map(e => ({ title: e, value: e }))"
                placeholder="الموظف"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppDateTimePicker
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="dateFrom"
                label="من تاريخ"
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppDateTimePicker
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="dateTo"
                label="إلى تاريخ"
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>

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
                      {{ item.category || '—' }} · {{ paymentMethodLabel(item.payment_method) }}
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

              <template #item.payment_method="{ item }">
                {{ paymentMethodLabel(item.payment_method) }}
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
                  :show-url="`/finance/petty-cash/${item.id}`"
                  :edit-url="canEdit && item.status === 'pending' ? `/finance/petty-cash/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete && item.status === 'pending'"
                  external-confirm
                  @delete="deleteExpense(item.id)"
                />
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
        </DsTableCard>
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
