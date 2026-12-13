<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import DsFieldList from '@/components/ds/DsFieldList.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'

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
    unit: string | null
    warehouse_id: number | null
    stock: Array<{ id: number; warehouse: string | null; quantity: number; reserved: number }>
  }
  warehouses: Array<{ id: number; name: string }>
}>()

function formatCurrency(amount: number | null) {
  if (!amount)
    return '—'
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

// نفس ألوان وتسميات حالة الأصل في Assets/Show.vue
const assetStatuses: Record<string, { title: string; color: string }> = {
  available: { title: 'متاح', color: 'success' },
  assigned: { title: 'معين', color: 'primary' },
  maintenance: { title: 'في الصيانة', color: 'warning' },
  out_of_order: { title: 'متعطل', color: 'error' },
  broken: { title: 'تالف', color: 'error' },
  retired: { title: 'متقاعد', color: 'secondary' },
}

const figures = computed(() => [
  { label: 'الكمية المتاحة', value: props.item.quantity - (props.item.reserved ?? 0), low: props.item.is_low_stock },
  { label: 'الإجمالي', value: props.item.quantity },
  { label: 'محجوز', value: props.item.reserved ?? 0 },
  ...(props.item.purchase_price !== undefined
    ? [{ label: 'سعر الشراء', value: formatCurrency(props.item.purchase_price) }]
    : []),
])

const details = computed(() => [
  { key: 'brand', label: 'العلامة التجارية', value: props.item.brand },
  { key: 'model', label: 'الموديل', value: props.item.model },
  { key: 'depreciation', label: 'نسبة الإهلاك', value: props.item.depreciation_rate != null ? `${props.item.depreciation_rate}%` : null },
  { key: 'description', label: 'الوصف', value: props.item.description, wide: true },
])

const { showConfirmDelete } = useDialog()
const { hasPermission } = usePermission()

// التوزيع من مخزن هذا الصف إلى باقي المخازن
const distributeOpen = ref(false)
const distribute = useForm({ quantities: {} as Record<number, number | null> })
const targets = computed(() => props.warehouses.filter(w => w.id !== props.item.warehouse_id))
const distributeTotal = computed(() => Object.values(distribute.quantities).reduce<number>((sum, q) => sum + (Number(q) || 0), 0))
const currentWarehouse = computed(() => props.warehouses.find(w => w.id === props.item.warehouse_id)?.name)

function submitDistribute() {
  distribute
    .transform(data => ({
      rows: Object.entries(data.quantities)
        .filter(([, q]) => Number(q) > 0)
        .map(([id, q]) => ({ warehouse_id: Number(id), quantity: Number(q) })),
    }))
    .post(`/inventory/items/${props.item.id}/distribute`, {
      preserveScroll: true,
      onSuccess: () => {
        distributeOpen.value = false
        distribute.reset()
      },
    })
}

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
    <AppPageHeader
      variant="ink"
      :title="item.name"
      subtitle="صنف مخزني"
      icon="tabler-package"
    >
      <template #title-append>
        <VChip size="small" variant="tonal" color="primary">
          {{ item.category }}
        </VChip>
      </template>
      <template #actions>
        <VBtn
          v-if="hasPermission('warehouses.movements.create')"
          prepend-icon="tabler-arrows-up-down"
          color="primary"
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
        <VMenu v-if="hasPermission('warehouses.items.delete')">
          <template #activator="{ props: menu }">
            <VBtn v-bind="menu" variant="tonal" color="secondary" prepend-icon="tabler-dots-vertical">
              المزيد
            </VBtn>
          </template>
          <VList>
            <VListItem class="text-error" prepend-icon="tabler-trash" title="حذف" @click="deleteItem" />
          </VList>
        </VMenu>
        <VBtn
          prepend-icon="tabler-arrow-right"
          variant="text"
          color="secondary"
          @click="router.visit('/inventory?tab=inventory')"
        >
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <VCol v-for="f in figures" :key="f.label" cols="6" :md="12 / figures.length">
        <VCard class="h-100">
          <VCardText>
            <p class="text-body-2 text-medium-emphasis mb-1">
              {{ f.label }}
            </p>
            <p class="text-h4 mb-0" :class="{ 'text-warning': f.low }">
              <bdi>{{ f.value }}</bdi>
            </p>
            <div v-if="f.low" class="d-flex align-center gap-1 mt-1 text-warning text-body-2">
              <VIcon icon="tabler-alert-triangle" size="18" />
              مخزون منخفض
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardTitle class="pa-4">
            تفاصيل الصنف
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VAvatar v-if="item.image" size="96" :image="item.image" rounded class="mb-4" />
            <DsFieldList :items="details" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon icon="tabler-building-warehouse" size="24" />
                التوزيع على المخازن
              </VCardTitle>
              <VBtn
                v-if="hasPermission('warehouses.transfers.create') && item.warehouse_id && item.quantity > 0 && targets.length"
                prepend-icon="tabler-arrows-split"
                @click="distributeOpen = true"
              >
                توزيع
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <VAlert v-if="!item.warehouse_id" type="warning" variant="tonal" class="mb-4">
              الصنف غير محدد له مخزن — حدده من زر «تعديل».
            </VAlert>
            <VTable v-mobile-cards>
              <thead>
                <tr>
                  <th>المخزن</th>
                  <th>الإجمالي</th>
                  <th>محجوز</th>
                  <th>المتاح</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in item.stock" :key="row.id">
                  <td>
                    <a v-if="row.id !== item.id" href="#" @click.prevent="router.visit(`/inventory/items/${row.id}`)">{{ row.warehouse ?? 'بدون مخزن' }}</a>
                    <strong v-else>{{ row.warehouse ?? 'بدون مخزن' }}</strong>
                  </td>
                  <td>{{ row.quantity }}</td>
                  <td>{{ row.reserved }}</td>
                  <td>{{ row.quantity - row.reserved }}</td>
                </tr>
              </tbody>
            </VTable>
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
                v-if="hasPermission('assets.main.create')"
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
                      :color="assetStatuses[asset.status]?.color ?? 'secondary'"
                    >
                      {{ assetStatuses[asset.status]?.title ?? 'غير محدد' }}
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
                      variant="text"
                      aria-label="عرض"
                      @click="router.visit(`/inventory/assets/${asset.id}`)"
                    >
                      <VTooltip activator="parent">عرض</VTooltip>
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

  <VDialog v-model="distributeOpen" max-width="520" dir="rtl" scrollable>
    <VCard title="توزيع على المخازن">
      <VCardText>
        <p class="text-body-2 mb-4">
          من {{ currentWarehouse }} — الموجود: <bdi>{{ item.quantity }}</bdi> · سيتم نقل: <bdi>{{ distributeTotal }}</bdi>
        </p>
        <VAlert v-if="Object.keys(distribute.errors).length" type="error" variant="tonal" class="mb-4">
          {{ Object.values(distribute.errors).join(' ') }}
        </VAlert>
        <VAlert v-if="distributeTotal > item.quantity" type="warning" variant="tonal" class="mb-4">
          الكمية المطلوب نقلها (<bdi>{{ distributeTotal }}</bdi>) أكبر من الموجود (<bdi>{{ item.quantity }}</bdi>).
        </VAlert>
        <AppTextField
          v-for="w in targets"
          :key="w.id"
          v-model.number="distribute.quantities[w.id]"
          :label="w.name"
          type="number"
          min="0"
          placeholder="0"
          class="mb-3"
        />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="distributeOpen = false">إلغاء</VBtn>
        <VBtn
          color="primary"
          :loading="distribute.processing"
          :disabled="distributeTotal < 1 || distributeTotal > item.quantity"
          @click="submitDistribute"
        >
          توزيع
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>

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

<style scoped>
@media (max-width: 599px) {
  .show-page-layout :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}
</style>
