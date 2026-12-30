<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, toItems, today } from '@/components/finance/overviewFormat'
import { paymentMethodItems, paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  rows: any[]
  totals: { amount: number; remaining: number; overdue: number }
  filters: Record<string, any>
  types: Record<string, string>
  statuses: Record<string, string>
  accounts: { id: number; account_code: string; account_name: string; account_type: string }[]
  projects: { id: number; name: string }[]
  costCenters: { id: number; code: string; name: string }[]
  moneyAccounts: { value: number; title: string; kind: string }[]
  methods: string[]
}>()

const { can } = useCan()
const { showConfirmDelete } = useDialog()
const filter = reactive({ type: null, party: '', status: null, from: '', to: '', ...props.filters })
const load = () => router.get('/finance/liabilities', Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), { preserveState: true, preserveScroll: true })
const colors: Record<string, string> = { overdue: 'error', upcoming: 'warning', paid: 'success' }
const accountItems = computed(() => props.accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id })))

// تقرير نفس القائمة مجمّعة؛ يحترم الفلاتر الحالية
const groupBy = ref<string | null>(null)
const groupings = [
  { value: 'type_label', title: 'النوع' },
  { value: 'party', title: 'الجهة' },
  { value: 'month', title: 'شهر الاستحقاق' },
  { value: 'place', title: 'المشروع / المركز' },
]
const groups = computed(() => {
  const map = new Map<string, { name: string; count: number; amount: number; paid: number; remaining: number; overdue: number }>()
  if (!groupBy.value)
    return []
  for (const r of props.rows) {
    const name = groupBy.value === 'month' ? r.due_date.slice(0, 7) : groupBy.value === 'place' ? (r.project || r.cost_center || 'بدون') : r[groupBy.value]
    const g = map.get(name) ?? { name, count: 0, amount: 0, paid: 0, remaining: 0, overdue: 0 }
    g.count++
    g.amount += r.amount
    g.paid += r.paid
    g.remaining += r.remaining
    g.overdue += r.status === 'overdue' ? r.remaining : 0
    map.set(name, g)
  }
  const list = [...map.values()]

  return groupBy.value === 'month' ? list.sort((a, b) => a.name.localeCompare(b.name)) : list.sort((a, b) => b.remaining - a.remaining)
})

const open = ref(false)
const editing = ref<any>(null)
const form = useForm({
  type: 'rent',
  party: '',
  description: '',
  amount: '' as string | number,
  account_id: null as number | null,
  offset_account_id: null as number | null,
  already_booked: false,
  issue_date: today(),
  due_date: today(),
  project_id: null as number | null,
  cost_center_id: null as number | null,
  notes: '' as string | null,
  installments: 1,
})

function show(row: any = null) {
  editing.value = row
  form.reset()
  form.clearErrors()
  if (row) {
    for (const key of Object.keys(form.data())) {
      if (key in row)
        (form as any)[key] = row[key]
    }
    form.already_booked = !row.offset_account_id
  }
  open.value = true
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } }
  if (editing.value)
    form.put(`/finance/liabilities/${editing.value.id}`, options)
  else
    form.post('/finance/liabilities', options)
}

const payingId = ref<number | null>(null)
const paying = computed(() => props.rows.find(r => r.id === payingId.value))
const pay = useForm({ amount: 0, payment_date: today(), payment_method: 'cash', bank_account_id: null as number | null })
const methodItems = paymentMethodItems().filter(m => props.methods.includes(m.value))
const sources = computed(() => props.moneyAccounts.filter(a => a.kind === (pay.payment_method === 'cash' ? 'cash' : 'bank')))

function showPay(row: any) {
  pay.reset()
  pay.clearErrors()
  pay.amount = row.remaining
  payingId.value = row.id
}

async function destroy(url: string, message: string) {
  if (await showConfirmDelete(message))
    router.delete(url, { preserveScroll: true })
}
</script>

<template>
  <Head title="الالتزامات" />

  <div dir="rtl">
    <AppPageHeader title="الالتزامات المالية" icon="tabler-calendar-due">
      <template #actions>
        <ExportButtons path="/finance/liabilities/export" :filters="filters" />
        <VBtn v-if="can('finance.liabilities.create')" color="primary" prepend-icon="tabler-plus" @click="show()">
          التزام جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards :items="[{ label: 'إجمالي الالتزامات', value: totals.amount }, { label: 'المتبقي', value: totals.remaining, color: 'warning' }, { label: 'متأخر عن موعده', value: totals.overdue, color: 'error' }]" />

    <DsTableCard title="قائمة الالتزامات">
      <template #filters>
        <AppSelect v-model="filter.type" :items="toItems(types)" placeholder="النوع" aria-label="النوع" clearable hide-details style="min-inline-size: 150px;" @update:model-value="load" />
        <AppSelect v-model="filter.status" :items="toItems(statuses)" placeholder="الحالة" aria-label="الحالة" clearable hide-details style="min-inline-size: 150px;" @update:model-value="load" />
        <AppTextField v-model="filter.party" placeholder="الجهة" aria-label="الجهة" clearable hide-details style="min-inline-size: 170px;" @keyup.enter="load" />
        <AppDateTimePicker v-model="filter.from" placeholder="استحقاق من" aria-label="استحقاق من" clearable hide-details />
        <AppDateTimePicker v-model="filter.to" placeholder="إلى" aria-label="استحقاق إلى" clearable hide-details />
        <VBtn @click="load">
          عرض
        </VBtn>
        <AppSelect v-model="groupBy" :items="groupings" placeholder="تجميع حسب" aria-label="تجميع حسب" clearable hide-details style="min-inline-size: 170px;" />
      </template>
      <VTable v-if="groupBy">
        <thead>
          <tr><th>{{ groupings.find(g => g.value === groupBy)?.title }}</th><th>العدد</th><th>المبلغ</th><th>المسدد</th><th>المتبقي</th><th>المتأخر</th></tr>
        </thead>
        <tbody>
          <tr v-for="g in groups" :key="g.name">
            <td>{{ g.name }}</td>
            <td>{{ g.count }}</td>
            <td>{{ money(g.amount) }}</td>
            <td>{{ money(g.paid) }}</td>
            <td class="font-weight-bold">{{ money(g.remaining) }}</td>
            <td :class="g.overdue ? 'text-error' : ''">{{ money(g.overdue) }}</td>
          </tr>
        </tbody>
      </VTable>
      <VTable v-else hover>
        <thead>
          <tr><th>النوع</th><th>الجهة</th><th>البيان</th><th>المشروع / المركز</th><th>الاستحقاق</th><th>المبلغ</th><th>المسدد</th><th>طريقة الدفع</th><th>المتبقي</th><th>الحالة</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id">
            <td>{{ r.type_label }}</td>
            <td>{{ r.party }}</td>
            <td>{{ r.description }}</td>
            <td>{{ r.project || r.cost_center || '—' }}</td>
            <td>{{ r.due_date }}</td>
            <td>{{ money(r.amount) }}</td>
            <td>{{ money(r.paid) }}</td>
            <td>{{ [...new Set(r.payments.map((p: any) => paymentMethodLabel(p.payment_method)))].join('، ') || '—' }}</td>
            <td>{{ money(r.remaining) }}</td>
            <td>
              <VChip size="small" :color="colors[r.status]">
                {{ r.status_label }}
              </VChip>
            </td>
            <td class="text-no-wrap">
              <VBtn v-if="can('finance.liabilities.pay')" size="small" variant="tonal" @click="showPay(r)">
                {{ r.remaining > 0 ? 'سداد' : 'السداد' }}
              </VBtn>
              <VBtn v-if="can('finance.liabilities.edit')" icon="tabler-edit" size="small" variant="text" aria-label="تعديل" @click="show(r)" />
              <VBtn v-if="can('finance.liabilities.delete')" icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف" @click="destroy(`/finance/liabilities/${r.id}`, 'حذف الالتزام؟')" />
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td colspan="11" class="text-center text-medium-emphasis">
              لا توجد التزامات
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="open" :title="editing ? 'تعديل الالتزام' : 'التزام جديد'" :loading="form.processing" @close="open = false" @submit="submit">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.type" :items="toItems(types)" label="النوع *" :error-messages="form.errors.type" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.party" label="الجهة المستحقة *" :error-messages="form.errors.party" />
        </VCol>
        <VCol cols="12">
          <AppTextField v-model="form.description" label="البيان *" :error-messages="form.errors.description" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.amount" type="number" step="0.01" min="0.01" :label="editing ? 'المبلغ *' : 'المبلغ (قيمة القسط الواحد) *'" :error-messages="form.errors.amount" />
        </VCol>
        <VCol v-if="!editing" cols="12" md="6">
          <AppTextField v-model="form.installments" type="number" min="1" max="120" label="عدد الأقساط الشهرية" :error-messages="form.errors.installments" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.issue_date" label="تاريخ الالتزام *" :error-messages="form.errors.issue_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.due_date" :label="editing ? 'تاريخ الاستحقاق *' : 'استحقاق أول قسط *'" :error-messages="form.errors.due_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.account_id" :items="accountItems" label="حساب الالتزام *" hint="يصبح مديناً عند السداد" persistent-hint :error-messages="form.errors.account_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.offset_account_id" :items="accountItems" label="الحساب المقابل" clearable hint="باختياره يُرحَّل قيد إثبات الآن" persistent-hint :error-messages="form.errors.offset_account_id" />
          <VCheckbox v-model="form.already_booked" label="الالتزام مسجل بالدفاتر من قبل (بدون قيد إثبات)" hide-details />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.project_id" :items="projects" item-title="name" item-value="id" label="المشروع" clearable :error-messages="form.errors.project_id" @update:model-value="form.cost_center_id = null" />
        </VCol>
        <VCol v-if="!form.project_id" cols="12" md="6">
          <AppAutocomplete v-model="form.cost_center_id" :items="costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))" label="أو مركز تكلفة عام" clearable :error-messages="form.errors.cost_center_id" />
        </VCol>
        <VCol cols="12">
          <AppTextarea v-model="form.notes" label="ملاحظات" rows="2" :error-messages="form.errors.notes" />
        </VCol>
      </VRow>
    </FormDialogShell>

    <FormDialogShell v-if="paying" :title="`سداد: ${paying.description}`" submit-label="تسجيل السداد" :loading="pay.processing" :disabled="paying.remaining <= 0" @close="payingId = null" @submit="pay.post(`/finance/liabilities/${paying.id}/pay`, { preserveScroll: true, onSuccess: () => { payingId = null; pay.reset() } })">
      <FormFeedbackSummary :inertia-form="pay" />
      <VTable v-if="paying.payments.length" density="compact" class="mb-4">
        <tbody>
          <tr v-for="p in paying.payments" :key="p.id">
            <td>{{ p.date }}</td>
            <td>{{ money(p.amount) }}</td>
            <td>{{ paymentMethodLabel(p.payment_method) }} {{ p.account }}</td>
            <td><VBtn v-if="can('finance.liabilities.delete')" icon="tabler-trash" size="x-small" variant="text" color="error" aria-label="حذف السداد" @click="destroy(`/finance/liabilities/payments/${p.id}`, 'حذف السداد يعكس قيده. متابعة؟')" /></td>
          </tr>
        </tbody>
      </VTable>
      <VRow v-if="paying.remaining > 0">
        <VCol cols="12" md="6">
          <AppTextField v-model="pay.amount" type="number" step="0.01" min="0.01" label="المبلغ *" :hint="`المتبقي: ${money(paying.remaining)}`" persistent-hint :error-messages="pay.errors.amount" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="pay.payment_date" label="تاريخ السداد *" :error-messages="pay.errors.payment_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="pay.payment_method" :items="methodItems" label="طريقة الدفع *" @update:model-value="pay.bank_account_id = null" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="pay.bank_account_id" :items="sources" :label="pay.payment_method === 'cash' ? 'الخزينة' : 'الحساب البنكي *'" :placeholder="pay.payment_method === 'cash' ? 'النقدية الرئيسية' : ''" clearable :error-messages="pay.errors.bank_account_id" />
        </VCol>
      </VRow>
    </FormDialogShell>
  </div>
</template>
