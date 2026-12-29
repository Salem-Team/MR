<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { usePermission } from '@/composables/usePermission'
import DsTableCard from '@/components/DsTableCard.vue'

defineProps<{
  counts: Array<{ id: number; warehouse: string | null; count_date: string; status: string; lines_count: number; notes: string | null }>
  warehouses: Array<{ id: number; name: string }>
}>()

const { hasPermission } = usePermission()
const open = ref(false)
const form = useForm({ warehouse_id: null as number | null, count_date: new Date().toISOString().slice(0, 10), notes: '' })
const save = () => form.post('/inventory/counts', { onSuccess: () => { open.value = false } })
</script>

<template>
  <Head title="الجرد السنوي" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" title="الجرد السنوي" icon="tabler-clipboard-check">
        <template #actions>
          <VBtn v-if="hasPermission('warehouses.count.create')" variant="flat" color="white" prepend-icon="tabler-plus" @click="open = true">جرد جديد</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <DsTableCard title="جلسات الجرد">
      <VTable v-mobile-cards>
        <thead>
          <tr><th>رقم</th><th>المخزن</th><th>التاريخ</th><th>عدد الأصناف</th><th>الحالة</th><th>ملاحظة</th><th>الإجراء</th></tr>
        </thead>
        <tbody>
          <tr v-for="c in counts" :key="c.id">
            <td>{{ c.id }}</td><td>{{ c.warehouse }}</td><td>{{ c.count_date }}</td><td>{{ c.lines_count }}</td>
            <td><VChip :color="c.status === 'approved' ? 'success' : 'warning'" size="small">{{ c.status === 'approved' ? 'معتمد' : 'مفتوح' }}</VChip></td>
            <td>{{ c.notes || '—' }}</td>
            <td><VBtn color="primary" size="small" variant="tonal" prepend-icon="tabler-eye" @click="router.visit(`/inventory/counts/${c.id}`)">فتح</VBtn></td>
          </tr>
          <tr v-if="!counts.length"><td colspan="7" class="text-center text-medium-emphasis pa-6">لا توجد جلسات جرد</td></tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="open" title="جرد جديد" :loading="form.processing" :max-width="520" @close="open = false" @submit="save">
      <div class="d-flex flex-column gap-3">
        <VSelect v-model="form.warehouse_id" label="المخزن *" :items="warehouses" item-title="name" item-value="id" :error-messages="form.errors.warehouse_id" />
        <VTextField v-model="form.count_date" type="date" label="تاريخ الجرد *" :error-messages="form.errors.count_date" />
        <VTextarea v-model="form.notes" label="ملاحظة" rows="2" :error-messages="form.errors.notes" />
      </div>
    </FormDialogShell>
  </div>
</template>
