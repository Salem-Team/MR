<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { formatDate } from '@/utils/date'
import {
  getTaskPriorityColor,
  getTaskPriorityLabel,
  getTaskStatusColor,
  getTaskStatusLabel,
} from '@/utils/taskDisplay'

interface AssignableUser { id: number; name: string; email: string }

const props = defineProps<{
  projects: Array<{ id: number; name: string; code: string; client_id?: number | null; assignable_users: AssignableUser[] }>
  clients?: Array<{ id: number; name: string; company?: string | null; client_number?: number | null }>
  tags: Array<{ id: number; name: string; color: string; icon: string | null }>
  preselected_client_id?: number | null
  preselected_project_id?: number | null
  default_task_name?: string | null
}>()

const form = useForm({
  name: '',
  description: '',
  government_entity: '',
  city: '',
  project_id: null as number | null,
  assigned_to: null as number | null,
  priority: 'medium',
  status: 'todo',
  start_date: '',
  due_date: '',
  tags: [] as number[],
})

const statusOptions = (['todo', 'in_progress', 'review', 'completed', 'cancelled'] as const)
  .map(value => ({ title: getTaskStatusLabel(value), value }))

const priorityValues = ['low', 'medium', 'high', 'urgent'] as const

const selectedProject = computed(() => props.projects.find(p => p.id === form.project_id) ?? null)

/** العميل المحدد — يصفّي قائمة الملفات، ويُستنتج تلقائياً عند اختيار ملف */
const selectedClientId = ref<number | null>(props.preselected_client_id ?? null)

function clientLabel(c: { name: string; company?: string | null; client_number?: number | null }) {
  const base = c.company ? `${c.name} (${c.company})` : c.name
  return c.client_number ? `#${c.client_number} — ${base}` : base
}

const clientItems = computed(() =>
  (props.clients || []).map(c => ({ title: clientLabel(c), value: c.id })),
)

const filteredProjects = computed(() =>
  selectedClientId.value
    ? props.projects.filter(p => Number(p.client_id) === Number(selectedClientId.value))
    : props.projects,
)

const projectItems = computed(() =>
  filteredProjects.value.map(p => ({ title: `${p.name} (${p.code})`, value: p.id })),
)

const selectedClient = computed(() =>
  (props.clients || []).find(c => Number(c.id) === Number(selectedClientId.value)) ?? null,
)

const assignableUserItems = computed(() => {
  const list = selectedProject.value?.assignable_users ?? []
  return [
    { title: '— بدون تكليف —', value: null },
    ...list.map(u => ({ title: u.name, value: u.id })),
  ]
})

const selectedAssignee = computed(() =>
  (selectedProject.value?.assignable_users ?? []).find(u => u.id === form.assigned_to) ?? null,
)

/* تغيير العميل: امسح الملف إن لم يعد تابعاً له، واختر الملف الوحيد تلقائياً */
watch(selectedClientId, () => {
  if (form.project_id != null && !filteredProjects.value.some(p => p.id === form.project_id))
    form.project_id = null
  if (form.project_id == null && selectedClientId.value && filteredProjects.value.length === 1)
    form.project_id = filteredProjects.value[0].id
})

watch(
  () => form.project_id,
  () => {
    // اختيار ملف يحدد عميله تلقائياً
    const clientId = selectedProject.value?.client_id
    if (clientId && Number(selectedClientId.value) !== Number(clientId))
      selectedClientId.value = Number(clientId)

    const ids = new Set((selectedProject.value?.assignable_users ?? []).map(u => u.id))
    if (form.assigned_to != null && !ids.has(form.assigned_to))
      form.assigned_to = null
  },
)

/** تعارض التواريخ — يُعرض فورياً قبل الإرسال */
const datesConflict = computed(() =>
  !!form.start_date && !!form.due_date && new Date(form.due_date) < new Date(form.start_date),
)

const dueDateErrors = computed(() => {
  if (datesConflict.value)
    return ['تاريخ الاستحقاق يجب أن يكون بعد تاريخ البدء أو في نفس اليوم']
  return form.errors.due_date
})

const canSubmit = computed(() =>
  !!String(form.name || '').trim() && form.project_id != null && !datesConflict.value && !form.processing,
)

function submit() {
  if (datesConflict.value)
    return
  form.post('/work/tasks', {
    preserveScroll: true,
  })
}

function applyTaskDefaults() {
  const pid = props.preselected_project_id
  if (pid && filteredProjects.value.some(p => p.id === pid))
    form.project_id = pid
  else if (filteredProjects.value.length === 1)
    form.project_id = filteredProjects.value[0].id

  const dn = props.default_task_name
  if (dn && typeof dn === 'string' && !String(form.name || '').trim())
    form.name = dn
}

applyTaskDefaults()

const noProjects = computed(() => props.projects.length === 0)
const projectCreateHref = computed(() => {
  const c = props.preselected_client_id
  return c ? `/work/projects/create?client_id=${c}` : '/work/projects/create'
})

/** ملخص حي للمهمة — يتحدّث مع كل اختيار */
const summaryRows = computed(() => [
  { icon: 'tabler-user-circle', label: 'العميل', value: selectedClient.value ? clientLabel(selectedClient.value) : null },
  { icon: 'tabler-folder', label: 'المشروع', value: selectedProject.value ? `${selectedProject.value.name} (${selectedProject.value.code})` : null },
  { icon: 'tabler-user-check', label: 'المسؤول', value: selectedAssignee.value?.name ?? null },
  { icon: 'tabler-calendar', label: 'البدء', value: form.start_date ? formatDate(form.start_date) : null },
  { icon: 'tabler-calendar-due', label: 'الاستحقاق', value: form.due_date ? formatDate(form.due_date) : null },
])
</script>

<template>
  <Head title="إضافة مهمة جديدة" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <VCard class="glass-card mb-6 premium-header-card">
      <VCardText class="pa-6 header-content">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4 min-width-0">
            <VBtn
              icon
              variant="tonal"
              color="secondary"
              class="rounded-pill flex-shrink-0"
              aria-label="رجوع لقائمة المهام"
              @click="router.visit('/work/tasks')"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <div class="premium-icon-wrap primary-gradient flex-shrink-0">
              <VIcon icon="tabler-clipboard-plus" size="30" color="white" />
            </div>
            <h1 class="text-h3 font-weight-bold tracking-tight header-title">
              إضافة مهمة جديدة
            </h1>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VCard
      v-if="noProjects"
      class="glass-card mb-6"
      variant="tonal"
      color="warning"
    >
      <VCardText class="pa-6">
        <DsEmptyState
          :premium="false"
          title="لا مشاريع لربط المهمة"
          description="أنشئ مشروعاً أولاً ثم أعد فتح هذه الصفحة لاختيار المشروع المناسب."
          icon="tabler-folder-off"
        >
          <div class="d-flex flex-wrap gap-2 justify-center">
            <VBtn color="primary" :href="projectCreateHref" prepend-icon="tabler-folder-plus">
              إنشاء مشروع
            </VBtn>
            <VBtn variant="tonal" href="/work/projects" prepend-icon="tabler-folders">
              قائمة المشاريع
            </VBtn>
          </div>
        </DsEmptyState>
      </VCardText>
    </VCard>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <!-- العمود الرئيسي -->
        <VCol cols="12" lg="8">
          <!-- المعلومات الأساسية -->
          <VCard class="glass-card mb-6">
            <VCardText class="pa-6 pa-md-8">
              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-info-circle" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">المعلومات الأساسية</span>
              </div>

              <VRow>
                <VCol cols="12">
                  <VTextField
                    v-model="form.name"
                    label="اسم المهمة *"
                    variant="outlined"
                    class="premium-input"
                    placeholder="أدخل عنواناً واضحاً للمهمة..."
                    required
                    autofocus
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <VAutocomplete
                    v-model="selectedClientId"
                    :items="clientItems"
                    label="العميل"
                    variant="outlined"
                    class="premium-input"
                    clearable
                    auto-select-first
                    placeholder="ابحث بالاسم أو الشركة أو رقم العميل..."
                    no-data-text="لا يوجد عملاء لديهم مشاريع متاحة"
                    prepend-inner-icon="tabler-user-circle"
                    hint="اختيار العميل يعرض مشاريعه فقط في حقل المشروع"
                    persistent-hint
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <VAutocomplete
                    v-model="form.project_id"
                    :items="projectItems"
                    label="المشروع المرتبط *"
                    variant="outlined"
                    class="premium-input"
                    required
                    clearable
                    auto-select-first
                    placeholder="ابحث بالاسم أو الكود..."
                    :no-data-text="selectedClientId ? 'لا توجد مشاريع لهذا العميل' : 'لا توجد نتائج مطابقة'"
                    prepend-inner-icon="tabler-folder"
                    :hint="selectedClient ? `سترتبط المهمة بالعميل: ${clientLabel(selectedClient)}` : 'اختيار المشروع يحدد العميل تلقائياً'"
                    persistent-hint
                    :error-messages="form.errors.project_id"
                  />
                </VCol>

                <VCol cols="12">
                  <VTextarea
                    v-model="form.description"
                    label="وصف المهمة"
                    rows="4"
                    variant="outlined"
                    class="premium-input"
                    placeholder="اذكر تفاصيل المهمة والمتطلبات المطلوبة..."
                    :error-messages="form.errors.description"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <!-- الجهة والمدينة -->
          <VCard class="glass-card mb-6">
            <VCardText class="pa-6 pa-md-8">
              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-map-pin" class="me-2 text-secondary" />
                <span class="text-h5 font-weight-bold tracking-normal">الجهة والمدينة</span>
              </div>

              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.government_entity"
                    label="الجهة / الجهة الحكومية"
                    variant="outlined"
                    class="premium-input"
                    placeholder="اكتب اسم الجهة يدوياً…"
                    prepend-inner-icon="tabler-building"
                    :error-messages="form.errors.government_entity"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.city"
                    label="المدينة"
                    variant="outlined"
                    class="premium-input"
                    placeholder="اكتب اسم المدينة يدوياً…"
                    prepend-inner-icon="tabler-map-pin"
                    :error-messages="form.errors.city"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <!-- التواريخ والعلامات -->
          <VCard class="glass-card mb-6">
            <VCardText class="pa-6 pa-md-8">
              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-calendar-time" class="me-2 text-warning" />
                <span class="text-h5 font-weight-bold tracking-normal">التواريخ والتصنيف</span>
              </div>

              <VRow>
                <VCol cols="12" md="4">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="تاريخ البدء"
                    class="premium-input"
                    :error-messages="form.errors.start_date"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <AppDateTimePicker
                    v-model="form.due_date"
                    label="تاريخ الاستحقاق"
                    class="premium-input"
                    :error-messages="dueDateErrors"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.tags"
                    :items="tags.map(t => ({ title: t.name, value: t.id }))"
                    label="العلامات"
                    multiple
                    chips
                    closable-chips
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.tags"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <!-- العمود الجانبي -->
        <VCol cols="12" lg="4">
          <div class="side-column">
            <!-- التكليف والحالة -->
            <VCard class="glass-card mb-6">
              <VCardText class="pa-6">
                <div class="premium-section-header mb-6">
                  <VIcon icon="tabler-user-check" class="me-2 text-info" />
                  <span class="text-h5 font-weight-bold tracking-normal">التكليف والحالة</span>
                </div>

                <VSelect
                  v-model="form.assigned_to"
                  :items="assignableUserItems"
                  label="المسند إليه"
                  variant="outlined"
                  class="premium-input mb-4"
                  clearable
                  prepend-inner-icon="tabler-user"
                  :hint="selectedProject && (selectedProject.assignable_users?.length ?? 0) === 0 ? 'لا يوجد مدير أو فريق على المشروع — عيّنهم من صفحة المشروع أولاً' : 'مدير المشروع وأعضاء الفريق المضافين على المشروع فقط'"
                  persistent-hint
                  :error-messages="form.errors.assigned_to"
                />

                <p class="text-body-2 font-weight-bold mb-2 mt-5">
                  الأولوية *
                </p>
                <div class="d-flex flex-wrap gap-2 mb-1" role="radiogroup" aria-label="أولوية المهمة">
                  <VChip
                    v-for="p in priorityValues"
                    :key="p"
                    :color="getTaskPriorityColor(p)"
                    :variant="form.priority === p ? 'flat' : 'tonal'"
                    size="default"
                    class="priority-chip"
                    role="radio"
                    :aria-checked="form.priority === p"
                    @click="form.priority = p"
                  >
                    <VIcon v-if="form.priority === p" icon="tabler-check" size="15" class="me-1" />
                    {{ getTaskPriorityLabel(p) }}
                  </VChip>
                </div>
                <p v-if="form.errors.priority" class="text-caption text-error mb-0">
                  {{ form.errors.priority }}
                </p>

                <VSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة الأولية *"
                  variant="outlined"
                  class="premium-input mt-5"
                  required
                  prepend-inner-icon="tabler-progress"
                  :error-messages="form.errors.status"
                />
              </VCardText>
            </VCard>

            <!-- ملخص المهمة + الحفظ -->
            <VCard class="glass-card summary-card">
              <VCardText class="pa-6">
                <div class="premium-section-header mb-5">
                  <VIcon icon="tabler-list-details" class="me-2 text-success" />
                  <span class="text-h5 font-weight-bold tracking-normal">ملخص المهمة</span>
                </div>

                <p class="summary-task-name mb-4" :class="{ 'summary-task-name--empty': !form.name }">
                  {{ form.name || 'لم يُكتب اسم المهمة بعد…' }}
                </p>

                <div class="d-flex flex-wrap gap-2 mb-5">
                  <VChip :color="getTaskPriorityColor(form.priority)" size="small" variant="elevated" class="font-weight-bold">
                    {{ getTaskPriorityLabel(form.priority) }}
                  </VChip>
                  <VChip :color="getTaskStatusColor(form.status)" size="small" variant="tonal" class="font-weight-bold">
                    {{ getTaskStatusLabel(form.status) }}
                  </VChip>
                </div>

                <div class="summary-rows mb-6">
                  <div v-for="row in summaryRows" :key="row.label" class="summary-row">
                    <VIcon :icon="row.icon" size="18" class="summary-row__icon" />
                    <span class="summary-row__label">{{ row.label }}</span>
                    <span class="summary-row__value" :class="{ 'summary-row__value--empty': !row.value }">
                      {{ row.value || '—' }}
                    </span>
                  </div>
                </div>

                <VAlert
                  v-if="datesConflict"
                  type="warning"
                  variant="tonal"
                  density="compact"
                  class="mb-5 text-body-2"
                >
                  تاريخ الاستحقاق قبل تاريخ البدء — صحّح التواريخ قبل الحفظ.
                </VAlert>

                <div class="d-flex flex-column gap-3">
                  <VBtn
                    type="submit"
                    color="primary"
                    size="large"
                    block
                    prepend-icon="tabler-device-floppy"
                    class="premium-btn shadow-primary"
                    :loading="form.processing"
                    :disabled="!canSubmit || noProjects"
                  >
                    حفظ المهمة
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    size="large"
                    block
                    class="premium-btn"
                    :disabled="form.processing"
                    @click="router.visit('/work/tasks')"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </div>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
  width: 100%;
  min-width: 0;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);

  @media (max-width: 919px) {
    padding: 1.25rem 1rem;
  }
  @media (max-width: 599px) {
    padding: 1rem 0.75rem;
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
}

.premium-header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.9) 0%, rgba(var(--v-theme-primary), 0.03) 100%) !important;

  .header-content {
    @media (max-width: 599px) {
      padding: 1rem !important;
    }
  }

  .header-title {
    @media (max-width: 599px) {
      font-size: 1.5rem !important;
    }
  }
}

.premium-icon-wrap {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;

  @media (max-width: 599px) {
    width: 44px;
    height: 44px;
    border-radius: 12px;
  }
}

.primary-gradient {
  background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important;
}

.premium-section-header {
  display: flex;
  align-items: center;
  border-bottom: 2px solid rgba(var(--v-theme-primary), 0.1);
  padding-bottom: 0.5rem;
  width: fit-content;
}

.premium-input {
  :deep(.v-field) {
    border-radius: 16px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
    transition: all 0.2s ease;

    &:hover { background: rgba(var(--v-theme-surface), 0.8) !important; }
    &.v-field--focused { background: rgb(var(--v-theme-surface)) !important; }

    .v-label {
      font-weight: 600;
      opacity: 0.7;
    }
  }
  :deep(.v-field__outline) { --v-field-border-opacity: 0.12 !important; }
}

.priority-chip {
  cursor: pointer;
  font-weight: 700;
  user-select: none;
  transition: transform 0.15s ease;

  &:active {
    transform: scale(0.96);
  }
}

/* العمود الجانبي يلتصق أثناء التمرير على الشاشات الكبيرة */
.side-column {
  @media (min-width: 1280px) {
    position: sticky;
    top: 88px;
  }
}

.summary-task-name {
  font-size: 1.05rem;
  font-weight: 700;
  line-height: 1.5;
  word-break: break-word;
}

.summary-task-name--empty {
  font-weight: 500;
  opacity: 0.45;
  font-style: italic;
}

.summary-rows {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}

.summary-row {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  min-width: 0;
}

.summary-row__icon {
  color: rgba(var(--v-theme-on-surface), 0.45);
  flex-shrink: 0;
}

.summary-row__label {
  font-size: 0.82rem;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.6);
  flex-shrink: 0;
  min-width: 64px;
}

.summary-row__value {
  font-size: 0.875rem;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.summary-row__value--empty {
  opacity: 0.4;
  font-weight: 400;
}

.summary-card {
  border: 1px solid rgba(var(--v-theme-primary), 0.18) !important;
}

.premium-btn {
  font-weight: 700;
  letter-spacing: 0.5px;
  border-radius: 16px;
  height: 52px;
}

.shadow-primary {
  box-shadow: 0 8px 20px rgba(var(--v-theme-primary), 0.3) !important;
}
</style>
