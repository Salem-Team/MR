<script setup lang="ts">
import { router } from '@inertiajs/vue3'

withDefaults(
  defineProps<{
    /** عنوان التقرير */
    title: string
    /** مسار العودة (Inertia) */
    backTo?: string
    /** نص زر الرجوع */
    backLabel?: string
    /** شريط العنوان الأسود (رأس الصفحة) */
    bar?: boolean
  }>(),
  {
    backTo: '/reports',
    backLabel: 'رجوع',
  },
)
</script>

<template>
  <AppPageHeader
    v-if="bar"
    :title="title"
    icon="tabler-report-analytics"
  >
    <template #actions>
      <slot name="actions" />
      <VBtn
        prepend-icon="tabler-arrow-right"
        @click.prevent="router.visit(backTo)"
      >
        {{ backLabel }}
      </VBtn>
    </template>
  </AppPageHeader>
  <VCardTitle
    v-else
    class="report-page-toolbar d-flex flex-wrap align-center justify-space-between gap-2"
  >
    <span class="text-h5 min-width-0 flex-grow-1">{{ title }}</span>
    <div class="d-flex flex-wrap align-center gap-2">
      <slot name="actions" />
      <VBtn
        variant="text"
        class="report-back-btn"
        @click.prevent="router.visit(backTo)"
      >
        <VIcon
          icon="tabler-arrow-right"
          start
        />
        {{ backLabel }}
      </VBtn>
    </div>
  </VCardTitle>
</template>
