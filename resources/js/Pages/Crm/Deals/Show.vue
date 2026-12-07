<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  deal: {
    id: number
    title: string
    value: number | null
    currency: string
    stage: string
    stage_label: string
    expected_close_date: string | null
    notes: string | null
    client: { id: number; name: string; company?: string | null } | null
    owner: { id: number; name: string } | null
    creator: { name: string } | null
    price_quote: { id: number; quote_number: string } | null
    contract: { id: number; contract_number: string; subject?: string } | null
    created_at: string | null
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const { canEdit, canDelete } = useCrudCan(
  { create: 'crm.deals.create', edit: 'crm.deals.edit', delete: 'crm.deals.delete' },
  () => props.can,
)
const { showConfirmDelete } = useDialog()

function formatMoney(amount: number | null, currency: string) {
  if (amount == null)
    return '—'
  return `${new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)} ${currency}`
}

async function deleteDeal() {
  if (!(await showConfirmDelete('هل أنت متأكد من حذف هذه الصفقة؟')))
    return
  router.delete(`/crm/deals/${props.deal.id}`)
}
</script>

<template>
  <Head :title="`صفقة: ${deal.title}`" />

  <div
    class="premium-page-container"
    dir="rtl"
  >
    <VCard class="glass-card mb-6">
      <VCardText class="pa-6 d-flex flex-wrap align-center justify-space-between gap-4">
        <div>
          <div class="d-flex align-center gap-2 mb-1">
            <VChip
              color="primary"
              size="small"
              label
              variant="tonal"
            >
              {{ deal.stage_label }}
            </VChip>
          </div>
          <h1 class="text-h4 font-weight-bold mb-1">
            {{ deal.title }}
          </h1>
          <p class="text-medium-emphasis mb-0">
            {{ deal.client?.name || '—' }}
          </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            variant="tonal"
            color="secondary"
            @click="router.visit('/crm/deals')"
          >
            الرجوع
          </VBtn>
          <VBtn
            v-if="canEdit"
            color="primary"
            variant="tonal"
            prepend-icon="tabler-edit"
            @click="router.visit(`/crm/deals/${deal.id}/edit`)"
          >
            تعديل
          </VBtn>
          <VBtn
            v-if="canDelete"
            color="error"
            variant="tonal"
            prepend-icon="tabler-trash"
            @click="deleteDeal"
          >
            حذف
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <VRow class="mb-4">
      <VCol
        cols="12"
        md="4"
      >
        <VCard class="glass-card h-100">
          <VCardText>
            <div class="text-caption text-medium-emphasis">
              القيمة
            </div>
            <div class="text-h5 font-weight-bold">
              {{ formatMoney(deal.value, deal.currency) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol
        cols="12"
        md="4"
      >
        <VCard class="glass-card h-100">
          <VCardText>
            <div class="text-caption text-medium-emphasis">
              المالك
            </div>
            <div class="text-h6 font-weight-bold">
              {{ deal.owner?.name || '—' }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol
        cols="12"
        md="4"
      >
        <VCard class="glass-card h-100">
          <VCardText>
            <div class="text-caption text-medium-emphasis">
              الإغلاق المتوقع
            </div>
            <div class="text-h6 font-weight-bold">
              {{ deal.expected_close_date ? formatDate(deal.expected_close_date) : '—' }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="glass-card mb-4">
      <VCardText class="pa-6">
        <VRow>
          <VCol
            cols="12"
            md="6"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              العميل
            </div>
            <VBtn
              v-if="deal.client"
              variant="text"
              color="primary"
              class="px-0"
              @click="router.visit(`/clients/${deal.client.id}`)"
            >
              {{ deal.client.name }}
            </VBtn>
            <div v-else>
              —
            </div>
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              عرض السعر
            </div>
            <VBtn
              v-if="deal.price_quote"
              variant="text"
              color="info"
              class="px-0"
              @click="router.visit(`/finance/price-quotes/${deal.price_quote.id}`)"
            >
              {{ deal.price_quote.quote_number }}
            </VBtn>
            <div v-else>
              —
            </div>
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              العقد
            </div>
            <VBtn
              v-if="deal.contract"
              variant="text"
              color="success"
              class="px-0"
              @click="router.visit(`/work/contracts/${deal.contract.id}`)"
            >
              {{ deal.contract.contract_number }}
            </VBtn>
            <div v-else>
              —
            </div>
          </VCol>
          <VCol
            v-if="deal.notes"
            cols="12"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              ملاحظات
            </div>
            <div class="text-body-1 whitespace-pre-wrap">
              {{ deal.notes }}
            </div>
          </VCol>
        </VRow>
        <p
          v-if="deal.created_at"
          class="text-caption text-medium-emphasis mt-6 mb-0"
        >
          أُنشئت {{ deal.created_at }}
          <template v-if="deal.creator">
            — {{ deal.creator.name }}
          </template>
        </p>
      </VCardText>
    </VCard>
  </div>
</template>
