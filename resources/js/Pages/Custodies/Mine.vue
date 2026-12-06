<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { formatDate } from '@/utils/date'

defineProps<{
  custodies: {
    data: Array<{
      id: number
      code: string
      amount: number | string
      total_expenses: number | string
      remaining_amount: number | string
      status: string
      status_label?: string
      given_at?: string | null
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}>()

function formatCurrency(amount: number | string) {
  const n = typeof amount === 'string' ? Number.parseFloat(amount) : amount
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(Number.isFinite(n) ? n : 0)
}

function statusColor(status: string) {
  const colors: Record<string, string> = {
    pending_accountant_approval: 'warning',
    pending_admin_approval: 'info',
    approved: 'success',
    closed: 'secondary',
    settled: 'primary',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function goPage(page: number, perPage: number) {
  router.get('/custodies/mine', { page, per_page: perPage }, { preserveState: true, preserveScroll: true })
}
</script>

<template>
  <Head title="عهودي" />

  <div class="custody-mine-page page-container pa-4" dir="rtl">
    <AppPageHeader
      variant="gradient"
      title="عهودي المالية"
      subtitle="العهود المسندة إليك. بعد اعتماد العهدة يمكنك تسجيل الأتعاب والمصروفات وإرفاق المستندات من صفحة كل عهدة."
      icon="tabler-user-dollar"
    />

    <VCard class="mt-4" rounded="lg">
      <VCardText v-if="!custodies?.data?.length" class="py-6">
        <DsEmptyState
          compact
          title="لا توجد عهد مسندة إليك"
          description="عندما تُسند إليك عهدة مالية ستظهر هنا مع حالتها والرصيد والمصروف."
          icon="tabler-user-dollar"
        />
      </VCardText>
      <div v-else class="table-wrap">
        <VTable class="custody-mine-table" density="comfortable">
          <thead>
            <tr>
              <th class="text-end">
                الكود
              </th>
              <th class="text-end">
                المبلغ
              </th>
              <th class="text-end">
                المصروف
              </th>
              <th class="text-end">
                المتبقي
              </th>
              <th class="text-end">
                تاريخ الإعطاء
              </th>
              <th class="text-end">
                الحالة
              </th>
              <th class="text-center">
                إجراء
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in custodies.data" :key="row.id">
              <td class="text-end font-weight-medium">
                {{ row.code }}
              </td>
              <td class="text-end">
                {{ formatCurrency(row.amount) }}
              </td>
              <td class="text-end">
                {{ formatCurrency(row.total_expenses) }}
              </td>
              <td class="text-end">
                {{ formatCurrency(row.remaining_amount) }}
              </td>
              <td class="text-end">
                {{ row.given_at ? formatDate(row.given_at) : '—' }}
              </td>
              <td class="text-end">
                <VChip :color="statusColor(row.status)" size="small" variant="tonal">
                  {{ row.status_label || row.status }}
                </VChip>
              </td>
              <td class="text-center">
                <Link :href="`/custodies/${row.id}`" class="text-decoration-none">
                  <VBtn color="primary" variant="tonal" size="small" prepend-icon="tabler-eye">
                    عرض
                  </VBtn>
                </Link>
              </td>
            </tr>
          </tbody>
        </VTable>
      </div>
      <VDivider v-if="custodies.last_page > 1" />
      <VCardActions v-if="custodies.last_page > 1" class="justify-center py-3">
        <VPagination
          :model-value="custodies.current_page"
          :length="custodies.last_page"
          rounded
          density="comfortable"
          @update:model-value="(p: number) => goPage(p, custodies.per_page)"
        />
      </VCardActions>
    </VCard>
  </div>
</template>

<style scoped>
.table-wrap {
  overflow-x: auto;
}
</style>
