<script setup lang="ts">
// Lazy load components for better performance
const LogisticsCardStatistics = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsCardStatistics.vue'))
const LogisticsDeliveryExpectations = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsDeliveryExpectations.vue'))
const LogisticsDeliveryPerformance = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsDeliveryPerformance.vue'))
const LogisticsOrderByCountries = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsOrderByCountries.vue'))
const LogisticsOverviewTable = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsOverviewTable.vue'))
const LogisticsShipmentStatistics = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsShipmentStatistics.vue'))
const LogisticsVehicleOverview = defineAsyncComponent(() => import('@/views/apps/logistics/LogisticsVehicleOverview.vue'))
</script>

<template>
  <VRow class="match-height">
    <VCol cols="12">
      <LogisticsCardStatistics />
    </VCol>
    <VCol
      cols="12"
      md="6"
    >
      <LogisticsVehicleOverview />
    </VCol>

    <VCol
      cols="12"
      md="6"
    >
      <LogisticsShipmentStatistics />
    </VCol>

    <VCol
      cols="12"
      md="4"
    >
      <LogisticsDeliveryPerformance />
    </VCol>

    <VCol
      cols="12"
      md="4"
    >
      <LogisticsDeliveryExpectations />
    </VCol>

    <VCol
      cols="12"
      md="4"
    >
      <LogisticsOrderByCountries />
    </VCol>

    <VCol cols="12">
      <LogisticsOverviewTable />
    </VCol>
  </VRow>
</template>
