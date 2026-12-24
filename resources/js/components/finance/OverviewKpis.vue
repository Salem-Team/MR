<script setup lang="ts">
import { computed } from 'vue'
import { formatMoney } from './overviewFormat'

interface Figure { value: number; previous: number }

const props = defineProps<{
  ledger: { revenue: Figure; expenses: Figure; net: Figure; cash: Figure }
}>()

const cards = computed(() => [
  { title: 'الإيرادات', icon: 'tabler-trending-up', ...props.ledger.revenue, goodWhenUp: true, against: 'عن الفترة السابقة' },
  { title: 'المصروفات', icon: 'tabler-trending-down', ...props.ledger.expenses, goodWhenUp: false, against: 'عن الفترة السابقة' },
  { title: 'صافي الربح', icon: 'tabler-chart-line', ...props.ledger.net, goodWhenUp: true, against: 'عن الفترة السابقة' },
  { title: 'النقدية والبنوك', icon: 'tabler-building-bank', ...props.ledger.cash, goodWhenUp: true, against: 'عن أول الفترة' },
].map((card) => {
  const change = card.value - card.previous

  return {
    ...card,
    change,
    percent: card.previous ? Math.round(Math.abs(change / card.previous) * 100) : null,
    good: (change > 0) === card.goodWhenUp,
  }
}))
</script>

<template>
  <VRow class="mb-2">
    <VCol
      v-for="card in cards"
      :key="card.icon"
      cols="12"
      sm="6"
      lg="3"
    >
      <VCard class="h-100">
        <VCardText>
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-body-1 text-medium-emphasis">{{ card.title }}</span>
            <VAvatar
              rounded
              size="36"
              color="info"
              variant="tonal"
            >
              <VIcon
                :icon="card.icon"
                size="20"
              />
            </VAvatar>
          </div>
          <div class="text-h4 font-weight-bold mb-2">
            {{ formatMoney(card.value) }}
          </div>
          <div class="text-body-2 text-medium-emphasis d-flex flex-wrap align-center gap-1">
            <template v-if="Math.abs(card.change) < 0.01">
              بدون تغيير {{ card.against }}
            </template>
            <template v-else>
              <VIcon
                :icon="card.change > 0 ? 'tabler-arrow-up' : 'tabler-arrow-down'"
                :color="card.good ? 'success' : 'error'"
                size="16"
              />
              <span>{{ card.change > 0 ? 'أعلى' : 'أقل' }} بـ {{ formatMoney(Math.abs(card.change)) }}<template v-if="card.percent !== null"> ({{ card.percent.toLocaleString('ar-EG') }}٪)</template> {{ card.against }}</span>
            </template>
          </div>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
