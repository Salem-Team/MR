<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { router } from '@inertiajs/vue3'
import { safeRoute } from '@/utils/route'
import { navigateExportUrl } from '@/utils/listExport'
import { useDashboardStore } from '@/stores/dashboardStore'

const props = defineProps<{
  transactions?: Array<{
    id: number
    amount: number
    client_name: string
    invoice_number: string
    payment_date: string
    status: string
    payment_method: string
    reference_number?: string
  }>
}>()
const { t } = useI18n()
const dashboardStore = useDashboardStore()

function resolveStatus(status: string) {
  const statusMap: Record<string, string> = {
    completed: 'success',
    pending: 'secondary',
    processing: 'info',
    failed: 'error',
    cancelled: 'error',
    refunded: 'warning',
  }
  return statusMap[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const statusMap: Record<string, string> = {
    completed: t('hr.shifts.status.active'),
    pending: t('Pending'),
    processing: t('Processing'),
    failed: t('Failed'),
  }
  return statusMap[status] || 'غير محدد'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
  }).format(amount)
}

const moreList = [
  { title: t('Refresh'), value: 'refresh' },
  { title: t('Download'), value: 'download' },
  { title: t('ViewAll'), value: 'view_all' },
]

function handleMenuSelect(action: string) {
  const start = dashboardStore.startDate
  const end = dashboardStore.endDate

  if (action === 'refresh') {
    const s = typeof start === 'string' ? start.trim() : ''
    const e = typeof end === 'string' ? end.trim() : ''
    router.visit(safeRoute('dashboard'), {
      data: s && e ? { start: s, end: e } : undefined,
      preserveScroll: true,
      preserveState: true,
      only: [
        'recentTransactions',
        'weeklyOrders',
        'activityTimeline',
        'totalRevenue',
        'revenueChange',
      ],
    })
  }

  if (action === 'download')
    navigateExportUrl(safeRoute('finance.reports.export', { reportType: 'cash-flow' }))

  if (action === 'view_all')
    router.visit(safeRoute('finance.payments.index'))
}
</script>

<template>
  <VCard
    class="glass-morph h-100 d-flex flex-column overflow-hidden card-hover"
    elevation="4"
  >
    <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
      <VAvatar color="primary" variant="tonal" rounded="lg" size="38" class="icon-pulse">
        <VIcon icon="tabler-receipt-2" size="22" />
      </VAvatar>
      <div class="d-flex flex-column ms-1">
        <span class="font-weight-bold letter-spacing-tight line-height-1 mb-1">{{ t('dashboard.recentTransactions') }}</span>
        <span class="text-caption font-weight-medium crm-muted-line">{{ t('dashboard.recentTransactionsTitle') }}</span>
      </div>
      <VSpacer />
      <div class="me-n2">
        <MoreBtn
          size="small"
          :menu-list="moreList"
          @select="handleMenuSelect"
        />
      </div>
    </VCardTitle>

    <VDivider />

    <div
      v-if="props.transactions && props.transactions.length > 0"
      class="flex-grow-1 overflow-auto custom-scrollbar"
    >
      <VTable
        class="text-no-wrap data-table-enhanced"
        hover
      >
        <thead>
          <tr>
            <th class="text-uppercase text-caption font-weight-black color-primary">
              {{ t('dashboard.transactionHeaders.client') }}
            </th>
            <th class="text-uppercase text-caption font-weight-black color-primary">
              {{ t('dashboard.transactionHeaders.date') }}
            </th>
            <th class="text-uppercase text-caption font-weight-black color-primary text-center">
              {{ t('dashboard.transactionHeaders.status') }}
            </th>
            <th class="text-uppercase text-caption font-weight-black color-primary text-end">
              {{ t('dashboard.transactionHeaders.amount') }}
            </th>
          </tr>
        </thead>

        <tbody>
          <tr
            v-for="transaction in props.transactions"
            :key="transaction.id"
            class="transaction-row transition-all"
          >
            <td>
              <div class="d-flex align-center gap-3 py-3">
                <VAvatar size="40" color="primary" variant="tonal" class="rounded-lg avatar-glow">
                  <span class="text-body-2 font-weight-black">{{ transaction.client_name.charAt(0) }}</span>
                </VAvatar>
                <div class="d-flex flex-column">
                  <span class="text-body-2 font-weight-black text-high-emphasis client-name">{{ transaction.client_name }}</span>
                  <span class="text-caption font-weight-medium crm-muted-line">#{{ transaction.invoice_number }}</span>
                </div>
              </div>
            </td>
            <td>
              <div class="d-flex flex-column">
                <span class="text-body-2 text-high-emphasis font-weight-medium">{{ transaction.payment_date }}</span>
                <span class="text-caption crm-muted-line">{{ transaction.payment_method || '—' }}</span>
              </div>
            </td>
            <td class="text-center">
              <VChip
                size="x-small"
                :color="resolveStatus(transaction.status)"
                variant="tonal"
                class="font-weight-black px-3 rounded-pill status-pill"
              >
                {{ getStatusLabel(transaction.status) }}
              </VChip>
            </td>
            <td class="text-end">
              <span class="text-body-2 font-weight-black text-high-emphasis data-value">
                {{ formatCurrency(transaction.amount) }}
              </span>
            </td>
          </tr>
        </tbody>
      </VTable>
    </div>

    <div
      v-else
      class="text-center py-12 flex-grow-1 d-flex flex-column align-center justify-center crm-empty-hint"
    >
      <VIcon icon="tabler-receipt-off" size="48" class="mb-3" />
      <p class="text-body-2 mb-0">
        {{ t('dashboard.noTransactions') }}
      </p>
    </div>
  </VCard>
</template>

<style lang="scss" scoped>
.glass-morph {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(16px) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1) !important;
  border-radius: 24px !important;
  transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.card-hover:hover {
  transform: translateY(-6px);
  box-shadow: 0 15px 30px rgba(0, 0, 0, 0.25) !important;
  border-color: rgba(var(--v-theme-primary), 0.3) !important;
}

.icon-pulse {
  transition: all 0.3s ease;
  .card-hover:hover & {
    transform: scale(1.1);
    background: rgba(var(--v-theme-primary), 0.2) !important;
  }
}

.letter-spacing-tight {
  letter-spacing: -0.05em;
}

.line-height-1 {
  line-height: 1 !important;
}

.data-table-enhanced {
  background: transparent !important;

  :deep(th) {
    background: rgba(var(--v-theme-on-surface), 0.03) !important;
    height: 52px !important;
    border-bottom: 2px solid rgba(var(--v-theme-on-surface), 0.05) !important;
  }

  :deep(tr:not(:last-child) td) {
    border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.08) !important;
  }

  .transaction-row {
    &:hover {
      background-color: rgba(var(--v-theme-primary), 0.03) !important;

      .client-name {
        color: rgb(var(--v-theme-primary)) !important;
      }

      .avatar-glow {
        box-shadow: 0 0 15px rgba(var(--v-theme-primary), 0.2);
        transform: scale(1.05);
      }
    }
  }
}

.avatar-glow {
  transition: all 0.3s ease;
}

.status-pill {
  letter-spacing: 0.02em;
}

.color-primary {
  color: rgba(var(--v-theme-on-surface), 0.88) !important;
}

.crm-muted-line {
  color: rgba(var(--v-theme-on-surface), 0.78) !important;
  opacity: 1 !important;
}

.crm-empty-hint {
  color: rgba(var(--v-theme-on-surface), 0.76);

  .v-icon {
    color: rgba(var(--v-theme-on-surface), 0.55);
  }
}

.custom-scrollbar {
  &::-webkit-scrollbar {
    width: 6px;
    height: 6px;
  }
  &::-webkit-scrollbar-thumb {
    background: rgba(var(--v-theme-on-surface), 0.1);
    border-radius: 10px;
  }
}
</style>
