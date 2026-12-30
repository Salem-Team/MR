<script setup lang="ts">
import { computed, reactive } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AccountLogList, { type AccountLogRow } from '@/components/finance/AccountLogList.vue'
import { toItems } from '@/components/finance/overviewFormat'

const props = defineProps<{
  logs: { data: AccountLogRow[]; current_page: number; last_page: number; total: number }
  filters: { account?: number | string; action?: string; start_date?: string; end_date?: string }
  actions: Record<string, string>
  accounts: Array<{ id: number; account_code: string; account_name: string }>
}>()

const URL = '/finance/chart-of-accounts'
const filters = reactive({
  account: props.filters.account ? Number(props.filters.account) : null,
  action: props.filters.action ?? null,
  start_date: props.filters.start_date ?? '',
  end_date: props.filters.end_date ?? '',
})
const active = computed(() => Object.fromEntries(Object.entries(filters).filter(([, value]) => value).map(([key, value]) => [key, String(value)])))
const exportUrl = computed(() => `${URL}/log?${new URLSearchParams({ ...active.value, format: 'xlsx' })}`)

function load(page = 1) {
  router.get(`${URL}/log`, { ...active.value, page }, { preserveState: true, preserveScroll: page === 1, replace: true })
}
</script>

<template>
  <Head title="سجل دليل الحسابات" />

  <div class="index-page-layout" dir="rtl">
    <AppPageHeader title="سجل دليل الحسابات" icon="tabler-history">
      <template #actions>
        <VBtn variant="tonal" prepend-icon="tabler-list-tree" @click="router.visit(URL)">
          دليل الحسابات
        </VBtn>
        <VBtn prepend-icon="tabler-download" :href="exportUrl" :disabled="!logs.total">
          تصدير Excel
        </VBtn>
      </template>
    </AppPageHeader>

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol cols="12" sm="6" md="4">
            <AppAutocomplete v-model="filters.account" :items="accounts.map(a => ({ title: `${a.account_code} ${a.account_name}`, value: a.id }))" label="الحساب" placeholder="كل الحسابات" persistent-placeholder clearable @update:model-value="load()" />
          </VCol>
          <VCol cols="12" sm="6" md="2">
            <AppSelect v-model="filters.action" :items="toItems(actions)" label="العملية" placeholder="الكل" persistent-placeholder clearable @update:model-value="load()" />
          </VCol>
          <VCol cols="12" sm="6" md="3">
            <AppDateTimePicker v-model="filters.start_date" label="من تاريخ" clearable @update:model-value="load()" />
          </VCol>
          <VCol cols="12" sm="6" md="3">
            <AppDateTimePicker v-model="filters.end_date" label="إلى تاريخ" clearable @update:model-value="load()" />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard>
      <VCardText>
        <p class="text-medium-emphasis mb-2">
          {{ logs.total }} عملية
        </p>
        <AccountLogList v-if="logs.data.length" :logs="logs.data" />
        <p v-else class="text-center py-8 mb-0">
          لا توجد عمليات بهذه الفلاتر.
        </p>
        <VPagination v-if="logs.last_page > 1" :model-value="logs.current_page" :length="logs.last_page" :total-visible="5" class="mt-4" @update:model-value="load" />
      </VCardText>
    </VCard>
  </div>
</template>
