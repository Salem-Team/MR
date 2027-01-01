<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'

// نفس ترقيم قوائم CRM
// noun: يظهر الشريط دائماً مع «عرض x – y من z <noun>»
defineProps<{ page: number; lastPage: number; perPage: number; total: number; noun?: string }>()
const emit = defineEmits<{ page: [value: number] }>()
</script>

<template>
  <div v-if="noun ? total > 0 : total > 5" class="pm-pager pa-3" :class="{ 'pm-pager--summary': noun }">
    <CrmPagination :model-value="page" :length="lastPage" :show-single="!!noun" @update:model-value="(v: number) => emit('page', v)" />
    <span v-if="noun" class="pm-pager__summary text-body-2 text-medium-emphasis">عرض {{ Math.min((page - 1) * perPage + 1, total) }} – {{ Math.min(page * perPage, total) }} من {{ total }} {{ noun }}</span>
  </div>
</template>

<style scoped>
/* الترقيم في منتصف الصف */
.pm-pager {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  align-items: center;
  gap: 0.75rem;
}

.pm-pager--summary {
  justify-content: flex-start;
}

.pm-pager__summary {
  margin-inline-start: auto;
}
</style>
