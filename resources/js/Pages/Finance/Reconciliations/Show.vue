<script setup lang="ts">
import { usePermission } from '@/composables/usePermission'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import BankStatementMatching from '@/components/finance/BankStatementMatching.vue'

const props = defineProps<{
  statement: any
  reconciliation: {
    id: number
    reconciliation_type: string
    reconciliation_date: string
    system_balance: number
    actual_balance: number
    difference: number
    status: string
    notes: string | null
    reconciled_at: string | null
    reconciled_by: {
      name: string
    } | null
  }
}>()
const { t } = useI18n()
const { showConfirm } = useDialog()
const canReconcile = usePermission().hasPermission('finance.reconciliations.create')

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    'Pending': 'warning',
    'Reconciled': 'success',
    'Adjustments Needed': 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    'Pending': 'قيد الانتظار',
    'Reconciled': 'مصالحة',
    'Adjustments Needed': 'يحتاج تعديل',
  }
  return labels[status] || 'غير محدد'
}

function reconcile() {
  showConfirm({ title: 'تأكيد اعتماد التسوية', message: 'هل أنت متأكد من اعتماد هذه التسوية؟', confirmText: 'اعتماد', variant: 'primary' }).then((ok) => {
    if (ok) {
      router.post(`/finance/reconciliations/${props.reconciliation.id}/reconcile`, {}, {
        preserveScroll: true,
      })
    }
  })
}
</script>

<template>
  <Head :title="t('Reconciliation Details')" />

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
                  icon="tabler-adjustments"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  تسوية {{ reconciliation.reconciliation_type }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ formatDate(reconciliation.reconciliation_date) }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                v-if="canReconcile && (reconciliation.status === 'Pending' || reconciliation.status === 'Adjustments Needed')"
                color="success"
                prepend-icon="tabler-check"
                @click="reconcile"
              >
                اعتماد التسوية
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/reconciliations')"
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
            <!-- Reconciliation Status -->
            <div class="mb-6">
              <VChip
                :color="getStatusColor(reconciliation.status)"
                size="large"
                label
              >
                {{ getStatusLabel(reconciliation.status) }}
              </VChip>
            </div>

            <!-- Reconciliation Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات التسوية
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>نوع التسوية:</strong> {{ reconciliation.reconciliation_type }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ التسوية:</strong> {{ formatDate(reconciliation.reconciliation_date) }}
                    </div>
                    <div
                      v-if="reconciliation.reconciled_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الاعتماد:</strong> {{ formatDateTime(reconciliation.reconciled_at) }}
                    </div>
                    <div
                      v-if="reconciliation.reconciled_by"
                      class="mb-2"
                    >
                      <strong>اعتمدها:</strong> {{ reconciliation.reconciled_by.name }}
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
                    الأرصدة
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>الرصيد النظامي:</strong>
                      <span class="font-weight-medium">
                        {{ formatCurrency(reconciliation.system_balance) }}
                      </span>
                    </div>
                    <div class="mb-2">
                      <strong>الرصيد الفعلي:</strong>
                      <span class="font-weight-medium">
                        {{ formatCurrency(reconciliation.actual_balance) }}
                      </span>
                    </div>
                    <VDivider class="my-2" />
                    <div class="mb-2">
                      <strong>الفرق:</strong>
                      <span
                        class="font-weight-bold text-h6"
                        :class="Math.abs(reconciliation.difference) > 0.01 ? 'text-error' : 'text-success'"
                      >
                        {{ formatCurrency(reconciliation.difference) }}
                      </span>
                    </div>
                    <VAlert
                      v-if="Math.abs(reconciliation.difference) > 0.01"
                      type="warning"
                      variant="tonal"
                      class="mt-2"
                    >
                      يوجد فرق بين الرصيدين! قد تحتاج إلى تعديل
                    </VAlert>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <BankStatementMatching
              v-if="statement"
              :reconciliation-id="reconciliation.id"
              :editable="canReconcile && reconciliation.status !== 'Reconciled'"
              :statement="statement"
              class="mb-4"
            />

            <!-- Notes -->
            <VRow
              v-if="reconciliation.notes"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات
                  </VCardTitle>
                  <VCardText>
                    {{ reconciliation.notes }}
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
