<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useCrudCan } from '@/composables/useCrudCan'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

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

function goToDealsPage(page: number) {
  applyFilters({ page })
}

function formatMoney(amount: number | null, currency: string) {
  if (amount == null)
    return '—'
  return `${new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)} ${currency}`
}
</script>

<template>
  <Head title="الصفقات" />

  <div
    class="premium-page-container"
    dir="rtl"
  >
    <VCard class="glass-card mb-6">
      <VCardText class="pa-6 d-flex flex-wrap align-center justify-space-between gap-4">
        <div>
          <h1 class="text-h4 font-weight-bold mb-1">
            الصفقات
          </h1>
          <p class="text-medium-emphasis mb-0">
            متابعة الفرص البيعية المرتبطة بالعملاء
          </p>
        </div>
        <VBtn
          v-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          class="premium-btn"
          @click="router.visit('/crm/deals/create')"
        >
          صفقة جديدة
        </VBtn>
      </VCardText>
    </VCard>

    <VCard class="glass-card mb-4">
      <VCardText class="pa-4 d-flex flex-wrap gap-3">
        <VTextField
          v-model="search"
          label="بحث"
          prepend-inner-icon="tabler-search"
          density="comfortable"
          hide-details
          style="min-width: 220px"
          @keyup.enter="applyFilters"
        />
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
      </VCardText>
    </VCard>

    <VCard class="glass-card">
      <VCardText class="pa-0">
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
              @click="router.visit('/crm/deals/create')"
            >
              إنشاء صفقة
            </VBtn>
          </div>
        </div>
        <VTable
          v-else
          hover
        >
          <thead>
            <tr>
              <th>العنوان</th>
              <th>العميل</th>
              <th>القيمة</th>
              <th>المرحلة</th>
              <th>المالك</th>
              <th>الإغلاق المتوقع</th>
            </tr>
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
              <td>{{ deal.owner?.name || '—' }}</td>
              <td>{{ deal.expected_close_date || '—' }}</td>
            </tr>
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
      </VCardText>
    </VCard>
  </div>
</template>
