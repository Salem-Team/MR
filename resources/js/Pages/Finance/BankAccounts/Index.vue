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
  bankAccounts: any
  stats: {
    total: number
    active: number
    inactive: number
    closed: number
    balances: { currency: string; total: number }[]
  }
  filters: {
    search?: string
    status?: string
    currency?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.bank_accounts.create',
    edit: 'finance.bank_accounts.edit',
    delete: 'finance.bank_accounts.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

function visit(path: string) {
  router.visit(path)
}

const headers = [
  { title: 'اسم الحساب', key: 'account_name', sortable: true },
  { title: 'اسم البنك', key: 'bank_name', sortable: true },
  { title: 'رقم الحساب', key: 'account_number', sortable: true },
  { title: 'IBAN', key: 'iban' },
  { title: 'العملة', key: 'currency' },
  { title: 'الرصيد', key: 'balance', sortable: true },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ الافتتاح', key: 'opening_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedCurrency = ref(props.filters?.currency || '')
const itemsPerPage = ref(props.bankAccounts?.per_page || 15)
const page = ref((props.bankAccounts?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.bankAccounts?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const bankAccountsList = computed(() => {
  const p = props.bankAccounts
  if (!p)
    return []
  const data = Array.isArray(p) ? p : p.data
  if (!Array.isArray(data))
    return []
  return data.map((account: any) => ({
    ...account,
    status_color: getStatusColor(account.status),
    status_label: account.status_label ?? account.status,
  }))
})

const totalBankAccounts = computed(() => {
  return props.bankAccounts?.total || 0
})

const bankAccountsTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalBankAccounts.value / per))
})

function goToBankAccountsPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/bank-accounts', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    currency: selectedCurrency.value || undefined,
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

  router.get('/finance/bank-accounts', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    currency: selectedCurrency.value || undefined,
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
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'مغلق', value: 'closed' },
]

const currencyOptions = [
  { title: 'الكل', value: '' },
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'ريال سعودي (SAR)', value: 'SAR' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'warning',
    closed: 'error',
  }
  return colors[status] || 'default'
}

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

async function deleteBankAccount(accountId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الحساب البنكي؟')) {
    router.delete(`/finance/bank-accounts/${accountId}`, {
      preserveScroll: true,
    })
  }
}

const hasBankFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedCurrency.value),
)

function resetBankFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedCurrency.value = ''
  page.value = 0
  router.get('/finance/bank-accounts', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyBankDescription = computed(() =>
  hasBankFilters.value
    ? 'لا توجد حسابات تطابق البحث أو الحالة أو العملة. جرّب مسح المرشحات.'
    : 'لا توجد حسابات بنكية بعد. أضف حساباً لمتابعة الأرصدة والمدفوعات والتقارير المالية.',
)

const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })
const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${statusOptions.find((o: any) => String(o.value) === String(selectedStatus.value))?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedCurrency.value && { label: `العملة: ${currencyOptions.find((o: any) => String(o.value) === String(selectedCurrency.value))?.title ?? selectedCurrency.value}`, clear: () => { selectedCurrency.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Bank Accounts')" />

  <div class="bank-accounts-page pb-10" dir="rtl">
    <AppPageHeader
      title="الحسابات المصرفية"
      icon="tabler-building-bank"
    >
      <template #actions>
        <VBtn v-if="canCreate" color="primary" prepend-icon="tabler-plus" @click="visit('/finance/bank-accounts/create')">
          إضافة حساب بنكي
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- Hero / Stats -->
    <VRow class="mb-6">
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph stat-card h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 text-medium-emphasis mb-1">
                  إجمالي الحسابات
                </p>
                <h3 class="text-h4 font-weight-bold">
                  {{ stats.total }}
                </h3>
              </div>
              <VAvatar color="primary" variant="tonal" size="52" class="rounded-xl">
                <VIcon icon="tabler-building-bank" size="26" />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph stat-card h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 text-medium-emphasis mb-1">
                  نشطة
                </p>
                <h3 class="text-h4 font-weight-bold text-success">
                  {{ stats.active }}
                </h3>
              </div>
              <VAvatar color="success" variant="tonal" size="52" class="rounded-xl">
                <VIcon icon="tabler-check" size="26" />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph stat-card h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 text-medium-emphasis mb-1">
                  إجمالي الرصيد
                </p>
                <h3 class="text-h4 font-weight-bold text-primary">
                  <div v-for="b in stats.balances" :key="b.currency">
                    {{ new Intl.NumberFormat('ar-EG', { style: 'currency', currency: b.currency }).format(b.total) }}
                  </div>
                </h3>
              </div>
              <VAvatar color="primary" variant="tonal" size="52" class="rounded-xl">
                <VIcon icon="tabler-currency-dollar" size="26" />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph stat-card h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 text-medium-emphasis mb-1">
                  غير نشطة
                </p>
                <h3 class="text-h4 font-weight-bold text-warning">
                  {{ stats.inactive }}
                </h3>
              </div>
              <VAvatar color="warning" variant="tonal" size="52" class="rounded-xl">
                <VIcon icon="tabler-clock" size="26" />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Table Card -->
    <DsTableCard
      title="قائمة الحسابات المصرفية"
      :chips="filterChips"
      @reset="resetBankFilters"
    >
      <template #search>
        <VTextField
          v-model="search"
          aria-label="ابحث عن حساب بنكي"
          placeholder="ابحث عن حساب بنكي..."
          prepend-inner-icon="tabler-search"
          clearable
          density="compact"
          variant="outlined"
          hide-details
          @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
        />
      </template>
      <template #filters>
        <VSelect
          style="min-inline-size: 180px; max-inline-size: 240px;"
          v-model="selectedStatus"
          :items="statusOptions"
          placeholder="حالة الحساب"
          clearable
          density="compact"
          variant="outlined"
          hide-details
          @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
        />
        <VSelect
          style="min-inline-size: 180px; max-inline-size: 240px;"
          v-model="selectedCurrency"
          :items="currencyOptions"
          placeholder="العملة"
          clearable
          density="compact"
          variant="outlined"
          hide-details
          @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
        />
      </template>

      <div
        v-if="showMobileCards"
        class="bank-mobile-stack mb-2"
      >
        <template v-if="bankAccountsList.length">
          <VCard
            v-for="item in bankAccountsList"
            :key="item.id"
            variant="outlined"
            class="bank-mobile-card mb-3"
            elevation="0"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-2 mb-2">
                <Link
                  :href="`/finance/bank-accounts/${item.id}`"
                  class="text-primary font-weight-bold text-decoration-none min-width-0"
                >
                  {{ item.account_name }}
                </Link>
                <VChip
                  :color="item.status_color"
                  size="small"
                  variant="tonal"
                  class="flex-shrink-0"
                >
                  {{ item.status_label }}
                </VChip>
              </div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                {{ item.bank_name || '—' }}
              </div>
              <div class="text-caption text-medium-emphasis mb-2">
                {{ item.account_number || '—' }}
                <template v-if="item.iban">
                  · IBAN: {{ item.iban }}
                </template>
              </div>
              <div class="text-h6 font-weight-bold text-primary">
                {{ formatCurrency(item.balance, item.balance_currency) }}
                <span class="text-caption text-medium-emphasis ms-1">{{ item.currency }}</span>
              </div>
              <div class="text-caption text-medium-emphasis mt-1">
                {{ item.opening_date ? formatDate(item.opening_date) : '—' }}
              </div>
              <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-eye"
                  @click="visit(`/finance/bank-accounts/${item.id}`)"
                >
                  عرض
                </VBtn>
                <VBtn
                  v-if="canEdit"
                  size="small"
                  variant="tonal"
                  color="success"
                  prepend-icon="tabler-edit"
                  @click="visit(`/finance/bank-accounts/${item.id}/edit`)"
                >
                  تعديل
                </VBtn>
                <VBtn
                  v-if="canDelete"
                  size="small"
                  variant="tonal"
                  color="error"
                  prepend-icon="tabler-trash"
                  @click="deleteBankAccount(item.id)"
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
          title="لا توجد حسابات بنكية"
          :description="emptyBankDescription"
          icon="tabler-building-bank-off"
        >
          <VBtn
            v-if="hasBankFilters"
            variant="tonal"
            color="secondary"
            @click="resetBankFilters"
          >
            مسح المرشحات
          </VBtn>
          <VBtn
            v-else-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            @click="visit('/finance/bank-accounts/create')"
          >
            إضافة حساب بنكي
          </VBtn>
        </DsEmptyState>
        <div
          v-if="bankAccountsList.length && bankAccountsTotalPages > 1"
          class="d-flex justify-center pt-2 pb-2"
        >
          <CrmPagination
            :model-value="page + 1"
            :length="bankAccountsTotalPages"
            @update:model-value="goToBankAccountsPage"
          />
        </div>
      </div>

      <VDataTableServer
        v-else
        :page="page + 1" @update:page="(v: number) => page = v - 1"
        v-model:items-per-page="itemsPerPage"
        :sort-by="[{ key: sortBy, order: orderBy }]"
        must-sort
        :headers="headers"
        :items="bankAccountsList"
        :items-length="totalBankAccounts"
        item-value="id"
        class="transparent-table"
        density="comfortable"
        @update:options="updateOptions"
      >
        <template #item.account_name="{ item }">
          <Link :href="`/finance/bank-accounts/${item.id}`" class="text-primary font-weight-medium text-decoration-none">
            {{ item.account_name }}
          </Link>
        </template>

        <template #item.balance="{ item }">
          <span class="font-weight-medium">{{ formatCurrency(item.balance, item.balance_currency) }}</span>
        </template>

        <template #item.status="{ item }">
          <VChip :color="item.status_color" size="small" variant="tonal">
            {{ item.status_label }}
          </VChip>
        </template>

        <template #item.opening_date="{ item }">
          {{ item.opening_date ? formatDate(item.opening_date) : '—' }}
        </template>

        <template #item.actions="{ item }">
          <AppCrudActions
            :can="{ edit: true, delete: true }"
            :show-url="`/finance/bank-accounts/${item.id}`"
            :edit-url="canEdit ? `/finance/bank-accounts/${item.id}/edit` : undefined"
            :show-delete-button="canDelete"
            external-confirm
            @delete="deleteBankAccount(item.id)"
          />
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد حسابات بنكية"
            :description="emptyBankDescription"
            icon="tabler-building-bank-off"
          >
            <VBtn
              v-if="hasBankFilters"
              variant="tonal"
              color="secondary"
              @click="resetBankFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/finance/bank-accounts/create')"
            >
              إضافة حساب بنكي
            </VBtn>
          </DsEmptyState>
        </template>
      </VDataTableServer>
    </DsTableCard>
  </div>
</template>

<style scoped lang="scss">
.bank-accounts-page {
  padding: 16px;
  @media (min-width: 600px) { padding: 24px; }
  @media (min-width: 1024px) { padding: 32px; }
}
.glass-morph.stat-card {
  border-radius: 16px;
  border: 1px solid rgba(var(--v-border-color), 0.12);
}
.glass-morph.table-card {
  border-radius: 16px;
  border: 1px solid rgba(var(--v-border-color), 0.12);
}
.bank-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
