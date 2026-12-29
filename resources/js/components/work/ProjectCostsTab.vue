<script setup lang="ts">
import { formatDate } from '@/utils/date'
import { formatMoney } from '@/components/finance/overviewFormat'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

export interface ProjectCosts {
  center: { code: string; name: string } | null
  currency: string
  actual: number
  /** المفتاح غائب = محجوبة، null = لم تُحدد */
  boq?: number | null
  boq_remaining?: number | null
  estimate?: number | null
  remaining?: number | null
  spend_pct?: number | null
  sources: Array<{ key: string; label: string; amount: number }>
  lines: Array<{ date: string; source: string; description: string | null; amount: number }>
  lines_count: number
}

const props = defineProps<{ costs: ProjectCosts }>()

const money = (value: number | null | undefined) => value == null ? 'لم تُحدد' : formatMoney(value, props.costs.currency)
</script>

<template>
  <VCard class="mb-4">
    <VCardTitle>مركز التكلفة</VCardTitle>
    <VCardSubtitle>{{ costs.center ? `${costs.center.code} - ${costs.center.name}` : 'لا يوجد مركز تكلفة لهذا المشروع' }}</VCardSubtitle>
    <VCardText class="d-flex flex-wrap gap-6">
      <template v-if="'boq' in costs">
        <div>
          <div class="text-body-2 text-medium-emphasis">المقايسة المسعّرة</div>
          <strong>{{ costs.boq == null ? 'لم تُجمّد' : money(costs.boq) }}</strong>
        </div>
        <div v-if="costs.boq_remaining != null">
          <div class="text-body-2 text-medium-emphasis">المقايسة ناقص المصروف</div>
          <strong :class="{ 'text-error': costs.boq_remaining < 0 }">{{ money(costs.boq_remaining) }}</strong>
        </div>
      </template>
      <div v-if="'estimate' in costs">
        <div class="text-body-2 text-medium-emphasis">التقديرية</div>
        <strong>{{ money(costs.estimate) }}</strong>
      </div>
      <div>
        <div class="text-body-2 text-medium-emphasis">الفعلي</div>
        <strong>{{ money(costs.actual) }}</strong>
      </div>
      <template v-if="'estimate' in costs">
        <div>
          <div class="text-body-2 text-medium-emphasis">المتبقي</div>
          <strong :class="{ 'text-error': (costs.remaining ?? 0) < 0 }">{{ money(costs.remaining) }}</strong>
        </div>
        <div>
          <div class="text-body-2 text-medium-emphasis">نسبة الصرف</div>
          <strong>{{ costs.spend_pct == null ? 'لم تُحدد' : `${costs.spend_pct}%` }}</strong>
        </div>
      </template>
    </VCardText>
  </VCard>

  <VCard class="mb-4">
    <VCardTitle>الفعلي حسب المصدر</VCardTitle>
    <VTable>
      <tbody>
        <tr v-for="s in costs.sources" :key="s.key">
          <td>{{ s.label }}</td>
          <td class="text-end">{{ money(s.amount) }}</td>
        </tr>
        <tr>
          <td><strong>الإجمالي</strong></td>
          <td class="text-end"><strong>{{ money(costs.actual) }}</strong></td>
        </tr>
      </tbody>
    </VTable>
  </VCard>

  <VCard>
    <VCardTitle>بنود التكلفة</VCardTitle>
    <VCardSubtitle v-if="costs.lines_count > costs.lines.length">معروض أحدث {{ costs.lines.length }} من {{ costs.lines_count }} بند</VCardSubtitle>
    <DsEmptyState v-if="!costs.lines.length" title="لا توجد تكاليف على هذا المشروع" />
    <VTable v-else v-mobile-cards hover>
      <thead>
        <tr>
          <th>التاريخ</th>
          <th>المصدر</th>
          <th>البيان</th>
          <th>المبلغ</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(line, i) in costs.lines" :key="i">
          <td>{{ formatDate(line.date) }}</td>
          <td>{{ line.source }}</td>
          <td>{{ line.description ?? '—' }}</td>
          <td>{{ money(line.amount) }}</td>
        </tr>
      </tbody>
    </VTable>
  </VCard>
</template>
