<script setup lang="ts">
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

interface Adaptive {
  enabled?: boolean
  context?: string
  ui_mode?: string
  role?: string
  shortcuts?: Array<{ path: string; title: string; visits?: number }>
  recent_paths?: Array<{ path: string; title: string }>
  suggestions?: Array<{ id: string; message: string; href?: string | null; tone: string }>
  friction?: Array<{ id: string; message: string; tone: string }>
}

const page = usePage()

const ax = computed(() => (page.props.adaptive_ux || {}) as Adaptive)

const showBar = computed(() => {
  if (!ax.value.enabled)
    return false
  const s = ax.value.shortcuts?.length ?? 0
  const r = ax.value.recent_paths?.length ?? 0
  const g = ax.value.suggestions?.length ?? 0
  const f = ax.value.friction?.length ?? 0
  return s + r + g + f > 0
})

const frictionFirst = computed(() => (ax.value.friction ?? []).slice(0, 2))
const suggestions = computed(() => (ax.value.suggestions ?? []).slice(0, 2))

const isDense = computed(() => ax.value.ui_mode === 'dense')
</script>

<template>
  <div
    v-if="showBar"
    class="adaptive-insights-bar border-b border-opacity-10"
    :class="{ 'adaptive-insights-bar--dense': isDense }"
    :data-adaptive-context="ax.context || 'regular'"
    :data-adaptive-ui-mode="ax.ui_mode || 'standard'"
  >
    <div
      class="px-3 px-md-6 d-flex flex-column bg-surface"
      :class="isDense ? 'py-1 gap-1' : 'py-2 gap-2'"
    >
      <VAlert
        v-for="item in frictionFirst"
        :key="item.id"
        type="warning"
        variant="tonal"
        density="compact"
        class="mb-0"
      >
        {{ item.message }}
      </VAlert>

      <VAlert
        v-for="item in suggestions"
        :key="item.id"
        type="info"
        variant="tonal"
        density="compact"
        class="mb-0"
      >
        <span>{{ item.message }}</span>
        <template v-if="item.href">
          <Link
            :href="item.href"
            class="text-primary ms-1 text-decoration-underline"
          >
            انتقل
          </Link>
        </template>
      </VAlert>

      <div
        v-if="(ax.shortcuts?.length ?? 0) > 0"
        class="d-flex flex-wrap align-center gap-1"
      >
        <span class="text-caption text-medium-emphasis me-1">الأكثر زيارة:</span>
        <Link
          v-for="(s, i) in ax.shortcuts"
          :key="`s${i}`"
          :href="s.path"
          class="text-caption px-2 py-1 rounded border text-decoration-none text-high-emphasis"
        >
          {{ s.title }}<span v-if="s.visits" class="text-disabled"> ({{ s.visits }})</span>
        </Link>
      </div>

      <div
        v-if="(ax.recent_paths?.length ?? 0) > 0 && ax.context === 'power'"
        class="d-flex flex-wrap align-center gap-1"
      >
        <span class="text-caption text-medium-emphasis me-1">آخر الصفحات:</span>
        <Link
          v-for="(s, i) in ax.recent_paths"
          :key="`r${i}`"
          :href="s.path"
          class="text-caption px-2 py-1 rounded text-decoration-none border border-opacity-25"
        >
          {{ s.title }}
        </Link>
      </div>
    </div>
  </div>
</template>
