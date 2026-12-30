<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { money, today } from '@/components/finance/overviewFormat'

const props = defineProps<{
  invoices: { data: any[]; current_page: number; last_page: number }
  filters: { supplier_id: number | null }
  suppliers: { id: number; name: string }[]
  projects: { id: number; name: string }[]
  costCenters: { id: number; code: string; name: string }[]
  accounts: { id: number; account_code: string; account_name: string }[]
  orders: { id: number; number: string; supplier_id: number; billed: boolean }[]
}>()

const { can } = useCan()
const { showConfirmDelete } = useDialog()
const load = (extra: Record<string, unknown>) => router.get('/finance/supplier-invoices', { supplier_id: props.filters.supplier_id || undefined, ...extra } as any, { preserveState: true, preserveScroll: true })

const open = ref(false)
const editing = ref<any>(null)
const form = useForm({
  supplier_id: null as number | null,
  invoice_number: '',
  invoice_date: today(),
  due_date: today(),
  supply_order_id: null as number | null,
  project_id: null as number | null,
  cost_center_id: null as number | null,
  account_id: null as number | null,
  subtotal: '' as string | number,
  tax_amount: 0 as string | number,
  notes: '' as string | null,
})
const orderItems = computed(() => props.orders.filter(o => o.supplier_id === form.supplier_id && (!o.billed || o.id === editing.value?.supply_order_id)).map(o => ({ title: o.number, value: o.id })))

function show(invoice: any = null) {
  editing.value = invoice
  form.reset()
  form.clearErrors()
  if (invoice) {
    for (const key of Object.keys(form.data()) as (keyof ReturnType<typeof form.data>)[])
      (form as any)[key] = invoice[key]
  }
  else {
    form.supplier_id = props.filters.supplier_id
  }
  open.value = true
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } }
  if (editing.value)
    form.put(`/finance/supplier-invoices/${editing.value.id}`, options)
  else
    form.post('/finance/supplier-invoices', options)
}

async function destroy(id: number) {
  if (await showConfirmDelete('حذف الفاتورة يعكس قيدها المحاسبي. هل أنت متأكد؟'))
    router.delete(`/finance/supplier-invoices/${id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="فواتير الموردين" />

  <div dir="rtl">
    <AppPageHeader title="فواتير الموردين" icon="tabler-receipt">
      <template #actions>
        <VBtn v-if="can('finance.supplier_invoices.create')" color="primary" prepend-icon="tabler-plus" @click="show()">
          فاتورة جديدة
        </VBtn>
      </template>
    </AppPageHeader>

    <DsTableCard title="قائمة الفواتير">
      <template #filters>
        <AppAutocomplete :model-value="filters.supplier_id" :items="suppliers" item-title="name" item-value="id" placeholder="المورد" aria-label="المورد" clearable hide-details style="min-inline-size: 240px;" @update:model-value="load({ supplier_id: $event || undefined })" />
      </template>
      <VTable hover>
        <thead>
          <tr><th>رقم الفاتورة</th><th>المورد</th><th>التاريخ</th><th>الاستحقاق</th><th>أمر التوريد</th><th>المشروع</th><th>الحساب</th><th>القيمة</th><th>الضريبة</th><th>الإجمالي</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="i in invoices.data" :key="i.id">
            <td>{{ i.invoice_number }}</td>
            <td>{{ i.supplier?.name }}</td>
            <td>{{ i.invoice_date }}</td>
            <td>{{ i.due_date }}</td>
            <td>{{ i.supply_order?.number || '—' }}</td>
            <td>{{ i.project?.name || '—' }}</td>
            <td>{{ i.account?.account_name }}</td>
            <td>{{ money(i.subtotal) }}</td>
            <td>{{ money(i.tax_amount) }}</td>
            <td>{{ money(i.subtotal + i.tax_amount) }}</td>
            <td class="text-no-wrap">
              <VBtn v-if="can('finance.supplier_invoices.create')" icon="tabler-edit" size="small" variant="text" aria-label="تعديل" @click="show(i)" />
              <VBtn v-if="can('finance.supplier_invoices.delete')" icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف" @click="destroy(i.id)" />
            </td>
          </tr>
          <tr v-if="!invoices.data.length">
            <td colspan="11" class="text-center text-medium-emphasis">
              لا توجد فواتير
            </td>
          </tr>
        </tbody>
      </VTable>
      <CrmPagination v-if="invoices.last_page > 1" class="pa-3" :model-value="invoices.current_page" :length="invoices.last_page" @update:model-value="load({ page: $event })" />
    </DsTableCard>

    <FormDialogShell v-if="open" :title="editing ? 'تعديل فاتورة مورد' : 'فاتورة مورد جديدة'" :loading="form.processing" @close="open = false" @submit="submit">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.supplier_id" :items="suppliers" item-title="name" item-value="id" label="المورد *" :error-messages="form.errors.supplier_id" @update:model-value="form.supply_order_id = null" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.invoice_number" label="رقم فاتورة المورد *" :error-messages="form.errors.invoice_number" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.invoice_date" label="تاريخ الفاتورة *" :error-messages="form.errors.invoice_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.due_date" label="تاريخ الاستحقاق *" :error-messages="form.errors.due_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.supply_order_id" :items="orderItems" label="أمر توريد مستلَم" clearable no-data-text="لا أوامر مستلمة بلا فاتورة" hint="قيمة البضاعة مسجلة من الاستلام؛ يُضاف الفرق والضريبة فقط" persistent-hint :error-messages="form.errors.supply_order_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.account_id" :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))" label="الحساب (مصروف أو أصل) *" :error-messages="form.errors.account_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.subtotal" type="number" step="0.01" min="0.01" label="القيمة قبل الضريبة *" :error-messages="form.errors.subtotal" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.tax_amount" type="number" step="0.01" min="0" label="الضريبة" :error-messages="form.errors.tax_amount" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.project_id" :items="projects" item-title="name" item-value="id" label="المشروع" clearable :error-messages="form.errors.project_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.cost_center_id" :items="costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))" label="مركز التكلفة (بلا مشروع)" :disabled="!!form.project_id" clearable :error-messages="form.errors.cost_center_id" />
        </VCol>
        <VCol cols="12">
          <AppTextarea v-model="form.notes" label="ملاحظات" rows="2" :error-messages="form.errors.notes" />
        </VCol>
      </VRow>
    </FormDialogShell>
  </div>
</template>
