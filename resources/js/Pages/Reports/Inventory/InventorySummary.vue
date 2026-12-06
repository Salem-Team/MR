<script setup lang="ts">
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    total_items: number
    total_assets: number
    by_category: Array<{ category: string; count: number; total_value: number }>
    by_status: Array<{ status: string; count: number }>
    total_value: number
  }
  filters: {
    category_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    available: 'متاح',
    assigned: 'مخصص',
    maintenance: 'صيانة',
    retired: 'متقاعد',
  }
  return labels[status] || 'غير محدد'
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    available: 'success',
    assigned: 'info',
    maintenance: 'warning',
    retired: 'error',
  }
  return colors[status] || 'default'
}

const invStatusDonutSeries = computed(() => props.data.by_status.map(s => s.count))
const invStatusDonutOptions = computed(() =>
  buildReportDonutOptions(
    vuetifyTheme.current.value,
    props.data.by_status.map(s => getStatusLabel(s.status)),
  ),
)

const invCategoryBarSlice = computed(() =>
  [...props.data.by_category].sort((a, b) => b.count - a.count).slice(0, 10),
)
const invCategoryBarSeries = computed(() => [
  { name: 'عناصر', data: invCategoryBarSlice.value.map(c => c.count) },
])
const invCategoryBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    invCategoryBarSlice.value.map(c =>
      String(c.category).length > 22 ? `${String(c.category).slice(0, 22)}…` : String(c.category),
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-primary))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => String(Math.round(Number(val))) },
    },
  }
})

const invCategoryValueSlice = computed(() =>
  [...props.data.by_category].sort((a, b) => b.total_value - a.total_value).slice(0, 10),
)
const invCategoryValueSeries = computed(() => [
  { name: 'قيمة', data: invCategoryValueSlice.value.map(c => c.total_value) },
])
const invCategoryValueOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    invCategoryValueSlice.value.map(c =>
      String(c.category).length > 22 ? `${String(c.category).slice(0, 22)}…` : String(c.category),
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-success))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const countChartHeight = computed(() =>
  Math.min(380, Math.max(200, invCategoryBarSlice.value.length * 40 + 100)),
)
const valueChartHeight = computed(() =>
  Math.min(380, Math.max(200, invCategoryValueSlice.value.length * 40 + 100)),
)

const invCategoryTableHeaders = [
  { title: 'الفئة', key: 'category', align: 'start' as const },
  { title: 'العدد', key: 'count', align: 'center' as const },
  { title: 'القيمة الإجمالية', key: 'total_value', align: 'end' as const },
]
</script>

<template>
  <Head :title="t('Inventory Summary Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير ملخص المخزون" />

          <VDivider />

          <VCardText>
            <!-- KPI -->
            <VRow class="mb-4 report-kpi-row">
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_items }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي العناصر
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_assets }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الأصول
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ formatCurrency(data.total_value) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      القيمة الإجمالية
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.by_category.length }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      عدد الفئات
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="5"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    الأصول حسب الحالة
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="invStatusDonutOptions"
                      :series="invStatusDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="7"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card mb-4"
                >
                  <VCardTitle class="text-subtitle-1">
                    عدد العناصر حسب الفئة (أعلى 10)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="countChartHeight"
                      :options="invCategoryBarOptions"
                      :series="invCategoryBarSeries"
                    />
                  </VCardText>
                </VCard>
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    القيمة الإجمالية حسب الفئة (أعلى 10)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="valueChartHeight"
                      :options="invCategoryValueOptions"
                      :series="invCategoryValueSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Category and Status -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle>التوزيع حسب الفئة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VDataTable
                      :headers="invCategoryTableHeaders"
                      :items="data.by_category"
                      class="elevation-0 no-sticky-actions-col"
                      density="compact"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.total_value="{ item }">
                        <span class="font-weight-medium">
                          {{ formatCurrency(item.total_value) }}
                        </span>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="status in data.by_status"
                        :key="status.status"
                      >
                        <VListItemTitle>{{ getStatusLabel(status.status) }}</VListItemTitle>
                        <VListItemSubtitle>
                          <VChip
                            :color="getStatusColor(status.status)"
                            size="small"
                            variant="tonal"
                          >
                            {{ status.count }} أصل
                          </VChip>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
