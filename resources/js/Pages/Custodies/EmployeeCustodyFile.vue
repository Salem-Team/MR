<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { ROUTES } from '@/routes/app-paths'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  employees: Array<{
    id: number
    name: string
    email: string
    total_given: number
    total_spent: number
    total_remaining: number
    custodies_count: number
  }>
  filters: Record<string, unknown>
}>()
const layoutBp = useBreakpoints({ nav: 920, narrow: 600 })
const showMobileCards = layoutBp.smaller('nav')
const isNarrowPhone = layoutBp.smaller('narrow')

const search = ref('')

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

/** أرقام عربية للعرض السريع داخل البطاقات الضيقة */
function formatInt(n: number) {
  return new Intl.NumberFormat('ar-SA', { maximumFractionDigits: 0 }).format(n)
}

function formatPct(n: number) {
  return new Intl.NumberFormat('ar-SA', { maximumFractionDigits: 1, minimumFractionDigits: 0 }).format(n)
}

const employeeFileStats = computed(() => {
  const list = props.employees ?? []
  let totalCustodies = 0
  let totalGiven = 0
  let totalSpent = 0
  let totalRemaining = 0
  let withCustodyCount = 0
  for (const e of list) {
    totalCustodies += e.custodies_count
    totalGiven += e.total_given
    totalSpent += e.total_spent
    totalRemaining += e.total_remaining
    if (e.custodies_count > 0)
      withCustodyCount++
  }
  const utilization = totalGiven > 0 ? Math.min(100, Math.round((totalSpent / totalGiven) * 1000) / 10) : 0
  return {
    listedCount: list.length,
    withCustodyCount,
    totalCustodies,
    totalGiven,
    totalSpent,
    totalRemaining,
    utilization,
  }
})

const filteredEmployees = computed(() => {
  const q = search.value.trim().toLowerCase()
  const list = props.employees ?? []
  if (!q)
    return list
  return list.filter(e =>
    e.name.toLowerCase().includes(q)
    || (e.email && e.email.toLowerCase().includes(q)),
  )
})

function openEmployeeFile(id: number) {
  router.visit(`/custodies/reports/employee-file/${id}`)
}

const hasSearchNoHits = computed(() =>
  !!(search.value.trim() && filteredEmployees.value.length === 0 && (props.employees?.length ?? 0) > 0),
)
</script>

<template>
  <Head title="ملف العهدة للموظفين" />

  <div class="premium-page-container custody-employee-file-page" dir="rtl">
    <div class="page-header-wrapper mb-4 mb-md-5">
      <AppPageHeader
        variant="gradient"
        title="ملف العهدة حسب الموظف"
        subtitle="ملخص مالي موحّد لكل موظف: ما أُعيد وما صُرف والمتبقي — اختر موظفاً للتفصيل الكامل والمصروفات."
        icon="tabler-report-money"
      >
        <template #actions>
          <div class="employee-file-header-actions">
            <VBtn
              variant="tonal"
              color="white"
              prepend-icon="tabler-arrow-right"
              :href="ROUTES.CUSTODIES_INDEX"
              class="employee-file-back-btn"
            >
              العهد
            </VBtn>
          </div>
        </template>
      </AppPageHeader>
    </div>

    <!-- إحصائيات عليا -->
    <VRow class="match-height mb-3 mb-md-4 employee-file-stats-row employee-file-stats-row--scroll">
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard class="glass-card employee-file-stat primary-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  موظفون بعهدة
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ formatInt(employeeFileStats.withCustodyCount) }}
                </h3>
                <p class="text-caption mb-0 mt-1 opacity-90">
                  من {{ formatInt(employeeFileStats.listedCount) }} بالقائمة
                </p>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-users-group" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard class="glass-card employee-file-stat info-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  إجمالي سجلات العهد
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ formatInt(employeeFileStats.totalCustodies) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-stack-2" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard class="glass-card employee-file-stat primary-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  إجمالي المُعطى
                </p>
                <h3 class="text-subtitle-1 text-sm-h6 font-weight-bold counter-value mb-0 text-truncate">
                  {{ formatCurrency(employeeFileStats.totalGiven) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-cash-bank" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard class="glass-card employee-file-stat warning-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  إجمالي المصروف
                </p>
                <h3 class="text-subtitle-1 text-sm-h6 font-weight-bold counter-value mb-0 text-truncate">
                  {{ formatCurrency(employeeFileStats.totalSpent) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-receipt-2" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard
          class="glass-card employee-file-stat h-100"
          :class="employeeFileStats.totalRemaining < 0 ? 'error-gradient' : 'success-gradient'"
        >
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  المتبقي الإجمالي
                </p>
                <h3 class="text-subtitle-1 text-sm-h6 font-weight-bold counter-value mb-0 text-truncate">
                  {{ formatCurrency(employeeFileStats.totalRemaining) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-wallet" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2" class="employee-file-stat-col">
        <VCard class="glass-card employee-file-stat secondary-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0 flex-grow-1">
                <p class="text-overline mb-1 opacity-85 text-truncate">
                  نسبة الصرف من المعطى
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ formatPct(employeeFileStats.utilization) }}٪
                </h3>
                <VProgressLinear
                  :model-value="Math.min(employeeFileStats.utilization, 100)"
                  height="6"
                  rounded
                  color="white"
                  class="mt-2 employee-file-util-bar"
                />
              </div>
              <div class="stat-icon-wrapper flex-shrink-0 align-self-start">
                <VIcon icon="tabler-chart-pie-2" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- قائمة الموظفين -->
    <VCard class="glass-card employee-file-list-card border-0" elevation="0" rounded="lg">
      <VCardText class="employee-file-list-toolbar pa-4 pa-md-5 pb-2">
        <div class="toolbar-inner">
          <div class="toolbar-title-block">
            <h2 class="employee-file-section-title">
              الموظفون
            </h2>
            <p class="employee-file-section-hint text-medium-emphasis mb-0">
              مرتبون حسب أعلى رصيد متبقي. استخدم البحث لتضييق القائمة.
            </p>
          </div>
          <VTextField
            v-model="search"
            density="comfortable"
            variant="outlined"
            hide-details
            clearable
            placeholder="بحث بالاسم أو البريد…"
            prepend-inner-icon="tabler-search"
            class="employee-file-search"
            autocomplete="off"
          />
        </div>
        <div class="d-flex flex-wrap align-center gap-2 mt-3">
          <VChip size="small" variant="tonal" color="primary">
            المعروض: {{ formatInt(filteredEmployees.length) }}
          </VChip>
          <VChip
            v-if="search.trim()"
            size="small"
            variant="outlined"
            closable
            @click:close="search = ''"
          >
            مسح البحث
          </VChip>
        </div>
      </VCardText>

      <VDivider class="opacity-25" />

      <VCardText class="pa-0">
        <!-- جدول — شاشات ≥920px -->
        <div v-if="!showMobileCards" class="employee-file-table-wrap">
          <VTable class="employee-file-table" hover>
            <thead>
              <tr>
                <th class="text-start">
                  الموظف
                </th>
                <th class="text-center">
                  عدد العهد
                </th>
                <th class="text-start">
                  إجمالي المُعطى
                </th>
                <th class="text-start">
                  إجمالي المصروف
                </th>
                <th class="text-start">
                  المتبقي
                </th>
                <th class="text-center">
                  الإجراء
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="emp in filteredEmployees"
                :key="emp.id"
                class="employee-file-row"
                tabindex="0"
                @click="openEmployeeFile(emp.id)"
                @keydown.enter="openEmployeeFile(emp.id)"
              >
                <td>
                  <div class="font-weight-semibold">
                    {{ emp.name }}
                  </div>
                  <div class="text-caption text-medium-emphasis text-truncate" style="max-width: 280px">
                    {{ emp.email }}
                  </div>
                </td>
                <td class="text-center">
                  <VChip size="small" variant="tonal" color="secondary">
                    {{ emp.custodies_count }}
                  </VChip>
                </td>
                <td class="font-weight-medium tabular-nums">
                  {{ formatCurrency(emp.total_given) }}
                </td>
                <td class="text-warning tabular-nums">
                  {{ formatCurrency(emp.total_spent) }}
                </td>
                <td>
                  <span
                    :class="emp.total_remaining >= 0 ? 'text-success font-weight-bold' : 'text-error font-weight-bold'"
                    class="tabular-nums"
                  >
                    {{ formatCurrency(emp.total_remaining) }}
                  </span>
                </td>
                <td class="text-center">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="primary"
                    rounded="lg"
                    prepend-icon="tabler-eye"
                    :href="`/custodies/reports/employee-file/${emp.id}`"
                    @click.stop
                  >
                    الملف
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>
        </div>

        <!-- بطاقات — موبايل وتابلت ضيق -->
        <div v-else class="employee-file-cards pa-3 pa-sm-4">
          <VCard
            v-for="emp in filteredEmployees"
            :key="emp.id"
            variant="tonal"
            class="employee-file-mobile-card"
            rounded="xl"
            @click="openEmployeeFile(emp.id)"
          >
            <VCardText class="pa-4">
              <div class="d-flex align-start justify-space-between gap-2 mb-2">
                <div class="min-w-0">
                  <div class="employee-mobile-name">
                    {{ emp.name }}
                  </div>
                  <div class="employee-mobile-email text-caption text-medium-emphasis text-truncate">
                    {{ emp.email }}
                  </div>
                </div>
                <VChip size="small" variant="flat" color="secondary">
                  {{ emp.custodies_count }} عهدة
                </VChip>
              </div>

              <div class="employee-mobile-metrics">
                <div class="employee-mobile-metric">
                  <span class="employee-mobile-metric__label">المُعطى</span>
                  <span class="employee-mobile-metric__value">{{ formatCurrency(emp.total_given) }}</span>
                </div>
                <div class="employee-mobile-metric">
                  <span class="employee-mobile-metric__label">المصروف</span>
                  <span class="employee-mobile-metric__value text-warning">{{ formatCurrency(emp.total_spent) }}</span>
                </div>
                <div class="employee-mobile-metric employee-mobile-metric--wide">
                  <span class="employee-mobile-metric__label">المتبقي</span>
                  <span
                    class="employee-mobile-metric__value"
                    :class="emp.total_remaining >= 0 ? 'text-success' : 'text-error'"
                  >
                    {{ formatCurrency(emp.total_remaining) }}
                  </span>
                </div>
              </div>

              <VBtn
                block
                variant="flat"
                color="primary"
                size="default"
                class="mt-4"
                prepend-icon="tabler-eye"
                :href="`/custodies/reports/employee-file/${emp.id}`"
                @click.stop
              >
                عرض الملف التفصيلي
              </VBtn>
            </VCardText>
          </VCard>
        </div>

        <DsEmptyState
          v-if="!filteredEmployees.length && !hasSearchNoHits"
          compact
          class="ma-4"
          title="لا موظفين في القائمة"
          description="لا يوجد موظفون بعهد مسجّلة للعرض في هذا التقرير حالياً."
          icon="tabler-user-off"
        />

        <DsEmptyState
          v-else-if="hasSearchNoHits"
          compact
          class="ma-4"
          title="لا نتائج للبحث"
          description="لم يُعثر على موظف يطابق النص الحالي. جرّب كلمات أخرى أو امسح البحث."
          icon="tabler-search-off"
        >
          <VBtn variant="tonal" color="secondary" @click="search = ''">
            مسح البحث
          </VBtn>
        </DsEmptyState>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.custody-employee-file-page {
  width: 100%;
  max-width: min(1320px, 100%);
  margin-inline: auto;
  box-sizing: border-box;
}

.employee-file-header-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
  @media (max-width: 599px) {
    width: 100%;
    .employee-file-back-btn {
      flex: 1;
      min-width: 0;
    }
  }
}

.employee-file-stats-row {
  --v-row-gutter: 10px;
  @media (min-width: 600px) {
    --v-row-gutter: 14px;
  }
}

@media (max-width: 919px) {
  .employee-file-stats-row--scroll {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
    margin-inline: -4px;
    padding-inline: 4px 8px;
    padding-bottom: 10px;
    mask-image: linear-gradient(to left, transparent 0, #000 10px, #000 calc(100% - 10px), transparent 100%);

    .employee-file-stat-col {
      flex: 0 0 auto !important;
      width: min(78vw, 220px) !important;
      max-width: none !important;
      scroll-snap-align: start;
    }
  }
}

.employee-file-util-bar {
  opacity: 0.92;
  background: rgba(255, 255, 255, 0.2) !important;
}

.employee-file-list-card {
  overflow: hidden;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06) !important;
}

.toolbar-inner {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  @media (min-width: 768px) {
    flex-direction: row;
    align-items: flex-start;
    justify-content: space-between;
  }
}

.toolbar-title-block {
  min-width: 0;
}

.employee-file-section-title {
  font-size: 1.125rem;
  font-weight: 700;
  margin: 0 0 0.35rem;
  letter-spacing: -0.02em;
  @media (min-width: 600px) {
    font-size: 1.25rem;
  }
}

.employee-file-section-hint {
  font-size: 0.8125rem;
  line-height: 1.5;
}

.employee-file-search {
  width: 100%;
  max-width: 100%;
  @media (min-width: 768px) {
    max-width: 320px;
    flex-shrink: 0;
  }
}

.employee-file-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.employee-file-table {
  min-width: 720px;

  thead th {
    font-weight: 700;
    font-size: 0.75rem;
    text-transform: none;
    letter-spacing: 0.02em;
    white-space: nowrap;
    background: rgba(var(--v-theme-on-surface), 0.04);
    border-bottom: 1px solid rgba(var(--v-border-color), 0.2);
  }

  tbody td {
    font-size: 0.875rem;
    vertical-align: middle;
    border-bottom: 1px solid rgba(var(--v-border-color), 0.08);
  }

  .employee-file-row {
    cursor: pointer;
    transition: background 0.15s ease;
  }

  .employee-file-row:hover {
    background: rgba(var(--v-theme-primary), 0.06);
  }

  .employee-file-row:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: -2px;
  }
}

.font-weight-semibold {
  font-weight: 600;
}

.tabular-nums {
  font-variant-numeric: tabular-nums;
}

.employee-file-cards {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
  padding-bottom: max(0.5rem, env(safe-area-inset-bottom, 0px)) !important;
}

.employee-file-mobile-card {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  transition: box-shadow 0.2s ease, transform 0.15s ease;
  cursor: pointer;

  &:active {
    transform: scale(0.992);
  }

  &:hover {
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
  }
}

.employee-mobile-name {
  font-weight: 700;
  font-size: 1.05rem;
  line-height: 1.3;
}

.employee-mobile-email {
  max-width: 100%;
}

.employee-mobile-metrics {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  padding: 12px;
  border-radius: 12px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-border-color), 0.12);
}

.employee-mobile-metric--wide {
  grid-column: 1 / -1;
  flex-direction: row;
  align-items: center;
  justify-content: space-between;
  display: flex;
  gap: 8px;
}

.employee-mobile-metric:not(.employee-mobile-metric--wide) {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.employee-mobile-metric__label {
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  opacity: 0.65;
  text-transform: uppercase;
}

.employee-mobile-metric__value {
  font-size: 0.8125rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1.35;
  word-break: break-word;
}

@media (max-width: 360px) {
  .employee-mobile-metrics {
    grid-template-columns: 1fr;
  }

  .employee-mobile-metric--wide {
    grid-column: auto;
  }
}
</style>

<style lang="scss">
/* تدرجات بطاقات الإحصاء — نفس أسلوب صفحة العهد الرئيسية */
.custody-employee-file-page .employee-file-stat {
  border-radius: 14px !important;
  overflow: hidden;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12) !important;
  }
}

.custody-employee-file-page .employee-file-stat.primary-gradient {
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.75) 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .employee-file-stat.warning-gradient {
  background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .employee-file-stat.info-gradient {
  background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .employee-file-stat.success-gradient {
  background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .employee-file-stat.error-gradient {
  background: linear-gradient(135deg, #f43f5e 0%, #be123c 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .employee-file-stat.secondary-gradient {
  background: linear-gradient(135deg, #64748b 0%, #475569 100%) !important;
  color: #fff !important;
  border: none !important;

  .text-overline,
  .counter-value,
  .text-caption,
  .v-icon {
    color: #fff !important;
  }
}

.custody-employee-file-page .stat-icon-wrapper {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.2);
  display: flex;
  align-items: center;
  justify-content: center;
}
</style>
