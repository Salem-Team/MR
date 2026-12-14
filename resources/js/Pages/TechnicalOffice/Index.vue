<script setup lang="ts">
import MaterialPicker, { type StockOption, type WarehouseOption, findStock } from '@/components/MaterialPicker.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import AppPageHeader from '@/components/AppPageHeader.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { useBusy } from '@/composables/useBusy'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  requests: Array<{ id: number; name: string; phone: string | null; unit_type: string | null; unit_area: string | null; assigned_at: string | null; materials_count: number; shortage_count: number }>
  q: string
  eligible: Array<{ id: number; name: string }>
  stockItems: StockOption[]
  warehouses: WarehouseOption[]
}>()

const { hasAnyPermission } = usePermission()
const can = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])

const search = ref(props.q)
const apply = () => router.get('/technical-office', { q: search.value || undefined }, { preserveState: true, replace: true })
watch(search, useDebounceFn(apply, 400))

const STATUS = {
  new: { title: 'لم تبدأ', color: 'secondary', icon: 'tabler-circle-dashed' },
  short: { title: 'بها نواقص', color: 'error', icon: 'tabler-alert-triangle' },
  ready: { title: 'الخامات متوفرة', color: 'success', icon: 'tabler-circle-check' },
}
const statusOf = (r: { materials_count: number; shortage_count: number }) => !r.materials_count ? 'new' : r.shortage_count ? 'short' : 'ready'
const filter = ref<'all' | keyof typeof STATUS>('all')
const tabs = computed(() => [
  { value: 'all', title: 'الكل', count: props.requests.length },
  ...Object.entries(STATUS).map(([value, s]) => ({ value, title: s.title, count: props.requests.filter(r => statusOf(r) === value).length })),
])
const rows = computed(() => props.requests.filter(r => filter.value === 'all' || statusOf(r) === filter.value))

const AVAIL = [{ value: 'available', title: 'متوفر' }, { value: 'partial', title: 'متوفر جزئياً' }, { value: 'unavailable', title: 'غير متوفر' }]
const dialog = ref(false)
const errors = ref<Record<string, string>>({})
const blank = () => ({ client_id: null as number | null, name: '', warehouse_id: null as number | null, quantity: 1, unit: '', availability: 'unavailable', available_qty: 0 })
const form = ref<Record<string, any>>(blank())
const pickStock = (o: StockOption | null) => Object.assign(form.value, { name: o?.name ?? '', unit: o?.unit ?? '' })
const fromStock = computed(() => form.value.unit ? findStock(props.stockItems, form.value.name, form.value.unit, form.value.warehouse_id) : null)
const openDialog = () => { form.value = blank(); errors.value = {}; dialog.value = true }
const { busy, once } = useBusy()
const save = () => once(done => router.post('/technical-office', form.value, { ...done, onError: (e) => { errors.value = e } }))
</script>

<template>
  <Head title="طلبات الدراسة" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" icon="tabler-clipboard-list" title="المكتب الفني" subtitle="حصر الخامات ومطابقة التوفر وإعداد الدراسة الفنية للتنفيذ">
        <template v-if="can('add')" #actions>
          <VBtn variant="flat" color="white" prepend-icon="tabler-plus" @click="openDialog">إضافة طلب دراسة</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VCard>
      <div class="d-flex flex-wrap align-center gap-3 pa-3">
        <div class="d-flex align-center gap-2 me-auto">
          <VIcon icon="tabler-table" color="primary" />
          <h2 class="text-h6 font-weight-bold mb-0">طلبات الدراسة</h2>
        </div>
        <VTextField v-model="search" placeholder="بحث بالعميل أو الموبايل أو الخامة" aria-label="بحث بالعميل أو الموبايل أو الخامة" prepend-inner-icon="tabler-search" density="compact" hide-details clearable style="flex: 1 1 260px; max-inline-size: 360px" />
        <VBtn v-if="can('export')" variant="outlined" color="secondary" prepend-icon="tabler-file-export" href="/technical-office/export">تصدير Excel</VBtn>
        <TechnicalOfficeImportButton v-if="can('import')" url="/technical-office/import" template-url="/technical-office/template" />
      </div>
      <VDivider />
      <div class="d-flex flex-wrap align-center gap-2 pa-3" role="group" aria-label="تصفية حسب الحالة">
        <VChip
          v-for="t in tabs"
          :key="t.value"
          color="primary"
          :variant="filter === t.value ? 'flat' : 'outlined'"
          :prepend-icon="filter === t.value ? 'tabler-check' : undefined"
          :aria-pressed="filter === t.value"
          @click="filter = t.value as typeof filter"
        >
          {{ t.title }} ({{ t.count }})
        </VChip>
      </div>
      <VDivider />
      <VTable v-mobile-cards v-if="rows.length">
        <thead>
          <tr>
            <th>العميل</th><th>الموبايل</th><th>الوحدة</th><th>تاريخ الاستلام</th><th>الحالة</th><th>الخامات</th><th>الإجراء</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id">
            <td class="font-weight-medium">{{ r.name }}</td>
            <td><span dir="ltr">{{ r.phone || '—' }}</span></td>
            <td>{{ [r.unit_type, r.unit_area].filter(Boolean).join(' · ') || '—' }}</td>
            <td class="text-no-wrap">{{ r.assigned_at || '—' }}</td>
            <td class="text-no-wrap">
              <VChip :color="STATUS[statusOf(r)].color" :prepend-icon="STATUS[statusOf(r)].icon" size="small">{{ STATUS[statusOf(r)].title }}</VChip>
            </td>
            <td class="text-no-wrap">
              <template v-if="r.shortage_count">{{ r.shortage_count }} ناقص من {{ r.materials_count }}</template>
              <template v-else>{{ r.materials_count || '—' }}</template>
            </td>
            <td class="text-no-wrap">
              <VBtn size="small" :variant="r.materials_count ? 'outlined' : 'flat'" color="primary" @click="router.visit(`/technical-office/${r.id}`)">
                {{ r.materials_count ? 'فتح الدراسة' : 'بدء الدراسة' }}
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
      <DsEmptyState v-else-if="search || filter !== 'all'" icon="tabler-search-off" title="لا توجد نتائج مطابقة">
        <VBtn variant="outlined" @click="search = ''; filter = 'all'">مسح البحث والفلتر</VBtn>
      </DsEmptyState>
      <DsEmptyState v-else title="لا توجد طلبات دراسة حالياً" description="تظهر هنا طلبات العملاء الذين وصلوا إلى مرحلة الخامات">
        <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog">إضافة طلب دراسة</VBtn>
      </DsEmptyState>
    </VCard>

    <VDialog v-model="dialog" max-width="520">
      <VCard title="إضافة طلب دراسة">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect v-model="form.client_id" label="العميل" :items="eligible" item-title="name" item-value="id" no-data-text="لا يوجد" :error-messages="errors.client_id || errors.materials" />
          <MaterialPicker v-model:warehouse-id="form.warehouse_id" :options="stockItems" :warehouses="warehouses" :warehouse-error="errors.warehouse_id" :name="form.name" :unit="form.unit" :error="errors.name" @select="pickStock" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.unit" label="الوحدة" :error-messages="errors.unit" />
            <VTextField v-model="form.quantity" type="number" label="الكمية المطلوبة" :error-messages="errors.quantity" />
          </div>
          <VSelect v-if="!fromStock" v-model="form.availability" label="حالة التوفر" :items="AVAIL" :error-messages="errors.availability" />
          <VTextField v-if="!fromStock && form.availability === 'partial'" v-model="form.available_qty" type="number" label="الكمية المتاحة" :error-messages="errors.available_qty" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="dialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :loading="busy" @click="save">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
