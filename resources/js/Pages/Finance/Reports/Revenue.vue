<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'

const props = defineProps<{
  rows: { data: Array<{ id: number; entry_id: number; date: string; entry_number: string; description: string | null; account: string; client: string; project: string; amount: number }>; current_page: number; last_page: number }
  byClient: Array<{ name: string; amount: number }>
  total: number
  clients: Array<{ id: number; name: string }>
  projects: Array<{ id: number; name: string }>
  filters: { start_date: string; end_date: string; project_id?: string; client_id?: string }
}>()

const startDate = ref(props.filters.start_date)
const endDate = ref(props.filters.end_date)
const projectId = ref(props.filters.project_id ? Number(props.filters.project_id) : null)
const clientId = ref(props.filters.client_id ? Number(props.filters.client_id) : null)

const clientItems = computed(() => props.clients.map(c => ({ title: c.name, value: c.id })))
const projectItems = computed(() => props.projects.map(p => ({ title: p.name, value: p.id })))

function load(page?: number) {
  router.get('/finance/reports/revenue', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    project_id: projectId.value || undefined,
    client_id: clientId.value || undefined,
    page,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

function formatNumber(amount: number) {
  return Number(amount).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <Head title="تقرير الإيرادات" />

  <div dir="rtl">
    <ReportPageToolbar bar
      title="تقرير الإيرادات"
      back-to="/finance"
      back-label="المالية"
    />

    <PeriodPresets />

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol
            cols="12"
            md="3"
          >
            <AppDateTimePicker
              v-model="startDate"
              label="من تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppDateTimePicker
              v-model="endDate"
              label="إلى تاريخ"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppAutocomplete
              v-model="projectId"
              :items="projectItems"
              label="المشروع"
              clearable
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppAutocomplete
              v-model="clientId"
              :items="clientItems"
              label="العميل"
              clearable
            />
          </VCol>
          <VCol cols="12">
            <VBtn @click="load()">
              تطبيق
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <OverviewColumnChart
      class="mb-4"
      title="الإيرادات حسب العميل"
      subtitle="أعلى 10 في الفترة"
      :categories="byClient.map(c => c.name)"
      :series="[{ name: 'الإيرادات', data: byClient.map(c => c.amount) }]"
      empty-text="لا توجد إيرادات مرحلة في هذه الفترة."
    />

    <VCard>
      <VTable hover>
        <thead>
          <tr>
            <th>التاريخ</th>
            <th>رقم القيد</th>
            <th>العميل</th>
            <th>المشروع</th>
            <th>الحساب</th>
            <th>الوصف</th>
            <th>المبلغ</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in rows.data"
            :key="row.id"
          >
            <td>{{ row.date }}</td>
            <td>
              <Link
                :href="`/finance/journal-entries/${row.entry_id}`"
                class="text-primary"
              >
                {{ row.entry_number }}
              </Link>
            </td>
            <td>{{ row.client }}</td>
            <td>{{ row.project }}</td>
            <td>{{ row.account }}</td>
            <td>{{ row.description }}</td>
            <td>{{ formatNumber(row.amount) }}</td>
          </tr>
          <tr
            v-if="rows.data.length"
            class="font-weight-bold"
          >
            <td colspan="6">
              إجمالي الفترة كلها
            </td>
            <td>{{ formatNumber(total) }}</td>
          </tr>
          <tr v-else>
            <td
              colspan="7"
              class="text-center text-medium-emphasis"
            >
              لا توجد إيرادات مرحلة في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
      <CrmPagination v-if="rows.last_page > 1" class="pa-3" :model-value="rows.current_page" :length="rows.last_page" @update:model-value="load($event)" />
    </VCard>
  </div>
</template>
