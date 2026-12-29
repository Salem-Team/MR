<script setup lang="ts">
import PmProjectActions from '@/components/work/PmProjectActions.vue'
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import PmNameCell from '@/components/work/PmNameCell.vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import PmPager from '@/components/work/PmPager.vue'
import PmStageMenu from '@/components/work/PmStageMenu.vue'
import PmTabs from '@/components/work/PmTabs.vue'
import { pmVisit } from '@/components/work/usePmList'
import type { Paged } from '@/components/work/usePmList'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { PROJECT_STATUS, STAGE_STATE, openRow } from '@/components/work/projectStatus'
import type { ProjectStage } from '@/components/work/projectStatus'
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
  phases?: ProjectStage[]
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

const dated = computed(() => rows.value.filter(p => p.start_date && p.end_date))
const undated = computed(() => rows.value.length - dated.value.length)

const day = (d: string) => Date.parse(d) / 86400000

// المدى شهور كاملة حتى تقع عناوين الأعمدة على بداية كل شهر
const monthStart = (d: number, offset = 0) => {
  const date = new Date(d * 86400000)

  return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + offset, 1) / 86400000
}

const range = computed(() => {
  const from = monthStart(Math.min(day(props.today), ...dated.value.map(p => day(p.start_date!))))
  const to = monthStart(Math.max(day(props.today), ...dated.value.map(p => day(p.end_date!))), 1)

  return { from, to, span: to - from }
})

const months = computed(() => {
  const list: { label: string; start: number }[] = []
  for (let d = range.value.from; d < range.value.to; d = monthStart(d, 1)) {
    const date = new Date(d * 86400000)
    list.push({ label: `${date.getUTCFullYear()}/${date.getUTCMonth() + 1}`, start: (d - range.value.from) / range.value.span * 100 })
  }
  // 5 عناوين كحد أقصى حتى لا تتداخل في عمود بعرض 380px
  const step = Math.ceil(list.length / 5)

  return list.filter((_, i) => i % step === 0)
})

const statusOf = (p: Row) => p.late
  ? { title: 'متأخر', color: 'error', icon: 'tabler-alert-triangle' }
  : PROJECT_STATUS[p.status] ?? { title: p.status, color: 'secondary', icon: 'tabler-circle-dashed' }

const at = (d: string) => (day(d) - range.value.from) / range.value.span * 100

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

    <VCard v-else-if="tab === 'phases'" class="glass-card data-table-card" variant="flat">
      <PmTableToolbar title="مراحل المشاريع" icon="tabler-route" />
      <VTable v-mobile-cards hover>
        <thead>
          <tr>
            <th>#</th>
            <th class="gantt__name">المشروع</th>
            <th v-for="s in rows[0].phases" :key="s.key">{{ s.title }}</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(p, i) in rows" :key="p.id" class="cursor-pointer" @click="openRow($event, `/projects/${p.id}`)">
            <td class="text-medium-emphasis">{{ ((pager?.current_page ?? 1) - 1) * (pager?.per_page ?? 0) + i + 1 }}</td>
            <td><PmNameCell :name="p.name" icon="tabler-briefcase" :sub="`${p.code} — ${p.client || 'بدون عميل'}`" :href="`/projects/${p.id}`" /></td>
            <td v-for="s in p.phases" :key="s.key">
              <PmStageMenu v-slot="{ menu }" :project-id="p.id" :stage="s" :can="projectCan?.edit">
                <VChip
                  v-bind="menu"
                  :tag="menu ? 'button' : 'span'"
                  :type="menu ? 'button' : undefined"
                  size="small"
                  variant="tonal"
                  :color="STAGE_STATE[s.state].color"
                  :prepend-icon="STAGE_STATE[s.state].icon"
                  :append-icon="menu ? 'tabler-chevron-down' : undefined"
                >
                  {{ STAGE_STATE[s.state].title }}
                </VChip>
              </PmStageMenu>
            </td>
            <td class="text-no-wrap"><PmProjectActions :id="p.id" :name="p.name" :can="projectCan" /></td>
          </tr>
        </tbody>
      </VTable>
      <PmPager v-if="pager" :page="pager.current_page" :last-page="pager.last_page" :per-page="pager.per_page" :total="pager.total" @page="(page: number) => pmVisit({ page })" @per-page="(perPage: number) => pmVisit({ per_page: perPage, page: null })" />
    </VCard>

    <VCard v-else class="glass-card data-table-card" variant="flat">
      <PmTableToolbar title="المخطط الزمني للمشاريع" icon="tabler-chart-bar" />
      <DsEmptyState v-if="!dated.length" icon="tabler-calendar-off" title="لا توجد مشاريع لها تاريخ بداية ونهاية" description="أضف تاريخ البداية والنهاية من شاشة تعديل المشروع ليظهر على المخطط." />
      <VTable v-else v-mobile-cards hover>
        <thead>
          <tr>
            <th>#</th>
            <th class="gantt__name">المشروع</th>
            <th>الحالة</th>
            <th>الإنجاز</th>
            <th>الفترة</th>
            <th class="gantt__cell" aria-label="الجدول الزمني">
              <div class="gantt__track">
                <span v-for="m in months" :key="m.label" class="gantt__month" :style="{ insetInlineStart: `${m.start}%` }">{{ m.label }}</span>
              </div>
            </th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(p, i) in dated" :key="p.id" class="cursor-pointer" @click="openRow($event, `/projects/${p.id}`)">
            <td class="text-medium-emphasis">{{ i + 1 }}</td>
            <td><PmNameCell :name="p.name" icon="tabler-briefcase" :sub="`${p.code} — ${p.client || 'بدون عميل'}`" :href="`/projects/${p.id}`" /></td>
            <td>
              <VChip size="small" variant="tonal" :color="statusOf(p).color" :prepend-icon="statusOf(p).icon">{{ statusOf(p).title }}</VChip>
            </td>
            <td class="font-weight-medium">{{ p.progress }}%</td>
            <td class="text-body-2 text-no-wrap">
              <div>من {{ formatDate(p.start_date) }}</div>
              <div class="text-medium-emphasis">إلى {{ formatDate(p.end_date) }}</div>
            </td>
            <td class="gantt__cell">
              <div class="gantt__track">
                <div v-for="m in months" :key="m.label" class="gantt__line" :style="{ insetInlineStart: `${m.start}%` }" />
                <div
                  class="gantt__bar"
                  :class="`text-${statusOf(p).color}`"
                  :style="barStyle(p)"
                  :title="`${formatDate(p.start_date)} ← ${formatDate(p.end_date)} (${p.progress}%)`"
                  role="img"
                  :aria-label="`${p.name}: من ${p.start_date} إلى ${p.end_date}، الإنجاز ${p.progress}%${p.late ? '، متأخر' : ''}`"
                >
                  <div class="gantt__fill" :style="{ inlineSize: `${p.progress}%` }" />
                </div>
                <div class="gantt__today" :style="{ insetInlineStart: `${at(today)}%` }" />
              </div>
            </td>
            <td class="text-no-wrap"><PmProjectActions :id="p.id" :name="p.name" :can="projectCan" /></td>
          </tr>
        </tbody>
      </VTable>
      <div class="d-flex flex-wrap align-center gap-4 text-body-2 text-medium-emphasis pa-4">
        <template v-if="dated.length">
          <span class="d-flex align-center gap-2"><span class="gantt__key gantt__key--today" /> اليوم ({{ formatDate(today) }})</span>
          <span class="d-flex align-center gap-2"><span class="gantt__key gantt__key--done" /> المنجز</span>
          <span class="d-flex align-center gap-2"><span class="gantt__key" /> المتبقي</span>
        </template>
        <span v-if="undated">{{ undated }} مشروع بدون تواريخ كاملة غير معروض.</span>
      </div>
    </VCard>
  </div>
</template>

<style scoped>
.gantt__name { min-inline-size: 230px; }
.gantt__cell { inline-size: 40%; min-inline-size: 380px; }
.gantt__track { position: relative; flex: 1 0 100%; block-size: 40px; }
.gantt__month {
  position: absolute;
  inset-block-start: 50%;
  transform: translateY(-50%);
  padding-inline-start: 6px;
  white-space: nowrap;
}
.gantt__line {
  position: absolute;
  inset-block: 0;
  border-inline-start: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}
.gantt__bar {
  position: absolute;
  inset-block: 13px;
  overflow: hidden;
  border-radius: 7px;
  background: color-mix(in srgb, currentcolor 18%, transparent);
}
.gantt__fill { block-size: 100%; background: currentcolor; }
.gantt__today {
  position: absolute;
  inset-block: 0;
  inline-size: 2px;
  background: rgb(var(--v-theme-error));
}
.gantt__key {
  inline-size: 18px;
  block-size: 8px;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.18);
}
.gantt__key--done { background: rgb(var(--v-theme-on-surface)); }
.gantt__key--today { inline-size: 2px; block-size: 16px; background: rgb(var(--v-theme-error)); }
</style>
