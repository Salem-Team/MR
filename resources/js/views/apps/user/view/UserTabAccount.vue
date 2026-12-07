<script lang="ts" setup>
import { router } from '@inertiajs/vue3'
import UserInvoiceTable from './UserInvoiceTable.vue'
import { formatDate as formatDateDisplay } from '@/utils/date'

interface Props {
  userData?: any
  projects?: any[]
  tasks?: any[]
  recentActivity?: any[]
}

const props = withDefaults(defineProps<Props>(), {
  projects: () => [],
  tasks: () => [],
  recentActivity: () => [],
})

// Project Table Header
const projectTableHeaders = [
  { title: 'المشروع', key: 'project' },
  { title: 'العميل', key: 'client' },
  { title: 'مدير المشروع', key: 'project_manager' },
  { title: 'التقدم', key: 'progress' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const taskTableHeaders = [
  { title: 'المهمة', key: 'task' },
  { title: 'المشروع', key: 'project' },
  { title: 'الأولوية', key: 'priority' },
  { title: 'الحالة', key: 'status' },
  { title: 'تاريخ الاستحقاق', key: 'due_date' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const searchProjects = ref('')
const searchTasks = ref('')

const projectOptions = ref({ itemsPerPage: 5, page: 1 })
const taskOptions = ref({ itemsPerPage: 5, page: 1 })

function resolveStatusColor(status: string) {
  const statusMap: Record<string, string> = {
    active: 'success',
    completed: 'primary',
    on_hold: 'warning',
    cancelled: 'error',
    todo: 'default',
    in_progress: 'info',
    done: 'success',
  }
  return statusMap[status] || 'default'
}

function resolveStatusLabel(status: string) {
  const statusMap: Record<string, string> = {
    active: 'نشط',
    completed: 'مكتمل',
    on_hold: 'متوقف',
    cancelled: 'ملغي',
    todo: 'قيد الانتظار',
    in_progress: 'قيد التنفيذ',
    done: 'منجز',
  }
  return statusMap[status] || 'غير محدد'
}

function resolvePriorityColor(priority: string) {
  const priorityMap: Record<string, string> = {
    high: 'error',
    medium: 'warning',
    low: 'info',
  }
  return priorityMap[priority] || 'default'
}

function viewProject(project: any) {
  router.visit(`/work/projects/${project.id}`)
}

function viewTask(task: any) {
  if (task.project)
    router.visit(`/work/tasks/${task.id}`)
}

function formatDate(dateString: string) {
  if (!dateString)
    return '-'
  const date = new Date(dateString)
  const now = new Date()
  const diffMs = now.getTime() - date.getTime()
  const diffMins = Math.floor(diffMs / 60000)
  const diffHours = Math.floor(diffMs / 3600000)
  const diffDays = Math.floor(diffMs / 86400000)

  if (diffMins < 1)
    return 'الآن'
  if (diffMins < 60)
    return `منذ ${diffMins} دقيقة`
  if (diffHours < 24)
    return `منذ ${diffHours} ساعة`
  if (diffDays < 7)
    return `منذ ${diffDays} يوم`

  return formatDateDisplay(dateString)
}
</script>

<template>
  <VRow>
    <!-- Projects Section -->
    <VCol cols="12">
      <VCard>
        <VCardText class="d-flex justify-space-between align-center flex-wrap gap-4">
          <h5 class="text-h5">
            قائمة المشاريع
          </h5>

          <div class="max-inline-250">
            <AppTextField
              v-model="searchProjects"
              placeholder="بحث في المشاريع..."
              prepend-inner-icon="tabler-search"
              clearable
            />
          </div>
        </VCardText>
        <VDivider />

        <VDataTable
          v-model:page="projectOptions.page"
          :headers="projectTableHeaders"
          :items-per-page="projectOptions.itemsPerPage"
          :items="props.projects"
          item-value="id"
          hide-default-footer
          :search="searchProjects"
          class="text-no-wrap"
        >
          <!-- Project -->
          <template #item.project="{ item }">
            <div class="d-flex align-center gap-x-3">
              <VAvatar
                :size="34"
                color="primary"
                variant="tonal"
              >
                <VIcon icon="tabler-folder" />
              </VAvatar>
              <div>
                <h6 class="text-h6 text-no-wrap">
                  {{ item.name }}
                </h6>
                <div class="text-body-2">
                  {{ item.code }}
                </div>
              </div>
            </div>
          </template>

          <!-- Client -->
          <template #item.client="{ item }">
            <div class="text-base text-high-emphasis">
              {{ item.client?.name || '-' }}
            </div>
          </template>

          <!-- Project Manager -->
          <template #item.project_manager="{ item }">
            <div class="text-base text-high-emphasis">
              {{ item.project_manager?.name || '-' }}
            </div>
          </template>

          <!-- Progress -->
          <template #item.progress="{ item }">
            <div class="d-flex align-center gap-3">
              <div class="flex-grow-1">
                <VProgressLinear
                  :height="6"
                  :model-value="item.progress"
                  color="primary"
                  rounded
                />
              </div>
              <div class="text-body-1 text-high-emphasis">
                {{ item.progress }}%
              </div>
            </div>
          </template>

          <!-- Status -->
          <template #item.status="{ item }">
            <VChip
              :color="resolveStatusColor(item.status)"
              size="small"
            >
              {{ resolveStatusLabel(item.status) }}
            </VChip>
          </template>

          <!-- Actions -->
          <template #item.actions="{ item }">
            <IconBtn @click="viewProject(item)">
              <VIcon icon="tabler-eye" />
            </IconBtn>
          </template>

          <template #bottom>
            <TablePagination
              v-model:page="projectOptions.page"
              :items-per-page="projectOptions.itemsPerPage"
              :total-items="props.projects.length"
            />
          </template>
        </VDataTable>
      </VCard>
    </VCol>

    <!-- Tasks Section -->
    <VCol cols="12">
      <VCard>
        <VCardText class="d-flex justify-space-between align-center flex-wrap gap-4">
          <h5 class="text-h5">
            قائمة المهام
          </h5>

          <div class="max-inline-250">
            <AppTextField
              v-model="searchTasks"
              placeholder="بحث في المهام..."
              prepend-inner-icon="tabler-search"
              clearable
            />
          </div>
        </VCardText>
        <VDivider />

        <VDataTable
          v-model:page="taskOptions.page"
          :headers="taskTableHeaders"
          :items-per-page="taskOptions.itemsPerPage"
          :items="props.tasks"
          item-value="id"
          hide-default-footer
          :search="searchTasks"
          class="text-no-wrap"
        >
          <!-- Task -->
          <template #item.task="{ item }">
            <div>
              <h6 class="text-h6">
                {{ item.title }}
              </h6>
              <div
                v-if="item.description"
                class="text-body-2 text-medium-emphasis"
              >
                {{ item.description.substring(0, 50) }}{{ item.description.length > 50 ? '...' : '' }}
              </div>
            </div>
          </template>

          <!-- Project -->
          <template #item.project="{ item }">
            <div class="text-base text-high-emphasis">
              {{ item.project?.name || '-' }}
            </div>
          </template>

          <!-- Priority -->
          <template #item.priority="{ item }">
            <VChip
              v-if="item.priority"
              :color="resolvePriorityColor(item.priority)"
              size="small"
            >
              {{ item.priority }}
            </VChip>
            <span v-else>-</span>
          </template>

          <!-- Status -->
          <template #item.status="{ item }">
            <VChip
              :color="resolveStatusColor(item.status)"
              size="small"
            >
              {{ resolveStatusLabel(item.status) }}
            </VChip>
          </template>

          <!-- Due Date -->
          <template #item.due_date="{ item }">
            <div class="text-base text-high-emphasis">
              {{ item.due_date || '-' }}
            </div>
          </template>

          <!-- Actions -->
          <template #item.actions="{ item }">
            <IconBtn @click="viewTask(item)">
              <VIcon icon="tabler-eye" />
            </IconBtn>
          </template>

          <template #bottom>
            <TablePagination
              v-model:page="taskOptions.page"
              :items-per-page="taskOptions.itemsPerPage"
              :total-items="props.tasks.length"
            />
          </template>
        </VDataTable>
      </VCard>
    </VCol>

    <VCol cols="12">
      <!-- 👉 User Activity timeline -->
      <VCard>
        <VCardTitle>
          <h5 class="text-h5">
            السجل الزمني للنشاطات
          </h5>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VTimeline
            v-if="props.recentActivity && props.recentActivity.length > 0"
            side="end"
            align="start"
            line-inset="8"
            truncate-line="start"
            density="compact"
          >
            <VTimelineItem
              v-for="(activity, index) in props.recentActivity"
              :key="index"
              :dot-color="activity.color || 'primary'"
              size="x-small"
            >
              <!-- 👉 Header -->
              <div class="d-flex justify-space-between align-center gap-2 flex-wrap mb-2">
                <span class="app-timeline-title">
                  {{ activity.title }}
                </span>
                <span class="app-timeline-meta">{{ formatDate(activity.date) }}</span>
              </div>

              <!-- 👉 Content -->
              <div class="app-timeline-text mt-1">
                {{ activity.description }}
              </div>
            </VTimelineItem>
          </VTimeline>
          <div
            v-else
            class="text-center py-8"
          >
            <VIcon
              icon="tabler-activity"
              size="48"
              class="text-medium-emphasis mb-4"
            />
            <p class="text-body-1 text-medium-emphasis">
              لا توجد نشاطات حديثة
            </p>
          </div>
        </VCardText>
      </VCard>
    </VCol>

    <VCol cols="12">
      <UserInvoiceTable />
    </VCol>
  </VRow>
</template>
