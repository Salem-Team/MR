<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'

const props = defineProps<{
  rows: Array<{ key: string; code: string; name: string; revenue: number; expense: number; net: number }>
  details: Array<{ id: number; entry_id: number; date: string; entry_number: string; account: string; description: string | null; debit: number; credit: number; payment_method?: string | null }>
  filters: { start_date?: string; end_date?: string; center?: string }
}>()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')

const selected = computed(() => props.rows.find(r => r.key === props.filters?.center))
const totals = computed(() => props.rows.reduce(
  (sum, r) => ({ revenue: sum.revenue + r.revenue, expense: sum.expense + r.expense, net: sum.net + r.net }),
  { revenue: 0, expense: 0, net: 0 },
))

function load(center?: string) {
  router.get('/finance/reports/cost-centers', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    center,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

function formatNumber(amount: number) {
  return Number(amount).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <Head title="تقرير مراكز التكلفة" />

  <div dir="rtl">
    <ReportPageToolbar bar
      title="تقرير مراكز التكلفة"
      back-to="/finance"
      back-label="المالية"
    />

    <PeriodPresets />

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol
            cols="12"
            md="4"
          >
            <AppDateTimePicker
              v-model="startDate"
              label="من تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <AppDateTimePicker
              v-model="endDate"
              label="إلى تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
            class="d-flex align-end"
          >
            <VBtn @click="load(filters?.center)">
              تطبيق
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <OverviewColumnChart
      class="mb-4"
      title="الإيرادات المستحقة والمصروفات حسب مركز التكلفة"
      :categories="rows.map(r => r.name)"
      :series="[{ name: 'الإيرادات (مستحق)', data: rows.map(r => Number(r.revenue)) }, { name: 'المصروفات', data: rows.map(r => Number(r.expense)) }]"
      empty-text="لا توجد قيود مرحلة في هذه الفترة."
    />

    <VCard class="mb-4">
      <VTable hover>
        <thead>
          <tr>
            <th>مركز التكلفة</th>
            <th>الإيرادات (مستحق)</th>
            <th>المصروفات</th>
            <th>الصافي</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in rows"
            :key="row.key"
          >
            <td>
              <a
                href="#"
                class="text-primary"
                @click.prevent="load(row.key)"
              >{{ row.code ? `${row.code} - ${row.name}` : row.name }}</a>
            </td>
            <td>{{ formatNumber(row.revenue) }}</td>
            <td>{{ formatNumber(row.expense) }}</td>
            <td :class="row.net < 0 ? 'text-error' : 'text-success'">
              {{ formatNumber(row.net) }}
            </td>
          </tr>
          <tr
            v-if="rows.length"
            class="font-weight-bold"
          >
            <td>الإجمالي</td>
            <td>{{ formatNumber(totals.revenue) }}</td>
            <td>{{ formatNumber(totals.expense) }}</td>
            <td>{{ formatNumber(totals.net) }}</td>
          </tr>
          <tr v-else>
            <td
              colspan="4"
              class="text-center text-medium-emphasis"
            >
              لا توجد قيود مرحلة في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard v-if="filters?.center">
      <VCardTitle>حركات: {{ selected?.name ?? 'لا توجد حركات' }}</VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>التاريخ</th>
            <th>رقم القيد</th>
            <th>الحساب</th>
            <th>الوصف</th>
            <th>طريقة الدفع</th>
            <th>مدين</th>
            <th>دائن</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="line in details"
            :key="line.id"
          >
            <td>{{ line.date }}</td>
            <td>
              <Link
                :href="`/finance/journal-entries/${line.entry_id}`"
                class="text-primary"
              >
                {{ line.entry_number }}
              </Link>
            </td>
            <td>{{ line.account }}</td>
            <td>{{ line.description }}</td>
            <td>{{ line.payment_method || '—' }}</td>
            <td>{{ formatNumber(line.debit) }}</td>
            <td>{{ formatNumber(line.credit) }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>
