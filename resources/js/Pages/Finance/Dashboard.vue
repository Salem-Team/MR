<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'
import OverviewKpis from '@/components/finance/OverviewKpis.vue'
import OverviewRangeToggle from '@/components/finance/OverviewRangeToggle.vue'
import { formatDay, formatMoney, formatNumber } from '@/components/finance/overviewFormat'
import { useCan } from '@/composables/useCan'

interface Figure { value: number; previous: number }
interface Amount { amount: number; currency: string }
interface Row { title: string; icon: string; href: string; count: number; amounts: Amount[]; note?: string | null }

const props = defineProps<{
  range: string
  dates: { start: string; end: string }
  ledger: { revenue: Figure; expenses: Figure; net: Figure; cash: Figure; expense_items: { account_name: string; amount: number }[] }
  trend: { label: string; revenue: number; expenses: number }[]
  receivables: { total: number; overdue: number; overdue_count: number }
  payables: number
  actions: Row[]
  modules: Row[]
  bankAccounts: { id: number; name: string; bank: string; balance: number; currency: string }[] | null
  budgets: { id: number; name: string; amount: number; actual: number; percent: number; over: boolean }[] | null
  recentEntries: { id: number; number: string; date: string; description: string; amount: number }[] | null
  fiscalPeriod: { name: string; end: string } | null
}>()

const { can } = useCan()

const trendSeries = computed(() => [
  { name: 'الإيرادات', data: props.trend.map(m => Number(m.revenue)) },
  { name: 'المصروفات', data: props.trend.map(m => Number(m.expenses)) },
])

/** أكبر 6 بنود والباقي في سطر واحد. */
const expenseItems = computed(() => {
  const items = props.ledger.expense_items.filter(i => i.amount > 0)
  const rest = items.slice(6).reduce((sum, i) => sum + i.amount, 0)
  const shown = items.slice(0, 6).map(i => ({ name: i.account_name, amount: i.amount }))
  if (rest)
    shown.push({ name: 'بنود أخرى', amount: rest })
  const max = Math.max(...shown.map(i => i.amount), 1)

  return shown.map(i => ({ ...i, width: (i.amount / max) * 100 }))
})

const bankTotals = computed(() => {
  const totals: Record<string, number> = {}
  for (const account of props.bankAccounts ?? [])
    totals[account.currency] = (totals[account.currency] ?? 0) + account.balance

  return Object.entries(totals)
})
</script>

<template>
  <Head title="نظرة عامة على المالية" />

  <div>
    <AppPageHeader
      title="نظرة عامة"
      icon="tabler-layout-dashboard"
    >
      <template #actions>
        <VBtn
          v-if="can('finance.reports.view')"
          variant="flat"
          color="white"
          prepend-icon="tabler-report-analytics"
          @click="router.visit('/finance/reports')"
        >
          التقارير
        </VBtn>
      </template>
    </AppPageHeader>

    <OverviewRangeToggle
      class="mt-4"
      :range="range"
      :dates="dates"
    >
      <VChip
        :color="fiscalPeriod ? 'success' : 'warning'"
        :prepend-icon="fiscalPeriod ? 'tabler-lock-open' : 'tabler-alert-triangle'"
        variant="tonal"
      >
        {{ fiscalPeriod ? `الفترة المالية مفتوحة حتى ${formatDay(fiscalPeriod.end)}` : 'لا توجد فترة مالية مفتوحة' }}
      </VChip>
    </OverviewRangeToggle>

    <OverviewKpis :ledger="ledger" />

    <VRow class="mb-2">
      <VCol
        cols="12"
        lg="8"
      >
        <OverviewColumnChart
          title="الإيرادات والمصروفات"
          subtitle="شهرياً خلال الفترة من القيود المرحّلة"
          :categories="trend.map(m => m.label)"
          :series="trendSeries"
          empty-text="تظهر الأعمدة بعد ترحيل قيود على حسابات الإيرادات أو المصروفات."
        />
      </VCol>
      <VCol
        cols="12"
        lg="4"
      >
        <VCard class="h-100">
          <VCardItem title="يحتاج إجراء" />
          <DsEmptyState
            v-if="!actions.length"
            compact
            title="لا يوجد ما ينتظر إجراءً"
            icon="tabler-circle-check"
          />
          <VList
            v-else
            density="compact"
          >
            <Link
              v-for="item in actions"
              :key="item.title"
              :href="item.href"
              class="overview-link"
            >
              <VListItem link>
                <template #prepend>
                  <VIcon
                    :icon="item.icon"
                    size="20"
                    class="me-3"
                  />
                </template>
                <VListItemTitle>{{ item.title }}</VListItemTitle>
                <VListItemSubtitle>
                  <span
                    v-for="a in item.amounts"
                    :key="a.currency"
                    class="me-2"
                  >{{ formatMoney(a.amount, a.currency) }}</span>
                </VListItemSubtitle>
                <template #append>
                  <VChip
                    size="small"
                    color="warning"
                    variant="tonal"
                  >
                    {{ formatNumber(item.count) }}
                  </VChip>
                </template>
              </VListItem>
            </Link>
          </VList>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mb-2">
      <VCol
        cols="12"
        md="6"
        lg="4"
      >
        <VCard class="h-100">
          <VCardItem title="لنا وعلينا" />
          <VCardText>
            <div class="text-body-2 text-medium-emphasis">
              مستحق على العملاء
            </div>
            <div class="text-h5 font-weight-bold">
              {{ formatMoney(receivables.total) }}
            </div>
            <VProgressLinear
              :model-value="receivables.total ? receivables.overdue / receivables.total * 100 : 0"
              color="error"
              height="8"
              rounded
              class="my-2"
              aria-label="نسبة المتأخر من المستحق على العملاء"
            />
            <div class="text-body-2 text-medium-emphasis">
              متأخر: {{ formatMoney(receivables.overdue) }} في {{ formatNumber(receivables.overdue_count) }} فاتورة
            </div>
            <VDivider class="my-4" />
            <div class="text-body-2 text-medium-emphasis">
              مستحق للموردين
            </div>
            <div class="text-h5 font-weight-bold">
              {{ formatMoney(payables) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        md="6"
        lg="4"
      >
        <VCard class="h-100">
          <VCardItem title="أين ذهبت المصروفات" />
          <VCardText>
            <DsEmptyState
              v-if="!expenseItems.length"
              compact
              title="لا توجد مصروفات في الفترة"
              icon="tabler-receipt-off"
            />
            <div
              v-for="item in expenseItems"
              :key="item.name"
              class="mb-3"
            >
              <div class="d-flex justify-space-between gap-2 text-body-2 mb-1">
                <span>{{ item.name }}</span>
                <span class="font-weight-medium text-no-wrap">{{ formatMoney(item.amount) }}</span>
              </div>
              <VProgressLinear
                :model-value="item.width"
                color="info"
                height="8"
                rounded
                bg-opacity="0.08"
                :aria-label="item.name"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        v-if="bankAccounts"
        cols="12"
        lg="4"
      >
        <VCard class="h-100">
          <VCardItem title="الحسابات البنكية" />
          <VCardText>
            <DsEmptyState
              v-if="!bankAccounts.length"
              compact
              title="لا توجد حسابات بنكية نشطة"
              icon="tabler-building-bank"
            />
            <template v-else>
              <div class="d-flex flex-wrap gap-6 mb-3">
                <div
                  v-for="[currency, total] in bankTotals"
                  :key="currency"
                >
                  <div class="text-body-2 text-medium-emphasis">
                    إجمالي {{ currency }}
                  </div>
                  <div class="text-h6 font-weight-bold">
                    {{ formatMoney(total, currency) }}
                  </div>
                </div>
              </div>
              <VDivider />
              <div
                v-for="account in bankAccounts"
                :key="account.id"
                class="d-flex justify-space-between align-center gap-2 py-2"
              >
                <div>
                  <div class="text-body-1">
                    {{ account.name }}
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    {{ account.bank }}
                  </div>
                </div>
                <span class="font-weight-medium text-no-wrap">{{ formatMoney(account.balance, account.currency) }}</span>
              </div>
            </template>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <h2 class="text-h5 mt-4 mb-3">
      ملخص كل الأقسام
    </h2>
    <VRow class="mb-2">
      <VCol
        v-for="item in modules"
        :key="item.title"
        cols="12"
        sm="6"
        md="4"
        lg="3"
      >
        <Link
          :href="item.href"
          class="overview-link d-block h-100"
        >
          <VCard
            class="h-100"
            hover
          >
            <VCardText>
              <div class="d-flex align-center gap-2 mb-2">
                <VIcon
                  :icon="item.icon"
                  size="20"
                  color="info"
                />
                <span class="text-body-1 font-weight-medium">{{ item.title }}</span>
                <VSpacer />
                <span class="text-h6">{{ formatNumber(item.count) }}</span>
              </div>
              <div
                v-for="a in item.amounts"
                :key="a.currency"
                class="text-h6 font-weight-bold"
              >
                {{ formatMoney(a.amount, a.currency) }}
              </div>
              <div
                v-if="item.note"
                class="text-caption text-medium-emphasis"
              >
                {{ item.note }}
              </div>
            </VCardText>
          </VCard>
        </Link>
      </VCol>
    </VRow>

    <VRow>
      <VCol
        v-if="recentEntries"
        cols="12"
        :lg="budgets ? 8 : 12"
      >
        <VCard class="h-100">
          <VCardItem title="آخر القيود المرحّلة">
            <template #append>
              <Link
                href="/finance/journal-entries"
                class="text-high-emphasis text-decoration-underline text-body-2"
              >
                عرض الكل
              </Link>
            </template>
          </VCardItem>
          <DsEmptyState
            v-if="!recentEntries.length"
            compact
            title="لا توجد قيود مرحّلة"
            icon="tabler-notebook"
          />
          <VTable
            v-else
            density="comfortable"
          >
            <thead>
              <tr>
                <th scope="col">
                  القيد
                </th>
                <th scope="col">
                  التاريخ
                </th>
                <th scope="col">
                  البيان
                </th>
                <th scope="col">
                  المبلغ
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="entry in recentEntries"
                :key="entry.id"
              >
                <td class="text-no-wrap">
                  <Link
                    :href="`/finance/journal-entries/${entry.id}`"
                    class="text-high-emphasis text-decoration-underline"
                  >
                    <bdi>{{ entry.number }}</bdi>
                  </Link>
                </td>
                <td class="text-no-wrap">
                  {{ formatDay(entry.date) }}
                </td>
                <td>{{ entry.description }}</td>
                <td class="text-no-wrap">
                  {{ formatMoney(entry.amount) }}
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>
      </VCol>

      <VCol
        v-if="budgets"
        cols="12"
        :lg="recentEntries ? 4 : 12"
      >
        <VCard class="h-100">
          <VCardItem title="الموازنة مقابل الفعلي">
            <template #append>
              <Link
                href="/finance/budgets"
                class="text-high-emphasis text-decoration-underline text-body-2"
              >
                عرض الكل
              </Link>
            </template>
          </VCardItem>
          <VCardText>
            <DsEmptyState
              v-if="!budgets.length"
              compact
              title="لا توجد موازنات لهذه السنة"
              icon="tabler-target"
            />
            <div
              v-for="budget in budgets"
              :key="budget.id"
              class="mb-4"
            >
              <div class="d-flex justify-space-between gap-2 text-body-2 mb-1">
                <span>{{ budget.name }}</span>
                <span class="font-weight-medium">{{ budget.percent.toLocaleString('ar-EG') }}٪</span>
              </div>
              <VProgressLinear
                :model-value="budget.percent"
                :color="budget.over ? 'error' : 'info'"
                height="8"
                rounded
                :aria-label="budget.name"
              />
              <div class="text-caption text-medium-emphasis mt-1">
                {{ formatMoney(budget.actual) }} من {{ formatMoney(budget.amount) }}
                <span
                  v-if="budget.over"
                  class="text-error"
                ><VIcon
                  icon="tabler-alert-triangle"
                  size="14"
                /> متجاوزة</span>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.overview-link {
  color: inherit;
  text-decoration: none;
}
</style>
