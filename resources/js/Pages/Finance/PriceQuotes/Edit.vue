<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'
import { quoteReturn } from '@/utils/quoteReturn'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import PriceQuoteLineEditor from '@/components/finance/PriceQuoteLineEditor.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import OfferSectionsEditor from '@/components/finance/OfferSectionsEditor.vue'

const props = defineProps<{
  canOffer3d?: boolean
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
      ['subtitle', 'city', 'project', 'owner', 'area', 'duration', 'works_3d', 'works_interior', 'scope', 'payment']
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

function submit() {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
    columns: legacyMode.value ? null : data.columns,
  })).put(`/finance/price-quotes/${props.quote.id}${back.query}`, { preserveScroll: true })
}
</script>

<template>
  <Head :title="pageTitle" />

  <div class="premium-page-container" dir="rtl">
    <AppPageHeader :title="pageTitle" icon="tabler-cube">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit(`/finance/price-quotes/${quote.id}${back.query}`)">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow justify="center">
      <VCol cols="12" lg="10">
        <VCard class="glass-card overflow-hidden">
          <VCardText class="pa-4 pa-md-10">
            <VAlert
              v-if="legacyMode"
              type="info"
              variant="tonal"
              class="mb-4"
              border="start"
            >
              هذا السجل بصيغة قديمة (تقدير/مقترح). يمكنك التعديل كما هو أو تحويله إلى جدول مفصل بأعمدة إضافية.
              <div class="mt-3">
                <VBtn
                  size="small"
                  color="primary"
                  variant="flat"
                  @click="upgradeToStructured"
                >
                  تحويل إلى جدول مفصل
                </VBtn>
              </div>
            </VAlert>

            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-info-square" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">المعلومات الأساسية</span>
              </div>

              <VRow>
                <VCol
                  cols="12"
                  md="6"
                >
                  <VSelect
                    v-model="form.client_id" variant="outlined"
                    class="premium-input"
                    :items="clients?.map(c => ({ title: c.name, value: c.id })) || []"
                    label="العميل"
                    :error-messages="form.errors.client_id"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="3"
                >
                  <AppDateTimePicker
                    v-model="form.quote_date"
                    class="premium-input"
                    label="تاريخ العرض"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="3"
                >
                  <AppDateTimePicker
                    v-model="form.expiry_date"
                    class="premium-input"
                    label="صالح حتى"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <VTextField
                    v-model="form.currency" variant="outlined"
                    class="premium-input"
                    label="العملة"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <VSelect
                    v-model="form.status" variant="outlined"
                    class="premium-input"
                    :items="[
                      { title: 'مسودة', value: 'draft' },
                      { title: 'مرسلة', value: 'sent' },
                    ]"
                    label="الحالة"
                  />
                </VCol>
                <VCol cols="12">
                  <VTextarea
                    v-model="form.description" variant="outlined"
                    class="premium-input"
                    label="وصف عام"
                    rows="2"
                  />
                </VCol>
              </VRow>

              <VDivider class="my-6" />

              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-list-details" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">جدول البنود التفصيلي</span>
              </div>

              <PriceQuoteLineEditor
                v-model:items="form.items"
                v-model:columns="form.columns"
                :tax-enabled="form.tax_enabled"
                :tax-mode="form.tax_mode"
                :document-tax-rate="form.document_tax_rate"
                :currency="form.currency"
                :legacy-mode="legacyMode"
                @update:tax-enabled="form.tax_enabled = $event"
                @update:tax-mode="form.tax_mode = $event"
                @update:document-tax-rate="form.document_tax_rate = $event"
              />

              <template v-if="canOffer3d">
                <VDivider class="my-6" />

                <div class="premium-section-header mb-6">
                  <VIcon icon="tabler-file-description" class="me-2 text-primary" />
                  <span class="text-h5 font-weight-bold tracking-normal">بيانات العرض الفني</span>
                </div>
                <VRow>
                  <VCol cols="12" md="6">
                    <VTextField v-model="form.offer.subtitle" variant="outlined" class="premium-input" label="العنوان الفرعي" />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextField v-model="form.offer.project" variant="outlined" class="premium-input" label="المشروع" />
                  </VCol>
                  <VCol cols="12" md="3">
                    <VTextField v-model="form.offer.city" variant="outlined" class="premium-input" label="المدينة" />
                  </VCol>
                  <VCol cols="12" md="3">
                    <VTextField v-model="form.offer.owner" variant="outlined" class="premium-input" label="المالك (الافتراضي اسم العميل)" />
                  </VCol>
                  <VCol cols="12" md="3">
                    <VTextField v-model="form.offer.area" variant="outlined" class="premium-input" label="مساحة الوحدة (م²)" />
                  </VCol>
                  <VCol cols="12" md="3">
                    <VTextField v-model="form.offer.duration" variant="outlined" class="premium-input" label="مدة التنفيذ" />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextarea v-model="form.offer.works_3d" variant="outlined" class="premium-input" label="أعمال التصميمات ثلاثية الأبعاد (3D)" hint="كل سطر بند" persistent-hint rows="5" />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextarea v-model="form.offer.works_interior" variant="outlined" class="premium-input" label="أعمال التصميم الداخلي" hint="كل سطر بند" persistent-hint rows="5" />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextarea v-model="form.offer.scope" variant="outlined" class="premium-input" label="نطاق الأعمال" hint="كل سطر بند" persistent-hint rows="5" />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextarea v-model="form.offer.payment" variant="outlined" class="premium-input" label="طريقة السداد" hint="كل سطر بند" persistent-hint rows="5" />
                  </VCol>
                </VRow>
                <OfferSectionsEditor v-model="form.offer.sections" v-model:defs="sectionDefs" :perms="sectionPerms" class="mt-2" />
              </template>

              <VTextarea
                v-model="form.notes" variant="outlined"
                class="premium-input mt-6"
                label="ملاحظات (كل سطر بند)"
                rows="3"
              />

              <VDivider class="my-8 opacity-10" />

              <div class="d-flex flex-wrap align-center justify-end gap-4">
                <VBtn variant="tonal" color="secondary" size="large" class="premium-btn px-8" type="button" @click="router.visit(`/finance/price-quotes/${quote.id}${back.query}`)">
                  إلغاء
                </VBtn>
                <VBtn type="submit" color="primary" size="large" class="premium-btn px-10 shadow-primary" :loading="form.processing">
                  حفظ التعديلات
                </VBtn>
              </div>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped src="./premium-form.scss"></style>
