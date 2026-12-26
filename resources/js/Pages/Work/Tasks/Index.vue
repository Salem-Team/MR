<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { useTaskCompletionConfirm } from '@/composables/useTaskCompletionConfirm'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { workTaskToggleCompletionUrl } from '@/utils/workTaskApi'
import {
  getBranchDisplayName,
  getClientDisplayName,
  getTaskPriorityColor,
  getTaskPriorityLabel,
  getTaskStatusColor,
  getTaskStatusLabel,
  isTaskCompletable,
} from '@/utils/taskDisplay'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import BranchChip from '@/components/BranchChip.vue'
import { usePermission } from '@/composables/usePermission'
import DsTableCard from '@/components/DsTableCard.vue'

const { hasPermission } = usePermission()

const props = defineProps<{
  tasks: any
  completableCount?: number
  stats: {
    total: number
    todo: number
    in_progress: number
    review: number
    completed: number
    overdue?: number
  }
  projects: Array<{ id: number; name: string; code: string; client_id?: number | null }>
  clients?: Array<{ id: number; name: string; company?: string | null; client_number?: number | null }>
  governmentEntityFilterOptions?: string[]
  cityFilterOptions?: string[]
  filters: {
    search?: string
    status?: string
    priority?: string
    project_id?: number
    client_id?: number
    government_entity?: string
    city?: string
    overdue?: string | number | boolean
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { showConfirmDelete } = useDialog()
const { confirmCompleteTask, confirmCompleteAllTasks } = useTaskCompletionConfirm()
/** توحيد breakpoint مع السايدبار والشريط السفلي (920px) */
const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'work.tasks.create', edit: 'work.tasks.edit', delete: 'work.tasks.delete' },
  () => props.can,
)

const headers = [
  { title: 'المهمة', key: 'name', minWidth: '200px' },
  { title: 'العميل', key: 'client', minWidth: '140px' },
  { title: 'الفرع', key: 'branch', minWidth: '120px' },
  { title: 'المشروع', key: 'project', minWidth: '130px' },
  { title: 'الأولوية', key: 'priority', width: '110px' },
  { title: 'الحالة', key: 'status', width: '130px' },
  { title: 'التقدم', key: 'progress', width: '150px' },
  { title: 'تاريخ الاستحقاق', key: 'due_date', width: '150px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'end', width: '170px' },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedPriority = ref(props.filters?.priority || '')
// رقم لا نص: القيمة القادمة من الرابط نص ولا تطابق عناصر القائمة فيظهر رقم المشروع بدل اسمه
const selectedProject = ref<number | ''>(Number(props.filters?.project_id) || '')
const selectedClient = ref<number | ''>(Number(props.filters?.client_id) || '')
const filterGovernmentEntity = ref(props.filters?.government_entity || '')
const filterCity = ref(props.filters?.city || '')
const overdueOnly = ref(['1', 'true', 1, true].includes(props.filters?.overdue as any))
const itemsPerPage = ref(props.tasks?.per_page || 15)
const page = ref(props.tasks?.current_page || 1)
const sortBy = ref(props.filters?.sort || '')
const sortDirection = ref(props.filters?.direction || '')
const isCompletingAll = ref(false)
const completingTaskId = ref<number | null>(null)
const overdueAlertDismissed = ref(false)

const completableTasksCount = computed(() => Math.max(0, Number(props.completableCount ?? 0)))

const overdueTasksCount = computed(() => Math.max(0, Number(props.stats?.overdue ?? 0)))

const showOverdueAlert = computed(() =>
  overdueTasksCount.value > 0 && !overdueOnly.value && !overdueAlertDismissed.value,
)

const overdueAlertBody = computed(() => {
  const n = overdueTasksCount.value
  if (n === 1)
    return 'مهمة متأخرة تجاوزت تاريخ الاستحقاق وتتطلب المتابعة.'
  if (n === 2)
    return 'مهمتان متأخرتان تجاوزتا تاريخ الاستحقاق وتتطلبان المتابعة.'
  return 'مهام متأخرة تجاوزت تاريخ الاستحقاق وتتطلب المتابعة.'
})

watch(() => props.tasks?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.tasks?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const tasksList = computed(() => {
  const p = props.tasks
  if (!p)
    return []
  if (Array.isArray(p))
    return p
  return Array.isArray(p.data) ? p.data : []
})

const totalTasks = computed(() => {
  return props.tasks?.total || 0
})

const tasksTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalTasks.value / per))
})

/** بناء موحّد لباراميترات الاستعلام (فلاتر + ترتيب) لكل الطلبات */
function buildQuery(extra: Record<string, unknown> = {}) {
  return {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    priority: selectedPriority.value || undefined,
    project_id: selectedProject.value || undefined,
    client_id: selectedClient.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    city: filterCity.value?.trim() || undefined,
    overdue: overdueOnly.value ? 1 : undefined,
    sort: sortBy.value || undefined,
    direction: sortDirection.value || undefined,
    ...extra,
  }
}

function goToTasksPage(newPage: number) {
  if (newPage < 1 || newPage === page.value)
    return
  page.value = newPage
  router.get('/work/tasks', buildQuery({ page: newPage, per_page: itemsPerPage.value }), {
    preserveState: true,
    preserveScroll: true,
  })
}

function updateOptions(options: any) {
  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  sortBy.value = options.sortBy?.[0]?.key || ''
  sortDirection.value = options.sortBy?.[0]?.order || ''

  router.get('/work/tasks', buildQuery({ page: options.page, per_page: options.itemsPerPage }), {
    preserveState: true,
    preserveScroll: true,
  })
}

const statusOptions = [
  { title: 'كل الحالات', value: '' },
  { title: 'قيد الانتظار', value: 'todo' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'قيد المراجعة', value: 'review' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

const priorityOptions = [
  { title: 'كل الأولويات', value: '' },
  { title: 'منخفضة', value: 'low' },
  { title: 'متوسطة', value: 'medium' },
  { title: 'عالية', value: 'high' },
  { title: 'عاجلة', value: 'urgent' },
]

/** عناصر فلتر العملاء — رقم العميل + الاسم (الشركة) بنفس ترتيب سجل العملاء */
const clientFilterItems = computed(() => [
  { title: 'كل العملاء', value: '' },
  ...(props.clients || []).map(c => ({
    title: `${c.client_number ? `#${c.client_number} — ` : ''}${getClientDisplayName(c) || c.name}`,
    value: c.id,
  })),
])

/** عناصر فلتر الملفات — تضيق تلقائياً على ملفات العميل المحدد */
const projectFilterItems = computed(() => {
  const list = selectedClient.value
    ? props.projects.filter(p => Number(p.client_id) === Number(selectedClient.value))
    : props.projects
  return [
    { title: 'كل المشاريع', value: '' },
    ...list.map(p => ({ title: p.code ? `${p.name} (${p.code})` : p.name, value: p.id })),
  ]
})

/** بزنس لوجيك مترابط: تغيير العميل يمسح الملف المحدد إن لم يعد تابعاً له */
watch(selectedClient, () => {
  if (!selectedProject.value)
    return
  const stillValid = selectedClient.value
    ? props.projects.some(p => p.id === Number(selectedProject.value) && Number(p.client_id) === Number(selectedClient.value))
    : true
  if (!stillValid)
    selectedProject.value = ''
})

function newTask() {
  router.visit('/work/tasks/create', {
    data: { project_id: selectedProject.value || undefined },
  })
}

function refresh() {
  router.get('/work/tasks', buildQuery({ page: 1, per_page: itemsPerPage.value }), {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

/** تبديل عرض المهام المتأخرة فقط (من بطاقة الإحصائيات) */
function toggleOverdueFilter() {
  overdueOnly.value = !overdueOnly.value
  refresh()
}

let searchTimeout: any = null
watch(search, (val) => {
  if (searchTimeout)
    clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    refresh()
  }, 500)
})

let geoFilterTimeout: ReturnType<typeof setTimeout> | null = null
function scheduleGeoFilterRefresh() {
  if (geoFilterTimeout)
    clearTimeout(geoFilterTimeout)
  geoFilterTimeout = setTimeout(() => refresh(), 400)
}

watch([selectedStatus, selectedPriority, selectedProject, selectedClient], () => {
  refresh()
})

watch([filterGovernmentEntity, filterCity], () => {
  scheduleGeoFilterRefresh()
})

watch(
  () => props.filters,
  (f) => {
    filterGovernmentEntity.value = (f?.government_entity as string) || ''
    filterCity.value = (f?.city as string) || ''
    overdueOnly.value = ['1', 'true', 1, true].includes(f?.overdue as any)
  },
  { deep: true },
)

async function deleteTask(taskId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه المهمة؟ لا يمكن التراجع عن هذا الإجراء.')) {
    router.delete(`/work/tasks/${taskId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload()
      },
    })
  }
}

async function completeTask(item: any) {
  if (!canEdit.value || !isTaskCompletable(item.status))
    return
  if (!(await confirmCompleteTask(item)))
    return

  completingTaskId.value = item.id
  router.post(workTaskToggleCompletionUrl(item.id), {}, {
    preserveScroll: true,
    onFinish: () => { completingTaskId.value = null },
    onSuccess: () => router.reload({ only: ['tasks', 'stats', 'completableCount'] }),
  })
}

async function completeAllTasks() {
  if (!canEdit.value)
    return
  if (!(await confirmCompleteAllTasks(completableTasksCount.value, hasTasksFilters.value)))
    return

  isCompletingAll.value = true
  router.post('/work/tasks/complete-all', buildQuery(), {
    preserveScroll: true,
    onFinish: () => {
      isCompletingAll.value = false
    },
    onSuccess: () => router.reload({ only: ['tasks', 'stats', 'completableCount'] }),
  })
}

function taskClientName(item: any): string | null {
  return getClientDisplayName(item.project?.client)
}

function taskBranchName(item: any): string | null {
  return getBranchDisplayName(item.project?.client?.branch)
}

function exportTasks(format: ListExportFormat) {
  goListExport('/work/tasks/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    priority: selectedPriority.value || undefined,
    project_id: selectedProject.value ? String(selectedProject.value) : undefined,
    client_id: selectedClient.value ? String(selectedClient.value) : undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    city: filterCity.value?.trim() || undefined,
    overdue: overdueOnly.value ? '1' : undefined,
    sort: sortBy.value || undefined,
    direction: sortDirection.value || undefined,
  })
}

const hasTasksFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedPriority.value
    || selectedProject.value
    || selectedClient.value
    || String(filterGovernmentEntity.value || '').trim()
    || String(filterCity.value || '').trim()
    || overdueOnly.value
  ),
)

function resetTasksFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedPriority.value = ''
  selectedProject.value = ''
  selectedClient.value = ''
  filterGovernmentEntity.value = ''
  filterCity.value = ''
  overdueOnly.value = false
  refresh()
}

/** شارة تأخير قابلة للقراءة: متأخرة منذ N يوم */
function overdueLabel(item: any): string {
  const d = Number(item?.overdue_days || 0)
  if (d <= 1)
    return 'متأخرة منذ يوم'
  if (d === 2)
    return 'متأخرة منذ يومين'
  return `متأخرة منذ ${d} أيام`
}

/** تمييز صفوف الجدول المتأخرة */
function taskRowProps({ item }: { item: any }) {
  return item?.is_overdue ? { class: 'task-row--overdue' } : {}
}

const emptyTasksDescription = computed(() =>
  hasTasksFilters.value
    ? 'لم نجد مهاماً تطابق البحث أو المرشحات. جرّب مسح الفلاتر.'
    : 'لا توجد مهام بعد. أنشئ مهمة جديدة لمتابعة العمل.',
)

const filterChips = computed(() => [
  String(search.value || '').trim() && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = '' } },
  selectedStatus.value && { label: `الحالة: ${statusOptions.find(i => i.value === selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = '' } },
  selectedPriority.value && { label: `الأولوية: ${priorityOptions.find(i => i.value === selectedPriority.value)?.title ?? selectedPriority.value}`, clear: () => { selectedPriority.value = '' } },
  selectedClient.value && { label: `العميل: ${clientFilterItems.value.find(i => i.value === selectedClient.value)?.title ?? selectedClient.value}`, clear: () => { selectedClient.value = '' } },
  selectedProject.value && { label: `المشروع: ${projectFilterItems.value.find(i => i.value === selectedProject.value)?.title ?? selectedProject.value}`, clear: () => { selectedProject.value = '' } },
  String(filterGovernmentEntity.value || '').trim() && { label: `الجهة: ${filterGovernmentEntity.value}`, clear: () => { filterGovernmentEntity.value = '' } },
  String(filterCity.value || '').trim() && { label: `المدينة: ${filterCity.value}`, clear: () => { filterCity.value = '' } },
  overdueOnly.value && { label: 'المتأخرة فقط', clear: toggleOverdueFilter },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="إدارة المهام والعمليات" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Section -->
    <VCard class="glass-card mb-8 premium-header-card">
      <VCardText class="pa-6 premium-header-card__content">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4 premium-header-row">
          <div class="d-flex align-center gap-4 premium-header-title-wrap">
            <div class="premium-icon-wrap primary-gradient shadow-primary">
              <VIcon icon="tabler-checklist" size="32" color="white" />
            </div>
            <div>
              <h1 class="text-h3 font-weight-bold mb-1 tracking-tight">
                إدارة المهام
              </h1>
            </div>
          </div>
          <div class="d-flex gap-3 flex-wrap tasks-header-actions">
            <VBtn
              v-if="canEdit"
              color="success"
              variant="elevated"
              prepend-icon="tabler-checks"
              class="premium-btn shadow-success"
              :loading="isCompletingAll"
              :disabled="completableTasksCount === 0"
              @click="completeAllTasks"
            >
              إكمال الكل
              <VChip
                v-if="completableTasksCount > 0"
                size="x-small"
                color="white"
                variant="flat"
                class="ms-2 tasks-complete-count-chip"
              >
                {{ completableTasksCount }}
              </VChip>
            </VBtn>
            <VBtn
              v-if="hasPermission('work.tasks.export')"
              variant="tonal"
              color="info"
              prepend-icon="tabler-download"
              class="premium-btn"
            >
              تصدير
              <VMenu activator="parent">
                <VList class="glass-list">
                  <VListItem prepend-icon="tabler-file-type-pdf" @click="exportTasks('pdf')">
                    تصدير PDF
                  </VListItem>
                  <VListItem prepend-icon="tabler-file-spreadsheet" @click="exportTasks('excel')">
                    تصدير Excel
                  </VListItem>
                  <VListItem prepend-icon="tabler-file-type-csv" @click="exportTasks('csv')">
                    تصدير CSV
                  </VListItem>
                  <VListItem prepend-icon="tabler-printer" @click="exportTasks('print')">
                    طباعة
                  </VListItem>
                </VList>
              </VMenu>
            </VBtn>
            <VBtn
              v-if="canCreate"
              color="primary"
              size="large"
              prepend-icon="tabler-plus"
              class="premium-btn shadow-primary"
              @click="newTask"
            >
              مهمة جديدة
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- Statistics Grid -->
    <VRow class="mb-8">
      <VCol
        v-for="(stat, index) in [
          { label: 'إجمالي المهام', value: stats.total, icon: 'tabler-list-check', color: 'primary', gradient: 'primary-gradient' },
          { label: 'متأخرة', value: stats.overdue ?? 0, icon: 'tabler-alarm-snooze', color: 'error', gradient: 'error-gradient', overdue: true },
          { label: 'قيد التنفيذ', value: stats.in_progress, icon: 'tabler-loader', color: 'info', gradient: 'info-gradient' },
          { label: 'قيد المراجعة', value: stats.review, icon: 'tabler-eye-check', color: 'warning', gradient: 'warning-gradient' },
          { label: 'مكتملة', value: stats.completed, icon: 'tabler-circle-check', color: 'success', gradient: 'success-gradient' },
        ]" :key="index" cols="12" sm="6" md="4"
      >
        <VCard
          class="glass-card stat-card h-100"
          :class="{
            'stat-card--clickable': stat.overdue,
            'stat-card--overdue-active': stat.overdue && overdueOnly,
          }"
          :role="stat.overdue ? 'button' : undefined"
          :aria-pressed="stat.overdue ? overdueOnly : undefined"
          @click="stat.overdue ? toggleOverdueFilter() : undefined"
        >
          <VCardText class="pa-6">
            <div class="d-flex align-center justify-space-between mb-4">
              <div class="stat-icon-wrapper shadow-sm" :class="[stat.gradient]">
                <VIcon :icon="stat.icon" size="24" color="white" />
              </div>
              <VChip
                v-if="stat.overdue && Number(stat.value) > 0"
                color="error"
                size="x-small"
                variant="tonal"
                class="font-weight-bold"
              >
                {{ overdueOnly ? 'إلغاء التصفية' : 'عرض المتأخرة' }}
              </VChip>
            </div>
            <div class="text-h6 text-medium-emphasis mb-1 opacity-70">
              {{ stat.label }}
            </div>
            <div class="text-h3 font-weight-bold tracking-tight" :class="{ 'text-error': stat.overdue && Number(stat.value) > 0 }">
              {{ stat.value }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- تنبيه المهام المتأخرة -->
    <VCard
      v-if="showOverdueAlert"
      class="overdue-alert-banner mb-6"
      variant="flat"
      role="alert"
      aria-live="polite"
    >
      <div class="overdue-alert-banner__inner">
        <div class="overdue-alert-banner__lead">
          <div class="overdue-alert-banner__icon" aria-hidden="true">
            <VIcon icon="tabler-alarm-snooze" size="22" />
          </div>
          <div class="overdue-alert-banner__copy">
            <p class="overdue-alert-banner__title mb-1">
              تنبيه: مهام متأخرة
            </p>
            <p class="overdue-alert-banner__message mb-0">
              يوجد
              <strong class="overdue-alert-banner__count">{{ overdueTasksCount }}</strong>
              {{ overdueAlertBody }}
            </p>
          </div>
        </div>

        <VBtn
          icon
          variant="text"
          color="error"
          size="small"
          class="overdue-alert-banner__close overdue-alert-banner__close--corner"
          aria-label="إخفاء التنبيه"
          @click="overdueAlertDismissed = true"
        >
          <VIcon icon="tabler-x" size="20" />
        </VBtn>

        <div class="overdue-alert-banner__actions">
          <VBtn
            color="error"
            variant="flat"
            prepend-icon="tabler-filter"
            class="overdue-alert-banner__btn"
            @click="toggleOverdueFilter"
          >
            عرض المتأخرة فقط
          </VBtn>
        </div>
      </div>
    </VCard>

    <!-- Filters & Main Table -->
    <DsTableCard
      title="قائمة المهام"
      class="glass-card table-wrapper-card mb-8"
      :chips="filterChips"
      @reset="resetTasksFilters"
      body-class="pa-0"
    >
      <template #search>
        <VTextField
          v-model="search"
          placeholder="بحث بالمهمة، العميل، المشروع، أو المسؤول..."
          prepend-inner-icon="tabler-search"
          variant="outlined"
          class="premium-input"
          hide-details
        />
      </template>
      <template #filters>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VSelect
            v-model="selectedStatus"
            :items="statusOptions"
            placeholder="تصفية حسب الحالة"
            variant="outlined"
            class="premium-input"
            hide-details
            prepend-inner-icon="tabler-filter"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VSelect
            v-model="selectedPriority"
            :items="priorityOptions"
            placeholder="تصفية حسب الأولوية"
            variant="outlined"
            class="premium-input"
            hide-details
            prepend-inner-icon="tabler-bolt"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VAutocomplete
            v-model="selectedClient"
            :items="clientFilterItems"
            placeholder="تصفية حسب العميل"
            variant="outlined"
            class="premium-input"
            hide-details
            clearable
            auto-select-first
            prepend-inner-icon="tabler-user-circle"
            no-data-text="لا يوجد عملاء مطابقون"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VAutocomplete
            v-model="selectedProject"
            :items="projectFilterItems"
            placeholder="تصفية حسب المشروع"
            variant="outlined"
            class="premium-input"
            hide-details
            clearable
            auto-select-first
            prepend-inner-icon="tabler-folder"
            no-data-text="لا توجد مشاريع مطابقة"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VCombobox
            v-model="filterGovernmentEntity"
            :items="governmentEntityFilterOptions || []"
            placeholder="تصفية حسب الجهة"
            variant="outlined"
            class="premium-input"
            hide-details
            clearable
            prepend-inner-icon="tabler-building"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VCombobox
            v-model="filterCity"
            :items="cityFilterOptions || []"
            placeholder="تصفية حسب المدينة"
            variant="outlined"
            class="premium-input"
            hide-details
            clearable
            prepend-inner-icon="tabler-map-pin"
          />
        </div>
      </template>
      <div class="pa-6 pt-8">
        <!-- موبايل/تابلت: بطاقات + ترقيم خادمي -->
        <div
          v-if="showMobileCards"
          class="tasks-mobile-wrap"
        >
          <div
            v-if="tasksList.length"
            class="tasks-mobile-stack"
            role="list"
            aria-label="قائمة المهام"
          >
            <VCard
              v-for="item in tasksList"
              :key="item.id"
              class="task-mobile-card mb-3"
              :class="{ 'task-mobile-card--overdue': item.is_overdue }"
              variant="outlined"
              elevation="0"
              role="listitem"
            >
              <VCardText class="pa-4">
                <div class="d-flex justify-space-between align-start gap-2 mb-2">
                  <Link
                    :href="`/work/tasks/${item.id}`"
                    class="text-h6 font-weight-bold text-primary text-decoration-none task-mobile-title flex-grow-1 min-width-0"
                  >
                    <span class="task-code-badge task-code-badge--mobile mb-1">{{ item.code }}</span>
                    {{ item.name }}
                  </Link>
                  <div class="d-flex flex-wrap gap-1 justify-end flex-shrink-0">
                    <VChip
                      v-if="item.is_overdue"
                      color="error"
                      size="small"
                      variant="flat"
                      class="status-chip-bold"
                      prepend-icon="tabler-alarm-snooze"
                    >
                      {{ overdueLabel(item) }}
                    </VChip>
                    <VChip
                      :color="getTaskPriorityColor(item.priority)"
                      size="small"
                      variant="elevated"
                      class="status-chip-bold"
                    >
                      {{ getTaskPriorityLabel(item.priority) }}
                    </VChip>
                    <VChip
                      :color="getTaskStatusColor(item.status)"
                      size="small"
                      variant="tonal"
                      class="status-chip-bold"
                    >
                      {{ getTaskStatusLabel(item.status) }}
                    </VChip>
                  </div>
                </div>
                <p v-if="item.created_at" class="text-caption text-medium-emphasis mt-1 mb-0">
                  تم الإنشاء: {{ formatDate(item.created_at) }}
                </p>
                <div class="task-mobile-meta mt-3">
                  <div v-if="taskClientName(item)" class="task-meta-row">
                    <VIcon icon="tabler-user-circle" size="18" class="task-meta-icon" />
                    <span class="text-truncate">{{ taskClientName(item) }}</span>
                  </div>
                  <div v-if="taskBranchName(item)" class="task-meta-row">
                    <VIcon icon="tabler-building-store" size="18" class="task-meta-icon" />
                    <BranchChip :branch="item.project?.client?.branch" sm />
                  </div>
                  <div v-if="item.project" class="task-meta-row">
                    <VIcon icon="tabler-folder-share" size="18" class="task-meta-icon" />
                    <span class="text-truncate">{{ item.project.name }}</span>
                  </div>
                  <span v-if="!item.project && !taskClientName(item)" class="text-caption opacity-50 d-block">غير مرتبط بمشروع</span>
                </div>
                <div class="d-flex align-center gap-3 mt-3 task-mobile-progress">
                  <VProgressLinear
                    :model-value="item.progress"
                    color="primary"
                    height="8"
                    rounded
                    class="premium-progress flex-grow-1"
                  />
                  <span class="text-body-2 font-weight-bold text-primary flex-shrink-0">{{ item.progress }}%</span>
                </div>
                <div class="mt-3">
                  <span
                    class="text-body-2 font-weight-medium d-block"
                    :class="{ 'text-error font-weight-bold': item.is_overdue }"
                  >
                    {{ item.due_date ? formatDate(item.due_date) : '—' }}
                  </span>
                  <span v-if="item.assigned_user" class="text-caption opacity-60">المسؤول: {{ item.assigned_user.name }}</span>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-4 pt-3 task-mobile-actions">
                  <VBtn
                    v-if="canEdit && isTaskCompletable(item.status)"
                    size="small"
                    variant="tonal"
                    color="success"
                    prepend-icon="tabler-check"
                    :loading="completingTaskId === item.id"
                    @click="completeTask(item)"
                  >
                    إكمال
                  </VBtn>
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/work/tasks/${item.id}`)"
                  >
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/work/tasks/${item.id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDelete"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    @click="deleteTask(item.id)"
                  >
                    حذف
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </div>
          <DsEmptyState
            v-else
            compact
            title="لا توجد مهام"
            :description="emptyTasksDescription"
            icon="tabler-checklist"
          >
            <VBtn
              v-if="hasTasksFilters"
              variant="tonal"
              color="secondary"
              @click="resetTasksFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="newTask"
            >
              مهمة جديدة
            </VBtn>
          </DsEmptyState>
          <div
            v-if="tasksList.length && tasksTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="tasksTotalPages"
              @update:model-value="goToTasksPage"
            />
          </div>
        </div>

        <div
          v-else
          class="premium-table-container shadow-xs"
        >
          <VDataTableServer
            v-model:items-per-page="itemsPerPage"
            v-model:page="page"
            :headers="headers"
            :items="tasksList"
            :items-length="totalTasks"
            item-value="id"
            class="premium-data-table"
            :row-props="taskRowProps"
            @update:options="updateOptions"
          >
            <!-- المهمة: الكود فوق الاسم (نفس نمط الملفات) -->
            <template #item.name="{ item }">
              <div class="task-name-cell py-2">
                <span class="task-code-badge mb-1">{{ item.code }}</span>
                <span
                  class="task-name-text font-weight-bold cursor-pointer hover-primary text-truncate d-block"
                  @click="router.visit(`/work/tasks/${item.id}`)"
                >
                  {{ item.name }}
                </span>
                <span v-if="item.created_at" class="text-caption opacity-60 d-block mt-1">تم الإنشاء: {{ formatDate(item.created_at) }}</span>
              </div>
            </template>

            <!-- Client -->
            <template #item.client="{ item }">
              <Link
                v-if="taskClientName(item) && item.project?.client?.id"
                :href="`/leads/${item.project.client.id}`"
                class="task-context-cell text-decoration-none"
              >
                <VIcon icon="tabler-user-circle" size="18" class="task-context-cell__icon" />
                <span class="text-body-2 font-weight-medium text-truncate hover-primary">{{ taskClientName(item) }}</span>
              </Link>
              <span v-else class="text-caption text-disabled">—</span>
            </template>

            <!-- Branch -->
            <template #item.branch="{ item }">
              <BranchChip :branch="item.project?.client?.branch" sm />
            </template>

            <!-- Project -->
            <template #item.project="{ item }">
              <div v-if="item.project" class="task-context-cell">
                <VIcon icon="tabler-folder-share" size="18" class="task-context-cell__icon" />
                <span class="text-body-2 font-weight-medium text-truncate">{{ item.project.name }}</span>
              </div>
              <span v-else class="text-caption text-disabled">غير مرتبط</span>
            </template>

            <!-- Priority -->
            <template #item.priority="{ item }">
              <VChip
                :color="getTaskPriorityColor(item.priority)"
                size="small"
                variant="elevated"
                class="status-chip-bold"
              >
                {{ getTaskPriorityLabel(item.priority) }}
              </VChip>
            </template>

            <!-- Status -->
            <template #item.status="{ item }">
              <VChip
                :color="getTaskStatusColor(item.status)"
                size="small"
                variant="tonal"
                class="status-chip-bold"
              >
                <div class="d-flex align-center gap-1">
                  <VIcon icon="tabler-circle-filled" size="8" />
                  {{ getTaskStatusLabel(item.status) }}
                </div>
              </VChip>
            </template>

            <!-- Progress -->
            <template #item.progress="{ item }">
              <div class="d-flex align-center gap-3 tasks-index-progress-cell">
                <VProgressLinear
                  :model-value="item.progress"
                  color="primary"
                  height="10"
                  rounded
                  class="premium-progress flex-grow-1"
                />
                <span class="text-h6 font-weight-bold text-primary">{{ item.progress }}%</span>
              </div>
            </template>

            <!-- Due Date -->
            <template #item.due_date="{ item }">
              <div class="d-flex flex-column align-center gap-1">
                <span :class="{ 'text-error font-weight-bold': item.is_overdue }" class="text-body-1 font-weight-medium">
                  {{ item.due_date ? formatDate(item.due_date) : '—' }}
                </span>
                <VChip
                  v-if="item.is_overdue"
                  color="error"
                  size="x-small"
                  variant="flat"
                  class="overdue-chip font-weight-bold"
                  prepend-icon="tabler-alarm-snooze"
                >
                  {{ overdueLabel(item) }}
                </VChip>
                <span v-if="item.assigned_user" class="text-caption opacity-50">بواسطة: {{ item.assigned_user.name }}</span>
              </div>
            </template>

            <!-- Actions -->
            <template #item.actions="{ item }">
              <div class="d-flex gap-1 justify-end">
                <VTooltip v-if="canEdit && isTaskCompletable(item.status)" text="إكمال المهمة" location="top">
                  <template #activator="{ props: tooltipProps }">
                    <VBtn
                      v-bind="tooltipProps"
                      icon
                      variant="tonal"
                      color="success"
                      size="small"
                      :loading="completingTaskId === item.id"
                      @click="completeTask(item)"
                    >
                      <VIcon icon="tabler-check" size="20" />
                    </VBtn>
                  </template>
                </VTooltip>

                <VTooltip text="عرض التفاصيل" location="top">
                  <template #activator="{ props: tooltipProps }">
                    <VBtn class="rounded-lg" v-bind="tooltipProps" icon variant="tonal" color="primary" size="small" @click="router.visit(`/work/tasks/${item.id}`)">
                      <VIcon icon="tabler-eye" size="20" />
                    </VBtn>
                  </template>
                </VTooltip>

                <VTooltip v-if="canEdit" text="تعديل المهمة" location="top">
                  <template #activator="{ props: tooltipProps }">
                    <VBtn class="rounded-lg" v-bind="tooltipProps" icon variant="tonal" color="info" size="small" @click="router.visit(`/work/tasks/${item.id}/edit`)">
                      <VIcon icon="tabler-edit" size="20" />
                    </VBtn>
                  </template>
                </VTooltip>

                <VTooltip v-if="canDelete" text="حذف" location="top">
                  <template #activator="{ props: tooltipProps }">
                    <VBtn class="rounded-lg" v-bind="tooltipProps" icon variant="tonal" color="error" size="small" @click="deleteTask(item.id)">
                      <VIcon icon="tabler-trash" size="20" />
                    </VBtn>
                  </template>
                </VTooltip>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد مهام"
                :description="emptyTasksDescription"
                icon="tabler-checklist"
              >
                <VBtn
                  v-if="hasTasksFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetTasksFilters"
                >
                  إعادة تعيين الفلاتر
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  size="large"
                  @click="newTask"
                >
                  مهمة جديدة
                </VBtn>
              </DsEmptyState>
            </template>

            <!-- Footer Pagination Customization -->
            <template #bottom>
              <VDivider class="opacity-10" />
              <div class="d-flex align-center justify-space-between pa-4 flex-wrap gap-4">
                <span class="text-caption opacity-60">
                  عرض من {{ (page - 1) * itemsPerPage + 1 }} إلى {{ Math.min(page * itemsPerPage, totalTasks) }} من أصل {{ totalTasks }} مهمة
                </span>
                <CrmPagination
                  v-model="page"
                  :length="Math.ceil(totalTasks / itemsPerPage)"
                />
              </div>
            </template>
          </VDataTableServer>
        </div>
      </div>
    </DsTableCard>
  </div>
</template>

<style lang="scss" scoped>
.tasks-index-progress-cell {
  min-width: min(120px, 100%);
}

.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
  width: 100%;
  min-width: 0;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  overflow-x: hidden;
  box-sizing: border-box;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);

  @media (max-width: 919px) {
    padding: 1.25rem 1rem;
  }
  @media (max-width: 599px) {
    padding: 1rem 0.75rem;
  }
  @media (max-width: 374px) {
    padding: 0.75rem 0.5rem;
  }
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.78) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.35)) !important;
  border-radius: 24px !important;
  box-shadow: 0 8px 32px rgba(var(--v-theme-on-surface), 0.06) !important;
  transition: all 0.3s ease;
}

.premium-header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.9) 0%, rgba(var(--v-theme-primary), 0.03) 100%) !important;

  .premium-header-card__content {
    @media (max-width: 599px) {
      padding: 1rem !important;
    }
  }
  .premium-header-row {
    @media (max-width: 599px) {
      flex-direction: column;
      align-items: stretch;
      gap: 1rem;
    }
  }
  .premium-header-title-wrap {
    min-width: 0;
    @media (max-width: 599px) {
      flex-wrap: wrap;
    }
  }
}

.premium-icon-wrap {
  width: 64px;
  height: 64px;
  border-radius: 18px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.primary-gradient { background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important; color: white !important; }
.info-gradient { background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important; color: white !important; }
.success-gradient { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; color: white !important; }
.warning-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; color: white !important; }
.error-gradient { background: linear-gradient(135deg, #ef4444 0%, #b91c1c 100%) !important; color: white !important; }

.stat-card {
  overflow: hidden;
  &:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.12) !important;
    background: rgba(var(--v-theme-surface), 0.9) !important;
  }
}

.stat-card--clickable {
  cursor: pointer;
  user-select: none;
}

.stat-card--overdue-active {
  border: 1.5px solid rgba(var(--v-theme-error), 0.6) !important;
  box-shadow: 0 8px 28px rgba(var(--v-theme-error), 0.18) !important;
}

.overdue-alert-banner {
  border-radius: 18px !important;
  overflow: hidden;
  background: rgba(var(--v-theme-error), 0.08) !important;
  border: 1px solid rgba(var(--v-theme-error), 0.28) !important;
  box-shadow: 0 4px 20px rgba(var(--v-theme-error), 0.1) !important;
}

.overdue-alert-banner__inner {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1.25rem;
  padding: 1.125rem 1.25rem;
}

.overdue-alert-banner__lead {
  display: flex;
  align-items: flex-start;
  gap: 1rem;
  flex: 1 1 auto;
  min-width: 0;
}

.overdue-alert-banner__icon {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  color: rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.14);
  border: 1px solid rgba(var(--v-theme-error), 0.22);
}

.overdue-alert-banner__copy {
  min-width: 0;
  flex: 1 1 auto;
}

.overdue-alert-banner__title {
  font-size: 0.9rem;
  font-weight: 800;
  line-height: 1.4;
  color: rgb(var(--v-theme-error));
  letter-spacing: 0.01em;
}

.overdue-alert-banner__message {
  font-size: 0.875rem;
  line-height: 1.65;
  color: rgba(var(--v-theme-on-surface), 0.82);
}

.overdue-alert-banner__count {
  display: inline-block;
  font-weight: 800;
  color: rgb(var(--v-theme-error));
  margin-inline: 0.2rem;
}

.overdue-alert-banner__actions {
  display: flex;
  align-items: center;
  flex-shrink: 0;
}

.overdue-alert-banner__close--corner {
  position: absolute;
  top: 0.65rem;
  inset-inline-end: 0.65rem;
  z-index: 1;
}

.overdue-alert-banner__btn {
  font-weight: 700;
  letter-spacing: 0.01em;
  border-radius: 12px !important;
  min-height: 40px;
  padding-inline: 1rem !important;
  box-shadow: 0 4px 14px rgba(var(--v-theme-error), 0.22) !important;
}

.overdue-alert-banner__close {
  opacity: 0.75;
  transition: opacity 0.2s ease, background 0.2s ease;

  &:hover {
    opacity: 1;
    background: rgba(var(--v-theme-error), 0.1) !important;
  }
}

@media (max-width: 767px) {
  .overdue-alert-banner__inner {
    flex-direction: column;
    align-items: stretch;
    gap: 1rem;
    padding: 1rem;
    padding-top: 2.75rem;
  }

  .overdue-alert-banner__lead {
    gap: 0.875rem;
    padding-inline-end: 1.75rem;
  }

  .overdue-alert-banner__actions {
    width: 100%;
    padding-top: 0.35rem;
    border-top: 1px solid rgba(var(--v-theme-error), 0.15);
  }

  .overdue-alert-banner__btn {
    width: 100%;
    min-height: 44px;
  }
}

@media (min-width: 768px) {
  .overdue-alert-banner__close--corner {
    position: static;
    flex-shrink: 0;
    order: 3;
  }

  .overdue-alert-banner__inner {
    flex-wrap: nowrap;
  }
}

@media (max-width: 399px) {
  .overdue-alert-banner__inner {
    padding: 0.875rem;
  }

  .overdue-alert-banner__icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
  }

  .overdue-alert-banner__title {
    font-size: 0.85rem;
  }

  .overdue-alert-banner__message {
    font-size: 0.8125rem;
  }
}

.overdue-chip {
  letter-spacing: 0;
  text-transform: none;
}

.stat-icon-wrapper {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.premium-input {
  :deep(.v-field) {
    border-radius: 16px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
    transition: all 0.2s ease;

    &:hover { background: rgba(var(--v-theme-surface), 0.8) !important; }
    &.v-field--focused { background: rgb(var(--v-theme-surface)) !important; }
  }
  :deep(.v-field__outline) { --v-field-border-opacity: 0.05 !important; }
}

.premium-table-container {
  border-radius: 20px;
  overflow: hidden;
  background: rgba(var(--v-theme-surface), 0.4);
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.premium-data-table {
  background: transparent !important;

  :deep(thead) {
    background: linear-gradient(90deg, rgba(var(--v-theme-primary), 0.05) 0%, transparent 100%);

    th {
      color: rgb(var(--v-theme-primary)) !important;
      font-weight: 800 !important;
      font-size: 0.85rem !important;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      height: 60px !important;
      border-bottom: 2px solid rgba(var(--v-theme-primary), 0.1) !important;
    }
  }

  :deep(tbody) {
    tr {
      transition: background 0.2s ease;
      &:hover { background: rgba(var(--v-theme-primary), 0.02) !important; }
      td { height: 72px !important; border-bottom: 1px solid rgba(var(--v-border-color), 0.05) !important; }
    }

    /* تمييز الصفوف المتأخرة: خلفية حمراء خفيفة + خط جانبي */
    tr.task-row--overdue {
      background: rgba(var(--v-theme-error), 0.05) !important;

      &:hover { background: rgba(var(--v-theme-error), 0.09) !important; }

      td:first-child {
        border-inline-start: 3px solid rgb(var(--v-theme-error));
      }
    }
  }
}

.status-chip-bold {
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  height: 28px;
}

.premium-progress {
  transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}

.hover-primary {
  transition: color 0.2s ease;
  &:hover { color: rgb(var(--v-theme-primary)); }
}

.premium-btn {
  font-weight: 700;
  letter-spacing: 0.5px;
  border-radius: 14px;
  height: 48px;
}

.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
.shadow-success { box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3) !important; }
.shadow-xs { box-shadow: 0 2px 10px rgba(0,0,0,0.03); }

.glass-list {
  background: rgba(var(--v-theme-surface), 0.9) !important;
  backdrop-filter: blur(10px);
  border-radius: 12px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
}

.tasks-mobile-wrap {
  max-width: 100%;
  overflow: hidden;
}
.task-mobile-card {
  border-radius: 12px !important;
  transition: box-shadow 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(var(--v-theme-on-surface), 0.08);
  }
}
.task-mobile-card--overdue {
  border-color: rgba(var(--v-theme-error), 0.45) !important;
  border-inline-start: 4px solid rgb(var(--v-theme-error)) !important;
  background: rgba(var(--v-theme-error), 0.03) !important;
}
/* كود المهمة: شارة موحّدة بنمط أكواد الملفات — أرقام لاتينية واتجاه LTR دائماً */
.task-code-badge {
  display: inline-flex;
  align-items: center;
  direction: ltr;
  padding: 0.15rem 0.5rem;
  border-radius: 6px;
  font-family: var(--ds-font-family);
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
}

.task-code-badge--mobile {
  display: inline-flex;
  margin-inline-end: 0.5rem;
  vertical-align: middle;
}

.task-name-cell {
  min-width: 0;
  max-width: 280px;
}

.task-name-text {
  font-size: 0.95rem;
  line-height: 1.35;
}

.task-mobile-title {
  display: block;
  line-height: 1.35;
  word-break: break-word;
}
.task-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.35));
}

/* نفس شكل AppPageHeader على الموبايل */
@media (max-width: 599px) {
  .premium-icon-wrap {
    display: none;
  }

  .premium-header-title-wrap h1 {
    font-size: 1.125rem !important;
    margin-bottom: 0 !important;
  }

  .tasks-header-actions {
    width: 100%;
    flex-direction: row !important; /* .premium-header-card .d-flex.flex-wrap العامة تفرض column */
    gap: 0.5rem !important;

    /* !important: قاعدة عامة تفرض زراً بعرض كامل */
    .premium-btn {
      flex: 1 1 auto !important;
      width: auto !important;
      padding-inline: 0.625rem;
      font-size: 0.8125rem;
    }
  }
}

.tasks-complete-count-chip {
  color: rgb(var(--v-theme-success)) !important;
  font-weight: 800;
}

.tasks-filters-head {
  padding-bottom: 0.25rem;
  border-bottom: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.2));
}

.task-context-cell {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
  max-width: 200px;
}

/* رابط العميل داخل الجدول: لون النص الافتراضي مع تمييز عند المرور */
a.task-context-cell {
  color: rgba(var(--v-theme-on-surface), 0.85);
  transition: color 0.2s ease;

  &:hover {
    color: rgb(var(--v-theme-primary));

    .task-context-cell__icon {
      color: rgb(var(--v-theme-primary));
    }
  }
}

.task-context-cell__icon {
  color: rgba(var(--v-theme-on-surface), 0.45);
  flex-shrink: 0;
}

.task-mobile-meta {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.task-meta-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  min-width: 0;
}

.task-meta-icon {
  color: rgba(var(--v-theme-on-surface), 0.5);
  flex-shrink: 0;
}

.task-mobile-card {
  background: rgba(var(--v-theme-surface), 0.55) !important;
}
</style>
