<script setup lang="ts">
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  types: { value: string; title: string; count: number }[]
  type: string | null
  rows: any
}>()

const processing = ref(false)
const go = (type: string, page = 1) => router.get('/system/trash', { type, page }, { preserveScroll: true })

function restore(id: number) {
  router.post(`/system/trash/${props.type}/${id}/restore`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}
</script>

<template>
  <div>
    <Head title="سلة المحذوفات" />

    <div class="pa-4 pa-md-6" dir="rtl">
      <AppPageHeader title="سلة المحذوفات" icon="tabler-trash" />

      <div class="d-flex flex-wrap gap-2 mb-4">
        <VBtn
          v-for="t in types"
          :key="t.value"
          size="small"
          :variant="t.value === type ? 'flat' : 'tonal'"
          :color="t.value === type ? 'primary' : 'secondary'"
          @click="go(t.value)"
        >
          {{ t.title }} ({{ t.count }})
        </VBtn>
      </div>

      <VCard>
        <VTable v-if="rows?.data.length">
          <thead>
            <tr>
              <th>السجل</th>
              <th>تاريخ الحذف</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows.data" :key="row.id">
              <td class="font-weight-medium">{{ row.name }}</td>
              <td><bdi dir="ltr">{{ row.deleted_at }}</bdi></td>
              <td class="text-end">
                <VBtn size="small" variant="tonal" color="success" prepend-icon="tabler-restore" :disabled="processing" @click="restore(row.id)">
                  استعادة
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else compact title="لا توجد محذوفات" icon="tabler-trash" />

        <div v-if="type && rows?.last_page > 1" class="d-flex justify-center pa-3">
          <CrmPagination :model-value="rows.current_page" :length="rows.last_page" @update:model-value="page => go(type!, page)" />
        </div>
      </VCard>
    </div>
  </div>
</template>
