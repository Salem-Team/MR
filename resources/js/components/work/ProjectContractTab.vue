<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { computed } from 'vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import { formatDate } from '@/utils/date'

export interface ProjectContract {
  number: string
  execution_type: 'cost_plus' | 'boq' | 'lump_sum' | null
  fee_percent: number | null
  value: number
  currency: string
  payment_schedules: Array<{ id: number; title: string; amount: number | null; due_date: string | null; status: string; status_label: string }>
  links: { contract: string; price_quote: string | null; boq: string | null; client: string | null }
}

const props = defineProps<{ contract: ProjectContract; /** التكلفة الفعلية، لمن يراها */ actual?: number | null }>()

const money = (value: number | null) => value == null ? '—' : new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(value)
const typeLabel = computed(() => ({ cost_plus: 'Cost Plus', boq: 'BOQ', lump_sum: 'Lump Sum' })[props.contract.execution_type!])
const paid = computed(() => props.contract.payment_schedules.filter(r => r.status === 'paid').reduce((sum, r) => sum + (r.amount ?? 0), 0))
const paidPercent = computed(() => props.contract.value > 0 ? Math.round((paid.value / props.contract.value) * 100) : 0)
const documents = computed(() => [
  { title: 'العقد', icon: 'tabler-file-certificate', href: props.contract.links.contract },
  { title: 'عرض السعر', icon: 'tabler-file-invoice', href: props.contract.links.price_quote },
  { title: 'المقايسة', icon: 'tabler-list-details', href: props.contract.links.boq },
  { title: 'المعاينة والتصميمات', icon: 'tabler-route', href: props.contract.links.client },
].filter((d): d is { title: string; icon: string; href: string } => Boolean(d.href)))
</script>

<template>
  <VRow dense class="mb-3">
    <VCol cols="12" sm="4">
      <VCard variant="outlined" class="fill-height">
        <VCardText>
          <div class="text-body-2 text-medium-emphasis">
            قيمة العقد{{ typeLabel ? ` (${typeLabel})` : '' }}
          </div>
          <div class="text-h5 ds-number">
            {{ money(contract.value) }}
          </div>
          <div class="text-body-2 text-medium-emphasis">
            {{ contract.currency }} · {{ contract.number }}
          </div>
        </VCardText>
      </VCard>
    </VCol>
    <VCol v-if="contract.execution_type === 'cost_plus'" cols="12" sm="4">
      <VCard variant="outlined" class="fill-height">
        <VCardText>
          <div class="text-body-2 text-medium-emphasis">
            نسبة الأتعاب
          </div>
          <div class="text-h5 ds-number">
            {{ contract.fee_percent != null ? `${contract.fee_percent}%` : '—' }}
          </div>
        </VCardText>
      </VCard>
    </VCol>
    <VCol v-if="contract.execution_type === 'cost_plus' && contract.fee_percent != null && actual != null" cols="12" sm="4">
      <VCard variant="outlined" class="fill-height">
        <VCardText>
          <div class="text-body-2 text-medium-emphasis">
            المستحق على العميل حتى الآن
          </div>
          <div class="text-h5 ds-number">
            {{ money(actual * (1 + contract.fee_percent / 100)) }}
          </div>
          <div class="text-body-2 text-medium-emphasis">
            تكلفة فعلية {{ money(actual) }} + أتعاب {{ money(actual * contract.fee_percent / 100) }}
          </div>
        </VCardText>
      </VCard>
    </VCol>
    <VCol cols="12" sm="4">
      <VCard variant="outlined" class="fill-height">
        <VCardText>
          <div class="text-body-2 text-medium-emphasis">
            المحصّل من الدفعات
          </div>
          <div class="text-h5 ds-number">
            {{ money(paid) }}
          </div>
          <div class="text-body-2 text-medium-emphasis">
            {{ paidPercent }}% من العقد
          </div>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>

  <VCard variant="flat" class="glass-card data-table-card mb-4">
    <PmTableToolbar title="جدول الدفعات" icon="tabler-calendar-dollar" />
    <VTable v-if="contract.payment_schedules.length" v-mobile-cards hover>
      <thead>
        <tr>
          <th scope="col">#</th>
          <th scope="col">الدفعة</th>
          <th scope="col">الاستحقاق</th>
          <th scope="col">المبلغ</th>
          <th scope="col">الحالة</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, i) in contract.payment_schedules" :key="row.id">
          <td class="text-medium-emphasis">{{ i + 1 }}</td>
          <td>{{ row.title }}</td>
          <td class="text-no-wrap">{{ row.due_date ? formatDate(row.due_date) : '—' }}</td>
          <td class="ds-currency text-no-wrap">{{ money(row.amount) }}</td>
          <td>
            <VChip size="small" variant="tonal" label :color="row.status === 'paid' ? 'success' : undefined" :prepend-icon="row.status === 'paid' ? 'tabler-circle-check' : 'tabler-clock'">
              {{ row.status_label }}
            </VChip>
          </td>
        </tr>
      </tbody>
    </VTable>
    <VCardText v-else class="text-medium-emphasis">
      لا توجد دفعات مسجلة على العقد.
    </VCardText>
  </VCard>

  <div class="d-flex flex-wrap gap-2">
    <VBtn
      v-for="doc in documents"
      :key="doc.title"
      variant="tonal"
      color="primary"
      min-height="44"
      :prepend-icon="doc.icon"
      @click="router.visit(doc.href)"
    >
      {{ doc.title }}
    </VBtn>
  </div>
</template>
