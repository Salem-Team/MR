<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { formatMoney } from '@/components/finance/overviewFormat'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

interface Totals {
  gross: number
  due: number
  paid: number
  remaining: number
  retention: number
  pending: number
  unlinked_paid: number
  /** المفتاح غائب = محجوبة */
  cost?: number
}

export interface ProjectSubcontractors {
  currency: string
  canCreate: boolean
  totals: Totals
  rows: Array<Totals & {
    id: number
    name: string
    claims: Array<{ id: number; number: string; date: string; status: string; status_label: string; gross: number; net: number }>
  }>
}

const props = defineProps<{ projectId: number; data: ProjectSubcontractors }>()

const money = (value: number) => formatMoney(value, props.data.currency)
const colors: Record<string, string> = { draft: 'secondary', submitted: 'warning', approved: 'success', cancelled: 'error' }

const figures = (t: Totals) => [
  { label: 'أعمال معتمدة', value: t.gross },
  { label: 'المستحق', value: t.due },
  { label: 'المدفوع', value: t.paid },
  { label: 'المتبقي', value: t.remaining },
  { label: 'محتجز ضمان', value: t.retention },
  { label: 'تحت الاعتماد', value: t.pending },
  ...(t.cost === undefined ? [] : [{ label: 'التكلفة الفعلية', value: t.cost }]),
]
</script>

<template>
  <VCard class="mb-4">
    <VCardItem>
      <VCardTitle>إجمالي مقاولي الباطن</VCardTitle>
      <template
        v-if="data.canCreate"
        #append
      >
        <VBtn
          prepend-icon="tabler-plus"
          @click="router.visit(`/finance/subcontractor-claims/create?project_id=${projectId}`)"
        >
          مستخلص جديد
        </VBtn>
      </template>
    </VCardItem>
    <VCardText class="d-flex flex-wrap gap-6">
      <div
        v-for="f in figures(data.totals)"
        :key="f.label"
      >
        <div class="text-body-2 text-medium-emphasis">{{ f.label }}</div>
        <strong>{{ money(f.value) }}</strong>
      </div>
    </VCardText>
    <VCardText class="text-body-2 text-medium-emphasis">
      المستحق = صافي المستخلصات المعتمدة + المسترد من الدفعة المقدمة + المفرج عنه من المحتجز. المدفوع = الدفعات المسجلة على هذا المشروع فقط.
      التكلفة الفعلية من القيود: إجمالي الأعمال ناقص الخصومات الأخرى، ولا تشمل ضريبة القيمة المضافة. المسودات لا تدخل في التكلفة.
    </VCardText>
  </VCard>

  <VCard v-if="!data.rows.length">
    <DsEmptyState title="لا يوجد مقاولو باطن على هذا المشروع" />
  </VCard>

  <VCard
    v-for="row in data.rows"
    :key="row.id"
    class="mb-4"
  >
    <VCardTitle>{{ row.name }}</VCardTitle>
    <VCardText class="d-flex flex-wrap gap-6">
      <div
        v-for="f in figures(row)"
        :key="f.label"
      >
        <div class="text-body-2 text-medium-emphasis">{{ f.label }}</div>
        <strong>{{ money(f.value) }}</strong>
      </div>
    </VCardText>
    <VCardText v-if="row.unlinked_paid">
      <VAlert
        type="warning"
        variant="tonal"
        density="compact"
      >
        دفعات لهذا المقاول غير مربوطة بأي مشروع: {{ money(row.unlinked_paid) }}. غير محسوبة في المدفوع هنا.
      </VAlert>
    </VCardText>
    <VTable
      v-if="row.claims.length"
      v-mobile-cards
      hover
    >
      <thead>
        <tr>
          <th>رقم المستخلص</th>
          <th>التاريخ</th>
          <th>الحالة</th>
          <th>إجمالي الأعمال</th>
          <th>الصافي</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="claim in row.claims"
          :key="claim.id"
        >
          <td>
            <Link :href="`/finance/progress-claims/${claim.id}`">
              {{ claim.number }}
            </Link>
          </td>
          <td>{{ formatDate(claim.date) }}</td>
          <td>
            <VChip
              size="small"
              :color="colors[claim.status]"
            >
              {{ claim.status_label }}
            </VChip>
          </td>
          <td>{{ money(claim.gross) }}</td>
          <td>{{ money(claim.net) }}</td>
        </tr>
      </tbody>
    </VTable>
  </VCard>
</template>
