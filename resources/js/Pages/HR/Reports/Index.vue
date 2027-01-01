<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import PeriodFilter from '@/components/PeriodFilter.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  report: string
  reports: Record<string, string>
  columns: { title: string; key: string }[]
  rows: { data: any[]; total: number; current_page: number; per_page: number }
  filters: Record<string, any>
  options: { departments: { id: number; name: string }[]; employees: { id: number; name: string }[] }
}>()

const f = reactive({
  from: props.filters.from || '',
  to: props.filters.to || '',
  department_id: props.filters.department_id ? Number(props.filters.department_id) : null,
  employee_id: props.filters.employee_id ? Number(props.filters.employee_id) : null,
})

watch(() => props.filters, (v) => {
  f.from = v.from || ''
  f.to = v.to || ''
})

const reportItems = computed(() => Object.entries(props.reports).map(([value, title]) => ({ value, title })))

function params(extra: Record<string, any> = {}) {
  return Object.fromEntries(Object.entries({ report: props.report, ...f, ...extra }).filter(([, v]) => v !== null && v !== '' && v !== undefined)) as Record<string, any>
}

function go(extra: Record<string, any> = {}) {
  router.get('/hr/reports', params(extra), { preserveState: true, preserveScroll: true })
}

function setPeriod(from: string, to: string) {
  f.from = from
  f.to = to
  go()
}

const exportUrl = computed(() => `/hr/reports/export?${new URLSearchParams(params()).toString()}`)
const lastPage = computed(() => Math.max(1, Math.ceil((props.rows.total || 0) / Math.max(1, props.rows.per_page || 20))))
</script>

<template>
  <Head title="تقارير الموارد البشرية" />

  <div
    class="index-page-layout inv-reports-page inv-ui"
    dir="rtl"
  >
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="تقارير الموارد البشرية"
        icon="tabler-report-analytics"
      >
        <template #actions>
          <!-- أرصدة الإجازات والتأمينات بتاخد سنة/شهر «إلى»؛ توزيع الموظفين لحظي -->
          <PeriodFilter
            v-if="report !== 'headcount'"
            :from="f.from"
            :to="f.to"
            @apply="setPeriod"
          />
          <VBtn
            variant="tonal"
            color="white"
            class="header-btn"
            prepend-icon="tabler-download"
            :href="exportUrl"
          >
            تصدير Excel
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VRow
      dense
      class="mb-2"
    >
      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VSelect
          :model-value="report"
          :items="reportItems"
          label="التقرير"
          hide-details
          @update:model-value="(value: string) => go({ report: value })"
        />
      </VCol>
      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VSelect
          v-model="f.department_id"
          :items="options.departments"
          item-title="name"
          item-value="id"
          label="القسم"
          clearable
          hide-details
          @update:model-value="go()"
        />
      </VCol>
      <VCol
        v-if="!['openings', 'applicants'].includes(report)"
        cols="12"
        sm="6"
        md="3"
      >
        <VAutocomplete
          v-model="f.employee_id"
          :items="options.employees"
          :item-title="employeeLabel"
          item-value="id"
          label="الموظف"
          clearable
          hide-details
          @update:model-value="go()"
        />
      </VCol>
    </VRow>

    <VCard class="inv-reports-detail">
      <VCardText>
        <VDataTableServer
          v-mobile-cards
          :headers="columns"
          :items="rows.data"
          :items-length="rows.total"
          :items-per-page="rows.per_page"
          :page="rows.current_page"
          no-data-text="لا توجد بيانات"
        >
          <template #item.employee="{ item }">
            {{ item.employee }}
            <div v-if="item.email" class="text-caption text-medium-emphasis">{{ item.email }}</div>
          </template>
          <template #item.phone="{ item }">
            <bdi dir="ltr">{{ item.phone || '—' }}</bdi>
          </template>
          <template #bottom>
            <div class="d-flex justify-center pa-4 pt-2">
              <InventoryPagination
                :model-value="rows.current_page || 1"
                :length="lastPage"
                @update:model-value="(page: number) => go({ page })"
              />
            </div>
          </template>
        </VDataTableServer>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";
</style>
