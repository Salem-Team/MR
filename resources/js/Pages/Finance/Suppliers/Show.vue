<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import { money, toItems } from '@/components/finance/overviewFormat'

const props = defineProps<{ supplier: any; statement: any; open: any[]; kinds: Record<string, string> }>()

const { can } = useCan()
const from = ref(props.statement.from)
const to = ref(props.statement.to)
const load = () => router.get(`/finance/suppliers/${props.supplier.id}`, { from: from.value, to: to.value }, { preserveState: true, preserveScroll: true })

const editing = ref(false)
const form = useForm({ name: '', kind: '', phone: '', email: '', address: '', tax_number: '', commercial_register: '', notes: '', status: 'active' })
function edit() {
  for (const key of Object.keys(form.data()))
    (form as any)[key] = props.supplier[key] ?? ''
  form.clearErrors()
  editing.value = true
}
const save = () => form.put(`/finance/suppliers/${props.supplier.id}`, { preserveScroll: true, onSuccess: () => { editing.value = false } })
</script>

<template>
  <Head :title="`كشف حساب ${supplier.name}`" />

  <div dir="rtl">
    <AppPageHeader :title="`كشف حساب ${supplier.name}`" icon="tabler-file-invoice">
      <template #actions>
        <ExportButtons :path="`/finance/suppliers/${supplier.id}/export`" :filters="{ from: statement.from, to: statement.to }" />
        <VBtn variant="tonal" @click="router.visit(`/finance/supplier-invoices?supplier_id=${supplier.id}`)">
          الفواتير
        </VBtn>
        <VBtn v-if="can('finance.suppliers.edit')" variant="tonal" prepend-icon="tabler-edit" @click="edit">
          تعديل
        </VBtn>
        <VBtn v-if="can('finance.supplier_payments.create')" color="primary" @click="router.visit(`/finance/supplier-payments/create?supplier_id=${supplier.id}`)">
          تسجيل دفعة
        </VBtn>
        <VBtn prepend-icon="tabler-arrow-right" @click="router.visit('/finance/suppliers')">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VAlert v-if="$page.props.errors?.to" type="error" variant="tonal" class="mb-4">
      {{ $page.props.errors.to }}
    </VAlert>

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap gap-6">
        <span>{{ supplier.kind_label }}</span>
        <span>الهاتف: {{ supplier.phone || '—' }}</span>
        <span>الرقم الضريبي: {{ supplier.tax_number || '—' }}</span>
        <span>السجل التجاري: {{ supplier.commercial_register || '—' }}</span>
      </VCardText>
    </VCard>

    <FormDialogShell v-if="editing" title="تعديل بيانات المورد" :loading="form.processing" @close="editing = false" @submit="save">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.name" label="الاسم *" :error-messages="form.errors.name" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.kind" :items="toItems(kinds)" label="النوع *" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.phone" label="الهاتف" :error-messages="form.errors.phone" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.email" label="البريد" :error-messages="form.errors.email" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.tax_number" label="الرقم الضريبي" :error-messages="form.errors.tax_number" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.commercial_register" label="السجل التجاري" :error-messages="form.errors.commercial_register" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.address" label="العنوان" :error-messages="form.errors.address" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.status" :items="[{ title: 'نشط', value: 'active' }, { title: 'غير نشط', value: 'inactive' }]" label="الحالة *" />
        </VCol>
      </VRow>
    </FormDialogShell>

    <DsTableCard v-if="open.length" title="مستحقات لم تُسدد" class="mb-4">
      <VTable>
        <thead>
          <tr><th>المستند</th><th>التاريخ</th><th>الاستحقاق</th><th>القيمة</th><th>المتبقي</th></tr>
        </thead>
        <tbody>
          <tr v-for="(o, i) in open" :key="i">
            <td>{{ o.label }}</td>
            <td>{{ o.date }}</td>
            <td :class="{ 'text-error': o.late }">
              {{ o.due_date }}
            </td>
            <td>{{ money(o.total) }}</td>
            <td>{{ money(o.remaining) }}</td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard title="حركة الحساب">
      <template #filters>
        <AppDateTimePicker v-model="from" aria-label="من تاريخ" placeholder="من" hide-details />
        <AppDateTimePicker v-model="to" aria-label="إلى تاريخ" placeholder="إلى" hide-details />
        <VBtn @click="load">
          عرض
        </VBtn>
      </template>
      <VTable>
        <thead>
          <tr><th>التاريخ</th><th>القيد</th><th>البيان</th><th>مدين (سداد)</th><th>دائن (مستحق)</th><th>الرصيد</th></tr>
        </thead>
        <tbody>
          <tr>
            <td colspan="5" class="font-weight-medium">
              رصيد أول المدة
            </td>
            <td><span dir="ltr">{{ money(statement.opening) }}</span></td>
          </tr>
          <tr v-for="(r, i) in statement.rows" :key="i">
            <td>{{ r.date }}</td>
            <td>
              <Link v-if="can('finance.journal_entries.view')" :href="`/finance/journal-entries/${r.entry_id}`">
                {{ r.entry_number }}
              </Link>
              <span v-else>{{ r.entry_number }}</span>
            </td>
            <td>{{ r.description }}</td>
            <td>{{ r.debit ? money(r.debit) : '' }}</td>
            <td>{{ r.credit ? money(r.credit) : '' }}</td>
            <td><span dir="ltr">{{ money(r.balance) }}</span></td>
          </tr>
          <tr class="font-weight-bold">
            <td colspan="3">
              الإجمالي
            </td>
            <td>{{ money(statement.debit) }}</td>
            <td>{{ money(statement.credit) }}</td>
            <td><span dir="ltr">{{ money(statement.closing) }}</span></td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>
  </div>
</template>
