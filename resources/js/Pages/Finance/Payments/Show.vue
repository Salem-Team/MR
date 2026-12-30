<script setup lang="ts">
import { usePermission } from '@/composables/usePermission'
import { Head, Link, router } from '@inertiajs/vue3'
import { useLayoutConfigStore } from '@layouts/stores/config'
import { ContentWidth } from '@layouts/enums'
import { onMounted, onUnmounted } from 'vue'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  payment: {
    id: number
    payment_number: string
    client_id: number | null
    client_name: string
    invoice_id: number | null
    invoice_number: string | null
    is_advance: boolean
    account_name: string | null
    amount: number
    currency: string
    exchange_rate: number
    payment_method: string
    payment_method_label: string
    custody_code?: string | null
    status: string
    status_label: string
    payment_date: string
    reference_number: string | null
    transaction_id: string | null
    description: string | null
    notes: string | null
    processed_at: string | null
    created_at: string
    created_at_formatted: string
  }
}>()
const layoutStore = useLayoutConfigStore()
const { showConfirmDelete } = useDialog()
const { hasPermission } = usePermission()
const originalContentWidth = layoutStore.appContentWidth

onMounted(() => {
  layoutStore.appContentWidth = ContentWidth.Fluid
})

onUnmounted(() => {
  layoutStore.appContentWidth = originalContentWidth
})

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    processing: 'info',
    completed: 'success',
    failed: 'error',
    cancelled: 'default',
    refunded: 'secondary',
  }
  return colors[status] || 'default'
}

async function deletePayment() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الدفعة؟')) {
    router.delete(`/finance/payments/${props.payment.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/payments')
      },
    })
  }
}
</script>

<template>
  <Head :title="`دفعة ${payment.payment_number}`" />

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
                  icon="tabler-currency-dollar"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ payment.payment_number }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ payment.client_name }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                v-if="hasPermission('finance.payments.edit')"
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/payments/${payment.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="hasPermission('finance.payments.delete')"
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                @click="deletePayment"
              >
                حذف
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/payments')"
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
            <!-- Payment Status -->
            <div class="mb-6">
              <VChip
                :color="getStatusColor(payment.status)"
                size="large"
                label
              >
                {{ payment.status_label }}
              </VChip>
            </div>

            <!-- Payment Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات الدفعة
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>رقم الدفعة:</strong> {{ payment.payment_number }}
                    </div>
                    <div class="mb-2">
                      <strong>المبلغ:</strong>
                      <span class="font-weight-bold text-h6">
                        {{ formatCurrency(payment.amount, payment.currency) }}
                      </span>
                    </div>
                    <div class="mb-2">
                      <strong>العملة:</strong> {{ payment.currency }}
                    </div>
                    <div v-if="payment.currency !== 'EGP'" class="mb-2">
                      <strong>سعر الصرف:</strong> {{ payment.exchange_rate }} (المعادل {{ formatCurrency(payment.amount * payment.exchange_rate, 'EGP') }})
                    </div>
                    <div class="mb-2">
                      <strong>طريقة الدفع:</strong> {{ payment.payment_method_label }}<span v-if="payment.custody_code"> ({{ payment.custody_code }})</span>
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ الدفع:</strong> {{ formatDate(payment.payment_date) }}
                    </div>
                    <div
                      v-if="payment.processed_at"
                      class="mb-2"
                    >
                      <strong>تاريخ المعالجة:</strong> {{ formatDateTime(payment.processed_at) }}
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
                    معلومات العميل
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>اسم العميل:</strong> {{ payment.client_name }}
                    </div>
                    <div
                      v-if="payment.invoice_id"
                      class="mb-2"
                    >
                      <strong>الفاتورة:</strong>
                      <Link
                        :href="`/finance/invoices/${payment.invoice_id}`"
                        class="text-primary"
                      >
                        {{ payment.invoice_number }}
                      </Link>
                    </div>
                    <div
                      v-if="payment.is_advance || payment.account_name"
                      class="mb-2"
                    >
                      <strong>الحساب المقابل:</strong> {{ payment.account_name || 'دفعة مقدمة من العميل' }}
                    </div>
                    <div
                      v-if="payment.reference_number"
                      class="mb-2"
                    >
                      <strong>رقم المرجع:</strong> {{ payment.reference_number }}
                    </div>
                    <div
                      v-if="payment.transaction_id"
                      class="mb-2"
                    >
                      <strong>رقم المعاملة:</strong> {{ payment.transaction_id }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ الإنشاء:</strong> {{ formatDate(payment.created_at) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Additional Information -->
            <VRow
              v-if="payment.description || payment.notes"
            >
              <VCol
                v-if="payment.description"
                cols="12"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    الوصف
                  </VCardTitle>
                  <VCardText>
                    {{ payment.description }}
                  </VCardText>
                </VCard>
              </VCol>

              <VCol
                v-if="payment.notes"
                cols="12"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات
                  </VCardTitle>
                  <VCardText>
                    {{ payment.notes }}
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
