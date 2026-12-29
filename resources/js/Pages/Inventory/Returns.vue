<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { useBusy } from '@/composables/useBusy'
import { usePermission } from '@/composables/usePermission'
import DsTableCard from '@/components/DsTableCard.vue'

type Type = 'returned' | 'external'
interface Row { id: number; date: string; client: string | null; key: string; client_id: number; name: string; unit: string; type: Type; quantity: number; request_qty: number; warehouse_id: number | null; warehouse: string | null; user: string | null; note: string | null; project_id: number | null }
interface Product { key: string; client_id: number; client: string | null; name: string; unit: string; dispensed: number; requested: number; delivered_qty: number; warehouse_id: number | null }

const props = defineProps<{ returns: Row[]; products: Product[]; warehouses: Array<{ id: number; name: string }>; projects: Array<{ id: number; name: string; client_id: number }> }>()

const { hasAnyPermission } = usePermission()
const canAdd = hasAnyPermission(['workflow.materials.manage', 'workflow.materials.add'])

const TYPES: Record<Type, { label: string; color: string }> = {
  returned: { label: 'مرتجع من مخزوننا', color: 'success' },
  external: { label: 'شراء من بره', color: 'info' },
}
const typeItems = Object.entries(TYPES).map(([value, t]) => ({ value, title: t.label }))

const { busy, once } = useBusy()
const open = ref(false)
const editing = ref<Row | null>(null)
const errors = ref<Record<string, string>>({})
const blank = () => ({ client_id: null as number | null, key: null as string | null, type: 'returned' as Type, quantity: 1, warehouse_id: null as number | null, note: '', project_id: null as number | null })
const form = ref(blank())

const clients = computed(() => [...new Map(props.products.map(p => [p.client_id, { id: p.client_id, name: p.client }])).values()])
const clientProducts = computed(() => props.products.filter(p => p.client_id === form.value.client_id).map(p => ({ ...p, title: itemLabel(p.name, p.unit) })))
const clientProjects = computed(() => props.projects.filter(p => p.client_id === form.value.client_id))
const itemLabel = (name: string, unit: string) => unit ? `${name} (${unit})` : name
const projectName = (id: number | null) => props.projects.find(p => p.id === id)?.name
const product = computed(() => props.products.find(p => p.key === form.value.key))

// عرض فقط (الخادم هو الفيصل): عند التعديل نحسب بعد إلغاء أثر العملية القديمة
const max = computed(() => {
  const p = product.value
  if (!p)
    return null
  const old = editing.value
  if (form.value.type === 'returned')
    return p.dispensed + (old?.type === 'returned' ? old.quantity : 0)

  const requested = p.requested + (old?.request_qty ?? 0)
  const delivered = p.delivered_qty + (old?.type === 'returned' ? old.request_qty : 0)

  return Math.max(0, Math.floor(requested - delivered))
})

const openAdd = () => { editing.value = null; form.value = blank(); errors.value = {}; open.value = true }
const openEdit = (r: Row) => {
  editing.value = r
  form.value = { client_id: r.client_id, key: r.key, type: r.type, quantity: r.quantity, warehouse_id: r.warehouse_id, note: r.note ?? '', project_id: r.project_id }
  errors.value = {}
  open.value = true
}
const pickClient = () => Object.assign(form.value, { key: null, warehouse_id: null, project_id: null })
const pickProduct = () => { form.value.warehouse_id = product.value?.warehouse_id ?? form.value.warehouse_id }

const save = () => once(done => {
  const options = { ...done, preserveScroll: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { open.value = false } }
  const data = { ...form.value, name: product.value?.name, unit: product.value?.unit }

  editing.value
    ? router.put(`/inventory/returns/${editing.value.id}`, data, options)
    : router.post('/inventory/returns', data, options)
})
</script>

<template>
  <Head title="المرتجع" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" title="المرتجع" icon="tabler-arrow-back-up">
        <template #actions>
          <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" href="/inventory/returns/export">
            تصدير Excel
          </VBtn>
          <TechnicalOfficeImportButton
            v-if="canAdd" color="white" class="header-btn"
            url="/inventory/returns/import" template-url="/inventory/returns/template"
          />
          <VBtn v-if="canAdd" variant="flat" color="white" prepend-icon="tabler-plus" @click="openAdd">إضافة مرتجع</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <DsTableCard title="سجل المرتجع">
      <VTable v-mobile-cards>
        <thead>
          <tr><th>التاريخ</th><th>العميل</th><th>المشروع</th><th>الخامة</th><th>النوع</th><th>الكمية</th><th>المخزن</th><th>بواسطة</th><th>ملاحظة</th><th v-if="canAdd">الإجراء</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in returns" :key="r.id">
            <td>{{ r.date }}</td><td>{{ r.client }}</td><td>{{ projectName(r.project_id) || '—' }}</td><td>{{ itemLabel(r.name, r.unit) || '—' }}</td>
            <td><VChip :color="TYPES[r.type].color" size="small">{{ TYPES[r.type].label }}</VChip></td>
            <td>{{ r.quantity }}</td><td>{{ r.warehouse || '—' }}</td><td>{{ r.user || '—' }}</td><td>{{ r.note || '—' }}</td>
            <td v-if="canAdd">
              <span title="تعديل"><VBtn color="info" icon="tabler-edit" size="small" variant="tonal" :aria-label="`تعديل مرتجع ${r.name}`" @click="openEdit(r)" /></span>
            </td>
          </tr>
          <tr v-if="!returns.length"><td :colspan="canAdd ? 10 : 9" class="text-center text-medium-emphasis pa-6">لا يوجد مرتجع</td></tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="open" :title="editing ? 'تعديل مرتجع' : 'إضافة مرتجع'" :loading="busy" :max-width="560" @close="open = false" @submit="save">
      <VRow>
        <VCol v-if="editing" cols="12">
          <AppTextField label="الخامة" :model-value="`${editing.client ?? ''} - ${itemLabel(editing.name, editing.unit)}`" readonly />
        </VCol>
        <template v-else>
          <VCol cols="12" sm="6">
            <AppSelect v-model="form.client_id" label="العميل *" :items="clients" item-title="name" item-value="id" no-data-text="لا يوجد عملاء لهم خامات" :error-messages="errors.client_id" @update:model-value="pickClient" />
          </VCol>
          <VCol cols="12" sm="6">
            <AppSelect v-model="form.key" label="الخامة *" :items="clientProducts" item-title="title" item-value="key" no-data-text="اختر العميل أولاً" :error-messages="errors.name" @update:model-value="pickProduct" />
          </VCol>
        </template>
        <VCol cols="12">
          <AppSelect v-model="form.project_id" label="المشروع (اختياري)" :items="clientProjects" item-title="name" item-value="id" clearable no-data-text="لا توجد مشاريع لهذا العميل" :error-messages="errors.project_id" />
        </VCol>
        <VCol cols="12" sm="6">
          <AppSelect v-model="form.type" label="النوع *" :items="typeItems" :error-messages="errors.type" />
        </VCol>
        <VCol cols="12" sm="6">
          <AppTextField v-model="form.quantity" type="number" inputmode="numeric" min="1" step="1" label="الكمية *" :hint="max === null ? '' : `أقصى كمية: ${max}`" persistent-hint :error-messages="errors.quantity" />
        </VCol>
        <VCol v-if="form.type === 'returned'" cols="12">
          <AppSelect v-model="form.warehouse_id" label="المخزن *" :items="warehouses" item-title="name" item-value="id" :error-messages="errors.warehouse_id" />
        </VCol>
        <VCol cols="12">
          <AppTextarea v-model="form.note" label="ملاحظة (اختياري)" rows="2" maxlength="1000" :error-messages="errors.note" />
        </VCol>
      </VRow>
    </FormDialogShell>
  </div>
</template>
