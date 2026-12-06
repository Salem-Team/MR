<script setup lang="ts">
// Lazy load components for better performance
const AnalyticsAverageDailySales = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsAverageDailySales.vue'))
const AnalyticsEarningReportsWeeklyOverview = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsEarningReportsWeeklyOverview.vue'))
const AnalyticsMonthlyCampaignState = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsMonthlyCampaignState.vue'))
const AnalyticsProjectTable = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsProjectTable.vue'))
const AnalyticsSalesByCountries = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsSalesByCountries.vue'))
const AnalyticsSalesOverview = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsSalesOverview.vue'))
const AnalyticsSourceVisits = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsSourceVisits.vue'))
const AnalyticsSupportTracker = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsSupportTracker.vue'))
const AnalyticsTotalEarning = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsTotalEarning.vue'))
const AnalyticsWebsiteAnalytics = defineAsyncComponent(() => import('@/views/dashboards/analytics/AnalyticsWebsiteAnalytics.vue'))
</script>

<template>
  <VRow class="match-height">
    <!-- 👉 Website analytics -->
    <VCol
      cols="12"
      md="6"
    >
      <AnalyticsWebsiteAnalytics />
    </VCol>

    <!-- 👉 Average Daily Sales -->
    <VCol
      cols="12"
      md="3"
      sm="6"
    >
      <AnalyticsAverageDailySales />
    </VCol>

    <!-- 👉 Sales Overview -->
    <VCol
      cols="12"
      md="3"
      sm="6"
    >
      <AnalyticsSalesOverview />
    </VCol>

    <!-- 👉 Earning Reports Weekly Overview -->
    <VCol
      cols="12"
      md="6"
    >
      <AnalyticsEarningReportsWeeklyOverview />
    </VCol>

    <!-- 👉 Support Tracker -->
    <VCol
      cols="12"
      md="6"
    >
      <AnalyticsSupportTracker />
    </VCol>

    <!-- 👉 Sales by Countries -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <AnalyticsSalesByCountries />
    </VCol>

    <!-- 👉 Total Earning -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <AnalyticsTotalEarning />
    </VCol>

    <!-- 👉 Monthly Campaign State -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <AnalyticsMonthlyCampaignState />
    </VCol>

    <!-- 👉 Source Visits -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <AnalyticsSourceVisits />
    </VCol>

    <!-- 👉 Project Table -->
    <VCol
      cols="12"
      lg="8"
    >
      <AnalyticsProjectTable />
    </VCol>
  </VRow>
</template>

<style lang="scss">
@use "@core/scss/template/libs/apex-chart.scss";
</style>
