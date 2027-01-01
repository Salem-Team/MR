<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  kpi: {
    id: number
    name: string
    description: string | null
    department: { id: number; name: string } | null
    calculation_type: string
    calculation_rule: any
    target_value: number
    current_value: number
    unit: string
    is_active: boolean
    performance_status: string
    performance_percentage: number
  }
  periods: Array<{
    id: number
    name: string
    period_type: string
    start_date: string
    end_date: string
    target_value: number
    current_value: number
    performance_percentage: number
    performance_status: string
    order: number
  }>
  measurements: Array<{
    id: number
    measured_value: number
    measured_at: string
    calculation_method: string
    notes: string | null
    creator: { id: number; name: string } | null
  }>
  can?: { create?: boolean; edit?: boolean; delete?: boolean; manage?: boolean }
  kpiUi: {
    ruleTypeLabels: Record<string, string>
    performanceStatus: Record<string, { label: string; color: string }>
  }
  kpiTasks: Array<{
    id: number
    task_id: number | null
    task_name: string | null
    task: { id: number; name: string; status: string; assigned_user: { name: string } | null } | null
    is_completed: boolean
    completed_at: string | null
    notes: string | null
  }>
}>()
const { t } = useI18n()
const { showConfirmDelete } = useDialog()

const progressBarValue = (pct: number) => Math.min(100, Math.max(0, pct))

const ruleTypeLabel = computed(() => {
  const t = props.kpi.calculation_rule?.type as string | undefined
  if (!t)
    return ''
  return props.kpiUi.ruleTypeLabels?.[t] ?? t
})

const showAddTaskDialog = ref(false)
const showCalculateDialog = ref(false)
const showMeasurementDialog = ref(false)
const selectedPeriodId = ref<number | null>(null)

const measurementForm = useForm({
  measured_value: null as number | null,
  measured_at: new Date().toLocaleDateString('en-CA'),
  notes: '',
  kpi_period_id: null as number | null,
})

const taskForm = useForm({
  task_id: null as number | null,
  task_name: '',
  is_completed: false,
  completed_at: null as string | null,
  notes: '',
})

function getPerformanceStatusColor(status: string) {
  return props.kpiUi.performanceStatus?.[status]?.color ?? 'secondary'
}

function getPerformanceStatusLabel(status: string) {
  return props.kpiUi.performanceStatus?.[status]?.label ?? 'غير محدد'
}

function getCalculationTypeLabel(type: string) {
  return type === 'dynamic' ? 'ديناميكي' : 'يدوي'
}

const canManage = computed(() => props.can?.manage === true)

const measurementHeaders = computed(() => {
  const h = [
    { title: 'القيمة', key: 'measured_value' },
    { title: 'تاريخ القياس', key: 'measured_at' },
    { title: 'طريقة الحساب', key: 'calculation_method' },
    { title: 'ملاحظات', key: 'notes' },
    { title: 'المسجل', key: 'creator' },
  ]
  if (canManage.value)
    h.push({ title: 'إجراءات', key: 'actions', sortable: false })

  return h
})

function saveMeasurement() {
  measurementForm.post(`/kpis/${props.kpi.id}/measurements`, {
    preserveScroll: true,
    onSuccess: () => {
      measurementForm.reset()
      measurementForm.measured_at = new Date().toLocaleDateString('en-CA')
      showMeasurementDialog.value = false
      router.reload({ only: ['kpi', 'measurements'] })
    },
  })
}

async function deleteMeasurement(id: number) {
  if (await showConfirmDelete('حذف هذا القياس؟')) {
    router.delete(`/kpis/${props.kpi.id}/measurements/${id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['kpi', 'measurements'] })
      },
    })
  }
}

function calculateKPI() {
  router.post(`/kpis/${props.kpi.id}/calculate`, {
    period_id: selectedPeriodId.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      router.reload({ only: ['kpi'] })
      showCalculateDialog.value = false
    },
  })
}

function addTask() {
  taskForm.post(`/kpis/${props.kpi.id}/tasks`, {
    preserveScroll: true,
    onSuccess: () => {
      taskForm.reset()
      showAddTaskDialog.value = false
      router.reload({ only: ['kpiTasks'] })
    },
  })
}

function updateTask(kpiTask: any, isCompleted: boolean) {
  router.put(`/kpis/${props.kpi.id}/tasks/${kpiTask.id}`, {
    is_completed: isCompleted,
    completed_at: isCompleted ? new Date().toLocaleDateString('en-CA') : null,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      router.reload({ only: ['kpi', 'kpiTasks'] })
    },
  })
}

async function deleteTask(kpiTaskId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه المهمة؟')) {
    router.delete(`/kpis/${props.kpi.id}/tasks/${kpiTaskId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['kpiTasks'] })
      },
    })
  }
}
</script>

<template>
  <Head :title="kpi.name" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <!-- KPI Overview -->
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>{{ kpi.name }}</span>
            <div class="d-flex gap-2">
              <VBtn
                v-if="kpi.calculation_type === 'dynamic' && canManage"
                variant="tonal"
                color="primary"
                prepend-icon="tabler-calculator"
                @click="showCalculateDialog = true"
              >
                حساب القيمة
              </VBtn>
              <VBtn
                v-if="kpi.calculation_type === 'manual' && canManage"
                variant="tonal"
                color="secondary"
                prepend-icon="tabler-ruler-measure"
                @click="showMeasurementDialog = true"
              >
                تسجيل قياس
              </VBtn>
              <VBtn
                variant="tonal"
                color="info"
                prepend-icon="tabler-chart-bar"
                @click="router.visit(`/kpis/${kpi.id}/report`)"
              >
                التقرير
              </VBtn>
              <VBtn
                v-if="can?.edit"
                variant="tonal"
                @click="router.visit(`/kpis/${kpi.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                variant="tonal"
                @click="router.visit('/kpis')"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  الإدارة
                </p>
                <VChip
                  v-if="kpi.department"
                  size="small"
                  color="primary"
                  variant="tonal"
                >
                  {{ kpi.department.name }}
                </VChip>
                <span
                  v-else
                  class="text-body-2 text-medium-emphasis"
                >
                  -
                </span>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  نوع الحساب
                </p>
                <VChip
                  :color="kpi.calculation_type === 'dynamic' ? 'success' : 'info'"
                  size="small"
                  variant="tonal"
                >
                  {{ getCalculationTypeLabel(kpi.calculation_type) }}
                </VChip>
              </VCol>

              <VCol
                v-if="kpi.calculation_type === 'dynamic' && ruleTypeLabel"
                cols="12"
              >
                <p class="text-body-2 mb-1">
                  مصدر البيانات والمعادلة
                </p>
                <VChip
                  color="secondary"
                  variant="tonal"
                  size="small"
                  class="me-2"
                >
                  {{ ruleTypeLabel }}
                </VChip>
                <span
                  v-if="kpi.calculation_rule?.performance_direction === 'lower_is_better'"
                  class="text-caption text-medium-emphasis"
                >
                  اتجاه الأداء: كلما قلت القيمة كان أفضل
                </span>
                <span
                  v-else-if="kpi.calculation_rule?.performance_direction"
                  class="text-caption text-medium-emphasis"
                >
                  اتجاه الأداء: كلما زادت القيمة كان أفضل
                </span>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  القيمة المستهدفة
                </p>
                <h3 class="text-h5 font-weight-bold">
                  {{ kpi.target_value }} {{ kpi.unit }}
                </h3>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  القيمة الحالية
                </p>
                <h3 class="text-h5 font-weight-bold text-primary">
                  {{ kpi.current_value }} {{ kpi.unit }}
                </h3>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  نسبة الأداء
                </p>
                <div class="d-flex align-center gap-2">
                  <VProgressLinear
                    :model-value="progressBarValue(kpi.performance_percentage)"
                    :color="getPerformanceStatusColor(kpi.performance_status)"
                    height="20"
                  />
                  <span class="text-body-1 font-weight-medium">
                    {{ kpi.performance_percentage }}%
                  </span>
                </div>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  حالة الأداء
                </p>
                <VChip
                  :color="getPerformanceStatusColor(kpi.performance_status)"
                  size="small"
                  variant="tonal"
                >
                  {{ getPerformanceStatusLabel(kpi.performance_status) }}
                </VChip>
              </VCol>

              <VCol cols="12">
                <p class="text-body-2 mb-1">
                  الوصف
                </p>
                <p class="text-body-1">
                  {{ kpi.description || '-' }}
                </p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Periods -->
      <VCol
        v-if="periods && periods.length > 0"
        cols="12"
      >
        <VCard>
          <VCardTitle>المراحل/الفترات الزمنية</VCardTitle>
          <VDivider />
          <VCardText>
            <VExpansionPanels>
              <VExpansionPanel
                v-for="period in periods"
                :key="period.id"
              >
                <VExpansionPanelTitle>
                  <div class="d-flex align-center justify-space-between w-100">
                    <div class="d-flex align-center gap-3">
                      <span class="font-weight-medium">{{ period.name }}</span>
                      <VChip
                        :color="getPerformanceStatusColor(period.performance_status)"
                        size="small"
                        variant="tonal"
                      >
                        {{ getPerformanceStatusLabel(period.performance_status) }}
                      </VChip>
                      <span class="text-body-2 text-medium-emphasis">
                        {{ formatDate(period.start_date) }} - {{ formatDate(period.end_date) }}
                      </span>
                    </div>
                    <div class="d-flex align-center gap-2">
                      <span class="text-body-2">
                        الهدف: {{ period.target_value }} {{ kpi.unit }}
                      </span>
                      <span class="text-body-2 font-weight-medium">
                        الفعلي: {{ period.current_value }} {{ kpi.unit }}
                      </span>
                      <VProgressLinear
                        :model-value="progressBarValue(period.performance_percentage)"
                        :color="getPerformanceStatusColor(period.performance_status)"
                        height="8"
                        class="col-min-100"
                      />
                      <span class="text-body-2">
                        {{ period.performance_percentage }}%
                      </span>
                    </div>
                  </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <VRow>
                    <VCol
                      cols="12"
                      md="4"
                    >
                      <p class="text-body-2 mb-1">
                        القيمة المستهدفة
                      </p>
                      <p class="text-h6">
                        {{ period.target_value }} {{ kpi.unit }}
                      </p>
                    </VCol>
                    <VCol
                      cols="12"
                      md="4"
                    >
                      <p class="text-body-2 mb-1">
                        القيمة الفعلية
                      </p>
                      <p class="text-h6 text-primary">
                        {{ period.current_value }} {{ kpi.unit }}
                      </p>
                    </VCol>
                    <VCol
                      cols="12"
                      md="4"
                    >
                      <p class="text-body-2 mb-1">
                        نسبة الإنجاز
                      </p>
                      <p class="text-h6">
                        {{ period.performance_percentage }}%
                      </p>
                    </VCol>
                  </VRow>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </VCardText>
        </VCard>
      </VCol>

      <!-- KPI Tasks (Manual Tasks) -->
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>المهام المرتبطة</span>
            <VBtn
              v-if="canManage"
              variant="tonal"
              color="primary"
              prepend-icon="tabler-plus"
              @click="showAddTaskDialog = true"
            >
              إضافة مهمة
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VList v-if="kpiTasks && kpiTasks.length > 0">
              <VListItem
                v-for="kpiTask in kpiTasks"
                :key="kpiTask.id"
              >
                <template #prepend>
                  <VCheckbox
                    :model-value="kpiTask.is_completed"
                    :disabled="!canManage"
                    @update:model-value="updateTask(kpiTask, $event)"
                  />
                </template>
                <VListItemTitle>
                  {{ kpiTask.task?.name || kpiTask.task_name || 'مهمة غير محددة' }}
                </VListItemTitle>
                <VListItemSubtitle>
                  <VChip
                    :color="kpiTask.is_completed ? 'success' : 'secondary'"
                    size="x-small"
                    variant="tonal"
                  >
                    {{ kpiTask.is_completed ? 'مكتملة' : 'غير مكتملة' }}
                  </VChip>
                  <span
                    v-if="kpiTask.completed_at"
                    class="ms-2 text-caption"
                  >
                    في: {{ formatDate(kpiTask.completed_at) }}
                  </span>
                </VListItemSubtitle>
                <template #append>
                  <VBtn
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deleteTask(kpiTask.id)"
                  >
                    <VIcon
                      size="20"
                      icon="tabler-trash"
                    />
                  </VBtn>
                </template>
              </VListItem>
            </VList>
            <DsEmptyState
              v-else
              compact
              title="لا مهام مرتبطة"
              description="لم تُربط بعد أي مهام تنفيذ بهذا المؤشر — يمكن ربط المهام من إعدادات المؤشر عند توفر الصلاحية."
              icon="tabler-list-check"
            />
          </VCardText>
        </VCard>
      </VCol>

      <!-- Recent Measurements -->
      <VCol cols="12">
        <VCard>
          <VCardTitle>القياسات الأخيرة</VCardTitle>
          <VDivider />
          <VCardText>
            <VDataTable
              :headers="measurementHeaders"
              :items="measurements"
              item-value="id"
              class="text-no-wrap no-sticky-actions-col"
              dir="rtl"
            >
              <template #item.measured_value="{ item }: { item: any }">
                <span class="text-body-1 font-weight-medium">
                  {{ item.measured_value }} {{ kpi.unit }}
                </span>
              </template>
              <template #item.calculation_method="{ item }: { item: any }">
                <VChip
                  :color="item.calculation_method === 'auto' ? 'success' : 'info'"
                  size="small"
                  variant="tonal"
                >
                  {{ item.calculation_method === 'auto' ? 'تلقائي' : 'يدوي' }}
                </VChip>
              </template>
              <template #item.measured_at="{ item }: { item: any }">
                <span class="text-body-2">
                  {{ formatDateTime(item.measured_at) }}
                </span>
              </template>
              <template #item.creator="{ item }: { item: any }">
                <span class="text-body-2">
                  {{ item.creator?.name || '-' }}
                </span>
              </template>
              <template
                v-if="canManage"
                #item.actions="{ item }: { item: any }"
              >
                <VBtn
                  icon
                  size="small"
                  variant="text"
                  color="error"
                  @click="deleteMeasurement(item.id)"
                >
                  <VIcon
                    icon="tabler-trash"
                    size="20"
                  />
                </VBtn>
              </template>
            </VDataTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Calculate Dialog -->
    <VDialog
      v-model="showCalculateDialog"
      max-width="500"
    >
      <VCard>
        <VCardTitle>حساب قيمة المؤشر</VCardTitle>
        <VDivider />
        <VCardText>
          <AppSelect
            v-model="selectedPeriodId"
            :items="[
              { title: 'القيمة الحالية (جميع الفترات)', value: null },
              ...periods.map(p => ({ title: p.name, value: p.id })),
            ]"
            label="اختر الفترة (اختياري)"
          />
          <p class="text-body-2 text-medium-emphasis mt-4">
            سيتم حساب القيمة بناءً على البيانات الحالية من النظام.
          </p>
        </VCardText>
        <VDivider />
        <VCardActions>
          <VSpacer />
          <VBtn
            variant="text"
            @click="showCalculateDialog = false"
          >
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            @click="calculateKPI"
          >
            حساب
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Manual measurement -->
    <VDialog
      v-model="showMeasurementDialog"
      max-width="520"
    >
      <VCard>
        <VCardTitle>تسجيل قياس يدوي</VCardTitle>
        <VDivider />
        <VCardText>
          <FormFeedbackSummary :inertia-form="measurementForm" />
          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model.number="measurementForm.measured_value"
                label="القيمة *"
                type="number"
                step="any"
                :error-messages="measurementForm.errors.measured_value"
              />
            </VCol>
            <VCol cols="12">
              <AppDateTimePicker
                v-model="measurementForm.measured_at"
                label="تاريخ القياس *"
                :error-messages="measurementForm.errors.measured_at"
              />
            </VCol>
            <VCol cols="12">
              <AppSelect
                v-model="measurementForm.kpi_period_id"
                :items="[
                  { title: 'بدون ربط بفترة', value: null },
                  ...periods.map(p => ({ title: p.name, value: p.id })),
                ]"
                label="الفترة (اختياري)"
                clearable
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="measurementForm.notes"
                label="ملاحظات"
                rows="2"
                :error-messages="measurementForm.errors.notes"
              />
            </VCol>
          </VRow>
        </VCardText>
        <VDivider />
        <VCardActions>
          <VSpacer />
          <VBtn
            variant="text"
            @click="showMeasurementDialog = false"
          >
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            :loading="measurementForm.processing"
            @click="saveMeasurement"
          >
            حفظ
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Add Task Dialog -->
    <VDialog
      v-model="showAddTaskDialog"
      max-width="600"
    >
      <VCard>
        <VCardTitle>إضافة مهمة</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="addTask">
            <FormFeedbackSummary :inertia-form="taskForm" />
            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="taskForm.task_name"
                  label="اسم المهمة"
                  :error-messages="taskForm.errors.task_name"
                />
              </VCol>
              <VCol cols="12">
                <VSwitch
                  v-model="taskForm.is_completed"
                  label="مكتملة"
                  color="success"
                />
              </VCol>
              <VCol
                v-if="taskForm.is_completed"
                cols="12"
              >
                <AppDateTimePicker
                  v-model="taskForm.completed_at"
                  label="تاريخ الإتمام"
                  :error-messages="taskForm.errors.completed_at"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="taskForm.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="taskForm.errors.notes"
                />
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
        <VDivider />
        <VCardActions>
          <VSpacer />
          <VBtn
            variant="text"
            @click="showAddTaskDialog = false"
          >
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            :loading="taskForm.processing"
            @click="addTask"
          >
            إضافة
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
