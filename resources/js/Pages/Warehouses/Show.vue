<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'

defineProps<{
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
</script>

<template>
  <Head title="تفاصيل المخزن" />
  <div class="index-page-layout inv-ui" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon icon="tabler-building-warehouse" size="24" />
                {{ warehouse.name }}
              </VCardTitle>
              <VBtn v-if="hasPermission('warehouses.main.edit')" variant="tonal" @click="router.visit(`/inventory/warehouses/${warehouse.id}/edit`)">
                تعديل
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol cols="12" md="6">
                <p><strong>الكود:</strong> {{ warehouse.code || '-' }}</p>
                <p><strong>النوع:</strong> {{ warehouse.type_label }}</p>
                <p><strong>العميل / المشروع:</strong> {{ warehouse.client?.name || '-' }}</p>
                <p><strong>السعة:</strong> {{ warehouse.capacity ?? '-' }}</p>
                <p><strong>الموقع:</strong> {{ warehouse.location || '-' }}</p>
                <p>
                  <strong>الحالة:</strong> <VChip :color="warehouse.is_active ? 'success' : 'secondary'" size="small">
                    {{ warehouse.is_active ? 'نشط' : 'غير نشط' }}
                  </VChip>
                </p>
                <p><strong>عدد الأصناف:</strong> {{ warehouse.inventory_items_count }}</p>
                <p v-if="warehouse.description">
                  <strong>الوصف:</strong> {{ warehouse.description }}
                </p>
              </VCol>
            </VRow>
            <VRow v-if="warehouse.inventory_items?.length" class="mt-4">
              <VCol cols="12">
                <h4 class="mb-3">
                  أصناف في المخزن
                </h4>
                <VTable v-mobile-cards>
                  <thead>
                    <tr>
                      <th>الاسم</th>
                      <th>الفئة</th>
                      <th>الكمية</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in warehouse.inventory_items" :key="item.id">
                      <td>{{ item.name }}</td>
                      <td>{{ item.category }}</td>
                      <td>{{ item.quantity }}</td>
                      <td>
                        <VBtn size="small" variant="text" @click="router.visit(`/inventory/items/${item.id}`)">
                          عرض
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
