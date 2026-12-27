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
    project?: { id: number; name: string } | null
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
  { key: 'client', label: 'العميل', value: props.warehouse.client?.name },
  { key: 'project', label: 'المشروع', value: props.warehouse.project?.name },
  { key: 'location', label: 'الموقع', value: props.warehouse.location },
  { key: 'description', label: 'الوصف', value: props.warehouse.description, wide: true },
])
</script>

<template>
  <Head title="تفاصيل المخزن" />
  <div class="show-page-layout inv-ui" dir="rtl">
    <AppPageHeader
      variant="gradient"
      class="inv-hero"
      :title="warehouse.name"
      icon="tabler-building-warehouse"
    >
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" class="inv-hero__back" @click="router.visit('/inventory/warehouses')">
          رجوع
        </VBtn>
      </template>
      <template #meta>
        <ul class="inv-hero__facts" aria-label="بيانات المخزن">
          <li>
            <VIcon :icon="warehouse.is_active ? 'tabler-circle-check' : 'tabler-circle-x'" size="16" />
            {{ warehouse.is_active ? 'نشط' : 'غير نشط' }}
          </li>
          <li v-if="warehouse.type_label">
            <VIcon icon="tabler-building-warehouse" size="16" />
            {{ warehouse.type_label }}
          </li>
        </ul>
      </template>
      <template v-if="hasPermission('warehouses.main.edit')" #actions>
        <VBtn
          variant="tonal"
          color="white"
          prepend-icon="tabler-edit"
          @click="router.visit(`/inventory/warehouses/${warehouse.id}/edit`)"
        >
          تعديل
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
/* الأزرار شريط مستقل تحت الهوية، مثل رأس صفحة العميل */
.inv-hero :deep(.app-page-header__lead),
.inv-hero :deep(.app-page-header__actions) {
  width: 100%;
}

.inv-hero :deep(.app-page-header__actions) {
  padding-block-start: 1rem;
  border-top: 1px solid rgba(255, 255, 255, 0.14);
}

.inv-hero__back {
  margin-block-end: 0.25rem;
  margin-inline-start: -0.5rem;
}

.inv-hero__facts {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem 1.25rem;
  margin: 0.5rem 0 0;
  padding: 0;
  list-style: none;
  color: rgba(255, 255, 255, 0.82);
  font-size: 0.875rem;
}

.inv-hero__facts li {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
}

@media (max-width: 599px) {
  .show-page-layout :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}
</style>
