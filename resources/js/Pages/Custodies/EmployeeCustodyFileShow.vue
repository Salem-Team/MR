<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  employee: { id: number; name: string; email: string }
  summary: {
    total_given: number
    total_spent: number
    total_remaining: number
    custodies_count: number
  }
  custodies: Array<{
    id: number
    code: string
    amount: number
    total_expenses: number
    remaining_amount: number
    status: string
    status_label: string
    given_at: string | null
    renewed_at: string | null
    branch_id: number | null
    branch_name: string | null
    expenses: Array<{
      id: number
      expense_category: string
      expense_category_label: string
      type: string
      type_label: string
      amount: number
      description: string
      expense_date: string
      expense_datetime: string
      notes: string | null
    }>
  }>
}>()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

function formatDateTime(dt: string | null) {
  if (!dt)
    return '—'
  return dt.replace('T', ' ')
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending_accountant_approval: 'warning',
    pending_admin_approval: 'info',
    approved: 'success',
    closed: 'secondary',
    settled: 'primary',
    rejected: 'error',
  }
  return colors[status] || 'default'
}
</script>

<template>
  <Head :title="`ملف عهدة - ${employee.name}`" />

  <div class="custody-employee-show-page" dir="rtl">
    <VCard class="custody-employee-show-card">
      <VCardTitle class="employee-show-header">
        <VBtn
          icon
          variant="text"
          href="/custodies/reports/employee-file"
          class="back-btn"
          aria-label="رجوع"
        >
          <VIcon icon="tabler-arrow-right" />
        </VBtn>
        <div class="header-text">
          <span class="title">ملف العهدة — {{ employee.name }}</span>
        </div>
      </VCardTitle>
      <VCardSubtitle class="employee-show-subtitle">
        {{ employee.email }}
      </VCardSubtitle>

      <VCardText class="employee-show-body">
        <!-- ملخص بالأرقام -->
        <div class="summary-cards mb-6">
          <VRow>
            <VCol cols="6" sm="6" md="3">
              <VCard variant="tonal" color="primary" class="summary-card">
                <VCardText class="summary-card-inner">
                  <div class="text-caption text-medium-emphasis">
                    إجمالي المُعطى
                  </div>
                  <div class="summary-value">
                    {{ formatCurrency(summary.total_given) }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="6" sm="6" md="3">
              <VCard variant="tonal" color="warning" class="summary-card">
                <VCardText class="summary-card-inner">
                  <div class="text-caption text-medium-emphasis">
                    إجمالي المصروف
                  </div>
                  <div class="summary-value">
                    {{ formatCurrency(summary.total_spent) }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="6" sm="6" md="3">
              <VCard variant="tonal" color="success" class="summary-card">
                <VCardText class="summary-card-inner">
                  <div class="text-caption text-medium-emphasis">
                    المتبقي
                  </div>
                  <div class="summary-value">
                    {{ formatCurrency(summary.total_remaining) }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="6" sm="6" md="3">
              <VCard variant="tonal" class="summary-card">
                <VCardText class="summary-card-inner">
                  <div class="text-caption text-medium-emphasis">
                    عدد العهد
                  </div>
                  <div class="summary-value">
                    {{ summary.custodies_count }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </div>

        <!-- تفصيل كل عهدة -->
        <div
          v-for="c in custodies"
          :key="c.id"
          class="custody-block mb-6"
        >
          <VCard variant="outlined" class="custody-detail-card">
            <VCardTitle class="custody-detail-title">
              <div class="custody-detail-title-top">
                <VChip size="small" :color="getStatusColor(c.status)" variant="flat">
                  {{ c.status_label }}
                </VChip>
                <span class="custody-code">{{ c.code }}</span>
              </div>
              <div class="custody-detail-dates text-body-2 text-medium-emphasis">
                أُعطيت: {{ formatDateTime(c.given_at) }}
                <template v-if="c.renewed_at">
                  — جُدّدت: {{ formatDateTime(c.renewed_at) }}
                </template>
              </div>
            </VCardTitle>
            <VCardSubtitle class="custody-detail-subtitle">
              <span>مبلغ العهدة: {{ formatCurrency(c.amount) }}</span>
              <span>صُرف: {{ formatCurrency(c.total_expenses) }}</span>
              <span>متبقي: {{ formatCurrency(c.remaining_amount) }}</span>
              <BranchChip v-if="c.branch_name" :branch-id="c.branch_id" :name="c.branch_name" sm />
            </VCardSubtitle>
            <VCardText>
              <VBtn
                size="small"
                variant="tonal"
                color="primary"
                :href="`/custodies/${c.id}`"
                class="mb-3"
              >
                عرض العهدة كاملة
              </VBtn>
              <div v-if="c.expenses.length" class="expense-table-wrap">
                <VTable density="compact" class="expense-detail-table">
                  <thead>
                    <tr>
                      <th class="text-right">
                        التاريخ والوقت
                      </th>
                      <th class="text-right">
                        نوع المصروف
                      </th>
                      <th class="text-right">
                        الوصف
                      </th>
                      <th class="text-right">
                        المبلغ
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="e in c.expenses" :key="e.id">
                      <td class="text-right font-weight-medium">
                        {{ formatDateTime(e.expense_datetime) }}
                      </td>
                      <td>
                        <VChip size="x-small" variant="tonal">
                          {{ e.expense_category_label }}
                        </VChip>
                        <span class="text-caption ms-1">({{ e.type_label }})</span>
                      </td>
                      <td class="text-right">
                        {{ e.description }}
                      </td>
                      <td class="text-right font-weight-medium">
                        {{ formatCurrency(e.amount) }}
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد مصروفات"
                description="لم يُسجّل أي صرف على هذه العهدة بعد. يمكن تسجيل المصروفات من صفحة العهدة بعد الاعتماد."
                icon="tabler-receipt-off"
                class="mt-2"
              />
            </VCardText>
          </VCard>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>

<style lang="scss" scoped>
.custody-employee-show-page {
  padding: var(--app-page-padding-xs, 12px);
  max-width: min(1200px, var(--app-content-max-width, 100%));
  width: 100%;
  margin-inline: auto;
  box-sizing: border-box;
  @media (min-width: 600px) { padding: var(--app-page-padding-sm, 16px); }
  @media (min-width: 960px) { padding: var(--app-page-padding-md, 20px); }
}

.custody-employee-show-card {
  border-radius: var(--app-card-radius, 12px);
  overflow: hidden;
}

.employee-show-header {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem !important;
  @media (min-width: 600px) { padding: 1.25rem 1.5rem !important; }
}

.back-btn {
  min-width: 44px;
  min-height: 44px;
}

.header-text .title {
  font-size: 1.25rem;
  font-weight: 700;
  word-break: break-word;
  @media (min-width: 600px) { font-size: 1.5rem; }
}

.employee-show-subtitle {
  padding-inline: 1rem 1.5rem !important;
}

.employee-show-body {
  padding: 1rem !important;
  @media (min-width: 600px) { padding: 1.25rem 1.5rem !important; }
}

.summary-card .summary-card-inner {
  padding: 0.75rem !important;
  @media (min-width: 600px) { padding: 1rem !important; }
}

.summary-value {
  font-size: 0.9375rem;
  font-weight: 700;
  @media (min-width: 600px) { font-size: 1.25rem; }
}

.custody-detail-card {
  border-radius: 12px;
}

.custody-detail-title {
  flex-direction: column;
  align-items: flex-start !important;
  gap: 0.5rem;
  padding: 1rem !important;
  @media (min-width: 600px) {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
  }
}

.custody-detail-title-top {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
}

.custody-code {
  font-weight: 600;
}

.custody-detail-dates {
  width: 100%;
  font-size: 0.8125rem;
  @media (min-width: 600px) { width: auto; }
}

.custody-detail-subtitle {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem 1rem;
  padding-inline: 1rem !important;
  font-size: 0.8125rem;
}

.expense-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-inline: -4px;
  padding-inline: 4px;
}

.expense-detail-table {
  min-width: min(420px, 100%);
}

.expense-detail-table th,
.expense-detail-table td {
  white-space: nowrap;
  font-size: 0.8125rem;
}

.expense-detail-table td:nth-child(3) {
  max-width: min(200px, 100%);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  @media (min-width: 600px) { max-width: min(280px, 100%); }
}
</style>
