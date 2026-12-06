<script setup lang="ts">
</script>

<template>
  <VCard class="dashboard-chart-skeleton" variant="outlined" elevation="0">
    <VCardText class="pa-4">
      <VSkeletonLoader type="heading" class="mb-3" />
      <VSkeletonLoader type="paragraph" class="mb-2" />
      <VSkeletonLoader type="image" height="200" class="rounded-lg" />
    </VCardText>
  </VCard>
</template>

<style scoped>
.dashboard-chart-skeleton {
  min-height: 220px;
}
</style>
