<script setup lang="ts">
import { Head } from '@inertiajs/vue3'

const props = defineProps<{
  estimate: {
    id: number
    estimate_number: string
    client_name: string
    client_email: string | null
    client_phone: string | null
    client_address: string | null
    items: Array<{ description: string; quantity: number; rate: number; amount: number }>
    subtotal: number
    tax_rate: number
    tax_amount: number
    total: number
    currency: string
    status: string
    status_label: string
    estimate_date: string
    expiry_date: string | null
    description: string | null
    notes: string | null
    created_at: string
    creator: { name: string } | null
  }
}>()

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function statusColor() {
  const map: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    accepted: 'success',
    rejected: 'error',
    expired: 'default',
  }
  return map[props.estimate.status] || 'default'
}
</script>

<template>
  <Head :title="`تقدير ${estimate.estimate_number}`" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-3">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="tonal" size="48">
              <VIcon icon="tabler-file-estimate" size="24" />
            </VAvatar>
            <div>
              <h2 class="text-h5 mb-1">
                {{ estimate.estimate_number }}
              </h2>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ estimate.client_name }} — {{ estimate.estimate_date }}
              </p>
            </div>
          </div>
          <div class="d-flex gap-2">
            <VBtn variant="text" href="/finance/estimates">
              <VIcon icon="tabler-arrow-right" start />
              رجوع
            </VBtn>
            <VBtn
              v-if="['draft', 'sent'].includes(estimate.status)"
              color="primary"
              variant="tonal"
              :href="`/finance/estimates/${estimate.id}/edit`"
            >
              <VIcon icon="tabler-edit" start />
              تعديل
            </VBtn>
          </div>
        </VCardTitle>

        <VDivider />

        <VCardText>
          <VRow>
            <VCol cols="12" md="6">
              <div class="text-caption text-medium-emphasis mb-1">
                العميل
              </div>
              <p class="text-body-1 font-weight-medium">
                {{ estimate.client_name }}
              </p>
              <template v-if="estimate.client_email">
                <p class="text-body-2 text-medium-emphasis">
                  {{ estimate.client_email }}
                </p>
              </template>
              <template v-if="estimate.client_phone">
                <p class="text-body-2 text-medium-emphasis">
                  {{ estimate.client_phone }}
                </p>
              </template>
              <template v-if="estimate.client_address">
                <p class="text-body-2 text-medium-emphasis">
                  {{ estimate.client_address }}
                </p>
              </template>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-caption text-medium-emphasis mb-1">
                الحالة
              </div>
              <VChip :color="statusColor()" size="small" label>
                {{ estimate.status_label }}
              </VChip>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-caption text-medium-emphasis mb-1">
                تاريخ التقدير
              </div>
              <p class="text-body-1">
                {{ estimate.estimate_date }}
              </p>
              <template v-if="estimate.expiry_date">
                <div class="text-caption text-medium-emphasis mt-1">
                  تاريخ الانتهاء
                </div>
                <p class="text-body-2">
                  {{ estimate.expiry_date }}
                </p>
              </template>
            </VCol>
          </VRow>

          <template v-if="estimate.items && estimate.items.length">
            <h6 class="mt-4 mb-2">
              الأصناف
            </h6>
            <VTable>
              <thead>
                <tr>
                  <th>الوصف</th>
                  <th>الكمية</th>
                  <th>السعر</th>
                  <th>المبلغ</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(item, index) in estimate.items"
                  :key="index"
                >
                  <td>{{ item.description || '—' }}</td>
                  <td>{{ item.quantity }}</td>
                  <td>{{ formatCurrency(item.rate ?? 0, estimate.currency) }}</td>
                  <td>{{ formatCurrency(item.amount ?? 0, estimate.currency) }}</td>
                </tr>
              </tbody>
            </VTable>
            <div class="d-flex justify-end mt-3">
              <div class="text-end finance-totals-block">
                <div class="d-flex justify-space-between mb-1">
                  <span>المجموع الفرعي:</span>
                  <span>{{ formatCurrency(estimate.subtotal, estimate.currency) }}</span>
                </div>
                <div class="d-flex justify-space-between mb-1">
                  <span>الضريبة ({{ estimate.tax_rate }}%):</span>
                  <span>{{ formatCurrency(estimate.tax_amount, estimate.currency) }}</span>
                </div>
                <VDivider class="my-2" />
                <div class="d-flex justify-space-between font-weight-bold">
                  <span>الإجمالي:</span>
                  <span>{{ formatCurrency(estimate.total, estimate.currency) }}</span>
                </div>
              </div>
            </div>
          </template>

          <template v-if="estimate.description">
            <div class="text-caption text-medium-emphasis mt-4 mb-1">
              الوصف
            </div>
            <p class="text-body-2">
              {{ estimate.description }}
            </p>
          </template>

          <template v-if="estimate.notes">
            <div class="text-caption text-medium-emphasis mt-3 mb-1">
              ملاحظات
            </div>
            <p class="text-body-2">
              {{ estimate.notes }}
            </p>
          </template>

          <p class="text-caption text-medium-emphasis mt-4 mb-0">
            تاريخ الإنشاء: {{ estimate.created_at }}
            <template v-if="estimate.creator">
              — أنشئ بواسطة: {{ estimate.creator.name }}
            </template>
          </p>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
