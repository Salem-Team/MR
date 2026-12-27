<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import { money } from '@/components/finance/overviewFormat'

const props = defineProps<{ supplier: any; statement: any; open: any[] }>()

const { can } = useCan()
const from = ref(props.statement.from)
const to = ref(props.statement.to)
const load = () => router.get(`/finance/suppliers/${props.supplier.id}`, { from: from.value, to: to.value }, { preserveState: true, preserveScroll: true })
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
