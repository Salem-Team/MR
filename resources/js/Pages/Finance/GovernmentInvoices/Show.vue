<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  governmentInvoice: {
    id: number
    invoice_number: string
    government_entity: string
    items: Array<{ description: string; quantity: number; rate: number; amount: number }>
    subtotal: number
    tax_rate: number
    tax_amount: number
    total: number
    currency: string
    status: string
    status_label: string
    invoice_date: string
    due_date: string | null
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
    submitted: 'info',
    approved: 'success',
    rejected: 'error',
    paid: 'success',
  }
  return map[props.governmentInvoice.status] || 'default'
}
</script>

<template>
  <Head :title="`فاتورة حكومية ${governmentInvoice.invoice_number}`" />

  <div class="gov-invoice-show-page" dir="rtl">
    <VCard class="show-header-card mb-5">
      <VCardText class="pa-5">
        <div class="d-flex align-center justify-space-between flex-wrap gap-3">
          <div class="d-flex align-center gap-3">
            <VAvatar color="warning" variant="tonal" size="48">
              <VIcon icon="tabler-building-government" size="24" />
            </VAvatar>
            <div>
              <h1 class="text-h5 font-weight-bold mb-1">
                {{ governmentInvoice.invoice_number }}
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ governmentInvoice.government_entity }}
              </p>
            </div>
          </div>
          <div class="d-flex gap-2">
            <VBtn variant="text" href="/finance/government-invoices">
              <VIcon icon="tabler-arrow-right" start />
              رجوع
            </VBtn>
            <VBtn
              v-if="['draft', 'submitted'].includes(governmentInvoice.status)"
              color="primary"
              variant="tonal"
              :href="`/finance/government-invoices/${governmentInvoice.id}/edit`"
            >
              <VIcon icon="tabler-edit" start />
              تعديل
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow class="mb-4">
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="pa-3 text-center">
            <div class="text-caption text-medium-emphasis mb-1">الحالة</div>
            <VChip :color="statusColor()" size="small" label>{{ governmentInvoice.status_label }}</VChip>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="pa-3 text-center">
            <div class="text-caption text-medium-emphasis mb-1">تاريخ الفاتورة</div>
            <div class="text-body-2 font-weight-bold">{{ formatDate(governmentInvoice.invoice_date) }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="pa-3 text-center">
            <div class="text-caption text-medium-emphasis mb-1">تاريخ الاستحقاق</div>
            <div class="text-body-2 font-weight-bold">{{ governmentInvoice.due_date ? formatDate(governmentInvoice.due_date) : '—' }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="pa-3 text-center">
            <div class="text-caption text-medium-emphasis mb-1">الإجمالي</div>
            <div class="text-body-1 font-weight-bold text-warning">{{ formatCurrency(governmentInvoice.total, governmentInvoice.currency) }}</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <VCol cols="12" md="8">
        <VCard class="content-card">
          <VCardTitle class="d-flex align-center gap-2 text-subtitle-1 font-weight-bold">
            <VIcon icon="tabler-list-details" size="20" />
            البنود
          </VCardTitle>
          <VDivider />
          <VCardText>
            <div v-if="governmentInvoice.items?.length" class="items-table-wrap">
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
                  <tr v-for="(item, index) in governmentInvoice.items" :key="index">
                    <td>{{ item.description || '—' }}</td>
                    <td>{{ item.quantity }}</td>
                    <td>{{ formatCurrency(item.rate ?? 0, governmentInvoice.currency) }}</td>
                    <td class="font-weight-bold text-warning">{{ formatCurrency(item.amount ?? 0, governmentInvoice.currency) }}</td>
                  </tr>
                </tbody>
              </VTable>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا توجد بنود"
              description="لم تتم إضافة بنود لهذه الفاتورة."
              icon="tabler-list-details"
            />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <VCard class="content-card totals-card mb-4">
          <VCardText>
            <div class="d-flex justify-space-between mb-2">
              <span>المجموع الفرعي:</span>
              <span>{{ formatCurrency(governmentInvoice.subtotal, governmentInvoice.currency) }}</span>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>الضريبة ({{ governmentInvoice.tax_rate }}%):</span>
              <span>{{ formatCurrency(governmentInvoice.tax_amount, governmentInvoice.currency) }}</span>
            </div>
            <VDivider class="my-2" />
            <div class="d-flex justify-space-between font-weight-bold">
              <span>الإجمالي:</span>
              <span class="text-warning">{{ formatCurrency(governmentInvoice.total, governmentInvoice.currency) }}</span>
            </div>
          </VCardText>
        </VCard>

        <VCard class="content-card">
          <VCardText>
            <div v-if="governmentInvoice.description" class="mb-3">
              <div class="text-caption text-medium-emphasis mb-1">الوصف</div>
              <p class="text-body-2 mb-0">{{ governmentInvoice.description }}</p>
            </div>
            <div v-if="governmentInvoice.notes" class="mb-3">
              <div class="text-caption text-medium-emphasis mb-1">ملاحظات</div>
              <p class="text-body-2 mb-0">{{ governmentInvoice.notes }}</p>
            </div>
            <p class="text-caption text-medium-emphasis mb-0">
              تاريخ الإنشاء: {{ formatDate(governmentInvoice.created_at) }}
              <template v-if="governmentInvoice.creator">
                — أنشئ بواسطة: {{ governmentInvoice.creator.name }}
              </template>
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.gov-invoice-show-page {
  padding: 12px;
}

.show-header-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
  background: linear-gradient(135deg, rgba(var(--v-theme-warning), 0.06), rgba(var(--v-theme-surface), 1));
}

.stat-card,
.content-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 12px !important;
}

.totals-card {
  background: rgba(var(--v-theme-warning), 0.04);
}

.items-table-wrap {
  overflow-x: auto;
}
</style>
