<script setup lang="ts">
/**
 * قائمة "عنوان: قيمة" موحّدة لصفحات التفاصيل. الفارغ يظهر "—".
 * لقيمة مخصّصة (chip / رابط): slot باسم مفتاح الحقل.
 */
defineProps<{
  items: Array<{ key: string; label: string; value?: string | number | null; wide?: boolean; ltr?: boolean }>
}>()
</script>

<template>
  <dl class="ds-fields">
    <div
      v-for="f in items"
      :key="f.key"
      class="ds-fields__item"
      :class="{ 'ds-fields__item--wide': f.wide }"
    >
      <dt class="text-body-2 text-medium-emphasis mb-1">
        {{ f.label }}
      </dt>
      <dd class="text-body-1 font-weight-medium">
        <slot :name="f.key">
          <bdi :dir="f.ltr ? 'ltr' : undefined">{{ f.value === null || f.value === undefined || f.value === '' ? '—' : f.value }}</bdi>
        </slot>
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.ds-fields {
  display: grid;
  gap: 1.25rem 1.5rem;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr));
  margin: 0;
}

.ds-fields__item {
  min-inline-size: 0;
}

.ds-fields__item--wide {
  grid-column: 1 / -1;
}

.ds-fields dd {
  margin: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
}
</style>
