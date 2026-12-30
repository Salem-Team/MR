<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import BranchPicker from '@/components/finance/BranchPicker.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import { money, today } from '@/components/finance/overviewFormat'

const props = defineProps<{
  accounts: any[]
  movements: any[]
  transfers: any[]
  moneyAccounts: { value: number; title: string }[]
  projects: { id: number; name: string }[]
  costCenters: { id: number; code: string; name: string }[]
  filters: { from: string; to: string; account: number | null }
}>()

const { can } = useCan()
const { showConfirmDelete } = useDialog()
const filter = reactive({ ...props.filters })
const load = () => router.get('/finance/treasury', { ...filter, account: filter.account || undefined }, { preserveState: true, preserveScroll: true })

// value 0 = النقدية الرئيسية (تُرسل فارغة)
const places = computed(() => [{ value: 0, title: 'النقدية الرئيسية' }, ...props.moneyAccounts])
const open = ref(false)
const form = useForm({ from_bank_account_id: 0, to_bank_account_id: null as number | null, amount: '', transfer_date: today(), reference: '', notes: '', project_id: null as number | null, cost_center_id: null as number | null })

function submit() {
  if (form.to_bank_account_id === null) {
    form.setError('to_bank_account_id', 'اختر الجهة المستلمة')

    return
  }
  form.transform(d => ({ ...d, from_bank_account_id: d.from_bank_account_id || null, to_bank_account_id: d.to_bank_account_id || null }))
    .post('/finance/treasury/transfers', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } })
}

async function destroy(id: number) {
  if (await showConfirmDelete('حذف الحركة يعكس قيدها المحاسبي. هل أنت متأكد؟'))
    router.delete(`/finance/treasury/transfers/${id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="حركة الخزائن والبنوك" />

  <div dir="rtl">
    <AppPageHeader title="حركة الخزائن والبنوك" icon="tabler-building-bank">
      <template #actions>
        <VBtn v-if="can('finance.bank_accounts.create')" variant="tonal" prepend-icon="tabler-plus" @click="router.visit('/finance/bank-accounts/create?kind=cash')">
          خزينة جديدة
        </VBtn>
        <VBtn v-if="can('finance.treasury.create')" color="primary" prepend-icon="tabler-arrows-exchange" @click="open = true">
          إيداع / سحب / تحويل
        </VBtn>
      </template>
    </AppPageHeader>

    <VAlert v-if="$page.props.errors?.to" type="error" variant="tonal" class="mb-4">
      {{ $page.props.errors.to }}
    </VAlert>

    <DsTableCard title="الأرصدة" class="mb-4">
      <template #tools>
        <ExportButtons path="/finance/treasury/export" :filters="filters" />
      </template>
      <template #filters>
        <AppDateTimePicker v-model="filter.from" aria-label="من تاريخ" hide-details />
        <AppDateTimePicker v-model="filter.to" aria-label="إلى تاريخ" hide-details />
        <BranchPicker />
        <AppSelect v-model="filter.account" :items="accounts" item-title="name" item-value="account_id" placeholder="كل الحسابات" aria-label="الحساب" clearable hide-details style="min-inline-size: 220px;" />
        <VBtn @click="load">
          عرض
        </VBtn>
      </template>
      <VTable>
        <thead>
          <tr><th>الحساب</th><th>النوع</th><th>الفرع</th><th>العملة</th><th>رصيد أول المدة</th><th>وارد</th><th>منصرف</th><th>رصيد آخر المدة</th></tr>
        </thead>
        <tbody>
          <tr v-for="a in accounts" :key="a.account_id">
            <td>{{ a.name }}</td>
            <td>{{ a.kind_label }}</td>
            <td>{{ a.branch || '—' }}</td>
            <td>{{ a.currency }}</td>
            <td><span dir="ltr">{{ money(a.opening) }}</span></td>
            <td class="text-success">
              {{ money(a.in) }}
            </td>
            <td class="text-error">
              {{ money(a.out) }}
            </td>
            <td class="font-weight-bold">
              <span dir="ltr">{{ money(a.closing) }}</span>
            </td>
          </tr>
          <tr v-if="!accounts.length">
            <td colspan="8" class="text-center text-medium-emphasis">
              لا توجد خزائن أو بنوك مربوطة بدليل الحسابات
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard title="حركة النقدية" class="mb-4">
      <template #tools>
        <ExportButtons path="/finance/treasury/export" :filters="{ ...filters, report: 'movements' }" />
      </template>
      <VTable>
        <thead>
          <tr><th>التاريخ</th><th>الحساب</th><th>القيد</th><th>البيان</th><th>وارد</th><th>منصرف</th></tr>
        </thead>
        <tbody>
          <tr v-for="m in movements" :key="m.id">
            <td>{{ m.date }}</td>
            <td>{{ m.account }}</td>
            <td>
              <Link v-if="can('finance.journal_entries.view')" :href="`/finance/journal-entries/${m.entry_id}`">
                {{ m.entry_number }}
              </Link>
              <span v-else>{{ m.entry_number }}</span>
            </td>
            <td>{{ m.description }}</td>
            <td>{{ m.in ? money(m.in) : '' }}</td>
            <td>{{ m.out ? money(m.out) : '' }}</td>
          </tr>
          <tr v-if="!movements.length">
            <td colspan="6" class="text-center text-medium-emphasis">
              لا توجد حركة في هذه الفترة
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard v-if="transfers.length" title="الإيداعات والسحوبات والتحويلات">
      <VTable>
        <thead>
          <tr><th>التاريخ</th><th>النوع</th><th>من</th><th>إلى</th><th>المبلغ</th><th>المرجع</th><th>ملاحظات</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="t in transfers" :key="t.id">
            <td>{{ t.date }}</td>
            <td>{{ t.type }}</td>
            <td>{{ t.from }}</td>
            <td>{{ t.to }}</td>
            <td>{{ money(t.amount) }}</td>
            <td>{{ t.reference || '—' }}</td>
            <td>{{ t.notes }}</td>
            <td><VBtn v-if="can('finance.treasury.delete')" icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف" @click="destroy(t.id)" /></td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="open" title="إيداع / سحب / تحويل" subtitle="من خزينة لبنك = إيداع، من بنك لخزينة = سحب، وغيرهما تحويل" :loading="form.processing" @close="open = false" @submit="submit">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.from_bank_account_id" :items="places" label="من *" :error-messages="form.errors.from_bank_account_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.to_bank_account_id" :items="places" label="إلى *" :error-messages="form.errors.to_bank_account_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.amount" type="number" step="0.01" min="0.01" label="المبلغ *" :error-messages="form.errors.amount" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.transfer_date" label="التاريخ *" :error-messages="form.errors.transfer_date" />
        </VCol>
        <VCol cols="12">
          <AppTextField v-model="form.reference" label="رقم المرجع" :error-messages="form.errors.reference" />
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
