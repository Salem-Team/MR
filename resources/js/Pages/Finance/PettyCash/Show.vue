<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  expense: {
    id: number
    expense_number: string
    expense_date: string
    description: string
    amount: number
    currency: string
    exchange_rate: number
    employee_name: string
    category: string | null
    payment_method?: string | null
    category_label: string | null
    receipt_notes: string | null
    receipt_file: string | null
    receipt_file_url: string | null
    status: string
    status_label: string
    status_color: string
    creator: string | null
    approver: string | null
    approved_at: string | null
    reimbursed_by: string | null
    reimbursed_at: string | null
    rejection_reason: string | null
    created_at: string
    updated_at: string
  }
  can: { approve: boolean; reimburse: boolean }
}>()

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

const { showConfirmDelete, showConfirm, showAlert } = useDialog()

const processing = ref(false)
const rejectDialog = ref(false)
const rejectionReason = ref('')

function act(action: 'approve' | 'reject' | 'reimburse', data: Record<string, string> = {}) {
  router.post(`/finance/petty-cash/${props.expense.id}/${action}`, data, {
    preserveScroll: true,
    onStart: () => (processing.value = true),
    onFinish: () => (processing.value = false),
    onSuccess: () => (rejectDialog.value = false),
    // خطأ القيد (ledger) يعرضه FlashToast
    onError: ({ ledger, ...rest }) => {
      if (Object.keys(rest).length)
        showAlert(Object.values(rest).join(' '), 'error')
    },
  })
}

async function confirmAct(action: 'approve' | 'reimburse', message: string) {
  if (await showConfirm(message))
    act(action)
}

async function deleteExpense() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المصروف؟')) {
    router.delete(`/finance/petty-cash/${props.expense.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/petty-cash')
      },
    })
  }
}
</script>

<template>
  <Head :title="`نثرية ${expense.expense_number}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <div class="d-flex align-center gap-4">
              <VAvatar
                color="primary"
                size="56"
              >
                <VIcon
                  icon="tabler-wallet"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ expense.expense_number }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ expense.employee_name }}
                </p>
              </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <VBtn
                v-if="expense.status === 'pending' && can.approve"
                color="success"
                prepend-icon="tabler-check"
                :loading="processing"
                @click="confirmAct('approve', 'اعتماد هذا المصروف؟')"
              >
                اعتماد
              </VBtn>
              <VBtn
                v-if="expense.status === 'pending' && can.approve"
                color="error"
                variant="outlined"
                prepend-icon="tabler-x"
                :disabled="processing"
                @click="rejectDialog = true"
              >
                رفض
              </VBtn>
              <VBtn
                v-if="expense.status === 'approved' && can.reimburse"
                color="success"
                prepend-icon="tabler-cash"
                :loading="processing"
                @click="confirmAct('reimburse', 'صرف هذا المصروف وتسجيل قيده المحاسبي؟')"
              >
                صرف
              </VBtn>
              <VBtn
                v-if="expense.status === 'pending'"
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/petty-cash/${expense.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="expense.status === 'pending'"
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                @click="deleteExpense"
              >
                حذف
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/petty-cash')"
              >
                <VIcon
                  icon="tabler-arrow-right"
                  start
                />
                رجوع
              </VBtn>
            </div>
          </VCardTitle>

          <VDivider />

          <VCardText>
            <!-- Expense Status -->
            <div class="mb-6">
              <VChip
                :color="expense.status_color"
                size="large"
                label
              >
                {{ expense.status_label }}
              </VChip>
            </div>

            <!-- Expense Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات المصروف
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>رقم المصروف:</strong> {{ expense.expense_number }}
                    </div>
                    <div class="mb-2">
                      <strong>الموظف:</strong> {{ expense.employee_name }}
                    </div>
                    <div class="mb-2">
                      <strong>الفئة:</strong> {{ expense.category_label || expense.category || '-' }}
                    </div>
                    <div class="mb-2">
                      <strong>المبلغ:</strong>
                      <span class="font-weight-bold text-h6">
                        {{ formatCurrency(expense.amount, expense.currency) }}
                      </span>
                    </div>
                    <div class="mb-2">
                      <strong>العملة:</strong> {{ expense.currency }}
                    </div>
                    <div v-if="expense.currency !== 'EGP'" class="mb-2">
                      <strong>سعر الصرف:</strong> {{ expense.exchange_rate }} (المعادل {{ formatCurrency(expense.amount * expense.exchange_rate, 'EGP') }})
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ المصروف:</strong> {{ formatDate(expense.expense_date) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات إضافية
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>أنشأه:</strong> {{ expense.creator || '-' }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ الإنشاء:</strong> {{ formatDateTime(expense.created_at) }}
                    </div>
                    <div
                      v-if="expense.approver"
                      class="mb-2"
                    >
                      <strong>اعتمده:</strong> {{ expense.approver }}
                    </div>
                    <div
                      v-if="expense.approved_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الموافقة:</strong> {{ formatDateTime(expense.approved_at) }}
                    </div>
                    <div
                      v-if="expense.reimbursed_by"
                      class="mb-2"
                    >
                      <strong>سددها:</strong> {{ expense.reimbursed_by }}
                    </div>
                    <div
                      v-if="expense.reimbursed_at"
                      class="mb-2"
                    >
                      <strong>تاريخ السداد:</strong> {{ formatDateTime(expense.reimbursed_at) }}
                    </div>
                    <div
                      v-if="expense.rejection_reason"
                      class="mb-2"
                    >
                      <strong>سبب الرفض:</strong> {{ expense.rejection_reason }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Description -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    الوصف
                  </VCardTitle>
                  <VCardText>
                    {{ expense.description }}
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Receipt File -->
            <VRow
              v-if="expense.receipt_file"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملف الإيصال
                  </VCardTitle>
                  <VCardText>
                    <VBtn
                      color="primary"
                      prepend-icon="tabler-download"
                      :href="expense.receipt_file_url"
                      target="_blank"
                    >
                      تحميل ملف الإيصال
                    </VBtn>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VRow>
              <VCol cols="12" md="6">
                <span class="text-caption text-medium-emphasis d-block mb-1">طريقة الدفع</span>
                <p class="text-body-1">{{ paymentMethodLabel(expense.payment_method) }}</p>
              </VCol>
            </VRow>

            <!-- Receipt Notes -->
            <VRow
              v-if="expense.receipt_notes"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات الإيصال
                  </VCardTitle>
                  <VCardText>
                    {{ expense.receipt_notes }}
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="rejectDialog" max-width="480">
      <VCard title="رفض المصروف">
        <VCardText>
          <VTextarea v-model="rejectionReason" label="سبب الرفض *" maxlength="500" rows="3" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="rejectDialog = false">
            إلغاء
          </VBtn>
          <VBtn
            color="error"
            variant="flat"
            :disabled="!rejectionReason.trim()"
            :loading="processing"
            @click="act('reject', { rejection_reason: rejectionReason })"
          >
            رفض
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
