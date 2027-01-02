<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { formatDate } from '@/utils/date'
import PmFormDialog from '@/components/work/PmFormDialog.vue'
import PmNameCell from '@/components/work/PmNameCell.vue'
import PmRowActions from '@/components/work/PmRowActions.vue'
import PmStageMenu from '@/components/work/PmStageMenu.vue'
import { PROJECT_STATUS, STAGE_STATE, TASK_STATUS, isLate as isProjectLate, openRow } from '@/components/work/projectStatus'
import type { ProjectStage } from '@/components/work/projectStatus'
import { formatMoney } from '@/components/finance/overviewFormat'
import FormDialogShell from '@/components/FormDialogShell.vue'
import CancelProjectDialog from '@/components/work/CancelProjectDialog.vue'
import ProjectFormDialog from '@/components/work/ProjectFormDialog.vue'
import ProjectChatPanel from '@/components/work/ProjectChatPanel.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import ProjectContractTab from '@/components/work/ProjectContractTab.vue'
import type { ProjectContract } from '@/components/work/ProjectContractTab.vue'
import ProjectBoqTab from '@/components/work/ProjectBoqTab.vue'
import type { ProjectBoqData } from '@/components/work/ProjectBoqTab.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import ProjectDesignTab from '@/components/work/ProjectDesignTab.vue'
import type { DesignStage } from '@/components/work/ProjectDesignTab.vue'
import ProjectCostsTab from '@/components/work/ProjectCostsTab.vue'
import type { ProjectCosts } from '@/components/work/ProjectCostsTab.vue'
import ProjectSubcontractorsTab from '@/components/work/ProjectSubcontractorsTab.vue'
import type { ProjectSubcontractors } from '@/components/work/ProjectSubcontractorsTab.vue'

const props = defineProps<{
  project: {
    id: number
    code: string
    name: string
    cancel_warning?: string | null
    description: string | null
    government_entity?: string | null
    city?: string | null
    work_type?: string | null
    unit_type?: string | null
    unit_area?: string | null
    site_address?: string | null
    client: {
      id: number
      name: string
      company: string | null
      branch?: { id: number; name: string } | null
    } | null
    status: string
    status_label: string
    progress: number
    start_date: string
    end_date: string | null
    renewal_reminder_date?: string | null
    renewal_note?: string | null
    renewal_reminded_at?: string | null
    /** أسماء الحقول من إعدادات الفورم */
    labels: Record<string, string>
    custom_values: Array<{ key: string; label: string; value: string }>
    budget: any
    currency: string
    project_manager: { id: number; name: string } | null
    team_members: Array<{ id: number; name: string; role: string | null }>
    attachments?: Array<{
      id: number
      original_filename: string
      file_size: number
      formatted_file_size?: string
      mime_type: string
      view_url: string
      download_url: string
    }>
    created_at: string
    updated_at: string
  }
  taskStats: {
    total: number
    completed: number
    in_progress: number
    review: number
    todo: number
  }
  attachmentsAnalysis?: Array<{
    task_id: number
    task_name: string
    attachment_id: number
    original_filename: string
    view_count: number
    is_completed: boolean
    view_url: string
    download_url: string
  }>
  tasks?: Array<{ id: number; name: string; status: string; assignee: string | null; due_date: string | null; overdue: boolean }> | null
  /** وجودها = يملك إضافة مهام */
  taskAssignees?: Array<{ id: number; name: string }> | null
  can?: { edit?: boolean; upload?: boolean; task_edit?: boolean; task_delete?: boolean }
  stages: ProjectStage[]
  contract?: ProjectContract | null
  projectBoq?: ProjectBoqData
  materials?: Array<{ id: number; item: string | null; unit: string | null; kind: string; quantity: number; date: string | null; unit_cost?: number | null; cost?: number | null }>
  materialsCost?: { total: number; unpriced: number }
  costs?: ProjectCosts
  subcontractors?: ProjectSubcontractors
  incoming?: Array<{ id: number; item: string | null; unit: string | null; kind: string; quantity: number; date: string | null }>
  project_form?: any
  warehouses?: Array<{ id: number; name: string; code: string | null; location: string | null }>
  damages?: Array<{ id: number; item: string; warehouse: string | null; quantity: number; date: string | null }>
  supplyOrders?: Array<{ id: number; number: string; status: string; date: string | null }>
  shortages?: Array<{ id: number; name: string; unit: string; quantity: number; missing: number; order_number: string | null }>
  design: DesignStage[]
  designUsers: Array<{ id: number; name: string }>
}>()

const page = usePage()
const currentUserId = computed(() => Number((page.props as { auth?: { user?: { id?: number } } }).auth?.user?.id ?? 0))

const canEdit = computed(() => props.can?.edit ?? false)
const canUpload = computed(() => props.can?.upload ?? false)
const projectAttachments = computed(() => props.project.attachments ?? [])
const clientLabel = computed(() => props.project.client?.name || props.project.client?.company || '—')

function openEdit() {
  router.reload({ data: { edit: 1 }, only: ['project_form'] })
}

const savingStatus = ref(false)

const isCancelDialogVisible = ref(false)

function patchStatus(data: { status: string; cancel_reason?: string }) {
  router.patch(`/projects/${props.project.id}/status`, data, { preserveScroll: true, preserveState: true, onStart: () => { savingStatus.value = true }, onSuccess: () => { isCancelDialogVisible.value = false }, onFinish: () => { savingStatus.value = false } })
}

function setStatus(status: string) {
  if (status === props.project.status)
    return
  if (status === 'cancelled')
    isCancelDialogVisible.value = true
  else
    patchStatus({ status })
}

const listUrl = sessionStorage.getItem('projects:list') || '/projects'

const isTaskDialogVisible = ref(false)
const taskFields = computed(() => [
  { key: 'name', label: 'اسم المهمة', required: true, full: true },
  { key: 'assigned_to', label: 'المسؤول', type: 'select' as const, items: props.taskAssignees ?? [], hint: 'من مدير المشروع وفريقه' },
  { key: 'due_date', label: 'تاريخ التسليم', type: 'date' as const },
  { key: 'priority', label: 'الأولوية', type: 'select' as const, required: true, items: [{ id: 'low', name: 'منخفضة' }, { id: 'medium', name: 'متوسطة' }, { id: 'high', name: 'عالية' }, { id: 'urgent', name: 'عاجلة' }] },
])

const isUploadDialogVisible = ref(false)
const attachmentUploadForm = useForm({
  file: null as File | null,
})

function submitAttachment() {
  let file = attachmentUploadForm.file
  if (Array.isArray(file))
    file = file[0]
  if (!file)
    return
  attachmentUploadForm.file = file
  attachmentUploadForm.post(`/projects/${props.project.id}/attachments`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isUploadDialogVisible.value = false
      attachmentUploadForm.reset()
    },
  })
}

const SUPPLY_STATUS: Record<string, string> = { requested: 'مطلوب', ordered: 'تم الطلب', received: 'تم الاستلام', cancelled: 'ملغي' }

const requestedTab = new URLSearchParams(window.location.search).get('tab') ?? ''
const availableTabs = ['overview', 'design', 'work', ...(props.contract ? ['contract'] : []), ...(props.projectBoq ? ['boq'] : []), ...(props.costs ? ['costs'] : []), ...(props.subcontractors ? ['subcontractors'] : []), ...(props.materials ? ['materials'] : []), ...(props.warehouses || props.supplyOrders || props.shortages ? ['inventory'] : [])]
const tab = ref(availableTabs.includes(requestedTab) ? requestedTab : 'overview')

watch(tab, value => {
  const url = new URL(window.location.href)
  url.searchParams.set('tab', value)
  window.history.replaceState(window.history.state, '', url)
})

const isLate = computed(() => isProjectLate(props.project))

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    planning: 'info',
    in_progress: 'primary',
    on_hold: 'warning',
    completed: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'secondary'
}

const statCards = computed(() => [
  { key: 'total', label: 'كل المهام', value: props.taskStats.total, icon: 'tabler-checklist', color: 'secondary' },
  { key: 'completed', label: 'مكتملة', value: props.taskStats.completed, icon: 'tabler-circle-check', color: 'success' },
  { key: 'in_progress', label: 'قيد التنفيذ', value: props.taskStats.in_progress, icon: 'tabler-progress', color: 'on-surface' },
  { key: 'review', label: 'مراجعة', value: props.taskStats.review, icon: 'tabler-eye-check', color: 'info' },
  { key: 'todo', label: 'قيد الانتظار', value: props.taskStats.todo, icon: 'tabler-clock', color: 'warning' },
])

interface Fact {
  label: string
  icon: string
  value?: string | null
  href?: string
  external?: boolean
  isBranch?: boolean
  late?: boolean
  note?: string | null
  chip?: string
}

const costSummary = computed(() => {
  const c = props.costs
  if (!c)
    return []
  const money = (v: number | null | undefined) => v == null ? 'لم تُحدد' : formatMoney(v, c.currency)

  return [
    { label: 'مركز التكلفة', value: c.center?.code ?? 'لا يوجد' },
    ...('boq' in c ? [{ label: 'المقايسة المسعّرة', value: c.boq == null ? 'لم تُجمّد' : money(c.boq) }] : []),
    ...('estimate' in c ? [{ label: 'التكلفة التقديرية', value: money(c.estimate) }] : []),
    { label: 'المصروف الفعلي', value: money(c.actual) },
    ...('estimate' in c
      ? [
          { label: 'المتبقي', value: money(c.remaining), over: (c.remaining ?? 0) < 0 },
          { label: 'نسبة الصرف', value: c.spend_pct == null ? 'لم تُحدد' : `${c.spend_pct}%` },
        ]
      : []),
  ] as Array<{ label: string; value: string; over?: boolean }>
})

const facts = computed<Fact[]>(() => {
  const p = props.project
  return [
    { label: p.labels.client_id, icon: 'tabler-user', value: clientLabel.value, href: p.client ? `/leads/${p.client.id}` : undefined },
    { label: p.labels.project_manager_id, icon: 'tabler-user-star', value: p.project_manager?.name },
    { label: 'الفرع', icon: 'tabler-git-branch', isBranch: true },
    ...[
      { label: p.labels.work_type, icon: 'tabler-tools', value: p.work_type },
      { label: p.labels.unit_type, icon: 'tabler-home', value: p.unit_type },
      { label: p.labels.unit_area, icon: 'tabler-ruler-measure', value: p.unit_area },
      { label: p.labels.city, icon: 'tabler-map-pin', value: p.city },
      { label: p.labels.site_address, icon: 'tabler-map-pin', value: p.site_address, external: /^https?:\/\//i.test(p.site_address ?? '') },
      { label: p.labels.government_entity, icon: 'tabler-building', value: p.government_entity },
    ].filter(f => f.value),
    { label: p.labels.start_date, icon: 'tabler-calendar-event', value: formatDate(p.start_date) },
    { label: p.labels.end_date, icon: 'tabler-calendar-due', value: p.end_date && formatDate(p.end_date), late: isLate.value },
    ...(p.renewal_reminder_date
      ? [{
          label: 'تذكير تجديد / مراجعة المشروع',
          icon: 'tabler-bell-ringing',
          value: formatDate(p.renewal_reminder_date),
          note: p.renewal_note,
          chip: p.renewal_reminded_at ? 'تم إرسال الإشعار' : undefined,
        }]
      : []),
    ...p.custom_values.map(v => ({ label: v.label, icon: 'tabler-forms', value: v.value })),
  ]
})
</script>

<template>
  <Head :title="`${project.name} - تفاصيل المشروع`" />

  <ProjectFormDialog v-if="project_form" :key="project_form.project.id" v-bind="project_form" />

  <div class="show-page-layout project-show-page" dir="rtl">
    <!-- مسار التنقل + زر الرجوع -->
    <div class="d-flex align-center flex-wrap gap-2 mb-4 project-breadcrumb">
      <VBtn
        variant="tonal"
        color="primary"
        size="small"
        class="back-to-list-btn"
        @click="router.visit(listUrl)"
      >
        <VIcon icon="tabler-arrow-right" start size="18" />
        رجوع للقائمة
      </VBtn>
      <div class="d-flex align-center gap-1 text-body-2 text-medium-emphasis min-width-0">
        <Link :href="listUrl" class="breadcrumb-link">
          المشاريع
        </Link>
        <VIcon icon="tabler-chevron-left" size="14" class="opacity-50" />
        <span class="font-weight-bold text-high-emphasis text-truncate">{{ project.code }}</span>
      </div>
    </div>

    <!-- Header -->
    <AppPageHeader :title="project.name" icon="tabler-briefcase">
      <template #eyebrow>
        <div class="text-body-2 text-white">
          {{ project.code }}
        </div>
      </template>
      <template #meta>
        <div class="d-flex align-center flex-wrap gap-2 mt-2 text-white">
          <VMenu v-if="canEdit">
            <template #activator="{ props: menu }">
              <VChip v-bind="menu" tag="button" type="button" color="white" size="small" variant="flat" class="font-weight-bold" append-icon="tabler-chevron-down" :disabled="savingStatus" :aria-label="`الحالة: ${project.status_label}، اضغط للتغيير`">
                {{ project.status_label }}
              </VChip>
            </template>
            <VList density="compact">
              <VListItem
                v-for="(s, key) in PROJECT_STATUS"
                :key="key"
                :title="s.title"
                :prepend-icon="s.icon"
                :active="project.status === key"
                @click="setStatus(key)"
              />
            </VList>
          </VMenu>
          <VChip v-else color="white" size="small" variant="flat" class="font-weight-bold">
            {{ project.status_label }}
          </VChip>
          <VChip v-if="isLate" color="error" size="small" variant="flat" class="font-weight-bold" prepend-icon="tabler-alert-triangle">
            متأخر
          </VChip>
          <BranchChip v-if="project.client?.branch" :branch="project.client.branch" />
          <Link v-if="project.client" :href="`/leads/${project.client.id}`" class="project-hero__link text-body-2">
            <VIcon icon="tabler-user" size="14" />
            {{ clientLabel }}
          </Link>
        </div>
      </template>
      <template v-if="canEdit" #actions>
        <VBtn variant="tonal" color="white" prepend-icon="tabler-edit" @click="openEdit">
          تعديل المشروع
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- ملخص التكلفة: يظهر بنفس شرط تبويب التكاليف (الباك لا يرسل costs لغيره) -->
    <VCard v-if="costs" class="mb-4" aria-label="ملخص تكلفة المشروع">
      <VCardText class="d-flex flex-wrap align-center gap-6">
        <div v-for="f in costSummary" :key="f.label">
          <div class="text-body-2 text-medium-emphasis">{{ f.label }}</div>
          <strong :class="{ 'text-error': f.over }">{{ f.value }}</strong>
        </div>
      </VCardText>
    </VCard>

    <ol class="project-steps mb-4" aria-label="مراحل المشروع">
      <li
        v-for="(stage, i) in stages"
        :key="stage.key"
        :class="{ 'is-done': stage.state === 'done', 'is-current': stage.state === 'current' }"
        :aria-current="stage.state === 'current' ? 'step' : undefined"
      >
        <PmStageMenu v-slot="{ menu }" :project-id="project.id" :stage="stage" :can="canEdit">
          <component :is="menu ? 'button' : 'div'" v-bind="menu" :type="menu ? 'button' : undefined" class="project-steps__item">
            <span class="project-steps__dot" aria-hidden="true">
              <VIcon v-if="stage.state === 'done'" icon="tabler-check" size="18" />
              <template v-else>{{ i + 1 }}</template>
            </span>
            {{ stage.title }}
            <VIcon v-if="menu" icon="tabler-chevron-down" size="14" />
            <span class="d-sr-only">({{ STAGE_STATE[stage.state].title }})</span>
          </component>
        </PmStageMenu>
      </li>
    </ol>

    <VTabs v-model="tab" color="on-surface" class="mb-4 flex-shrink-0" show-arrows height="48">
      <VTab value="overview">نظرة عامة</VTab>
      <VTab value="design">التصميم</VTab>
      <VTab value="work">المهام والمرفقات</VTab>
      <VTab v-if="contract" value="contract">العقد والمستندات</VTab>
      <VTab v-if="projectBoq" value="boq">المقايسة</VTab>
      <VTab v-if="costs" value="costs">التكاليف</VTab>
      <VTab v-if="subcontractors" value="subcontractors">مقاولي الباطن</VTab>
      <VTab v-if="materials" value="materials">الخامات المنصرفة</VTab>
      <VTab v-if="warehouses || supplyOrders || shortages" value="inventory">المخازن والتوريد</VTab>
    </VTabs>

    <VWindow v-model="tab" :touch="false" class="flex-shrink-0">
    <VWindowItem value="overview">
    <!-- Progress + Task Stats -->
    <VCard class="project-surface-card mb-4" variant="flat" elevation="0">
      <div class="cells">
        <div class="cell cell--progress">
          <div class="d-flex align-center justify-space-between mb-2">
            <span id="project-progress-label" class="text-body-2 text-medium-emphasis">نسبة الإنجاز</span>
            <span class="stat-value">{{ project.progress }}%</span>
          </div>
          <VProgressLinear
            :model-value="project.progress"
            :color="project.status === 'completed' ? 'success' : 'on-surface'"
            aria-labelledby="project-progress-label"
            height="8"
            rounded
          />
        </div>
        <dl class="cells cells--stats">
          <div v-for="stat in statCards" :key="stat.key" class="cell">
            <dt class="d-flex align-center gap-1 text-body-2 text-medium-emphasis">
              <VIcon :icon="stat.icon" :color="stat.color" size="18" />
              {{ stat.label }}
            </dt>
            <dd class="stat-value">{{ stat.value }}</dd>
          </div>
        </dl>
      </div>
    </VCard>

    <!-- Content -->
        <VCard class="project-surface-card mb-4" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-info-circle" />
            معلومات المشروع
          </VCardTitle>
          <VDivider />
          <dl class="cells cells--facts">
            <div v-for="f in facts" :key="f.label" class="cell d-flex gap-3">
              <VIcon :icon="f.icon" size="20" class="text-medium-emphasis mt-1" />
              <div class="cell__body">
                <dt class="text-body-2 text-medium-emphasis">{{ f.label }}</dt>
                <dd class="text-body-1 font-weight-medium" :class="{ 'text-error': f.late }">
                  <BranchChip v-if="f.isBranch" :branch="project.client?.branch" />
                  <a v-else-if="f.external" :href="f.value!" target="_blank" rel="noopener noreferrer" class="fact-link">فتح على الخريطة</a>
                  <Link v-else-if="f.href" :href="f.href" class="fact-link">{{ f.value }}</Link>
                  <template v-else>{{ f.value || '—' }}</template>
                  <span v-if="f.late" class="ms-1">(متأخر)</span>
                  <p v-if="f.note" class="text-body-2 text-medium-emphasis mb-0 mt-1">{{ f.note }}</p>
                  <VChip v-if="f.chip" size="x-small" variant="tonal" color="success" class="mt-1">{{ f.chip }}</VChip>
                </dd>
              </div>
            </div>
          </dl>
          <VDivider />
          <div class="pa-4">
            <div class="d-flex align-center justify-space-between gap-2 mb-1">
              <h3 class="text-body-1 font-weight-bold">{{ project.labels.description }}</h3>
              <VBtn
                v-if="canEdit && !project.description"
                variant="tonal"
                color="on-surface"
                size="small"
                prepend-icon="tabler-plus"
                @click="openEdit"
              >
                إضافة وصف
              </VBtn>
            </div>
            <p v-if="project.description" class="text-body-1 mb-0 ws-pre-line">{{ project.description }}</p>
            <p v-else class="text-body-2 text-medium-emphasis mb-0">لا يوجد وصف للمشروع.</p>
          </div>
        </VCard>

      <!-- Team Members -->
        <VCard v-if="project.team_members?.length" class="project-surface-card mb-4" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-users-group" />
            أعضاء الفريق
            <VChip size="x-small" variant="tonal" color="on-surface" class="font-weight-bold">
              {{ project.team_members.length }}
            </VChip>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <div class="d-flex flex-wrap gap-3">
              <VChip
                v-for="member in project.team_members"
                :key="member.id"
                variant="tonal"
                color="on-surface"
                size="large"
                class="font-weight-medium"
              >
                <VIcon icon="tabler-user" start size="18" />
                {{ member.name }}
                <span v-if="member.role" class="ms-1 text-caption">({{ member.role }})</span>
              </VChip>
            </div>
          </VCardText>
        </VCard>

    <!-- Project chat (same membership rules as project access) — مرساة للوصول من الملف الشخصي › الفريق -->
    <div
      v-if="currentUserId > 0"
      id="project-chat"
      class="project-chat-row"
    >
        <ProjectChatPanel
          :key="`project-chat-${project.id}`"
          :project-id="project.id"
          :current-user-id="currentUserId"
        />
    </div>
    </VWindowItem>

    <VWindowItem value="design">
      <ProjectDesignTab :project-id="project.id" :stages="design" :users="designUsers" :can-edit="canEdit" />
    </VWindowItem>

    <VWindowItem value="work">
    <VRow>
      <VCol v-if="tasks" cols="12">
        <VCard class="project-surface-card" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-3 pa-4">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-checklist" color="primary" />
              مهام المشروع
              <VChip v-if="tasks.length" size="x-small" variant="tonal" color="primary" class="font-weight-bold">
                {{ tasks.length }}
              </VChip>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <VBtn v-if="tasks.length" variant="tonal" size="small" prepend-icon="tabler-external-link" @click="router.visit(`/work/tasks?project_id=${project.id}`)">
                صفحة المهام
              </VBtn>
              <VBtn v-if="taskAssignees" size="small" prepend-icon="tabler-plus" @click="isTaskDialogVisible = true">
                مهمة جديدة
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VTable v-if="tasks.length" v-mobile-cards hover>
            <thead>
              <tr><th>المهمة</th><th>الحالة</th><th>المسؤول</th><th>التسليم</th><th>الإجراءات</th></tr>
            </thead>
            <tbody>
              <tr v-for="t in tasks" :key="t.id" class="cursor-pointer" @click="openRow($event, `/work/tasks/${t.id}`)">
                <td><PmNameCell :name="t.name" icon="tabler-checklist" :href="`/work/tasks/${t.id}`" /></td>
                <td>
                  <VChip size="small" variant="tonal" :color="TASK_STATUS[t.status]?.color" :prepend-icon="TASK_STATUS[t.status]?.icon">
                    {{ TASK_STATUS[t.status]?.title ?? t.status }}
                  </VChip>
                </td>
                <td>{{ t.assignee || 'غير مسند' }}</td>
                <td class="text-no-wrap" :class="{ 'text-error': t.overdue }">
                  {{ t.due_date ? formatDate(t.due_date) : '—' }}{{ t.overdue ? ' · متأخرة' : '' }}
                </td>
                <td class="text-no-wrap">
                  <PmRowActions
                    :name="t.name"
                    :view="`/work/tasks/${t.id}`"
                    :edit="can?.task_edit ? `/work/tasks/${t.id}/edit` : undefined"
                    :remove="can?.task_delete ? { url: `/work/tasks/${t.id}`, message: `حذف المهمة «${t.name}»؟` } : null"
                  />
                </td>
              </tr>
            </tbody>
          </VTable>
          <DsEmptyState v-else compact class="py-4" title="لا توجد مهام بعد" description="أضف أول مهمة، ونسبة إنجاز المشروع تُحسب من مهامه تلقائياً." icon="tabler-checklist">
            <VBtn v-if="taskAssignees" prepend-icon="tabler-plus" @click="isTaskDialogVisible = true">
              مهمة جديدة
            </VBtn>
          </DsEmptyState>
        </VCard>
      </VCol>

      <PmFormDialog
        v-if="isTaskDialogVisible"
        title="مهمة جديدة"
        url="/work/tasks"
        :fields="taskFields"
        :initial="{ name: '', project_id: project.id, assigned_to: null, status: 'todo', priority: 'medium', due_date: null }"
        @close="isTaskDialogVisible = false"
      />

      <!-- مرفقات الملف -->
      <VCol cols="12">
        <VCard class="project-surface-card mb-4 mb-md-6" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-3 pa-4">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-paperclip" color="primary" />
              مرفقات المشروع
              <VChip v-if="projectAttachments.length" size="x-small" variant="tonal" color="primary" class="font-weight-bold">
                {{ projectAttachments.length }}
              </VChip>
            </div>
            <VBtn
              v-if="canUpload"
              color="primary"
              variant="tonal"
              size="small"
              prepend-icon="tabler-upload"
              @click="isUploadDialogVisible = true"
            >
              رفع مرفق
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-3 pa-sm-4">
            <VList v-if="projectAttachments.length > 0" class="bg-transparent" density="comfortable">
              <VListItem
                v-for="att in projectAttachments"
                :key="att.id"
                class="attachment-list-item rounded-lg mb-2"
                rounded="lg"
              >
                <template #prepend>
                  <VAvatar size="44" color="primary" variant="tonal" rounded class="me-3">
                    <VIcon :icon="att.mime_type?.startsWith('image/') ? 'tabler-photo' : 'tabler-file-text'" size="24" />
                  </VAvatar>
                </template>
                <VListItemTitle class="font-weight-medium attachment-filename">
                  {{ att.original_filename }}
                </VListItemTitle>
                <VListItemSubtitle class="text-caption">
                  {{ att.formatted_file_size || `${att.file_size} B` }}
                </VListItemSubtitle>
                <template #append>
                  <PmRowActions :name="att.original_filename" :remove="canEdit ? { url: `/projects/${project.id}/attachments/${att.id}`, message: `حذف «${att.original_filename}»؟` } : null">
                    <VBtn icon variant="text" color="secondary" size="small" :href="att.view_url" target="_blank" rel="noopener" aria-label="عرض الملف" title="عرض"><VIcon icon="tabler-eye" size="20" /></VBtn>
                    <VBtn icon variant="text" color="secondary" size="small" :href="att.download_url" aria-label="تنزيل الملف" title="تنزيل"><VIcon icon="tabler-download" size="20" /></VBtn>
                  </PmRowActions>
                </template>
              </VListItem>
            </VList>
            <DsEmptyState
              v-else
              compact
              class="py-4"
              title="لا مرفقات للمشروع"
              description="PDF أو صور أو Word أو Excel حتى 10 ميجا."
              icon="tabler-paperclip"
            >
              <div class="d-flex flex-wrap justify-center gap-2">
                <VBtn
                  v-if="canUpload"
                  color="primary"
                  variant="tonal"
                  size="small"
                  prepend-icon="tabler-upload"
                  @click="isUploadDialogVisible = true"
                >
                  رفع مرفق
                </VBtn>
              </div>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Upload dialog -->
      <FormDialogShell
        v-if="isUploadDialogVisible"
        title="رفع مرفق"
        subtitle="PDF أو صور أو Word أو Excel"
        submit-label="رفع"
        :max-width="500"
        :loading="attachmentUploadForm.processing"
        :disabled="!attachmentUploadForm.file"
        @close="isUploadDialogVisible = false"
        @submit="submitAttachment"
      >
        <AppFileInput
          v-model="attachmentUploadForm.file"
          label="اختر ملف *"
          accept=".pdf,.doc,.docx,.xls,.xlsx,image/jpeg,image/png,image/gif,image/webp"
          prepend-inner-icon="tabler-file-upload"
          :error-messages="attachmentUploadForm.errors.file"
          clearable
          show-size
        />
      </FormDialogShell>

      <!-- تحليل المرفقات -->
      <VCol cols="12">
        <VCard class="project-surface-card glass-card data-table-card" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-file-analytics" color="primary" />
            تحليل المرفقات
          </VCardTitle>
          <VCardSubtitle class="px-4 pb-2 text-body-2">
            نسبة التقدم: {{ project.progress }}%
          </VCardSubtitle>
          <VDivider />
          <VCardText class="pa-4 pb-2">
            <div v-if="attachmentsAnalysis?.length" class="analysis-scroll-wrap">
              <VTable class="attachments-analysis-table" hover>
                <thead>
                  <tr>
                    <th class="text-center">
                      المهمة
                    </th>
                    <th class="text-center">
                      الملف
                    </th>
                    <th class="text-center">
                      عدد المشاهدات
                    </th>
                    <th class="text-center">
                      خلص؟
                    </th>
                    <th class="text-center">
                      عرض / تحميل
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in attachmentsAnalysis"
                    :key="`${row.task_id}-${row.attachment_id}`"
                  >
                    <td>
                      <Link
                        :href="`/work/tasks/${row.task_id}`"
                        class="text-primary text-decoration-none"
                      >
                        {{ row.task_name }}
                      </Link>
                    </td>
                    <td class="attachment-filename">
                      {{ row.original_filename }}
                    </td>
                    <td class="text-center">
                      {{ row.view_count }} مشاهدة
                    </td>
                    <td class="text-center">
                      <VChip
                        :color="row.is_completed ? 'success' : 'default'"
                        size="small"
                        variant="tonal"
                      >
                        {{ row.is_completed ? 'نعم' : 'لا' }}
                      </VChip>
                    </td>
                    <td class="text-center">
                      <div class="row-actions">
                        <VBtn
                          icon
                          size="small"
                          variant="text"
                          color="secondary"
                          aria-label="عرض الملف"
                          title="عرض"
                          :href="row.view_url"
                          target="_blank"
                          rel="noopener"
                        >
                          <VIcon icon="tabler-eye" size="20" />
                        </VBtn>
                        <VBtn
                          icon
                          size="small"
                          variant="text"
                          color="secondary"
                          aria-label="تنزيل الملف"
                          title="تنزيل"
                          :href="row.download_url"
                        >
                          <VIcon icon="tabler-download" size="20" />
                        </VBtn>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>
            <DsEmptyState
              v-else
              compact
              class="py-4 px-4"
              title="لا مرفقات في مهام المشروع"
              description="لم تُرفع مرفقات على مهام هذا المشروع بعد — أضفها من صفحة كل مهمة."
              icon="tabler-file-analytics"
            >
              <VBtn
                variant="tonal"
                color="primary"
                prepend-icon="tabler-checklist"
                @click="router.visit(`/work/tasks?project_id=${project.id}`)"
              >
                عرض المهام
              </VBtn>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>

    </VRow>
    </VWindowItem>

    <VWindowItem v-if="contract" value="contract">
      <ProjectContractTab :contract="contract" :actual="costs?.actual" />
    </VWindowItem>

    <VWindowItem v-if="projectBoq" value="boq">
      <ProjectBoqTab :project-id="project.id" :boq="projectBoq" />
    </VWindowItem>

    <VWindowItem v-if="costs" value="costs">
      <ProjectCostsTab :costs="costs" />
    </VWindowItem>

    <VWindowItem v-if="subcontractors" value="subcontractors">
      <ProjectSubcontractorsTab :project-id="project.id" :data="subcontractors" />
    </VWindowItem>

    <VWindowItem v-if="materials" value="materials">
      <VCard>
        <DsEmptyState v-if="!materials.length" title="لا توجد خامات منصرفة على هذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr>
              <th>الصنف</th>
              <th>الوحدة</th>
              <th>النوع</th>
              <th>الكمية</th>
              <th>التاريخ</th>
              <th v-if="materialsCost">سعر الوحدة</th>
              <th v-if="materialsCost">التكلفة</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in materials" :key="m.id">
              <td>{{ m.item ?? '—' }}</td>
              <td>{{ m.unit ?? '—' }}</td>
              <td>{{ m.kind }}</td>
              <td>{{ m.quantity }}</td>
              <td>{{ m.date ? formatDate(m.date) : '—' }}</td>
              <td v-if="materialsCost">{{ m.unit_cost == null ? 'بدون سعر' : formatMoney(m.unit_cost) }}</td>
              <td v-if="materialsCost">{{ m.cost == null ? 'بدون سعر' : formatMoney(m.cost) }}</td>
            </tr>
          </tbody>
        </VTable>
        <VCardText v-if="materialsCost && materials.length">
          <strong>صافي تكلفة الخامات: {{ formatMoney(materialsCost.total) }}</strong>
          <span v-if="materialsCost.unpriced" class="text-warning"> — {{ materialsCost.unpriced }} سطر بدون سعر غير محسوب</span>
        </VCardText>
      </VCard>

      <VCard class="mt-4">
        <VCardTitle>وارد مخازن المشروع</VCardTitle>
        <VCardSubtitle>لا يدخل في التكلفة؛ التكلفة من المنصرف فقط</VCardSubtitle>
        <DsEmptyState v-if="!incoming?.length" title="لا يوجد وارد على مخازن مربوطة بهذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr><th>الصنف</th><th>الوحدة</th><th>النوع</th><th>الكمية</th><th>التاريخ</th></tr>
          </thead>
          <tbody>
            <tr v-for="m in incoming" :key="m.id">
              <td>{{ m.item ?? '—' }}</td>
              <td>{{ m.unit ?? '—' }}</td>
              <td>{{ m.kind }}</td>
              <td>{{ m.quantity }}</td>
              <td>{{ m.date ? formatDate(m.date) : '—' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>
    </VWindowItem>

    <VWindowItem v-if="warehouses || supplyOrders || shortages" value="inventory">
      <VCard v-if="warehouses" class="mb-4">
        <VCardTitle>المخازن المرتبطة</VCardTitle>
        <DsEmptyState v-if="!warehouses.length" title="لا توجد مخازن مربوطة بهذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr><th>المخزن</th><th>الكود</th><th>الموقع</th></tr>
          </thead>
          <tbody>
            <tr v-for="w in warehouses" :key="w.id">
              <td><Link :href="`/inventory/warehouses/${w.id}`">{{ w.name }}</Link></td>
              <td>{{ w.code ?? '—' }}</td>
              <td>{{ w.location ?? '—' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>

      <VCard v-if="supplyOrders" class="mb-4">
        <VCardTitle>طلبات التوريد</VCardTitle>
        <DsEmptyState v-if="!supplyOrders.length" title="لا توجد طلبات توريد لهذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr><th>رقم الطلب</th><th>الحالة</th><th>التاريخ</th></tr>
          </thead>
          <tbody>
            <tr v-for="o in supplyOrders" :key="o.id">
              <td><Link :href="`/inventory/supply?search=${encodeURIComponent(o.number)}`">{{ o.number }}</Link></td>
              <td>{{ SUPPLY_STATUS[o.status] ?? o.status }}</td>
              <td>{{ o.date ? formatDate(o.date) : '—' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>

      <VCard v-if="shortages" class="mb-4">
        <VCardTitle>النواقص</VCardTitle>
        <DsEmptyState v-if="!shortages.length" title="لا توجد نواقص على هذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr><th>الخامة</th><th>الوحدة</th><th>المطلوب</th><th>الناقص</th><th>أمر التوريد</th></tr>
          </thead>
          <tbody>
            <tr v-for="s in shortages" :key="s.id">
              <td><Link href="/inventory/shortages">{{ s.name }}</Link></td>
              <td>{{ s.unit }}</td>
              <td>{{ s.quantity }}</td>
              <td>{{ s.missing }}</td>
              <td>{{ s.order_number ?? '—' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>

      <VCard v-if="damages">
        <VCardTitle>سجلات التوالف</VCardTitle>
        <DsEmptyState v-if="!damages.length" title="لا توجد توالف مسجلة على هذا المشروع" />
        <VTable v-else v-mobile-cards hover>
          <thead>
            <tr><th>الصنف</th><th>المخزن</th><th>الكمية</th><th>التاريخ</th></tr>
          </thead>
          <tbody>
            <tr v-for="d in damages" :key="d.id">
              <td><Link href="/inventory/warehouses/damage">{{ d.item }}</Link></td>
              <td>{{ d.warehouse ?? '—' }}</td>
              <td>{{ d.quantity }}</td>
              <td>{{ d.date ? formatDate(d.date) : '—' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>
    </VWindowItem>
    </VWindow>

    <CancelProjectDialog
      v-if="isCancelDialogVisible"
      :warning="project.cancel_warning"
      :loading="savingStatus"
      @close="isCancelDialogVisible = false"
      @confirm="patchStatus({ status: 'cancelled', cancel_reason: $event })"
    />
  </div>
</template>

<style scoped>
.project-hero {
  border-radius: 16px;
  padding: 18px 20px;
  color: #fff;
  background: linear-gradient(135deg, #000, var(--brand-primary, #111));
}
.project-hero .project-title { color: #fff; }
.project-hero__muted { color: #fff !important; opacity: 0.75; }
.project-hero__link { color: inherit; }
.project-steps {
  flex-shrink: 0;
  display: flex;
  overflow-x: auto;
  overflow-y: hidden;
  padding: 0;
  list-style: none;
}
.project-steps li {
  position: relative;
  flex: 1;
  min-width: 88px;
  text-align: center;
  font-size: 13px;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
.project-steps li + li::after {
  content: "";
  position: absolute;
  top: 15px;
  inset-inline-start: -50%;
  width: 100%;
  height: 2px;
  background: rgba(var(--v-border-color), var(--v-border-opacity));
}
.project-steps__item { width: 100%; }
.project-steps__dot {
  position: relative;
  z-index: 1;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  margin: 0 auto 4px;
  border: 2px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 50%;
  background: rgb(var(--v-theme-surface));
}
.project-steps .is-done,
.project-steps .is-current { color: rgb(var(--v-theme-on-surface)); }
.project-steps .is-current { font-weight: 700; }
.project-steps .is-done .project-steps__dot {
  border-color: rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
.project-steps .is-current .project-steps__dot { border-color: rgb(var(--v-theme-primary)); }
.project-steps li.is-done::after,
.project-steps li.is-current::after { background: rgb(var(--v-theme-primary)); }

.project-show-page {
  max-width: min(1400px, var(--app-content-max-width, 100%));
  width: 100%;
  margin-inline: auto;
  box-sizing: border-box;
}

/* القاعدة العامة لصفحات العرض تعكس ‎.gap-2‎ في RTL فتقلب العناوين والأزرار */
.project-show-page[dir="rtl"] :deep(.d-flex.gap-2) { flex-direction: row; }

/* مسار التنقل وزر الرجوع */
.back-to-list-btn {
  font-weight: 700;
}

.breadcrumb-link {
  color: rgba(var(--v-theme-on-surface), 0.6);
  text-decoration: none;
  transition: color 0.2s ease;
}
.breadcrumb-link:hover {
  color: rgb(var(--v-theme-primary));
}

/* بطاقات سطح موحّدة (لايت/دارك) */
.project-surface-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow:
    0 1px 2px rgba(0, 0, 0, 0.04),
    0 8px 24px -12px rgba(0, 0, 0, 0.08);
  overflow: hidden;
}

.v-theme--dark .project-surface-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1);
  box-shadow: 0 8px 32px -12px rgba(0, 0, 0, 0.45);
}

.project-title {
  font-size: clamp(1.15rem, 3.4vw, 1.75rem);
  line-height: 1.3;
  color: rgb(var(--v-theme-on-surface));
  word-break: break-word;
}

/* خلايا مفصولة بخطوط: الإحصاءات وبيانات المشروع */
.cells {
  display: grid;
  overflow: hidden;
  gap: 1px;
}
.cells--stats { grid-template-columns: repeat(auto-fit, minmax(6.5rem, 1fr)); }
.cells--stats .cell { padding-inline: 12px; }
.cells--facts { grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); }
.cell {
  min-width: 0;
  padding: 14px 16px;
  outline: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.cell__body {
  min-width: 0;
  overflow-wrap: anywhere;
}
.cell dd { margin: 0; }
.fact-link {
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 4px;
}
.stat-value {
  font-size: 1.375rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1.4;
}
@media (min-width: 1280px) {
  .cells:has(> .cell--progress) { grid-template-columns: minmax(16rem, 1fr) 3fr; }
}

/* المرفقات */
.attachment-list-item {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  transition: border-color 0.2s ease, background 0.2s ease;
}
.attachment-list-item:hover {
  border-color: rgba(var(--v-theme-primary), 0.2);
  background: rgba(var(--v-theme-primary), 0.03);
}

.attachment-filename {
  word-break: break-word;
}

/* جدول تحليل المرفقات: تمرير أفقي على الموبايل */
.analysis-scroll-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.attachments-analysis-table {
  min-width: 560px;
}

.project-chat-row {
  scroll-margin-top: 5rem;
}
.project-chat-row :deep(.project-chat-panel) {
  max-height: min(92dvh, 900px);
}
@media (max-width: 600px) {
  .project-chat-row :deep(.project-chat-panel) {
    max-height: none;
  }
}
</style>
