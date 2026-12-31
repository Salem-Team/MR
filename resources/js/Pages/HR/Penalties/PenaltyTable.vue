<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

defineProps<{ rows: any[]; showEmployee?: boolean; canRemove?: boolean }>()
defineEmits<{ remove: [row: any] }>()

const DEDUCTION: Record<string, { title: string; color: string }> = {
  pending: { title: 'بانتظار الاعتماد', color: 'warning' },
  approved: { title: 'معتمد', color: 'success' },
  rejected: { title: 'ملغي', color: 'secondary' },
}
</script>

<template>
  <VTable v-if="rows.length">
    <thead>
      <tr>
        <th v-if="showEmployee">الكود</th>
        <th v-if="showEmployee">الموظف</th>
        <th v-if="showEmployee">الموبايل</th>
        <th>النوع</th>
        <th>التاريخ</th>
        <th>السبب</th>
        <th>الخصم</th>
        <th>سجّلها</th>
        <th v-if="canRemove" />
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in rows" :key="row.id">
        <td v-if="showEmployee">{{ row.user?.employee_code || '—' }}</td>
        <td v-if="showEmployee">
          <Link :href="`/hr/employees/${row.user?.id}`" class="font-weight-medium">{{ row.user?.name }}</Link>
          <div v-if="row.user?.email" class="text-caption text-disabled">
            {{ row.user?.email }}
          </div>
        </td>
        <td v-if="showEmployee"><bdi dir="ltr">{{ row.user?.phone || '—' }}</bdi></td>
        <td>{{ row.type }}</td>
        <td><bdi dir="ltr">{{ row.date }}</bdi></td>
        <td>{{ row.reason }}</td>
        <td>
          <template v-if="row.deduction_status">
            <span v-if="row.deduction !== null">{{ row.deduction }} (راتب <bdi dir="ltr">{{ row.deduction_month }}</bdi>)</span>
            <VChip size="x-small" variant="tonal" class="ms-1" :color="DEDUCTION[row.deduction_status]?.color">{{ DEDUCTION[row.deduction_status]?.title }}</VChip>
          </template>
          <template v-else>بدون خصم</template>
        </td>
        <td>{{ row.created_by || '-' }}</td>
        <td v-if="canRemove" class="text-end">
          <VBtn icon size="small" variant="text" color="error" aria-label="حذف" @click="$emit('remove', row)">
            <VIcon size="18" icon="tabler-trash" />
          </VBtn>
        </td>
      </tr>
    </tbody>
  </VTable>
  <DsEmptyState v-else compact title="لا توجد عقوبات" icon="tabler-gavel" />
</template>
