<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
interface Props {
  page: number
  itemsPerPage: number
  totalItems: number
}

interface Emit {
  (e: 'update:page', value: number): void
}

defineProps<Props>()

const emit = defineEmits<Emit>()

function updatePage(value: number) {
  emit('update:page', value)
}
</script>

<template>
  <div v-if="totalItems > itemsPerPage">
    <VDivider />

    <div class="d-flex justify-center px-6 py-3">
      <CrmPagination
        :model-value="page"
        :length="Math.ceil(totalItems / itemsPerPage)"
        @update:model-value="updatePage"
      />
    </div>
  </div>
</template>
