<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import OfferDocumentEditor from '@/components/finance/OfferDocumentEditor.vue'
import PriceQuoteForm from '@/components/finance/PriceQuoteForm.vue'
import { openPrintAfterSave, quoteReturn } from '@/utils/quoteReturn'

const props = defineProps<{
  canOffer3d?: boolean
  offerDocument?: string | null
  offerSections?: Array<{ key: string; title: string; default_lines: string }>
  sectionPerms?: { add: boolean; edit: boolean; delete: boolean }
  quote: {
    id: number
    quote_number: string
    client_id: number | null
    columns: PQColumn[] | null
    items: Record<string, unknown>[]
    tax_enabled: boolean
    tax_mode: 'none' | 'document' | 'per_line'
    document_tax_rate: number
    currency: string
    status: string
    quote_date: string
    expiry_date: string | null
    description: string | null
    notes: string | null
    offer: Record<string, string | null> | null
  }
  clients?: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null }>
  defaultColumns: PQColumn[]
}>()

const legacyMode = ref(props.quote.columns === null || (props.quote.columns ?? []).length === 0)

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

function normalizeItemsForForm(): Record<string, unknown>[] {
  const raw = props.quote.items || []
  if (!legacyMode.value && props.quote.columns?.length)
    return raw.map(r => ({ ...r }))
  return raw.map((r) => {
    const q = Number(r.quantity ?? 0)
    const rate = Number(r.rate ?? 0)
    return {
      description: String(r.description ?? ''),
      quantity: q,
      rate,
      amount: Math.round(q * rate * 100) / 100,
      line_tax_rate: Number(r.line_tax_rate ?? 0),
    }
  })
}

const form = useForm({
  client_id: props.quote.client_id,
  currency: props.quote.currency,
  columns: props.quote.columns ? JSON.parse(JSON.stringify(props.quote.columns)) as PQColumn[] : null,
  items: normalizeItemsForForm(),
  tax_enabled: props.quote.tax_enabled,
  tax_mode: props.quote.tax_mode,
  document_tax_rate: props.quote.document_tax_rate,
  status: props.quote.status,
  quote_date: props.quote.quote_date,
  expiry_date: props.quote.expiry_date ?? '',
  description: props.quote.description ?? '',
  notes: props.quote.notes ?? '',
  offer: {
    ...Object.fromEntries(
      ['subtitle', 'city', 'project', 'owner', 'area', 'duration', 'works_3d', 'works_interior', 'scope', 'payment', 'closing']
        .map(k => [k, props.quote.offer?.[k] ?? '']),
    ) as Record<string, string>,
    sections: Object.fromEntries((props.offerSections ?? []).map(d => [d.key, ((props.quote.offer as any)?.sections?.[d.key] ?? '') as string])) as Record<string, string>,
  },
})
const sectionDefs = ref(props.offerSections ?? [])
const sectionPerms = props.sectionPerms ?? { add: false, edit: false, delete: false }

function upgradeToStructured() {
  const def = JSON.parse(JSON.stringify(props.defaultColumns)) as PQColumn[]
  form.columns = def
  form.items = (form.items as Record<string, unknown>[]).map((r) => {
    const q = Number(r.quantity ?? 0)
    const rate = Number(r.rate ?? 0)
    return {
      description: String(r.description ?? ''),
      unit: '',
      quantity: q,
      rate,
      amount: Math.round(q * rate * 100) / 100,
      line_tax_rate: Number((r as { line_tax_rate?: unknown }).line_tax_rate ?? 0),
    }
  })
  legacyMode.value = false
}

const back = quoteReturn(usePage().url, props.quote.client_id)
const pageTitle = `${back.from ? 'تعديل عقد 3D' : 'تعديل عرض السعر'} — ${props.quote.quote_number}`

function submit(preview = false) {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
    columns: legacyMode.value ? null : data.columns,
  })).put(`/finance/price-quotes/${props.quote.id}${back.query}`, { preserveScroll: true, onSuccess: preview ? openPrintAfterSave : undefined })
}
</script>

<template>
  <Head :title="pageTitle" />

  <OfferDocumentEditor
    v-if="canOffer3d && back.from && offerDocument && !legacyMode"
    v-model:form="form"
    v-model:section-defs="sectionDefs"
    :title="pageTitle"
    :document-html="offerDocument"
    :clients="clients"
    :section-perms="sectionPerms"
    submit-label="حفظ التعديلات"
    @submit="submit"
    @back="router.visit(`/finance/price-quotes/${quote.id}${back.query}`)"
  />
  <PriceQuoteForm
    v-else
    v-model:form="form"
    v-model:section-defs="sectionDefs"
    :title="pageTitle"
    :is3d="Boolean(canOffer3d && back.from)"
    :show-offer="Boolean(canOffer3d)"
    :clients="clients"
    :section-perms="sectionPerms"
    :legacy-mode="legacyMode"
    submit-label="حفظ التعديلات"
    @submit="submit"
    @back="router.visit(`/finance/price-quotes/${quote.id}${back.query}`)"
  >
    <template v-if="legacyMode" #alert>
      <VAlert type="info" variant="tonal" class="mb-4" border="start">
        هذا السجل بصيغة قديمة (تقدير/مقترح). يمكنك التعديل كما هو أو تحويله إلى جدول مفصل بأعمدة إضافية.
        <div class="mt-3">
          <VBtn size="small" color="primary" variant="flat" @click="upgradeToStructured">
            تحويل إلى جدول مفصل
          </VBtn>
        </div>
      </VAlert>
    </template>
  </PriceQuoteForm>
</template>
