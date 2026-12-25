<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints, watchDebounced } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { goListExport } from '@/utils/listExport'
import { usePermissionStore } from '@/stores/permissionStore'

const props = defineProps<{
  tickets: any
  stats: {
    total: number
    open: number
    pending: number
    resolved: number
    closed: number
  }
  agents: Array<{ id: number; name: string }>
  filters: {
    search?: string
    status?: string
    priority?: string
    type?: string
    assigned_to?: string
    date_from?: string
    date_to?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean; export?: boolean }
}>()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const permissionStore = usePermissionStore()

const { canCreate, canEdit, canDelete, isSuperAdmin } = useCrudCan(
  { create: 'tickets.create', edit: 'tickets.edit', delete: 'tickets.delete' },
  () => props.can,
)

const canExport = computed(
  () =>
    isSuperAdmin.value
    || Boolean(props.can?.export)
    || permissionStore.hasPermission('tickets.export'),
)

const headers = [
  { title: 'رقم التذكرة', key: 'ticketNumber' },
  { title: 'الموضوع', key: 'subject' },
  { title: 'الطالب', key: 'requester' },
  { title: 'الحالة', key: 'status' },
  { title: 'الأولوية', key: 'priority' },
  { title: 'النوع', key: 'type' },
  { title: 'الوكيل', key: 'agent' },
  { title: 'تاريخ الإنشاء', key: 'requestedOn' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || 'all')
const selectedPriority = ref(props.filters?.priority || 'all')
const selectedType = ref(props.filters?.type || 'all')
const selectedAgent = ref(props.filters?.assigned_to || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')

const statusOptions = [
  { title: 'الجميع', value: 'all' },
  { title: 'مفتوحة', value: 'open' },
  { title: 'معلقة', value: 'pending' },
  { title: 'محلولة', value: 'resolved' },
  { title: 'مغلقة', value: 'closed' },
]

const priorityOptions = [
  { title: 'الجميع', value: 'all' },
  { title: 'منخفضة', value: 'low' },
  { title: 'متوسطة', value: 'medium' },
  { title: 'عالية', value: 'high' },
  { title: 'عاجلة', value: 'urgent' },
]

const typeOptions = [
  { title: 'الجميع', value: 'all' },
  { title: 'دعم فني', value: 'support' },
  { title: 'خلل تقني', value: 'bug' },
  { title: 'طلب ميزة', value: 'feature' },
  { title: 'استفسار', value: 'inquiry' },
  { title: 'شكوى', value: 'complaint' },
  { title: 'عام', value: 'general' },
]

const agentOptions = computed(() => [
  { title: 'الجميع', value: '' },
  ...props.agents.map(a => ({ title: a.name, value: String(a.id) })),
])

const hasActiveFilters = computed(() =>
  Boolean(
    search.value
    || selectedStatus.value !== 'all'
    || selectedPriority.value !== 'all'
    || selectedType.value !== 'all'
    || selectedAgent.value
    || dateFrom.value
    || dateTo.value,
  ),
)

const emptyTicketsDescription = computed(() =>
  hasActiveFilters.value
    ? 'لم نجد تذاكر تطابق المرشحات الحالية. جرّب تغيير المعايير أو مسحها.'
    : 'لا توجد تذاكر بعد. يمكنك إنشاء تذكرة جديدة عند الحاجة.',
)

function ticketsQuery(pageNum: number) {
  return {
    page: pageNum,
    search: search.value || undefined,
    status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
    priority: selectedPriority.value !== 'all' ? selectedPriority.value : undefined,
    type: selectedType.value !== 'all' ? selectedType.value : undefined,
    assigned_to: selectedAgent.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
  }
}

function applyFilters() {
  router.get('/tickets', ticketsQuery(1), {
    preserveState: true,
    preserveScroll: true,
  })
}

function setQuickStatus(status: 'all' | 'open' | 'pending' | 'resolved' | 'closed') {
  selectedStatus.value = status
}

function resetFilters() {
  search.value = ''
  selectedStatus.value = 'all'
  selectedPriority.value = 'all'
  selectedType.value = 'all'
  selectedAgent.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  applyFilters()
}

function goToTicketsPage(p: number) {
  if (p < 1)
    return
  router.get('/tickets', ticketsQuery(p), {
    preserveState: true,
    preserveScroll: true,
  })
}

const ticketsData = computed(() => props.tickets?.data ?? [])

// Debounce search only — typing was firing an Inertia round-trip per keystroke (slow / janky on mobile).
watchDebounced(
  search,
  () => {
    applyFilters()
  },
  { debounce: 400, maxWait: 2500 },
)

watch(
  [selectedStatus, selectedPriority, selectedType, selectedAgent, dateFrom, dateTo],
  () => {
    applyFilters()
  },
)

function ticketsExportQuery() {
  return {
    search: search.value || undefined,
    status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
    priority: selectedPriority.value !== 'all' ? selectedPriority.value : undefined,
    type: selectedType.value !== 'all' ? selectedType.value : undefined,
    assigned_to: selectedAgent.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
  }
}

function exportTicketsCsv() {
  goListExport('/tickets/export', 'csv', ticketsExportQuery())
}
</script>

<template>
  <Head title="الشكاوي" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="table-card">
          <VCardTitle class="tickets-index-toolbar d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between flex-wrap gap-4">
            <h5 class="text-h5 mb-0 text-center text-sm-start">
              الشكاوي
            </h5>
            <div
              class="tickets-index-toolbar__actions d-flex gap-2 flex-wrap"
              :class="{ 'justify-center': showMobileCards }"
            >
              <VBtn
                v-if="canExport"
                variant="tonal"
                color="secondary"
                :block="showMobileCards"
                class="tickets-index-toolbar__btn"
                @click="exportTicketsCsv"
              >
                <VIcon icon="tabler-download" />
                تصدير CSV
              </VBtn>
              <VBtn
                v-if="canCreate"
                prepend-icon="tabler-plus"
                :block="showMobileCards"
                class="tickets-index-toolbar__btn"
                @click="router.visit('/tickets/create')"
              >
                إضافة جديد
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <div class="tickets-hero mb-4">
              <div class="tickets-quick-filters d-flex flex-wrap align-center gap-2">
                <VChip
                  :color="selectedStatus === 'all' ? 'primary' : undefined"
                  :variant="selectedStatus === 'all' ? 'flat' : 'tonal'"
                  class="tickets-quick-chip"
                  size="large"
                  @click="setQuickStatus('all')"
                >
                  <VIcon icon="tabler-layout-grid" size="18" class="me-1" />
                  الكل
                </VChip>
                <VChip
                  :color="selectedStatus === 'open' ? 'warning' : undefined"
                  :variant="selectedStatus === 'open' ? 'flat' : 'tonal'"
                  class="tickets-quick-chip"
                  size="large"
                  @click="setQuickStatus('open')"
                >
                  <VIcon icon="tabler-alert-circle" size="18" class="me-1" />
                  المفتوحة
                </VChip>
                <VChip
                  :color="selectedStatus === 'pending' ? 'info' : undefined"
                  :variant="selectedStatus === 'pending' ? 'flat' : 'tonal'"
                  class="tickets-quick-chip"
                  size="large"
                  @click="setQuickStatus('pending')"
                >
                  <VIcon icon="tabler-hourglass" size="18" class="me-1" />
                  المعلقة
                </VChip>
                <VChip
                  :color="selectedStatus === 'resolved' ? 'success' : undefined"
                  :variant="selectedStatus === 'resolved' ? 'flat' : 'tonal'"
                  class="tickets-quick-chip"
                  size="large"
                  @click="setQuickStatus('resolved')"
                >
                  <VIcon icon="tabler-circle-check" size="18" class="me-1" />
                  المحلولة
                </VChip>
                <VChip
                  :color="selectedStatus === 'closed' ? 'secondary' : undefined"
                  :variant="selectedStatus === 'closed' ? 'flat' : 'tonal'"
                  class="tickets-quick-chip"
                  size="large"
                  @click="setQuickStatus('closed')"
                >
                  <VIcon icon="tabler-archive" size="18" class="me-1" />
                  المغلقة
                </VChip>
              </div>
              <div v-if="hasActiveFilters" class="mt-3 d-flex justify-end">
                <VBtn
                  variant="text"
                  color="secondary"
                  prepend-icon="tabler-rotate-2"
                  size="small"
                  @click="resetFilters"
                >
                  إعادة تعيين المرشحات
                </VBtn>
              </div>
            </div>

            <!-- بطاقات الإحصائيات — شبكة بعرض كامل وألوان أوضح -->
            <div
              class="tickets-stats-grid mb-4"
              role="list"
              aria-label="ملخص حالات التذاكر"
            >
              <VCard
                class="tickets-stat-card tickets-stat-card--total"
                variant="flat"
                elevation="0"
                role="listitem"
              >
                <div class="tickets-stat-card__inner">
                  <div class="tickets-stat-card__icon-wrap">
                    <VIcon icon="tabler-ticket" size="22" />
                  </div>
                  <div class="tickets-stat-card__body">
                    <div class="tickets-stat-card__label">
                      الإجمالي
                    </div>
                    <div class="tickets-stat-card__value">
                      {{ stats.total }}
                    </div>
                  </div>
                </div>
              </VCard>
              <VCard
                class="tickets-stat-card tickets-stat-card--open"
                variant="flat"
                elevation="0"
                role="listitem"
              >
                <div class="tickets-stat-card__inner">
                  <div class="tickets-stat-card__icon-wrap">
                    <VIcon icon="tabler-alert-circle" size="22" />
                  </div>
                  <div class="tickets-stat-card__body">
                    <div class="tickets-stat-card__label">
                      مفتوحة
                    </div>
                    <div class="tickets-stat-card__value">
                      {{ stats.open }}
                    </div>
                  </div>
                </div>
              </VCard>
              <VCard
                class="tickets-stat-card tickets-stat-card--pending"
                variant="flat"
                elevation="0"
                role="listitem"
              >
                <div class="tickets-stat-card__inner">
                  <div class="tickets-stat-card__icon-wrap">
                    <VIcon icon="tabler-hourglass" size="22" />
                  </div>
                  <div class="tickets-stat-card__body">
                    <div class="tickets-stat-card__label">
                      معلقة
                    </div>
                    <div class="tickets-stat-card__value">
                      {{ stats.pending }}
                    </div>
                  </div>
                </div>
              </VCard>
              <VCard
                class="tickets-stat-card tickets-stat-card--resolved"
                variant="flat"
                elevation="0"
                role="listitem"
              >
                <div class="tickets-stat-card__inner">
                  <div class="tickets-stat-card__icon-wrap">
                    <VIcon icon="tabler-circle-check" size="22" />
                  </div>
                  <div class="tickets-stat-card__body">
                    <div class="tickets-stat-card__label">
                      محلولة
                    </div>
                    <div class="tickets-stat-card__value">
                      {{ stats.resolved }}
                    </div>
                  </div>
                </div>
              </VCard>
              <VCard
                class="tickets-stat-card tickets-stat-card--closed"
                variant="flat"
                elevation="0"
                role="listitem"
              >
                <div class="tickets-stat-card__inner">
                  <div class="tickets-stat-card__icon-wrap">
                    <VIcon icon="tabler-archive" size="22" />
                  </div>
                  <div class="tickets-stat-card__body">
                    <div class="tickets-stat-card__label">
                      مغلقة
                    </div>
                    <div class="tickets-stat-card__value">
                      {{ stats.closed }}
                    </div>
                  </div>
                </div>
              </VCard>
            </div>

            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="3"
              >
                <AppTextField
                  v-model="search"
                  prepend-inner-icon="tabler-search"
                  label="بحث"
                  placeholder="ابحث عن تذكرة..."
                  clearable
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  label="الحالة"
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedPriority"
                  :items="priorityOptions"
                  label="الأولوية"
                />
              </VCol>
              <VCol
                cols="12"
                md="2"
              >
                <AppSelect
                  v-model="selectedType"
                  :items="typeOptions"
                  label="النوع"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedAgent"
                  :items="agentOptions"
                  label="الوكيل"
                  clearable
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateFrom"
                  label="من تاريخ"
                  clearable
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateTo"
                  label="إلى تاريخ"
                  clearable
                />
              </VCol>
            </VRow>

            <!-- موبايل/تابلت: بطاقات -->
            <div
              v-if="showMobileCards"
              class="tickets-mobile-wrap"
            >
              <div
                v-if="ticketsData.length"
                class="tickets-mobile-stack"
                role="list"
                aria-label="قائمة الشكاوي"
              >
                <VCard
                  v-for="ticket in ticketsData"
                  :key="ticket.id"
                  class="ticket-mobile-card mb-3"
                  variant="outlined"
                  elevation="0"
                  role="listitem"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <span class="ticket-mobile-num text-medium-emphasis">#{{ ticket.ticketNumber }}</span>
                      <div class="d-flex flex-wrap gap-1 justify-end">
                        <VChip
                          :color="ticket.statusColor"
                          size="small"
                        >
                          {{ ticket.statusLabel }}
                        </VChip>
                        <VChip
                          :color="ticket.priorityColor"
                          size="small"
                          variant="tonal"
                        >
                          {{ ticket.priorityLabel }}
                        </VChip>
                      </div>
                    </div>
                    <Link
                      :href="`/tickets/${ticket.id}`"
                      class="text-h6 font-weight-bold text-primary text-decoration-none ticket-mobile-subject"
                    >
                      {{ ticket.subject }}
                    </Link>
                    <p class="text-body-2 text-medium-emphasis mt-2 mb-0">
                      <VIcon icon="tabler-user" size="16" class="me-1 opacity-60" />
                      {{ ticket.requester?.name ?? '—' }}
                    </p>
                    <div class="d-flex flex-wrap gap-x-4 gap-y-1 mt-2 text-caption text-medium-emphasis">
                      <span>{{ ticket.typeLabel }}</span>
                      <span><VIcon icon="tabler-headset" size="14" class="me-1 opacity-60" />{{ ticket.agent || '—' }}</span>
                    </div>
                    <p class="text-caption text-medium-emphasis mt-2 mb-0">
                      <VIcon icon="tabler-calendar" size="14" class="me-1 opacity-60" />
                      {{ formatDate(ticket.requestedOn) }}
                    </p>
                    <div class="mt-3 pt-3 ticket-mobile-actions">
                      <AppCrudActions
                        :show-url="`/tickets/${ticket.id}`"
                        :edit-url="`/tickets/${ticket.id}/edit`"
                        :delete-url="`/tickets/${ticket.id}`"
                        permission-edit="tickets.edit"
                        permission-delete="tickets.delete"
                        delete-confirm-message="هل أنت متأكد من حذف هذه التذكرة؟"
                        size="small"
                      />
                    </div>
                  </VCardText>
                </VCard>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد تذاكر"
                :description="emptyTicketsDescription"
                icon="tabler-ticket-off"
              >
                <VBtn
                  v-if="hasActiveFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetFilters"
                >
                  إعادة تعيين الفلاتر
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/tickets/create')"
                >
                  تذكرة جديدة
                </VBtn>
              </DsEmptyState>
            </div>

            <!-- جدول: شاشات واسعة -->
            <div v-else class="tickets-table-wrap">
              <VTable>
                <thead>
                  <tr>
                    <th
                      v-for="header in headers"
                      :key="header.key"
                    >
                      {{ header.title }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="ticket in ticketsData"
                    :key="ticket.id"
                  >
                    <td class="text-no-wrap">
                      {{ ticket.ticketNumber }}
                    </td>
                    <td class="ticket-cell-subject">
                      <Link :href="`/tickets/${ticket.id}`" class="text-decoration-none font-weight-medium">
                        {{ ticket.subject }}
                      </Link>
                    </td>
                    <td>{{ ticket.requester?.name ?? '—' }}</td>
                    <td>
                      <VChip
                        :color="ticket.statusColor"
                        size="small"
                      >
                        {{ ticket.statusLabel }}
                      </VChip>
                    </td>
                    <td>
                      <VChip
                        :color="ticket.priorityColor"
                        size="small"
                        variant="tonal"
                      >
                        {{ ticket.priorityLabel }}
                      </VChip>
                    </td>
                    <td>{{ ticket.typeLabel }}</td>
                    <td>{{ ticket.agent }}</td>
                    <td class="text-no-wrap">
                      {{ formatDate(ticket.requestedOn) }}
                    </td>
                    <td>
                      <AppCrudActions
                        :show-url="`/tickets/${ticket.id}`"
                        :edit-url="`/tickets/${ticket.id}/edit`"
                        :delete-url="`/tickets/${ticket.id}`"
                        permission-edit="tickets.edit"
                        permission-delete="tickets.delete"
                        delete-confirm-message="هل أنت متأكد من حذف هذه التذكرة؟"
                        size="small"
                      />
                    </td>
                  </tr>
                  <tr v-if="!ticketsData.length">
                    <td colspan="9" class="pa-0">
                      <DsEmptyState
                        compact
                        title="لا توجد تذاكر"
                        :description="emptyTicketsDescription"
                        icon="tabler-ticket-off"
                      >
                        <VBtn
                          v-if="hasActiveFilters"
                          variant="tonal"
                          color="secondary"
                          @click="resetFilters"
                        >
                          إعادة تعيين الفلاتر
                        </VBtn>
                        <VBtn
                          v-else-if="canCreate"
                          color="primary"
                          prepend-icon="tabler-plus"
                          @click="router.visit('/tickets/create')"
                        >
                          تذكرة جديدة
                        </VBtn>
                      </DsEmptyState>
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>

            <!-- Pagination (يحافظ على المرشحات) -->
            <div
              v-if="tickets.links && tickets.links.length > 3"
              class="d-flex justify-center mt-4"
            >
              <CrmPagination
                :model-value="tickets.current_page"
                :length="tickets.last_page"
                @update:model-value="goToTicketsPage"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.tickets-mobile-wrap {
  max-width: 100%;
  overflow: hidden;
}
.ticket-mobile-card {
  border-radius: 12px !important;
  transition: box-shadow 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(var(--v-theme-on-surface), 0.08);
  }
}
.ticket-mobile-num {
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.03em;
}
.ticket-mobile-subject {
  display: inline-block;
  line-height: 1.35;
  word-break: break-word;
}
.ticket-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), 0.35);
}
.tickets-hero {
  border: 1px solid rgba(var(--v-border-color), 0.38);
  border-radius: 16px;
  padding: 1rem 1.125rem;
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-primary), 0.07),
    rgba(var(--v-theme-surface), 0.98) 55%,
    rgb(var(--v-theme-surface))
  );
  box-shadow: 0 1px 0 rgba(var(--v-theme-on-surface), 0.04);
}

.tickets-quick-filters {
  row-gap: 0.5rem;
}

.tickets-quick-chip {
  cursor: pointer;
  user-select: none;
  font-weight: 600 !important;
  letter-spacing: 0.01em;
  transition:
    transform 0.15s ease,
    box-shadow 0.2s ease;
}

.tickets-quick-chip:hover {
  transform: translateY(-1px);
  box-shadow: 0 4px 14px rgba(var(--v-theme-on-surface), 0.08);
}

/* شبكة الإحصائيات — خمس أعمدة متساوية على الشاشات العريضة */
.tickets-stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10.5rem, 1fr));
  gap: 0.875rem 1rem;
  width: 100%;
}

@media (min-width: 1200px) {
  .tickets-stats-grid {
    grid-template-columns: repeat(5, minmax(0, 1fr));
  }
}

.tickets-stat-card {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-border-color), 0.42) !important;
  background: rgb(var(--v-theme-surface)) !important;
  overflow: hidden;
  transition:
    box-shadow 0.2s ease,
    border-color 0.2s ease,
    transform 0.15s ease;
}

.tickets-stat-card:hover {
  box-shadow: 0 10px 28px rgba(var(--v-theme-on-surface), 0.09);
  transform: translateY(-2px);
}

.tickets-stat-card__inner {
  display: flex;
  align-items: center;
  gap: 0.875rem;
  padding: 1rem 1.125rem;
  min-height: 5.25rem;
}

.tickets-stat-card__body {
  flex: 1 1 auto;
  min-width: 0;
  text-align: start;
}

.tickets-stat-card__label {
  font-size: 0.8125rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.62);
  margin-bottom: 0.2rem;
  letter-spacing: 0.02em;
}

.tickets-stat-card__value {
  font-size: 1.625rem;
  font-weight: 800;
  line-height: 1.15;
  color: rgb(var(--v-theme-on-surface));
  font-variant-numeric: tabular-nums;
}

.tickets-stat-card__icon-wrap {
  flex-shrink: 0;
  width: 46px;
  height: 46px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.tickets-stat-card--total {
  border-inline-start: 4px solid rgb(var(--v-theme-primary)) !important;
  background: linear-gradient(
    90deg,
    rgba(var(--v-theme-primary), 0.1),
    rgb(var(--v-theme-surface)) 42%
  ) !important;
}

.tickets-stat-card--total .tickets-stat-card__icon-wrap {
  background: rgba(var(--v-theme-primary), 0.18);
  color: rgb(var(--v-theme-primary));
}

.tickets-stat-card--open {
  border-inline-start: 4px solid rgb(var(--v-theme-warning)) !important;
  background: linear-gradient(
    90deg,
    rgba(var(--v-theme-warning), 0.12),
    rgb(var(--v-theme-surface)) 42%
  ) !important;
}

.tickets-stat-card--open .tickets-stat-card__icon-wrap {
  background: rgba(var(--v-theme-warning), 0.22);
  color: rgb(var(--v-theme-warning));
}

.tickets-stat-card--pending {
  border-inline-start: 4px solid rgb(var(--v-theme-info)) !important;
  background: linear-gradient(
    90deg,
    rgba(var(--v-theme-info), 0.11),
    rgb(var(--v-theme-surface)) 42%
  ) !important;
}

.tickets-stat-card--pending .tickets-stat-card__icon-wrap {
  background: rgba(var(--v-theme-info), 0.2);
  color: rgb(var(--v-theme-info));
}

.tickets-stat-card--resolved {
  border-inline-start: 4px solid rgb(var(--v-theme-success)) !important;
  background: linear-gradient(
    90deg,
    rgba(var(--v-theme-success), 0.11),
    rgb(var(--v-theme-surface)) 42%
  ) !important;
}

.tickets-stat-card--resolved .tickets-stat-card__icon-wrap {
  background: rgba(var(--v-theme-success), 0.2);
  color: rgb(var(--v-theme-success));
}

.tickets-stat-card--closed {
  border-inline-start: 4px solid rgba(var(--v-theme-on-surface), 0.35) !important;
  background: linear-gradient(
    90deg,
    rgba(var(--v-theme-on-surface), 0.06),
    rgb(var(--v-theme-surface)) 42%
  ) !important;
}

.tickets-stat-card--closed .tickets-stat-card__icon-wrap {
  background: rgba(var(--v-theme-on-surface), 0.1);
  color: rgba(var(--v-theme-on-surface), 0.65);
}
.tickets-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.ticket-cell-subject {
  min-inline-size: 220px;
  max-inline-size: 360px;
}

@media (max-width: 919.98px) {
  .tickets-index-toolbar__btn {
    min-height: 44px;
  }
  .tickets-hero {
    padding: 0.75rem;
  }
}
</style>
