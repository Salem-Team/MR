<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import OfferDocumentEditor from '@/components/finance/OfferDocumentEditor.vue'
import PriceQuoteForm from '@/components/finance/PriceQuoteForm.vue'
import { openPrintAfterSave, quoteReturn } from '@/utils/quoteReturn'

const props = defineProps<{
  canOffer3d?: boolean
  offerDocument?: string | null
  clients?: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null }>
  defaultColumns: PQColumn[]
  boqPrefill?: { rows: Array<{ description: string; unit: string; qty: number; price: number }>; vat: number } | null
  defaultTaxRate?: number
  defaultTaxMode?: 'none' | 'document' | 'per_line'
  offerDefaults?: Record<string, string>
  offerSections?: Array<{ key: string; title: string; default_lines: string }>
  sectionPerms?: { add: boolean; edit: boolean; delete: boolean }
}>()
const sectionDefs = ref(props.offerSections ?? [])
const sectionPerms = props.sectionPerms ?? { add: false, edit: false, delete: false }

function emptyStructuredRow(cols: PQColumn[]): Record<string, unknown> {
  const row: Record<string, unknown> = {}
  for (const c of cols) {
    if (c.role === 'line_total')
      continue
    row[c.key] = c.kind === 'text' ? '' : 0
  }
  const amt = cols.find(c => c.role === 'line_total')?.key
  if (amt)
    row[amt] = 0
  return row
}

const cols = JSON.parse(JSON.stringify(props.defaultColumns)) as PQColumn[]

const query = new URLSearchParams(window.location.search)
const back = quoteReturn(window.location.search, query.get('client_id'))
const pageTitle = back.from ? 'إنشاء عقد 3D' : 'إنشاء عرض سعر'

// من مرحلة عرض سعر 3D: المبلغ المتفق عليه هو الإجمالي النهائي، فلا تُضاف عليه ضريبة
const stageAmount = Math.max(Number(query.get('amount')) || 0, 0)
const firstRow = emptyStructuredRow(cols)
if (stageAmount) {
  for (const c of cols) {
    if (c.key === 'description')
      firstRow[c.key] = 'تصميم 3D'
    else if (c.role === 'qty')
      firstRow[c.key] = 1
    else if (c.role === 'unit_price' || c.role === 'line_total')
      firstRow[c.key] = stageAmount
  }
}

// بنود مقايسة العميل إن وجدت
const boqRows = (props.boqPrefill?.rows ?? []).map((r) => {
  const row = emptyStructuredRow(cols)
  for (const c of cols) {
    if (c.key === 'description' || c.key === 'unit')
      row[c.key] = r[c.key as 'description' | 'unit']
    else if (c.role === 'qty')
      row[c.key] = r.qty
    else if (c.role === 'unit_price')
      row[c.key] = r.price
    else if (c.role === 'line_total')
      row[c.key] = Math.round(r.qty * r.price * 100) / 100
  }
  return row
})

const form = useForm({
  client_id: (Number(query.get('client_id')) || null) as number | null,
  currency: 'EGP',
  columns: cols,
  items: (boqRows.length ? boqRows : [firstRow]) as Record<string, unknown>[],
  tax_enabled: true,
  tax_mode: (stageAmount ? 'none' : props.boqPrefill ? 'document' : props.defaultTaxMode ?? 'document') as 'none' | 'document' | 'per_line',
  document_tax_rate: props.boqPrefill?.vat ?? props.defaultTaxRate ?? 0,
  status: 'draft',
  quote_date: new Date().toLocaleDateString('en-CA'),
  expiry_date: '',
  description: '',
  notes: props.offerDefaults?.notes ?? '',
  offer: {
    subtitle: props.offerDefaults?.subtitle ?? '',
    city: props.offerDefaults?.city ?? '',
    project: props.offerDefaults?.project ?? '',
    owner: '',
    area: '',
    duration: props.offerDefaults?.duration ?? '',
    works_3d: props.offerDefaults?.works_3d ?? '',
    works_interior: props.offerDefaults?.works_interior ?? '',
    scope: props.offerDefaults?.scope ?? '',
    payment: props.offerDefaults?.payment ?? '',
    closing: props.offerDefaults?.closing ?? '',
    sections: Object.fromEntries((props.offerSections ?? []).map(d => [d.key, d.default_lines])) as Record<string, string>,
  },
})

function submit(preview = false) {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
    // عقد 3D يُنشأ من «العقود» أو رحلة العميل فقط، لا من «المقايسات»
    offer: back.from ? data.offer : null,
  })).post(`/finance/price-quotes${back.query}`, { preserveScroll: true, onSuccess: preview ? openPrintAfterSave : undefined })
}
</script>

<template>
  <Head :title="pageTitle" />

  <OfferDocumentEditor
    v-if="canOffer3d && back.from && offerDocument"
    v-model:form="form"
    v-model:section-defs="sectionDefs"
    :title="pageTitle"
    :document-html="offerDocument"
    :clients="clients"
    :section-perms="sectionPerms"
    submit-label="حفظ"
    @submit="submit"
    @back="router.visit(back.backUrl)"
  />
  <PriceQuoteForm
    v-else
    v-model:form="form"
    v-model:section-defs="sectionDefs"
    :title="pageTitle"
    :is3d="Boolean(canOffer3d && back.from)"
    :show-offer="Boolean(canOffer3d && back.from)"
    :clients="clients"
    :section-perms="sectionPerms"
    submit-label="حفظ"
    @submit="submit"
    @back="router.visit(back.backUrl)"
  />
</template>
