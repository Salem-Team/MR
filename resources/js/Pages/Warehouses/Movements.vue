<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  movements: { data: any[]; total: number; current_page?: number; last_page?: number; per_page?: number }
  warehouses: Array<{ id: number; name: string; code: string }>
  typeLabels: Record<string, string>
  filters: Record<string, string>
}>()

const { hasPermission } = usePermission()

const warehouseId = ref(props.filters?.warehouse_id || '')
const typeFilter = ref(props.filters?.type || '')

function applyFilters(page = 1) {
  router.get('/warehouses/movements', {
    warehouse_id: warehouseId.value || undefined,
    type: typeFilter.value || undefined,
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

const currentPage = computed(() => props.movements?.current_page ?? 1)
const lastPage = computed(() => props.movements?.last_page ?? 1)

const hasMovementFilters = computed(() => !!(warehouseId.value || typeFilter.value))

function resetMovementFilters() {
  warehouseId.value = ''
  typeFilter.value = ''
  applyFilters(1)
}

const emptyMovementsDescription = computed(() =>
  hasMovementFilters.value
    ? 'لم نجد حركات تطابق المخزن أو نوع الحركة. جرّب مسح المرشحات.'
    : 'لا توجد حركات مخزون مسجّلة بعد. سجّل أول حركة وارد أو صادر أو تحويل.',
)
</script>

<template>
  <Head title="حركة المخزون" />
  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
          <a href="/warehouses" class="text-primary text-decoration-none">المخازن</a>
          <VIcon icon="tabler-chevron-left" size="18" />
          <span>حركة المخزون</span>
        </div>
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon icon="tabler-arrow-left-right" size="24" />
                حركة المخزون
              </VCardTitle>
              <VBtn v-if="hasPermission('warehouses.movements.create')" prepend-icon="tabler-plus" @click="router.visit('/warehouses/movements/create')">
                تسجيل حركة
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <div class="d-flex align-center gap-4 flex-wrap mb-6">
              <AppSelect
                v-model="warehouseId"
                :items="[{ title: 'كل المخازن', value: '' }, ...(warehouses || []).map(w => ({ title: w.name, value: String(w.id) }))]"
                class="filter-inline-14"
                placeholder="المخزن"
                @update:model-value="applyFilters(1)"
              />
              <AppSelect
                v-model="typeFilter"
                :items="[{ title: 'الكل', value: '' }, ...Object.entries(typeLabels || {}).map(([k, v]) => ({ title: v, value: k }))]"
                class="filter-inline-12"
                placeholder="نوع الحركة"
                @update:model-value="applyFilters(1)"
              />
              <VBtn prepend-icon="tabler-filter" variant="tonal" @click="applyFilters(1)">
                تطبيق
              </VBtn>
            </div>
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
                @click="router.visit('/warehouses/movements/create')"
              >
                تسجيل حركة
              </VBtn>
            </DsEmptyState>
            <template v-else>
              <VTable>
                <thead>
                  <tr>
                    <th>التاريخ</th>
                    <th>النوع</th>
                    <th>العنصر</th>
                    <th>المخزن</th>
                    <th>الكمية</th>
                    <th>السابق</th>
                    <th>الجديد</th>
                    <th>ملاحظات</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="m in movements?.data || []" :key="m.id">
                    <td>{{ m.movement_date ? new Date(m.movement_date).toLocaleDateString('ar-SA') : '-' }}</td>
                    <td>
                      <VChip :color="getTypeColor(m.type)" size="small" variant="tonal">
                        {{ m.type_label ?? typeLabels?.[m.type] ?? m.type }}
                      </VChip>
                    </td>
                    <td>{{ m.item?.name ?? '-' }}</td>
                    <td>{{ m.warehouse?.name ?? '-' }}</td>
                    <td>{{ m.quantity }}</td>
                    <td>{{ m.previous_quantity }}</td>
                    <td>{{ m.new_quantity }}</td>
                    <td>{{ m.notes || '-' }}</td>
                  </tr>
                </tbody>
              </VTable>
              <div v-if="lastPage > 1" class="d-flex justify-center mt-4">
                <VPagination
                  :model-value="currentPage"
                  :length="lastPage"
                  :total-visible="7"
                  @update:model-value="(p: number) => applyFilters(p)"
                />
              </div>
            </template>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
