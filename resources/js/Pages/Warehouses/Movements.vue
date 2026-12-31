<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { formatDate } from '@/utils/date'
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import MovementTabs from './MovementTabs.vue'
import DsTableCard from '@/components/DsTableCard.vue'

const props = defineProps<{
  movements: { data: any[]; total: number; current_page?: number; last_page?: number; per_page?: number }
  warehouses: Array<{ id: number; name: string; code: string }>
  typeLabels: Record<string, string>
  clients: Array<{ id: number; name: string }>
  projects?: Array<{ id: number; name: string }>
  costCenters?: Array<{ id: number; code: string; name: string }>
  filters: Record<string, string>
}>()

const { hasPermission } = usePermission()
const { showConfirm } = useDialog()

async function reverseMovement(id: number) {
  if (await showConfirm({ title: 'تأكيد عكس الحركة', message: 'سيتم تسجيل حركة معاكسة لهذه الحركة. هل تريد المتابعة؟', confirmText: 'عكس الحركة', variant: 'warning' }))
    router.post(`/inventory/warehouses/movements/${id}/reverse`, {}, { preserveScroll: true })
}

const warehouseId = ref(props.filters?.warehouse_id || '')
const typeFilter = ref(props.filters?.type || '')
const clientId = ref(props.filters?.client_id || '')
const projectId = ref(props.filters?.project_id || '')
const costCenterId = ref(props.filters?.cost_center_id || '')

function applyFilters(page = 1) {
  router.get('/inventory/warehouses/movements', {
    warehouse_id: warehouseId.value || undefined,
    type: typeFilter.value || undefined,
    client_id: clientId.value || undefined,
    project_id: projectId.value || undefined,
    cost_center_id: costCenterId.value || undefined,
    from_date: props.filters?.from_date,
    to_date: props.filters?.to_date,
    page,
  }, { preserveState: true, preserveScroll: true })
}

function getTypeColor(type: string) {
  const map: Record<string, string> = {
    in: 'success',
    out: 'error',
    transfer: 'info',
    adjustment: 'warning',
    damage: 'error',
  }
  return map[type] || 'secondary'
}

const exportUrl = computed(() => `/inventory/warehouses/movements/export?${new URLSearchParams(Object.entries(props.filters ?? {}).filter(([, v]) => v) as [string, string][])}`)

const currentPage = computed(() => props.movements?.current_page ?? 1)
const lastPage = computed(() => props.movements?.last_page ?? 1)

const hasMovementFilters = computed(() => !!(warehouseId.value || typeFilter.value || clientId.value || projectId.value || costCenterId.value))

function resetMovementFilters() {
  warehouseId.value = ''
  typeFilter.value = ''
  clientId.value = ''
  projectId.value = ''
  costCenterId.value = ''
  applyFilters(1)
}


const emptyMovementsDescription = computed(() =>
  hasMovementFilters.value
    ? 'لم نجد حركات تطابق المخزن أو نوع الحركة. جرّب مسح المرشحات.'
    : 'لا توجد حركات مخزون مسجّلة بعد. سجّل أول حركة وارد أو صادر أو تحويل.',
)

const filterChips = computed(() => [
  warehouseId.value && { label: `المخزن: ${props.warehouses?.find(w => String(w.id) === warehouseId.value)?.name}`, clear: () => { warehouseId.value = ''; applyFilters(1) } },
  typeFilter.value && { label: `النوع: ${props.typeLabels?.[typeFilter.value] ?? typeFilter.value}`, clear: () => { typeFilter.value = ''; applyFilters(1) } },
  clientId.value && { label: `العميل / المشروع: ${props.clients?.find(c => String(c.id) === clientId.value)?.name}`, clear: () => { clientId.value = ''; applyFilters(1) } },
  projectId.value && { label: `المشروع: ${props.projects?.find(p => String(p.id) === projectId.value)?.name}`, clear: () => { projectId.value = ''; applyFilters(1) } },
  costCenterId.value && { label: `مركز التكلفة: ${props.costCenters?.find(c => String(c.id) === costCenterId.value)?.name}`, clear: () => { costCenterId.value = ''; applyFilters(1) } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="حركة المخزون" />
  <div class="index-page-layout inv-ui" dir="rtl">
    <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
      <a href="/inventory/warehouses" class="text-primary text-decoration-none">المخازن</a>
      <VIcon icon="tabler-chevron-left" size="18" />
      <span>حركة المخزون</span>
    </div>
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="حركة المخزون"
        icon="tabler-arrow-left-right"
      >
        <template #actions>
          <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" :href="exportUrl">
            تصدير Excel
          </VBtn>
          <TechnicalOfficeImportButton
            v-if="hasPermission('warehouses.movements.create')" color="white" class="header-btn"
            url="/inventory/warehouses/movements/import" template-url="/inventory/warehouses/movements/template"
          />
          <VBtn
            v-if="hasPermission('warehouses.movements.create')"
            color="white"
            class="header-btn"
            prepend-icon="tabler-plus"
            @click="router.visit('/inventory/warehouses/movements/create')"
          >
            تسجيل حركة
          </VBtn>
        </template>
      </AppPageHeader>
    </div>
    <MovementTabs />
    <VRow>
      <VCol cols="12">
        <DsTableCard
      title="سجل الحركات"
      :chips="filterChips"
      @reset="resetMovementFilters"
      body-class="pa-0"
    >
      <template #filters>
        <AppSelect
          v-model="warehouseId"
          :items="[{ title: 'كل المخازن', value: '' }, ...(warehouses || []).map(w => ({ title: w.name, value: String(w.id) }))]"
          class="filter-inline-14"
          aria-label="المخزن"
          placeholder="المخزن"
          @update:model-value="applyFilters(1)"
        />
        <AppSelect
          v-model="typeFilter"
          :items="[{ title: 'الكل', value: '' }, ...Object.entries(typeLabels || {}).map(([k, v]) => ({ title: v, value: k }))]"
          class="filter-inline-12"
          aria-label="نوع الحركة"
          placeholder="نوع الحركة"
          @update:model-value="applyFilters(1)"
        />
        <AppSelect
          v-model="clientId"
          :items="[{ title: 'كل العملاء', value: '' }, ...(clients || []).map(c => ({ title: c.name, value: String(c.id) }))]"
          class="filter-inline-14"
          aria-label="العميل / المشروع"
          placeholder="العميل / المشروع"
          @update:model-value="applyFilters(1)"
        />
        <AppSelect
          v-model="projectId"
          :items="[{ title: 'كل المشاريع', value: '' }, ...(projects || []).map(p => ({ title: p.name, value: String(p.id) }))]"
          class="filter-inline-14"
          aria-label="المشروع"
          placeholder="المشروع"
          @update:model-value="applyFilters(1)"
        />
        <AppSelect
          v-model="costCenterId"
          :items="[{ title: 'كل مراكز التكلفة', value: '' }, ...(costCenters || []).map(c => ({ title: `${c.code} - ${c.name}`, value: String(c.id) }))]"
          class="filter-inline-14"
          aria-label="مركز التكلفة"
          placeholder="مركز التكلفة"
          @update:model-value="applyFilters(1)"
        />
        <VBtn prepend-icon="tabler-filter" variant="outlined" @click="applyFilters(1)">
          تطبيق
        </VBtn>
      </template>
      <VCardText>
        <DsEmptyState
          v-if="!(movements?.data?.length)"
          compact
          title="لا توجد حركات مخزون"
          :description="emptyMovementsDescription"
          icon="tabler-arrow-left-right"
        >
          <VBtn
            v-if="hasMovementFilters"
            variant="tonal"
            color="secondary"
            @click="resetMovementFilters"
          >
            إعادة تعيين الفلاتر
          </VBtn>
          <VBtn
            v-else-if="hasPermission('warehouses.movements.create')"
            color="primary"
            prepend-icon="tabler-plus"
            @click="router.visit('/inventory/warehouses/movements/create')"
          >
            تسجيل حركة
          </VBtn>
        </DsEmptyState>
        <template v-else>
          <VTable v-mobile-cards>
            <thead>
              <tr>
                <th>رقم الحركة</th>
                <th>التاريخ</th>
                <th>النوع</th>
                <th>العنصر</th>
                <th>المخزن</th>
                <th>العميل</th>
                <th>المشروع</th>
                <th>مركز التكلفة</th>
                <th>الكمية</th>
                <th>السابق</th>
                <th>الجديد</th>
                <th>ملاحظات</th>
                <th v-if="hasPermission('warehouses.movements.create')" />
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in movements?.data || []" :key="m.id">
                <td class="text-no-wrap">{{ m.number ?? '-' }}</td>
                <td>{{ formatDate(m.movement_date) }}</td>
                <td>
                  <VChip :color="getTypeColor(m.type)" size="small" variant="tonal">
                    {{ m.type_label ?? typeLabels?.[m.type] ?? m.type }}
                  </VChip>
                </td>
                <td>{{ m.item?.name ?? '-' }}</td>
                <td>{{ m.warehouse?.name ?? '-' }}</td>
                <td>{{ m.client?.name ?? '-' }}</td>
                <td>{{ m.project ?? '-' }}</td>
                <td>{{ m.cost_center ?? '-' }}</td>
                <td>{{ m.quantity }}</td>
                <td>{{ m.previous_quantity }}</td>
                <td>{{ m.new_quantity }}</td>
                <td>{{ m.notes || '-' }}</td>
                <td v-if="hasPermission('warehouses.movements.create')">
                  <VBtn v-if="m.can_reverse" size="small" variant="tonal" color="warning" @click="reverseMovement(m.id)">
                    عكس
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>
          <div class="d-flex justify-center mt-4">
            <InventoryPagination
              :model-value="currentPage"
              :length="lastPage"
              @update:model-value="(p: number) => applyFilters(p)"
            />
          </div>
        </template>
      </VCardText>
    </DsTableCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
@media (max-width: 599px) {
  .inv-toolbar :deep(.v-btn) {
    min-block-size: 44px;
  }
}
</style>
