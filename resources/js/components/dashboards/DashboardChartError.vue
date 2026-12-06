<script setup lang="ts">
</script>

<template>
  <VCard class="dashboard-chart-error" variant="outlined" elevation="0">
    <VCardText class="pa-4 text-center">
      <VIcon icon="tabler-chart-dots" size="40" color="disabled" class="mb-2" />
      <p class="text-body-2 text-medium-emphasis mb-0">
        تعذر تحميل الرسم البياني
      </p>
      <p class="text-caption text-disabled mt-1 mb-0">
        يمكنك تحديث الصفحة أو المحاولة لاحقاً
      </p>
    </VCardText>
  </VCard>
</template>

<style scoped>
.dashboard-chart-error {
  min-height: 180px;
  display: flex;
  align-items: center;
  justify-content: center;
}
</style>
