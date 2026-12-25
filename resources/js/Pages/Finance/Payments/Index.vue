<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  payments: any
  stats: {
    total: number
    pending: number
    processing: number
    completed: number
    failed: number
    cancelled: number
    refunded: number
  }
  clients: Array<{ id: number; name: string; email: string }>
  invoices: Array<{ id: number; invoice_number: string; client_name: string }>
  filters: {
    search?: string
    status?: string
    client_id?: number
    invoice_id?: number
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.payments.create',
    edit: 'finance.payments.edit',
    delete: 'finance.payments.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم الدفعة', key: 'payment_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'الفاتورة', key: 'invoice_number' },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'طريقة الدفع', key: 'payment_method' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ الدفع', key: 'payment_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const selectedInvoice = ref(props.filters?.invoice_id || '')
const itemsPerPage = ref(props.payments?.per_page || 15)
const page = ref((props.payments?.current_page || 1) - 1)
const sortBy = ref(props.filters?.sort || 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.payments?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const paymentsList = computed(() => {
  if (!props.payments?.data)
    return []
  return props.payments.data.map((payment: any) => ({
    ...payment,
    status_color: getStatusColor(payment.status),
    status_label: getStatusLabel(payment.status),
  }))
})

const totalPayments = computed(() => {
  return props.payments?.total || 0
})

const paymentsTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalPayments.value / per))
})

function goToPaymentsPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/payments', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    invoice_id: selectedInvoice.value || undefined,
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

  router.get('/finance/payments', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
    invoice_id: selectedInvoice.value || undefined,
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
  { title: 'قيد المعالجة', value: 'processing' },
  { title: 'مكتملة', value: 'completed' },
  { title: 'فاشلة', value: 'failed' },
  { title: 'ملغاة', value: 'cancelled' },
  { title: 'مستردة', value: 'refunded' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    processing: 'info',
    completed: 'success',
    failed: 'error',
    cancelled: 'default',
    refunded: 'secondary',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    processing: 'قيد المعالجة',
    completed: 'مكتملة',
    failed: 'فاشلة',
    cancelled: 'ملغاة',
    refunded: 'مستردة',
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

async function deletePayment(paymentId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الدفعة؟')) {
    router.delete(`/finance/payments/${paymentId}`, {
      preserveScroll: true,
    })
  }
}

const hasPaymentsFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedClient.value || selectedInvoice.value),
)

function resetPaymentsFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  selectedInvoice.value = ''
  page.value = 0
  router.get('/finance/payments', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyPaymentsDescription = computed(() =>
  hasPaymentsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل المدفوعات.'
    : 'لم يتم تسجيل أي مدفوعات بعد. يمكنك إضافة أول دفعة ومتابعة حالتها من هذه القائمة.',
)
</script>

<template>
  <Head :title="t('Payments')" />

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
                  إجمالي المدفوعات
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
                  مكتملة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.completed }}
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
                  فاشلة
                </p>
                <h3 class="text-h5 font-weight-bold text-error">
                  {{ stats.failed }}
                </h3>
              </div>
              <VAvatar
                color="error"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-x"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Payments Table -->
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>قائمة المدفوعات</span>
            <VBtn
              v-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="$inertia.visit('/finance/payments/create')"
            >
              تسجيل دفعة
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
                  placeholder="ابحث عن دفعة..."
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
                  placeholder="حالة الدفعة"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedClient"
                  :items="clients.map(c => ({ title: c.name, value: c.id }))"
                  placeholder="العميل"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedInvoice"
                  :items="invoices.map(i => ({ title: `${i.invoice_number} - ${i.client_name}`, value: i.id }))"
                  placeholder="الفاتورة"
                  clearable
                  @update:model-value="updateOptions({ page: 0, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
                />
              </VCol>
            </VRow>

            <div
              v-if="showMobileCards"
              class="payments-mobile-stack"
            >
              <template v-if="paymentsList.length">
                <VCard
                  v-for="item in paymentsList"
                  :key="item.id"
                  variant="outlined"
                  class="payment-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/payments/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.payment_number }}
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
                    <div class="text-body-2 font-weight-medium mb-1">
                      {{ item.client_name || '—' }}
                    </div>
                    <div class="text-caption text-medium-emphasis mb-2">
                      <template v-if="item.invoice_id">
                        <Link
                          :href="`/finance/invoices/${item.invoice_id}`"
                          class="text-primary text-decoration-none"
                        >
                          {{ item.invoice_number }}
                        </Link>
                      </template>
                      <span v-else>—</span>
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mb-1">
                      {{ formatCurrency(item.amount, item.currency) }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ item.payment_method_label || '—' }}
                      <span class="mx-1">·</span>
                      {{ item.payment_date ? formatDate(item.payment_date) : '—' }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/payments/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="hasPermission('finance.payments.view') || canEdit"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/payments/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="hasPermission('finance.payments.view') || canEdit"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deletePayment(item.id)"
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
                title="لا توجد مدفوعات"
                :description="emptyPaymentsDescription"
                icon="tabler-cash-off"
              >
                <VBtn
                  v-if="hasPaymentsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetPaymentsFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/payments/create')"
                >
                  تسجيل دفعة
                </VBtn>
              </DsEmptyState>
              <div
                v-if="paymentsList.length && paymentsTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="paymentsTotalPages"
                  @update:model-value="goToPaymentsPage"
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
              :items="paymentsList"
              :items-length="totalPayments"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.payment_number="{ item }">
                <Link
                  :href="`/finance/payments/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.payment_number }}
                </Link>
              </template>

              <template #item.invoice_number="{ item }">
                <Link
                  v-if="item.invoice_id"
                  :href="`/finance/invoices/${item.invoice_id}`"
                  class="text-primary"
                >
                  {{ item.invoice_number }}
                </Link>
                <span v-else>-</span>
              </template>

              <template #item.amount="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.amount, item.currency) }}
                </span>
              </template>

              <template #item.payment_method="{ item }">
                {{ item.payment_method_label }}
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

              <template #item.payment_date="{ item }">
                {{ item.payment_date ? formatDate(item.payment_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <div class="d-flex gap-2">
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/payments/${item.id}`)"
                  >
                    <VIcon icon="tabler-eye" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('finance.payments.view') || canEdit"
                    icon
                    size="small"
                    variant="text"
                    @click="$inertia.visit(`/finance/payments/${item.id}/edit`)"
                  >
                    <VIcon icon="tabler-edit" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('finance.payments.view') || canEdit"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deletePayment(item.id)"
                  >
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد مدفوعات"
                  :description="emptyPaymentsDescription"
                  icon="tabler-cash-off"
                >
                  <VBtn
                    v-if="hasPaymentsFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetPaymentsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/payments/create')"
                  >
                    تسجيل دفعة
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
.payment-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
