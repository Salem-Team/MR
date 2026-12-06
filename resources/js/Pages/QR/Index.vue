<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useDisplay } from 'vuetify'
import { useDebounceFn } from '@vueuse/core'
import { formatDate } from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'

const props = defineProps<{
  qrCodes: any
  stats: {
    total: number
    active: number
    inactive: number
    totalScans: number
    uniqueTypes: number
  }
  filters: {
    search?: string
    type?: string
    status?: string
    date_from?: string
    date_to?: string
  }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()
const { width } = useDisplay()

const isMobile = computed(() => width.value < 920)
const showFilters = ref(true)

const headers = [
  { title: 'العنوان', key: 'title' },
  { title: 'النوع', key: 'type' },
  { title: 'الحالة', key: 'status' },
  { title: 'عدد المسح', key: 'scans' },
  { title: 'تاريخ الإنشاء', key: 'createdAt' },
  { title: 'آخر مسح', key: 'lastScanned' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedType = ref(props.filters?.type || 'all')
const selectedStatus = ref(props.filters?.status || 'all')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')

const exportListHref = computed(() => {
  const params = new URLSearchParams()
  if (search.value)
    params.set('search', search.value)
  if (selectedType.value !== 'all')
    params.set('type', selectedType.value)
  if (selectedStatus.value !== 'all')
    params.set('status', selectedStatus.value)
  if (dateFrom.value)
    params.set('date_from', dateFrom.value)
  if (dateTo.value)
    params.set('date_to', dateTo.value)
  const query = params.toString()
  return query ? `/qr/export?${query}` : '/qr/export'
})

const typeOptions = [
  { title: 'الجميع', value: 'all' },
  { title: 'نص', value: 'text' },
  { title: 'رابط', value: 'url' },
  { title: 'واي فاي', value: 'wifi' },
  { title: 'هاتف', value: 'phone' },
  { title: 'رسالة نصية', value: 'sms' },
  { title: 'واتساب', value: 'whatsapp' },
  { title: 'بريد إلكتروني', value: 'email' },
  { title: 'بطاقة اتصال', value: 'vcard' },
  { title: 'موقع جغرافي', value: 'location' },
]

const statusOptions = [
  { title: 'الجميع', value: 'all' },
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'منتهي', value: 'expired' },
]

const hasFilters = computed(() =>
  !!search.value
  || selectedType.value !== 'all'
  || selectedStatus.value !== 'all'
  || !!dateFrom.value
  || !!dateTo.value,
)

function applyFilters() {
  router.get('/qr', {
    search: search.value || undefined,
    type: selectedType.value !== 'all' ? selectedType.value : undefined,
    status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function clearFilters() {
  search.value = ''
  selectedType.value = 'all'
  selectedStatus.value = 'all'
  dateFrom.value = ''
  dateTo.value = ''
  router.get('/qr', {}, { preserveState: false })
}

watch([selectedType, selectedStatus, dateFrom, dateTo], () => {
  applyFilters()
})

const debouncedApplyFilters = useDebounceFn(applyFilters, 400)

async function deleteQrCode(qrId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف رمز QR هذا؟')) {
    router.delete(`/qr/${qrId}`, {
      onSuccess: () => {},
    })
  }
}

function toggleStatus(qrId: number) {
  router.post(`/qr/${qrId}/toggle-status`, {}, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="رموز QR" />

  <div class="premium-page-container" dir="rtl">
    <!-- Page Header -->
    <AppPageHeader
      variant="gradient"
      title="رموز QR"
      subtitle="إنشاء وإدارة رموز الاستجابة السريعة ومتابعة إحصائيات المسح"
      icon="tabler-qrcode"
    >
      <template #actions>
        <VBtn
          variant="tonal"
          color="white"
          prepend-icon="tabler-chart-dots"
          min-height="44"
          @click="router.visit('/qr/statistics')"
        >
          إحصائيات
        </VBtn>
        <VBtn
          v-if="hasPermission('qr.export')"
          variant="outlined"
          color="white"
          prepend-icon="tabler-file-export"
          min-height="44"
          :href="exportListHref"
          target="_blank"
          rel="noopener"
        >
          تصدير القائمة
        </VBtn>
        <VBtn
          v-if="hasPermission('qr.create')"
          color="white"
          variant="tonal"
          prepend-icon="tabler-plus"
          min-height="44"
          @click="router.visit('/qr/create')"
        >
          إضافة جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- Statistics Cards -->
    <div class="qr-stats-scroll-wrap mb-5">
      <VRow class="qr-stats-row" dense>
        <VCol cols="6" sm="4" md="2" class="qr-stat-col">
          <VCard class="glass-card stat-card primary-gradient qr-stat-card" elevation="0">
            <VCardText class="text-center pa-4">
              <div class="qr-stat-icon mx-auto mb-2">
                <VIcon icon="tabler-qrcode" size="22" />
              </div>
              <div class="text-h5 font-weight-bold qr-stat-number">
                {{ stats.total }}
              </div>
              <div class="text-caption text-medium-emphasis">الإجمالي</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" md="2" class="qr-stat-col">
          <VCard class="glass-card stat-card success-gradient qr-stat-card" elevation="0">
            <VCardText class="text-center pa-4">
              <div class="qr-stat-icon mx-auto mb-2">
                <VIcon icon="tabler-circle-check" size="22" />
              </div>
              <div class="text-h5 font-weight-bold qr-stat-number">
                {{ stats.active }}
              </div>
              <div class="text-caption text-medium-emphasis">نشط</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" md="2" class="qr-stat-col">
          <VCard class="glass-card stat-card secondary-gradient qr-stat-card" elevation="0">
            <VCardText class="text-center pa-4">
              <div class="qr-stat-icon mx-auto mb-2">
                <VIcon icon="tabler-circle-x" size="22" />
              </div>
              <div class="text-h5 font-weight-bold qr-stat-number">
                {{ stats.inactive }}
              </div>
              <div class="text-caption text-medium-emphasis">غير نشط</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" md="2" class="qr-stat-col">
          <VCard class="glass-card stat-card warning-gradient qr-stat-card" elevation="0">
            <VCardText class="text-center pa-4">
              <div class="qr-stat-icon mx-auto mb-2">
                <VIcon icon="tabler-scan" size="22" />
              </div>
              <div class="text-h5 font-weight-bold qr-stat-number">
                {{ stats.totalScans }}
              </div>
              <div class="text-caption text-medium-emphasis">إجمالي المسح</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" md="2" class="qr-stat-col">
          <VCard class="glass-card stat-card info-gradient qr-stat-card" elevation="0">
            <VCardText class="text-center pa-4">
              <div class="qr-stat-icon mx-auto mb-2">
                <VIcon icon="tabler-category" size="22" />
              </div>
              <div class="text-h5 font-weight-bold qr-stat-number">
                {{ stats.uniqueTypes }}
              </div>
              <div class="text-caption text-medium-emphasis">أنواع مختلفة</div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>

    <!-- Filters Card -->
    <VCard class="glass-card mb-4" elevation="0">
      <VCardItem>
        <div class="d-flex align-center justify-space-between gap-3">
          <VCardTitle class="d-flex align-center gap-2 text-body-1 font-weight-bold pa-0">
            <VIcon icon="tabler-filter" size="18" class="text-primary" />
            فلاتر البحث
            <VChip v-if="hasFilters" size="x-small" color="primary" variant="tonal" class="ms-1">
              نشط
            </VChip>
          </VCardTitle>
          <div class="d-flex gap-2">
            <VBtn
              v-if="hasFilters"
              variant="text"
              size="small"
              color="error"
              prepend-icon="tabler-x"
              min-height="36"
              @click="clearFilters"
            >
              مسح الفلاتر
            </VBtn>
            <VBtn
              :icon="showFilters ? 'tabler-chevron-up' : 'tabler-chevron-down'"
              variant="text"
              size="small"
              min-height="36"
              @click="showFilters = !showFilters"
            />
          </div>
        </div>
      </VCardItem>
      <VExpandTransition>
        <div v-show="showFilters">
          <VDivider />
          <VCardText>
            <VRow dense>
              <VCol cols="12" sm="6" md="4">
                <AppTextField
                  v-model="search"
                  prepend-inner-icon="tabler-search"
                  label="بحث"
                  placeholder="ابحث عن رمز QR..."
                  density="compact"
                  clearable
                  @keyup.enter="applyFilters"
                  @input="debouncedApplyFilters"
                />
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <AppSelect
                  v-model="selectedType"
                  :items="typeOptions"
                  label="النوع"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  label="الحالة"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <AppDateTimePicker
                  v-model="dateFrom"
                  label="من تاريخ"
                  density="compact"
                  clearable
                />
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <AppDateTimePicker
                  v-model="dateTo"
                  label="إلى تاريخ"
                  density="compact"
                  clearable
                />
              </VCol>
              <VCol cols="12" sm="6" md="2" class="d-flex align-end">
                <VBtn
                  block
                  prepend-icon="tabler-filter"
                  color="primary"
                  min-height="44"
                  @click="applyFilters"
                >
                  تطبيق
                </VBtn>
              </VCol>
            </VRow>
          </VCardText>
        </div>
      </VExpandTransition>
    </VCard>

    <!-- QR Codes List -->
    <VCard class="glass-card" elevation="0">
      <!-- Mobile Cards (< 920px) -->
      <template v-if="isMobile">
        <VCardText class="pa-3">
          <template v-if="qrCodes.data && qrCodes.data.length">
            <VCard
              v-for="qr in qrCodes.data"
              :key="qr.id"
              variant="outlined"
              class="mb-3 qr-mobile-card"
              @click="router.visit(`/qr/${qr.id}`)"
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between gap-2 mb-2">
                  <span class="text-body-1 font-weight-medium qr-mobile-title">{{ qr.title }}</span>
                  <VChip :color="qr.statusColor" size="small" variant="tonal">
                    {{ qr.statusLabel }}
                  </VChip>
                </div>
                <div class="d-flex flex-wrap gap-x-4 gap-y-1 text-body-2 text-medium-emphasis mb-2">
                  <span class="d-flex align-center gap-1">
                    <VIcon icon="tabler-tag" size="13" />
                    {{ qr.typeLabel }}
                  </span>
                  <span class="d-flex align-center gap-1">
                    <VIcon icon="tabler-scan" size="13" />
                    {{ qr.scans }} مسح
                  </span>
                  <span class="d-flex align-center gap-1">
                    <VIcon icon="tabler-calendar" size="13" />
                    {{ formatDate(qr.createdAt) }}
                  </span>
                </div>
                <div
                  class="d-flex justify-end gap-1 mt-2"
                  @click.stop
                >
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    color="info"
                    @click="router.visit(`/qr/${qr.id}`)"
                  >
                    <VIcon icon="tabler-eye" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('qr.edit')"
                    icon
                    size="small"
                    variant="text"
                    color="primary"
                    @click="toggleStatus(qr.id)"
                  >
                    <VIcon :icon="qr.status === 'active' ? 'tabler-toggle-left' : 'tabler-toggle-right'" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('qr.delete')"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deleteQrCode(qr.id)"
                  >
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد رموز QR"
            :description="hasFilters ? 'لا توجد نتائج تطابق الفلاتر الحالية. جرّب مسح الفلاتر.' : 'لم يُنشأ أي رمز QR بعد. ابدأ بإضافة رمز جديد.'"
            icon="tabler-qrcode"
          >
            <VBtn
              v-if="hasFilters"
              variant="tonal"
              color="secondary"
              @click="clearFilters"
            >
              مسح الفلاتر
            </VBtn>
            <VBtn
              v-else-if="hasPermission('qr.create')"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/qr/create')"
            >
              إضافة رمز QR
            </VBtn>
          </DsEmptyState>
        </VCardText>
      </template>

      <!-- Desktop Table (>= 920px) -->
      <template v-else>
        <div class="qr-table-scroll">
          <VTable class="qr-table-minw" hover>
            <thead>
              <tr>
                <th v-for="header in headers" :key="header.key">
                  {{ header.title }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!qrCodes.data || qrCodes.data.length === 0">
                <td colspan="7" class="pa-0">
                  <DsEmptyState
                    compact
                    title="لا توجد رموز QR"
                    :description="hasFilters ? 'لا توجد نتائج تطابق الفلاتر الحالية. جرّب مسح الفلاتر.' : 'لم يُنشأ أي رمز QR بعد. ابدأ بإضافة رمز جديد.'"
                    icon="tabler-qrcode"
                  >
                    <VBtn
                      v-if="hasFilters"
                      variant="tonal"
                      color="secondary"
                      @click="clearFilters"
                    >
                      مسح الفلاتر
                    </VBtn>
                    <VBtn
                      v-else-if="hasPermission('qr.create')"
                      color="primary"
                      prepend-icon="tabler-plus"
                      @click="router.visit('/qr/create')"
                    >
                      إضافة رمز QR
                    </VBtn>
                  </DsEmptyState>
                </td>
              </tr>
              <tr
                v-for="qr in qrCodes.data"
                :key="qr.id"
                class="qr-table-row"
              >
                <td class="text-wrap font-weight-medium">
                  {{ qr.title }}
                </td>
                <td>
                  <VChip size="small" variant="tonal" color="primary">
                    {{ qr.typeLabel }}
                  </VChip>
                </td>
                <td>
                  <VChip :color="qr.statusColor" size="small" variant="tonal">
                    {{ qr.statusLabel }}
                  </VChip>
                </td>
                <td>
                  <span class="d-flex align-center gap-1 text-body-2">
                    <VIcon icon="tabler-scan" size="14" class="text-medium-emphasis" />
                    {{ qr.scans }}
                  </span>
                </td>
                <td class="text-body-2 text-medium-emphasis">
                  {{ formatDate(qr.createdAt) }}
                </td>
                <td class="text-body-2 text-medium-emphasis">
                  {{ qr.lastScanned || '—' }}
                </td>
                <td>
                  <div class="d-flex gap-1">
                    <VTooltip text="عرض التفاصيل">
                      <template #activator="{ props: tipProps }">
                        <VBtn
                          v-bind="tipProps"
                          icon
                          size="small"
                          variant="text"
                          color="info"
                          @click="router.visit(`/qr/${qr.id}`)"
                        >
                          <VIcon icon="tabler-eye" size="18" />
                        </VBtn>
                      </template>
                    </VTooltip>
                    <VTooltip v-if="hasPermission('qr.edit')" text="تبديل الحالة">
                      <template #activator="{ props: tipProps }">
                        <VBtn
                          v-bind="tipProps"
                          icon
                          size="small"
                          variant="text"
                          color="primary"
                          @click="toggleStatus(qr.id)"
                        >
                          <VIcon
                            :icon="qr.status === 'active' ? 'tabler-toggle-left' : 'tabler-toggle-right'"
                            size="18"
                          />
                        </VBtn>
                      </template>
                    </VTooltip>
                    <VTooltip v-if="hasPermission('qr.delete')" text="حذف">
                      <template #activator="{ props: tipProps }">
                        <VBtn
                          v-bind="tipProps"
                          icon
                          size="small"
                          variant="text"
                          color="error"
                          @click="deleteQrCode(qr.id)"
                        >
                          <VIcon icon="tabler-trash" size="18" />
                        </VBtn>
                      </template>
                    </VTooltip>
                  </div>
                </td>
              </tr>
            </tbody>
          </VTable>
        </div>
      </template>

      <!-- Pagination -->
      <VDivider v-if="qrCodes.links && qrCodes.links.length > 3" />
      <div
        v-if="qrCodes.links && qrCodes.links.length > 3"
        class="d-flex justify-center pa-4"
      >
        <VPagination
          :model-value="qrCodes.current_page"
          :length="qrCodes.last_page"
          @update:model-value="(page) => router.get(`/qr?page=${page}`, {}, { preserveState: true, preserveScroll: true })"
        />
      </div>
    </VCard>

    <!-- Mobile FAB -->
    <VBtn
      v-if="hasPermission('qr.create') && isMobile"
      class="qr-fab"
      color="primary"
      size="large"
      rounded="pill"
      elevation="8"
      aria-label="إضافة رمز QR جديد"
      @click="router.visit('/qr/create')"
    >
      <VIcon icon="tabler-plus" size="26" />
    </VBtn>
  </div>
</template>

<style scoped>
/* Stats scroll on mobile */
.qr-stats-scroll-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  padding-bottom: 4px;
}

@media (max-width: 639px) {
  .qr-stats-row {
    flex-wrap: nowrap;
    min-width: max-content;
  }
  .qr-stat-col {
    min-width: 140px;
    flex: 0 0 auto;
  }
}

/* Stat cards */
.qr-stat-card {
  height: 100%;
  transition: transform 0.18s ease;
}
.qr-stat-card:hover {
  transform: translateY(-2px);
}

.qr-stat-icon {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: var(--stat-icon-bg, rgba(var(--v-theme-primary), 0.12));
  display: flex;
  align-items: center;
  justify-content: center;
}
.qr-stat-icon .v-icon {
  color: var(--stat-text, rgb(var(--v-theme-primary))) !important;
}

.qr-stat-number {
  color: var(--stat-text, rgb(var(--v-theme-on-surface)));
}

/* Gradient color tokens */
.primary-gradient { --stat-icon-bg: rgba(var(--v-theme-primary), 0.12); --stat-text: rgb(var(--v-theme-primary)); }
.success-gradient { --stat-icon-bg: rgba(var(--v-theme-success), 0.12); --stat-text: rgb(var(--v-theme-success)); }
.info-gradient    { --stat-icon-bg: rgba(var(--v-theme-info), 0.12); --stat-text: rgb(var(--v-theme-info)); }
.warning-gradient { --stat-icon-bg: rgba(var(--v-theme-warning), 0.12); --stat-text: rgb(var(--v-theme-warning)); }
.secondary-gradient { --stat-icon-bg: rgba(var(--v-theme-on-surface), 0.08); --stat-text: rgba(var(--v-theme-on-surface), 0.7); }

/* Table */
.qr-table-scroll {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.qr-table-minw {
  min-width: min(100%, 720px);
}
.qr-table-row:hover {
  background: rgba(var(--v-theme-primary), 0.03) !important;
}

/* Mobile cards */
.qr-mobile-card {
  border-radius: 14px !important;
  cursor: pointer;
  transition: box-shadow 0.18s ease;
}
.qr-mobile-card:hover {
  box-shadow: 0 4px 16px rgba(0,0,0,0.08) !important;
}
.qr-mobile-title {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}

/* FAB */
.qr-fab {
  position: fixed;
  inset-inline-end: max(16px, env(safe-area-inset-right, 0px));
  bottom: calc(var(--app-mobile-bottom-nav-height, 56px) + env(safe-area-inset-bottom, 0px) + 16px);
  z-index: 1003;
  width: 56px !important;
  height: 56px !important;
  min-width: 56px !important;
  box-shadow: 0 6px 24px rgba(0, 0, 0, 0.2) !important;
}
</style>
