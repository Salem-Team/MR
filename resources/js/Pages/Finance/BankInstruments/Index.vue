<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import BankInstrumentDialog from '@/components/finance/BankInstrumentDialog.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import { money, toItems } from '@/components/finance/overviewFormat'

const props = defineProps<{
  kind: 'facility' | 'guarantee' | 'lc'
  path: string
  config: { title: string; types: Record<string, string>; statuses: Record<string, string> }
  rows: any[]
  installments: { id: number; instrument_id: number; number: string; bank_name: string; type_label: string; amount: number; currency: string; due_date: string; late: boolean }[]
  filters: Record<string, any>
  banks: any[]
  suppliers: { id: number; name: string }[]
  projects: { id: number; name: string }[]
}>()

const { can } = useCan()
const adding = ref(false)
const hasUsed = computed(() => props.kind !== 'guarantee')
const hasCover = computed(() => props.kind !== 'facility')
const load = (extra: Record<string, unknown>) => router.get(props.path, { ...props.filters, ...extra } as any, { preserveState: true, preserveScroll: true })
</script>

<template>
  <Head :title="config.title" />

  <div dir="rtl">
    <AppPageHeader :title="config.title" icon="tabler-certificate">
      <template #actions>
        <ExportButtons :path="`${path}/export`" :filters="filters" />
        <VBtn v-if="can('finance.bank_instruments.create')" color="primary" prepend-icon="tabler-plus" @click="adding = true">
          إضافة
        </VBtn>
      </template>
    </AppPageHeader>

    <DsTableCard :title="config.title">
      <template #filters>
        <AppSelect :model-value="filters.type ?? null" :items="toItems(config.types)" placeholder="النوع" aria-label="النوع" clearable hide-details style="min-inline-size: 170px;" @update:model-value="load({ type: $event })" />
        <AppSelect :model-value="filters.status ?? null" :items="toItems(config.statuses)" placeholder="الحالة" aria-label="الحالة" clearable hide-details style="min-inline-size: 170px;" @update:model-value="load({ status: $event })" />
        <AppSelect :model-value="filters.validity ?? null" :items="[{ value: 'valid', title: 'لم ينتهِ' }, { value: 'expired', title: 'منتهي المدة' }]" placeholder="الصلاحية" aria-label="الصلاحية" clearable hide-details style="min-inline-size: 170px;" @update:model-value="load({ validity: $event })" />
      </template>
      <VTable hover>
        <thead>
          <tr>
            <th>الرقم</th><th>النوع</th><th>البنك</th><th v-if="hasCover">
              المستفيد
            </th><th>القيمة</th>
            <template v-if="hasUsed">
              <th>المستخدم</th><th>المتاح</th>
            </template>
            <th v-else>
              المُسيَّل
            </th>
            <th v-if="hasCover">
              الغطاء المحجوز
            </th><th>العمولات</th><th>الانتهاء</th><th>الحالة</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id">
            <td>
              <Link :href="`/finance/bank-instruments/${r.id}`">
                {{ r.number }}
              </Link>
            </td>
            <td>{{ r.type_label }}</td>
            <td>{{ r.bank_name }}</td>
            <td v-if="hasCover">
              {{ r.beneficiary }}
            </td>
            <td>{{ money(r.amount) }} {{ r.currency }}</td>
            <template v-if="hasUsed">
              <td>{{ money(r.used) }}</td>
              <td>{{ money(r.available) }}</td>
            </template>
            <td v-else>
              {{ money(r.used) }}
            </td>
            <td v-if="hasCover">
              {{ money(r.cover) }}
            </td>
            <td>{{ money(r.fees) }}</td>
            <td :class="{ 'text-error': r.expired }">
              {{ r.end_date }}
            </td>
            <td>
              <VChip size="small" :color="r.expired ? 'error' : 'info'">
                {{ r.expired ? 'منتهي المدة' : r.status_label }}
              </VChip>
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td colspan="11" class="text-center text-medium-emphasis">
              لا توجد بيانات
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard v-if="installments.length" title="الأقساط المتأخرة والقادمة" class="mt-4">
      <VTable>
        <thead>
          <tr><th>الاستحقاق</th><th>المستند</th><th>الجهة</th><th>النوع</th><th>المبلغ</th><th>الحالة</th></tr>
        </thead>
        <tbody>
          <tr v-for="m in installments" :key="m.id">
            <td :class="{ 'text-error': m.late }">
              {{ m.due_date }}
            </td>
            <td>
              <Link :href="`/finance/bank-instruments/${m.instrument_id}`">
                {{ m.number }}
              </Link>
            </td>
            <td>{{ m.bank_name }}</td>
            <td>{{ m.type_label }}</td>
            <td>{{ money(m.amount) }} {{ m.currency }}</td>
            <td>
              <VChip size="small" :color="m.late ? 'error' : 'info'">
                {{ m.late ? 'متأخر' : 'قادم' }}
              </VChip>
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <BankInstrumentDialog v-if="adding" :kind="kind" :path="path" :config="config" :banks="banks" :suppliers="suppliers" :projects="projects" @close="adding = false" />
  </div>
</template>
