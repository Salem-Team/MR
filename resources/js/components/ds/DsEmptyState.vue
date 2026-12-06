<script setup lang="ts">
/**
 * حالة فارغة موحّدة للقوائم والجداول — تنسيق من `.ds-empty-state` في نظام التصميم.
 */
withDefaults(
  defineProps<{
    title: string
    description?: string
    icon?: string
    /** أيقونة داخل خلفية لونية ناعمة (مستحسن للصفحات) */
    premium?: boolean
    /** داخل صف الجدول (#no-data): حشو وأحجام أصغر */
    compact?: boolean
  }>(),
  {
    icon: 'tabler-inbox',
    premium: true,
    compact: false,
  },
)
</script>

<template>
  <div
    class="ds-empty-state"
    :class="{
      'ds-empty-state--premium': premium,
      'ds-empty-state--compact': compact,
    }"
    role="status"
    :aria-label="title"
  >
    <div
      v-if="premium && icon"
      class="ds-empty-state__icon-wrap"
    >
      <VIcon
        :icon="icon"
        class="ds-empty-state__icon"
      />
    </div>
    <VIcon
      v-else-if="icon"
      :icon="icon"
      class="ds-empty-state__icon ds-empty-state__icon--legacy"
    />
    <div class="ds-empty-state__title">
      {{ title }}
    </div>
    <p
      v-if="description"
      class="ds-empty-state__text"
    >
      {{ description }}
    </p>
    <div
      v-if="$slots.default"
      class="ds-empty-state__action"
    >
      <slot />
    </div>
  </div>
</template>
