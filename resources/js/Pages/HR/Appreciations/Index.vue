<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  appreciations: { data: any[]; current_page: number; last_page: number; per_page: number; total: number }
  awardTypes: Array<{ id: number; name: string; name_ar?: string | null; icon?: string; color?: string }>
  employees: Array<{ id: number; name: string; employee_code?: string | null }>
  filters: { user_id?: string; award_type_id?: string; year?: string; month?: string; is_public?: string }
}>()

function awardTypeLabel(t: { name: string; name_ar?: string | null }) {
  return (t.name_ar && String(t.name_ar).trim()) || t.name || '-'
}

const appreciationsList = computed(() => Array.isArray(props.appreciations?.data) ? props.appreciations.data : [])
const totalItems = computed(() => props.appreciations?.total ?? 0)
const page = ref(props.appreciations?.current_page ?? 1)
const itemsPerPage = ref(props.appreciations?.per_page ?? 15)
const selectedUser = ref(props.filters?.user_id || '')
const selectedAwardType = ref(props.filters?.award_type_id || '')
const selectedYear = ref(props.filters?.year || '')

watch(() => props.appreciations?.current_page, (v) => {
  if (v)
    page.value = v
})

function refresh() {
  router.get('/hr/appreciations', {
    user_id: selectedUser.value || undefined,
    award_type_id: selectedAwardType.value || undefined,
    year: selectedYear.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const appreciationTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalItems.value / per))
})

function goToAppreciationPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  refresh()
}

function onTableOptions(options: { page?: number; itemsPerPage?: number }) {
  let changed = false
  if (options.page != null && options.page !== page.value) {
    page.value = options.page
    changed = true
  }
  if (options.itemsPerPage != null && options.itemsPerPage !== itemsPerPage.value) {
    itemsPerPage.value = options.itemsPerPage
    changed = true
  }
  if (changed)
    refresh()
}

function getAppreciationItem(item: unknown) {
  return item as {
    id: number
    user?: { name?: string }
    award_type?: { name?: string }
    awardType?: { name?: string }
    award_name?: string
    award_date?: string
  }
}

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false, align: 'start' as const },
  { title: 'الموظف', key: 'user', align: 'start' as const },
  { title: 'الموبايل', key: 'phone', sortable: false, align: 'start' as const },
  { title: 'نوع التقدير', key: 'awardType', align: 'start' as const },
  { title: 'التقدير', key: 'award_name', align: 'start' as const },
  { title: 'التاريخ', key: 'award_date', align: 'start' as const },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'end' as const },
]

const employeeOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.employees || []).map(e => ({ title: e.name + (e.employee_code ? ` (${e.employee_code})` : ''), value: e.id.toString() })),
])
const awardTypeOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.awardTypes || []).map(t => ({ title: awardTypeLabel(t), value: t.id.toString() })),
])
const noAwardTypes = computed(() => !(props.awardTypes && props.awardTypes.length))
const yearOptions = computed(() => {
  const y = new Date().getFullYear()
  return [{ title: 'الكل', value: '' }, ...Array.from({ length: 5 }, (_, i) => ({ title: String(y - i), value: String(y - i) }))]
})

const hasAppreciationFilters = computed(() =>
  !!(selectedUser.value || selectedAwardType.value || selectedYear.value),
)

function resetAppreciationFilters() {
  selectedUser.value = ''
  selectedAwardType.value = ''
  selectedYear.value = ''
  page.value = 1
  refresh()
}

const emptyAppreciationsDescription = computed(() =>
  hasAppreciationFilters.value
    ? 'لم نجد تقديرات تطابق الموظف أو النوع أو السنة. جرّب مسح الفلاتر.'
    : 'لا توجد سجلات تقدير بعد. أضف أول تقدير من زر «إضافة تقدير».',
)
</script>

<template>
  <Head title="الحوافز والتقدير" />
  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      title="الحوافز والتقدير"
      icon="tabler-award"
    >
      <template #actions>
        <VBtn variant="tonal" prepend-icon="tabler-category" size="large" class="me-2" @click="router.visit('/hr/award-types')">
          أنواع التقدير
        </VBtn>
        <VBtn color="primary" prepend-icon="tabler-plus" size="large" @click="router.visit('/hr/appreciations/create')">
          إضافة تقدير
        </VBtn>
      </template>
    </AppPageHeader>

    <VAlert
      v-if="noAwardTypes"
      type="info"
      variant="tonal"
      class="mb-4"
      border="start"
    >
      لا توجد أنواع تقدير مُعرَّفة لهذا المستأجر؛ لن يظهر في الفلتر سوى «الكل».
      <VBtn variant="text" color="primary" class="ms-1" @click="router.visit('/hr/award-types')">
        إدارة أنواع التقدير
      </VBtn>
    </VAlert>

    <VCard class="glass-morph table-card overflow-hidden" elevation="4">
      <div class="table-toolbar px-6 py-4">
        <div class="d-flex align-center gap-4 flex-wrap flex-grow-1">
          <VSelect v-model="selectedUser" :items="employeeOptions" label="الموظف" density="comfortable" hide-details variant="outlined" class="filter-select" />
          <VSelect v-model="selectedAwardType" :items="awardTypeOptions" label="نوع التقدير" density="comfortable" hide-details variant="outlined" class="filter-select" />
          <VSelect v-model="selectedYear" :items="yearOptions" label="السنة" density="comfortable" hide-details variant="outlined" class="filter-select" />
          <VBtn variant="tonal" color="primary" @click="refresh">
            تطبيق
          </VBtn>
        </div>
      </div>
      <VDataTableServer
        v-model:page="page"
        v-model:items-per-page="itemsPerPage"
        :headers="headers"
        :items="appreciationsList"
        :items-length="totalItems"
        item-value="id"
        @update:options="onTableOptions"
      >
        <template #item.employee_code="{ item }">
          <span class="text-no-wrap">{{ (item as any).user?.employee_code || '—' }}</span>
        </template>
        <template #item.user="{ item }">
          <span>{{ (item as any).user?.name || '-' }}</span>
          <div v-if="(item as any).user?.email" class="text-caption text-disabled">
            {{ (item as any).user?.email }}
          </div>
        </template>
        <template #item.phone="{ item }">
          <bdi dir="ltr" class="text-no-wrap">{{ (item as any).user?.phone || '—' }}</bdi>
        </template>
        <template #item.awardType="{ item }">
          <span>{{ awardTypeLabel((item as any).award_type || (item as any).awardType || {}) }}</span>
        </template>
        <template #item.award_name="{ item }">
          <span>{{ (item as any).award_name || '-' }}</span>
        </template>
        <template #item.award_date="{ item }">
          <span>{{ (item as any).award_date ? new Date((item as any).award_date).toLocaleDateString('ar-EG') : '-' }}</span>
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="tonal" color="info" :href="`/hr/appreciations/${(item as any).id}`">
            عرض
          </VBtn>
        </template>
        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد تقديرات"
            :description="emptyAppreciationsDescription"
            icon="tabler-award-off"
          >
            <VBtn
              v-if="hasAppreciationFilters"
              variant="tonal"
              color="secondary"
              @click="resetAppreciationFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/appreciations/create')"
            >
              إضافة تقدير
            </VBtn>
          </DsEmptyState>
        </template>
      </VDataTableServer>
    </VCard>
  </div>
</template>

<style scoped>
.enterprise-dashboard { padding: 24px; min-height: 100vh; }
.table-card { border-radius: 16px; }
.appreciation-mobile-card { border-radius: 12px; }
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
