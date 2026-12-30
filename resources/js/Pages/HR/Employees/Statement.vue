<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps<{
  employee: { id: number; name: string; employee_code: string | null }
  filters: { from: string | null; to: string | null }
  advances: any[]
  adjustments: any[]
  salaries: any[]
  totals: Record<string, number>
}>()

const from = ref(props.filters.from ?? '')
const to = ref(props.filters.to ?? '')

const apply = () => router.get(`/hr/employees/${props.employee.id}/statement`, { from: from.value || undefined, to: to.value || undefined }, { preserveState: true })
const print = () => window.print()
const money = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(v ?? 0)

const advanceStatus: Record<string, string> = {
  pending_hr_review: 'بانتظار الموارد البشرية',
  pending_admin_review: 'بانتظار الإدارة',
  approved: 'معتمدة ولم تُصرف',
  disbursed: 'مصروفة',
  repaid: 'مسددة',
  rejected: 'مرفوضة',
}

const installmentStatus: Record<string, string> = { paid: 'مدفوع', due: 'متبقٍ', postponed: 'مُرحّل لآخر الأقساط' }
const adjustmentStatus: Record<string, string> = { pending: 'قيد الاعتماد', approved: 'معتمد', rejected: 'مرفوض' }

const summary = [
  ['advances_taken', 'إجمالي السلف المصروفة (حتى اليوم)'],
  ['advances_repaid', 'المسدد من السلف'],
  ['advances_outstanding', 'المتبقي على الموظف'],
  ['additions', 'الإضافات المعتمدة'],
  ['deductions', 'الخصومات المعتمدة'],
  ['deductions_applied', 'المخصوم فعلياً من الرواتب'],
  ['net_paid', 'صافي الرواتب المدفوعة'],
]
</script>

<template>
  <Head :title="`كشف حساب ${employee.name}`" />

  <div
    class="employee-statement"
    dir="rtl"
  >
    <div class="d-flex align-center justify-space-between flex-wrap gap-3 mb-4">
      <div>
        <h1 class="text-h5 font-weight-bold">
          كشف حساب الموظف: {{ employee.name }}
        </h1>
        <div class="text-body-2 text-medium-emphasis">
          {{ employee.employee_code }}
          <span v-if="filters.from"> · من {{ filters.from }}</span>
          <span v-if="filters.to"> · إلى {{ filters.to }}</span>
        </div>
      </div>
      <div class="d-flex align-center gap-2 flex-wrap no-print">
        <VTextField
          v-model="from"
          type="month"
          label="من شهر"
          density="compact"
          hide-details
        />
        <VTextField
          v-model="to"
          type="month"
          label="إلى شهر"
          density="compact"
          hide-details
        />
        <VBtn @click="apply">
          عرض
        </VBtn>
        <VBtn
          variant="tonal"
          prepend-icon="tabler-printer"
          @click="print"
        >
          طباعة
        </VBtn>
      </div>
    </div>

    <VCard class="mb-4">
      <VTable density="compact">
        <tbody>
          <tr
            v-for="[key, label] in summary"
            :key="key"
          >
            <th>{{ label }}</th>
            <td>{{ money(totals[key]) }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard
      title="السلف"
      class="mb-4"
    >
      <VCardText v-if="!advances.length">
        لا توجد سلف
      </VCardText>
      <div
        v-for="a in advances"
        :key="a.id"
        class="px-4 pb-4"
      >
        <div class="font-weight-medium mb-1">
          {{ a.date }} · {{ money(a.amount) }} · {{ advanceStatus[a.status] ?? a.status }}
          <span v-if="a.status === 'disbursed' || a.status === 'repaid'"> · مسدد {{ money(a.repaid) }} · متبقٍ {{ money(a.remaining) }}</span>
        </div>
        <div class="text-body-2 text-medium-emphasis mb-1">
          {{ a.reason }}
        </div>
        <VTable
          v-if="a.schedule.length"
          density="compact"
        >
          <thead>
            <tr>
              <th>الشهر</th>
              <th>القسط</th>
              <th>الحالة</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in a.schedule"
              :key="`${row.year}-${row.month}`"
            >
              <td>{{ row.month }}/{{ row.year }}</td>
              <td>{{ money(row.amount) }}</td>
              <td>{{ installmentStatus[row.status] ?? row.status }}</td>
            </tr>
          </tbody>
        </VTable>
      </div>
    </VCard>

    <VCard
      title="الإضافات والخصومات"
      class="mb-4"
    >
      <VCardText v-if="!adjustments.length">
        لا توجد إضافات أو خصومات
      </VCardText>
      <VTable
        v-else
        density="compact"
      >
        <thead>
          <tr>
            <th>الشهر</th>
            <th>النوع</th>
            <th>المبلغ</th>
            <th>السبب</th>
            <th>الحالة</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="r in adjustments"
            :key="r.id"
          >
            <td>
              {{ r.month }}/{{ r.year }}
              <div
                v-if="r.original"
                class="text-caption"
              >
                مُرحّل من {{ r.original }}
              </div>
            </td>
            <td>{{ r.type === 'addition' ? 'إضافة' : 'خصم' }}<span v-if="r.installment"> (قسط)</span></td>
            <td>{{ money(r.amount) }}</td>
            <td>{{ r.reason }}</td>
            <td>{{ r.applied ? (r.type === 'addition' ? 'صُرف مع الراتب' : 'خُصم من الراتب') : (adjustmentStatus[r.status] ?? r.status) }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard title="الرواتب الشهرية">
      <VCardText v-if="!salaries.length">
        لا توجد رواتب
      </VCardText>
      <VTable
        v-else
        density="compact"
      >
        <thead>
          <tr>
            <th>الشهر</th>
            <th>الاستحقاقات</th>
            <th>الخصومات</th>
            <th>منها سلف</th>
            <th>الصافي</th>
            <th>الحالة</th>
            <th>تاريخ الصرف</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="s in salaries"
            :key="s.id"
          >
            <td>{{ s.month }}/{{ s.year }}</td>
            <td>{{ money(s.income) }}</td>
            <td>{{ money(s.deductions) }}</td>
            <td>{{ money(s.advance) }}</td>
            <td>{{ money(s.net) }}</td>
            <td>{{ s.status_label }}</td>
            <td>{{ s.status === 'paid' ? s.payment_date : '—' }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<style>
@media print {
  .no-print,
  .layout-vertical-nav,
  .layout-navbar,
  .layout-footer {
    display: none !important;
  }

  .layout-content-wrapper {
    padding-inline-start: 0 !important;
  }
}
</style>
