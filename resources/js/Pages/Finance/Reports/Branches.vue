<script setup lang="ts">
import { computed, reactive } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'
import { money } from '@/components/finance/overviewFormat'

type Figures = { revenue: number; expenses: number; net: number; cash: number; receivable: number; payable: number }

const props = defineProps<{
  rows: Array<Figures & { id: number | null; name: string }>
  total: Figures
  filters: { start_date: string; end_date: string }
}>()

const filter = reactive({ ...props.filters })
const load = () => router.get('/finance/reports/branches', { ...filter }, { preserveState: true, preserveScroll: true })

const columns: Array<{ key: keyof Figures; title: string }> = [
  { key: 'revenue', title: 'الإيرادات' },
  { key: 'expenses', title: 'المصروفات' },
  { key: 'net', title: 'صافي الربح' },
  { key: 'cash', title: 'النقدية والبنوك' },
  { key: 'receivable', title: 'مستحق على العملاء' },
  { key: 'payable', title: 'مستحق للموردين' },
]

const cards = computed(() => [
  { label: 'الإيرادات', value: props.total.revenue },
  { label: 'المصروفات', value: props.total.expenses },
  { label: 'صافي الربح', value: props.total.net, color: props.total.net < 0 ? 'error' : 'success' },
  { label: 'النقدية والبنوك', value: props.total.cash },
])

const series = computed(() => [
  { name: 'الإيرادات', data: props.rows.map(r => r.revenue) },
  { name: 'المصروفات', data: props.rows.map(r => r.expenses) },
])

const openBranch = (id: number) => router.get('/finance/reports/income-statement', { ...props.filters, branch_id: id })
</script>

<template>
  <Head title="أداء الفروع" />

  <div dir="rtl">
    <AppPageHeader title="أداء الفروع" icon="tabler-building-store">
      <template #actions>
        <ExportButtons path="/finance/reports/branches/export" :filters="filters" />
      </template>
    </AppPageHeader>

    <FigureCards :items="cards" />

    <DsTableCard title="كل فرع والمركز المجمع" class="mb-4">
      <template #filters>
        <AppDateTimePicker v-model="filter.start_date" aria-label="من تاريخ" hide-details />
        <AppDateTimePicker v-model="filter.end_date" aria-label="إلى تاريخ" hide-details />
        <VBtn @click="load">
          عرض
        </VBtn>
      </template>
      <VTable>
        <thead>
          <tr>
            <th scope="col">
              الفرع
            </th>
            <th v-for="c in columns" :key="c.key" scope="col">
              {{ c.title }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id ?? row.name">
            <td>
              <VBtn v-if="row.id" variant="text" color="primary" size="small" class="px-1" title="قائمة دخل الفرع" @click="openBranch(row.id)">
                {{ row.name }}
              </VBtn>
              <span v-else class="text-medium-emphasis">{{ row.name }}</span>
            </td>
            <td v-for="c in columns" :key="c.key" :class="c.key === 'net' ? (row.net < 0 ? 'text-error' : 'text-success') : ''">
              <span dir="ltr">{{ money(row[c.key]) }}</span>
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td :colspan="columns.length + 1" class="text-center text-medium-emphasis">
              لا توجد فروع أو حركات
            </td>
          </tr>
        </tbody>
        <tfoot v-if="rows.length">
          <tr class="font-weight-bold">
            <td>المجمع</td>
            <td v-for="c in columns" :key="c.key">
              <span dir="ltr">{{ money(total[c.key]) }}</span>
            </td>
          </tr>
        </tfoot>
      </VTable>
    </DsTableCard>

    <OverviewColumnChart
      title="الإيرادات والمصروفات حسب الفرع"
      :categories="rows.map(r => r.name)"
      :series="series"
      empty-text="لا توجد إيرادات أو مصروفات في هذه الفترة"
    />
  </div>
</template>
