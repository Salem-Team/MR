<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'

const props = defineProps<{
  appreciations: { data: any[] }
  awardTypes: Array<{ id: number; name: string; icon?: string; color?: string }>
  filters: { award_type_id?: string; year?: string }
}>()

const list = computed(() => Array.isArray(props.appreciations?.data) ? props.appreciations.data : [])
const selectedType = ref(props.filters?.award_type_id || '')
const selectedYear = ref(props.filters?.year || '')

function refresh() {
  router.get('/hr/appreciations-board', {
    award_type_id: selectedType.value || undefined,
    year: selectedYear.value || undefined,
  }, { preserveState: true })
}

const awardTypeOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.awardTypes || []).map(t => ({ title: t.name, value: t.id.toString() })),
])
</script>

<template>
  <Head title="لوحة التقدير" />
  <div class="board-page" dir="rtl">
    <AppPageHeader
      title="لوحة الحوافز والتقدير"
      icon="tabler-award"
    />
    <div class="d-flex flex-wrap gap-4 mb-6">
      <VSelect v-model="selectedType" :items="awardTypeOptions" label="نوع التقدير" density="comfortable" hide-details class="input-cap-200" />
      <VTextField v-model="selectedYear" type="number" label="السنة" density="comfortable" hide-details class="input-cap-120" />
      <VBtn color="primary" @click="refresh">
        تطبيق
      </VBtn>
    </div>
    <VRow>
      <VCol v-for="item in list" :key="(item as any).id" cols="12" sm="6" md="4">
        <VCard class="pa-4">
          <div class="text-subtitle-2 text-medium-emphasis">
            {{ (item as any).user?.name }}
          </div>
          <div class="text-h6 mt-1">
            {{ (item as any).award_name }}
          </div>
          <div class="text-caption">
            {{ (item as any).award_date ? new Date((item as any).award_date).toLocaleDateString('ar-EG') : '' }}
          </div>
          <VBtn size="small" variant="tonal" class="mt-2" :href="`/hr/appreciations/${(item as any).id}`">
            عرض
          </VBtn>
        </VCard>
      </VCol>
    </VRow>
    <VCard v-if="list.length === 0">
      <DsEmptyState
        title="لا توجد عناصر."
        icon="tabler-award-off"
      />
    </VCard>
  </div>
</template>

<style scoped>
.board-page { padding: 24px; }
</style>
