<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

import { computed, ref } from 'vue'
import axios from 'axios'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  salary: {
    id: number
    user_id: number
    user: { id: number; name: string; employee_code: string | null; avatar_url?: string }
    year: number
    month: number
    base_salary: number
    bonuses: number
    deductions: number
    overtime: number
    net_salary: number
    status: string
    notes: string | null
    payment_method?: string | null
    breakdown: Array<{ key: string; label?: string; value: number; type: 'income' | 'deduction' }> | null
  }
}>()

const form = useForm({
  base_salary: props.salary.base_salary,
  bonuses: props.salary.bonuses,
  deductions: props.salary.deductions,
  overtime: props.salary.overtime,
  notes: props.salary.notes || '',
  payment_method: (props.salary.payment_method ?? null) as string | null,
  bank_account_id: (props.salary.bank_account_id ?? null) as number | null,
  breakdown: (props.salary.breakdown || []).map(b => ({
    key: (b as any).label || b.key,
    value: b.value,
    type: b.type,
  })) as Array<{ key: string; value: number; type: 'income' | 'deduction' }>,
  change_reason: '',
})

const loadingPreview = ref(false)
const previewError = ref('')

async function reloadFromSchema() {
  previewError.value = ''
  loadingPreview.value = true
  try {
    const { data } = await axios.post('/hr/salaries/calculate-preview', {
      user_id: props.salary.user_id,
      year: props.salary.year,
      month: props.salary.month,
    })
    form.base_salary = data.base_salary ?? 0
    form.bonuses = data.bonuses ?? 0
    form.overtime = data.overtime ?? 0
    form.deductions = data.total_deductions ?? 0
    form.breakdown = (data.breakdown || []).map((b: { key: string; label?: string; value: number; type: string }) => ({
      key: b.label || b.key,
      value: b.value,
      type: (b.type === 'deduction' ? 'deduction' : 'income') as 'income' | 'deduction',
    }))
  }
  catch (e: any) {
    previewError.value = e?.response?.data?.error || e?.message || 'فشل تحميل المعاينة'
  }
  finally {
    loadingPreview.value = false
  }
}

const monthOptions = [
  { title: 'يناير', value: 1 },
  { title: 'فبراير', value: 2 },
  { title: 'مارس', value: 3 },
  { title: 'أبريل', value: 4 },
  { title: 'مايو', value: 5 },
  { title: 'يونيو', value: 6 },
  { title: 'يوليو', value: 7 },
  { title: 'أغسطس', value: 8 },
  { title: 'سبتمبر', value: 9 },
  { title: 'أكتوبر', value: 10 },
  { title: 'نوفمبر', value: 11 },
  { title: 'ديسمبر', value: 12 },
]

const breakdownTypeOptions = [
  { title: 'إضافة', value: 'income' },
  { title: 'خصم', value: 'deduction' },
]

const netSalary = computed(() => {
  const base = form.base_salary || 0
  const bonuses = form.bonuses || 0
  const overtime = form.overtime || 0
  const deductions = form.deductions || 0

  const breakdownIncome = form.breakdown
    .filter(item => item.type === 'income')
    .reduce((sum, item) => sum + (Number.parseFloat(String(item.value)) || 0), 0)

  const breakdownDeductions = form.breakdown
    .filter(item => item.type === 'deduction')
    .reduce((sum, item) => sum + (Number.parseFloat(String(item.value)) || 0), 0)

  // الخصومات إجمالي يشمل بنود الخصم
  return Math.max(0, base + bonuses + overtime + breakdownIncome - Math.max(deductions, breakdownDeductions))
})

function addBreakdownItem() {
  form.breakdown.push({
    key: '',
    value: 0,
    type: 'income',
  })
}

function removeBreakdownItem(index: number) {
  form.breakdown.splice(index, 1)
}

function submit() {
  form.put(`/hr/salaries/${props.salary.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/hr/salaries/${props.salary.id}`)
    },
  })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}
</script>

<template>
  <Head title="تعديل الراتب" />

  <div class="enterprise-dashboard" dir="rtl">
    <!-- Hero Section -->
    <div class="dashboard-hero mb-6">
      <div class="hero-mesh" />
      <div class="hero-content">
        <div class="d-flex flex-column flex-md-row justify-space-between align-md-center gap-4">
          <div class="greeting-zone">
            <div class="d-flex align-center gap-3 mb-2">
              <VAvatar size="48" class="glass-avatar">
                <VImg v-if="salary.user.avatar_url" :src="salary.user.avatar_url" />
                <span v-else class="text-h6 font-weight-bold">{{ salary.user.name.charAt(0) }}</span>
              </VAvatar>
              <div>
                <h1 class="text-h4 font-weight-bold mb-0">
                  تعديل راتب {{ salary.user.name }}
                </h1>
                <div class="d-flex align-center gap-2 mt-1">
                  <span class="text-body-2 opacity-80">
                    {{ monthOptions.find(m => m.value === salary.month)?.title }} {{ salary.year }}
                  </span>
                  <span v-if="salary.user.employee_code" class="text-caption opacity-60 font-family-monospace">
                    | {{ salary.user.employee_code }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div class="quick-access">
            <VBtn
              variant="flat"
              class="glass-btn-compact"
              @click="router.visit(`/hr/salaries/${salary.id}`)"
            >
              <VIcon icon="tabler-arrow-back-up" start size="16" />
              إلغاء
            </VBtn>
          </div>
        </div>
      </div>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <!-- Main Form Card -->
        <VCol cols="12" md="8">
          <VCard class="glass-morph mb-6" elevation="0">
            <VCardItem class="pb-2">
              <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-edit" size="20" color="primary" />
                تعديل البيانات الأساسية
              </VCardTitle>
            </VCardItem>
            <VDivider class="mx-4 my-2 opacity-20" />
            <VCardText>
              <VAlert
                v-if="previewError"
                type="error"
                variant="tonal"
                closable
                class="mb-4"
              >
                {{ previewError }}
              </VAlert>
              <VBtn
                type="button"
                variant="tonal"
                color="primary"
                class="mb-4"
                :loading="loadingPreview"
                prepend-icon="tabler-calculator"
                @click="reloadFromSchema"
              >
                إعادة حساب من السكيما (حضور، إجازات، سلف، تأخير)
              </VBtn>
              <span v-if="form.use_calculation_from_schema" class="text-success text-body-2 ms-3">
                <VIcon icon="tabler-check" size="18" /> تم تعبئة الحقول من السكيما
              </span>
              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model.number="form.base_salary"
                    label="الراتب الأساسي *"
                    type="number"
                    required
                    min="0"
                    :error-messages="form.errors.base_salary"
                    density="comfortable"
                    class="enterprise-input"
                  >
                    <template #prepend-inner>
                      <VIcon icon="tabler-cash" size="20" color="medium-emphasis" />
                    </template>
                  </AppTextField>
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model.number="form.bonuses"
                    label="المكافآت"
                    type="number"
                    min="0"
                    :error-messages="form.errors.bonuses"
                    density="comfortable"
                    class="enterprise-input"
                  >
                    <template #prepend-inner>
                      <VIcon icon="tabler-gift" size="20" color="success" />
                    </template>
                  </AppTextField>
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model.number="form.overtime"
                    label="ساعات إضافية"
                    type="number"
                    min="0"
                    :error-messages="form.errors.overtime"
                    density="comfortable"
                    class="enterprise-input"
                  >
                    <template #prepend-inner>
                      <VIcon icon="tabler-clock-plus" size="20" color="success" />
                    </template>
                  </AppTextField>
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model.number="form.deductions"
                    label="الخصومات"
                    type="number"
                    min="0"
                    :error-messages="form.errors.deductions"
                    density="comfortable"
                    class="enterprise-input"
                  >
                    <template #prepend-inner>
                      <VIcon icon="tabler-cut" size="20" color="error" />
                    </template>
                  </AppTextField>
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <!-- Breakdown Section -->
          <VCard class="glass-morph mb-6" elevation="0">
            <VCardItem class="pb-2">
              <div class="d-flex align-center justify-space-between w-100">
                <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
                  <VIcon icon="tabler-list-details" size="20" color="info" />
                  تقسيم تفصيلي
                </VCardTitle>
                <VBtn
                  variant="tonal"
                  color="primary"
                  size="small"
                  prepend-icon="tabler-plus"
                  @click="addBreakdownItem"
                >
                  إضافة عنصر
                </VBtn>
              </div>
            </VCardItem>
            <VDivider class="mx-4 my-2 opacity-20" />

            <VCardText>
              <div v-if="form.breakdown.length > 0" class="d-flex flex-column gap-3">
                <div
                  v-for="(item, index) in form.breakdown"
                  :key="index"
                  class="breakdown-item pa-3 rounded border-dashed bg-background-transparent"
                >
                  <VRow class="align-center" no-gutters>
                    <VCol cols="12" md="4" class="px-2 mb-2 mb-md-0">
                      <AppTextField
                        v-model="item.key"
                        label="الوصف *"
                        placeholder="مثال: بدل سكن"
                        required
                        density="compact"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="3" class="px-2 mb-2 mb-md-0">
                      <AppTextField
                        v-model.number="item.value"
                        label="القيمة *"
                        type="number"
                        required
                        min="0"
                        density="compact"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="3" class="px-2 mb-2 mb-md-0">
                      <AppSelect
                        v-model="item.type"
                        :items="breakdownTypeOptions"
                        label="النوع"
                        required
                        density="compact"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2" class="d-flex justify-end px-2">
                      <VBtn
                        icon
                        size="small"
                        color="error"
                        variant="text"
                        @click="removeBreakdownItem(index)"
                      >
                        <VIcon size="20" icon="tabler-trash" />
                      </VBtn>
                    </VCol>
                  </VRow>
                </div>
              </div>

              <VAlert
                v-else
                type="info"
                variant="tonal"
                class="mt-2"
                density="compact"
              >
                لا توجد عناصر إضافية. اضغط "إضافة عنصر" لتسجيل بدلات أو خصومات أخرى.
              </VAlert>
            </VCardText>
          </VCard>

          <!-- Notes Section -->
          <VCard class="glass-morph" elevation="0">
            <VCardItem class="pb-2">
              <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-notes" size="20" />
                ملاحظات
              </VCardTitle>
            </VCardItem>
            <VDivider class="mx-4 my-2 opacity-20" />
            <VCardText>
              <PaymentMethodSelect
                v-model="form.payment_method"
                basic
                v-model:bank-account-id="form.bank_account_id"
                :bank-error-messages="form.errors.bank_account_id"
                class="mb-4"
                clearable
                :error-messages="form.errors.payment_method"
              />
              <AppTextField
                v-model="form.change_reason"
                label="سبب التعديل"
                placeholder="يظهر في سجل تعديلات الراتب"
                class="mb-3"
                :error-messages="form.errors.change_reason"
              />
              <AppTextarea
                v-model="form.notes"
                label="ملاحظات إضافية"
                rows="3"
                auto-grow
                :error-messages="form.errors.notes"
                class="enterprise-input"
              />
            </VCardText>
          </VCard>
        </VCol>

        <!-- Summary Sidebar -->
        <VCol cols="12" md="4">
          <VCard class="glass-morph sticky-card" elevation="0">
            <VCardItem class="pb-2 bg-primary-transparent">
              <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2 text-primary">
                <VIcon icon="tabler-calculator" size="20" />
                ملخص الراتب
              </VCardTitle>
            </VCardItem>
            <VDivider class="opacity-20" />
            <VCardText class="pt-4">
              <div class="d-flex flex-column gap-3">
                <!-- Summary Items -->
                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2 text-medium-emphasis">الأساسي</span>
                  <span class="text-body-1 font-weight-medium">{{ formatCurrency(form.base_salary || 0) }}</span>
                </div>

                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2 text-medium-emphasis">المكافآت</span>
                  <span class="text-body-1 font-weight-medium text-success">+{{ formatCurrency(form.bonuses || 0) }}</span>
                </div>

                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2 text-medium-emphasis">ساعات إضافية</span>
                  <span class="text-body-1 font-weight-medium text-success">+{{ formatCurrency(form.overtime || 0) }}</span>
                </div>

                <template v-for="(item, index) in form.breakdown.filter(i => i.type === 'income')" :key="`inc-${index}`">
                  <div class="d-flex align-center justify-space-between">
                    <span class="text-body-2 text-medium-emphasis">{{ item.key || 'إضافة' }}</span>
                    <span class="text-body-1 font-weight-medium text-success">+{{ formatCurrency(item.value || 0) }}</span>
                  </div>
                </template>

                <VDivider class="my-1 border-dashed" />

                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2 text-medium-emphasis">الخصومات</span>
                  <span class="text-body-1 font-weight-medium text-error">-{{ formatCurrency(form.deductions || 0) }}</span>
                </div>

                <template v-for="(item, index) in form.breakdown.filter(i => i.type === 'deduction')" :key="`ded-${index}`">
                  <div class="d-flex align-center justify-space-between">
                    <span class="text-body-2 text-medium-emphasis">{{ item.key || 'خصم' }}</span>
                    <span class="text-body-1 font-weight-medium text-error">-{{ formatCurrency(item.value || 0) }}</span>
                  </div>
                </template>

                <VDivider class="my-2 border-opacity-50" />

                <div class="d-flex align-center justify-space-between py-2 bg-background-transparent rounded px-2">
                  <span class="text-h6 font-weight-bold">الصافي</span>
                  <span class="text-h5 font-weight-black text-primary">{{ formatCurrency(netSalary) }}</span>
                </div>
              </div>

              <div class="d-flex flex-column gap-3 mt-6">
                <VBtn
                  block
                  size="large"
                  color="primary"
                  type="submit"
                  :loading="form.processing"
                  class="enterprise-btn-primary"
                >
                  <VIcon start icon="tabler-device-floppy" />
                  حفظ التعديلات
                </VBtn>
                <VBtn
                  block
                  variant="tonal"
                  color="secondary"
                  @click="router.visit(`/hr/salaries/${salary.id}`)"
                >
                  إلغاء
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background-color: transparent;
  min-height: 100vh;

  // Hero Section
  .dashboard-hero {
    position: relative;
    padding: 32px 40px;
    border-radius: 20px;
    background: var(--ds-background);
    border: 1px solid rgba(var(--v-theme-on-surface), 0.05);
    overflow: hidden;
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.3);

    .hero-mesh {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background:
        radial-gradient(circle at 10% 20%, rgba(var(--brand-primary-rgb), 0.15) 0%, transparent 40%),
        radial-gradient(circle at 90% 80%, rgba(16, 185, 129, 0.1) 0%, transparent 40%);
      opacity: 0.8;
      pointer-events: none;
    }
    .hero-content { position: relative; z-index: 2; }

     .glass-avatar {
      border: 2px solid rgba(var(--v-theme-on-surface), 0.2);
      background: rgba(var(--v-theme-on-surface), 0.1);
    }

    .glass-btn-compact {
      background: rgba(var(--v-theme-on-surface), 0.1);
      color: #fff;
      border: 1px solid rgba(var(--v-theme-on-surface), 0.2);
      backdrop-filter: blur(4px);
      transition: all 0.2s ease;

      &:hover {
        background: rgba(var(--v-theme-on-surface), 0.2);
        transform: translateY(-1px);
      }
    }
  }

  // Cards & Glassmorphism
  .glass-morph {
    background: rgb(var(--v-theme-surface)) !important;
    backdrop-filter: blur(12px);
    border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
    border-radius: 16px !important;
  }

  .sticky-card {
    position: sticky;
    top: 24px;
  }

  .bg-primary-transparent { background: rgba(var(--brand-primary-rgb), 0.1); }
  .bg-background-transparent { background: rgba(var(--v-theme-on-surface), 0.03); }

  .border-dashed { border: 1px dashed rgba(var(--v-theme-on-surface), 0.15) !important; }

  .enterprise-btn-primary {
      box-shadow: 0 4px 12px rgba(var(--brand-primary-rgb), 0.4);
      font-weight: 700;
  }

  // Input Styling Tweaks for Dark Theme compatibility if needed
  :deep(.v-field__outline__start),
  :deep(.v-field__outline__end),
  :deep(.v-field__outline__notch) {
     border-color: rgba(var(--v-theme-on-surface), 0.15) !important;
  }
}
</style>
