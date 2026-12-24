<script setup lang="ts">
// عنوان صغير لمجموعة حقول مترابطة داخل الفورم
defineProps<{ title: string }>()
</script>

<template>
  <section class="form-section">
    <h3 class="text-subtitle-1 font-weight-bold mb-3">
      {{ title }}
    </h3>
    <VRow>
      <slot />
    </VRow>
  </section>
</template>

<style scoped>
.form-section + .form-section {
  margin-block-start: 1.5rem;
}
</style>
