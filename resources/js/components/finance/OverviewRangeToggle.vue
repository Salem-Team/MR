<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import { formatDay } from './overviewFormat'

defineProps<{ range: string; dates: { start: string; end: string } }>()

const loading = ref(false)

const ranges = [
  { value: 'month', title: 'هذا الشهر' },
  { value: 'quarter', title: 'هذا الربع' },
  { value: 'year', title: 'هذه السنة' },
]

function change(range: string) {
  router.get(window.location.pathname, { range }, {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    onStart: () => { loading.value = true },
    onFinish: () => { loading.value = false },
  })
}
</script>

<template>
  <div class="d-flex flex-wrap align-center gap-3 mb-6 px-3">
    <VBtnToggle
      class="range-toggle"
      :model-value="range"
      mandatory
      divided
      density="comfortable"
      color="on-surface"
      variant="outlined"
      aria-label="الفترة"
      :disabled="loading"
      @update:model-value="change"
    >
      <VBtn
        v-for="item in ranges"
        :key="item.value"
        :value="item.value"
      >
        {{ item.title }}
      </VBtn>
    </VBtnToggle>
    <span class="text-body-2 text-medium-emphasis">من {{ formatDay(dates.start) }} إلى {{ formatDay(dates.end) }}</span>
    <VProgressCircular
      v-if="loading"
      indeterminate
      size="20"
      width="2"
      color="info"
    />
    <VSpacer />
    <slot />
  </div>
</template>

<style scoped>
/* القالب يثبّت عرض أزرار المجموعة على 44px للأيقونات، وهنا الأزرار نصوص */
.range-toggle.v-btn-toggle :deep(.v-btn.v-btn--density-comfortable) {
  flex: none;
  inline-size: auto !important;
}
</style>
