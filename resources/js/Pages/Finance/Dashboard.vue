<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'
import OverviewDonutChart from '@/components/finance/OverviewDonutChart.vue'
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

const expenseSlices = computed(() => props.ledger.expense_items.map(i => ({ name: i.account_name, amount: i.amount })))

const cards = computed(() => [
  { title: 'النقدية والبنوك', value: formatMoney(props.ledger.cash.value), icon: 'tabler-building-bank', color: 'primary' },
  { title: 'مستحق على العملاء', value: formatMoney(props.receivables.total), icon: 'tabler-cash', color: 'info' },
  { title: 'متأخرات العملاء', value: formatMoney(props.receivables.overdue), icon: 'tabler-alert-triangle', color: 'error', note: `${formatNumber(props.receivables.overdue_count)} فاتورة` },
  { title: 'مستحق للموردين', value: formatMoney(props.payables), icon: 'tabler-truck', color: 'warning' },
  { title: 'تحتاج إجراء', value: formatNumber(props.actions.reduce((sum, a) => sum + a.count, 0)), icon: 'tabler-checklist', color: 'success' },
])

const figures = computed(() => [
  { title: 'إيرادات الفترة', value: formatMoney(props.ledger.revenue.value) },
  { title: 'مصروفات الفترة', value: formatMoney(props.ledger.expenses.value) },
  { title: 'صافي الربح', value: formatMoney(props.ledger.net.value) },
  { title: 'الفترة المالية', value: props.fiscalPeriod ? `مفتوحة حتى ${formatDay(props.fiscalPeriod.end)}` : 'لا توجد فترة مفتوحة' },
])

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
      :range="range"
      :dates="dates"
    />

    <VRow class="mb-2">
      <VCol
        v-for="c in cards"
        :key="c.title"
        cols="12"
        sm="6"
        md="4"
        lg=""
      >
        <VCard class="h-100">
          <VCardText class="d-flex align-center justify-space-between gap-2">
            <div>
              <div class="text-body-2 text-medium-emphasis">
                {{ c.title }}
              </div>
              <div class="text-h5 ds-number">
                {{ c.value }}
              </div>
              <div
                v-if="c.note"
                class="text-caption text-medium-emphasis"
              >
                {{ c.note }}
              </div>
            </div>
            <VIcon
              :icon="c.icon"
              :color="c.color"
              size="26"
              class="d-none d-md-inline-flex"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mb-2">
      <VCol
        cols="12"
        md="5"
      >
        <OverviewDonutChart
          title="توزيع المصروفات"
          subtitle="حسب الحساب خلال الفترة"
          :items="expenseSlices"
          empty-text="لا توجد مصروفات في الفترة"
        />
      </VCol>
      <VCol
        cols="12"
        md="7"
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
        v-for="f in figures"
        :key="f.title"
        cols="6"
        md="3"
      >
        <VCard class="h-100">
          <VCardText>
            <div class="text-body-2 text-medium-emphasis">
              {{ f.title }}
            </div>
            <div class="text-h5 ds-number">
              {{ f.value }}
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard title="يحتاج إجراء">
          <VCardText v-if="actions.length">
            <VRow dense>
              <VCol
                v-for="item in actions"
                :key="item.title"
                cols="12"
                sm="6"
                lg="3"
              >
                <Link
                  :href="item.href"
                  class="overview-link d-block h-100"
                >
                  <VCard
                    class="h-100"
                    variant="outlined"
                    hover
                  >
                    <VCardText>
                      <div class="d-flex align-center gap-2 mb-2">
                        <VIcon
                          :icon="item.icon"
                          size="20"
                        />
                        <span class="text-body-1 font-weight-medium">{{ item.title }}</span>
                        <VSpacer />
                        <VChip
                          size="small"
                          color="warning"
                          variant="tonal"
                        >
                          {{ formatNumber(item.count) }}
                        </VChip>
                      </div>
                      <div
                        v-for="a in item.amounts"
                        :key="a.currency"
                        class="text-body-2"
                      >
                        {{ formatMoney(a.amount, a.currency) }}
                      </div>
                    </VCardText>
                  </VCard>
                </Link>
              </VCol>
            </VRow>
          </VCardText>
          <DsEmptyState
            v-else
            compact
            title="لا يوجد ما ينتظر إجراءً"
            icon="tabler-circle-check"
          />
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mb-2">
      <VCol
        v-if="bankAccounts"
        cols="12"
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
