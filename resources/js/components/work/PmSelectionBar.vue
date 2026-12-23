<script setup lang="ts">
import { goListExport } from '@/utils/listExport'
import type { ListExportFormat } from '@/utils/listExport'

// شريط التحديد مثل CRM؛ الإجراء الوحيد المتاح خادمياً لهذه القوائم هو تصدير المحدد
const props = defineProps<{
  selected: number[]
  total: number
  exportUrl: string
  formats: { value: ListExportFormat; title: string }[]
}>()

const emit = defineEmits<{ selectAll: []; clear: [] }>()

const exportSelected = (format: ListExportFormat) => goListExport(props.exportUrl, format, { ids: props.selected.join(',') })
</script>

<template>
  <div v-if="selected.length" class="d-flex flex-wrap align-center gap-2 pa-3" role="region" aria-label="إجراءات المحدد">
    <span class="font-weight-medium">محدد: {{ selected.length }}</span>
    <VBtn v-if="selected.length < Math.min(total, 500)" variant="text" @click="emit('selectAll')">
      تحديد الكل ({{ Math.min(total, 500) }})
    </VBtn>
    <VBtn v-for="f in formats" :key="f.value" variant="tonal" prepend-icon="tabler-download" @click="exportSelected(f.value)">
      {{ f.title }}
    </VBtn>
    <VBtn variant="text" color="secondary" @click="emit('clear')">
      إلغاء التحديد
    </VBtn>
  </div>
</template>
