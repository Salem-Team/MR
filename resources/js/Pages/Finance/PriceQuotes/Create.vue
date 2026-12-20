<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import type { PQColumn } from '@/components/finance/PriceQuoteLineEditor.vue'
import PriceQuoteLineEditor from '@/components/finance/PriceQuoteLineEditor.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clients?: Array<{ id: number; name: string; email: string; phone: string | null; address: string | null }>
  defaultColumns: PQColumn[]
  defaultTaxRate?: number
  defaultTaxMode?: 'none' | 'document' | 'per_line'
}>()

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

const form = useForm({
  client_id: (Number(new URLSearchParams(window.location.search).get('client_id')) || null) as number | null,
  currency: 'EGP',
  columns: cols,
  items: [emptyStructuredRow(cols)] as Record<string, unknown>[],
  tax_enabled: true,
  tax_mode: (props.defaultTaxMode ?? 'document') as 'none' | 'document' | 'per_line',
  document_tax_rate: props.defaultTaxRate ?? 0,
  status: 'draft',
  quote_date: new Date().toLocaleDateString('en-CA'),
  expiry_date: '',
  description: '',
  notes: ['العرض لا يشمل ضريبة القيمة المضافة (14%) ويتم إضافتها.', 'العرض ساري لمدة 14 يوماً من تاريخ تقديمه.', 'الأعمال تشمل فقط الأعمال المذكورة في العرض الفني.', 'يتم تقديم جميع الملفات بصيغة PDF للوحات المعتمدة لكل ذكر من قبل.'].join('\n'),
  offer: {
    subtitle: 'أعمال التصميمات الوحدة السكنية',
    city: 'القاهرة',
    project: 'تشطيب وحدة سكنية',
    owner: '',
    area: '',
    duration: '45 يوم عمل (شهر ونصف)',
    works_3d: ['لقطات الريسيشن.', 'لقطات المطبخ.', 'لقطات من الرأس.', 'لقطات من المطبخ.', 'لقطات من غرفة الماستر شامل الدريسنج والحمام.', 'لقطات من الحمام الرئيسي.', 'لقطات من غرف.'].join('\n'),
    works_interior: ['لوحات الأعمال الصحية.', 'لوحات الأسقف.', 'لوحات تجاليد وديكورات الحوائط.', 'لوحات الكهرباء.', 'لوحات الإضاءة.', 'لوحات التكييفات.'].join('\n'),
    scope: ['مراجعة الرفع المساحي للوحدة وعمل معاينة على الطبيعة من فريق المهندسين المختصين وضبط اللوحات المعمارية للوحدة بالمقاسات الحقيقية من الواقع لتقديم لوحات As Built.', 'دراسة متطلبات العميل واحتياجاته والعمل على الوصول إلى تصميم معماري متكامل مع مراعاة جميع الفراغات لتقديم أفضل الحلول للمساحات وتوزيع الفرش والإضاءة طبقاً للطراز المعماري المتفق عليه.', 'تقديم اقتراحات للطراز المعماري المختار ( Mood board ) مع عرض الاقتراحات للألوان وأشكال الديكورات والفرش ووحدات الحمام والخلاطات والاكسسوارات وأدوات الزينة وأنواع الأرضيات.'].join('\n'),
    payment: ['85% دفعة مقدمة بقيمة ...... ج.م.', '15% عند تقديم الباكج متكامل.'].join('\n'),
  },
})

function submit() {
  form.transform(data => ({
    ...data,
    tax_enabled: Boolean(data.tax_enabled),
  })).post('/finance/price-quotes', { preserveScroll: true })
}
</script>

<template>
  <Head title="عرض سعر — جديد" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-2">
          <div>
            <div class="text-h5 font-weight-bold">
              إنشاء عرض سعر
            </div>
            <div class="text-body-2 text-medium-emphasis">
              جدول بنود قابل للتوسيع، ضريبة على المستند أو على كل بند — اختياري
            </div>
          </div>
          <VBtn
            variant="text"
            prepend-icon="tabler-arrow-right"
            @click="$inertia.visit('/finance/price-quotes')"
          >
            رجوع للقائمة
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.client_id"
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
                  label="صالح حتى"
                />
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model="form.currency"
                  label="العملة"
                />
              </VCol>
              <VCol
                cols="12"
                md="4"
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
                  label="وصف عام للعرض"
                  rows="2"
                />
              </VCol>
            </VRow>

            <VDivider class="my-6" />

            <h6 class="text-subtitle-1 font-weight-bold mb-2">
              جدول البنود التفصيلي
            </h6>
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

            <AppTextarea
              v-model="form.notes"
              class="mt-6"
              label="ملاحظات (كل سطر بند)"
              rows="3"
            />

            <div
              v-if="form.hasErrors"
              class="text-error text-caption mt-2"
            >
              {{ form.errors.columns || form.errors.items || form.errors.tax_mode || '' }}
            </div>

            <div class="d-flex flex-wrap gap-3 mt-6">
              <VBtn
                type="submit"
                color="primary"
                :loading="form.processing"
              >
                حفظ عرض السعر
              </VBtn>
              <VBtn
                variant="outlined"
                type="button"
                @click="$inertia.visit('/finance/price-quotes')"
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
