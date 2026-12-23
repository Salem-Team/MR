<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { quoteReturn } from '@/utils/quoteReturn'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import PriceQuoteLineEditor from '@/components/finance/PriceQuoteLineEditor.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import OfferSectionsEditor from '@/components/finance/OfferSectionsEditor.vue'

const props = defineProps<{
  canOffer3d?: boolean
  clients?: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null }>
  defaultColumns: PQColumn[]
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

const form = useForm({
  client_id: (Number(query.get('client_id')) || null) as number | null,
  currency: 'EGP',
  columns: cols,
  items: [firstRow] as Record<string, unknown>[],
  tax_enabled: true,
  tax_mode: (stageAmount ? 'none' : props.defaultTaxMode ?? 'document') as 'none' | 'document' | 'per_line',
  document_tax_rate: props.defaultTaxRate ?? 0,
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
    sections: Object.fromEntries((props.offerSections ?? []).map(d => [d.key, d.default_lines])) as Record<string, string>,
  },
})

function submit() {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
    // عقد 3D يُنشأ من «العقود» أو رحلة العميل فقط، لا من «المقايسات»
    offer: back.from ? data.offer : null,
  })).post(`/finance/price-quotes${back.query}`, { preserveScroll: true })
}
</script>

<template>
  <Head :title="pageTitle" />

  <div class="premium-page-container" dir="rtl">
    <AppPageHeader :title="pageTitle" icon="tabler-cube">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit(back.backUrl)">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow justify="center">
      <VCol cols="12" lg="10">
        <VCard class="glass-card overflow-hidden">
          <VCardText class="pa-4 pa-md-10">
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
                    :items="props.clients?.map(c => ({ title: c.name, value: c.id })) || []"
                    label="العميل"
                    placeholder="اختر العميل"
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
                    :error-messages="form.errors.quote_date"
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
                  md="4"
                >
                  <VTextField
                    v-model="form.currency" variant="outlined"
                    class="premium-input"
                    label="العملة"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="4"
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
                    label="وصف عام للعرض"
                    rows="2"
                  />
                </VCol>
              </VRow>

              <VDivider class="my-6" />

              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-list-details" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">جدول البنود التفصيلي</span>
              </div>
              <p class="text-body-2 text-medium-emphasis mb-4">
                أضف صفوفاً وأعمداً حسب الحاجة. أعمدة الكمية وسعر الوحدة والمبلغ محمية لحساب الإجمالي.
              </p>

              <PriceQuoteLineEditor
                v-model:items="form.items"
                v-model:columns="form.columns"
                :tax-enabled="form.tax_enabled"
                :tax-mode="form.tax_mode"
                :document-tax-rate="form.document_tax_rate"
                :currency="form.currency"
                :legacy-mode="false"
                @update:tax-enabled="form.tax_enabled = $event"
                @update:tax-mode="form.tax_mode = $event"
                @update:document-tax-rate="form.document_tax_rate = $event"
              />

              <template v-if="canOffer3d && back.from">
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

              <div
                v-if="form.hasErrors"
                class="text-error text-caption mt-2"
              >
                {{ form.errors.columns || form.errors.items || form.errors.tax_mode || '' }}
              </div>

              <VDivider class="my-8 opacity-10" />

              <div class="d-flex flex-wrap align-center justify-end gap-4">
                <VBtn variant="tonal" color="secondary" size="large" class="premium-btn px-8" type="button" @click="router.visit(back.backUrl)">
                  إلغاء
                </VBtn>
                <VBtn type="submit" color="primary" size="large" class="premium-btn px-10 shadow-primary" :loading="form.processing">
                  حفظ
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
