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
    total_assets: number
    available: number
    assigned: number
    maintenance: number
    retired: number
    utilization_rate: number
    by_category: Array<{ category: string; total: number; assigned: number }>
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    available: 'متاح',
    assigned: 'مخصص',
    maintenance: 'صيانة',
    retired: 'متقاعد',
  }
  return labels[status] || 'غير محدد'
}

const assetPoolSeries = computed(() => [
  props.data.available,
  props.data.assigned,
  props.data.maintenance,
  props.data.retired,
])
const assetPoolOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, [
    getStatusLabel('available'),
    getStatusLabel('assigned'),
    getStatusLabel('maintenance'),
    getStatusLabel('retired'),
  ]),
)

const assetCategorySlice = computed(() =>
  [...props.data.by_category].sort((a, b) => b.assigned - a.assigned).slice(0, 10),
)
const assetCategoryBarSeries = computed(() => [
  { name: 'مخصص', data: assetCategorySlice.value.map(c => c.assigned) },
])
const assetCategoryBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    assetCategorySlice.value.map(c =>
      String(c.category).length > 22 ? `${String(c.category).slice(0, 22)}…` : String(c.category),
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-info))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => String(Math.round(Number(val))) },
    },
  }
})

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const categoryChartHeight = computed(() =>
  Math.min(420, Math.max(200, assetCategorySlice.value.length * 44 + 100)),
)

const assetCategoryTableHeaders = [
  { title: 'الفئة', key: 'category', align: 'start' as const },
  { title: 'إجمالي', key: 'total', align: 'center' as const },
  { title: 'مخصص', key: 'assigned', align: 'center' as const },
  { title: 'معدل الاستخدام', key: 'util_rate', align: 'center' as const },
]

const assetCategoryTableItems = computed(() =>
  props.data.by_category.map(c => ({
    category: c.category,
    total: c.total,
    assigned: c.assigned,
    util_rate: c.total > 0 ? Math.round((c.assigned / c.total) * 100) : 0,
  })),
)
</script>

<template>
  <Head :title="t('Asset Utilization Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير استخدام الأصول" />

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
                  color="success"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-success">
                      {{ data.assigned }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      مخصصة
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
                  color="info"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-info">
                      {{ data.available }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      متاحة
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
                  :color="data.utilization_rate >= 70 ? 'success' : data.utilization_rate >= 50 ? 'warning' : 'error'"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div
                      :class="data.utilization_rate >= 70 ? 'text-success' : data.utilization_rate >= 50 ? 'text-warning' : 'text-error'"
                      class="text-h4 mb-1"
                    >
                      {{ data.utilization_rate }}%
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      معدل الاستخدام
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Status Distribution -->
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
                    التوزيع حسب الحالة
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="assetPoolOptions"
                      :series="assetPoolSeries"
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
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    المخصص حسب الفئة (أعلى 10)
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-chart-area mb-4">
                      <VueApexCharts
                        type="bar"
                        :height="categoryChartHeight"
                        :options="assetCategoryBarOptions"
                        :series="assetCategoryBarSeries"
                      />
                    </div>
                    <VDataTable
                      :headers="assetCategoryTableHeaders"
                      :items="assetCategoryTableItems"
                      class="elevation-0 no-sticky-actions-col"
                      density="compact"
                      :items-per-page="8"
                      mobile-breakpoint="md"
                    >
                      <template #item.util_rate="{ item }">
                        <VChip
                          :color="item.util_rate >= 70 ? 'success' : item.util_rate >= 50 ? 'warning' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.util_rate }}%
                        </VChip>
                      </template>
                    </VDataTable>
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
