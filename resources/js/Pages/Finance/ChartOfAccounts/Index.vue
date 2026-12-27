<script setup lang="ts">
import AccountTree from '@/components/finance/AccountTree.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

import { activityLabel, analysisTypeOptions, attributeLabel, costCenterPolicyOptions, statementImpactOptions } from '@/utils/accountAttributes'

const props = defineProps<{
  boqTradesCount: number
  accounts: any
  accountTree: any[] | null
  stats: {
    total_accounts: number
    active_accounts: number
    assets: number
    liabilities: number
    equity: number
    revenue: number
    expenses: number
    total_invoices: number
    total_payments: number
    total_expenses: number
    pending_invoices: number
    total_revenue: number
    total_expense_amount: number
  }
  recentActivities: any[]
  filters: {
    search?: string
    account_type?: string
    status?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.chart_of_accounts.create',
    edit: 'finance.chart_of_accounts.edit',
    delete: 'finance.chart_of_accounts.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirm, showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رمز الحساب', key: 'account_code', sortable: true },
  { title: 'اسم الحساب', key: 'account_name', sortable: true },
  { title: 'نوع الحساب', key: 'account_type', sortable: true },
  { title: 'النشاط / مركز التكلفة', key: 'attributes', sortable: false },
  { title: 'الحالة', key: 'is_active', sortable: true },
  { title: 'الرصيد الافتتاحي', key: 'opening_balance', sortable: true },
  { title: 'الرصيد الحالي', key: 'current_balance', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedAccountType = ref(props.filters?.account_type || '')
const selectedStatus = ref(props.filters?.status || '')
const itemsPerPage = ref(props.accounts?.per_page || 15)
const page = ref((props.accounts?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'account_code')
const orderBy = ref(props.filters?.direction || 'asc')

watch(() => props.accounts?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const accountsList = computed(() => {
  if (!props.accounts?.data)
    return []
  return props.accounts.data.map((account: any) => ({
    ...account,
    account_type_label: getAccountTypeLabel(account.account_type),
    account_type_color: getAccountTypeColor(account.account_type),
  }))
})

const totalAccounts = computed(() => {
  return props.accounts?.total || 0
})

const coaTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalAccounts.value / per))
})

function goToCoaPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/chart-of-accounts', {
    search: search.value || undefined,
    account_type: selectedAccountType.value || undefined,
    status: selectedStatus.value || undefined,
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

  router.get('/finance/chart-of-accounts', {
    search: search.value || undefined,
    account_type: selectedAccountType.value || undefined,
    status: selectedStatus.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
    sort: sortBy.value,
    direction: orderBy.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const accountTypeOptions = [
  { title: 'الكل', value: '' },
  { title: 'الأصول', value: 'assets' },
  { title: 'الخصوم', value: 'liabilities' },
  { title: 'حقوق الملكية', value: 'equity' },
  { title: 'الإيرادات', value: 'revenue' },
  { title: 'المصروفات', value: 'expenses' },
]

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
]

function getAccountTypeLabel(type: string) {
  const labels: Record<string, string> = {
    assets: 'الأصول',
    liabilities: 'الخصوم',
    equity: 'حقوق الملكية',
    revenue: 'الإيرادات',
    expenses: 'المصروفات',
  }
  return labels[type] || type
}

function getAccountTypeColor(type: string) {
  const colors: Record<string, string> = {
    assets: 'success',
    liabilities: 'error',
    equity: 'primary',
    revenue: 'info',
    expenses: 'warning',
  }
  return colors[type] || 'default'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

async function deleteAccount(accountId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الحساب؟')) {
    router.delete(`/finance/chart-of-accounts/${accountId}`, {
      preserveScroll: true,
    })
  }
}

const hasCoaFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedAccountType.value || selectedStatus.value),
)

function resetCoaFilters() {
  search.value = ''
  selectedAccountType.value = ''
  selectedStatus.value = ''
  page.value = 0
  router.get('/finance/chart-of-accounts', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyCoaDescription = computed(() =>
  hasCoaFilters.value
    ? 'لا توجد حسابات تطابق البحث أو نوع الحساب أو الحالة. جرّب مسح المرشحات.'
    : 'لا توجد حسابات في دليل الحسابات بعد. أضف الحسابات الأساسية لبدء القيود والتقارير المالية.',
)

const creatingBoq = ref(false)

async function createBoqAccounts() {
  const message = `سيتم إنشاء حساب مصروفات لكل حساب في دليل المقايسة (${props.boqTradesCount}) بتحليلاته. الحساب الموجود بنفس الاسم لن يتكرر. متابعة؟`
  if (!await showConfirm(message))
    return
  router.post('/finance/chart-of-accounts/boq-accounts', {}, {
    preserveScroll: true,
    onStart: () => creatingBoq.value = true,
    onFinish: () => creatingBoq.value = false,
  })
}
const reload = () => updateOptions({ page: 0, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedAccountType.value && { label: `نوع الحساب: ${(accountTypeOptions as any[]).find(o => (o?.value ?? o) == selectedAccountType.value)?.title ?? selectedAccountType.value}`, clear: () => { selectedAccountType.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Chart of Accounts')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="دليل الحسابات"
      icon="tabler-list-tree"
    >
      <template #actions>
        <VBtnToggle :model-value="accountTree ? 'tree' : 'list'" mandatory density="comfortable" divided class="bg-surface" color="primary" aria-label="طريقة العرض" @update:model-value="router.get('/finance/chart-of-accounts', $event === 'tree' ? { view: 'tree' } : {})">
          <VBtn value="list" icon="tabler-list" aria-label="قائمة" title="قائمة" />
          <VBtn value="tree" icon="tabler-list-tree" aria-label="شجرة" title="شجرة بالسحب والإفلات" />
        </VBtnToggle>
        <VBtn
          v-if="canCreate && boqTradesCount"
          variant="tonal"
          prepend-icon="tabler-download"
          :loading="creatingBoq"
          @click="createBoqAccounts"
        >
          إنشاء حسابات المقايسة
        </VBtn>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/chart-of-accounts/create')"
        >
          إضافة حساب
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
                  إجمالي الحسابات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total_accounts }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-list"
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
                  نشطة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.active_accounts }}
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
                  إجمالي الإيرادات
                </p>
                <h3 class="text-h6 font-weight-bold text-info">
                  {{ formatCurrency(stats.total_revenue) }}
                </h3>
              </div>
              <VAvatar
                color="info"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-arrow-up"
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
                  إجمالي المصروفات
                </p>
                <h3 class="text-h6 font-weight-bold text-warning">
                  {{ formatCurrency(stats.total_expense_amount) }}
                </h3>
              </div>
              <VAvatar
                color="warning"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-arrow-down"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="accountTree" cols="12">
        <AccountTree :accounts="accountTree" :can-move="canEdit" />
      </VCol>

      <!-- Accounts Table -->
      <VCol v-else cols="12">
        <DsTableCard
          title="دليل الحسابات"
          :chips="filterChips"
          @reset="resetCoaFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن حساب..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن حساب..."
                prepend-inner-icon="tabler-search"
                clearable
                @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>
          <template #filters>
              <AppSelect
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedAccountType"
                :items="accountTypeOptions"
                placeholder="نوع الحساب"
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
          </template>

            <div
              v-if="showMobileCards"
              class="coa-mobile-stack"
            >
              <template v-if="accountsList.length">
                <VCard
                  v-for="item in accountsList"
                  :key="item.id"
                  variant="outlined"
                  class="coa-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/chart-of-accounts/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.account_code }}
                      </Link>
                      <VChip
                        :color="item.is_active ? 'success' : 'default'"
                        size="small"
                        label
                        class="flex-shrink-0"
                      >
                        {{ item.is_active ? 'نشط' : 'غير نشط' }}
                      </VChip>
                    </div>
                    <div class="text-body-2 font-weight-medium mb-2">
                      {{ item.account_name }}
                    </div>
                    <VChip
                      :color="item.account_type_color"
                      size="small"
                      label
                      class="mb-2"
                    >
                      {{ item.account_type_label }}
                    </VChip>
                    <div class="text-h6 font-weight-bold text-primary">
                      {{ formatCurrency(item.current_balance || 0) }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      الرصيد الافتتاحي: {{ formatCurrency(item.opening_balance || 0) }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/chart-of-accounts/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/chart-of-accounts/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deleteAccount(item.id)"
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
                title="لا توجد حسابات"
                :description="emptyCoaDescription"
                icon="tabler-chart-dots"
              >
                <VBtn
                  v-if="hasCoaFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetCoaFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/chart-of-accounts/create')"
                >
                  إضافة حساب
                </VBtn>
              </DsEmptyState>
              <div
                v-if="accountsList.length && coaTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="coaTotalPages"
                  @update:model-value="goToCoaPage"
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
              :items="accountsList"
              :items-length="totalAccounts"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.account_code="{ item }">
                <Link
                  :href="`/finance/chart-of-accounts/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.account_code }}
                </Link>
              </template>

              <template #item.account_type="{ item }">
                <VChip
                  :color="item.account_type_color"
                  size="small"
                  label
                >
                  {{ item.account_type_label }}
                </VChip>
              </template>

              <template #item.attributes="{ item }">
                <div class="text-body-2">
                  {{ activityLabel(item) }} · مركز التكلفة: {{ attributeLabel(costCenterPolicyOptions, item.cost_center_policy) }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  {{ attributeLabel(statementImpactOptions, item.statement_impact) }} · تحليل {{ attributeLabel(analysisTypeOptions, item.analysis_type) }} · {{ item.accepts_costs ? 'يقبل التكاليف' : 'لا يقبل التكاليف' }}
                </div>
              </template>

              <template #item.is_active="{ item }">
                <VChip
                  :color="item.is_active ? 'success' : 'default'"
                  size="small"
                  label
                >
                  {{ item.is_active ? 'نشط' : 'غير نشط' }}
                </VChip>
              </template>

              <template #item.opening_balance="{ item }">
                {{ formatCurrency(item.opening_balance || 0) }}
              </template>

              <template #item.current_balance="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.current_balance || 0) }}
                </span>
              </template>

              <template #item.actions="{ item }">
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/chart-of-accounts/${item.id}`"
                  :edit-url="canEdit ? `/finance/chart-of-accounts/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete"
                  external-confirm
                  @delete="deleteAccount(item.id)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد حسابات"
                  :description="emptyCoaDescription"
                  icon="tabler-chart-dots"
                >
                  <VBtn
                    v-if="hasCoaFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetCoaFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/chart-of-accounts/create')"
                  >
                    إضافة حساب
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
.coa-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
