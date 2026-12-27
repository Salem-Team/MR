<script setup lang="ts">
import { computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, toItems } from '@/components/finance/overviewFormat'

const props = defineProps<{
  direction: 'client' | 'subcontractor'
  title: string
  claims: { data: any[]; current_page: number; last_page: number }
  statuses: Record<string, string>
  filters: Record<string, any>
  projects: { id: number; name: string }[]
  parties: { id: number; name: string }[]
  totals: Record<string, number>
}>()

const { can } = useCan()
const base = computed(() => `/finance/${props.direction}-claims`)
const party = computed(() => props.direction === 'client' ? 'العميل' : 'المقاول')
const colors: Record<string, string> = { draft: 'secondary', submitted: 'warning', approved: 'success', cancelled: 'error' }

const load = (extra: Record<string, unknown>) => router.get(base.value, { ...props.filters, page: undefined, ...extra } as any, { preserveState: true, preserveScroll: true })
</script>

<template>
  <Head :title="title" />

  <div dir="rtl">
    <AppPageHeader :title="title" icon="tabler-file-stack">
      <template #actions>
        <ExportButtons :path="`${base}/export`" :filters="filters" />
        <VBtn v-if="can('finance.progress_claims.create')" color="primary" prepend-icon="tabler-plus" @click="router.visit(`${base}/create`)">
          مستخلص جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards
      :items="[
        { label: 'مقدم للاعتماد', value: totals.submitted, color: 'warning' },
        { label: 'صافي المعتمد', value: totals.approved },
        { label: direction === 'client' ? 'مستحق التحصيل' : 'مستحق للمقاولين', value: totals.remaining, color: 'error' },
        { label: 'محتجز ضمان أعمال', value: totals.retention },
      ]"
    />

    <DsTableCard title="قائمة المستخلصات">
      <template #filters>
        <AppSelect :model-value="filters.status ?? null" :items="toItems(statuses)" placeholder="الحالة" aria-label="الحالة" clearable hide-details style="min-inline-size: 170px;" @update:model-value="load({ status: $event })" />
        <AppAutocomplete :model-value="Number(filters.project_id) || null" :items="projects" item-title="name" item-value="id" placeholder="المشروع" aria-label="المشروع" clearable hide-details style="min-inline-size: 220px;" @update:model-value="load({ project_id: $event })" />
        <AppAutocomplete :model-value="Number(filters.party_id) || null" :items="parties" item-title="name" item-value="id" :placeholder="party" :aria-label="party" clearable hide-details style="min-inline-size: 220px;" @update:model-value="load({ party_id: $event })" />
      </template>
      <VTable hover>
        <thead>
          <tr>
            <th>الرقم</th><th>{{ party }}</th><th>المشروع</th><th>التاريخ</th><th>الاستحقاق</th><th>الحالة</th>
            <th>إجمالي الأعمال</th><th>الصافي</th><th>المسدد</th><th>المتبقي</th><th>المحتجز</th><th />
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in claims.data" :key="c.id">
            <td>{{ c.number }}</td>
            <td>{{ c.party }}</td>
            <td>{{ c.project }}</td>
            <td>{{ c.claim_date }}</td>
            <td>{{ c.due_date || '—' }}</td>
            <td>
              <VChip size="small" :color="colors[c.status]">
                {{ c.status_label }}
              </VChip>
            </td>
            <td>{{ money(c.gross) }}</td>
            <td>{{ money(c.net) }}</td>
            <td>{{ money(c.paid) }}</td>
            <td>{{ money(c.remaining) }}</td>
            <td>{{ money(c.retention_left) }}</td>
            <td><AppCrudActions :can="{ show: true }" :show-url="`/finance/progress-claims/${c.id}`" /></td>
          </tr>
          <tr v-if="!claims.data.length">
            <td colspan="12" class="text-center text-medium-emphasis">
              لا توجد مستخلصات
            </td>
          </tr>
        </tbody>
      </VTable>
      <CrmPagination v-if="claims.last_page > 1" class="pa-3" :model-value="claims.current_page" :length="claims.last_page" @update:model-value="load({ page: $event })" />
    </DsTableCard>
  </div>
</template>
