<script setup lang="ts">
import { Link } from '@inertiajs/vue3'

// خلية الاسم كما في جدول أصناف المخزون: مربع أيقونة ثم الاسم وتحته وصف قصير
defineProps<{ name: string; icon: string; sub?: string | null; href?: string }>()
</script>

<template>
  <div class="d-flex align-center gap-3 py-1">
    <VAvatar size="40" rounded="lg" color="secondary" variant="tonal" class="flex-shrink-0">
      <VIcon :icon="icon" size="20" />
    </VAvatar>
    <div class="text-start">
      <Link v-if="href" :href="href" class="text-body-2 font-weight-medium text-high-emphasis text-decoration-none">{{ name }}</Link>
      <span v-else class="text-body-2 font-weight-medium">{{ name }}</span>
      <div v-if="sub" class="text-caption text-medium-emphasis">{{ sub }}</div>
    </div>
  </div>
</template>
