<script setup lang="ts">
import { expenseCategoryLabel } from '@/utils/financeLabels'
import { Head, router } from '@inertiajs/vue3'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  expense: {
    id: number
    expense_number: string
    category: string
    description: string
    amount: number
    currency: string
    exchange_rate: number
    status: string
    status_label: string
    expense_date: string
    receipt_number: string | null
    receipt_file: string | null
    notes: string | null
    approved_at: string | null
    rejected_at: string | null
    rejection_reason: string | null
    paid_at: string | null
    account_name: string | null
    project_name: string | null
    cost_center_name: string | null
    analysis_label: string | null
    payment_method_label: string | null
    supplier_name: string | null
    bank_account_name: string | null
    created_at: string
    created_at_formatted: string
  }
}>()

const { showConfirmDelete } = useDialog()

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    pending: 'warning',
    approved: 'info',
    paid: 'success',
    rejected: 'error',
  }
  return colors[status] || 'default'
}

async function deleteExpense() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المصروف؟')) {
    router.delete(`/finance/expenses/${props.expense.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/expenses')
      },
    })
  }
}
</script>

<template>
  <Head :title="`مصروف ${expense.expense_number}`" />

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
                  icon="tabler-cash"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ expense.expense_number }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ expenseCategoryLabel(expense.category) }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/expenses/${expense.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                @click="deleteExpense"
              >
                حذف
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/expenses')"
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
                :color="getStatusColor(expense.status)"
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
                      <strong>الفئة:</strong> {{ expenseCategoryLabel(expense.category) }}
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
                    <div class="mb-2">
                      <strong>الحساب:</strong> {{ expense.account_name || '—' }}
                    </div>
                    <div class="mb-2">
                      <strong>التحليل:</strong> {{ expense.analysis_label || '—' }}
                    </div>
                    <div class="mb-2">
                      <strong>المشروع:</strong> {{ expense.project_name || '—' }}
                    </div>
                    <div class="mb-2">
                      <strong>مركز التكلفة:</strong> {{ expense.cost_center_name || '—' }}
                    </div>
                    <div class="mb-2">
                      <strong>طريقة الدفع:</strong> {{ expense.payment_method_label || '—' }}
                    </div>
                    <div
                      v-if="expense.supplier_name"
                      class="mb-2"
                    >
                      <strong>المورد:</strong> {{ expense.supplier_name }}
                    </div>
                    <div class="mb-2">
                      <strong>الحساب البنكي:</strong> {{ expense.bank_account_name || '—' }}
                    </div>
                    <div
                      v-if="expense.receipt_number"
                      class="mb-2"
                    >
                      <strong>رقم الإيصال:</strong> {{ expense.receipt_number }}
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
                      <strong>تاريخ الإنشاء:</strong> {{ formatDate(expense.created_at) }}
                    </div>
                    <div
                      v-if="expense.approved_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الموافقة:</strong> {{ formatDateTime(expense.approved_at) }}
                    </div>
                    <div
                      v-if="expense.rejected_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الرفض:</strong> {{ formatDateTime(expense.rejected_at) }}
                    </div>
                    <div
                      v-if="expense.rejection_reason"
                      class="mb-2"
                    >
                      <strong>سبب الرفض:</strong> {{ expense.rejection_reason }}
                    </div>
                    <div
                      v-if="expense.paid_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الدفع:</strong> {{ formatDateTime(expense.paid_at) }}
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
                      :href="`/storage/${expense.receipt_file}`"
                      target="_blank"
                    >
                      تحميل ملف الإيصال
                    </VBtn>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Notes -->
            <VRow
              v-if="expense.notes"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات
                  </VCardTitle>
                  <VCardText>
                    {{ expense.notes }}
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
