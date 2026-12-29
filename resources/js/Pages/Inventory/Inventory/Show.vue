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

// أرقام الرأس على كل المخازن، مثل جدول التوزيع تحتها
const figures = computed(() => {
  const total = props.item.stock.reduce((sum, row) => sum + row.quantity, 0)
  const reserved = props.item.stock.reduce((sum, row) => sum + row.reserved, 0)

  return [
    { label: 'الكمية المتاحة', value: total - reserved, low: props.item.is_low_stock },
    { label: 'الإجمالي', value: total },
    { label: 'محجوز', value: reserved },
    ...(props.item.purchase_price !== undefined
      ? [{ label: 'سعر الشراء', value: formatCurrency(props.item.purchase_price) }]
      : []),
  ]
})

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
        router.visit('/inventory/items')
      },
    })
  }
}
</script>

<template>
  <Head :title="item.name" />

  <div class="show-page-layout" dir="rtl">
    <AppPageHeader
      variant="gradient"
      class="inv-hero"
      :title="item.name"
      icon="tabler-package"
    >
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" class="inv-hero__back" @click="router.visit('/inventory/items')">
          رجوع
        </VBtn>
      </template>
      <template #meta>
        <ul class="inv-hero__facts" aria-label="بيانات الصنف">
          <li v-if="item.category">
            <VIcon icon="tabler-category" size="16" />
            {{ item.category }}
          </li>
          <li v-if="currentWarehouse">
            <VIcon icon="tabler-building-warehouse" size="16" />
            {{ currentWarehouse }}
          </li>
          <li v-if="item.unit">
            <VIcon icon="tabler-ruler-measure" size="16" />
            {{ item.unit }}
          </li>
        </ul>
      </template>
      <template #actions>
        <VBtn
          v-if="hasPermission('warehouses.movements.create')"
          prepend-icon="tabler-arrows-up-down"
          color="white"
          @click="adjustOpen = true"
        >
          تعديل الكمية
        </VBtn>
        <VBtn
          v-if="hasPermission('warehouses.items.edit')"
          prepend-icon="tabler-edit"
          variant="tonal"
          color="white"
          @click="router.visit(`/inventory/items/${item.id}/edit`)"
        >
          تعديل
        </VBtn>
        <VMenu v-if="hasPermission('warehouses.items.delete')">
          <template #activator="{ props: menu }">
            <VBtn v-bind="menu" variant="text" color="white" class="inv-hero__end" prepend-icon="tabler-dots">
              المزيد
            </VBtn>
          </template>
          <VList>
            <VListItem class="text-error" prepend-icon="tabler-trash" title="حذف" @click="deleteItem" />
          </VList>
        </VMenu>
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
        <VRow>
          <VCol
            v-for="(w, i) in targets"
            :key="w.id"
            cols="12"
            :sm="targets.length % 2 && i === targets.length - 1 ? 12 : 6"
          >
            <AppTextField
              v-model.number="distribute.quantities[w.id]"
              :label="w.name"
              type="number"
              inputmode="numeric"
              min="0"
              placeholder="0"
            />
          </VCol>
        </VRow>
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
        <VRow>
          <VCol cols="12" sm="6">
            <AppSelect v-model="adjust.mode" :items="adjustModes" label="نوع التعديل *" />
          </VCol>
          <VCol cols="12" sm="6">
            <AppTextField
              v-model.number="adjust.quantity"
              type="number"
              inputmode="numeric"
              min="0"
              :label="adjust.mode === 'set' ? 'الكمية المجرودة *' : 'الكمية *'"
              :error-messages="adjust.errors.quantity"
            />
          </VCol>
          <VCol cols="12">
            <AppTextField v-model="adjust.reason" label="السبب *" :error-messages="adjust.errors.reason" />
          </VCol>
        </VRow>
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

@media (min-width: 960px) {
  .inv-hero :deep(.inv-hero__end) {
    margin-inline-start: auto;
  }
}

@media (max-width: 599px) {
  .show-page-layout :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}
</style>
