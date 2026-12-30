<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { entryTypeLabel } from '@/utils/financeLabels'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  entries: any
  stats: {
    total_entries: number
    draft_entries: number
    posted_entries: number
    total_amount: number
    pending_invoices: number
    pending_payments: number
    pending_expenses: number
    auto_entries_available: number
  }
  suggestedEntries: any[]
  filters: {
    search?: string
    status?: string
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
    create: 'finance.journal_entries.create',
    edit: 'finance.journal_entries.edit',
    delete: 'finance.journal_entries.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const headers = [
  { title: 'رقم القيد', key: 'entry_number', sortable: true },
  { title: 'التاريخ', key: 'entry_date', sortable: true },
  { title: 'الوصف', key: 'description', sortable: true },
  { title: 'المدين', key: 'total_debit', sortable: true },
  { title: 'الدائن', key: 'total_credit', sortable: true },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'النوع', key: 'entry_type' },
  { title: 'طريقة الدفع', key: 'payment_method_label' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.entries?.per_page || 15)
const page = ref((props.entries?.current_page || 1) - 1)
// الفلاتر الفارغة تصل من PHP كـ [] فيصبح .sort دالة المصفوفة وليس اسم عمود
const sortBy = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'entry_date')
const orderBy = ref(props.filters?.direction || 'desc')

watch(() => props.entries?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const entriesList = computed(() => {
  if (!props.entries?.data)
    return []
  return props.entries.data.map((entry: any) => ({
    ...entry,
    status_color: getStatusColor(entry.status),
    status_label: getStatusLabel(entry.status),
  }))
})

const totalEntries = computed(() => {
  return props.entries?.total || 0
})

const journalTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalEntries.value / per))
})

function goToJournalPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/finance/journal-entries', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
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

  router.get('/finance/journal-entries', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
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
  { title: 'مسودة', value: 'draft' },
  { title: 'مرحل', value: 'posted' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    posted: 'success',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    posted: 'مرحل',
  }
  return labels[status] || 'غير محدد'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

async function deleteEntry(entryId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا القيد؟')) {
    router.delete(`/finance/journal-entries/${entryId}`, {
      preserveScroll: true,
    })
  }
}

const hasJournalFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || dateFrom.value || dateTo.value),
)

function resetJournalFilters() {
  search.value = ''
  selectedStatus.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 0
  router.get('/finance/journal-entries', {
    page: 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyJournalDescription = computed(() =>
  hasJournalFilters.value
    ? 'لا توجد قيود تطابق البحث أو الفترة أو الحالة المحددة. جرّب توسيع المعايير أو مسح المرشحات.'
    : 'لا توجد قيود يومية مسجّلة بعد. أضف أول قيد لبدء دفتر الأستاذ العام.',
)
const reload = () => updateOptions({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [{ key: sortBy.value, order: orderBy.value }] })

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; reload() } },
  selectedStatus.value && { label: `الحالة: ${(statusOptions as any[]).find(o => (o?.value ?? o) == selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = ''; reload() } },
  dateFrom.value && { label: `من: ${dateFrom.value}`, clear: () => { dateFrom.value = ''; reload() } },
  dateTo.value && { label: `إلى: ${dateTo.value}`, clear: () => { dateTo.value = ''; reload() } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head :title="t('Journal Entries')" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader
      title="قيود اليومية"
      icon="tabler-book"
    >
      <template #actions>
        <TechnicalOfficeImportButton
          v-if="canCreate"
          url="/finance/journal-entries/import"
          template-url="/finance/journal-entries/import/template"
        />
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/journal-entries/create')"
        >
          إضافة قيد جديد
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
                  إجمالي القيود
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ stats.total_entries }}
                </h3>
              </div>
              <VAvatar
                color="primary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-book"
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
                  مسودة
                </p>
                <h3 class="text-h5 font-weight-bold text-secondary">
                  {{ stats.draft_entries }}
                </h3>
              </div>
              <VAvatar
                color="secondary"
                variant="tonal"
                size="56"
              >
                <VIcon
                  icon="tabler-file-dots"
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
                  مرحلة
                </p>
                <h3 class="text-h5 font-weight-bold text-success">
                  {{ stats.posted_entries }}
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

      <!-- Journal Entries Table -->
      <VCol cols="12">
        <DsTableCard
          title="قائمة قيود اليومية"
          :chips="filterChips"
          @reset="resetJournalFilters"
        >
          <template #search>
              <AppTextField
                aria-label="ابحث عن قيد..."
                hide-details
                density="compact"
                v-model="search"
                placeholder="ابحث عن قيد..."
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
              class="journal-mobile-stack"
            >
              <template v-if="entriesList.length">
                <VCard
                  v-for="item in entriesList"
                  :key="item.id"
                  variant="outlined"
                  class="journal-mobile-card mb-3"
                  elevation="0"
                >
                  <VCardText class="pa-4">
                    <div class="d-flex justify-space-between align-start gap-2 mb-2">
                      <Link
                        :href="`/finance/journal-entries/${item.id}`"
                        class="text-primary font-weight-bold text-decoration-none"
                      >
                        {{ item.entry_number }}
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
                      {{ item.entry_date ? formatDate(item.entry_date) : '—' }}
                      <span
                        v-if="item.entry_type"
                        class="ms-2"
                      >· {{ entryTypeLabel(item.entry_type) }}</span>
                    </div>
                    <p
                      v-if="item.description"
                      class="text-body-2 journal-desc-clamp mb-2"
                    >
                      {{ item.description }}
                    </p>
                    <div class="d-flex flex-wrap gap-3 text-body-2">
                      <span class="text-success font-weight-medium">مدين: {{ formatCurrency(item.total_debit || 0) }}</span>
                      <span class="text-error font-weight-medium">دائن: {{ formatCurrency(item.total_credit || 0) }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 finance-card-actions">
                      <VBtn
                        size="small"
                        variant="tonal"
                        color="primary"
                        prepend-icon="tabler-eye"
                        @click="router.visit(`/finance/journal-entries/${item.id}`)"
                      >
                        عرض
                      </VBtn>
                      <VBtn
                        v-if="canEdit && item.status === 'draft'"
                        size="small"
                        variant="tonal"
                        color="info"
                        prepend-icon="tabler-edit"
                        @click="router.visit(`/finance/journal-entries/${item.id}/edit`)"
                      >
                        تعديل
                      </VBtn>
                      <VBtn
                        v-if="canDelete && item.status === 'draft'"
                        size="small"
                        variant="tonal"
                        color="error"
                        prepend-icon="tabler-trash"
                        @click="deleteEntry(item.id)"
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
                title="لا توجد قيود يومية"
                :description="emptyJournalDescription"
                icon="tabler-book-off"
              >
                <VBtn
                  v-if="hasJournalFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetJournalFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/finance/journal-entries/create')"
                >
                  إضافة قيد جديد
                </VBtn>
              </DsEmptyState>
              <div
                v-if="entriesList.length && journalTotalPages > 1"
                class="d-flex justify-center pt-2"
              >
                <CrmPagination
                  :model-value="page + 1"
                  :length="journalTotalPages"
                  @update:model-value="goToJournalPage"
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
              :items="entriesList"
              :items-length="totalEntries"
              :loading="false"
              @update:options="updateOptions"
            >
              <template #item.entry_number="{ item }">
                <Link
                  :href="`/finance/journal-entries/${item.id}`"
                  class="text-primary font-weight-medium"
                >
                  {{ item.entry_number }}
                </Link>
              </template>

              <template #item.entry_date="{ item }">
                {{ item.entry_date ? formatDate(item.entry_date) : '-' }}
              </template>

              <template #item.total_debit="{ item }">
                <span class="font-weight-medium text-success">
                  {{ formatCurrency(item.total_debit || 0) }}
                </span>
              </template>

              <template #item.total_credit="{ item }">
                <span class="font-weight-medium text-error">
                  {{ formatCurrency(item.total_credit || 0) }}
                </span>
              </template>

              <template #item.entry_type="{ item }">
                {{ entryTypeLabel(item.entry_type) }}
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
                  :show-url="`/finance/journal-entries/${item.id}`"
                  :edit-url="canEdit && item.status === 'draft' ? `/finance/journal-entries/${item.id}/edit` : undefined"
                  :show-delete-button="canDelete && item.status === 'draft'"
                  external-confirm
                  @delete="deleteEntry(item.id)"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد قيود يومية"
                  :description="emptyJournalDescription"
                  icon="tabler-book-off"
                >
                  <VBtn
                    v-if="hasJournalFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetJournalFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/finance/journal-entries/create')"
                  >
                    إضافة قيد جديد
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
.journal-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.journal-desc-clamp {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
