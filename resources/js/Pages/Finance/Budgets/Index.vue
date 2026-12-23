<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  rows: Array<{
    id: number
    type: string
    type_label: string
    quarter: number | null
    target: string
    amount: number
    actual: number
    variance: number
    percent: number | null
    adverse: boolean
    project_budget: number | null
    variance_reason: string | null
  }>
  filters: { year: number; period?: string; type?: string }
  types: Record<string, string>
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.budgets.create',
    edit: 'finance.budgets.edit',
    delete: 'finance.budgets.delete',
  },
  () => props.can,
)
const { showConfirmDelete } = useDialog()

const year = ref(props.filters.year)
const period = ref(props.filters.period ?? '')
const type = ref(props.filters.type ?? '')

const periods = [
  { title: 'كل الفترات', value: '' },
  { title: 'سنوية', value: 'yearly' },
  ...[1, 2, 3, 4].map(q => ({ title: `الربع ${q}`, value: String(q) })),
]
const typeItems = computed(() => [
  { title: 'كل الأنواع', value: '' },
  ...Object.entries(props.types).map(([value, title]) => ({ title, value })),
])

function load() {
  router.get('/finance/budgets', {
    year: year.value || undefined,
    period: period.value || undefined,
    type: type.value || undefined,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

async function destroyBudget(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف الموازنة؟'))
    router.delete(`/finance/budgets/${id}`, { preserveScroll: true })
}

function formatNumber(amount: number) {
  return Number(amount).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <Head title="الموازنة مقابل الفعلي" />

  <div dir="rtl">
    <ReportPageToolbar
      title="الموازنة مقابل الفعلي"
      back-to="/finance"
      back-label="المالية"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          prepend-icon="tabler-plus"
          @click="router.visit('/finance/budgets/create')"
        >
          إضافة موازنة
        </VBtn>
      </template>
    </ReportPageToolbar>

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol
            cols="12"
            md="3"
          >
            <AppTextField
              v-model.number="year"
              type="number"
              label="السنة"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppSelect
              v-model="period"
              :items="periods"
              label="الفترة"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
          >
            <AppSelect
              v-model="type"
              :items="typeItems"
              label="النوع"
            />
          </VCol>
          <VCol
            cols="12"
            md="3"
            class="d-flex align-end"
          >
            <VBtn @click="load">
              تطبيق
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard>
      <VTable hover>
        <thead>
          <tr>
            <th>النوع</th>
            <th>البند</th>
            <th>الفترة</th>
            <th>الموازنة</th>
            <th>الفعلي</th>
            <th>الانحراف</th>
            <th>موازنة ملف المشروع</th>
            <th>سبب الانحراف</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in rows"
            :key="row.id"
          >
            <td>{{ row.type_label }}</td>
            <td>{{ row.target || '—' }}</td>
            <td>{{ row.quarter ? `الربع ${row.quarter}` : 'سنوية' }}</td>
            <td>{{ formatNumber(row.amount) }}</td>
            <td>{{ formatNumber(row.actual) }}</td>
            <td :class="row.adverse ? 'text-error' : 'text-success'">
              <span dir="ltr">{{ formatNumber(row.variance) }}</span>
              <span v-if="row.percent !== null"> ({{ row.percent }}%)</span>
              <div class="text-caption">
                {{ row.variance === 0 ? 'مطابق' : row.adverse ? 'انحراف سلبي' : 'انحراف إيجابي' }}
              </div>
            </td>
            <td>{{ row.project_budget === null ? '—' : formatNumber(row.project_budget) }}</td>
            <td>{{ row.variance_reason || '—' }}</td>
            <td class="text-no-wrap">
              <VBtn
                v-if="canEdit"
                icon
                size="small"
                variant="text"
                aria-label="تعديل وتسجيل سبب الانحراف"
                @click="router.visit(`/finance/budgets/${row.id}/edit`)"
              >
                <VIcon icon="tabler-edit" />
              </VBtn>
              <VBtn
                v-if="canDelete"
                icon
                size="small"
                variant="text"
                color="error"
                aria-label="حذف"
                @click="destroyBudget(row.id)"
              >
                <VIcon icon="tabler-trash" />
              </VBtn>
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td
              colspan="9"
              class="text-center text-medium-emphasis"
            >
              لا توجد موازنات لهذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>
