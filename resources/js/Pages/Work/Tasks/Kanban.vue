<script setup lang="ts">
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'
import { usePermission } from '@/composables/usePermission'
import { useTaskCompletionConfirm } from '@/composables/useTaskCompletionConfirm'
import { formatDate } from '@/utils/date'
import { getBranchDisplayName, getClientDisplayName } from '@/utils/taskDisplay'

const props = defineProps<{
  tasksByStatus: {
    todo: any[]
    in_progress: any[]
    review: any[]
    completed: any[]
  }
  projects: Array<{ id: number; name: string; code: string }>
  filterProjectId?: string | number
}>()

definePage({
  meta: { layout: 'default' },
})

const { hasPermission } = usePermission()
const { confirmKanbanComplete } = useTaskCompletionConfirm()

const columns = [
  { key: 'todo', title: 'جديد', color: 'info', icon: 'tabler-circle-dashed' },
  { key: 'in_progress', title: 'قيد التنفيذ', color: 'primary', icon: 'tabler-progress' },
  { key: 'review', title: 'مراجعة', color: 'warning', icon: 'tabler-eye' },
  { key: 'completed', title: 'مكتمل', color: 'success', icon: 'tabler-circle-check' },
]

const priorityLabels: Record<string, string> = {
  low: 'منخفضة',
  medium: 'متوسطة',
  high: 'عالية',
  urgent: 'عاجلة',
}

const priorityColors: Record<string, string> = {
  low: 'success',
  medium: 'info',
  high: 'warning',
  urgent: 'error',
}

const filterProject = ref<string | number | ''>(props.filterProjectId ?? '')

function applyFilter() {
  router.get(ROUTES.WORK_TASKS_KANBAN, filterProject.value ? { project_id: filterProject.value } : {}, { preserveState: true })
}

async function moveTask(task: any, newStatus: string) {
  if (task.status === newStatus)
    return
  if (!hasPermission('work.tasks.edit'))
    return
  if (newStatus === 'completed' && task.status !== 'completed') {
    if (!(await confirmKanbanComplete(task)))
      return
  }
  const payload = {
    name: task.name,
    description: task.description ?? '',
    government_entity: task.government_entity ?? '',
    city: task.city ?? '',
    project_id: task.project_id,
    assigned_to: task.assigned_to ?? '',
    priority: task.priority,
    status: newStatus,
    start_date: task.start_date ?? '',
    due_date: task.due_date ?? '',
    tags: Array.isArray(task.tags) ? task.tags.map((t: any) => t.id ?? t).filter(Boolean) : [],
  }
  router.put(`/work/tasks/${task.id}`, payload, { preserveScroll: true })
}

function openTask(task: any) {
  router.visit(`/work/tasks/${task.id}`)
}
</script>

<template>
  <Head title="لوحة المهام المرئية" />
  <div dir="rtl" class="kanban-page">
    <VCard variant="flat" class="kanban-page__header mb-4">
      <VCardText class="kanban-toolbar pa-3 pa-sm-4">
        <div class="kanban-toolbar__title">
          <VIcon icon="tabler-layout-kanban" size="28" color="primary" class="flex-shrink-0" />
          <h1 class="text-h5 text-sm-h4 font-weight-bold kanban-toolbar__heading">
            لوحة المهام
          </h1>
        </div>
        <div class="kanban-toolbar__actions">
          <VSelect
            v-model="filterProject"
            :items="[{ title: 'كل المشاريع', value: '' }, ...projects.map(p => ({ title: p.name, value: p.id }))]"
            density="compact"
            hide-details
            class="kanban-filter-project"
            @update:model-value="applyFilter"
          />
          <div class="kanban-toolbar__buttons">
            <VBtn
              v-if="hasPermission('work.tasks.create')"
              :to="ROUTES.WORK_TASKS_CREATE"
              color="primary"
              prepend-icon="tabler-plus"
              class="kanban-toolbar__btn"
            >
              مهمة جديدة
            </VBtn>
            <VBtn
              variant="tonal"
              :href="ROUTES.WORK_TASKS_INDEX"
              prepend-icon="tabler-list"
              class="kanban-toolbar__btn"
            >
              عرض القائمة
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <div class="kanban-board">
      <VCard
        v-for="col in columns"
        :key="col.key"
        class="kanban-column"
        variant="outlined"
      >
        <VCardText class="pa-3">
          <div class="d-flex align-center gap-2 mb-3">
            <VIcon :icon="col.icon" :color="col.color" size="20" />
            <span class="font-weight-medium">{{ col.title }}</span>
            <VChip size="x-small" color="default" variant="tonal">
              {{ (tasksByStatus[col.key as keyof typeof tasksByStatus] || []).length }}
            </VChip>
          </div>
          <div class="kanban-cards d-flex flex-column gap-2">
            <VCard
              v-for="task in (tasksByStatus[col.key as keyof typeof tasksByStatus] || [])"
              :key="task.id"
              variant="flat"
              class="kanban-card"
              border
            >
              <VCardText class="pa-3">
                <div class="d-flex align-start justify-space-between gap-2">
                  <div class="flex-grow-1 min-width-0 kanban-card__body" @click="openTask(task)">
                    <div class="text-body-2 font-weight-medium mb-1 cursor-pointer text-primary kanban-card__title">
                      {{ task.name }}
                    </div>
                    <div v-if="task.description" class="text-caption text-medium-emphasis mb-1 kanban-card__desc">
                      {{ task.description }}
                    </div>
                    <div v-if="getClientDisplayName(task.project?.client)" class="text-caption text-medium-emphasis mb-1 d-flex align-center gap-1">
                      <VIcon icon="tabler-user-circle" size="13" />
                      <span class="kanban-card__line">{{ getClientDisplayName(task.project?.client) }}</span>
                    </div>
                    <div v-if="getBranchDisplayName(task.project?.client?.branch)" class="text-caption text-medium-emphasis mb-1 d-flex align-center gap-1">
                      <VIcon icon="tabler-building-store" size="13" />
                      <span class="kanban-card__line">{{ getBranchDisplayName(task.project?.client?.branch) }}</span>
                    </div>
                    <div v-if="task.project" class="text-caption text-medium-emphasis mb-1 d-flex align-center gap-1">
                      <VIcon icon="tabler-folder" size="13" />
                      <span class="kanban-card__line">{{ task.project.name }}</span>
                    </div>
                    <div v-if="task.assigned_user" class="text-caption text-medium-emphasis d-flex align-center gap-1">
                      <VIcon icon="tabler-user" size="13" />
                      <span class="kanban-card__line">{{ task.assigned_user.name }}</span>
                    </div>
                    <div class="d-flex align-center flex-wrap gap-1 mt-2">
                      <VChip size="x-small" variant="tonal" :color="priorityColors[task.priority] || 'default'">
                        {{ priorityLabels[task.priority] || task.priority }}
                      </VChip>
                      <span v-if="task.due_date" class="text-caption d-flex align-center gap-1">
                        <VIcon icon="tabler-calendar-due" size="13" />
                        {{ formatDate(task.due_date) }}
                      </span>
                      <span v-if="col.key === 'completed' && task.completed_at" class="text-caption text-success d-flex align-center gap-1">
                        <VIcon icon="tabler-circle-check" size="13" color="success" />
                        {{ formatDate(task.completed_at) }}
                      </span>
                    </div>
                  </div>
                  <VMenu v-if="hasPermission('work.tasks.edit')" location="start">
                    <template #activator="{ props: menuProps }">
                      <VBtn v-bind="menuProps" icon size="x-small" variant="text" />
                    </template>
                    <VList density="compact">
                      <VListItem
                        v-for="c in columns"
                        :key="c.key"
                        :disabled="task.status === c.key"
                        @click="moveTask(task, c.key)"
                      >
                        <VIcon :icon="c.icon" start size="18" />
                        {{ c.title }}
                      </VListItem>
                    </VList>
                  </VMenu>
                </div>
              </VCardText>
            </VCard>
          </div>
        </VCardText>
      </VCard>
    </div>
  </div>
</template>

<style scoped lang="scss">
/* ارتفاع العمود: يترك مكان للهيدر + شريط الموبايل + safe area */
$kanban-offset: 200px;
$kanban-offset-mobile: 240px;

.kanban-page {
  width: 100%;
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding-bottom: max(12px, env(safe-area-inset-bottom, 0px));
}

@media (max-width: 919.98px) {
  .kanban-page {
    padding-bottom: max(
      12px,
      calc(env(safe-area-inset-bottom, 0px) + var(--app-mobile-bottom-nav-height, 56px))
    );
  }
}

.kanban-toolbar {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 14px;
}

.kanban-toolbar__title {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.kanban-toolbar__heading {
  margin: 0;
  line-height: 1.3;
  word-break: break-word;
}

.kanban-toolbar__actions {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

.kanban-toolbar__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.kanban-toolbar__btn {
  flex: 1 1 auto;
  min-width: min(140px, 100%);
}

@media (min-width: 960px) {
  .kanban-toolbar {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
  }

  .kanban-toolbar__actions {
    flex-direction: row;
    align-items: center;
    flex-wrap: wrap;
    justify-content: flex-end;
    flex: 1;
    min-width: 0;
  }

  .kanban-toolbar__buttons {
    flex: 0 1 auto;
  }

  .kanban-toolbar__btn {
    flex: 0 0 auto;
    min-width: unset;
  }
}

.kanban-filter-project {
  width: 100%;
  min-width: 0;
  max-width: 100%;
}

@media (min-width: 600px) {
  .kanban-filter-project {
    width: auto;
    min-width: 200px;
    max-width: min(320px, 100%);
  }
}

/* ——— لوحة الأعمدة ——— */
.kanban-board {
  display: flex;
  flex-direction: row;
  flex-wrap: nowrap;
  gap: 12px;
  min-height: min(420px, 55dvh);
  overflow-x: auto;
  overflow-y: hidden;
  scroll-snap-type: x mandatory;
  -webkit-overflow-scrolling: touch;
  scrollbar-gutter: stable;
  padding-bottom: 8px;
  margin-inline: -2px;
  padding-inline: 2px;
}

.kanban-column {
  flex: 0 0 min(86vw, 300px);
  width: min(86vw, 300px);
  max-width: 100%;
  min-width: 0;
  scroll-snap-align: start;
  max-height: calc(100dvh - #{$kanban-offset-mobile});
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

.kanban-column :deep(.v-card-text) {
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
  min-height: 0;
  overflow: hidden;
}

.kanban-cards {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
}

/* تابلت: شبكة عمودين */
@media (min-width: 600px) and (max-width: 959.98px) {
  .kanban-board {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    overflow-x: visible;
    scroll-snap-type: none;
    margin-inline: 0;
    padding-inline: 0;
  }

  .kanban-column {
    flex: unset;
    width: 100% !important;
    max-height: calc(100dvh - #{$kanban-offset});
  }
}

/* سطح المكتب: أربعة أعمدة متساوية تملأ العرض */
@media (min-width: 960px) {
  .kanban-board {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    overflow-x: visible;
    scroll-snap-type: none;
    margin-inline: 0;
    padding-inline: 0;
    max-width: min(1920px, 100%);
    margin-inline: auto;
  }

  .kanban-column {
    flex: unset;
    width: 100% !important;
    max-height: calc(100dvh - #{$kanban-offset});
  }
}

@media (min-width: 1400px) {
  .kanban-board {
    gap: 20px;
  }

  .kanban-column {
    max-height: calc(100dvh - 180px);
  }
}

.kanban-card {
  cursor: default;
}

.kanban-card__title {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
  word-break: break-word;
}

.kanban-card__desc {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  word-break: break-word;
}

.kanban-card__line {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cursor-pointer {
  cursor: pointer;
}
</style>
