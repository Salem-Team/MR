<script setup lang="ts">
// رأس بطاقة الجدول كما في قائمة أصناف المخزون: أيقونة وعنوان ثم الفلاتر والأزرار
defineProps<{ title: string; icon: string }>()
</script>

<template>
  <div class="d-flex flex-wrap align-center gap-3 pa-3">
    <VIcon :icon="icon" color="primary" />
    <h2 class="text-h6 font-weight-bold">{{ title }}</h2>
    <VSpacer />
    <slot />
  </div>
  <VDivider />
</template>
