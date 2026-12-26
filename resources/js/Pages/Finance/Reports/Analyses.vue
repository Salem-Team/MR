<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'

interface Totals { debit: number; credit: number; net: number }

const props = defineProps<{
  groups: Array<Totals & {
    name: string
    rows: Array<Totals & { id: number; account_id: number; account: string; special: string | null; linkable: boolean }>
  }>
  totals: Totals
  generals: string[]
  filters: { start_date: string; end_date: string; general: string | null }
}>()

const startDate = ref(props.filters.start_date)
const endDate = ref(props.filters.end_date)
const general = ref<string | null>(props.filters.general)

function load() {
  router.get('/finance/reports/analyses', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    general: general.value || undefined,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

function ledgerUrl(row: { id: number; account_id: number }) {
  const q = new URLSearchParams({
    account_id: String(row.account_id),
    analysis_id: String(row.id),
    start_date: props.filters.start_date,
    end_date: props.filters.end_date,
  })
  return `/finance/reports/general-ledger?${q}`
}

function exportUrl(format: 'pdf' | 'xlsx') {
  const q = new URLSearchParams({ format, start_date: props.filters.start_date, end_date: props.filters.end_date })
  if (props.filters.general)
    q.set('general', props.filters.general)
  return `/finance/reports/analyses/export?${q}`
}

function formatNumber(amount: number) {
  return Number(amount).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <Head title="تقرير التحليل العام والخاص" />

  <div dir="rtl">
    <ReportPageToolbar bar
      title="تقرير التحليل العام والخاص"
      back-to="/finance"
      back-label="المالية"
    />

    <PeriodPresets />

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol
            cols="12"
            md="3"
          >
            <AppSelect
              v-model="general"
              :items="generals"
              label="التحليل العام (الكل)"
              clearable
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppDateTimePicker
              v-model="startDate"
              label="من تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppDateTimePicker
              v-model="endDate"
              label="إلى تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
            class="d-flex align-end"
          >
            <div class="d-flex flex-wrap gap-2">
              <VBtn @click="load">
                تطبيق
              </VBtn>
              <VBtn
                v-for="f in (['pdf', 'xlsx'] as const)"
                :key="f"
                variant="tonal"
                :disabled="!groups.length"
                :prepend-icon="f === 'pdf' ? 'tabler-file-type-pdf' : 'tabler-file-spreadsheet'"
                :href="exportUrl(f)"
              >
                {{ f === 'pdf' ? 'PDF' : 'Excel' }}
              </VBtn>
            </div>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <OverviewColumnChart
      class="mb-4"
      title="المدين والدائن حسب التحليل العام"
      :categories="groups.map(g => g.name)"
      :series="[{ name: 'مدين', data: groups.map(g => Number(g.debit)) }, { name: 'دائن', data: groups.map(g => Number(g.credit)) }]"
      empty-text="لا توجد قيود مرحلة عليها تحليل في هذه الفترة."
    />

    <VCard>
      <VTable hover>
        <thead>
          <tr>
            <th>التحليل الخاص</th>
            <th>الحساب</th>
            <th>مدين</th>
            <th>دائن</th>
            <th>الصافي (مدين − دائن)</th>
          </tr>
        </thead>
        <tbody>
          <template
            v-for="group in groups"
            :key="group.name"
          >
            <tr class="font-weight-bold bg-var-theme-background">
              <td colspan="2">
                {{ group.name }}
              </td>
              <td>{{ formatNumber(group.debit) }}</td>
              <td>{{ formatNumber(group.credit) }}</td>
              <td>{{ formatNumber(group.net) }}</td>
            </tr>
            <tr
              v-for="row in group.rows"
              :key="row.id"
            >
              <td class="ps-8">
                {{ row.special ?? 'بدون تحليل خاص' }}
              </td>
              <td>
                <Link
                  v-if="row.linkable"
                  :href="ledgerUrl(row)"
                  class="text-primary"
                >
                  {{ row.account }}
                </Link>
                <span v-else>{{ row.account }}</span>
              </td>
              <td>{{ formatNumber(row.debit) }}</td>
              <td>{{ formatNumber(row.credit) }}</td>
              <td>{{ formatNumber(row.net) }}</td>
            </tr>
          </template>
          <tr
            v-if="groups.length"
            class="font-weight-bold"
          >
            <td colspan="2">
              الإجمالي
            </td>
            <td>{{ formatNumber(totals.debit) }}</td>
            <td>{{ formatNumber(totals.credit) }}</td>
            <td>{{ formatNumber(totals.net) }}</td>
          </tr>
          <tr v-else>
            <td
              colspan="5"
              class="text-center text-medium-emphasis"
            >
              لا توجد قيود مرحلة عليها تحليل في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>
