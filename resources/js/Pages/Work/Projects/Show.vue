<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { formatDate } from '@/utils/date'
import ProjectChatPanel from '@/components/work/ProjectChatPanel.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import ProjectContractTab from '@/components/work/ProjectContractTab.vue'
import type { ProjectContract } from '@/components/work/ProjectContractTab.vue'
import ProjectBoqTab from '@/components/work/ProjectBoqTab.vue'
import type { ProjectBoqData } from '@/components/work/ProjectBoqTab.vue'

const props = defineProps<{
  project: {
    id: number
    code: string
    name: string
    description: string | null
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
  can?: { edit?: boolean; upload?: boolean }
  isContractProject?: boolean
  contract?: ProjectContract | null
  projectBoq?: ProjectBoqData
}>()

const page = usePage()
const currentUserId = computed(() => Number((page.props as { auth?: { user?: { id?: number } } }).auth?.user?.id ?? 0))

const canEdit = computed(() => props.can?.edit ?? false)
const canUpload = computed(() => props.can?.upload ?? false)
const projectAttachments = computed(() => props.project.attachments ?? [])
const clientLabel = computed(() => props.project.client?.name || props.project.client?.company || '—')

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
  attachmentUploadForm.post(`/work/projects/${props.project.id}/attachments`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isUploadDialogVisible.value = false
      attachmentUploadForm.reset()
      router.reload()
    },
  })
}

const requestedTab = new URLSearchParams(window.location.search).get('tab') ?? ''
const availableTabs = ['overview', 'work', ...(props.contract ? ['contract'] : []), ...(props.projectBoq ? ['boq'] : [])]
const tab = ref(availableTabs.includes(requestedTab) ? requestedTab : 'overview')

watch(tab, value => {
  const url = new URL(window.location.href)
  url.searchParams.set('tab', value)
  window.history.replaceState(window.history.state, '', url)
})

const isLate = computed(() => {
  const end = props.project.end_date?.slice(0, 10)
  if (!end || ['completed', 'cancelled'].includes(props.project.status))
    return false
  return end < new Date().toLocaleDateString('en-CA')
})

// مشروع العقد: البيانات والمعاينة والتصميم سبقت توقيع العقد، فالمرحلة الحالية التنفيذ حتى الإكمال
const steps = computed(() => {
  const current = props.project.status === 'completed' ? 5 : 3
  return ['البيانات', 'المعاينة', 'التصميم', 'التنفيذ', 'التسليم']
    .map((title, i) => ({ title, done: i < current, current: i === current }))
})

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
  { key: 'total', label: 'إجمالي المهام', value: props.taskStats.total, icon: 'tabler-checklist', color: 'secondary' },
  { key: 'completed', label: 'مكتملة', value: props.taskStats.completed, icon: 'tabler-circle-check', color: 'success' },
  { key: 'in_progress', label: 'قيد التنفيذ', value: props.taskStats.in_progress, icon: 'tabler-progress', color: 'primary' },
  { key: 'review', label: 'مراجعة', value: props.taskStats.review, icon: 'tabler-eye-check', color: 'info' },
  { key: 'todo', label: 'قيد الانتظار', value: props.taskStats.todo, icon: 'tabler-clock', color: 'warning' },
])
</script>

<template>
  <Head :title="`${project.name} - تفاصيل المشروع`" />

  <div class="show-page-layout project-show-page" dir="rtl">
    <!-- مسار التنقل + زر الرجوع -->
    <div class="d-flex align-center flex-wrap gap-2 mb-4 project-breadcrumb">
      <VBtn
        variant="tonal"
        color="primary"
        size="small"
        class="back-to-list-btn"
        @click="router.visit('/work/projects')"
      >
        <VIcon icon="tabler-arrow-right" start size="18" />
        رجوع للقائمة
      </VBtn>
      <div class="d-flex align-center gap-1 text-body-2 text-medium-emphasis min-width-0">
        <Link href="/work/projects" class="breadcrumb-link">
          المشاريع
        </Link>
        <VIcon icon="tabler-chevron-left" size="14" class="opacity-50" />
        <span class="font-weight-bold text-high-emphasis text-truncate">{{ project.code }}</span>
      </div>
    </div>

    <!-- Header -->
    <div class="project-hero mb-4">
      <div class="d-flex align-start justify-space-between flex-wrap gap-4">
        <div class="min-width-0">
          <div class="text-body-2 project-hero__muted">
            {{ project.code }}
          </div>
          <h1 class="project-title font-weight-bold mb-2">
            {{ project.name }}
          </h1>
          <div class="d-flex align-center flex-wrap gap-2">
            <VChip color="white" size="small" variant="flat" class="font-weight-bold">
              {{ project.status_label }}
            </VChip>
            <VChip
              v-if="isLate"
              color="error"
              size="small"
              variant="flat"
              class="font-weight-bold"
              prepend-icon="tabler-alert-triangle"
            >
              متأخر
            </VChip>
            <BranchChip
              v-if="project.client?.branch"
              :branch="project.client.branch"
            />
            <Link
              v-if="project.client"
              :href="`/leads/${project.client.id}`"
              class="project-hero__link text-body-2"
            >
              <VIcon icon="tabler-user" size="14" />
              {{ clientLabel }}
            </Link>
          </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
          <VBtn
            v-if="canEdit"
            prepend-icon="tabler-edit"
            color="white"
            variant="flat"
            min-height="44"
            @click="router.visit(`/work/projects/${project.id}/edit`)"
          >
            تعديل المشروع
          </VBtn>
          <VBtn
            variant="outlined"
            color="white"
            prepend-icon="tabler-list"
            min-height="44"
            @click="router.visit('/work/projects')"
          >
            كل المشاريع
          </VBtn>
        </div>
      </div>
    </div>

    <ol v-if="isContractProject" class="project-steps mb-4" aria-label="مراحل المشروع">
      <li
        v-for="(step, i) in steps"
        :key="step.title"
        :class="{ 'is-done': step.done, 'is-current': step.current }"
        :aria-current="step.current ? 'step' : undefined"
      >
        <span class="project-steps__dot" aria-hidden="true">
          <VIcon v-if="step.done" icon="tabler-check" size="18" />
          <template v-else>{{ i + 1 }}</template>
        </span>
        {{ step.title }}
        <span v-if="step.done" class="d-sr-only">(مكتملة)</span>
      </li>
    </ol>

    <VTabs v-model="tab" color="primary" class="mb-4" show-arrows height="48">
      <VTab value="overview">نظرة عامة</VTab>
      <VTab value="work">المهام والمرفقات</VTab>
      <VTab v-if="contract" value="contract">العقد والمستندات</VTab>
      <VTab v-if="projectBoq" value="boq">المقايسة</VTab>
    </VTabs>

    <VWindow v-model="tab" :touch="false">
    <VWindowItem value="overview">
    <!-- Progress + Task Stats -->
    <VRow dense class="mb-4 mb-md-6 stats-row">
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card stat-card--progress fill-height" elevation="0">
          <VCardText class="pa-3 pa-sm-4 text-center d-flex flex-column align-center justify-center h-100">
            <VProgressCircular
              :model-value="project.progress"
              :size="72"
              :width="7"
              :color="project.status === 'completed' ? 'success' : 'primary'"
              class="mb-2"
            >
              <span class="text-body-1 font-weight-bold">{{ project.progress }}%</span>
            </VProgressCircular>
            <div class="text-caption font-weight-bold text-primary">
              نسبة الإنجاز
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol
        v-for="stat in statCards"
        :key="stat.key"
        cols="6"
        sm="4"
        md="2"
      >
        <VCard variant="flat" class="stat-card fill-height" :class="`stat-card--${stat.color}`" elevation="0">
          <VCardText class="pa-3 pa-sm-4 text-center">
            <VAvatar :color="stat.color" variant="tonal" size="40" class="mb-2">
              <VIcon :icon="stat.icon" size="22" />
            </VAvatar>
            <div class="stat-card__value font-weight-bold" :class="`text-${stat.color}`">
              {{ stat.value }}
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ stat.label }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Project chat (same membership rules as project access) — مرساة للوصول من الملف الشخصي › الفريق -->
    <VRow
      v-if="currentUserId > 0"
      id="project-chat"
      class="mb-2 project-chat-row"
    >
      <VCol cols="12" class="overflow-x-hidden min-width-0 px-2 px-sm-3 px-md-4">
        <ProjectChatPanel
          :key="`project-chat-${project.id}`"
          :project-id="project.id"
          :current-user-id="currentUserId"
        />
      </VCol>
    </VRow>

    <!-- Content -->
    <VRow>
      <!-- File Info -->
      <VCol cols="12" md="6">
        <VCard class="project-surface-card mb-4 mb-md-6 fill-height" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-info-circle" color="primary" />
            معلومات المشروع
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="primary" variant="tonal">
                <VIcon icon="tabler-users" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">العميل</span>
                <Link
                  v-if="project.client"
                  :href="`/leads/${project.client.id}`"
                  class="text-body-1 font-weight-medium text-primary text-decoration-none"
                >
                  {{ clientLabel }}
                </Link>
                <span v-else class="text-body-1 text-medium-emphasis">—</span>
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="secondary" variant="tonal">
                <VIcon icon="tabler-git-branch" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block mb-1">الفرع</span>
                <BranchChip :branch="project.client?.branch" />
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="deep-purple" variant="tonal">
                <VIcon icon="tabler-building" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">الجهة</span>
                <span class="text-body-1 font-weight-medium">{{ project.government_entity || '—' }}</span>
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="deep-orange" variant="tonal">
                <VIcon icon="tabler-map-pin" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">المدينة</span>
                <span class="text-body-1 font-weight-medium">{{ project.city || '—' }}</span>
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="success" variant="tonal">
                <VIcon icon="tabler-user-star" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">مدير المشروع</span>
                <span class="text-body-1 font-weight-medium">{{ project.project_manager?.name || '—' }}</span>
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="info" variant="tonal">
                <VIcon icon="tabler-calendar-event" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">تاريخ البدء</span>
                <span class="text-body-1 font-weight-medium">{{ formatDate(project.start_date) }}</span>
              </div>
            </div>
            <VDivider />
            <div class="info-row d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="warning" variant="tonal">
                <VIcon icon="tabler-calendar-due" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">تاريخ الانتهاء</span>
                <span class="text-body-1 font-weight-medium">{{ formatDate(project.end_date) }}</span>
              </div>
            </div>
            <VDivider v-if="project.renewal_reminder_date" />
            <div
              v-if="project.renewal_reminder_date"
              class="info-row d-flex align-center gap-3 py-3"
            >
              <VAvatar size="40" color="deep-orange" variant="tonal">
                <VIcon icon="tabler-bell-ringing" size="20" />
              </VAvatar>
              <div class="flex-grow-1 min-width-0">
                <span class="text-caption text-medium-emphasis d-block">تذكير تجديد / مراجعة المشروع</span>
                <span class="text-body-1 font-weight-medium">{{ formatDate(project.renewal_reminder_date) }}</span>
                <p
                  v-if="project.renewal_note"
                  class="text-body-2 text-medium-emphasis mb-0 mt-1"
                >
                  {{ project.renewal_note }}
                </p>
                <VChip
                  v-if="project.renewal_reminded_at"
                  size="x-small"
                  variant="tonal"
                  color="success"
                  class="mt-2"
                >
                  تم إرسال الإشعار
                </VChip>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Description -->
      <VCol cols="12" md="6">
        <VCard class="project-surface-card mb-4 mb-md-6 fill-height" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-file-description" color="primary" />
            الوصف
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <p
              v-if="project.description"
              class="text-body-1 mb-0 ws-pre-line"
            >
              {{ project.description }}
            </p>
            <DsEmptyState
              v-else
              compact
              class="py-4"
              title="لا وصف للمشروع"
              description="لم يُدخل وصف نصي بعد — يمكن إضافته من صفحة تعديل المشروع."
              icon="tabler-file-off"
            >
              <VBtn
                v-if="canEdit"
                variant="tonal"
                color="primary"
                prepend-icon="tabler-edit"
                @click="router.visit(`/work/projects/${project.id}/edit`)"
              >
                تعديل المشروع
              </VBtn>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Team Members -->
      <VCol v-if="project.team_members?.length" cols="12">
        <VCard class="project-surface-card" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-users-group" color="primary" />
            أعضاء الفريق
            <VChip size="x-small" variant="tonal" color="primary" class="font-weight-bold">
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
                color="primary"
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
      </VCol>
    </VRow>
    </VWindowItem>

    <VWindowItem value="work">
    <VRow>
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
                  <div class="d-flex gap-2">
                    <VBtn
                      size="small"
                      variant="tonal"
                      :href="att.view_url"
                      target="_blank"
                      rel="noopener"
                      icon="tabler-eye"
                      title="عرض"
                    />
                    <VBtn
                      size="small"
                      variant="tonal"
                      :href="att.download_url"
                      icon="tabler-download"
                      title="تحميل"
                    />
                  </div>
                </template>
              </VListItem>
            </VList>
            <DsEmptyState
              v-else
              compact
              class="py-4"
              title="لا مرفقات للمشروع"
              description="لم يُرفع ملف بعد — استخدم «رفع مرفق» أعلاه أو أضف المرفقات من صفحة تعديل الملف."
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
                <VBtn
                  v-if="canEdit"
                  variant="tonal"
                  color="secondary"
                  size="small"
                  prepend-icon="tabler-edit"
                  @click="router.visit(`/work/projects/${project.id}/edit`)"
                >
                  تعديل المشروع
                </VBtn>
              </div>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Upload dialog -->
      <VDialog
        v-model="isUploadDialogVisible"
        max-width="500"
        persistent
        content-class="project-upload-dialog"
      >
        <VCard>
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-file-upload" />
            رفع مرفق (PDF / صور / Word / Excel)
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VFileInput
              v-model="attachmentUploadForm.file"
              label="اختر ملف (PDF، JPG، PNG، GIF، WebP، DOC، DOCX، XLS، XLSX)"
              accept=".pdf,.doc,.docx,.xls,.xlsx,image/jpeg,image/png,image/gif,image/webp"
              prepend-inner-icon="tabler-file-upload"
              :error-messages="attachmentUploadForm.errors.file"
              clearable
              show-size
              variant="outlined"
            />
          </VCardText>
          <VCardActions class="pa-4 pt-0">
            <VSpacer />
            <VBtn
              variant="tonal"
              @click="isUploadDialogVisible = false"
            >
              إلغاء
            </VBtn>
            <VBtn
              color="primary"
              :disabled="!attachmentUploadForm.file"
              :loading="attachmentUploadForm.processing"
              @click="submitAttachment"
            >
              رفع
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>

      <!-- Task Stats Bar (quick link) -->
      <VCol cols="12">
        <VCard variant="tonal" color="primary" class="tasks-cta-card" elevation="0">
          <VCardText class="pa-4 d-flex align-center justify-space-between flex-wrap gap-3">
            <div class="d-flex align-center gap-3">
              <VAvatar color="primary" variant="flat" size="48">
                <VIcon icon="tabler-checklist" size="28" />
              </VAvatar>
              <div>
                <h3 class="text-h6 font-weight-bold mb-0">
                  مهام المشروع
                </h3>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ taskStats.total }} مهمة • {{ taskStats.completed }} مكتملة • {{ taskStats.in_progress }} قيد التنفيذ
                </p>
              </div>
            </div>
            <VBtn
              color="primary"
              variant="flat"
              prepend-icon="tabler-arrow-left"
              @click="router.visit(`/work/tasks?project_id=${project.id}`)"
            >
              عرض المهام
            </VBtn>
          </VCardText>
        </VCard>
      </VCol>

      <!-- تحليل المرفقات -->
      <VCol cols="12">
        <VCard class="project-surface-card" variant="flat" elevation="0">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-file-analytics" color="primary" />
            تحليل المرفقات
          </VCardTitle>
          <VCardSubtitle class="px-4 pb-2 text-body-2">
            نسبة التقدم: {{ project.progress }}%
          </VCardSubtitle>
          <VDivider />
          <VCardText class="pa-0 pa-sm-2">
            <div v-if="attachmentsAnalysis?.length" class="analysis-scroll-wrap">
              <VTable class="attachments-analysis-table">
                <thead>
                  <tr>
                    <th class="text-start text-body-2 font-weight-bold">
                      المهمة
                    </th>
                    <th class="text-start text-body-2 font-weight-bold">
                      الملف
                    </th>
                    <th class="text-center text-body-2 font-weight-bold">
                      عدد المشاهدات
                    </th>
                    <th class="text-center text-body-2 font-weight-bold">
                      خلص؟
                    </th>
                    <th class="text-end text-body-2 font-weight-bold">
                      عرض / تحميل
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in attachmentsAnalysis"
                    :key="`${row.task_id}-${row.attachment_id}`"
                  >
                    <td class="text-body-2">
                      <Link
                        :href="`/work/tasks/${row.task_id}`"
                        class="text-primary text-decoration-none"
                      >
                        {{ row.task_name }}
                      </Link>
                    </td>
                    <td class="text-body-2 attachment-filename">
                      {{ row.original_filename }}
                    </td>
                    <td class="text-center text-body-2">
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
                    <td class="text-end">
                      <div class="d-flex gap-1 justify-end">
                        <VBtn
                          size="x-small"
                          variant="tonal"
                          :href="row.view_url"
                          target="_blank"
                          rel="noopener"
                          icon="tabler-eye"
                        />
                        <VBtn
                          size="x-small"
                          variant="tonal"
                          :href="row.download_url"
                          icon="tabler-download"
                        />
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
      <ProjectContractTab :contract="contract" />
    </VWindowItem>

    <VWindowItem v-if="projectBoq" value="boq">
      <ProjectBoqTab :project-id="project.id" :boq="projectBoq" />
    </VWindowItem>
    </VWindow>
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
  min-width: 64px;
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

/* رأس الصفحة */
.project-header {
  position: relative;
}

.project-header__accent {
  position: absolute;
  inset: 0 0 auto 0;
  height: 4px;
  background: linear-gradient(90deg, rgb(var(--v-theme-primary)), rgba(var(--v-theme-primary), 0.35));
}

.project-avatar {
  width: clamp(52px, 9vw, 72px) !important;
  height: clamp(52px, 9vw, 72px) !important;
}

.project-avatar__icon {
  font-size: clamp(28px, 5vw, 40px);
}

.project-title {
  font-size: clamp(1.15rem, 3.4vw, 1.75rem);
  line-height: 1.3;
  color: rgb(var(--v-theme-on-surface));
  word-break: break-word;
}

.project-code-badge {
  display: inline-flex;
  align-items: center;
  padding: 3px 10px;
  font-size: 0.7rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  border-radius: 7px;
  white-space: nowrap;
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
}

.header-client-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: rgba(var(--v-theme-on-surface), 0.65);
  text-decoration: none;
  transition: color 0.2s ease;
}
.header-client-link:hover {
  color: rgb(var(--v-theme-primary));
}

@media (max-width: 599.98px) {
  .project-header__actions {
    width: 100%;
  }
  .project-header__actions .v-btn {
    flex: 1 1 auto;
  }
}

/* بطاقات الإحصاءات */
.stat-card {
  border-radius: 14px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.07);
  background: rgb(var(--v-theme-surface)) !important;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.stat-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 18px -6px rgba(0, 0, 0, 0.12);
}

.v-theme--dark .stat-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1);
}
.v-theme--dark .stat-card:hover {
  box-shadow: 0 8px 24px -6px rgba(0, 0, 0, 0.5);
}

.stat-card--progress {
  border-inline-start: 4px solid rgb(var(--v-theme-primary));
}
.stat-card--secondary { border-inline-start: 4px solid rgb(var(--v-theme-secondary)); }
.stat-card--success { border-inline-start: 4px solid rgb(var(--v-theme-success)); }
.stat-card--primary { border-inline-start: 4px solid rgb(var(--v-theme-primary)); }
.stat-card--info { border-inline-start: 4px solid rgb(var(--v-theme-info)); }
.stat-card--warning { border-inline-start: 4px solid rgb(var(--v-theme-warning)); }

.stat-card__value {
  font-size: clamp(1.35rem, 3vw, 1.85rem);
  font-variant-numeric: tabular-nums;
  line-height: 1.2;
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

.info-row + .v-divider {
  margin: 0;
}

.tasks-cta-card {
  border-radius: 16px;
  overflow: hidden;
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
