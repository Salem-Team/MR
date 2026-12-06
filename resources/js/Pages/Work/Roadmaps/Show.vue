<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  roadmap: {
    id: number
    name: string
    description: string | null
    type: string
    type_label: string
    project: { id: number; name: string; code: string } | null
    status: string
    status_label: string
    progress: number
    start_date: string
    end_date: string | null
    milestones: Array<{
      id: number
      name: string
      description: string | null
      target_date: string
      progress: number
      status: string
      status_label: string
    }>
    phases: Array<{
      id: number
      name: string
      description: string | null
      target_date: string
      progress: number
      status: string
      status_label: string
      order: number
      tasks: Array<any>
    }>
    tasks: Array<any>
    created_at: string
    updated_at: string
  }
  users: Array<{ id: number; name: string; email: string }>
}>()
const { showConfirmDelete } = useDialog()
const { hasPermission } = usePermission()

// Dialogs
const showPhaseDialog = ref(false)
const showTaskDialog = ref(false)
const editingPhase = ref<any>(null)
const editingTask = ref<any>(null)
const selectedPhaseId = ref<number | null>(null)
const selectedParentTaskId = ref<number | null>(null)

// Forms
const phaseForm = useForm({
  name: '',
  description: '',
  target_date: '',
  order: 0,
})

const taskForm = useForm({
  name: '',
  description: '',
  phase_id: null as number | null,
  parent_task_id: null as number | null,
  start_date: '',
  due_date: '',
  priority: 'medium',
  status: 'todo',
  assignees: [] as number[],
})

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'info',
    active: 'primary',
    completed: 'success',
    cancelled: 'error',
    pending: 'info',
    in_progress: 'primary',
    todo: 'info',
    review: 'warning',
  }
  return colors[status] || 'secondary'
}

function getPriorityColor(priority: string) {
  const colors: Record<string, string> = {
    low: 'info',
    medium: 'primary',
    high: 'warning',
    urgent: 'error',
  }
  return colors[priority] || 'secondary'
}

function openPhaseDialog(phase?: any) {
  if (phase) {
    editingPhase.value = phase
    phaseForm.name = phase.name
    phaseForm.description = phase.description || ''
    phaseForm.target_date = phase.target_date
    phaseForm.order = phase.order
  }
  else {
    editingPhase.value = null
    phaseForm.reset()
    phaseForm.order = (props.roadmap.phases?.length || 0) + 1
  }
  showPhaseDialog.value = true
}

function openTaskDialog(task?: any, phaseId?: number, parentTaskId?: number) {
  if (task) {
    editingTask.value = task
    taskForm.name = task.name
    taskForm.description = task.description || ''
    taskForm.phase_id = phaseId ?? task.phase_id ?? null
    taskForm.parent_task_id = task.parent_task_id ?? parentTaskId ?? null
    taskForm.start_date = task.start_date || ''
    taskForm.due_date = task.due_date || ''
    taskForm.priority = task.priority || 'medium'
    taskForm.status = task.status || 'todo'
    taskForm.assignees = task.assignees?.map((a: any) => a.id) || []
  }
  else {
    editingTask.value = null
    taskForm.reset()
    taskForm.phase_id = phaseId ?? null
    taskForm.parent_task_id = parentTaskId ?? null
    taskForm.priority = 'medium'
    taskForm.status = 'todo'
    taskForm.assignees = []
  }
  selectedPhaseId.value = phaseId ?? null
  selectedParentTaskId.value = parentTaskId ?? null
  showTaskDialog.value = true
}

function savePhase() {
  if (editingPhase.value) {
    phaseForm.put(`/work/roadmap/${props.roadmap.id}/phases/${editingPhase.value.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        showPhaseDialog.value = false
        phaseForm.reset()
      },
    })
  }
  else {
    phaseForm.post(`/work/roadmap/${props.roadmap.id}/phases`, {
      preserveScroll: true,
      onSuccess: () => {
        showPhaseDialog.value = false
        phaseForm.reset()
      },
    })
  }
}

function saveTask() {
  if (editingTask.value) {
    taskForm.put(`/work/roadmap/${props.roadmap.id}/tasks/${editingTask.value.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        showTaskDialog.value = false
        taskForm.reset()
      },
    })
  }
  else {
    taskForm.post(`/work/roadmap/${props.roadmap.id}/tasks`, {
      preserveScroll: true,
      onSuccess: () => {
        showTaskDialog.value = false
        taskForm.reset()
      },
    })
  }
}

async function deletePhase(phaseId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه المرحلة؟')) {
    router.delete(`/work/roadmap/${props.roadmap.id}/phases/${phaseId}`, {
      preserveScroll: true,
    })
  }
}

async function deleteTask(taskId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه المهمة؟')) {
    router.delete(`/work/roadmap/${props.roadmap.id}/tasks/${taskId}`, {
      preserveScroll: true,
    })
  }
}

// Progress is AUTO-calculated from task status/subtasks — no manual progress
function updateTaskStatus(task: any, newStatus: string, phaseId?: number) {
  router.put(`/work/roadmap/${props.roadmap.id}/tasks/${task.id}`, {
    name: task.name,
    description: task.description ?? '',
    status: newStatus,
    priority: task.priority,
    start_date: task.start_date ?? '',
    due_date: task.due_date ?? '',
    assignees: task.assignees?.map((a: any) => a.id) || [],
  }, {
    preserveScroll: true,
    onSuccess: () => router.reload({ only: ['roadmap'] }),
  })
}

const taskStatusOptions = [
  { title: 'قيد الانتظار', value: 'todo' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'قيد المراجعة', value: 'review' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

function isTaskDelayed(task: any) {
  if (!task.due_date || task.status === 'completed' || task.status === 'cancelled')
    return false
  return new Date(task.due_date) < new Date(new Date().toDateString())
}

function renderTask(task: any, level = 0) {
  return {
    ...task,
    level,
    children: task.subtasks?.map((st: any) => renderTask(st, level + 1)) || [],
  }
}

const allTasks = computed(() => {
  const tasks: any[] = []
  props.roadmap.phases?.forEach((phase) => {
    phase.tasks?.forEach((task: any) => {
      tasks.push(renderTask(task))
    })
  })
  props.roadmap.tasks?.forEach((task: any) => {
    tasks.push(renderTask(task))
  })
  return tasks
})

const userOptions = computed(() => {
  return props.users.map(user => ({
    title: `${user.name} (${user.email})`,
    value: user.id,
  }))
})

const isRoadmapEmpty = computed(
  () =>
    (!props.roadmap.phases || props.roadmap.phases.length === 0)
    && (!props.roadmap.tasks || props.roadmap.tasks.length === 0),
)

definePage({
  meta: {
    layout: 'default',
  },
})
</script>

<template>
  <Head :title="roadmap.name" />

  <div class="show-page-layout roadmap-show-page" dir="rtl">
    <div class="page-header-wrapper mb-4 mb-md-5">
      <VCard class="page-header hero-card roadmap-show-hero" variant="flat">
        <VCardText class="pa-5 pa-sm-6">
          <div class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between gap-4">
            <div class="d-flex align-center gap-4 min-width-0 flex-grow-1">
              <div class="header-icon-box flex-shrink-0">
                <VIcon icon="tabler-map-route" size="28" color="white" />
              </div>
              <div class="min-width-0">
                <h1 class="text-h5 text-sm-h4 font-weight-bold mb-2 text-white">
                  {{ roadmap.name }}
                </h1>
                <div class="d-flex flex-wrap align-center gap-2">
                  <VChip size="small" color="white" variant="flat" class="text-primary font-weight-medium">
                    {{ roadmap.type_label }}
                  </VChip>
                  <VChip
                    size="small"
                    :color="getStatusColor(roadmap.status)"
                    variant="flat"
                    class="font-weight-medium"
                  >
                    {{ roadmap.status_label }}
                  </VChip>
                  <span v-if="roadmap.project" class="text-body-2 text-white text-opacity-90">
                    {{ roadmap.project.name }}
                  </span>
                </div>
              </div>
            </div>
            <div class="d-flex flex-wrap align-stretch align-md-center gap-2 flex-shrink-0">
              <VBtn
                v-if="hasPermission('work.roadmap.edit')"
                color="white"
                class="text-primary"
                prepend-icon="tabler-plus"
                @click="openPhaseDialog()"
              >
                مرحلة
              </VBtn>
              <VBtn
                v-if="hasPermission('work.roadmap.edit')"
                color="white"
                class="text-primary"
                prepend-icon="tabler-checkbox"
                @click="openTaskDialog(undefined)"
              >
                مهمة
              </VBtn>
              <VBtn
                v-if="hasPermission('work.roadmap.edit')"
                variant="outlined"
                color="white"
                prepend-icon="tabler-edit"
                @click="router.visit(`/work/roadmap/${roadmap.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                variant="tonal"
                color="white"
                prepend-icon="tabler-arrow-right"
                @click="router.visit('/work/roadmap')"
              >
                القائمة
              </VBtn>
            </div>
          </div>
          <div class="mt-5 roadmap-hero-progress">
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-body-2 text-white text-opacity-90">التقدّم الإجمالي (يُحسب تلقائياً من المهام)</span>
              <span class="text-h6 font-weight-bold text-white">{{ roadmap.progress }}%</span>
            </div>
            <VProgressLinear
              :model-value="roadmap.progress"
              bg-color="rgba(255,255,255,0.22)"
              color="white"
              height="10"
              rounded
            />
          </div>
        </VCardText>
      </VCard>
    </div>

    <VAlert
      type="info"
      variant="tonal"
      density="comfortable"
      class="mb-4 mb-md-5 roadmap-info-alert"
      border="start"
      rounded="lg"
    >
      <div class="text-body-2 roadmap-info-alert__text">
        <strong>يدوي:</strong> إنشاء وتعديل المراحل والمهام والمسؤولين والتواريخ.
        <br class="d-sm-none">
        <strong class="ms-sm-2">تلقائي:</strong> نسبة التقدّم على الخارطة والمراحل تُحسب من حالات المهام — غيّر الحالة من القائمة لتسجيل الإنجاز.
      </div>
    </VAlert>

    <VCard
      v-if="isRoadmapEmpty"
      class="glass-card roadmap-empty-card mb-6"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-8 pa-md-10 text-center">
        <DsEmptyState
          title="ابدأ خارطتك الزمنية"
          description="لا توجد مراحل أو مهام بعد في هذه الخارطة. يُفضّل إضافة مراحل ثم مهام داخل كل مرحلة مع تواريخ ومسؤولين."
          icon="tabler-flag-check"
        >
          <div class="d-flex flex-wrap justify-center gap-3">
            <VBtn
              v-if="hasPermission('work.roadmap.edit')"
              color="primary"
              size="large"
              prepend-icon="tabler-columns"
              @click="openPhaseDialog()"
            >
              إضافة أول مرحلة
            </VBtn>
            <VBtn
              v-if="hasPermission('work.roadmap.edit')"
              variant="tonal"
              color="primary"
              size="large"
              prepend-icon="tabler-list-check"
              @click="openTaskDialog(undefined)"
            >
              مهمة بدون مرحلة
            </VBtn>
          </div>
        </DsEmptyState>
      </VCardText>
    </VCard>

    <VRow>
      <VCol cols="12">
        <VCard class="glass-card roadmap-detail-card" variant="outlined" elevation="0">
          <VCardItem class="py-4 px-4 px-sm-5 border-b">
            <template #prepend>
              <VAvatar color="primary" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-list-details" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">
              التفاصيل والمتابعة
            </VCardTitle>
            <VCardSubtitle class="text-body-2">
              معلومات الخارطة، المراحل، والمهام
            </VCardSubtitle>
          </VCardItem>
          <VCardText class="pa-4 pa-sm-5">
            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  النوع
                </p>
                <VChip
                  size="small"
                  variant="tonal"
                >
                  {{ roadmap.type_label }}
                </VChip>
              </VCol>

              <VCol
                v-if="roadmap.project"
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  المشروع
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ roadmap.project?.name || '-' }}
                </p>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  الحالة
                </p>
                <VChip
                  :color="getStatusColor(roadmap.status)"
                  size="small"
                  variant="tonal"
                >
                  {{ roadmap.status_label }}
                </VChip>
              </VCol>

              <VCol cols="12" md="6">
                <p class="text-body-2 mb-1">
                  تاريخ البدء
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ roadmap.start_date || '—' }}
                </p>
              </VCol>
              <VCol cols="12" md="6">
                <p class="text-body-2 mb-1">
                  تاريخ الانتهاء المتوقع
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ roadmap.end_date || '—' }}
                </p>
              </VCol>

              <VCol cols="12">
                <p class="text-body-2 mb-1">
                  الوصف
                </p>
                <p class="text-body-1">
                  {{ roadmap.description || '-' }}
                </p>
              </VCol>

              <!-- Timeline overview -->
              <VCol
                v-if="roadmap.phases && roadmap.phases.length > 0"
                cols="12"
              >
                <div class="roadmap-timeline-overview mb-6">
                  <p class="text-subtitle-1 font-weight-medium text-medium-emphasis mb-3">
                    نظرة على المراحل
                  </p>
                  <div class="d-flex flex-column gap-2">
                    <div
                      v-for="phase in roadmap.phases"
                      :key="phase.id"
                      class="d-flex align-center gap-3 roadmap-timeline-item"
                    >
                      <div class="roadmap-timeline-dot" :class="{ 'roadmap-timeline-dot--completed': phase.progress === 100 }" />
                      <div class="flex-grow-1 min-width-0">
                        <div class="d-flex align-center justify-space-between gap-2 mb-1">
                          <span class="text-body-2 font-weight-medium">{{ phase.name }}</span>
                          <span class="text-body-2 text-medium-emphasis">{{ phase.progress }}%</span>
                        </div>
                        <VProgressLinear
                          :model-value="phase.progress"
                          :color="phase.progress === 100 ? 'success' : 'primary'"
                          height="6"
                          rounded
                        />
                      </div>
                    </div>
                  </div>
                </div>
              </VCol>

              <!-- Phases -->
              <VCol
                v-if="roadmap.phases && roadmap.phases.length > 0"
                cols="12"
              >
                <p class="text-h6 mb-4">
                  المراحل والمهام
                </p>
                <VExpansionPanels>
                  <VExpansionPanel
                    v-for="phase in roadmap.phases"
                    :key="phase.id"
                  >
                    <VExpansionPanelTitle>
                      <div class="d-flex align-center justify-space-between w-100">
                        <div class="d-flex align-center gap-3">
                          <span class="font-weight-medium">{{ phase.name }}</span>
                          <VChip
                            :color="getStatusColor(phase.status)"
                            size="small"
                            variant="tonal"
                          >
                            {{ phase.status_label }}
                          </VChip>
                          <span class="text-body-2 text-medium-emphasis">
                            {{ phase.target_date }}
                          </span>
                        </div>
                        <div class="d-flex align-center gap-2 roadmap-readonly-progress">
                          <VProgressLinear
                            :model-value="phase.progress"
                            color="primary"
                            height="8"
                            rounded
                            class="flex-grow-1 progress-cap-140"
                          />
                          <span class="text-body-2 font-weight-medium">{{ phase.progress }}%</span>
                          <VBtn
                            v-if="hasPermission('work.roadmap.edit')"
                            icon
                            size="small"
                            variant="text"
                            @click.stop="openPhaseDialog(phase)"
                          >
                            <VIcon>tabler-edit</VIcon>
                          </VBtn>
                          <VBtn
                            v-if="hasPermission('work.roadmap.edit')"
                            icon
                            size="small"
                            variant="text"
                            color="error"
                            @click.stop="deletePhase(phase.id)"
                          >
                            <VIcon>tabler-trash</VIcon>
                          </VBtn>
                        </div>
                      </div>
                    </VExpansionPanelTitle>
                    <VExpansionPanelText>
                      <div class="mb-3">
                        <p class="text-body-2">
                          {{ phase.description || 'لا يوجد وصف' }}
                        </p>
                      </div>
                      <div v-if="hasPermission('work.roadmap.edit')" class="d-flex justify-end mb-3">
                        <VBtn
                          size="small"
                          prepend-icon="tabler-plus"
                          @click="openTaskDialog(undefined, phase.id)"
                        >
                          إضافة مهمة للمرحلة
                        </VBtn>
                      </div>
                      <VList>
                        <VListItem
                          v-for="task in phase.tasks"
                          :key="task.id"
                          class="mb-2"
                        >
                          <VCard
                            variant="outlined"
                            class="pa-3"
                          >
                            <div class="d-flex align-center justify-space-between">
                              <div class="flex-grow-1">
                                <div class="d-flex align-center gap-2 mb-2">
                                  <span class="font-weight-medium">{{ task.name }}</span>
                                  <VChip
                                    :color="getStatusColor(task.status)"
                                    size="small"
                                    variant="tonal"
                                  >
                                    {{ task.status_label }}
                                  </VChip>
                                  <VChip
                                    :color="getPriorityColor(task.priority)"
                                    size="small"
                                    variant="tonal"
                                  >
                                    {{ task.priority_label }}
                                  </VChip>
                                </div>
                                <p
                                  v-if="task.description"
                                  class="text-body-2 mb-2"
                                >
                                  {{ task.description }}
                                </p>
                                <div class="d-flex align-center gap-3 flex-wrap">
                                  <div class="d-flex align-center gap-2 roadmap-readonly-progress">
                                    <VProgressLinear
                                      :model-value="task.progress"
                                      :color="task.progress === 100 ? 'success' : 'primary'"
                                      height="6"
                                      rounded
                                      class="flex-grow-1 progress-range-80-120"
                                    />
                                    <span class="text-body-2">{{ task.progress }}%</span>
                                  </div>
                                  <VSelect
                                    v-if="hasPermission('work.roadmap.edit') && !task.subtasks?.length"
                                    :model-value="task.status"
                                    :items="taskStatusOptions"
                                    density="compact"
                                    hide-details
                                    class="roadmap-task-status-select select-min-130"
                                    @update:model-value="updateTaskStatus(task, $event, phase.id)"
                                  />
                                  <VChip
                                    v-if="isTaskDelayed(task)"
                                    size="x-small"
                                    color="error"
                                    variant="tonal"
                                  >
                                    متأخر
                                  </VChip>
                                  <div
                                    v-if="task.assignees && task.assignees.length > 0"
                                    class="d-flex align-center gap-1"
                                  >
                                    <VIcon size="16" color="primary">
                                      tabler-user
                                    </VIcon>
                                    <span class="text-body-2">{{ task.assignees.map((a: any) => a.name).join(', ') }}</span>
                                  </div>
                                </div>
                              </div>
                              <div v-if="hasPermission('work.roadmap.edit') || hasPermission('work.roadmap.delete')" class="d-flex gap-1">
                                <VBtn
                                  v-if="hasPermission('work.roadmap.edit')"
                                  icon
                                  size="small"
                                  variant="text"
                                  @click="openTaskDialog(task, phase.id)"
                                >
                                  <VIcon>tabler-edit</VIcon>
                                </VBtn>
                                <VBtn
                                  v-if="hasPermission('work.roadmap.edit')"
                                  icon
                                  size="small"
                                  variant="text"
                                  @click="openTaskDialog(undefined, phase.id, task.id)"
                                >
                                  <VIcon>tabler-plus</VIcon>
                                </VBtn>
                                <VBtn
                                  v-if="hasPermission('work.roadmap.delete')"
                                  icon
                                  size="small"
                                  variant="text"
                                  color="error"
                                  @click="deleteTask(task.id)"
                                >
                                  <VIcon>tabler-trash</VIcon>
                                </VBtn>
                              </div>
                            </div>
                            <!-- Subtasks -->
                            <div
                              v-if="task.subtasks && task.subtasks.length > 0"
                              class="mt-3 ms-6 roadmap-subtasks-nest"
                            >
                              <VList
                                density="compact"
                                variant="outlined"
                              >
                                <VListItem
                                  v-for="subtask in task.subtasks"
                                  :key="subtask.id"
                                  class="mb-1"
                                >
                                  <div class="d-flex align-center justify-space-between w-100 gap-2">
                                    <div class="flex-grow-1 min-width-0">
                                      <span class="text-body-2">{{ subtask.name }}</span>
                                      <VSelect
                                        v-if="hasPermission('work.roadmap.edit')"
                                        :model-value="subtask.status"
                                        :items="taskStatusOptions"
                                        density="compact"
                                        hide-details
                                        class="roadmap-task-status-select d-inline-block ms-2 select-range-110-120"
                                        @update:model-value="updateTaskStatus(subtask, $event, phase.id)"
                                      />
                                      <VChip
                                        v-else
                                        :color="getStatusColor(subtask.status)"
                                        size="x-small"
                                        variant="tonal"
                                        class="ms-2"
                                      >
                                        {{ subtask.status_label }}
                                      </VChip>
                                    </div>
                                    <div v-if="hasPermission('work.roadmap.edit') || hasPermission('work.roadmap.delete')" class="d-flex gap-1 flex-shrink-0">
                                      <VBtn
                                        v-if="hasPermission('work.roadmap.edit')"
                                        icon
                                        size="x-small"
                                        variant="text"
                                        @click="openTaskDialog(subtask, phase.id, task.id)"
                                      >
                                        <VIcon size="16">
                                          tabler-edit
                                        </VIcon>
                                      </VBtn>
                                      <VBtn
                                        v-if="hasPermission('work.roadmap.delete')"
                                        icon
                                        size="x-small"
                                        variant="text"
                                        color="error"
                                        @click="deleteTask(subtask.id)"
                                      >
                                        <VIcon size="16">
                                          tabler-trash
                                        </VIcon>
                                      </VBtn>
                                    </div>
                                  </div>
                                </VListItem>
                              </VList>
                            </div>
                          </VCard>
                        </VListItem>
                      </VList>
                    </VExpansionPanelText>
                  </VExpansionPanel>
                </VExpansionPanels>
              </VCol>

              <!-- Tasks without Phase -->
              <VCol
                v-if="roadmap.tasks && roadmap.tasks.length > 0"
                cols="12"
              >
                <p class="text-h6 mb-4">
                  المهام (بدون مرحلة)
                </p>
                <VList>
                  <VListItem
                    v-for="task in roadmap.tasks"
                    :key="task.id"
                    class="mb-2"
                  >
                    <VCard
                      variant="outlined"
                      class="pa-3"
                    >
                      <div class="d-flex align-center justify-space-between">
                        <div class="flex-grow-1">
                          <div class="d-flex align-center gap-2 mb-2">
                            <span class="font-weight-medium">{{ task.name }}</span>
                            <VChip
                              :color="getStatusColor(task.status)"
                              size="small"
                              variant="tonal"
                            >
                              {{ task.status_label }}
                            </VChip>
                            <VChip
                              :color="getPriorityColor(task.priority)"
                              size="small"
                              variant="tonal"
                            >
                              {{ task.priority_label }}
                            </VChip>
                          </div>
                          <p
                            v-if="task.description"
                            class="text-body-2 mb-2"
                          >
                            {{ task.description }}
                          </p>
                          <div class="d-flex align-center gap-3 flex-wrap">
                            <div class="d-flex align-center gap-2 roadmap-readonly-progress">
                              <VProgressLinear
                                :model-value="task.progress"
                                :color="task.progress === 100 ? 'success' : 'primary'"
                                height="6"
                                rounded
                                class="flex-grow-1 progress-range-80-120"
                              />
                              <span class="text-body-2">{{ task.progress }}%</span>
                            </div>
                            <VSelect
                              v-if="hasPermission('work.roadmap.edit') && !task.subtasks?.length"
                              :model-value="task.status"
                              :items="taskStatusOptions"
                              density="compact"
                              hide-details
                              class="roadmap-task-status-select select-min-130"
                              @update:model-value="updateTaskStatus(task, $event)"
                            />
                            <VChip
                              v-if="isTaskDelayed(task)"
                              size="x-small"
                              color="error"
                              variant="tonal"
                            >
                              متأخر
                            </VChip>
                            <div
                              v-if="task.assignees && task.assignees.length > 0"
                              class="d-flex align-center gap-1"
                            >
                              <VIcon size="16" color="primary">
                                tabler-user
                              </VIcon>
                              <span class="text-body-2">{{ task.assignees.map((a: any) => a.name).join(', ') }}</span>
                            </div>
                          </div>
                        </div>
                        <div v-if="hasPermission('work.roadmap.edit') || hasPermission('work.roadmap.delete')" class="d-flex gap-1">
                          <VBtn
                            v-if="hasPermission('work.roadmap.edit')"
                            icon
                            size="small"
                            variant="text"
                            @click="openTaskDialog(task)"
                          >
                            <VIcon>tabler-edit</VIcon>
                          </VBtn>
                          <VBtn
                            v-if="hasPermission('work.roadmap.edit')"
                            icon
                            size="small"
                            variant="text"
                            @click="openTaskDialog(undefined, undefined, task.id)"
                          >
                            <VIcon>tabler-plus</VIcon>
                          </VBtn>
                          <VBtn
                            v-if="hasPermission('work.roadmap.delete')"
                            icon
                            size="small"
                            variant="text"
                            color="error"
                            @click="deleteTask(task.id)"
                          >
                            <VIcon>tabler-trash</VIcon>
                          </VBtn>
                        </div>
                      </div>
                    </VCard>
                  </VListItem>
                </VList>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Phase Dialog -->
    <VDialog
      v-model="showPhaseDialog"
      max-width="560"
      scrollable
    >
      <VCard class="roadmap-dialog-card" rounded="xl">
        <VCardTitle class="text-h6 pa-5 pb-2">
          {{ editingPhase ? 'تعديل المرحلة' : 'إضافة مرحلة جديدة' }}
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="savePhase">
            <FormFeedbackSummary :inertia-form="phaseForm" />
            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="phaseForm.name"
                  label="اسم المرحلة"
                  required
                  :error-messages="phaseForm.errors.name"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="phaseForm.description"
                  label="الوصف"
                  rows="3"
                  :error-messages="phaseForm.errors.description"
                />
              </VCol>
              <VCol cols="12">
                <AppDateTimePicker
                  v-model="phaseForm.target_date"
                  label="تاريخ الهدف"
                  required
                  :error-messages="phaseForm.errors.target_date"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex gap-2 justify-end">
                  <VBtn
                    variant="tonal"
                    @click="showPhaseDialog = false"
                  >
                    إلغاء
                  </VBtn>
                  <VBtn
                    type="submit"
                    :loading="phaseForm.processing"
                  >
                    حفظ
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Task Dialog -->
    <VDialog
      v-model="showTaskDialog"
      max-width="720"
      scrollable
    >
      <VCard class="roadmap-dialog-card" rounded="xl">
        <VCardTitle class="text-h6 pa-5 pb-2">
          {{ editingTask ? 'تعديل المهمة' : 'إضافة مهمة جديدة' }}
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="saveTask">
            <FormFeedbackSummary :inertia-form="taskForm" />
            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="taskForm.name"
                  label="اسم المهمة"
                  required
                  :error-messages="taskForm.errors.name"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="taskForm.description"
                  label="الوصف"
                  rows="3"
                  :error-messages="taskForm.errors.description"
                />
              </VCol>
              <VCol
                v-if="!selectedParentTaskId"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="taskForm.phase_id"
                  :items="[
                    { title: 'بدون مرحلة', value: null },
                    ...(roadmap.phases?.map(p => ({ title: p.name, value: p.id })) || []),
                  ]"
                  label="المرحلة"
                  :error-messages="taskForm.errors.phase_id"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="taskForm.status"
                  :items="taskStatusOptions"
                  label="الحالة (يُحسب التقدم تلقائياً)"
                  :error-messages="taskForm.errors.status"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="taskForm.priority"
                  :items="[
                    { title: 'منخفض', value: 'low' },
                    { title: 'متوسط', value: 'medium' },
                    { title: 'عالي', value: 'high' },
                    { title: 'عاجل', value: 'urgent' },
                  ]"
                  label="الأولوية"
                  required
                  :error-messages="taskForm.errors.priority"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="taskForm.start_date"
                  label="تاريخ البدء"
                  :error-messages="taskForm.errors.start_date"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="taskForm.due_date"
                  label="تاريخ الانتهاء"
                  :error-messages="taskForm.errors.due_date"
                />
              </VCol>
              <VCol cols="12">
                <AppSelect
                  v-model="taskForm.assignees"
                  :items="userOptions"
                  label="المسؤولين"
                  multiple
                  chips
                  :error-messages="taskForm.errors.assignees"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex gap-2 justify-end">
                  <VBtn
                    variant="tonal"
                    @click="showTaskDialog = false"
                  >
                    إلغاء
                  </VBtn>
                  <VBtn
                    type="submit"
                    :loading="taskForm.processing"
                  >
                    حفظ
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.roadmap-timeline-overview {
  padding: 1rem 1.25rem;
  border-radius: 12px;
  background: rgba(var(--v-theme-surface-variant), 0.3);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.roadmap-timeline-item {
  padding: 0.5rem 0;
}

.roadmap-timeline-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  flex-shrink: 0;
  background: rgb(var(--v-theme-primary));
  opacity: 0.7;
  transition: opacity 0.2s ease;

  &--completed {
    background: rgb(var(--v-theme-success));
    opacity: 1;
  }
}

.roadmap-readonly-progress {
  min-width: 0;
}

.roadmap-task-status-select {
  max-width: 140px;
}
</style>
