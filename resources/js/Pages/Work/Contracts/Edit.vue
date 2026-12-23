<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

type LocationSource = 'branch' | 'site' | 'manual'

interface LocationOption {
  value: number
  title: string
  address?: string | null
  phone?: string | null
  map_url?: string | null
}

const props = defineProps<{
  contract: {
    id: number
    contract_number: string
    subject: string
    title?: string | null
    location_link?: string | null
    location_type?: LocationSource | null
    location_id?: number | null
    client_id: number | null
    party_type: 'template' | 'client' | 'employee' | 'other'
    party_id: number | null
    party_name?: string | null
    type: string
    value: number | null
    currency: string
    start_date: string | null
    end_date: string | null
    status: string
    execution_type?: string | null
    fee_percent?: number | string | null
    description: string | null
    terms: string | null
    attachments?: Array<{
      id: number
      original_filename: string
      view_url: string
      download_url: string
      mime_type: string
    }>
  }
  clients: Array<{ id: number; name: string; company: string | null }>
  users: Array<{ id: number; name: string; email: string }>
  location_options?: { branches: LocationOption[]; sites: LocationOption[] }
}>()

const branchLocations = computed<LocationOption[]>(() => props.location_options?.branches ?? [])
const siteLocations = computed<LocationOption[]>(() => props.location_options?.sites ?? [])

const form = useForm({
  contract_number: props.contract.contract_number,
  subject: props.contract.subject,
  title: props.contract.title ?? '',
  location_link: props.contract.location_link ?? '',
  location_type: (props.contract.location_type ?? 'manual') as LocationSource,
  location_id: props.contract.location_id ?? null,
  party_type: props.contract.party_type,
  party_id: props.contract.party_id,
  party_name: props.contract.party_name ?? '',
  type: props.contract.type,
  value: props.contract.value,
  currency: props.contract.currency || 'EGP',
  start_date: props.contract.start_date ?? '',
  end_date: props.contract.end_date || '',
  status: props.contract.status,
  description: props.contract.description || '',
  terms: props.contract.terms || '',
  execution_type: (props.contract.execution_type ?? null) as string | null,
  fee_percent: (props.contract.fee_percent ?? null) as number | string | null,
  attachments: [] as File[],
})

const executionTypeOptions = [
  { value: null, title: 'بدون' },
  { value: 'cost_plus', title: 'Cost Plus' },
  { value: 'lump_sum', title: 'Lump Sum' },
]

const purposeOptions = [
  { value: 'template' as const, title: 'قالب داخلي', subtitle: 'بدون طرف محدد', icon: 'tabler-template' },
  { value: 'client' as const, title: 'مع عميل', subtitle: 'من سجل العملاء', icon: 'tabler-building-store' },
  { value: 'employee' as const, title: 'مع موظف', subtitle: 'عقد عمل / التزام', icon: 'tabler-user' },
  { value: 'other' as const, title: 'طرف خارجي', subtitle: 'نص حر', icon: 'tabler-users-plus' },
]

const isTemplateParty = computed(() => form.party_type === 'template')

const locationSourceOptions = computed(() => {
  const options: Array<{ value: LocationSource; title: string; subtitle: string; icon: string }> = []
  if (branchLocations.value.length)
    options.push({ value: 'branch', title: 'من فروعنا', subtitle: 'مقر مسجّل ضمن فروع المكتب', icon: 'tabler-building-community' })
  if (siteLocations.value.length)
    options.push({ value: 'site', title: 'من مواقعنا المعلنة', subtitle: 'العناوين المنشورة على الموقع العام', icon: 'tabler-map-pin' })
  options.push({ value: 'manual', title: 'إدخال يدوي', subtitle: 'موقع خاص بهذا العقد فقط', icon: 'tabler-pencil-plus' })

  return options
})

const usesSavedLocation = computed(() => form.location_type === 'branch' || form.location_type === 'site')

const savedLocations = computed<LocationOption[]>(() => {
  if (form.location_type === 'branch')
    return branchLocations.value
  if (form.location_type === 'site')
    return siteLocations.value

  return []
})

const selectedLocation = computed<LocationOption | null>(
  () => savedLocations.value.find(l => l.value === form.location_id) ?? null,
)

/** الموقع المرتبط سابقاً لم يعد متاحاً (حُذف أو أُلغي تنشيطه) */
const savedLocationMissing = computed(
  () => usesSavedLocation.value && form.location_id !== null && selectedLocation.value === null,
)

watch(() => form.location_id, (id) => {
  const picked = savedLocations.value.find(l => l.value === id)
  if (!picked)
    return
  form.title = [picked.title, picked.address].filter(Boolean).join(' — ')
  form.location_link = picked.map_url || ''
})

watch(() => form.location_type, (_t, prev) => {
  if (prev === undefined)
    return
  form.location_id = null
})

const SAMPLE_CONTRACT_TERMS = `أولاً: التعريفات
يشار للمكتب بـ «الطرف الأول» ويشار للطرف الآخر بـ «الطرف الثاني».

ثانياً: موضوع العقد
يتمثل موضوع هذا العقد في: [صف الخدمة أو الالتزام بدقة].

ثالثاً: التزامات الطرف الأول
• تنفيذ العمل المطلوب وفق المعايير المهنية المعتمدة.

رابعاً: التزامات الطرف الثاني
• تقديم المستندات والتسهيلات اللازمة.

خامساً: مدة العقد والإنهاء
تبدأ من تاريخ السريان وتنتهي بتاريخ الانتهاء ما لم يُمدَّ باتفاق خطي.

سادساً: القانون الواجب التطبيق
يخضع هذا العقد لأحكام القوانين المعمول بها في جمهورية مصر العربية.

سابعاً: التوقيع
تم الاتفاق والتوقيع بعد القراءة والقبول.`

function insertSampleTerms() {
  if (!String(form.terms || '').trim()) {
    form.terms = SAMPLE_CONTRACT_TERMS
    return
  }
  form.terms = `${String(form.terms).trim()}\n\n---\n\n${SAMPLE_CONTRACT_TERMS}`
}

watch(() => form.party_type, (_t, prev) => {
  if (prev === undefined)
    return
  form.party_id = null
  form.party_name = ''
})

const typeOptions = [
  { title: 'خدمة', value: 'service' },
  { title: 'صيانة', value: 'maintenance' },
  { title: 'استشارة', value: 'consulting' },
  { title: 'دعم', value: 'support' },
  { title: 'أخرى', value: 'other' },
]

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'نشط', value: 'active' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
  { title: 'منتهي', value: 'expired' },
]

function onFilesChange(event: File[] | File | null) {
  const list = Array.isArray(event) ? event : event ? [event] : []
  form.attachments = list
}

const existingAttachments = () => props.contract.attachments ?? []

function submit() {
  // _method must travel in the payload (not the options) or Laravel sees a bare POST → 405
  form.transform(data => ({ ...data, _method: 'put' })).post(`/work/contracts/${props.contract.id}`, {
    forceFormData: true,
    preserveScroll: true,
  })
}

function getFileIcon(mimeType: string) {
  if (mimeType.includes('pdf'))
    return 'tabler-file-type-pdf'
  if (mimeType.includes('image'))
    return 'tabler-photo'
  if (mimeType.includes('word'))
    return 'tabler-file-type-doc'
  if (mimeType.includes('excel') || mimeType.includes('sheet'))
    return 'tabler-file-type-xls'
  return 'tabler-file-text'
}
</script>

<template>
  <Head :title="`تعديل العقد: ${contract.subject}`" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <VCard class="glass-card mb-8 premium-header-card">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn
              icon
              variant="tonal"
              color="secondary"
              class="rounded-pill"
              @click="router.visit(`/work/contracts/${contract.id}`)"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <div>
              <div class="d-flex align-center gap-2 mb-1">
                <span class="text-caption font-weight-bold opacity-50 tracking-widest">تحرير العقد الرسمي</span>
                <span class="text-caption font-weight-bold opacity-30">/</span>
                <span class="text-caption font-weight-bold opacity-50 tracking-widest">#{{ contract.contract_number }}</span>
              </div>
              <h1 class="text-h3 font-weight-bold mb-1 tracking-tight">
                {{ contract.subject }}
              </h1>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow justify="center">
      <VCol cols="12" lg="10">
        <VCard class="glass-card overflow-hidden">
          <VCardText class="pa-10">
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <!-- Basic Information -->
              <div class="premium-section-header mb-4">
                <VIcon icon="tabler-affiliate" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">سياق العقد</span>
              </div>
              <div class="contract-purpose-grid mb-8">
                <button
                  v-for="opt in purposeOptions"
                  :key="opt.value"
                  type="button"
                  class="contract-purpose-card"
                  :class="{ 'contract-purpose-card--active': form.party_type === opt.value }"
                  @click="form.party_type = opt.value"
                >
                  <VIcon :icon="opt.icon" size="26" class="contract-purpose-card__icon" />
                  <span class="contract-purpose-card__title">{{ opt.title }}</span>
                  <span class="contract-purpose-card__sub">{{ opt.subtitle }}</span>
                </button>
              </div>

              <div class="premium-section-header mb-8">
                <VIcon icon="tabler-edit-circle" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">تحديث بيانات العقد الأساسية</span>
              </div>

              <VRow class="mb-6">
                <VCol cols="12" md="4">
                  <VTextField
                    v-model="form.contract_number"
                    label="رقم العقد المرجعي"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.contract_number"
                  />
                </VCol>

                <VCol cols="12" md="8">
                  <VTextField
                    v-model="form.subject"
                    label="موضوع العقد"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.subject"
                  />
                </VCol>

                <VCol v-if="form.party_type === 'client'" cols="12" md="4">
                  <VSelect
                    v-model="form.party_id"
                    :items="clients.map(c => ({ title: c.company || c.name, value: c.id }))"
                    label="اختر العميل"
                    variant="outlined"
                    class="premium-input"
                    clearable
                    :error-messages="form.errors.party_id"
                  />
                </VCol>
                <VCol v-else-if="form.party_type === 'employee'" cols="12" md="4">
                  <VSelect
                    v-model="form.party_id"
                    :items="users.map(u => ({ title: u.name, value: u.id }))"
                    label="اختر الموظف"
                    variant="outlined"
                    class="premium-input"
                    clearable
                    :error-messages="form.errors.party_id"
                  />
                </VCol>
                <VCol v-else-if="form.party_type === 'template'" cols="12" md="8">
                  <VAlert type="info" variant="tonal" density="comfortable">
                    قالب داخلي — بلا طرف ثاني محدد في النظام.
                  </VAlert>
                </VCol>
                <VCol v-else-if="form.party_type === 'other'" cols="12" md="4">
                  <VTextField
                    v-model="form.party_name"
                    label="اسم الطرف الخارجي"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.party_name"
                  />
                </VCol>

                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.type"
                    :items="typeOptions"
                    label="نوع التعاقد"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.type"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.execution_type"
                    :items="executionTypeOptions"
                    label="نوع التنفيذ"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.execution_type"
                  />
                </VCol>
                <VCol v-if="form.execution_type === 'cost_plus'" cols="12" md="4">
                  <VTextField
                    v-model="form.fee_percent"
                    type="number"
                    min="0"
                    max="100"
                    step="0.01"
                    label="نسبة الأتعاب %"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.fee_percent"
                  />
                </VCol>
              </VRow>

              <!-- Location & Entities -->
              <div class="premium-section-header mb-4 pt-4">
                <VIcon icon="tabler-map-pin-cog" class="me-2 text-secondary" />
                <span class="text-h5 font-weight-bold tracking-normal">موقع التعاقد</span>
              </div>
              <p class="text-body-2 text-medium-emphasis mb-6">
                اختر موقعاً من مواقعنا المسجّلة ليُعبّأ العنوان والرابط تلقائياً، أو أدخل موقعاً يدوياً خاصاً بهذا العقد.
              </p>

              <div class="contract-purpose-grid mb-6">
                <button
                  v-for="opt in locationSourceOptions"
                  :key="opt.value"
                  type="button"
                  class="contract-purpose-card"
                  :class="{ 'contract-purpose-card--active': form.location_type === opt.value }"
                  @click="form.location_type = opt.value"
                >
                  <VIcon :icon="opt.icon" size="26" class="contract-purpose-card__icon" />
                  <span class="contract-purpose-card__title">{{ opt.title }}</span>
                  <span class="contract-purpose-card__sub">{{ opt.subtitle }}</span>
                </button>
              </div>

              <VAlert
                v-if="savedLocationMissing"
                type="warning"
                variant="tonal"
                density="comfortable"
                class="mb-4"
              >
                الموقع المرتبط بهذا العقد لم يعد متاحاً. العنوان المحفوظ باقٍ كما هو — اختر موقعاً بديلاً أو حوّله لإدخال يدوي.
              </VAlert>

              <VRow v-if="usesSavedLocation" class="mb-2">
                <VCol cols="12" md="6">
                  <VAutocomplete
                    v-model="form.location_id"
                    :items="savedLocations"
                    item-title="title"
                    item-value="value"
                    :label="form.location_type === 'branch' ? 'اختر الفرع' : 'اختر الموقع'"
                    variant="outlined"
                    class="premium-input"
                    clearable
                    no-data-text="لا توجد نتائج مطابقة"
                    :error-messages="form.errors.location_id"
                  >
                    <template #item="{ props: itemProps, item }">
                      <VListItem
                        v-bind="itemProps"
                        :subtitle="item.raw.address || undefined"
                      />
                    </template>
                  </VAutocomplete>
                </VCol>

                <VCol cols="12" md="6">
                  <div v-if="selectedLocation" class="contract-location-preview pa-4 rounded-xl">
                    <div class="d-flex align-center gap-2 mb-2">
                      <VIcon icon="tabler-map-pin-check" size="18" color="primary" />
                      <span class="text-body-2 font-weight-bold">{{ selectedLocation.title }}</span>
                    </div>
                    <div v-if="selectedLocation.address" class="text-caption text-medium-emphasis mb-1">
                      {{ selectedLocation.address }}
                    </div>
                    <div v-if="selectedLocation.phone" class="text-caption text-medium-emphasis mb-1" dir="ltr">
                      {{ selectedLocation.phone }}
                    </div>
                    <VBtn
                      v-if="selectedLocation.map_url"
                      :href="selectedLocation.map_url"
                      target="_blank"
                      variant="tonal"
                      size="x-small"
                      color="primary"
                      prepend-icon="tabler-external-link"
                      class="mt-1"
                    >
                      فتح على الخريطة
                    </VBtn>
                  </div>
                  <VAlert
                    v-else-if="!savedLocationMissing"
                    type="info"
                    variant="tonal"
                    density="compact"
                  >
                    اختر موقعاً من القائمة ليُعبّأ العنوان والرابط تلقائياً.
                  </VAlert>
                </VCol>
              </VRow>

              <VRow class="mb-6">
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.title"
                    label="عنوان المقر / الموقع"
                    variant="outlined"
                    class="premium-input"
                    :hint="usesSavedLocation ? 'مُعبَّأ من الموقع المختار — يمكنك إضافة تفاصيل (دور، شقة…)' : undefined"
                    persistent-hint
                    :error-messages="form.errors.title"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.location_link"
                    label="رابط الموقع"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.location_link"
                  />
                </VCol>
              </VRow>

              <!-- Financials & Dates -->
              <div class="premium-section-header mb-8 pt-4">
                <VIcon icon="tabler-currency-dollar-budget" class="me-2 text-success" />
                <span class="text-h5 font-weight-bold tracking-normal">القيم المالية والتواريخ</span>
              </div>

              <VRow class="mb-6">
                <VCol cols="12" md="4">
                  <VTextField
                    v-model.number="form.value"
                    label="إجمالي قيمة العقد"
                    type="number"
                    variant="outlined"
                    class="premium-input"
                    :required="!isTemplateParty"
                    :error-messages="form.errors.value"
                  />
                </VCol>

                <VCol cols="12" md="2">
                  <VTextField
                    v-model="form.currency"
                    label="العملة"
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.currency"
                  />
                </VCol>

                <VCol cols="12" md="3">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="تاريخ سريان العقد"
                    class="premium-input"
                    :required="!isTemplateParty"
                    :error-messages="form.errors.start_date"
                  />
                </VCol>

                <VCol cols="12" md="3">
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="تاريخ انتهاء العقد"
                    class="premium-input"
                    :error-messages="form.errors.end_date"
                  />
                </VCol>
              </VRow>

              <!-- Description & Terms -->
              <div class="premium-section-header mb-8 pt-4">
                <VIcon icon="tabler-file-description" class="me-2 text-warning" />
                <span class="text-h5 font-weight-bold tracking-normal">التفاصيل والشروط المحدثة</span>
              </div>

              <VRow class="mb-8">
                <VCol cols="12" md="6">
                  <VTextarea
                    v-model="form.description"
                    label="وصف العقد (نص حر بلا حد)"
                    rows="6"
                    auto-grow
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.description"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-2">
                    <span class="text-caption font-weight-bold text-medium-emphasis">الشروط والأحكام</span>
                    <VBtn size="small" variant="tonal" color="secondary" @click="insertSampleTerms">
                      إدراج هيكل نموذجي
                    </VBtn>
                  </div>
                  <VTextarea
                    v-model="form.terms"
                    label=" "
                    rows="8"
                    auto-grow
                    variant="outlined"
                    class="premium-input"
                    :error-messages="form.errors.terms"
                  />
                </VCol>

                <!-- Existing Attachments -->
                <VCol v-if="existingAttachments().length > 0" cols="12">
                  <div class="text-caption font-weight-bold opacity-50 mb-3 uppercase tracking-widest">
                    المرفقات الحالية المسجلة
                  </div>
                  <div class="d-flex flex-wrap gap-2 mb-6">
                    <VCard v-for="att in existingAttachments()" :key="att.id" class="doc-mini-card shadow-xs pa-3 border-0" variant="outlined">
                      <div class="d-flex align-center gap-3">
                        <VIcon :icon="getFileIcon(att.mime_type)" color="primary" size="20" />
                        <span class="text-body-2 font-weight-bold text-truncate text-truncate-max">{{ att.original_filename }}</span>
                        <VBtn icon="tabler-external-link" size="x-small" variant="text" :href="att.view_url" target="_blank" />
                      </div>
                    </VCard>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="premium-upload-area pa-8 rounded-xl border-dashed">
                    <div class="text-center mb-4">
                      <VIcon icon="tabler-paperclip-plus" size="48" color="primary" class="mb-2" />
                      <div class="text-h6 font-weight-bold">
                        إضافة مرفقات جديدة
                      </div>
                      <p class="text-caption opacity-60">
                        سيتم إضافة هذه الملفات إلى المرفقات الحالية للعقد
                      </p>
                    </div>
                    <VFileInput
                      :model-value="form.attachments"
                      label="اختر ملفات إضافية..."
                      variant="outlined"
                      class="premium-input"
                      accept=".pdf,image/*"
                      multiple
                      prepend-inner-icon="tabler-paperclip"
                      :error-messages="form.errors.attachments"
                      clearable
                      show-size
                      @update:model-value="onFilesChange"
                    />
                  </div>
                </VCol>

                <VCol cols="12" md="4" class="mt-4">
                  <VSelect
                    v-model="form.status"
                    :items="statusOptions"
                    label="تحديث الحالة"
                    variant="outlined"
                    class="premium-input"
                    required
                    :error-messages="form.errors.status"
                  />
                </VCol>
              </VRow>

              <VDivider class="mb-8 opacity-10" />

              <!-- Footer Actions -->
              <div class="d-flex align-center justify-end gap-4">
                <VBtn
                  variant="tonal"
                  color="secondary"
                  size="large"
                  class="premium-btn px-8"
                  @click="router.visit(`/work/contracts/${contract.id}`)"
                >
                  إلغاء التغييرات
                </VBtn>
                <VBtn
                  type="submit"
                  color="primary"
                  size="large"
                  class="premium-btn px-10 shadow-primary"
                  :loading="form.processing"
                >
                  تحديث بيانات العقد
                </VBtn>
              </div>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
width: 100%;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 28px !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08) !important;
}

.premium-header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.9) 0%, rgba(var(--v-theme-primary), 0.03) 100%) !important;
}

.premium-section-header {
  display: flex;
  align-items: center;
  border-bottom: 2px solid rgba(var(--v-theme-primary), 0.1);
  padding-bottom: 0.5rem;
  width: fit-content;
}

.premium-input {
  :deep(.v-field) {
    border-radius: 16px !important;
    background: rgba(var(--v-theme-surface), 0.4) !important;
    transition: all 0.2s ease;

    &:hover { background: rgba(var(--v-theme-surface), 0.7) !important; }
    &.v-field--focused { background: rgb(var(--v-theme-surface)) !important; }

    .v-label {
      font-weight: 600;
      opacity: 0.7;
    }
  }
  :deep(.v-field__outline) { --v-field-border-opacity: 0.05 !important; }
}

.doc-mini-card {
  background: rgba(var(--v-theme-primary), 0.05);
  border-radius: 12px;
  transition: all 0.2s ease;
  &:hover { background: rgba(var(--v-theme-primary), 0.1); }
}

.premium-upload-area {
  background: rgba(var(--v-theme-primary), 0.02);
  border: 2px dashed rgba(var(--v-theme-primary), 0.1) !important;
  transition: all 0.3s ease;
  &:hover {
    background: rgba(var(--v-theme-primary), 0.05);
    border-color: rgba(var(--v-theme-primary), 0.3) !important;
  }
}

.premium-btn {
  font-weight: 700;
  letter-spacing: 0.5px;
  border-radius: 16px;
  height: 52px;
}

.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
.shadow-xs { box-shadow: 0 2px 8px rgba(0,0,0,0.05); }

.contract-location-preview {
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
  background: rgba(var(--v-theme-primary), 0.04);
  height: 100%;
}

.contract-purpose-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 12px;
}
.contract-purpose-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  text-align: right;
  gap: 6px;
  padding: 14px 16px;
  border-radius: 16px;
  border: 2px solid rgba(var(--v-theme-on-surface), 0.08);
  background: rgba(var(--v-theme-surface), 0.5);
  cursor: pointer;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
  font: inherit;
  color: inherit;
}
.contract-purpose-card:hover {
  border-color: rgba(var(--v-theme-primary), 0.35);
}
.contract-purpose-card--active {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
  box-shadow: 0 4px 16px rgba(var(--v-theme-primary), 0.15);
}
.contract-purpose-card__icon { color: rgb(var(--v-theme-primary)); }
.contract-purpose-card__title { font-weight: 700; font-size: 0.95rem; }
.contract-purpose-card__sub {
  font-size: 0.75rem;
  line-height: 1.35;
  color: rgba(var(--v-theme-on-surface), 0.62);
}
</style>
