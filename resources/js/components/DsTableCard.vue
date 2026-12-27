<script setup lang="ts">
/** بطاقة جدول موحّدة (نفس نمط المخزون): عنوان + بحث + فلاتر قابلة للطي + الفلاتر المطبقة */
import { computed, ref, useId } from 'vue'

export type FilterChip = { label: string; clear: () => void; search?: boolean }

const props = withDefaults(defineProps<{
  title?: string
  chips?: FilterChip[]
  bodyClass?: string
}>(), { chips: () => [], bodyClass: 'pa-4' })

defineEmits<{ reset: [] }>()

const count = computed(() => props.chips.filter(c => !c.search).length)
const open = ref(count.value > 0)
const panelId = useId()
</script>

<template>
  <VCard class="ds-table-card">
    <div
      v-if="title || $slots.search || $slots.filters || $slots.tools"
      class="ds-table-card__tools d-flex flex-wrap align-center gap-3 pa-3"
    >
      <div class="d-flex align-center gap-2 me-auto">
        <VIcon icon="tabler-table" color="primary" />
        <h2 class="text-h6 font-weight-bold mb-0">
          {{ title }}
        </h2>
      </div>
      <div v-if="$slots.search" class="ds-table-card__search">
        <slot name="search" />
      </div>
      <slot name="tools" />
      <VBadge v-if="$slots.filters" :model-value="count > 0" :content="count" color="error">
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-filter"
          :aria-expanded="open"
          :aria-controls="panelId"
          @click="open = !open"
        >
          فلاتر
        </VBtn>
      </VBadge>
    </div>
    <VDivider />
    <div v-if="$slots.filters" v-show="open" :id="panelId" class="ds-table-card__tools">
      <div class="d-flex flex-wrap align-center gap-3 pa-3">
        <slot name="filters" />
      </div>
      <VDivider />
    </div>
    <div v-if="chips.length" class="ds-table-card__tools d-flex flex-wrap align-center gap-2 ma-3 pa-2 border border-dashed rounded-lg">
      <span class="text-caption font-weight-bold">الفلاتر المطبقة:</span>
      <VChip
        v-for="chip in chips"
        :key="chip.label"
        size="small"
        closable
        color="primary"
        variant="tonal"
        :prepend-icon="chip.search ? 'tabler-search' : 'tabler-filter'"
        @click:close="chip.clear()"
      >
        {{ chip.label }}
      </VChip>
      <VBtn variant="text" color="secondary" size="small" prepend-icon="tabler-filter-off" @click="$emit('reset')">
        مسح
      </VBtn>
    </div>
    <VCardText :class="bodyClass">
      <slot />
    </VCardText>
  </VCard>
</template>

<style scoped lang="scss">
.ds-table-card {
  border-radius: 14px !important;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
}

.ds-table-card__search {
  flex: 0 1 320px;
  min-inline-size: 200px;
}

.ds-table-card :deep(th) {
  font-weight: 600 !important;
  white-space: nowrap;
}

// حقل التاريخ بلا عرض ذاتي فينضغط داخل صف الفلاتر
.ds-table-card__tools :deep(.app-picker-field) {
  flex: 1 1 150px;
  min-inline-size: 150px;
}

@media (max-width: 599px) {
  .ds-table-card__search {
    flex-basis: 100%;
  }

  .ds-table-card__tools :deep(.v-btn),
  .ds-table-card__tools :deep(.v-chip) {
    min-block-size: 44px;
  }
}

@media print {
  .ds-table-card__tools {
    display: none !important;
  }
}
</style>
