import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useDashboardStore = defineStore('dashboard', () => {
  const startDate = ref('')
  const endDate = ref('')
  const periodLabel = ref('last_30_days')

  const updatePeriod = (start: string, end: string, label: string) => {
    startDate.value = start
    endDate.value = end
    periodLabel.value = label
  }

  return {
    startDate,
    endDate,
    periodLabel,
    updatePeriod,
  }
})
