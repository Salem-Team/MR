<script setup lang="ts">
defineProps<{
  loading?: boolean
  block?: boolean
}>()

defineEmits<{
  apply: []
}>()
</script>

<template>
  <VBtn
    color="primary"
    class="premium-btn"
    :block="block"
    :loading="loading"
    @click="$emit('apply')"
  >
    <slot>تطبيق الفلاتر</slot>
  </VBtn>
</template>
