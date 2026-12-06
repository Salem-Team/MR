<script lang="ts" setup>
// Lazy load components for better performance
const EcommerceCongratulationsJohn = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceCongratulationsJohn.vue'))
const EcommerceEarningReports = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceEarningReports.vue'))
const EcommerceExpensesRadialBarCharts = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceExpensesRadialBarCharts.vue'))
const EcommerceGeneratedLeads = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceGeneratedLeads.vue'))
const EcommerceInvoiceTable = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceInvoiceTable.vue'))
const EcommerceOrder = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceOrder.vue'))
const EcommercePopularProducts = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommercePopularProducts.vue'))
const EcommerceRevenueReport = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceRevenueReport.vue'))
const EcommerceStatistics = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceStatistics.vue'))
const EcommerceTotalProfitLineCharts = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceTotalProfitLineCharts.vue'))
const EcommerceTransactions = defineAsyncComponent(() => import('@/views/dashboards/ecommerce/EcommerceTransactions.vue'))
</script>

<template>
  <VRow class="match-height">
    <!-- 👉 Congratulation John -->
    <VCol
      cols="12"
      md="5"
      lg="4"
    >
      <EcommerceCongratulationsJohn />
    </VCol>

    <!-- 👉 Ecommerce Transition -->
    <VCol
      cols="12"
      md="7"
      lg="8"
    >
      <EcommerceStatistics class="h-100" />
    </VCol>

    <VCol
      cols="12"
      lg="4"
    >
      <VRow>
        <!-- 👉 Total Profit Line -->
        <VCol
          cols="12"
          lg="6"
          md="3"
          sm="6"
        >
          <EcommerceTotalProfitLineCharts />
        </VCol>

        <!-- 👉 Expenses Radial Bar Charts -->
        <VCol
          cols="12"
          lg="6"
          md="3"
          sm="6"
        >
          <EcommerceExpensesRadialBarCharts />
        </VCol>

        <!-- 👉 Generated Leads -->
        <VCol
          cols="12"
          md="6"
          lg="12"
        >
          <EcommerceGeneratedLeads />
        </VCol>
      </VRow>
    </VCol>

    <!-- 👉 Revenue Report -->
    <VCol
      cols="12"
      lg="8"
    >
      <EcommerceRevenueReport />
    </VCol>

    <!-- 👉 Earning Reports -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <EcommerceEarningReports />
    </VCol>

    <!-- 👉 Popular Products -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <EcommercePopularProducts />
    </VCol>

    <!-- 👉 Order -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <EcommerceOrder />
    </VCol>

    <!-- 👉 Transaction -->
    <VCol
      cols="12"
      sm="6"
      lg="4"
    >
      <EcommerceTransactions />
    </VCol>

    <!-- 👉 Invoice Table -->
    <VCol
      cols="12"
      lg="8"
    >
      <EcommerceInvoiceTable />
    </VCol>
  </VRow>
</template>

<style lang="scss">
@use "@core/scss/template/libs/apex-chart.scss";
</style>
