<script setup lang="ts">
import AccountAnalyses from '@/components/finance/AccountAnalyses.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useLayoutConfigStore } from '@layouts/stores/config'
import { ContentWidth } from '@layouts/enums'
import { onMounted, onUnmounted } from 'vue'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

import { activityTypeOptions, analysisTypeOptions, attributeLabel, costCenterPolicyOptions, statementImpactOptions } from '@/utils/accountAttributes'

const props = defineProps<{
  analyses: Array<{ id: number; parent_id: number | null; name: string }>
  boqTrades: string[]
  account: {
    id: number
    account_code: string
    account_name: string
    account_type: string
    account_type_label: string
    parent_account_id: number | null
    parent_account_name: string | null
    description: string | null
    opening_balance: number
    current_balance: number
    is_active: boolean
    normal_balance: string | null
    accepts_costs: boolean
    activity_type: string
    cost_center_policy: string
    analysis_type: string
    statement_impact: string | null
  }
  balanceSummary: {
    opening_balance: number
    total_debits: number
    total_credits: number
    current_balance: number
  }
  recentTransactions: Array<{
    id: number
    description: string
    debit_amount: number
    credit_amount: number
    journal_entry: {
      entry_number: string
      entry_date: string
    }
  }>
}>()
const layoutStore = useLayoutConfigStore()
const { showConfirmDelete } = useDialog()
const originalContentWidth = layoutStore.appContentWidth.value

onMounted(() => {
  layoutStore.appContentWidth = ContentWidth.Fluid
})

onUnmounted(() => {
  layoutStore.appContentWidth = originalContentWidth
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

function getAccountTypeColor(type: string) {
  const colors: Record<string, string> = {
    assets: 'success',
    liabilities: 'error',
    equity: 'primary',
    revenue: 'info',
    expenses: 'warning',
  }
  return colors[type] || 'default'
}

async function deleteAccount() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الحساب؟')) {
    router.delete(`/finance/chart-of-accounts/${props.account.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/chart-of-accounts')
      },
    })
  }
}
</script>

<template>
  <Head :title="`حساب ${account.account_code}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <div class="d-flex align-center gap-4">
              <VAvatar
                :color="getAccountTypeColor(account.account_type)"
                size="56"
              >
                <VIcon
                  icon="tabler-list"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ account.account_code }} - {{ account.account_name }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ account.account_type_label }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/chart-of-accounts/${account.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                @click="deleteAccount"
              >
                حذف
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/chart-of-accounts')"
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
            <!-- Account Status -->
            <div class="mb-6">
              <VChip
                :color="account.is_active ? 'success' : 'default'"
                size="large"
                label
              >
                {{ account.is_active ? 'نشط' : 'غير نشط' }}
              </VChip>
            </div>

            <!-- Account Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات الحساب
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>رمز الحساب:</strong> {{ account.account_code }}
                    </div>
                    <div class="mb-2">
                      <strong>اسم الحساب:</strong> {{ account.account_name }}
                    </div>
                    <div class="mb-2">
                      <strong>نوع الحساب:</strong>
                      <VChip
                        :color="getAccountTypeColor(account.account_type)"
                        size="small"
                        label
                        class="ms-2"
                      >
                        {{ account.account_type_label }}
                      </VChip>
                    </div>
                    <div
                      v-if="account.parent_account_name"
                      class="mb-2"
                    >
                      <strong>الحساب الأب:</strong> {{ account.parent_account_name }}
                    </div>
                    <div
                      v-if="account.normal_balance"
                      class="mb-2"
                    >
                      <strong>الرصيد الطبيعي:</strong> {{ account.normal_balance === 'Debit' ? 'مدين' : 'دائن' }}
                    </div>
                    <div class="mb-2">
                      <strong>يقبل ترحيل التكاليف:</strong> {{ account.accepts_costs ? 'نعم' : 'لا' }}
                    </div>
                    <div class="mb-2">
                      <strong>نوع النشاط:</strong> {{ attributeLabel(activityTypeOptions, account.activity_type) }}
                    </div>
                    <div class="mb-2">
                      <strong>مركز التكلفة:</strong> {{ attributeLabel(costCenterPolicyOptions, account.cost_center_policy) }}
                    </div>
                    <div class="mb-2">
                      <strong>نوع التحليل:</strong> {{ attributeLabel(analysisTypeOptions, account.analysis_type) }}
                    </div>
                    <div class="mb-2">
                      <strong>أثره على القوائم المالية:</strong> {{ attributeLabel(statementImpactOptions, account.statement_impact) }}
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
                      <strong>الرصيد الافتتاحي:</strong>
                      {{ formatCurrency(balanceSummary.opening_balance) }}
                    </div>
                    <div class="mb-2">
                      <strong>إجمالي المدين:</strong>
                      <span class="text-success">
                        {{ formatCurrency(balanceSummary.total_debits) }}
                      </span>
                    </div>
                    <div class="mb-2">
                      <strong>إجمالي الدائن:</strong>
                      <span class="text-error">
                        {{ formatCurrency(balanceSummary.total_credits) }}
                      </span>
                    </div>
                    <VDivider class="my-2" />
                    <div class="mb-2">
                      <strong>الرصيد الحالي:</strong>
                      <span class="font-weight-bold text-h6">
                        {{ formatCurrency(balanceSummary.current_balance) }}
                      </span>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Description -->
            <VRow
              v-if="account.description"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    الوصف
                  </VCardTitle>
                  <VCardText>
                    {{ account.description }}
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VRow class="mb-4">
              <VCol cols="12">
                <AccountAnalyses
                  :account-id="account.id"
                  :analyses="analyses"
                  :account-name="account.account_name"
                  :boq-trades="boqTrades"
                />
              </VCol>
            </VRow>

            <!-- Recent Transactions -->
            <VRow
              v-if="recentTransactions && recentTransactions.length > 0"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    المعاملات الأخيرة
                  </VCardTitle>
                  <VCardText>
                    <VTable>
                      <thead>
                        <tr>
                          <th>رقم القيد</th>
                          <th>التاريخ</th>
                          <th>الوصف</th>
                          <th>مدين</th>
                          <th>دائن</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr
                          v-for="transaction in recentTransactions"
                          :key="transaction.id"
                        >
                          <td>
                            <Link
                              :href="`/finance/journal-entries/${transaction.journal_entry.id}`"
                              class="text-primary"
                            >
                              {{ transaction.journal_entry.entry_number }}
                            </Link>
                          </td>
                          <td>{{ formatDate(transaction.journal_entry.entry_date) }}</td>
                          <td>{{ transaction.description }}</td>
                          <td class="text-success">
                            {{ formatCurrency(transaction.debit_amount || 0) }}
                          </td>
                          <td class="text-error">
                            {{ formatCurrency(transaction.credit_amount || 0) }}
                          </td>
                        </tr>
                      </tbody>
                    </VTable>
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
