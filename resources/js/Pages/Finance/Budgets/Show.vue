<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'

defineProps<{
  budget: {
    year: number
    type_label: string
    quarter: number | null
    target: string
    amount: number
    actual: number
    variance: number
    adverse: boolean
    status: string
    status_label: string
    approver_name: string | null
    approved_at: string | null
    variance_reason: string | null
  }
  lines: Array<{
    entry_id: number
    entry_number: string
    date: string
    description: string | null
    account: string
    amount: number
    entry_url: string | null
    source_url: string | null
  }>
}>()

function formatNumber(amount: number) {
  return Number(amount).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <Head title="تفاصيل الموازنة" />

  <div dir="rtl">
    <ReportPageToolbar
      bar
      :title="`${budget.type_label}${budget.target ? ` — ${budget.target}` : ''} — ${budget.quarter ? `الربع ${budget.quarter}` : 'سنوية'} ${budget.year}`"
      back-to="/finance/budgets"
      back-label="الموازنات"
    />

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap gap-6 align-center">
        <div>المخطط: <strong>{{ formatNumber(budget.amount) }}</strong></div>
        <div>الفعلي: <strong>{{ formatNumber(budget.actual) }}</strong></div>
        <div :class="budget.adverse ? 'text-error' : 'text-success'">
          {{ budget.variance > 0 ? 'زيادة عن الموازنة' : budget.variance < 0 ? 'أقل من الموازنة' : 'مطابق' }}:
          <strong dir="ltr">{{ formatNumber(Math.abs(budget.variance)) }}</strong>
        </div>
        <VChip
          size="small"
          :color="budget.status === 'approved' ? 'success' : 'warning'"
        >
          {{ budget.status_label }}
        </VChip>
        <div
          v-if="budget.approver_name"
          class="text-caption"
        >
          اعتمدها {{ budget.approver_name }} في {{ budget.approved_at }}
        </div>
        <div class="w-100">
          سبب الانحراف: {{ budget.variance_reason || '—' }}
        </div>
      </VCardText>
    </VCard>

    <DsTableCard title="البنود المكوِّنة للفعلي">
      <VTable hover>
        <thead>
          <tr>
            <th>التاريخ</th>
            <th>البيان</th>
            <th>الحساب</th>
            <th>المبلغ</th>
            <th>القيد</th>
            <th>المصدر</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(line, i) in lines"
            :key="i"
          >
            <td class="text-no-wrap">{{ line.date }}</td>
            <td>{{ line.description || '—' }}</td>
            <td>{{ line.account }}</td>
            <td><span dir="ltr">{{ formatNumber(line.amount) }}</span></td>
            <td>
              <Link
                v-if="line.entry_url"
                :href="line.entry_url"
              >
                {{ line.entry_number }}
              </Link>
              <span v-else>{{ line.entry_number }}</span>
            </td>
            <td>
              <Link
                v-if="line.source_url"
                :href="line.source_url"
              >
                فتح المستند
              </Link>
              <span v-else>—</span>
            </td>
          </tr>
          <tr v-if="!lines.length">
            <td
              colspan="6"
              class="text-center text-medium-emphasis"
            >
              لا توجد بنود فعلية في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>
  </div>
</template>
