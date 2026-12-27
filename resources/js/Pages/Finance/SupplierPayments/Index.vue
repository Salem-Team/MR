<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { Head, router } from '@inertiajs/vue3'
import { paymentMethodLabel } from '@/constants/paymentMethods'

defineProps<{
  payments: { data: any[]; current_page: number; last_page: number }
  suppliers: { id: number; name: string }[]
  filters: { supplier_id: number | null }
  can: { create: boolean; delete: boolean }
}>()

const { showConfirmDelete } = useDialog()

const load = (supplierId: number | null, page = 1) => router.get('/finance/supplier-payments', {
  supplier_id: supplierId || undefined,
  page,
}, { preserveState: true, preserveScroll: true })

async function destroy(p: any) {
  if (await showConfirmDelete('حذف الدفعة يعكس قيدها المحاسبي. هل أنت متأكد؟'))
    router.delete(`/finance/supplier-payments/${p.supplier_id}/${p.id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="دفعات الموردين" />

  <div dir="rtl">
    <AppPageHeader
      title="دفعات الموردين"
      icon="tabler-truck"
    >
      <template #actions>
        <VBtn
          v-if="can.create"
          color="primary"
          prepend-icon="tabler-plus"
          @click="router.visit('/finance/supplier-payments/create')"
        >
          دفعة جديدة
        </VBtn>
      </template>
    </AppPageHeader>

    <DsTableCard title="قائمة دفعات الموردين">
      <template #tools>
      <AppAutocomplete
        :model-value="filters.supplier_id"
        :items="suppliers.map(s => ({ title: s.name, value: s.id }))"
        placeholder="المورد"
        aria-label="المورد"
        hide-details
        density="compact"
        clearable
        style="max-inline-size: 360px; min-inline-size: 220px;"
        @update:model-value="load($event)"
      />
      </template>

    <VTable>
      <thead>
        <tr>
          <th>التاريخ</th>
          <th>المورد</th>
          <th>المبلغ</th>
          <th>طريقة الدفع</th>
          <th>الحساب البنكي</th>
          <th>المشروع / مركز التكلفة</th>
          <th>ملاحظات</th>
          <th />
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="p in payments.data"
          :key="p.id"
        >
          <td>{{ p.payment_date?.slice(0, 10) }}</td>
          <td>{{ p.supplier?.name }}</td>
          <td>{{ Number(p.amount).toLocaleString('en-US', { minimumFractionDigits: 2 }) }}</td>
          <td>{{ paymentMethodLabel(p.payment_method) }}</td>
          <td>{{ p.bank_account?.account_name || '—' }}</td>
          <td>{{ p.project?.name || p.cost_center?.name || '—' }}</td>
          <td>{{ p.notes }}</td>
          <td>
            <AppCrudActions
              :can="{ delete: true }"
              :show-delete-button="can.delete"
              external-confirm
              @delete="destroy(p)"
            />
          </td>
        </tr>
        <tr v-if="!payments.data.length">
          <td
            colspan="8"
            class="text-center text-medium-emphasis"
          >
            لا توجد دفعات
          </td>
        </tr>
      </tbody>
    </VTable>

    <CrmPagination
      v-if="payments.last_page > 1"
      class="pa-3"
      :model-value="payments.current_page"
      :length="payments.last_page"
      @update:model-value="load(filters.supplier_id, $event)"
    />
    </DsTableCard>
  </div>
</template>
