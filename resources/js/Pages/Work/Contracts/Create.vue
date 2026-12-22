<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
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
  clients: Array<{ id: number; name: string; company: string | null }>
  users: Array<{ id: number; name: string; email: string }>
  location_options?: { branches: LocationOption[]; sites: LocationOption[] }
  preselected_client_id?: number | null
  default_contract_subject?: string | null
}>()

const createMode = ref<'upload_only' | 'full'>('full')

const initialClientId = props.preselected_client_id && props.clients.some(c => c.id === props.preselected_client_id)
  ? props.preselected_client_id
  : null

const branchLocations = computed<LocationOption[]>(() => props.location_options?.branches ?? [])
const siteLocations = computed<LocationOption[]>(() => props.location_options?.sites ?? [])

/** نبدأ من مواقعنا إن وُجدت، وإلا فالإدخال اليدوي */
const initialLocationSource: LocationSource = props.location_options?.branches?.length
  ? 'branch'
  : props.location_options?.sites?.length
    ? 'site'
    : 'manual'

const form = useForm({
  create_mode: 'full' as 'upload_only' | 'full',
  contract_number: '',
  subject: '',
  title: '',
  location_link: '',
  location_type: initialLocationSource as LocationSource,
  location_id: null as number | null,
  client_id: initialClientId as number | null,
  party_type: (initialClientId ? 'client' : 'client') as 'template' | 'client' | 'employee' | 'other',
  party_id: initialClientId as number | null,
  party_name: '',
  type: 'service',
  value: null as number | null,
  currency: 'EGP',
  start_date: '',
  end_date: '',
  status: 'draft',
  description: '',
  terms: '',
  execution_type: null as string | null,
  fee_percent: null as number | null,
  attachments: [] as File[],
})

const executionTypeOptions = [
  { value: null, title: 'بدون' },
  { value: 'cost_plus', title: 'Cost Plus' },
  { value: 'lump_sum', title: 'Lump Sum' },
]

const purposeOptions = [
  { value: 'template' as const, title: 'قالب داخلي', subtitle: 'بدون طرف محدد — للنسخ والتعديل لاحقاً', icon: 'tabler-template' },
  { value: 'client' as const, title: 'مع عميل', subtitle: 'عقد مع عميل مسجّل في النظام', icon: 'tabler-building-store' },
  { value: 'employee' as const, title: 'مع موظف', subtitle: 'عقد عمل أو التزام مع موظف', icon: 'tabler-user' },
  { value: 'other' as const, title: 'طرف خارجي', subtitle: 'شخص أو جهة غير مسجّلة كعميل', icon: 'tabler-users-plus' },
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

/** اختيار موقع محفوظ يعبّئ العنوان والرابط، ويبقى النصّان قابلين للتعديل */
watch(() => form.location_id, (id) => {
  const picked = savedLocations.value.find(l => l.value === id)
  if (!picked)
    return
  form.title = [picked.title, picked.address].filter(Boolean).join(' — ')
  form.location_link = picked.map_url || ''
})

watch(() => form.location_type, () => {
  form.location_id = null
})

/** هيكل عربي ابتدائي يمكن تعديله بالكامل قبل التصدير PDF */
const SAMPLE_CONTRACT_TERMS = `أولاً: التعريفات
يشار للمكتب بـ «الطرف الأول» ويشار للطرف الآخر بـ «الطرف الثاني».

ثانياً: موضوع العقد
يتمثل موضوع هذا العقد في: [صف الخدمة أو الالتزام بدقة].

ثالثاً: التزامات الطرف الأول
• تنفيذ العمل المطلوب وفق المعايير المهنية المعتمدة.
• الالتزام بالمواعيد المتفق عليها.

رابعاً: التزامات الطرف الثاني
• تقديم المستندات والتسهيلات اللازمة.
• السداد وفق الجدول الزمني المتفق عليه.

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

watch(createMode, (m) => { form.create_mode = m })
watch(() => form.party_type, (t) => {
  form.party_id = null
  form.party_name = ''
  if (t === 'template') {
    form.client_id = null
    return
  }
  if (t === 'client')
    form.client_id = null
})
watch(() => form.party_id, (id) => {
  if (form.party_type === 'client')
    form.client_id = id
})

watch(
  () => props.default_contract_subject,
  (s) => {
    if (s && typeof s === 'string' && !String(form.subject || '').trim())
      form.subject = s
  },
  { immediate: true },
)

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

function submit() {
  form.create_mode = createMode.value

  form.post('/work/contracts', {
    forceFormData: true,
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="إضافة عقد جديد" />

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
              @click="router.visit('/work/contracts')"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <div>
              <h1 class="text-h3 font-weight-bold mb-1 tracking-tight">
                إنشاء عقد جديد
              </h1>
              <p class="text-h6 text-medium-emphasis mb-0 opacity-70">
                قالب داخلي، أو عقد مع عميل / موظف / طرف خارجي — تعديل حر للنصوص وتصدير PDF احترافي بشعار المكتب
              </p>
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

              <!-- نوع الإنشاء -->
              <div class="premium-section-header mb-6">
                <VIcon icon="tabler-forms" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">طريقة الإنشاء</span>
              </div>
              <VRadioGroup v-model="createMode" inline class="mb-2">
                <VRadio label="تسجيل سريع (موضوع + مرفق اختياري)" value="upload_only" />
                <VRadio label="كتابة عقد كامل (بيني وبين طرف)" value="full" />
              </VRadioGroup>
              <VAlert
                type="info"
                variant="tonal"
                density="comfortable"
                class="mb-6"
                icon="tabler-paperclip-off"
              >
                المرفقات اختيارية تماماً — احفظ العقد الآن وأرفق الملفات لاحقاً من صفحة العقد وقت ما تحتاج.
              </VAlert>

              <!-- رفع فقط: موضوع + مرفق -->
              <template v-if="createMode === 'upload_only'">
                <VRow class="mb-6">
                  <VCol cols="12" md="8">
                    <VTextField
                      v-model="form.subject"
                      label="موضوع العقد"
                      variant="outlined"
                      class="premium-input"
                      placeholder="مثال: عقد صيانة سنوي"
                      :error-messages="form.errors.subject"
                    />
                  </VCol>
                  <VCol cols="12" md="4">
                    <VTextField
                      v-model="form.title"
                      label="عنوان اختياري"
                      variant="outlined"
                      class="premium-input"
                      placeholder="عنوان المقر إن وجد"
                      :error-messages="form.errors.title"
                    />
                  </VCol>
                </VRow>
                <VRow class="mb-6">
                  <VCol cols="12">
                    <div class="premium-upload-area pa-6 rounded-xl border-dashed">
                      <VFileInput
                        :model-value="form.attachments"
                        label="مرفقات العقد (اختياري) — PDF أو صور"
                        variant="outlined"
                        class="premium-input"
                        accept=".pdf,.doc,.docx,image/*"
                        multiple
                        prepend-inner-icon="tabler-paperclip"
                        :error-messages="form.errors.attachments"
                        show-size
                        @update:model-value="onFilesChange"
                      />
                    </div>
                  </VCol>
                </VRow>
                <VDivider class="mb-6" />
              </template>

              <!-- كتابة عقد كامل -->
              <template v-if="createMode === 'full'">
                <div class="premium-section-header mb-4">
                  <VIcon icon="tabler-affiliate" class="me-2 text-primary" />
                  <span class="text-h5 font-weight-bold tracking-normal">سياق العقد</span>
                </div>
                <p class="text-body-2 text-medium-emphasis mb-6">
                  اختر نوع الوثيقة؛ التصدير PDF يعرض الطرفين والشعار بشكل منظم حسب اختيارك.
                </p>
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
                  <VIcon icon="tabler-info-square" class="me-2 text-primary" />
                  <span class="text-h5 font-weight-bold tracking-normal">المعلومات الأساسية</span>
                </div>

                <VRow class="mb-6">
                  <VCol cols="12" md="4">
                    <VTextField
                      v-model="form.contract_number"
                      label="رقم العقد (اختياري — يُولَّد تلقائياً إن تركت فارغاً)"
                      variant="outlined"
                      class="premium-input"
                      placeholder="CNT-2024-001"
                      :error-messages="form.errors.contract_number"
                    />
                  </VCol>

                  <VCol cols="12" md="8">
                    <VTextField
                      v-model="form.subject"
                      label="موضوع العقد"
                      variant="outlined"
                      class="premium-input"
                      placeholder="أدخل عنواناً واضحاً لمحتوى العقد..."
                      :error-messages="form.errors.subject"
                    />
                  </VCol>

                  <VCol v-if="form.party_type === 'client'" cols="12" md="4">
                    <VSelect
                      v-model="form.party_id"
                      :items="(props.clients || []).map(c => ({ title: c.company || c.name, value: c.id }))"
                      label="اختر العميل"
                      variant="outlined"
                      class="premium-input"
                      clearable
                      :error-messages="form.errors.client_id"
                    />
                  </VCol>
                  <VCol v-else-if="form.party_type === 'employee'" cols="12" md="4">
                    <VSelect
                      v-model="form.party_id"
                      :items="(props.users || []).map(u => ({ title: u.name, value: u.id }))"
                      label="اختر الموظف"
                      variant="outlined"
                      class="premium-input"
                      clearable
                      :error-messages="form.errors.party_id"
                    />
                  </VCol>
                  <VCol v-else-if="form.party_type === 'template'" cols="12" md="8">
                    <VAlert type="info" variant="tonal" density="comfortable">
                      وثيقة قالب: لا طرف ثاني الآن. بعد الحفظ يمكنك تعديل العقد وربط عميل أو موظف لاحقاً، أو استخدام النص كأساس لعقود متكررة.
                    </VAlert>
                  </VCol>
                  <VCol v-else-if="form.party_type === 'other'" cols="12" md="4">
                    <VTextField
                      v-model="form.party_name"
                      label="اسم الطرف الخارجي"
                      variant="outlined"
                      class="premium-input"
                      placeholder="اسم الشخص أو الجهة"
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

                <!-- Location & Entities (عقد كامل فقط) -->
                <div class="premium-section-header mb-4 pt-4">
                  <VIcon icon="tabler-map-pin" class="me-2 text-secondary" />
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
                      v-else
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
                      placeholder="موقع التنفيذ المذكور في العقد"
                      :hint="usesSavedLocation ? 'مُعبَّأ من الموقع المختار — يمكنك إضافة تفاصيل (دور، شقة…)' : undefined"
                      persistent-hint
                      :error-messages="form.errors.title"
                    />
                  </VCol>

                  <VCol cols="12" md="6">
                    <VTextField
                      v-model="form.location_link"
                      label="رابط الموقع (خرائط جوجل)"
                      variant="outlined"
                      class="premium-input"
                      placeholder="https://maps.google.com/..."
                      :error-messages="form.errors.location_link"
                    />
                  </VCol>
                </VRow>

                <!-- Financials & Dates -->
                <div class="premium-section-header mb-8 pt-4">
                  <VIcon icon="tabler-currency-dollar-budget" class="me-2 text-success" />
                  <span class="text-h5 font-weight-bold tracking-normal">القيمة والجدول الزمني</span>
                </div>

                <VRow class="mb-6">
                  <VCol cols="12" md="4">
                    <VTextField
                      v-model.number="form.value"
                      label="إجمالي قيمة العقد (اختياري للقوالب)"
                      type="number"
                      variant="outlined"
                      class="premium-input"
                      :required="!isTemplateParty"
                      :hint="isTemplateParty ? 'يمكن تركها فارغة في القالب وتحديدها لاحقاً' : undefined"
                      persistent-hint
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
                  <span class="text-h5 font-weight-bold tracking-normal">التفاصيل والشروط</span>
                </div>

                <VRow class="mb-8">
                  <VCol cols="12" md="6">
                    <VTextarea
                      v-model="form.description"
                      label="وصف نطاق العمل (نص حر — يظهر في PDF)"
                      rows="6"
                      auto-grow
                      variant="outlined"
                      class="premium-input"
                      placeholder="اشرح محتوى العقد ونطاق الخدمات المقدمة..."
                      :error-messages="form.errors.description"
                    />
                  </VCol>

                  <VCol cols="12" md="6">
                    <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-2">
                      <span class="text-caption font-weight-bold text-medium-emphasis">الشروط والأحكام (نص حر كامل)</span>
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
                      placeholder="اكتب أو الصق البنود كما تريد؛ يمكنك التعديل بلا قيود قبل طباعة PDF..."
                      :error-messages="form.errors.terms"
                    />
                    <p class="text-caption text-medium-emphasis mt-2 mb-0">
                      بعد الحفظ: من صفحة العقد استخدم «طباعة / PDF» للحصول على نسخة بشعار المكتب وتنسيق رسمي.
                    </p>
                  </VCol>

                  <VCol cols="12">
                    <div class="premium-upload-area pa-8 rounded-xl border-dashed">
                      <div class="text-center mb-4">
                        <VIcon icon="tabler-cloud-upload" size="48" color="primary" class="mb-2" />
                        <div class="text-h6 font-weight-bold">
                          مرفقات العقد الرسمية <span class="text-caption font-weight-regular opacity-60">(اختياري)</span>
                        </div>
                        <p class="text-caption opacity-60">
                          يمكنك رفع عدة ملفات (PDF أو صور) بحد أقصى 10MB للملف — أو الحفظ بدون مرفقات والإضافة لاحقاً
                        </p>
                      </div>
                      <VFileInput
                        :model-value="form.attachments"
                        label="اسحب الملفات هنا أو اضغط للاختيار"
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
                      label="الحالة الأولية"
                      variant="outlined"
                      class="premium-input"
                      :error-messages="form.errors.status"
                    />
                  </VCol>
                </VRow>
              </template>

              <VDivider class="mb-8 opacity-10" />

              <!-- Footer Actions -->
              <div class="d-flex align-center justify-end gap-4">
                <VBtn
                  variant="tonal"
                  color="secondary"
                  size="large"
                  class="premium-btn px-8"
                  @click="router.visit('/work/contracts')"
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
                  حفظ وتسجيل العقد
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
  transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
  font: inherit;
  color: inherit;
}

.contract-purpose-card:hover {
  border-color: rgba(var(--v-theme-primary), 0.35);
  background: rgba(var(--v-theme-primary), 0.04);
}

.contract-purpose-card--active {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
  box-shadow: 0 4px 16px rgba(var(--v-theme-primary), 0.15);
}

.contract-purpose-card__icon {
  color: rgb(var(--v-theme-primary));
}

.contract-purpose-card__title {
  font-weight: 700;
  font-size: 0.95rem;
}

.contract-purpose-card__sub {
  font-size: 0.75rem;
  line-height: 1.35;
  color: rgba(var(--v-theme-on-surface), 0.62);
}
</style>
