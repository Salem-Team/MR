<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, toItems } from '@/components/finance/overviewFormat'

const props = defineProps<{ rows: any[]; kinds: Record<string, string>; filters: { kind?: string } }>()

const { can } = useCan()
const search = ref('')
const shown = computed(() => props.rows.filter(r => !search.value || `${r.name} ${r.phone ?? ''}`.includes(search.value)))
const sum = (key: string) => shown.value.reduce((total, r) => total + r[key], 0)

const adding = ref(false)
const form = useForm({ name: '', kind: 'subcontractor', phone: '', email: '', address: '', tax_number: '', commercial_register: '', notes: '', status: 'active' })

function submit() {
  form.post('/finance/suppliers', { preserveScroll: true, onSuccess: () => { adding.value = false; form.reset() } })
}
</script>

<template>
  <Head title="حسابات الموردين والمقاولين" />

  <div dir="rtl">
    <AppPageHeader title="حسابات الموردين والمقاولين" icon="tabler-users-group">
      <template #actions>
        <ExportButtons path="/finance/suppliers/export" :filters="filters" />
        <VBtn v-if="can('finance.suppliers.create')" color="primary" prepend-icon="tabler-plus" @click="adding = true">
          مورد أو مقاول
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards :items="[{ label: 'إجمالي المستحقات', value: sum('billed') }, { label: 'المسدد', value: sum('paid'), color: 'success' }, { label: 'الرصيد المستحق', value: sum('balance'), color: 'error' }, { label: 'متأخر عن موعده', value: sum('overdue'), color: 'warning' }]" />

    <DsTableCard title="الأرصدة">
      <template #filters>
        <AppTextField v-model="search" placeholder="بحث بالاسم أو الهاتف" aria-label="بحث" hide-details clearable style="min-inline-size: 220px;" />
        <AppSelect :model-value="filters.kind ?? null" :items="toItems(kinds)" placeholder="النوع" aria-label="النوع" clearable hide-details style="min-inline-size: 170px;" @update:model-value="router.get('/finance/suppliers', { kind: $event || undefined }, { preserveState: true })" />
      </template>
      <VTable hover>
        <thead>
          <tr><th>الاسم</th><th>النوع</th><th>الهاتف</th><th>المستحقات</th><th>المسدد</th><th>الرصيد</th><th>المتأخر</th><th>محتجز ضمان</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in shown" :key="r.id">
            <td>
              <Link :href="`/finance/suppliers/${r.id}`">
                {{ r.name }}
              </Link>
            </td>
            <td>{{ r.kind_label }}</td>
            <td>{{ r.phone || '—' }}</td>
            <td>{{ money(r.billed) }}</td>
            <td>{{ money(r.paid) }}</td>
            <td><span dir="ltr">{{ money(r.balance) }}</span></td>
            <td :class="{ 'text-error': r.overdue > 0 }">
              {{ money(r.overdue) }}
            </td>
            <td>{{ money(r.retention) }}</td>
          </tr>
          <tr v-if="!shown.length">
            <td colspan="8" class="text-center text-medium-emphasis">
              لا توجد بيانات
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="adding" title="إضافة مورد أو مقاول" :loading="form.processing" @close="adding = false" @submit="submit">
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
        <VCol cols="12">
          <AppTextField v-model="form.address" label="العنوان" :error-messages="form.errors.address" />
        </VCol>
      </VRow>
    </FormDialogShell>
  </div>
</template>
