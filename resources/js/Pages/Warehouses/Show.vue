<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import { usePermission } from '@/composables/usePermission'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import DsFieldList from '@/components/ds/DsFieldList.vue'

const props = defineProps<{
  warehouse: {
    id: number
    name: string
    code: string
    location: string
    type_label: string
    capacity: number | null
    client: { id: number; name: string } | null
    description: string
    is_active: boolean
    inventory_items_count: number
    inventory_items: Array<{ id: number; name: string; category: string; quantity: number }>
  }
}>()

const { hasPermission } = usePermission()

const figures = computed(() => [
  { label: 'عدد الأصناف', value: props.warehouse.inventory_items_count },
  { label: 'السعة', value: props.warehouse.capacity ?? '—' },
])

const details = computed(() => [
  { key: 'code', label: 'الكود', value: props.warehouse.code, ltr: true },
  { key: 'client', label: 'العميل / المشروع', value: props.warehouse.client?.name },
  { key: 'location', label: 'الموقع', value: props.warehouse.location },
  { key: 'description', label: 'الوصف', value: props.warehouse.description, wide: true },
])
</script>

<template>
  <Head title="تفاصيل المخزن" />
  <div class="show-page-layout inv-ui" dir="rtl">
    <AppPageHeader
      variant="ink"
      :title="warehouse.name"
      subtitle="تفاصيل المخزن"
      icon="tabler-building-warehouse"
    >
      <template #title-append>
        <VChip size="small" variant="tonal" color="primary">
          {{ warehouse.type_label }}
        </VChip>
        <VChip :color="warehouse.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
          {{ warehouse.is_active ? 'نشط' : 'غير نشط' }}
        </VChip>
      </template>
      <template #actions>
        <VBtn
          v-if="hasPermission('warehouses.main.edit')"
          color="primary"
          prepend-icon="tabler-edit"
          @click="router.visit(`/inventory/warehouses/${warehouse.id}/edit`)"
        >
          تعديل
        </VBtn>
        <VBtn
          prepend-icon="tabler-arrow-right"
          variant="text"
          color="secondary"
          @click="router.visit('/inventory/warehouses')"
        >
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <VCol v-for="f in figures" :key="f.label" cols="6">
        <VCard class="h-100">
          <VCardText>
            <p class="text-body-2 text-medium-emphasis mb-1">
              {{ f.label }}
            </p>
            <p class="text-h4 mb-0">
              {{ f.value }}
            </p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardTitle class="pa-4">
            تفاصيل المخزن
          </VCardTitle>
          <VDivider />
          <VCardText>
            <DsFieldList :items="details" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardTitle class="pa-4">
            أصناف في المخزن
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VTable v-if="warehouse.inventory_items?.length" v-mobile-cards>
              <thead>
                <tr>
                  <th>الاسم</th>
                  <th>الفئة</th>
                  <th>الكمية</th>
                  <th>الإجراءات</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in warehouse.inventory_items" :key="item.id">
                  <td>{{ item.name }}</td>
                  <td>{{ item.category }}</td>
                  <td>{{ item.quantity }}</td>
                  <td>
                    <VBtn v-if="hasPermission('warehouses.items.view')" icon variant="text" aria-label="عرض" @click="router.visit(`/inventory/items/${item.id}`)">
                      <VIcon icon="tabler-eye" size="22" />
                      <VTooltip activator="parent">
                        عرض
                      </VTooltip>
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState
              v-else
              compact
              title="لا أصناف في المخزن"
              description="لم تُسجَّل أصناف في هذا المخزن بعد."
              icon="tabler-packages"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
@media (max-width: 599px) {
  .show-page-layout :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}
</style>
