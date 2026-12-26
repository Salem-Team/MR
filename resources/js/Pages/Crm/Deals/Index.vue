<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useCrudCan } from '@/composables/useCrudCan'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsTableCard from '@/components/DsTableCard.vue'

const props = defineProps<{
  deals: {
    data: Array<{
      id: number
      title: string
      value: number | null
      currency: string
      stage: string
      stage_label: string
      expected_close_date: string | null
      client: { id: number; name: string } | null
      owner: { id: number; name: string } | null
    }>
    current_page?: number
    last_page?: number
    links: unknown
    meta?: unknown
  }
  filters: Record<string, string | number | null>
  stages: Record<string, string>
  owners: Array<{ id: number; name: string }>
  clients: Array<{ id: number; name: string }>
  quotes: Array<{ id: number; quote_number: string; client_id: number | null }>
  contracts: Array<{ id: number; contract_number: string; client_id: number | null; subject?: string }>
  defaultCurrency: string
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const { canCreate } = useCrudCan(
  { create: 'crm.deals.create', edit: 'crm.deals.edit', delete: 'crm.deals.delete' },
  () => props.can,
)

const search = ref(String(props.filters.search ?? ''))
const stage = ref(String(props.filters.stage ?? ''))
const ownerId = ref(props.filters.owner_id ? Number(props.filters.owner_id) : null)

const stageItems = computed(() => [
  { title: 'كل المراحل', value: '' },
  ...Object.entries(props.stages).map(([value, title]) => ({ title, value })),
])

const dealsPage = computed(() => Number(props.deals.current_page || 1))
const dealsLastPage = computed(() => Number(props.deals.last_page || 1))

function applyFilters(overrides: Record<string, unknown> = {}) {
  router.get('/crm/deals', {
    search: search.value || undefined,
    stage: stage.value || undefined,
    owner_id: ownerId.value || undefined,
    page: 1,
    ...overrides,
  }, { preserveState: true, replace: true })
}

watch([stage, ownerId], () => applyFilters())

const createOpen = ref(false)
const form = useForm({
  client_id: null as number | null,
  title: '',
  value: null as number | null,
  currency: props.defaultCurrency || 'EGP',
  stage: 'qualification',
  owner_id: null as number | null,
  expected_close_date: null as string | null,
  price_quote_id: null as number | null,
  contract_id: null as number | null,
  notes: '',
})
const formStageItems = computed(() => Object.entries(props.stages).map(([value, title]) => ({ title, value })))
const filteredQuotes = computed(() => props.quotes.filter(q => !form.client_id || q.client_id === form.client_id))
const filteredContracts = computed(() => props.contracts.filter(c => !form.client_id || c.client_id === form.client_id))

watch(() => form.client_id, () => {
  form.price_quote_id = null
  form.contract_id = null
})

function closeCreate() {
  createOpen.value = false
  form.reset()
  form.clearErrors()
}

function submitCreate() {
  form.post('/crm/deals', { onSuccess: () => closeCreate() })
}

function goToDealsPage(page: number) {
  applyFilters({ page })
}

function formatMoney(amount: number | null, currency: string) {
  if (amount == null)
    return '—'
  return `${new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)} ${currency}`
}

const filterChips = computed(() => [
  search.value.trim() && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; applyFilters() } },
  stage.value && { label: `المرحلة: ${props.stages[stage.value] ?? stage.value}`, clear: () => { stage.value = '' } },
  ownerId.value && { label: `المالك: ${props.owners.find(o => o.id === ownerId.value)?.name ?? ownerId.value}`, clear: () => { ownerId.value = null } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="الصفقات" />

  <div
    class="index-page-layout"
    dir="rtl"
  >
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="الصفقات"
        icon="tabler-heart-handshake"
      >
        <template #actions>
          <VBtn
            v-if="canCreate"
            color="white"
            prepend-icon="tabler-plus"
            size="default"
            class="header-btn primary-btn-light"
            @click="createOpen = true"
          >
            صفقة جديدة
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <DsTableCard
      title="قائمة الصفقات"
      class="glass-card"
      :chips="filterChips"
      @reset="search = ''; stage = ''; ownerId = null; applyFilters()"
      body-class="pa-0"
    >
      <template #search>
        <VTextField
          v-model="search"
          label="بحث"
          prepend-inner-icon="tabler-search"
          density="comfortable"
          hide-details
          style="min-width: 220px"
          @keyup.enter="applyFilters"
        />
      </template>
      <template #filters>
        <VSelect
          v-model="stage"
          :items="stageItems"
          item-title="title"
          item-value="value"
          label="المرحلة"
          density="comfortable"
          hide-details
          style="min-width: 180px"
        />
        <VSelect
          v-model="ownerId"
          :items="[{ id: null, name: 'كل المالكين' }, ...owners]"
          item-title="name"
          item-value="id"
          label="المالك"
          density="comfortable"
          hide-details
          clearable
          style="min-width: 180px"
        />
        <VBtn
          color="secondary"
          variant="tonal"
          @click="applyFilters"
        >
          تطبيق
        </VBtn>
      </template>
      <div
        v-if="!deals.data.length"
        class="pa-8"
      >
        <DsEmptyState
          title="لا توجد صفقات"
          description="أنشئ صفقة مرتبطة بعميل لبدء المتابعة."
        />
        <div
          v-if="canCreate"
          class="text-center mt-4"
        >
          <VBtn
            color="primary"
            @click="createOpen = true"
          >
            إنشاء صفقة
          </VBtn>
        </div>
      </div>
      <VTable v-mobile-cards
        v-else
        hover
      >
        <thead>
          <tr>
            <th>العنوان</th>
            <th>العميل</th>
            <th>القيمة</th>
            <th>المرحلة</th>
            <th>المالك</th>            </tr>
        </thead>
        <tbody>
          <tr
            v-for="deal in deals.data"
            :key="deal.id"
            style="cursor: pointer"
            @click="router.visit(`/crm/deals/${deal.id}`)"
          >
            <td class="font-weight-medium">
              {{ deal.title }}
            </td>
            <td>{{ deal.client?.name || '—' }}</td>
            <td>{{ formatMoney(deal.value, deal.currency) }}</td>
            <td>
              <VChip
                size="small"
                label
                color="primary"
                variant="tonal"
              >
                {{ deal.stage_label }}
              </VChip>
            </td>
            <td>{{ deal.owner?.name || '—' }}</td>            </tr>
        </tbody>
      </VTable>
      <div
        v-if="dealsLastPage > 1"
        class="d-flex justify-center pa-4"
      >
        <CrmPagination
          :model-value="dealsPage"
          :length="dealsLastPage"
          @update:model-value="goToDealsPage"
        />
      </div>
    </DsTableCard>
    <VDialog
      :model-value="createOpen"
      max-width="720"
      scrollable
      persistent
      no-click-animation
      @click:outside="closeCreate"
      @keydown.esc="closeCreate"
    >
      <VCard
        tag="form"
        dir="rtl"
        @submit.prevent="submitCreate"
      >
        <VCardTitle class="pa-6 pb-2 text-h6 font-weight-bold">
          صفقة جديدة
        </VCardTitle>
        <VCardText class="pa-6">
          <FormFeedbackSummary :form="form" />
          <VRow>
            <VCol cols="12" md="6">
              <VSelect v-model="form.client_id" :items="clients" item-title="name" item-value="id" label="العميل *" :error-messages="form.errors.client_id" />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField v-model="form.title" label="عنوان الصفقة *" :error-messages="form.errors.title" />
            </VCol>
            <VCol cols="12" md="4">
              <VTextField v-model.number="form.value" type="number" label="القيمة" :error-messages="form.errors.value" />
            </VCol>
            <VCol cols="12" md="4">
              <VTextField v-model="form.currency" label="العملة *" :error-messages="form.errors.currency" />
            </VCol>
            <VCol cols="12" md="4">
              <VSelect v-model="form.stage" :items="formStageItems" item-title="title" item-value="value" label="المرحلة *" :error-messages="form.errors.stage" />
            </VCol>
            <VCol cols="12" md="6">
              <VSelect v-model="form.owner_id" :items="owners" item-title="name" item-value="id" label="المالك" clearable :error-messages="form.errors.owner_id" />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField v-model="form.expected_close_date" type="date" label="تاريخ الإغلاق المتوقع" :error-messages="form.errors.expected_close_date" />
            </VCol>
            <VCol cols="12" md="6">
              <VSelect v-model="form.price_quote_id" :items="filteredQuotes" item-title="quote_number" item-value="id" label="عرض السعر (اختياري)" clearable :error-messages="form.errors.price_quote_id" />
            </VCol>
            <VCol cols="12" md="6">
              <VSelect v-model="form.contract_id" :items="filteredContracts" :item-title="(c: any) => c.contract_number + (c.subject ? ` — ${c.subject}` : '')" item-value="id" label="العقد (اختياري)" clearable :error-messages="form.errors.contract_id" />
            </VCol>
            <VCol cols="12">
              <VTextarea v-model="form.notes" label="ملاحظات" rows="3" :error-messages="form.errors.notes" />
            </VCol>
          </VRow>
        </VCardText>
        <VCardActions class="pa-6 pt-0 justify-end gap-3">
          <VBtn variant="tonal" color="secondary" @click="closeCreate">
            إلغاء
          </VBtn>
          <VBtn type="submit" color="primary" :loading="form.processing">
            حفظ
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
