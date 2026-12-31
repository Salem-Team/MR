<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import { formatDate, formatTime } from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  requests: any
  stats: {
    total: { count: number; amount: number }
    pending: { count: number; amount: number }
    approved: { count: number; amount: number }
    disbursed: { count: number; amount: number }
    rejected: { count: number; amount: number }
  }
  filters: {
    status?: string
    user_id?: string
    amount_from?: string
    amount_to?: string
    search?: string
  }
  canApprove: boolean
  canViewAll?: boolean
  employees: Array<{ id: number; name: string; employee_code: string | null }>
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()
const inertiaPage = usePage()

const authUser = computed(() => (inertiaPage.props as any).auth?.user)

function canDeleteRequest(item: { user_id?: number; status: string }) {
  const uid = authUser.value?.id
  if (!uid || item.user_id !== uid)
    return false
  return item.status === 'pending_hr_review'
}

async function deleteRequest(item: { id: number; user_id?: number; status: string }) {
  if (!canDeleteRequest(item))
    return
  if (!(await showConfirmDelete('هل أنت متأكد من حذف طلب السلف هذا؟ لا يمكن التراجع عن هذا الإجراء.')))
    return
  router.delete(`/hr/salary-advance-requests/${item.id}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'المبلغ', key: 'amount' },
  { title: 'نوع السداد', key: 'repayment_type' },
  { title: 'الحالة', key: 'status' },
  { title: 'تاريخ الطلب', key: 'created_at' },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'end' },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const amountFrom = ref(props.filters?.amount_from || '')
const amountTo = ref(props.filters?.amount_to || '')
const itemsPerPage = ref(props.requests?.per_page || 15)
const currentPage = ref((props.requests?.current_page || 1) - 1)

// KPI Cards Data
const kpiCards = computed(() => [
  {
    title: 'إجمالي الطلبات',
    value: props.stats.total.count,
    subtitle: formatCurrency(props.stats.total.amount),
    icon: 'tabler-file-invoice',
    color: 'primary',
    trend: null,
  },
  {
    title: 'قيد الانتظار',
    value: props.stats.pending.count,
    subtitle: formatCurrency(props.stats.pending.amount),
    icon: 'tabler-clock-pause',
    color: 'warning',
    trend: null,
  },
  {
    title: 'تم الصرف',
    value: props.stats.disbursed.count,
    subtitle: formatCurrency(props.stats.disbursed.amount),
    icon: 'tabler-cash',
    color: 'success',
    trend: null,
  },
  {
    title: 'المرفوضة',
    value: props.stats.rejected.count,
    subtitle: formatCurrency(props.stats.rejected.amount),
    icon: 'tabler-xbox-x',
    color: 'error',
    trend: null,
  },
])

watch(() => props.requests?.current_page, (newPage) => {
  if (newPage)
    currentPage.value = newPage - 1
})

const requestsList = computed(() => {
  if (!props.requests || !props.requests.data)
    return []
  return props.requests.data
})

const totalRequests = computed(() => {
  return props.requests?.total || 0
})

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد مراجعة HR', value: 'pending_hr_review' },
  { title: 'قيد مراجعة Admin', value: 'pending_admin_review' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
  { title: 'تم الصرف', value: 'disbursed' },
  { title: 'تم السداد', value: 'repaid' },
]

const employeeOptions = computed(() => {
  return [
    { title: 'الكل', value: '' },
    ...props.employees.map(e => ({
      title: `${e.name}${e.employee_code ? ` (${e.employee_code})` : ''}`,
      value: e.id.toString(),
    })),
  ]
})

function updateOptions(options: any) {
  currentPage.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/hr/salary-advance-requests', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    amount_from: amountFrom.value || undefined,
    amount_to: amountTo.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyFilters() {
  router.get('/hr/salary-advance-requests', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    amount_from: amountFrom.value || undefined,
    amount_to: amountTo.value || undefined,
    page: 1,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending_hr_review: 'warning',
    pending_admin_review: 'info',
    approved: 'success',
    rejected: 'error',
    disbursed: 'primary',
    repaid: 'success',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending_hr_review: 'قيد مراجعة HR',
    pending_admin_review: 'قيد مراجعة Admin',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    disbursed: 'تم الصرف',
    repaid: 'تم السداد',
  }
  return labels[status] || 'غير محدد'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

function getRepaymentTypeLabel(type: string) {
  const labels: Record<string, string> = {
    single: 'دفعة واحدة',
    installments: 'أقساط',
  }
  return labels[type] || 'غير محدد'
}

const salaryAdvTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalRequests.value / per))
})

function goToSalaryAdvPage(oneBased: number) {
  currentPage.value = oneBased - 1
  router.get('/hr/salary-advance-requests', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    amount_from: amountFrom.value || undefined,
    amount_to: amountTo.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const hasSalaryAdvanceFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedEmployee.value
    || amountFrom.value || amountTo.value),
)

function resetSalaryAdvanceFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedEmployee.value = ''
  amountFrom.value = ''
  amountTo.value = ''
  currentPage.value = 0
  router.get('/hr/salary-advance-requests', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptySalaryAdvanceDescription = computed(() =>
  hasSalaryAdvanceFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل طلبات السلف.'
    : 'لم يُسجَّل أي طلب سلفة بعد. يمكنك تقديم طلب جديد ومتابعة مراحل الموافقة من هذه القائمة.',
)

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => props.canApprove
  ? requestsList.value.filter((r: any) => ['pending_hr_review', 'pending_admin_review'].includes(r.status) && (authUser.value?.is_superadmin || r.user_id !== authUser.value?.id)).map((r: any) => r.id)
  : [])
</script>

<template>
  <Head title="طلبات السلف" />

  <div class="salary-advance-index" dir="rtl">
    <AppPageHeader
      title="إدارة طلبات السلف"
      icon="tabler-report-money"
    >
      <template #meta>
        <p>متابعة ومعالجة طلبات السلف المالية للموظفين</p>
      </template>
      <template #actions>
        <VBtn
          v-if="hasPermission('hr.salary_advance.view')"
          prepend-icon="tabler-plus"
          variant="elevated"
          color="primary"
          @click="router.visit('/hr/salary-advance-requests/create')"
        >
          تقديم طلب جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- KPI Cards -->
    <VRow class="mb-6">
      <VCol v-for="card in kpiCards" :key="card.title" cols="12" sm="6" lg="3">
        <VCard class="position-relative overflow-hidden h-100">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between mb-2">
              <div :class="`rounded-lg pa-2 bg-light-${card.color} text-${card.color}`">
                <VIcon :icon="card.icon" size="24" />
              </div>
              <div v-if="card.trend !== null" :class="`text-caption text-${card.trend >= 0 ? 'success' : 'error'} font-weight-bold d-flex align-center`">
                <VIcon :icon="card.trend >= 0 ? 'tabler-trending-up' : 'tabler-trending-down'" size="16" class="me-1" />
                {{ Math.abs(card.trend) }}%
              </div>
            </div>
            <div>
              <h6 class="text-subtitle-2 font-weight-medium text-medium-emphasis mb-1">
                {{ card.title }}
              </h6>
              <div class="d-flex align-baseline gap-2">
                <h4 class="text-h4 font-weight-bold mb-0">
                  {{ card.value }}
                </h4>
                <div class="text-caption font-weight-medium text-medium-emphasis">
                  {{ card.subtitle }}
                </div>
              </div>
            </div>
          </VCardText>
          <div :class="`position-absolute bottom-0 start-0 h-1 bg-${card.color} w-100 opacity-50`" />
        </VCard>
      </VCol>
    </VRow>

    <VCard class="overflow-visible">
      <VCardText class="pa-0">
        <!-- Filters Area -->
        <div class="pa-6 border-bottom">
          <VRow align="center">
            <VCol cols="12" md="4">
              <AppTextField
                v-model="search"
                prepend-inner-icon="tabler-search"
                placeholder="ابحث عن الموظف أو السبب..."
                clearable
                class="glass-field"
                @update:model-value="applyFilters"
              />
            </VCol>
            <VCol cols="12" md="8">
              <div class="d-flex flex-wrap gap-3">
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  placeholder="الحالة"
                  clearable
                  class="glass-field flex-grow-1 salary-advance-filter-status"
                  @update:model-value="applyFilters"
                />
                <AppSelect
                  v-if="canViewAll"
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  placeholder="الموظف"
                  clearable
                  class="glass-field flex-grow-1 salary-advance-filter-employee"
                  @update:model-value="applyFilters"
                />
                <VBtn
                  variant="tonal"
                  color="secondary"
                  prepend-icon="tabler-filter-off"
                  @click="search = ''; selectedStatus = ''; selectedEmployee = ''; amountFrom = ''; amountTo = ''; applyFilters()"
                >
                  إعادة ضبط
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </div>

        <BulkApproveBar v-model="selected" :ids="approvableIds" url="/hr/salary-advance-requests/bulk-approve" />
        <!-- موبايل: بطاقات (≤919px) -->
        <div class="salary-adv-mobile-records pa-3">
          <template v-if="requestsList.length">
            <VCard
              v-for="item in requestsList"
              :key="item.id"
              variant="outlined"
              class="salary-adv-mobile-card mb-3"
            >
              <VCardText class="pa-3">
                <div class="d-flex align-center justify-space-between gap-2 mb-2">
                  <div class="d-flex align-center min-width-0">
                    <VAvatar size="36" color="primary" variant="tonal" class="me-2 flex-shrink-0">
                      <span v-if="item.user?.name">{{ item.user.name.charAt(0) }}</span>
                      <VIcon v-else icon="tabler-user" size="18" />
                    </VAvatar>
                    <div class="min-width-0">
                      <div class="font-weight-bold text-body-2 text-truncate">
                        {{ item.user?.name || '—' }}
                      </div>
                      <div class="text-caption text-disabled">
                        {{ item.user?.employee_code || '' }}
                      </div>
                      <div v-if="item.user?.email" class="text-caption text-medium-emphasis text-truncate">{{ item.user.email }}</div>
                      <div v-if="item.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ item.user.phone }}</bdi></div>
                    </div>
                  </div>
                  <VChip
                    :color="getStatusColor(item.status)"
                    size="small"
                    variant="tonal"
                    class="font-weight-medium flex-shrink-0"
                  >
                    {{ getStatusLabel(item.status) }}
                  </VChip>
                </div>
                <div class="text-h6 font-weight-bold text-primary mb-1">
                  {{ formatCurrency(item.amount || 0) }}
                </div>
                <div v-if="item.remaining_balance < item.amount" class="text-caption text-success mb-2">
                  متبقي: {{ formatCurrency(item.remaining_balance) }}
                </div>
                <div class="text-body-2 text-medium-emphasis mb-2">
                  {{ getRepaymentTypeLabel(item.repayment_type) }}
                  <span v-if="item.installment_months"> ({{ item.installment_months }} شهر)</span>
                </div>
                <div class="text-caption text-medium-emphasis mb-3">
                  {{ item.created_at ? formatDate(item.created_at) : '—' }}
                  <span v-if="item.created_at"> · {{ formatTime(item.created_at) }}</span>
                </div>
                <div class="d-flex flex-wrap gap-2 justify-end">
                  <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                  <VBtn size="small" variant="tonal" color="primary" @click="router.visit(`/hr/salary-advance-requests/${item.id}`)">
                    <VIcon icon="tabler-eye" start size="18" />
                    عرض
                  </VBtn>
                  <template v-if="hasPermission('hr.salary_advance.view') && item.status === 'pending_hr_review' && item.user_id === authUser?.id">
                    <VBtn size="small" variant="tonal" color="info" @click="router.visit(`/hr/salary-advance-requests/${item.id}/edit`)">
                      <VIcon icon="tabler-edit" start size="18" />
                      تعديل
                    </VBtn>
                    <VBtn size="small" variant="tonal" color="error" @click="deleteRequest(item)">
                      <VIcon icon="tabler-trash" start size="18" />
                      حذف
                    </VBtn>
                  </template>
                </div>
              </VCardText>
            </VCard>
            <div v-if="salaryAdvTotalPages > 1" class="d-flex justify-center pb-2">
              <CrmPagination
                :model-value="currentPage + 1"
                :length="salaryAdvTotalPages"
                @update:model-value="goToSalaryAdvPage"
              />
            </div>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد طلبات سلف"
            :description="emptySalaryAdvanceDescription"
            icon="tabler-cash-off"
          >
            <VBtn
              v-if="hasSalaryAdvanceFilters"
              variant="tonal"
              color="secondary"
              @click="resetSalaryAdvanceFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else-if="hasPermission('hr.salary_advance.view')"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/salary-advance-requests/create')"
            >
              تقديم طلب جديد
            </VBtn>
          </DsEmptyState>
        </div>

        <!-- سطح المكتب: جدول -->
        <div class="salary-adv-desktop-table">
          <VDataTableServer
            v-model:items-per-page="itemsPerPage"
            :page="currentPage + 1" @update:page="(v: number) => currentPage = v - 1"
            :headers="headers"
            :items="requestsList"
            :items-length="totalRequests"
            item-value="id"
            class="glass-table text-no-wrap"
            @update:options="updateOptions"
          >
            <!-- User -->
            <template #item.user="{ item }">
              <div class="d-flex align-center py-2">
                <VAvatar size="34" :color="item.user?.name ? 'primary' : 'secondary'" variant="tonal" class="me-3">
                  <span v-if="item.user?.name">{{ item.user.name.charAt(0) }}</span>
                  <VIcon v-else icon="tabler-user" size="18" />
                </VAvatar>
                <div class="d-flex flex-column">
                  <span class="text-body-1 font-weight-medium mb-0">{{ item.user?.name || 'غير معروف' }}</span>
                  <span class="text-caption text-medium-emphasis">{{ item.user?.email }}</span>
                </div>
              </div>
            </template>
            <template #item.employee_code="{ item }">
              <span class="text-no-wrap">{{ item.user?.employee_code || '—' }}</span>
            </template>
            <template #item.phone="{ item }">
              <bdi dir="ltr" class="text-no-wrap">{{ item.user?.phone || '—' }}</bdi>
            </template>

            <!-- Amount -->
            <template #item.amount="{ item }">
              <div class="d-flex flex-column">
                <span class="text-body-1 font-weight-bold text-primary">{{ formatCurrency(item.amount || 0) }}</span>
                <span v-if="item.remaining_balance < item.amount" class="text-caption text-success font-weight-medium">
                  متبقي: {{ formatCurrency(item.remaining_balance) }}
                </span>
              </div>
            </template>

            <!-- Repayment Type -->
            <template #item.repayment_type="{ item }">
              <div class="d-flex align-center text-body-2">
                <VIcon :icon="item.repayment_type === 'installments' ? 'tabler-calendar-stats' : 'tabler-cash-banknote'" size="18" class="me-2 text-medium-emphasis" />
                {{ getRepaymentTypeLabel(item.repayment_type) }}
                <span v-if="item.installment_months" class="ms-1 text-caption">({{ item.installment_months }})</span>
              </div>
            </template>

            <!-- Status -->
            <template #item.status="{ item }">
              <VChip
                :color="getStatusColor(item.status)"
                size="small"
                variant="tonal"
                class="font-weight-medium rounded-pill px-3"
              >
                <template #prepend>
                  <div :class="`status-dot me-2 bg-${getStatusColor(item.status)}`" />
                </template>
                {{ getStatusLabel(item.status) }}
              </VChip>
            </template>

            <!-- Created At -->
            <template #item.created_at="{ item }">
              <div class="d-flex flex-column">
                <span class="text-body-2">{{ item.created_at ? formatDate(item.created_at) : '-' }}</span>
                <span class="text-caption text-medium-emphasis">{{ item.created_at ? formatTime(item.created_at) : '' }}</span>
              </div>
            </template>

            <!-- Actions -->
            <template #item.actions="{ item }">
              <div class="d-flex justify-end gap-2">
                <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                <VTooltip text="عرض التفاصيل" location="top">
                  <template #activator="{ props: tProps }">
                    <VBtn
                      v-bind="tProps"
                      icon
                      size="small"
                      variant="text"
                      color="primary"
                      @click="router.visit(`/hr/salary-advance-requests/${item.id}`)"
                    >
                      <VIcon size="20" icon="tabler-eye" />
                    </VBtn>
                  </template>
                </VTooltip>

                <template v-if="hasPermission('hr.salary_advance.view') && item.status === 'pending_hr_review' && item.user_id === authUser?.id">
                  <VTooltip text="تعديل" location="top">
                    <template #activator="{ props: tProps }">
                      <VBtn
                        v-bind="tProps"
                        icon
                        size="small"
                        variant="text"
                        color="info"
                        @click="router.visit(`/hr/salary-advance-requests/${item.id}/edit`)"
                      >
                        <VIcon size="20" icon="tabler-edit" />
                      </VBtn>
                    </template>
                  </VTooltip>
                  <VTooltip text="حذف" location="top">
                    <template #activator="{ props: tProps }">
                      <VBtn
                        v-bind="tProps"
                        icon
                        size="small"
                        variant="text"
                        color="error"
                        @click="deleteRequest(item)"
                      >
                        <VIcon size="20" icon="tabler-trash" />
                      </VBtn>
                    </template>
                  </VTooltip>
                </template>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد طلبات سلف"
                :description="emptySalaryAdvanceDescription"
                icon="tabler-cash-off"
              >
                <VBtn
                  v-if="hasSalaryAdvanceFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetSalaryAdvanceFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="hasPermission('hr.salary_advance.view')"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/hr/salary-advance-requests/create')"
                >
                  تقديم طلب جديد
                </VBtn>
              </DsEmptyState>
            </template>
          </VDataTableServer>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.bg-gradient-primary {
  background: linear-gradient(135deg, var(--brand-primary) 0%, #94A3B8 100%) !important;
}

.status-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
}

.glass-field :deep(.v-field) {
  background: rgba(var(--v-theme-surface), 0.05) !important;
  border-radius: 8px !important;
}

.glass-table :deep(thead) {
  background: rgba(var(--v-theme-surface), 0.03) !important;
}

.glass-table :deep(tr:hover) {
  background: rgba(var(--v-theme-primary), 0.02) !important;
}

.border-bottom {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.1) !important;
}

.bg-light-primary { background-color: rgba(var(--v-theme-primary), 0.1) !important; }
.bg-light-success { background-color: rgba(var(--v-theme-success), 0.1) !important; }
.bg-light-warning { background-color: rgba(var(--v-theme-warning), 0.1) !important; }
.bg-light-error { background-color: rgba(var(--v-theme-error), 0.1) !important; }
.bg-light-info { background-color: rgba(var(--v-theme-info), 0.1) !important; }

@media (min-width: 640px) {
  .salary-advance-filter-status { min-width: min(150px, 100%); }
  .salary-advance-filter-employee { min-width: min(200px, 100%); }
}
@media (max-width: 639px) {
  .salary-advance-filter-status,
  .salary-advance-filter-employee { min-width: 0; flex: 1 1 100%; max-width: 100%; }
}

.salary-adv-mobile-records {
  display: none;
  @media (max-width: 919px) {
    display: block;
  }
}

.salary-adv-desktop-table {
  @media (max-width: 919px) {
    display: none !important;
  }
}

.salary-adv-mobile-card {
  border-radius: 12px !important;
}
</style>
