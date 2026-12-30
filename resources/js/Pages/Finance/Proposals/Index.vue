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
  proposals: any
  stats?: {
    total: number
    draft: number
    sent: number
    accepted: number
    rejected: number
  }
  clients?: Array<{ id: number; name: string; email: string }>
  filters?: {
    search?: string
    status?: string
    client_id?: number
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.proposals.create',
    edit: 'finance.proposals.edit',
    delete: 'finance.proposals.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete, showAlert } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم المقترح', key: 'proposal_number', sortable: true },
  { title: 'العميل', key: 'client_name', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'العملة', key: 'currency' },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'تاريخ المقترح', key: 'proposal_date', sortable: true },
  { title: 'تاريخ الانتهاء', key: 'expiry_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedClient = ref(props.filters?.client_id || '')
const itemsPerPage = ref(props.proposals?.per_page || 15)
const page = ref((props.proposals?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'created_at')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.proposals?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const proposalsList = computed(() => {
  if (!props.proposals?.data)
    return []
  return props.proposals.data.map((proposal: any) => ({
    ...proposal,
    status_color: getStatusColor(proposal.status),
    status_label: getStatusLabel(proposal.status),
  }))
})

const totalProposals = computed(() => {
  return props.proposals?.total || 0
})

const proposalsTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalProposals.value / per))
})

function goToProposalsPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/proposals', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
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

  router.get('/finance/proposals', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    client_id: selectedClient.value || undefined,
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
  { title: 'مرسلة', value: 'sent' },
  { title: 'مقبولة', value: 'accepted' },
  { title: 'مرفوضة', value: 'rejected' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    accepted: 'success',
    rejected: 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    sent: 'مرسلة',
    accepted: 'مقبولة',
    rejected: 'مرفوضة',
  }
  return labels[status] || 'غير محدد'
}

async function confirmDelete(item: { id: number; proposal_number: string }) {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف المقترح ${item.proposal_number}؟`)))
    return
  router.delete(`/finance/proposals/${item.id}`, {
    preserveScroll: true,
    onError: (errors: any) => {
      if (errors?.delete)
        showAlert(errors.delete, 'error')
    },
  })
}

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

const hasProposalsFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedClient.value),
)

function resetProposalsFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedClient.value = ''
  page.value = 0
  router.get('/finance/proposals', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyProposalsDescription = computed(() =>
  hasProposalsFilters.value
    ? 'لا توجد مقترحات تطابق البحث أو العميل أو الحالة. جرّب مسح المرشحات أو توسيع المعايير.'
    : 'لا توجد مقترحات مالية بعد. أنشئ أول مقترحاً لمشاركته مع العميل ومتابعة حالته.',
)
const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `حالة المقترح: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  selectedClient.value && { label: `العميل: ${((props.clients ?? []).map(c => ({ title: c.name, value: c.id })) as any[]).find(o => (o?.value ?? o) == selectedClient.value)?.title ?? selectedClient.value}`, clear: () => { selectedClient.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Proposals')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="المقترحات"
      icon="tabler-file-text"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/proposals/create')"
        >
          إنشاء مقترح
        </VBtn>

      </template>
    </AppPageHeader>

    <VRow>
      <!-- Statistics Cards -->
      <VCol
        v-if="stats"
        cols="12"
        sm="6"
        md="3"
      >
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-body-2 mb-1">
                  إجمالي المقترحات
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total || 0 }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-file-proposal"
                  size="28"
                />
              </VAvatar>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Proposals Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة المقترحات"
          :chips="filterChips"
          @reset="resetProposalsFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن مقترح..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن مقترح..."
                prepend-inner-icon="tabler-search"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>
          <template #filters>
              <AppSelect
                v-if="statusOptions"
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedStatus"
                :items="statusOptions"
                placeholder="حالة المقترح"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
              <AppSelect
                v-if="clients"
                hide-details
                density="compact"
                style="max-inline-size: 240px; min-inline-size: 180px"
                v-model="selectedClient"
                :items="clients.map(c => ({ title: c.name, value: c.id }))"
                placeholder="العميل"
                clearable
                @update:model-value="updateOptions({ page: 1, itemsPerPage, sortBy: [{ key: sortBy, order: orderBy }] })"
              />
          </template>

            <div
              v-if="showMobileCards"
              class="prop-mobile-stack"
            >
              <template v-if="proposalsList.length">
                <VCard
                  v-for="item in proposalsList"
                  :key="item.id"
                  variant="outlined"
                  class="prop-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/proposals/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.proposal_number || `PROP-${item.id}` }}
                      </Link>
                      <VChip
                        :color="item.status_color"
                        size="small"
                        label
                        class="flex-shrink-0"
                      >
                        {{ item.status_label || item.status }}
                      </VChip>
                    </div>
                    <div class="text-body-2 font-weight-medium mb-2">
                      {{ item.client_name || '—' }}
                    </div>
                    <div class="text-h6 font-weight-bold text-primary mb-2">
                      {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      <span>المقترح: {{ item.proposal_date ? formatDate(item.proposal_date) : '—' }}</span>
                      <span class="mx-1">·</span>
                      <span>انتهاء: {{ item.expiry_date ? formatDate(item.expiry_date) : '—' }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/proposals/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit && ['draft', 'sent'].includes(item.status)"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/proposals/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete && ['draft', 'sent'].includes(item.status)"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="confirmDelete(item)"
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
                title="لا توجد مقترحات"
                :description="emptyProposalsDescription"
                icon="tabler-file-invoice"
              >
                <VBtn
                  v-if="hasProposalsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetProposalsFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/proposals/create')"
                >
                  إنشاء مقترح
                </VBtn>
              </DsEmptyState>
              <div
                v-if="proposalsList.length && proposalsTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="proposalsTotalPages"
                  @update:model-value="goToProposalsPage"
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
              :items="proposalsList"
              :items-length="totalProposals"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.proposal_number="{ item }">
                <Link
                  :href="`/finance/proposals/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.proposal_number || `PROP-${item.id}` }}
                </Link>
              </template>

              <template #item.amount="{ item }">
                <span class="font-weight-medium">
                  {{ formatCurrency(item.amount || 0, item.currency || 'EGP') }}
                </span>
              </template>

              <template #item.status="{ item }">
                <VChip
                  :color="item.status_color"
                  size="small"
                  label
                >
                  {{ item.status_label || item.status }}
                </VChip>
              </template>

              <template #item.proposal_date="{ item }">
                {{ item.proposal_date ? formatDate(item.proposal_date) : '-' }}
              </template>

              <template #item.expiry_date="{ item }">
                {{ item.expiry_date ? formatDate(item.expiry_date) : '-' }}
              </template>

              <template #item.actions="{ item }">
                <AppCrudActions
                  :can="{ edit: true, delete: true }"
                  :show-url="`/finance/proposals/${item.id}`"
                  :edit-url="canEdit && ['draft', 'sent'].includes(item.status) ? `/finance/proposals/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete && ['draft', 'sent'].includes(item.status)"
                  external-confirm
                  @delete="confirmDelete(item)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد مقترحات"
                  :description="emptyProposalsDescription"
                  icon="tabler-file-invoice"
                >
                  <VBtn
                    v-if="hasProposalsFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetProposalsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/proposals/create')"
                  >
                    إنشاء مقترح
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
.prop-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
