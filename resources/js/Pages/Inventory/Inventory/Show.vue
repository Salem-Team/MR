<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { ref } from 'vue'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  item: {
    id: number
    name: string
    category: string
    quantity: number
    is_low_stock?: boolean
    reserved?: number
    description: string | null
    brand: string | null
    model: string | null
    purchase_price?: number | null
    depreciation_rate: number | null
    image: string | null
    assets: any[]
  }
}>()

function formatCurrency(amount: number | null) {
  if (!amount)
    return '-'
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

const { showConfirmDelete } = useDialog()
const { hasPermission } = usePermission()

const adjustOpen = ref(false)
const adjust = useForm({ mode: 'add', quantity: 1 as number | null, reason: '' })
const adjustModes = [
  { title: 'إضافة كمية', value: 'add' },
  { title: 'سحب كمية', value: 'remove' },
  { title: 'ضبط على الكمية المجرودة', value: 'set' },
]

function submitAdjust() {
  adjust.post(`/inventory/items/${props.item.id}/adjust-stock`, {
    preserveScroll: true,
    onSuccess: () => {
      adjustOpen.value = false
      adjust.reset()
    },
  })
}

async function deleteItem() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العنصر؟')) {
    router.delete(`/inventory/items/${props.item.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/inventory?tab=inventory')
      },
    })
  }
}
</script>

<template>
  <Head :title="item.name" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <!-- Main Details Card -->
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <div class="d-flex align-center gap-4">
                <VAvatar
                  v-if="item.image"
                  size="80"
                  :image="item.image"
                  rounded
                />
                <VAvatar
                  v-else
                  size="80"
                  color="primary"
                  variant="tonal"
                  rounded
                >
                  <VIcon
                    icon="tabler-package"
                    size="40"
                  />
                </VAvatar>
                <div>
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon
                      icon="tabler-package"
                      size="24"
                    />
                    {{ item.name }}
                  </VCardTitle>
                  <VCardSubtitle class="mt-1">
                    <VChip
                      size="small"
                      variant="tonal"
                      color="primary"
                    >
                      {{ item.category }}
                    </VChip>
                  </VCardSubtitle>
                </div>
              </div>
              <div class="d-flex gap-2 flex-wrap">
                <VBtn
                  v-if="hasPermission('warehouses.movements.create')"
                  prepend-icon="tabler-arrows-up-down"
                  variant="tonal"
                  color="success"
                  @click="adjustOpen = true"
                >
                  تعديل الكمية
                </VBtn>
                <VBtn
                  prepend-icon="tabler-edit"
                  variant="tonal"
                  @click="router.visit(`/inventory/items/${item.id}/edit`)"
                >
                  تعديل
                </VBtn>
                <VBtn
                  prepend-icon="tabler-trash"
                  color="error"
                  variant="tonal"
                  @click="deleteItem"
                >
                  حذف
                </VBtn>
                <VBtn
                  prepend-icon="tabler-arrow-right"
                  variant="outlined"
                  color="secondary"
                  @click="router.visit('/inventory?tab=inventory')"
                >
                  رجوع
                </VBtn>
              </div>
            </div>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VRow>
              <!-- Basic Information -->
              <VCol cols="12">
                <h6 class="text-h6 mb-4 d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-info-circle"
                    size="20"
                  />
                  المعلومات الأساسية
                </h6>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-tag" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      الاسم
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.name }}
                    </p>
                  </div>
                </div>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="info"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-category" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      الفئة
                    </p>
                    <VChip
                      size="small"
                      variant="tonal"
                      color="info"
                    >
                      {{ item.category }}
                    </VChip>
                  </div>
                </div>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="success"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-hash" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      الكمية المتاحة
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.quantity - (item.reserved ?? 0) }}
                      <span v-if="item.reserved" class="text-caption text-medium-emphasis">(الإجمالي {{ item.quantity }}، محجوز {{ item.reserved }})</span>
                      <VChip
                        v-if="item.is_low_stock"
                        size="x-small"
                        color="warning"
                        variant="tonal"
                        class="ms-2"
                      >
                        مخزون منخفض
                      </VChip>
                    </p>
                  </div>
                </div>
              </VCol>

              <VCol
                v-if="item.purchase_price !== undefined"
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="warning"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-currency-dollar" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      سعر الشراء
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ formatCurrency(item.purchase_price) }}
                    </p>
                  </div>
                </div>
              </VCol>

              <!-- Additional Information -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <h6 class="text-h6 mb-4 d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-file-text"
                    size="20"
                  />
                  معلومات إضافية
                </h6>
              </VCol>

              <VCol
                v-if="item.brand"
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="secondary"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-brand-apple" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      العلامة التجارية
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.brand }}
                    </p>
                  </div>
                </div>
              </VCol>

              <VCol
                v-if="item.model"
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="secondary"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-device-desktop" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      الموديل
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.model }}
                    </p>
                  </div>
                </div>
              </VCol>

              <VCol
                v-if="item.depreciation_rate"
                cols="12"
                md="6"
              >
                <div class="d-flex align-center gap-3 pa-4 border rounded">
                  <VAvatar
                    color="error"
                    variant="tonal"
                    size="40"
                  >
                    <VIcon icon="tabler-percentage" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      نسبة الإهلاك
                    </p>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.depreciation_rate }}%
                    </p>
                  </div>
                </div>
              </VCol>

              <VCol
                v-if="item.description"
                cols="12"
              >
                <div class="pa-4 border rounded">
                  <p class="text-body-2 text-medium-emphasis mb-2 d-flex align-center gap-2">
                    <VIcon
                      icon="tabler-file-text"
                      size="18"
                    />
                    الوصف
                  </p>
                  <p class="text-body-1 mb-0">
                    {{ item.description }}
                  </p>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Assets Section -->
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon
                  icon="tabler-device-desktop"
                  size="24"
                />
                الأصول المرتبطة
              </VCardTitle>
              <VBtn
                prepend-icon="tabler-plus"
                @click="router.visit(`/inventory/assets/create?inventory_item_id=${item.id}`)"
              >
                إضافة أصل جديد
              </VBtn>
            </div>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VTable v-mobile-cards
              v-if="item.assets && item.assets.length > 0"
              class="text-no-wrap"
            >
              <thead>
                <tr>
                  <th>رقم الأصل</th>
                  <th>الرقم التسلسلي</th>
                  <th>الحالة</th>
                  <th>المعين إلى</th>
                  <th>الإجراءات</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="asset in item.assets"
                  :key="asset.id"
                >
                  <td>
                    <span class="text-body-1 font-weight-medium">{{ asset.asset_tag }}</span>
                  </td>
                  <td>
                    <span class="text-body-2">{{ asset.serial_number || '-' }}</span>
                  </td>
                  <td>
                    <VChip
                      size="small"
                      variant="tonal"
                      color="primary"
                    >
                      {{ asset.status }}
                    </VChip>
                  </td>
                  <td>
                    <div v-if="asset.assigned_user">
                      <div class="text-body-2 font-weight-medium">
                        {{ asset.assigned_user.name }}
                      </div>
                      <div class="text-caption text-medium-emphasis">
                        {{ asset.assigned_user.email }}
                      </div>
                    </div>
                    <span
                      v-else
                      class="text-body-2 text-medium-emphasis"
                    >-</span>
                  </td>
                  <td>
                    <VBtn
                      icon
                      size="small"
                      variant="text"
                      @click="router.visit(`/inventory/assets/${asset.id}`)"
                    >
                      <VIcon
                        size="22"
                        icon="tabler-eye"
                      />
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState
              v-else
              compact
              class="mt-4"
              title="لا أصول مرتبطة"
              description="لم تُربط أصول بهذا العنصر في المخزون بعد."
              icon="tabler-packages"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>

  <VDialog v-model="adjustOpen" max-width="440" dir="rtl">
    <VCard title="تعديل كمية المخزون">
      <VCardText>
        <p class="text-body-2 mb-4">الكمية الحالية: {{ item.quantity }}</p>
        <AppSelect v-model="adjust.mode" :items="adjustModes" label="نوع التعديل" class="mb-3" />
        <AppTextField
          v-model.number="adjust.quantity"
          type="number"
          min="0"
          :label="adjust.mode === 'set' ? 'الكمية المجرودة' : 'الكمية'"
          :error-messages="adjust.errors.quantity"
          class="mb-3"
        />
        <AppTextField v-model="adjust.reason" label="السبب" :error-messages="adjust.errors.reason" />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="adjustOpen = false">إلغاء</VBtn>
        <VBtn color="primary" :loading="adjust.processing" @click="submitAdjust">حفظ</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
