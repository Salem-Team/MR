<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useDebounceFn } from '@vueuse/core'
import { usePermission } from '@/composables/usePermission'

const { hasPermission } = usePermission()
const props = defineProps<{
  kpis: {
    items: number
    new_items: number
    low_stock: number
    warehouses: number
    open_supply_orders: number
    new_supply_orders: number
    movements_today: number
    returns: number
    returned_qty: number
    stock_value?: number
  }
  filters: { warehouse_id: number | null; client_id: number | null; from: string; to: string }
  warehouseOptions: { id: number; name: string }[]
  clientOptions: { id: number; name: string }[]
  lowStockEnabled: boolean
  recentMovements: { id: number; number: string; type: string; quantity: number; item: string | null; unit: string | null; warehouse: string | null; client: string | null; user: string | null; date: string | null }[]
  techRequests: { id: number; client: string | null; name: string; unit: string | null; quantity: number; available_qty: number; shortage: number; availability: string }[]
  techRequestsCount: number
  recentReturns: { id: number; date: string | null; client: string | null; name: string; unit: string | null; quantity: number; type: string; warehouse: string | null; user: string | null }[]
  supply: { suppliers: number; open_orders: number }
  stockByWarehouse: { id: number; name: string; type: string; is_active: boolean; items_count: number; quantity: number }[]
  warehouseTypes: Record<string, string>
}>()

const nf = new Intl.NumberFormat('en-US')
const money = (v: number) => `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)} ج.م`

const search = ref('')
const f = reactive({
  warehouse_id: props.filters.warehouse_id,
  client_id: props.filters.client_id,
  from: props.filters.from,
  to: props.filters.to,
})

function refresh() {
  router.get('/inventory', {
    warehouse_id: f.warehouse_id || undefined,
    client_id: f.client_id || undefined,
    from: f.from || undefined,
    to: f.to || undefined,
  }, { preserveState: true, preserveScroll: true })
}

watch(f, useDebounceFn(refresh, 400))

function goSearch() {
  const q = search.value.trim()
  if (!q)
    return
  router.get('/inventory/items', { search: q })
}

const typeMap: Record<string, { title: string; color: string; sign: string; icon: string }> = {
  in: { title: 'استلام', color: 'success', sign: '+', icon: 'tabler-plus' },
  out: { title: 'صرف', color: 'error', sign: '-', icon: 'tabler-minus' },
  transfer: { title: 'تحويل', color: 'secondary', sign: '', icon: 'tabler-arrows-exchange' },
  adjustment: { title: 'تسوية', color: 'warning', sign: '', icon: 'tabler-adjustments' },
  damage: { title: 'تالف', color: 'error', sign: '-', icon: 'tabler-trash' },
}

const availMap: Record<string, { title: string; color: string; icon: string }> = {
  available: { title: 'متوفر', color: 'success', icon: 'tabler-circle-check' },
  partial: { title: 'متوفر جزئياً', color: 'warning', icon: 'tabler-alert-triangle' },
  unavailable: { title: 'غير متوفر', color: 'error', icon: 'tabler-x' },
}

const q = computed(() => search.value.trim().toLowerCase())

const filteredTech = computed(() => {
  if (!q.value)
    return props.techRequests
  return props.techRequests.filter(r =>
    [r.client, r.name].some(v => (v || '').toLowerCase().includes(q.value)),
  )
})

const filteredMovements = computed(() => {
  if (!q.value)
    return props.recentMovements
  return props.recentMovements.filter(m =>
    [m.item, m.warehouse, m.client, m.user, m.number].some(v => (v || '').toLowerCase().includes(q.value)),
  )
})

const filteredReturns = computed(() => {
  if (!q.value)
    return props.recentReturns
  return props.recentReturns.filter(r =>
    [r.name, r.warehouse, r.client, r.user].some(v => (v || '').toLowerCase().includes(q.value)),
  )
})

const cards = computed(() => {
  const list = [
    {
      title: 'إجمالي الأصناف',
      value: nf.format(props.kpis.items),
      chip: `+ ${nf.format(props.kpis.new_items)} صنف جديد`,
      chipColor: 'success',
      chipIcon: 'tabler-package',
      icon: 'tabler-package',
      color: 'primary',
      to: '/inventory/items',
    },
  ]

  if (props.kpis.stock_value !== undefined) {
    list.push({
      title: 'قيمة المخزون',
      value: money(props.kpis.stock_value),
      chip: 'في جميع المخازن',
      chipColor: 'success',
      chipIcon: 'tabler-building-warehouse',
      icon: 'tabler-coin',
      color: 'success',
      to: '',
    })
  }
  else {
    list.push({
      title: 'المخازن',
      value: nf.format(props.kpis.warehouses),
      chip: 'في جميع المخازن',
      chipColor: 'success',
      chipIcon: 'tabler-building-warehouse',
      icon: 'tabler-building-warehouse',
      color: 'success',
      to: '/inventory/warehouses',
    })
  }

  list.push({
    title: 'أصناف منخفضة',
    value: nf.format(props.kpis.low_stock),
    chip: 'تحتاج إلى إعادة توريد',
    chipColor: 'warning',
    chipIcon: 'tabler-alert-triangle',
    icon: 'tabler-alert-triangle',
    color: 'warning',
    to: '/inventory/items',
  })

  list.push({
    title: 'المرتجعات',
    value: nf.format(props.kpis.returns),
    chip: `${nf.format(props.kpis.returned_qty)} وحدة رجعت للمخزن`,
    chipColor: 'info',
    chipIcon: 'tabler-arrow-back-up',
    icon: 'tabler-arrow-back-up',
    color: 'info',
    to: hasPermission('workflow.materials.view') || hasPermission('workflow.materials.manage') ? '/inventory/returns' : '',
  })

  return list
})

function materialInitial(name: string) {
  return (name || '?').trim().charAt(0)
}
</script>

<template>
  <Head title="نظرة عامة على المخزون" />

  <div class="inventory-dash premium-page-container inv-ui" dir="rtl">
    <!-- العنوان -->
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="نظرة عامة على المخزون"
        icon="tabler-layout-dashboard"
      >
        <template #actions>
          <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-refresh" @click="refresh">
            تحديث البيانات
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <!-- البحث والفلاتر -->
    <VCard class="inventory-dash__panel pa-3 mb-4">
      <VRow dense>
        <VCol cols="12" lg="4">
          <VTextField
            v-model="search"
            placeholder="بحث عن صنف، مشروع، أو مورد..."
            prepend-inner-icon="tabler-search"
            hide-details
            density="compact"
            variant="outlined"
            rounded="lg"
            clearable
            aria-label="بحث عن صنف، مشروع، أو مورد"
            @keyup.enter="goSearch"
          />
        </VCol>
        <VCol cols="12" sm="6" lg="2">
          <VTextField v-model="f.from" type="date" prefix="من" aria-label="من تاريخ" density="compact" hide-details variant="outlined" rounded="lg" />
        </VCol>
        <VCol cols="12" sm="6" lg="2">
          <VTextField v-model="f.to" type="date" prefix="إلى" aria-label="إلى تاريخ" density="compact" hide-details variant="outlined" rounded="lg" />
        </VCol>
        <VCol cols="12" sm="6" lg="2">
          <VSelect v-model="f.client_id" :items="clientOptions" item-title="name" item-value="id" placeholder="كل المشاريع" aria-label="المشروع" clearable density="compact" hide-details variant="outlined" rounded="lg" />
        </VCol>
        <VCol cols="12" sm="6" lg="2">
          <VSelect v-model="f.warehouse_id" :items="warehouseOptions" item-title="name" item-value="id" placeholder="كل المخازن" aria-label="المخزن" clearable density="compact" hide-details variant="outlined" rounded="lg" />
        </VCol>
      </VRow>
    </VCard>

    <!-- بطاقات المؤشرات -->
    <VRow class="mb-2">
      <VCol
        v-for="c in cards"
        :key="c.title"
        cols="12"
        sm="6"
        md="3"
      >
        <VCard
          class="inventory-dash__kpi h-100"
          :class="c.to ? 'inventory-dash__kpi--link' : ''"
          @click="c.to && router.visit(c.to)"
        >
          <VCardText class="d-flex align-center justify-space-between gap-2 pa-4">
            <div>
              <div class="text-body-2 text-medium-emphasis">{{ c.title }}</div>
              <div class="text-h5 font-weight-bold my-1">{{ c.value }}</div>
              <div class="text-caption" :class="`text-${c.chipColor}`">{{ c.chip }}</div>
            </div>
            <VAvatar :color="c.color" variant="tonal" size="40" rounded="lg" class="d-none d-lg-flex">
              <VIcon :icon="c.icon" size="20" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- طلبات المكتب الفني -->
    <VCard class="inventory-dash__panel mb-6">
      <VCardItem class="pb-2">
        <VCardTitle class="text-h6 font-weight-bold">
          طلبات المكتب الفني
        </VCardTitle>
        <template #append>
          <VChip
            color="warning"
            variant="tonal"
            size="small"
            prepend-icon="tabler-clipboard-list"
          >
            {{ nf.format(techRequestsCount) }} طلب نشط
          </VChip>
        </template>
      </VCardItem>
      <VTable v-mobile-cards density="comfortable" class="inventory-dash__table">
        <thead>
          <tr>
            <th>المشروع / العميل</th>
            <th>الخامة</th>
            <th>الكمية المطلوبة</th>
            <th>المتاح حالياً</th>
            <th>العجز</th>
            <th>حالة التوفر</th>
            <th style="width: 48px" />
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="r in filteredTech"
            :key="r.id"
          >
            <td class="font-weight-medium">
              {{ r.client || '-' }}
            </td>
            <td>
              <div class="d-flex align-center gap-3">
                <VAvatar
                  size="36"
                  rounded="lg"
                  color="secondary"
                  variant="tonal"
                >
                  <span class="text-caption font-weight-bold">{{ materialInitial(r.name) }}</span>
                </VAvatar>
                <div>
                  <div class="font-weight-medium">
                    {{ r.name }}
                  </div>
                  <div
                    v-if="r.unit"
                    class="text-caption text-medium-emphasis"
                  >
                    {{ r.unit }}
                  </div>
                </div>
              </div>
            </td>
            <td>{{ nf.format(r.quantity) }} {{ r.unit || '' }}</td>
            <td>{{ nf.format(r.available_qty) }}</td>
            <td class="text-error font-weight-bold">
              {{ nf.format(r.shortage) }}
            </td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="availMap[r.availability]?.color || 'secondary'"
                :prepend-icon="availMap[r.availability]?.icon"
              >
                {{ availMap[r.availability]?.title || r.availability }}
              </VChip>
            </td>
            <td>
              <VBtn
                v-if="hasPermission('workflow.materials.view')"
                icon
                variant="text"
                size="small"
                color="medium-emphasis"
                aria-label="تفاصيل الطلب"
                @click="router.visit('/inventory/shortages')"
              >
                <VIcon
                  icon="tabler-eye"
                  size="18"
                />
              </VBtn>
            </td>
          </tr>
          <tr v-if="!filteredTech.length">
            <td
              colspan="7"
              class="text-center text-medium-emphasis py-6"
            >
              لا توجد طلبات نشطة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <!-- أحدث المرتجعات -->
    <VCard class="inventory-dash__panel mb-6">
      <VCardItem class="pb-2">
        <VCardTitle class="text-h6 font-weight-bold">
          أحدث المرتجعات
        </VCardTitle>
        <template #append>
          <Link
            v-if="hasPermission('warehouses.reports.view')"
            href="/inventory/reports?report=returns"
            class="text-primary text-body-2 font-weight-medium text-decoration-none"
          >
            عرض الكل
          </Link>
        </template>
      </VCardItem>
      <VTable v-mobile-cards density="comfortable" class="inventory-dash__table">
        <thead>
          <tr>
            <th>المشروع / العميل</th>
            <th>الخامة</th>
            <th>الكمية</th>
            <th>النوع</th>
            <th>المخزن</th>
            <th>التاريخ</th>
            <th>المستخدم</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in filteredReturns" :key="r.id">
            <td class="font-weight-medium">{{ r.client || '-' }}</td>
            <td>{{ r.name }}</td>
            <td>{{ nf.format(r.quantity) }} {{ r.unit || '' }}</td>
            <td>{{ r.type }}</td>
            <td>{{ r.warehouse || '-' }}</td>
            <td>{{ r.date || '-' }}</td>
            <td>{{ r.user || '-' }}</td>
          </tr>
          <tr v-if="!filteredReturns.length">
            <td colspan="7" class="text-center text-medium-emphasis py-6">
              لا توجد مرتجعات في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <!-- أحدث حركات المخزون -->
    <VCard class="inventory-dash__panel">
      <VCardItem class="pb-2">
        <VCardTitle class="text-h6 font-weight-bold">
          أحدث حركات المخزون
        </VCardTitle>
        <template #append>
          <Link
            v-if="hasPermission('warehouses.movements.view')"
            href="/inventory/warehouses/movements"
            class="text-primary text-body-2 font-weight-medium text-decoration-none"
          >
            عرض الكل
          </Link>
        </template>
      </VCardItem>
      <VTable v-mobile-cards density="comfortable" class="inventory-dash__table">
        <thead>
          <tr>
            <th>نوع الحركة</th>
            <th>الصنف / الخامة</th>
            <th>المخزن</th>
            <th>الكمية</th>
            <th>المشروع المرتبط</th>
            <th>التاريخ</th>
            <th>المستخدم</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="m in filteredMovements"
            :key="m.id"
          >
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="typeMap[m.type]?.color || 'secondary'"
                :prepend-icon="typeMap[m.type]?.icon"
              >
                {{ typeMap[m.type]?.title || m.type }}
              </VChip>
            </td>
            <td class="font-weight-medium">
              {{ m.item || '-' }}
            </td>
            <td>{{ m.warehouse || '-' }}</td>
            <td>
              <span
                class="font-weight-bold"
                :class="`text-${typeMap[m.type]?.color || 'secondary'}`"
                dir="ltr"
              >
                {{ typeMap[m.type]?.sign }}{{ nf.format(typeMap[m.type]?.sign ? Math.abs(m.quantity) : m.quantity) }}
              </span>
              <span
                v-if="m.unit"
                class="text-caption text-medium-emphasis ms-1"
              >{{ m.unit }}</span>
            </td>
            <td>{{ m.client || '-' }}</td>
            <td>{{ m.date || '-' }}</td>
            <td>{{ m.user || '-' }}</td>
          </tr>
          <tr v-if="!filteredMovements.length">
            <td
              colspan="7"
              class="text-center text-medium-emphasis py-6"
            >
              لا توجد حركات في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<style scoped>
.inventory-dash__kpi {
  border-radius: 14px;
  box-shadow: 0 2px 12px rgb(0 0 0 / 6%);
  border: 1px solid rgb(0 0 0 / 4%);
}

.inventory-dash__kpi--link {
  cursor: pointer;
  transition: box-shadow 0.15s, transform 0.15s;
}

.inventory-dash__kpi--link:hover {
  box-shadow: 0 6px 20px rgb(0 0 0 / 10%);
  transform: translateY(-2px);
}

.inventory-dash__panel {
  border-radius: 14px;
  box-shadow: 0 2px 12px rgb(0 0 0 / 6%);
  border: 1px solid rgb(0 0 0 / 4%);
  overflow: hidden;
}

.inventory-dash__table :deep(th) {
  font-weight: 600;
  white-space: nowrap;
}

</style>
