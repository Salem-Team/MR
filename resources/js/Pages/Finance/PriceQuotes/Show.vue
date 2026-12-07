<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import PriceQuoteLineEditor from '@/components/finance/PriceQuoteLineEditor.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { formatDate } from '@/utils/date'
import { openExportInNewTab } from '@/utils/listExport'

const props = defineProps<{
  quote: {
    id: number
    quote_number: string
    client_id: number | null
    client_name: string
    client_email: string | null
    client_phone: string | null
    client_address: string | null
    columns: PQColumn[] | null
    items: Record<string, unknown>[]
    tax_enabled: boolean
    tax_mode: 'none' | 'document' | 'per_line'
    document_tax_rate: number
    subtotal: number
    tax_amount: number
    total: number
    currency: string
    status: string
    status_label: string
    quote_date: string
    expiry_date: string | null
    description: string | null
    notes: string | null
    created_at: string | null
    creator: { name: string } | null
    import_source: string | null
    import_legacy_id: number | null
    contract: { id: number; contract_number: string; subject: string } | null
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean; convert_to_contract?: boolean }
}>()

const { canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.price_quotes.create',
    edit: 'finance.price_quotes.edit',
    delete: 'finance.price_quotes.delete',
  },
  () => props.can,
)

const canConvert = computed(() => Boolean(props.can?.convert_to_contract))
const canAccept = computed(() => canEdit.value && ['draft', 'sent'].includes(props.quote.status))
const canConvertNow = computed(() =>
  canConvert.value
  && props.quote.status === 'accepted'
  && !props.quote.contract
  && Boolean(props.quote.client_id),
)

const { showConfirm, showConfirmDelete } = useDialog()

const legacyMode = computed(() => props.quote.columns === null || (props.quote.columns ?? []).length === 0)

const importBadge = computed(() => {
  if (props.quote.import_source === 'estimate')
    return 'مستورد من تقدير'
  if (props.quote.import_source === 'proposal')
    return 'مستورد من مقترح'
  return null
})

function formatMoney(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    accepted: 'success',
    rejected: 'error',
    expired: 'warning',
  }
  return colors[status] || 'default'
}

function downloadPdf() {
  openExportInNewTab(`/finance/price-quotes/${props.quote.id}/export`, {})
}

function openPrintView() {
  openExportInNewTab(`/finance/price-quotes/${props.quote.id}/export`, {
    format: 'print',
    autoprint: 1,
  })
}

async function acceptQuote() {
  if (!(await showConfirm({
    title: 'قبول عرض السعر',
    message: 'هل تريد قبول هذا العرض؟ سيصبح جاهزاً للتحويل إلى عقد.',
    confirmText: 'قبول العرض',
    cancelText: 'إلغاء',
    variant: 'success',
  })))
    return

  router.post(`/finance/price-quotes/${props.quote.id}/accept`, {}, { preserveScroll: true })
}

async function convertToContract() {
  if (!(await showConfirm({
    title: 'تحويل إلى عقد',
    message: `سيتم إنشاء عقد مسودة للعميل «${props.quote.client_name}» بقيمة ${formatMoney(props.quote.total)} ${props.quote.currency}. لا يمكن تحويل العرض أكثر من مرة.`,
    confirmText: 'تحويل إلى عقد',
    cancelText: 'إلغاء',
    variant: 'success',
  })))
    return

  router.post(`/finance/price-quotes/${props.quote.id}/convert-to-contract`)
}

async function deleteQuote() {
  if (!(await showConfirmDelete('هل أنت متأكد من حذف عرض السعر؟')))
    return
  router.delete(`/finance/price-quotes/${props.quote.id}`, {
    preserveScroll: true,
    onSuccess: () => router.visit('/finance/price-quotes'),
  })
}
</script>

<template>
  <Head :title="`عرض سعر ${quote.quote_number}`" />

  <div class="premium-page-container show-page-layout price-quote-show-page" dir="rtl">
    <div class="page-header-wrapper mb-6">
      <VCard class="glass-card premium-header-card">
        <VCardText class="pa-4 pa-sm-6">
          <div class="d-flex align-start align-sm-center justify-space-between flex-column flex-sm-row gap-4">
            <div class="d-flex align-center gap-3 flex-grow-1 min-w-0">
              <VBtn
                icon
                variant="tonal"
                color="secondary"
                size="large"
                class="premium-back-btn flex-shrink-0"
                @click="router.visit('/finance/price-quotes')"
              >
                <VIcon icon="tabler-arrow-right" size="24" />
              </VBtn>
              <div class="stat-icon-wrapper primary-gradient flex-shrink-0 d-none d-sm-flex">
                <VIcon icon="tabler-file-text" size="32" />
              </div>
              <div class="min-w-0">
                <div class="d-flex flex-wrap align-center gap-2 mb-1">
                  <h1 class="text-h5 text-sm-h4 font-weight-bold text-truncate">
                    {{ quote.quote_number }}
                  </h1>
                  <VChip
                    :color="getStatusColor(quote.status)"
                    size="small"
                    variant="elevated"
                    class="status-chip-bold"
                    label
                  >
                    {{ quote.status_label }}
                  </VChip>
                  <VChip
                    v-if="importBadge"
                    size="small"
                    variant="outlined"
                    label
                  >
                    {{ importBadge }}
                  </VChip>
                </div>
                <p class="text-body-1 text-sm-h6 text-medium-emphasis mb-0 d-flex align-center text-truncate">
                  <VIcon icon="tabler-user" size="18" class="me-2 opacity-70 flex-shrink-0" />
                  <span class="text-truncate">{{ quote.client_name }}</span>
                </p>
              </div>
            </div>

            <div class="d-flex flex-wrap gap-2 w-100 w-sm-auto justify-stretch justify-sm-end">
              <VBtn
                color="success"
                variant="elevated"
                prepend-icon="tabler-download"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="downloadPdf"
              >
                تحميل PDF
              </VBtn>
              <VBtn
                color="secondary"
                variant="tonal"
                prepend-icon="tabler-printer"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="openPrintView"
              >
                طباعة
              </VBtn>
              <VBtn
                v-if="canAccept"
                color="success"
                variant="tonal"
                prepend-icon="tabler-circle-check"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="acceptQuote"
              >
                قبول العرض
              </VBtn>
              <VBtn
                v-if="canConvertNow"
                color="primary"
                variant="elevated"
                prepend-icon="tabler-file-handshake"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="convertToContract"
              >
                تحويل إلى عقد
              </VBtn>
              <VBtn
                v-if="quote.contract"
                color="info"
                variant="tonal"
                prepend-icon="tabler-link"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="router.visit(`/work/contracts/${quote.contract.id}`)"
              >
                عرض العقد
              </VBtn>
              <VBtn
                v-if="canEdit && ['draft', 'sent'].includes(quote.status)"
                color="primary"
                variant="tonal"
                prepend-icon="tabler-edit"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="router.visit(`/finance/price-quotes/${quote.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="canDelete && ['draft', 'sent'].includes(quote.status)"
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                class="premium-btn flex-grow-1 flex-sm-grow-0"
                @click="deleteQuote"
              >
                حذف
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>
    </div>

    <VRow class="mb-4">
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card stat-card primary-gradient h-100">
          <VCardText>
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-70 text-truncate">
                  إجمالي العرض
                </p>
                <h3 class="text-h5 text-lg-h4 font-weight-bold text-truncate">
                  {{ formatMoney(quote.total) }} {{ quote.currency }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-currency-pound" size="28" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card stat-card info-gradient h-100">
          <VCardText>
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-70">
                  الضريبة
                </p>
                <h3 class="text-h5 text-lg-h4 font-weight-bold text-truncate">
                  <template v-if="quote.tax_enabled && quote.tax_mode !== 'none'">
                    {{ formatMoney(quote.tax_amount) }} {{ quote.currency }}
                  </template>
                  <template v-else>
                    —
                  </template>
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-percentage" size="28" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card stat-card success-gradient h-100">
          <VCardText>
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-70">
                  تاريخ العرض
                </p>
                <h3 class="text-h6 text-lg-h5 font-weight-bold d-flex align-center">
                  <VIcon icon="tabler-calendar" size="18" class="me-2 opacity-70 flex-shrink-0" />
                  <span class="text-truncate">{{ formatDate(quote.quote_date) }}</span>
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0 d-none d-sm-flex">
                <VIcon icon="tabler-calendar-event" size="28" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card stat-card error-gradient h-100">
          <VCardText>
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-70">
                  صالح حتى
                </p>
                <h3 class="text-h6 text-lg-h5 font-weight-bold text-truncate">
                  {{ quote.expiry_date ? formatDate(quote.expiry_date) : '—' }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0 d-none d-sm-flex">
                <VIcon icon="tabler-hourglass" size="28" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="glass-card mb-4">
      <VCardTitle class="text-h6 pa-4 pb-2">
        تفاصيل العميل والعرض
      </VCardTitle>
      <VCardText class="pa-4 pt-0">
        <VRow dense>
          <VCol cols="12" md="6">
            <div class="pq-meta-block">
              <div class="text-caption text-medium-emphasis mb-1">
                البريد والهاتف
              </div>
              <div class="text-body-2">
                <span v-if="quote.client_email">{{ quote.client_email }}</span>
                <span v-if="quote.client_email && quote.client_phone"> · </span>
                <span v-if="quote.client_phone">{{ quote.client_phone }}</span>
                <span v-if="!quote.client_email && !quote.client_phone">—</span>
              </div>
            </div>
          </VCol>
          <VCol cols="12" md="6">
            <div class="pq-meta-block">
              <div class="text-caption text-medium-emphasis mb-1">
                العملة
              </div>
              <div class="text-body-2">
                {{ quote.currency }}
              </div>
            </div>
          </VCol>
          <VCol v-if="quote.client_address" cols="12">
            <div class="pq-meta-block">
              <div class="text-caption text-medium-emphasis mb-1">
                العنوان
              </div>
              <div class="text-body-2">
                {{ quote.client_address }}
              </div>
            </div>
          </VCol>
          <VCol v-if="quote.description" cols="12">
            <div class="pq-meta-block">
              <div class="text-caption text-medium-emphasis mb-1">
                الوصف
              </div>
              <div class="text-body-1">
                {{ quote.description }}
              </div>
            </div>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard class="glass-card pq-items-card mb-4">
      <VCardTitle class="pq-items-title text-h6">
        تفاصيل البنود
      </VCardTitle>
      <VCardText class="pa-0">
        <div class="pq-table-scroll">
          <PriceQuoteLineEditor
            :items="quote.items"
            :columns="quote.columns"
            :tax-enabled="quote.tax_enabled"
            :tax-mode="quote.tax_mode"
            :document-tax-rate="quote.document_tax_rate"
            :currency="quote.currency"
            :legacy-mode="legacyMode"
            readonly
          />
        </div>
      </VCardText>
    </VCard>

    <VCard class="glass-card totals-card mb-4">
      <VCardText class="pa-4 pa-sm-6 totals-card-body">
        <div class="d-flex justify-space-between mb-2">
          <span>المجموع الفرعي</span>
          <span class="font-weight-bold">{{ formatMoney(quote.subtotal) }} {{ quote.currency }}</span>
        </div>
        <div
          v-if="quote.tax_enabled && quote.tax_mode !== 'none'"
          class="d-flex justify-space-between mb-2"
        >
          <span>الضريبة</span>
          <span>{{ formatMoney(quote.tax_amount) }} {{ quote.currency }}</span>
        </div>
        <VDivider class="my-3 totals-divider" />
        <div class="d-flex justify-space-between text-h6 font-weight-bold totals-grand">
          <span>الإجمالي</span>
          <span>{{ formatMoney(quote.total) }} {{ quote.currency }}</span>
        </div>
      </VCardText>
    </VCard>

    <VCard v-if="quote.notes" class="glass-card mb-4">
      <VCardTitle class="text-subtitle-1 pa-4 pb-2">
        ملاحظات
      </VCardTitle>
      <VCardText class="pa-4 pt-0 text-body-2">
        {{ quote.notes }}
      </VCardText>
    </VCard>

    <p
      v-if="quote.created_at"
      class="text-caption text-medium-emphasis px-1 mb-8"
    >
      أُنشئ {{ quote.created_at }}
      <template v-if="quote.creator">
        — {{ quote.creator.name }}
      </template>
    </p>
  </div>
</template>

<style lang="scss" scoped>
.price-quote-show-page {
  .stat-card.primary-gradient {
    background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important;
    color: #fff !important;
  }
  .stat-card.info-gradient {
    background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important;
    color: #fff !important;
  }
  .stat-card.success-gradient {
    background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important;
    color: #fff !important;
  }
  .stat-card.error-gradient {
    background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%) !important;
    color: #fff !important;
  }
  .stat-card .stat-icon-wrapper {
    background: rgba(255, 255, 255, 0.2) !important;
    color: #fff !important;
  }

  .stat-icon-wrapper.primary-gradient {
    background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important;
    color: #fff !important;
  }

  .pq-meta-block {
    padding: 0.5rem 0;
  }

  .pq-items-card {
    border-radius: 16px;
    overflow: hidden;
  }

  .pq-items-title {
    padding: 1rem 1.25rem;
  }

  .pq-table-scroll {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }

  .pq-table-scroll :deep(.v-table),
  .pq-table-scroll :deep(table) {
    min-width: 520px;
  }

  .totals-card {
    border-radius: 16px;
    border: 1px solid rgba(var(--v-theme-primary), 0.25);
    background: linear-gradient(
      135deg,
      rgba(var(--v-theme-primary), 0.08) 0%,
      rgba(var(--v-theme-primary), 0.02) 100%
    );
  }

  .totals-divider {
    border-color: rgba(var(--v-theme-primary), 0.2);
  }

  .totals-grand {
    color: rgb(var(--v-theme-primary));
  }
}
</style>
