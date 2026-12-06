<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

interface LeadStatusRow { id: number; key: string; name: string; color: string | null; sort_order: number; is_default: boolean; is_active: boolean; clients_count?: number }

defineProps<{ statuses: LeadStatusRow[] }>()
const open = defineModel<boolean>({ default: false })

const blank = () => ({ id: null as number | null, key: '', name: '', color: '#7367F0', sort_order: 0, is_default: false, is_active: true })
const form = ref(blank())
const errors = ref<Record<string, string>>({})
const opts = { preserveScroll: true, preserveState: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { errors.value = {}; form.value = blank() } }

function edit(s: LeadStatusRow) {
  form.value = { id: s.id, key: s.key, name: s.name, color: s.color || '#7367F0', sort_order: s.sort_order, is_default: s.is_default, is_active: s.is_active }
}
function save() {
  const { id, key, ...rest } = form.value
  if (id) router.put(`/clients/lead-statuses/${id}`, rest, opts)
  else router.post('/clients/lead-statuses', { key, ...rest }, opts)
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
                <VBtn icon="tabler-edit" size="small" variant="text" @click="edit(s)" />
                <VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="remove(s)" />
              </td>
            </tr>
          </tbody>
        </VTable>
        <VRow>
          <VCol cols="12" md="4"><AppTextField v-model="form.name" label="اسم المرحلة *" /></VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.key" label="المفتاح (إنجليزي) *" :disabled="!!form.id" />
          </VCol>
          <VCol cols="6" md="2"><AppTextField v-model="form.color" label="اللون" type="color" /></VCol>
          <VCol cols="6" md="2"><AppTextField v-model.number="form.sort_order" label="الترتيب" type="number" min="0" /></VCol>
          <VCol cols="6"><VSwitch v-model="form.is_default" label="افتراضية" density="compact" hide-details /></VCol>
          <VCol cols="6"><VSwitch v-model="form.is_active" label="مفعلة" density="compact" hide-details /></VCol>
        </VRow>
      </VCardText>
      <VCardActions>
        <VBtn color="primary" variant="elevated" @click="save">{{ form.id ? 'حفظ التعديل' : 'إضافة مرحلة' }}</VBtn>
        <VBtn v-if="form.id" variant="text" @click="form = blank()">إلغاء التعديل</VBtn>
        <VSpacer />
        <VBtn variant="text" @click="open = false">إغلاق</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
