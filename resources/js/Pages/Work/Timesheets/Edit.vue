<script setup lang="ts">
import { computed } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  timesheet: {
    id: number
    user_id: number
    project_id: number | null
    task_id: number | null
    date: string
    due_date: string | null
    start_time: string
    end_time: string | null
    hours: number
    description: string | null
    progress_percentage: number | null
    status: string
    is_delayed: boolean
    delay_notes: string | null
  }
  projects: Array<{ id: number; name: string; code: string }>
  tasks: Array<{ id: number; name: string; project_id: number }>
  users: Array<{ id: number; name: string; email: string }>
  canAssign: boolean
}>()

const form = useForm({
  user_id: props.timesheet.user_id,
  project_id: props.timesheet.project_id,
  task_id: props.timesheet.task_id,
  date: props.timesheet.date,
  due_date: props.timesheet.due_date || '',
  start_time: props.timesheet.start_time,
  end_time: props.timesheet.end_time || '',
  hours: props.timesheet.hours,
  description: props.timesheet.description || '',
  progress_percentage: props.timesheet.progress_percentage,
  status: props.timesheet.status,
  is_delayed: props.timesheet.is_delayed,
  delay_notes: props.timesheet.delay_notes || '',
})

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
]

const filteredTasks = computed(() => {
  if (!form.project_id)
    return []
  return props.tasks.filter(t => t.project_id === form.project_id)
})

const userItems = computed(() =>
  props.users.map(u => ({ title: u.name, value: u.id })),
)

function submit() {
  form.put(`/work/timesheet/${props.timesheet.id}`, { preserveScroll: true })
}

const goBack = () => router.visit('/work/timesheet')
</script>

<template>
  <Head title="تعديل سجل الوقت" />

  <div class="edit-page-layout" dir="rtl">
    <!-- Page Header Hero -->
    <div class="page-header-wrapper">
      <VCard class="page-header hero-card" variant="flat">
        <VCardText class="pa-8">
          <div class="d-flex align-center justify-space-between flex-wrap gap-6">
            <div class="d-flex align-center gap-5">
              <div class="header-icon-box">
                <VIcon icon="tabler-edit" size="32" color="white" />
              </div>
              <div>
                <h1 class="text-h3 font-weight-bold mb-2 text-white">
                  تعديل سجل الوقت
                </h1>
                <p class="text-body-1 mb-0 text-white opacity-80">
                  تحديث تفاصيل ساعات العمل، المهام، أو حالة السجل المختار.
                </p>
              </div>
            </div>
            <div class="d-flex gap-3">
              <VBtn
                variant="tonal"
                color="white"
                size="large"
                prepend-icon="tabler-arrow-right"
                class="header-btn"
                @click="goBack"
              >
                العودة للسجلات
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <!-- Assignment & Basic Info -->
        <VCol cols="12" lg="8">
          <div class="d-flex flex-column gap-6">
            <!-- Project & Task Card -->
            <VCard class="glass-card" variant="flat">
              <VCardItem class="pb-0">
                <template #prepend>
                  <VIcon icon="tabler-layout-grid" color="primary" class="me-3" />
                </template>
                <VCardTitle>تخصيص العمل</VCardTitle>
                <VCardSubtitle>تعديل المشروع والمهمة المرتبطة</VCardSubtitle>
              </VCardItem>

              <VCardText class="pa-6 pt-4">
                <VRow>
                  <VCol v-if="canAssign" cols="12" md="12">
                    <AppSelect
                      v-model="form.user_id"
                      :items="userItems"
                      label="المسند إليه"
                      placeholder="اختر الموظف"
                      prepend-inner-icon="tabler-user"
                      :error-messages="form.errors.user_id"
                    />
                  </VCol>

                  <VCol cols="12" md="6">
                    <AppSelect
                      v-model="form.project_id"
                      :items="projects.map(p => ({ title: `${p.name} (${p.code})`, value: p.id }))"
                      label="المشروع"
                      placeholder="اختر المشروع"
                      prepend-inner-icon="tabler-briefcase"
                      :error-messages="form.errors.project_id"
                    />
                  </VCol>

                  <VCol cols="12" md="6">
                    <AppSelect
                      v-model="form.task_id"
                      :items="filteredTasks.map(t => ({ title: t.name, value: t.id }))"
                      label="المهمة"
                      placeholder="اختر المهمة"
                      prepend-inner-icon="tabler-checkbox"
                      :disabled="!form.project_id"
                      :error-messages="form.errors.task_id"
                    />
                  </VCol>
                </VRow>
              </VCardText>
            </VCard>

            <!-- Timing Card -->
            <VCard class="glass-card" variant="flat">
              <VCardItem class="pb-0">
                <template #prepend>
                  <VIcon icon="tabler-calendar-time" color="primary" class="me-3" />
                </template>
                <VCardTitle>التوقيت والفترة</VCardTitle>
                <VCardSubtitle>تحديث التاريخ وفترة العمل المستغرقة</VCardSubtitle>
              </VCardItem>

              <VCardText class="pa-6 pt-4">
                <VRow>
                  <VCol cols="12" md="6">
                    <AppDateTimePicker
                      v-model="form.date"
                      label="تاريخ العمل"
                      placeholder="اختر التاريخ"
                      prepend-inner-icon="tabler-calendar"
                      required
                      :error-messages="form.errors.date"
                    />
                  </VCol>

                  <VCol cols="12" md="6">
                    <AppDateTimePicker
                      v-model="form.due_date"
                      label="تاريخ الاستحقاق (اختياري)"
                      placeholder="تاريخ التسليم المتوقع"
                      prepend-inner-icon="tabler-calendar-event"
                      :error-messages="form.errors.due_date"
                    />
                  </VCol>

                  <VCol cols="12" md="4">
                    <AppDateTimePicker
                      v-model="form.start_time"
                      :config="{ enableTime: true, noCalendar: true }"
                      label="بدء العمل"
                      prepend-inner-icon="tabler-clock"
                      required
                      :error-messages="form.errors.start_time"
                    />
                  </VCol>

                  <VCol cols="12" md="4">
                    <AppDateTimePicker
                      v-model="form.end_time"
                      :config="{ enableTime: true, noCalendar: true }"
                      label="انتهاء العمل"
                      prepend-inner-icon="tabler-clock-cancel"
                      :error-messages="form.errors.end_time"
                    />
                  </VCol>

                  <VCol cols="12" md="4">
                    <AppTextField
                      v-model.number="form.hours"
                      label="إجمالي الساعات"
                      type="number"
                      step="0.5"
                      prepend-inner-icon="tabler-timer"
                      placeholder="0.0"
                      :error-messages="form.errors.hours"
                    />
                  </VCol>
                </VRow>
              </VCardText>
            </VCard>

            <!-- Description Card -->
            <VCard class="glass-card" variant="flat">
              <VCardItem class="pb-0">
                <template #prepend>
                  <VIcon icon="tabler-notes" color="primary" class="me-3" />
                </template>
                <VCardTitle>التفاصيل والوصف</VCardTitle>
                <VCardSubtitle>تحديث الوصف لما تم إنجازه</VCardSubtitle>
              </VCardItem>

              <VCardText class="pa-6 pt-4">
                <AppTextarea
                  v-model="form.description"
                  label="وصف العمل بالكامل"
                  placeholder="مثال: العمل على واجهات لوحة التحكم وتحسين الأداء..."
                  rows="5"
                  :error-messages="form.errors.description"
                />
              </VCardText>
            </VCard>
          </div>
        </VCol>

        <!-- Sidebar / Actions -->
        <VCol cols="12" lg="4">
          <div class="d-flex flex-column gap-6 sticky-sidebar">
            <!-- Status & Progress Card -->
            <VCard class="glass-card overflow-visible" variant="flat">
              <VCardItem class="pb-0">
                <template #prepend>
                  <VIcon icon="tabler-settings" color="primary" class="me-3" />
                </template>
                <VCardTitle>الحالة والتقدم</VCardTitle>
              </VCardItem>

              <VCardText class="pa-6 pt-4">
                <div class="d-flex flex-column gap-6">
                  <AppSelect
                    v-model="form.status"
                    :items="statusOptions"
                    label="حالة السجل"
                    placeholder="اختر الحالة"
                    required
                    :error-messages="form.errors.status"
                  >
                    <template #item="{ props, item }">
                      <VListItem v-bind="props">
                        <template #prepend>
                          <VIcon
                            size="20"
                            :icon="item.value === 'approved' ? 'tabler-circle-check' : (item.value === 'pending' ? 'tabler-hourglass' : (item.value === 'rejected' ? 'tabler-circle-x' : 'tabler-pencil-plus'))"
                            :color="item.value === 'approved' ? 'success' : (item.value === 'pending' ? 'warning' : (item.value === 'rejected' ? 'error' : 'info'))"
                            class="me-2"
                          />
                        </template>
                      </VListItem>
                    </template>
                  </AppSelect>

                  <div>
                    <div class="d-flex justify-space-between align-center mb-2">
                      <span class="text-body-2 font-weight-medium">نسبة الإنجاز</span>
                      <span class="text-h6 font-weight-bold color-primary">{{ form.progress_percentage || 0 }}%</span>
                    </div>
                    <VSlider
                      :model-value="form.progress_percentage || 0"
                      min="0"
                      max="100"
                      step="5"
                      color="primary"
                      thumb-label
                      hide-details
                      @update:model-value="val => form.progress_percentage = val"
                    />
                  </div>

                  <div class="delay-section pa-4 rounded-lg bg-light-error-alpha">
                    <VCheckbox
                      v-model="form.is_delayed"
                      label="تبليغ عن تأخير؟"
                      hide-details
                      color="error"
                      class="mt-0"
                    />

                    <VExpandTransition>
                      <div v-if="form.is_delayed" class="mt-4">
                        <AppTextarea
                          v-model="form.delay_notes"
                          label="أسباب وملاحظات التأخير"
                          rows="3"
                          placeholder="لماذا تأخرت هذه المهمة؟"
                          :error-messages="form.errors.delay_notes"
                        />
                      </div>
                    </VExpandTransition>
                  </div>
                </div>
              </VCardText>

              <VDivider />

              <VCardText class="pa-6">
                <div class="d-flex flex-column gap-3">
                  <VBtn
                    block
                    size="x-large"
                    type="submit"
                    :loading="form.processing"
                    prepend-icon="tabler-device-floppy"
                    class="submit-btn"
                  >
                    تحديث السجل
                  </VBtn>

                  <VBtn
                    block
                    variant="tonal"
                    color="secondary"
                    size="x-large"
                    class="cancel-btn"
                    @click="goBack"
                  >
                    إلغاء التعديل
                  </VBtn>
                </div>
              </VCardText>
            </VCard>

            <!-- Metadata Card -->
            <VCard class="glass-card" variant="flat">
              <VCardText class="pa-5">
                <div class="d-flex flex-column gap-3">
                  <div class="d-flex justify-space-between text-body-2">
                    <span class="text-medium-emphasis">رقم السجل:</span>
                    <span class="font-weight-bold">#{{ timesheet.id }}</span>
                  </div>
                  <VDivider />
                  <div class="d-flex align-center gap-3">
                    <VIcon icon="tabler-info-circle" color="info" size="20" />
                    <span class="text-body-2">هذا السجل قابل للتعديل فقط قبل الاعتماد النهائي.</span>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </div>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style scoped lang="scss">
.edit-page-layout {
  padding: 1.5rem;
  background: radial-gradient(circle at top right, rgba(var(--v-theme-primary), 0.05) 0%, transparent 40%),
              radial-gradient(circle at bottom left, rgba(var(--v-theme-secondary), 0.05) 0%, transparent 40%);
  min-height: 100vh;
}

.page-header-wrapper {
  margin-bottom: 2rem;

  .hero-card {
    background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.8) 100%) !important;
    border-radius: 1.5rem;
    box-shadow: 0 10px 30px rgba(var(--v-theme-primary), 0.3) !important;
    position: relative;
    overflow: hidden;

    &::after {
      content: '';
      position: absolute;
      top: -50px;
      right: -50px;
      width: min(200px, 50vmin);
      height: min(200px, 50vmin);
      background: rgba(255, 255, 255, 0.1);
      border-radius: 50%;
    }
  }

  .header-icon-box {
    width: 64px;
    min-width: 48px;
    height: 64px;
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
    border-radius: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
  }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
  border-radius: 1.5rem !important;
  transition: all 0.3s ease;

  &:hover {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.06) !important;
  }
}

.bg-light-error-alpha {
  background: rgba(var(--v-theme-error), 0.05);
  border: 1px solid rgba(var(--v-theme-error), 0.1);
}

.sticky-sidebar {
  position: sticky;
  top: 1.5rem;
}

.submit-btn {
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.8) 100%);
  color: white;
  box-shadow: 0 4px 14px rgba(var(--v-theme-primary), 0.4);
}

[dir="rtl"] {
  .header-btn {
    text-align: right;
  }
}

@media (max-width: 1264px) {
  .sticky-sidebar {
    position: static;
  }
}
</style>
