<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import StageFormDialog from '@/components/StageFormDialog.vue'

interface LeadStatusRow { id: number; key: string; name: string; name_en?: string | null; color: string | null; sort_order: number; probability?: number; expected_days?: number; is_default: boolean; is_active: boolean; clients_count?: number }

defineProps<{ statuses: LeadStatusRow[] }>()
const open = defineModel<boolean>({ default: false })

const formOpen = ref(false)
const editing = ref<LeadStatusRow | null>(null)
const errors = ref<Record<string, string>>({})
const opts = { preserveScroll: true, preserveState: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { errors.value = {} } }

function openForm(s: LeadStatusRow | null = null) {
  editing.value = s
  errors.value = {}
  formOpen.value = true
}
function remove(s: LeadStatusRow) {
  if (confirm(`حذف المرحلة «${s.name}»؟`)) router.delete(`/clients/lead-statuses/${s.id}`, opts)
}
</script>

<template>
  <VDialog v-model="open" max-width="720">
    <VCard title="إدارة مراحل المتابعة">
      <VCardText>
        <VAlert v-if="Object.keys(errors).length" type="error" variant="tonal" class="mb-3" density="compact">
          <div v-for="(m, k) in errors" :key="k">{{ m }}</div>
        </VAlert>
        <VTable density="compact" class="mb-4">
          <thead><tr><th>المرحلة</th><th>الترتيب</th><th>العملاء</th><th /></tr></thead>
          <tbody>
            <tr v-for="s in statuses" :key="s.id">
              <td>
                <VChip size="small" :color="s.color || undefined" variant="elevated">{{ s.name }}</VChip>
                <VChip v-if="s.is_default" size="x-small" class="ms-1">افتراضية</VChip>
                <VChip v-if="!s.is_active" size="x-small" class="ms-1">معطلة</VChip>
              </td>
              <td>{{ s.sort_order }}</td>
              <td>{{ s.clients_count ?? 0 }}</td>
              <td class="text-no-wrap">
                <VBtn icon="tabler-edit" size="small" variant="text" @click="openForm(s)" />
                <VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="remove(s)" />
              </td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
      <VCardActions>
        <VBtn color="primary" variant="elevated" prepend-icon="tabler-plus" @click="openForm()">إضافة مرحلة</VBtn>
        <VSpacer />
        <VBtn variant="text" @click="open = false">إغلاق</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
  <StageFormDialog v-model="formOpen" :stage="editing" :stages="statuses" />
</template>
