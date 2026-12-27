<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import BranchPicker from './BranchPicker.vue'
import { formatDay } from './overviewFormat'

const props = defineProps<{ range: string; dates: { start: string; end: string } }>()

const loading = ref(false)
const from = ref(props.dates.start.slice(0, 10))
const to = ref(props.dates.end.slice(0, 10))

watch(() => props.dates, dates => {
  from.value = dates.start.slice(0, 10)
  to.value = dates.end.slice(0, 10)
})

const ranges = [
  { value: 'month', title: 'هذا الشهر' },
  { value: 'quarter', title: 'هذا الربع' },
  { value: 'year', title: 'هذه السنة' },
]

function change(query: Record<string, string>) {
  router.get(window.location.pathname, query, {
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
      divided
      density="comfortable"
      color="on-surface"
      variant="outlined"
      aria-label="الفترة"
      :disabled="loading"
      @update:model-value="value => value && change({ range: value })"
    >
      <VBtn
        v-for="item in ranges"
        :key="item.value"
        :value="item.value"
      >
        {{ item.title }}
      </VBtn>
    </VBtnToggle>
    <div class="range-date">
      <AppDateTimePicker
        v-model="from"
        aria-label="من تاريخ"
        placeholder="من تاريخ"
      />
    </div>
    <div class="range-date">
      <AppDateTimePicker
        v-model="to"
        aria-label="إلى تاريخ"
        placeholder="إلى تاريخ"
      />
    </div>
    <VBtn
      variant="tonal"
      class="rounded-lg"
      :disabled="loading || !from || !to || from > to"
      @click="change({ start_date: from, end_date: to })"
    >
      عرض
    </VBtn>
    <span class="text-body-2 text-medium-emphasis">من {{ formatDay(dates.start) }} إلى {{ formatDay(dates.end) }}</span>
    <VProgressCircular
      v-if="loading"
      indeterminate
      size="20"
      width="2"
      color="info"
    />
    <VSpacer />
    <BranchPicker />
    <slot />
  </div>
</template>

<style scoped>
.range-date {
  inline-size: 10rem;
}

/* القالب يثبّت عرض أزرار المجموعة على 44px للأيقونات، وهنا الأزرار نصوص */
.range-toggle.v-btn-toggle :deep(.v-btn.v-btn--density-comfortable) {
  flex: none;
  inline-size: auto !important;
}
</style>
