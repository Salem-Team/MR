<script setup lang="ts">
import PmProjectActions from '@/components/work/PmProjectActions.vue'
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import PmPager from '@/components/work/PmPager.vue'
import PmTabs from '@/components/work/PmTabs.vue'
import { pmVisit } from '@/components/work/usePmList'
import type { Paged } from '@/components/work/usePmList'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { PROJECT_STATUS, openRow } from '@/components/work/projectStatus'
import { formatDate } from '@/utils/date'

interface Row {
  id: number
  code: string
  name: string
  client: string | null
  status: string
  progress: number
  start_date: string | null
  end_date: string | null
  late: boolean
  phases?: Record<string, 'done' | 'current' | 'none'>
}

const props = defineProps<{
  projectCan?: { edit: boolean; delete: boolean }
  tab: 'phases' | 'gantt'
  // المراحل مرقّمة؛ المخطط الزمني يحتاج كل المشاريع
  projects: Row[] | Paged<Row>
  today: string
}>()

const rows = computed(() => Array.isArray(props.projects) ? props.projects : props.projects.data)
const pager = computed(() => Array.isArray(props.projects) ? null : props.projects)

const PHASES = [
  { key: 'data', title: 'البيانات' },
  { key: 'visit', title: 'المعاينة' },
  { key: 'design', title: 'التصميم' },
  { key: 'execution', title: 'التنفيذ' },
  { key: 'delivery', title: 'التسليم' },
]

const STATE = {
  done: { title: 'تمت', color: 'success', icon: 'tabler-circle-check' },
  current: { title: 'جارية', color: 'warning', icon: 'tabler-progress' },
  none: { title: 'غير مسجلة', color: 'secondary', icon: 'tabler-circle-dashed' },
}

const dated = computed(() => rows.value.filter(p => p.start_date && p.end_date))
const undated = computed(() => rows.value.length - dated.value.length)

const day = (d: string) => Date.parse(d) / 86400000

const range = computed(() => {
  const from = Math.min(day(props.today), ...dated.value.map(p => day(p.start_date!)))
  const to = Math.max(day(props.today), ...dated.value.map(p => day(p.end_date!)))

  return { from, span: Math.max(1, to - from) }
})

const at = (d: string) => (day(d) - range.value.from) / range.value.span * 100
const edge = (v: number) => new Date(v * 86400000).toISOString().slice(0, 10)

// inset-inline-start: الزمن يجري من اليمين لليسار في الواجهة العربية
const barStyle = (p: { start_date: string | null; end_date: string | null }) => ({
  insetInlineStart: `${at(p.start_date!)}%`,
  width: `${Math.max(1, at(p.end_date!) - at(p.start_date!))}%`,
})
</script>

<template>
  <Head title="المشاريع" />
  <div class="page-content-theme" dir="rtl">
    <AppPageHeader title="المشاريع" icon="tabler-folder" />
    <PmTabs group="projects" :active="tab" />

    <VCard v-if="!rows.length">
      <DsEmptyState icon="tabler-folder-off" title="لا توجد مشاريع لعرضها" description="يُفتح المشروع عند توقيع العقد، وتظهر هنا المشاريع المسموح لك برؤيتها." />
    </VCard>

    <VCard v-else-if="tab === 'phases'">
      <VTable v-mobile-cards>
        <thead>
          <tr>
            <th>المشروع</th>
            <th v-for="s in PHASES" :key="s.key">{{ s.title }}</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in rows" :key="p.id" class="cursor-pointer" @click="openRow($event, `/work/projects/${p.id}`)">
            <td class="py-2">
              <Link :href="`/work/projects/${p.id}`" class="font-weight-medium">{{ p.name }}</Link>
              <div class="text-body-2 text-medium-emphasis">{{ p.code }} — {{ p.client || 'بدون عميل' }}</div>
            </td>
            <td v-for="s in PHASES" :key="s.key">
              <VChip size="small" variant="tonal" :color="STATE[p.phases![s.key]].color" :prepend-icon="STATE[p.phases![s.key]].icon">
                {{ STATE[p.phases![s.key]].title }}
              </VChip>
            </td>
            <td class="text-no-wrap"><PmProjectActions :id="p.id" :name="p.name" :can="projectCan" /></td>
          </tr>
        </tbody>
      </VTable>
      <PmPager v-if="pager" :page="pager.current_page" :last-page="pager.last_page" :per-page="pager.per_page" :total="pager.total" @page="(page: number) => pmVisit({ page })" @per-page="(perPage: number) => pmVisit({ per_page: perPage, page: null })" />
    </VCard>

    <VCard v-else>
      <VCardText>
        <DsEmptyState v-if="!dated.length" icon="tabler-calendar-off" title="لا توجد مشاريع لها تاريخ بداية ونهاية" description="أضف تاريخ البداية والنهاية من شاشة تعديل المشروع ليظهر على المخطط." />
        <div v-else class="gantt" tabindex="0" role="region" aria-label="المخطط الزمني">
          <div class="gantt__inner">
            <div class="gantt__row text-body-2 text-medium-emphasis">
              <div class="gantt__label">المشروع</div>
              <div class="gantt__track d-flex justify-space-between">
                <span>{{ formatDate(edge(range.from)) }}</span>
                <span>{{ formatDate(edge(range.from + range.span)) }}</span>
              </div>
              <div class="gantt__actions" />
            </div>
            <div v-for="p in dated" :key="p.id" class="gantt__row cursor-pointer" @click="openRow($event, `/work/projects/${p.id}`)">
              <Link :href="`/work/projects/${p.id}`" class="gantt__label">
                <span class="text-truncate">{{ p.name }}</span>
                <span class="d-flex align-center gap-1 text-medium-emphasis">
                  <VIcon :icon="p.late ? 'tabler-alert-triangle' : PROJECT_STATUS[p.status]?.icon" size="14" />
                  {{ p.late ? 'متأخر' : PROJECT_STATUS[p.status]?.title || p.status }} · {{ p.progress }}%
                </span>
              </Link>
              <div class="gantt__track">
                <div
                  class="gantt__bar"
                  :class="`bg-${p.late ? 'error' : PROJECT_STATUS[p.status]?.color || 'secondary'}`"
                  :style="barStyle(p)"
                  :title="`${formatDate(p.start_date)} ← ${formatDate(p.end_date)} (${p.progress}%)`"
                  role="img"
                  :aria-label="`${p.name}: من ${p.start_date} إلى ${p.end_date}، الإنجاز ${p.progress}%${p.late ? '، متأخر' : ''}`"
                />
                <div class="gantt__today" :style="{ insetInlineStart: `${at(today)}%` }" />
              </div>
              <PmProjectActions :id="p.id" :name="p.name" :can="projectCan" class="gantt__actions" />
            </div>
          </div>
        </div>
        <div v-if="dated.length" class="d-flex flex-wrap align-center gap-4 text-body-2 mt-3">
          <span v-for="(s, key) in PROJECT_STATUS" :key="key" class="d-flex align-center gap-1">
            <span class="gantt__swatch" :class="`bg-${s.color}`" /> <VIcon :icon="s.icon" size="16" /> {{ s.title }}
          </span>
          <span class="d-flex align-center gap-1"><span class="gantt__swatch bg-error" /> <VIcon icon="tabler-alert-triangle" size="16" /> متأخر</span>
          <span>الخط الأحمر: اليوم ({{ formatDate(today) }})</span>
        </div>
        <p v-if="undated" class="text-body-2 text-medium-emphasis mb-0">{{ undated }} مشروع بدون تواريخ كاملة غير معروض.</p>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.gantt { overflow-x: auto; }
.gantt__inner { min-inline-size: 780px; }
.gantt__swatch { display: inline-block; inline-size: 12px; block-size: 12px; border-radius: 3px; }
.gantt__row { display: flex; align-items: center; gap: 8px; }
.gantt__label {
  display: flex;
  flex: 0 0 160px;
  flex-direction: column;
  justify-content: center;
  min-inline-size: 0;
  min-block-size: 44px;
  overflow: hidden;
  font-size: 0.875rem;
}
.gantt__actions { flex: 0 0 132px; }
.gantt__track { position: relative; flex: 1; align-self: stretch; align-items: center; }
.gantt__bar { position: absolute; inset-block: 14px; border-radius: 6px; }
.gantt__today {
  position: absolute;
  inset-block: 0;
  inline-size: 2px;
  background: rgb(var(--v-theme-error));
}
</style>
