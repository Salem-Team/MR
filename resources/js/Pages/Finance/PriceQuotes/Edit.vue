<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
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

function submit() {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
    columns: legacyMode.value ? null : data.columns,
  })).put(`/finance/price-quotes/${props.quote.id}`, { preserveScroll: true })
}
</script>

<template>
  <Head :title="`تعديل ${quote.quote_number}`" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-2">
          <span class="text-h6">تعديل عرض السعر — {{ quote.quote_number }}</span>
          <VBtn
            variant="text"
            :href="`/finance/price-quotes/${quote.id}`"
          >
            <VIcon
              icon="tabler-arrow-right"
              start
            />
            رجوع
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText>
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

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.client_id"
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
                  label="تاريخ العرض"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.expiry_date"
                  label="صالح حتى"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.currency"
                  label="العملة"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'مسودة', value: 'draft' },
                    { title: 'مرسلة', value: 'sent' },
                  ]"
                  label="الحالة"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="وصف عام"
                  rows="2"
                />
              </VCol>
            </VRow>

            <VDivider class="my-6" />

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

            <h6 class="text-subtitle-1 font-weight-bold mb-4">
              بيانات العرض الفني
            </h6>
            <VRow>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.offer.subtitle" label="العنوان الفرعي" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField v-model="form.offer.project" label="المشروع" />
              </VCol>
              <VCol cols="12" md="3">
                <AppTextField v-model="form.offer.city" label="المدينة" />
              </VCol>
              <VCol cols="12" md="3">
                <AppTextField v-model="form.offer.owner" label="المالك (الافتراضي اسم العميل)" />
              </VCol>
              <VCol cols="12" md="3">
                <AppTextField v-model="form.offer.area" label="مساحة الوحدة (م²)" />
              </VCol>
              <VCol cols="12" md="3">
                <AppTextField v-model="form.offer.duration" label="مدة التنفيذ" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextarea v-model="form.offer.works_3d" label="أعمال التصميمات ثلاثية الأبعاد (3D)" hint="كل سطر بند" persistent-hint rows="5" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextarea v-model="form.offer.works_interior" label="أعمال التصميم الداخلي" hint="كل سطر بند" persistent-hint rows="5" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextarea v-model="form.offer.scope" label="نطاق الأعمال" hint="كل سطر بند" persistent-hint rows="5" />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextarea v-model="form.offer.payment" label="طريقة السداد" hint="كل سطر بند" persistent-hint rows="5" />
              </VCol>
            </VRow>
            <OfferSectionsEditor v-model="form.offer.sections" v-model:defs="sectionDefs" :perms="sectionPerms" class="mt-2" />
            </template>

            <AppTextarea
              v-model="form.notes"
              class="mt-6"
              label="ملاحظات (كل سطر بند)"
              rows="3"
            />

            <div class="d-flex flex-wrap gap-3 mt-6">
              <VBtn
                type="submit"
                color="primary"
                :loading="form.processing"
              >
                حفظ التعديلات
              </VBtn>
              <VBtn
                variant="outlined"
                type="button"
                :href="`/finance/price-quotes/${quote.id}`"
              >
                إلغاء
              </VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
