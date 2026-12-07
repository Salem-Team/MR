<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface AssignableUser { id: number; name: string; email: string }

const props = defineProps<{
  task: any
  projects: Array<{ id: number; name: string; code: string; assignable_users: AssignableUser[] }>
  tags: Array<{ id: number; name: string; color: string; icon: string | null }>
  tag_ids: number[]
}>()

const form = useForm({
  name: props.task.name,
  description: props.task.description || '',
  government_entity: props.task.government_entity || '',
  city: props.task.city || '',
  project_id: props.task.project_id,
  assigned_to: props.task.assigned_to,
  priority: props.task.priority,
  status: props.task.status,
  start_date: props.task.start_date || '',
  due_date: props.task.due_date || '',
  tags: props.tag_ids,
})

const statusOptions = [
  { title: 'قيد الانتظار', value: 'todo' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'قيد المراجعة', value: 'review' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

const priorityOptions = [
  { title: 'منخفضة', value: 'low' },
  { title: 'متوسطة', value: 'medium' },
  { title: 'عالية', value: 'high' },
  { title: 'عاجلة', value: 'urgent' },
]

const selectedProject = computed(() => props.projects.find(p => p.id === form.project_id) ?? null)

const assignableUserItems = computed(() => {
  const list = selectedProject.value?.assignable_users ?? []
  return [
    { title: '— بدون تكليف —', value: null },
    ...list.map(u => ({ title: u.name, value: u.id })),
  ]
})

watch(
  () => form.project_id,
  () => {
    const ids = new Set((selectedProject.value?.assignable_users ?? []).map(u => u.id))
    if (form.assigned_to != null && !ids.has(form.assigned_to))
      form.assigned_to = null
  },
)

function submit() {
  form.put(`/work/tasks/${props.task.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="تعديل المهمة" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <VCard class="glass-card mb-8 premium-header-card">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn
              icon
              variant="tonal"
              color="secondary"
              class="rounded-pill"
              @click="router.visit(`/work/tasks/${task.id}`)"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <div>
              <div class="d-flex align-center gap-2 mb-1">
                <span class="text-caption font-weight-bold opacity-50 tracking-widest">تحرير المهمة</span>
                <span class="text-caption font-weight-bold opacity-30">/</span>
                <span class="text-caption font-weight-bold opacity-50 tracking-widest">#{{ task.code || task.id }}</span>
              </div>
              <h1 class="text-h3 font-weight-bold mb-1 tracking-tight">
                {{ task.name }}
              </h1>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow justify="center">
      <VCol cols="12" lg="10">
        <VCard class="glass-card overflow-hidden">
          <VCardText class="pa-10">
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <!-- Basic Information -->
              <div class="premium-section-header mb-8">
                <VIcon icon="tabler-edit-circle" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">تعديل المعلومات الأساسية</span>
              </div>

              <VRow class="mb-6">
                <VCol cols="12" md="8">
                  <VTextField
                    v-model="form.name"
                    label="اسم المهمة"
                    variant="outlined"
                    class="premium-input"
                    placeholder="أدخل عنواناً واضحاً للمهمة..."
                    required
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VAutocomplete
                    v-model="form.project_id"
                    :items="projects.map(p => ({ title: `${p.name} (${p.code})`, value: p.id }))"
                    label="المشروع المرتبط"
                    variant="outlined"
                    class="premium-input"
                    required
                    clearable
                    auto-select-first
                    placeholder="ابحث بالاسم أو الكود..."
                    no-data-text="لا توجد نتائج مطابقة"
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

              <!-- Location & Entities -->
              <div class="premium-section-header mb-8 pt-4">
                <VIcon icon="tabler-map-pin" class="me-2 text-secondary" />
                <span class="text-h5 font-weight-bold tracking-normal">الموقع والجهة</span>
              </div>

              <VRow class="mb-6">
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.government_entity"
                    label="الجهة الحكومية"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.government_entity"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.city"
                    label="المدينة"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.city"
                  />
                </VCol>
              </VRow>

              <!-- Assignment & Status -->
              <div class="premium-section-header mb-8 pt-4">
                <VIcon icon="tabler-user-cog" class="me-2 text-info" />
                <span class="text-h5 font-weight-bold tracking-normal">الإسناد والحالة</span>
              </div>

              <VRow class="mb-6">
                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.assigned_to"
                    :items="assignableUserItems"
                    label="تغيير المسؤول"
                    variant="outlined"
                    class="premium-input"
                    clearable
                    :hint="selectedProject && (selectedProject.assignable_users?.length ?? 0) === 0 ? 'لا يوجد فريق على المشروع المختار' : 'مدير المشروع وأعضاء الفريق فقط'"
                    persistent-hint
                    :error-messages="form.errors.assigned_to"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.priority"
                    :items="priorityOptions"
                    label="تغيير الأولوية"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.priority"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.status"
                    :items="statusOptions"
                    label="تحديث الحالة"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.status"
                  />
                </VCol>
              </VRow>

              <!-- Dates & Tags -->
              <div class="premium-section-header mb-8 pt-4">
                <VIcon icon="tabler-calendar-stats" class="me-2 text-warning" />
                <span class="text-h5 font-weight-bold tracking-normal">التواريخ والتصنيف المتقدم</span>
              </div>

              <VRow class="mb-8">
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
                    label="تاريخ الاستحقاق الجديد"
                    class="premium-input"
                    :error-messages="form.errors.due_date"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.tags"
                    :items="tags.map(t => ({ title: t.name, value: t.id }))"
                    label="تحديث العلامات"
                    multiple
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.tags"
                  />
                </VCol>
              </VRow>

              <VDivider class="mb-8 opacity-10" />

              <!-- Footer Actions -->
              <div class="d-flex align-center justify-end gap-4">
                <VBtn
                  variant="tonal"
                  color="secondary"
                  size="large"
                  class="premium-btn px-8"
                  @click="router.visit(`/work/tasks/${task.id}`)"
                >
                  إلغاء
                </VBtn>
                <VBtn
                  type="submit"
                  color="primary"
                  size="large"
                  class="premium-btn px-10 shadow-primary"
                  :loading="form.processing"
                >
                  تحديث البيانات
                </VBtn>
              </div>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
width: 100%;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 28px !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08) !important;
}

.premium-header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.9) 0%, rgba(var(--v-theme-primary), 0.03) 100%) !important;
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
  :deep(.v-field__outline) { --v-field-border-opacity: 0.05 !important; }
}

.premium-btn {
  font-weight: 700;
  letter-spacing: 0.5px;
  border-radius: 16px;
  height: 52px;
}

.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
</style>
