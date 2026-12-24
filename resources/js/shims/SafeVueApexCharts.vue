<script setup lang="ts">
/**
 * Drop-in replacement for vue3-apexcharts:
 * - lazy-loads Apex component (smaller initial JS, faster first paint on report pages)
 * - sanitizes `options` to prevent ApexCharts Color() crashes on invalid theme/CSS strings
 */
import { computed, defineAsyncComponent, useAttrs } from 'vue'
import { deepSanitizeApexChartOptions } from '@core/utils/apexChartColorSanitize'

defineOptions({ inheritAttrs: false })

// ApexCharts يفرض Helvetica داخل الرسم؛ inherit يعيده لخط التطبيق
Object.assign(window, { Apex: { chart: { fontFamily: 'inherit' } } })

const ApexInner = defineAsyncComponent(() => import('vue3-apexcharts-raw'))

const attrs = useAttrs()

// دالة وليست computed: ‏attrs غير reactive، فالـ computed كان يثبّت أول قيمة ولا يتحدّث الرسم
function safeAttrs() {
  const a = { ...attrs } as Record<string, unknown>
  const raw = a.options
  if (raw != null && typeof raw === 'object')
    a.options = deepSanitizeApexChartOptions(raw)
  return a
}

/** ارتفاع منطقي لمطابقة الـ skeleton مع الـ chart */
const skeletonMinHeight = computed(() => {
  const h = attrs.height
  if (typeof h === 'number' && Number.isFinite(h))
    return `${h}px`
  if (typeof h === 'string' && /^\d+(\.\d+)?$/.test(h.trim()))
    return `${h.trim()}px`
  if (typeof h === 'string' && h.includes('px'))
    return h
  return '280px'
})
</script>

<template>
  <div class="safe-apex-wrap">
    <Suspense>
      <template #default>
        <ApexInner v-bind="safeAttrs()" />
      </template>
      <template #fallback>
        <VSkeletonLoader
          class="report-chart-skeleton"
          type="image"
          :style="{ minHeight: skeletonMinHeight }"
        />
      </template>
    </Suspense>
  </div>
</template>

<style scoped>
.safe-apex-wrap {
  min-width: 0;
  max-width: 100%;
}

.report-chart-skeleton :deep(.v-skeleton-loader__image) {
  height: 100%;
  min-height: inherit;
  border-radius: 12px;
}
</style>
