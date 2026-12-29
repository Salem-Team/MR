<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import OfferSectionsEditor from '@/components/finance/OfferSectionsEditor.vue'
import PriceQuoteLineEditor from '@/components/finance/PriceQuoteLineEditor.vue'
import { useBranding } from '@/composables/useBranding'

const props = withDefaults(defineProps<{
  title: string
  is3d: boolean
  showOffer: boolean
  submitLabel: string
  clients?: Array<{ id: number; name: string }>
  sectionPerms: { add: boolean; edit: boolean; delete: boolean }
  legacyMode?: boolean
}>(), { legacyMode: false })

const emit = defineEmits<{ submit: [preview: boolean]; back: [] }>()
const form = defineModel<any>('form', { required: true })
const sectionDefs = defineModel<Array<{ key: string; title: string; default_lines: string }>>('sectionDefs', { required: true })

const page = usePage()
const { branding } = useBranding()

// صور الاستوديو لا تظهر عند المستأجرين (مثل قالب طباعة عرض 3D)
const showImages = computed(() => props.is3d && !(page.props as any).tenant_modules)

const offerBoxes = [
  { key: 'works_3d', title: 'أعمال التصميمات ثلاثية الأبعاد (3D)', icon: 'tabler-cube' },
  { key: 'works_interior', title: 'أعمال التصميم الداخلي', icon: 'tabler-armchair' },
  { key: 'scope', title: 'نطاق الأعمال', icon: 'tabler-helmet' },
  { key: 'payment', title: 'طريقة السداد', icon: 'tabler-credit-card' },
]

const tabs = computed(() => [
  { id: 'basics', title: 'البيانات الأساسية' },
  { id: 'items', title: 'البنود التفصيلية' },
  ...(props.showOffer ? [{ id: 'offer', title: 'بيانات العرض الفني' }] : []),
  { id: 'review', title: 'مراجعة / حفظ' },
])

const root = ref<HTMLElement>()
const activeTab = ref('basics')
function goTo(id: string) {
  activeTab.value = id
  root.value?.querySelector(`[data-section="${id}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function saveDraft() {
  form.value.status = 'draft'
  emit('submit', false)
}
</script>

<template>
  <div ref="root" class="premium-page-container pq-form" :class="{ 'pq-form--3d': is3d }" dir="rtl">
    <header v-if="is3d" class="pq-hero">
      <div class="pq-hero__main">
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="emit('back')">
          رجوع
        </VBtn>
        <div class="pq-hero__title">
          <span class="pq-hero__cube"><VIcon icon="tabler-cube" size="30" /></span>
          <div>
            <h1>{{ title }}</h1>
            <p>بيانات العقد والعرض الفني للتصميم ثلاثي الأبعاد</p>
          </div>
        </div>
      </div>
      <img class="pq-hero__logo" :src="branding.logoDarkUrl" :alt="branding.displayName">
      <img v-if="showImages" class="pq-hero__photo" src="/images/inspection/photo.jpg" alt="">
    </header>
    <AppPageHeader v-else :title="title" icon="tabler-file-text">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="emit('back')">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <slot name="alert" />

    <nav class="pq-tabs" aria-label="أقسام النموذج">
      <button
        v-for="(t, i) in tabs"
        :key="t.id"
        type="button"
        class="pq-tab"
        :class="{ 'pq-tab--active': activeTab === t.id }"
        @click="goTo(t.id)"
      >
        <span class="pq-tab__num">{{ i + 1 }}</span>{{ t.title }}
      </button>
    </nav>

    <VForm @submit.prevent="emit('submit', false)">
      <FormFeedbackSummary :inertia-form="form" />

      <section class="pq-card" data-section="basics">
        <h3 class="pq-card__head">
          <VIcon icon="tabler-info-circle" />المعلومات الأساسية
        </h3>
        <div class="pq-card__body" :class="{ 'pq-basics--art': showImages }">
          <img v-if="showImages" class="pq-basics__art" src="/images/inspection/plan.jpg" alt="">
          <VRow>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="form.client_id"
                :items="clients?.map(c => ({ title: c.name, value: c.id })) || []"
                label="العميل *"
                placeholder="اختر العميل"
                :error-messages="form.errors.client_id"
              />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker v-model="form.quote_date" label="تاريخ العرض *" :error-messages="form.errors.quote_date" />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker v-model="form.expiry_date" label="صالح حتى" />
            </VCol>
            <VCol cols="12" sm="6">
              <AppTextField v-model="form.currency" label="العملة *" />
            </VCol>
            <VCol cols="12" sm="6">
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
              <AppTextarea v-model="form.description" label="وصف عام للعرض" rows="2" auto-grow />
            </VCol>
          </VRow>
        </div>
      </section>

      <section class="pq-card" data-section="items">
        <h3 class="pq-card__head">
          <VIcon icon="tabler-stack-2" />جدول البنود التفصيلي
        </h3>
        <div class="pq-card__body">
          <p class="text-body-2 text-medium-emphasis mb-4">
            أضف صفوفاً وأعمدة حسب الحاجة. أعمدة الكمية وسعر الوحدة والمبلغ محمية لحساب الإجمالي.
          </p>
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
        </div>
      </section>

      <section v-if="showOffer" class="pq-card" data-section="offer">
        <h3 class="pq-card__head">
          <VIcon icon="tabler-cube" />بيانات العرض الفني
        </h3>
        <div class="pq-card__body">
          <div class="pq-offer-top">
            <VRow>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.subtitle" label="العنوان الفرعي" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.project" label="المشروع" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.city" label="المدينة" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.owner" label="المالك" placeholder="الافتراضي: اسم العميل" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.area" label="مساحة الوحدة (م²)" />
              </VCol>
              <VCol cols="12" sm="6">
                <AppTextField v-model="form.offer.duration" label="مدة التنفيذ" />
              </VCol>
            </VRow>
            <figure v-if="showImages" class="pq-offer-top__photo">
              <img src="/images/inspection/photo.jpg" alt="">
              <figcaption>3D</figcaption>
            </figure>
          </div>
          <div class="pq-grid mt-4">
            <section v-for="b in offerBoxes" :key="b.key" class="pq-box">
              <h4 class="pq-box__head">
                <VIcon :icon="b.icon" />{{ b.title }}
              </h4>
              <AppTextarea v-model="form.offer[b.key]" :aria-label="b.title" hint="كل سطر بند" persistent-hint rows="5" auto-grow />
            </section>
          </div>
          <OfferSectionsEditor v-model="form.offer.sections" v-model:defs="sectionDefs" :perms="sectionPerms" class="mt-4" />
          <AppTextarea v-model="form.offer.closing" label="ختام العرض" placeholder="فارغ = النص الافتراضي" hint="يظهر في آخر العرض المطبوع" persistent-hint rows="2" auto-grow class="mt-4" />
        </div>
      </section>

      <section class="pq-card" data-section="review">
        <h3 class="pq-card__head">
          <VIcon icon="tabler-checklist" />مراجعة / حفظ
        </h3>
        <div class="pq-card__body">
          <AppTextarea v-model="form.notes" label="ملاحظات (كل سطر بند)" rows="3" auto-grow />
          <div v-if="form.hasErrors" class="text-error text-caption mt-2">
            {{ form.errors.columns || form.errors.items || form.errors.tax_mode || '' }}
          </div>
          <div class="pq-actions">
            <VBtn type="submit" color="primary" variant="flat" size="large" class="premium-btn px-10 pq-actions__main" prepend-icon="tabler-device-floppy" :loading="form.processing">
              {{ submitLabel }}
            </VBtn>
            <VBtn variant="outlined" color="secondary" size="large" class="premium-btn" type="button" prepend-icon="tabler-eye" :disabled="form.processing" @click="emit('submit', true)">
              معاينة العرض
            </VBtn>
            <VBtn v-if="form.status === 'draft'" variant="outlined" color="secondary" size="large" class="premium-btn" type="button" prepend-icon="tabler-file-pencil" :disabled="form.processing" @click="saveDraft">
              حفظ كمسودة
            </VBtn>
            <VBtn variant="text" color="secondary" size="large" class="premium-btn" type="button" @click="emit('back')">
              إلغاء
            </VBtn>
          </div>
        </div>
      </section>
    </VForm>
  </div>
</template>

<style lang="scss" scoped src="../../Pages/Finance/PriceQuotes/premium-form.scss"></style>
