<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  warehouses: { data: any[]; total: number; current_page: number; last_page: number }
  filters: { search?: string; active?: string }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const search = ref(props.filters?.search || '')
const activeFilter = ref(props.filters?.active || '')

const headers = [
  { title: 'الاسم', key: 'name' },
  { title: 'الكود', key: 'code' },
  { title: 'الموقع', key: 'location' },
  { title: 'عدد الأصناف', key: 'inventory_items_count' },
  { title: 'الحالة', key: 'is_active' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

function applyFilters() {
  router.get('/warehouses', {
    search: search.value || undefined,
    active: activeFilter.value || undefined,
  }, { preserveState: true, preserveScroll: true })
}

async function deleteWarehouse(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المخزن؟'))
    router.delete(`/warehouses/${id}`, { preserveScroll: true })
}

const hasWarehousesFilters = computed(() =>
  !!(String(search.value || '').trim() || activeFilter.value),
)

function resetWarehousesFilters() {
  search.value = ''
  activeFilter.value = ''
  router.get('/warehouses', {}, { preserveState: true, preserveScroll: true })
}

const emptyWarehousesDescription = computed(() =>
  hasWarehousesFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل المخازن.'
    : 'لم يُعرَّف أي مخزن بعد. يمكنك إضافة مخزناً جديداً وتنظيم المواقع والأصناف من هذه القائمة.',
)
</script>

<template>
  <Head title="المخازن" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
          <span>المخازن</span>
        </div>
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <div>
                <VCardTitle class="d-flex align-center gap-2">
                  <VIcon icon="tabler-building-warehouse" size="24" />
                  عرض المخازن
                </VCardTitle>
                <VCardSubtitle>إدارة المخازن والمواقع وحركة المخزون</VCardSubtitle>
              </div>
              <VBtn
                v-if="hasPermission('warehouses.main.create')"
                prepend-icon="tabler-plus"
                @click="router.visit('/warehouses/create')"
              >
                إضافة مخزن
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <div class="d-flex align-center gap-4 flex-wrap mb-6">
              <AppTextField
                v-model="search"
                placeholder="بحث (اسم، كود، موقع)"
                class="filter-inline-20"
                prepend-inner-icon="tabler-search"
                @keyup.enter="applyFilters"
              />
              <AppSelect
                v-model="activeFilter"
                :items="[
                  { title: 'الكل', value: '' },
                  { title: 'نشط', value: '1' },
                  { title: 'غير نشط', value: '0' },
                ]"
                class="filter-inline-12"
                placeholder="الحالة"
                @update:model-value="applyFilters"
              />
              <VBtn prepend-icon="tabler-filter" variant="tonal" @click="applyFilters">
                تطبيق
              </VBtn>
            </div>

            <VDataTableServer
              :headers="headers"
              :items="warehouses?.data || []"
              :items-length="warehouses?.total || 0"
              item-value="id"
              class="text-no-wrap"
              dir="rtl"
            >
              <template #item.name="{ item }">
                <span class="font-weight-medium">{{ item.name }}</span>
              </template>
              <template #item.code="{ item }">
                <VChip v-if="item.code" size="small" variant="tonal">
                  {{ item.code }}
                </VChip>
                <span v-else>-</span>
              </template>
              <template #item.location="{ item }">
                <span class="text-body-2">{{ item.location || '-' }}</span>
              </template>
              <template #item.inventory_items_count="{ item }">
                <span class="text-body-2">{{ item.inventory_items_count ?? 0 }}</span>
              </template>
              <template #item.is_active="{ item }">
                <VChip :color="item.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
                  {{ item.is_active ? 'نشط' : 'غير نشط' }}
                </VChip>
              </template>
              <template #item.actions="{ item }">
                <div class="d-flex gap-1">
                  <VBtn icon size="small" variant="text" @click="router.visit(`/warehouses/${item.id}`)">
                    <VIcon size="20" icon="tabler-eye" />
                  </VBtn>
                  <VBtn v-if="hasPermission('warehouses.main.edit')" icon size="small" variant="text" @click="router.visit(`/warehouses/${item.id}/edit`)">
                    <VIcon size="20" icon="tabler-edit" />
                  </VBtn>
                  <VBtn v-if="hasPermission('warehouses.main.delete')" icon size="small" color="error" variant="text" @click="deleteWarehouse(item.id)">
                    <VIcon size="20" icon="tabler-trash" />
                  </VBtn>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد مخازن"
                  :description="emptyWarehousesDescription"
                  icon="tabler-building-warehouse"
                >
                  <VBtn
                    v-if="hasWarehousesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetWarehousesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="hasPermission('warehouses.main.create')"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/warehouses/create')"
                  >
                    إضافة مخزن
                  </VBtn>
                </DsEmptyState>
              </template>
            </VDataTableServer>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
