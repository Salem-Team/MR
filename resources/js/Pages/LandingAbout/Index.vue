<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import SiteIconPicker from '@/components/site/SiteIconPicker.vue'
import { usePermission } from '@/composables/usePermission'
import { useBranding } from '@/composables/useBranding'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { ROUTES } from '@/routes/app-paths'

interface HighlightItem { icon: string; label: string }

interface SectionPayload {
  is_visible: boolean
  why_is_visible: boolean
  eyebrow: string
  title: string
  subtitle: string | null
  body: string | null
  cta_label: string | null
  cta_href: string | null
  visual_brand_label: string | null
  visual_tagline: string | null
  highlights: HighlightItem[]
  why_eyebrow: string
  why_title: string
  why_subtitle: string | null
  hero_title: string | null
  hero_subtitle: string | null
  hero_cta_primary_label: string | null
  hero_cta_primary_href: string | null
  hero_cta_secondary_label: string | null
  hero_cta_secondary_href: string | null
  services_eyebrow: string | null
  services_title: string | null
  services_subtitle: string | null
  services_cta_label: string | null
  process_eyebrow: string | null
  process_title: string | null
  process_subtitle: string | null
  cta_title: string | null
  cta_subtitle: string | null
  cta_button_label: string | null
  cta_button_href: string | null
  contact_eyebrow: string | null
  contact_title: string | null
  contact_subtitle: string | null
  contact_form_intro: string | null
  sticky_cta_text: string | null
  articles_eyebrow: string | null
}

interface ListItem {
  id: number
  icon: string
  title: string
  description: string | null
  sort_order: number
  is_active: boolean
}

const props = defineProps<{
  section: SectionPayload
  features: ListItem[]
  processSteps?: ListItem[]
  aboutTablesReady?: boolean
  processTablesReady?: boolean
}>()

definePage({ meta: { layout: 'default' } })

const { hasPermission } = usePermission()
const { displayName } = useBranding()
const page = usePage()
const activeTab = ref('hero')

const tablesReady = computed(() => props.aboutTablesReady !== false)
const processReady = computed(() => props.processTablesReady !== false)
const canEdit = computed(() => tablesReady.value && hasPermission('landing.about.edit'))

const defaultHighlights: HighlightItem[] = [
  { icon: 'tabler-award', label: 'خبرة عملية' },
  { icon: 'tabler-scale', label: 'امتثال ضريبي' },
  { icon: 'tabler-shield-lock', label: 'سرية تامة' },
]

const s = props.section

const sectionForm = useForm({
  is_visible: s?.is_visible ?? true,
  why_is_visible: s?.why_is_visible ?? true,
  eyebrow: s?.eyebrow ?? '',
  title: s?.title ?? '',
  subtitle: s?.subtitle ?? '',
  body: s?.body ?? '',
  cta_label: s?.cta_label ?? '',
  cta_href: s?.cta_href ?? '',
  visual_brand_label: s?.visual_brand_label ?? '',
  visual_tagline: s?.visual_tagline ?? '',
  highlights: (Array.isArray(s?.highlights) && s.highlights.length > 0
    ? s.highlights.map(h => ({ icon: h.icon || '', label: h.label || '' }))
    : [...defaultHighlights]) as HighlightItem[],
  why_eyebrow: s?.why_eyebrow ?? '',
  why_title: s?.why_title ?? '',
  why_subtitle: s?.why_subtitle ?? '',
  hero_title: s?.hero_title ?? '',
  hero_subtitle: s?.hero_subtitle ?? '',
  hero_cta_primary_label: s?.hero_cta_primary_label ?? '',
  hero_cta_primary_href: s?.hero_cta_primary_href ?? '',
  hero_cta_secondary_label: s?.hero_cta_secondary_label ?? '',
  hero_cta_secondary_href: s?.hero_cta_secondary_href ?? '',
  services_eyebrow: s?.services_eyebrow ?? '',
  services_title: s?.services_title ?? '',
  services_subtitle: s?.services_subtitle ?? '',
  services_cta_label: s?.services_cta_label ?? '',
  process_eyebrow: s?.process_eyebrow ?? '',
  process_title: s?.process_title ?? '',
  process_subtitle: s?.process_subtitle ?? '',
  cta_title: s?.cta_title ?? '',
  cta_subtitle: s?.cta_subtitle ?? '',
  cta_button_label: s?.cta_button_label ?? '',
  cta_button_href: s?.cta_button_href ?? '',
  contact_eyebrow: s?.contact_eyebrow ?? '',
  contact_title: s?.contact_title ?? '',
  contact_subtitle: s?.contact_subtitle ?? '',
  contact_form_intro: s?.contact_form_intro ?? '',
  sticky_cta_text: s?.sticky_cta_text ?? '',
  articles_eyebrow: s?.articles_eyebrow ?? '',
})

const flashSuccess = () => (page.props.flash as { success?: string })?.success
const flashError = () => (page.props.flash as { error?: string })?.error

function saveSection() {
  sectionForm.put(`${ROUTES.LANDING_ABOUT}/section`, { preserveScroll: true })
}

function addHighlight() {
  if (sectionForm.highlights.length >= 6)
    return
  sectionForm.highlights.push({ icon: 'tabler-circle-check', label: '' })
}

function removeHighlight(i: number) {
  sectionForm.highlights.splice(i, 1)
}

const tabs = [
  { value: 'hero', title: 'الهيرو', icon: 'tabler-layout-navbar', anchor: '/#hero' },
  { value: 'about', title: 'من نحن', icon: 'tabler-building-bank', anchor: '/#about' },
  { value: 'why', title: 'لماذا نحن', icon: 'tabler-sparkles', anchor: '/#why-us' },
  { value: 'services', title: 'الخدمات', icon: 'tabler-briefcase', anchor: '/#services' },
  { value: 'process', title: 'المنهجية', icon: 'tabler-list-check', anchor: '/#process' },
  { value: 'cta', title: 'CTA والتواصل', icon: 'tabler-message-circle', anchor: '/#contact' },
]

const activeTabMeta = computed(() => tabs.find(t => t.value === activeTab.value) || tabs[0])

const previewHighlights = computed(() =>
  sectionForm.highlights.filter(h => (h.label || '').trim() !== ''),
)
</script>

<template>
  <Head title="محتوى الصفحة الرئيسية — اللاندينغ" />
  <div dir="rtl" class="lca">
    <VAlert v-if="flashSuccess()" type="success" variant="tonal" class="mb-4" closable>
      {{ flashSuccess() }}
    </VAlert>
    <VAlert v-if="flashError()" type="error" variant="tonal" class="mb-4" closable>
      {{ flashError() }}
    </VAlert>
    <VAlert v-if="!tablesReady" type="warning" variant="tonal" prominent class="mb-4">
      <div class="text-body-2">
        <strong>قاعدة البيانات غير مهيأة.</strong>
        نفّذ <code class="mx-1">php artisan migrate</code>
        ثم <code class="mx-1">php artisan db:seed --class=SiteContentSeeder</code>
      </div>
    </VAlert>

    <!-- Hero header matching brand -->
    <header class="lca-hero mb-6">
      <div class="lca-hero__glow" aria-hidden="true" />
      <div class="lca-hero__inner">
        <div class="lca-hero__copy">
          <p class="lca-hero__eyebrow">
            <VIcon icon="tabler-palette" size="16" />
            إدارة محتوى الموقع
          </p>
          <h1 class="lca-hero__title">
            محتوى الصفحة الرئيسية
          </h1>
          <p class="lca-hero__sub">
            عدّل النصوص والأيقونات بنفس روح تصميم الموقع — مع معاينة حية قبل الحفظ
          </p>
        </div>
        <div class="lca-hero__actions">
          <VBtn
            variant="flat"
            color="white"
            class="lca-hero__btn-light"
            prepend-icon="tabler-external-link"
            min-height="44"
            :href="activeTabMeta.anchor"
            target="_blank"
            rel="noopener"
          >
            معاينة القسم
          </VBtn>
          <VBtn
            v-if="hasPermission('landing.about.edit')"
            color="primary"
            class="lca-hero__btn-primary"
            min-height="44"
            :loading="sectionForm.processing"
            :disabled="!tablesReady"
            prepend-icon="tabler-device-floppy"
            @click="saveSection"
          >
            حفظ التعديلات
          </VBtn>
        </div>
      </div>
    </header>

    <form @submit.prevent="saveSection">
      <div class="lca-shell mb-6">
        <nav class="lca-tabs" aria-label="أقسام المحتوى">
          <button
            v-for="t in tabs"
            :key="t.value"
            type="button"
            class="lca-tabs__item"
            :class="{ 'lca-tabs__item--active': activeTab === t.value }"
            @click="activeTab = t.value"
          >
            <span class="lca-tabs__icon"><VIcon :icon="t.icon" size="18" /></span>
            <span>{{ t.title }}</span>
          </button>
        </nav>

        <div class="lca-body">
          <!-- HERO -->
          <div v-show="activeTab === 'hero'" class="lca-grid">
            <div class="lca-fields">
              <div class="lca-section-label">نصوص الهيرو</div>
              <AppTextField v-model="sectionForm.hero_title" label="العنوان الرئيسي" density="comfortable" maxlength="200" show-counter :disabled="!canEdit" :error-messages="sectionForm.errors.hero_title" />
              <AppTextarea v-model="sectionForm.hero_subtitle" label="الوصف الداعم" density="comfortable" rows="2" auto-grow maxlength="500" :disabled="!canEdit" />
              <div class="lca-row">
                <AppTextField v-model="sectionForm.hero_cta_primary_label" label="نص الزر الأساسي" density="comfortable" maxlength="120" :disabled="!canEdit" />
                <AppTextField v-model="sectionForm.hero_cta_primary_href" label="رابط الزر الأساسي" density="comfortable" maxlength="255" :disabled="!canEdit" />
              </div>
              <div class="lca-row">
                <AppTextField v-model="sectionForm.hero_cta_secondary_label" label="نص الزر الثانوي" density="comfortable" maxlength="120" :disabled="!canEdit" />
                <AppTextField v-model="sectionForm.hero_cta_secondary_href" label="رابط الزر الثانوي" density="comfortable" maxlength="255" :disabled="!canEdit" />
              </div>
              <AppTextField v-model="sectionForm.sticky_cta_text" label="نص الشريط السفلي الثابت" density="comfortable" maxlength="200" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.articles_eyebrow" label="شارة قسم المقالات" density="comfortable" maxlength="120" :disabled="!canEdit" />
            </div>
            <aside class="lca-preview">
              <div class="lca-preview__label">معاينة الهيرو</div>
              <div class="lca-preview-hero" data-on-dark>
                <p class="lca-preview-hero__brand">{{ sectionForm.visual_brand_label || displayName }}</p>
                <h2 class="lca-preview-hero__title">{{ sectionForm.hero_title || 'عنوان الهيرو' }}</h2>
                <p class="lca-preview-hero__sub">{{ sectionForm.hero_subtitle || 'وصف الهيرو يظهر هنا' }}</p>
                <div class="lca-preview-hero__btns">
                  <span class="lca-preview-hero__btn lca-preview-hero__btn--primary">{{ sectionForm.hero_cta_primary_label || 'الزر الأساسي' }}</span>
                  <span class="lca-preview-hero__btn">{{ sectionForm.hero_cta_secondary_label || 'الزر الثانوي' }}</span>
                </div>
              </div>
            </aside>
          </div>

          <!-- ABOUT -->
          <div v-show="activeTab === 'about'" class="lca-grid">
            <div class="lca-fields">
              <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-1">
                <div class="lca-section-label mb-0">قسم من نحن</div>
                <VSwitch v-model="sectionForm.is_visible" label="ظاهر على الموقع" color="primary" inset density="compact" hide-details :disabled="!canEdit" />
              </div>
              <AppTextField v-model="sectionForm.eyebrow" label="الشارة الصغيرة" density="comfortable" maxlength="120" :disabled="!canEdit" :error-messages="sectionForm.errors.eyebrow" />
              <AppTextField v-model="sectionForm.title" label="العنوان الرئيسي" density="comfortable" maxlength="200" :disabled="!canEdit" :error-messages="sectionForm.errors.title" />
              <AppTextField v-model="sectionForm.subtitle" label="العنوان الفرعي" density="comfortable" maxlength="300" :disabled="!canEdit" />
              <AppTextarea v-model="sectionForm.body" label="النص التعريفي" density="comfortable" rows="4" auto-grow maxlength="5000" :disabled="!canEdit" />
              <div class="lca-row">
                <AppTextField v-model="sectionForm.cta_label" label="نص زر الدعوة" density="comfortable" maxlength="120" :disabled="!canEdit" />
                <AppTextField v-model="sectionForm.cta_href" label="رابط الزر" density="comfortable" maxlength="255" :disabled="!canEdit" />
              </div>
              <AppTextField v-model="sectionForm.visual_brand_label" label="اسم العلامة في اللوحة البصرية" density="comfortable" maxlength="120" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.visual_tagline" label="سطر اللوحة البصرية" density="comfortable" maxlength="160" :disabled="!canEdit" />

              <div class="lca-section-label mt-2">نقاط تمييز بأيقونات</div>
              <p class="lca-help">اختر أيقونة احترافية لكل نقطة — تظهر بنفس أسلوب الموقع.</p>
              <div
                v-for="(row, i) in sectionForm.highlights"
                :key="i"
                class="lca-highlight-card"
              >
                <SiteIconPicker
                  v-model="row.icon"
                  compact
                  label="الأيقونة"
                  :disabled="!canEdit"
                  default-icon="tabler-circle-check"
                />
                <AppTextField v-model="row.label" label="نص النقطة" density="comfortable" maxlength="120" :disabled="!canEdit" hide-details class="flex-grow-1" />
                <VBtn icon variant="text" color="error" :disabled="!canEdit" @click="removeHighlight(i)">
                  <VIcon icon="tabler-trash" />
                </VBtn>
              </div>
              <VBtn variant="tonal" color="primary" :disabled="!canEdit || sectionForm.highlights.length >= 6" @click="addHighlight">
                <VIcon icon="tabler-plus" start /> إضافة نقطة تمييز
              </VBtn>
            </div>
            <aside class="lca-preview">
              <div class="lca-preview__label">معاينة من نحن</div>
              <div class="lca-preview-about">
                <div class="lca-preview-about__content">
                  <span class="lca-preview-about__eyebrow">{{ sectionForm.eyebrow || 'عن المكتب' }}</span>
                  <h3>{{ sectionForm.title || 'من نحن' }}</h3>
                  <p class="lca-preview-about__sub">{{ sectionForm.subtitle || 'العنوان الفرعي' }}</p>
                  <p class="lca-preview-about__body">{{ sectionForm.body || 'النص التعريفي يظهر هنا…' }}</p>
                  <div class="lca-preview-about__chips">
                    <span
                      v-for="(h, hi) in previewHighlights"
                      :key="hi"
                      class="lca-preview-about__chip"
                    >
                      <VIcon :icon="h.icon || 'tabler-circle-check'" size="16" />
                      {{ h.label }}
                    </span>
                  </div>
                </div>
                <div class="lca-preview-about__panel" data-on-dark>
                  <VIcon icon="tabler-building-bank" size="28" />
                  <strong>{{ sectionForm.visual_brand_label || displayName }}</strong>
                  <small>{{ sectionForm.visual_tagline || 'إدارة أعمال · خدمات · استشارات' }}</small>
                </div>
              </div>
            </aside>
          </div>

          <!-- WHY -->
          <div v-show="activeTab === 'why'" class="lca-grid lca-grid--single">
            <div class="lca-fields">
              <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                <div class="lca-section-label mb-0">عناوين لماذا نحن</div>
                <VSwitch v-model="sectionForm.why_is_visible" label="ظاهر على الموقع" color="primary" inset density="compact" hide-details :disabled="!canEdit" />
              </div>
              <AppTextField v-model="sectionForm.why_eyebrow" label="الشارة" density="comfortable" maxlength="120" :disabled="!canEdit" :error-messages="sectionForm.errors.why_eyebrow" />
              <AppTextField v-model="sectionForm.why_title" label="العنوان" density="comfortable" maxlength="200" :disabled="!canEdit" :error-messages="sectionForm.errors.why_title" />
              <AppTextField v-model="sectionForm.why_subtitle" label="الوصف" density="comfortable" maxlength="400" :disabled="!canEdit" />
              <VAlert type="info" variant="tonal" density="compact" class="mt-1">
                بطاقات الميزات مع الأيقونات تُدار من الشبكة بالأسفل — اضغط «إضافة ميزة» لاختيار أيقونة من المكتبة الكاملة.
              </VAlert>
            </div>
          </div>

          <!-- SERVICES -->
          <div v-show="activeTab === 'services'" class="lca-grid lca-grid--single">
            <div class="lca-fields">
              <div class="lca-section-label">عناوين قسم الخدمات</div>
              <VAlert type="info" variant="tonal" density="compact">
                قائمة الخدمات نفسها من
                <Link :href="ROUTES.SITE_SERVICES" class="text-primary font-weight-bold">إدارة خدمات الموقع</Link>
                (مع اختيار أيقونة لكل خدمة).
              </VAlert>
              <AppTextField v-model="sectionForm.services_eyebrow" label="الشارة" density="comfortable" maxlength="120" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.services_title" label="العنوان" density="comfortable" maxlength="200" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.services_subtitle" label="الوصف" density="comfortable" maxlength="400" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.services_cta_label" label="نص زر أسفل القسم" density="comfortable" maxlength="120" :disabled="!canEdit" />
            </div>
          </div>

          <!-- PROCESS -->
          <div v-show="activeTab === 'process'" class="lca-grid lca-grid--single">
            <div class="lca-fields">
              <div class="lca-section-label">عناوين المنهجية</div>
              <AppTextField v-model="sectionForm.process_eyebrow" label="الشارة" density="comfortable" maxlength="120" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.process_title" label="العنوان" density="comfortable" maxlength="200" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.process_subtitle" label="الوصف" density="comfortable" maxlength="400" :disabled="!canEdit" />
              <VAlert type="info" variant="tonal" density="compact">
                خطوات العمل بأيقوناتها تُدار من الشبكة بالأسفل.
              </VAlert>
            </div>
          </div>

          <!-- CTA -->
          <div v-show="activeTab === 'cta'" class="lca-grid">
            <div class="lca-fields">
              <div class="lca-section-label">شريط الدعوة (CTA)</div>
              <AppTextField v-model="sectionForm.cta_title" label="عنوان الشريط" density="comfortable" maxlength="200" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.cta_subtitle" label="وصف الشريط" density="comfortable" maxlength="400" :disabled="!canEdit" />
              <div class="lca-row">
                <AppTextField v-model="sectionForm.cta_button_label" label="نص الزر" density="comfortable" maxlength="120" :disabled="!canEdit" />
                <AppTextField v-model="sectionForm.cta_button_href" label="رابط الزر" density="comfortable" maxlength="255" :disabled="!canEdit" />
              </div>
              <div class="lca-section-label mt-2">قسم التواصل</div>
              <AppTextField v-model="sectionForm.contact_eyebrow" label="الشارة" density="comfortable" maxlength="120" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.contact_title" label="العنوان" density="comfortable" maxlength="200" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.contact_subtitle" label="الوصف" density="comfortable" maxlength="400" :disabled="!canEdit" />
              <AppTextField v-model="sectionForm.contact_form_intro" label="مقدمة النموذج" density="comfortable" maxlength="300" :disabled="!canEdit" />
            </div>
            <aside class="lca-preview">
              <div class="lca-preview__label">معاينة CTA</div>
              <div class="lca-preview-cta" data-on-dark>
                <h3>{{ sectionForm.cta_title || 'عنوان الدعوة' }}</h3>
                <p>{{ sectionForm.cta_subtitle || 'وصف الدعوة يظهر هنا' }}</p>
                <span>{{ sectionForm.cta_button_label || 'الزر' }}</span>
              </div>
            </aside>
          </div>
        </div>

        <footer class="lca-footer">
          <VBtn
            v-if="hasPermission('landing.about.edit')"
            type="submit"
            color="primary"
            min-height="44"
            :loading="sectionForm.processing"
            :disabled="!tablesReady"
            prepend-icon="tabler-device-floppy"
          >
            حفظ النصوص
          </VBtn>
        </footer>
      </div>
    </form>

    <!-- Features as visual cards -->
    <section class="lca-block mb-6">
      <div class="lca-block__head">
        <div>
          <h2 class="lca-block__title">
            <VIcon icon="tabler-sparkles" size="22" class="me-1" />
            بطاقات لماذا نحن
          </h2>
          <p class="lca-block__sub">كل بطاقة بأيقونة احترافية تظهر على الموقع</p>
        </div>
        <VBtn
          v-if="hasPermission('landing.about.create')"
          color="primary"
          prepend-icon="tabler-plus"
          min-height="44"
          @click="router.visit(`${ROUTES.LANDING_ABOUT}/features/create`)"
        >
          إضافة ميزة
        </VBtn>
      </div>

      <div v-if="!props.features?.length" class="pa-2">
        <DsEmptyState compact title="لا توجد ميزات" description="أضف بطاقة مع أيقونة من المكتبة الاحترافية." icon="tabler-sparkles" />
      </div>
      <div v-else class="lca-cards">
        <article v-for="f in props.features" :key="f.id" class="lca-card">
          <div class="lca-card__icon">
            <VIcon :icon="f.icon || 'tabler-award'" size="26" />
          </div>
          <div class="lca-card__body">
            <div class="d-flex align-center gap-2 flex-wrap">
              <h3 class="lca-card__title">{{ f.title }}</h3>
              <VChip :color="f.is_active ? 'success' : 'secondary'" size="x-small" variant="tonal">
                {{ f.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </div>
            <p class="lca-card__desc">{{ f.description || '—' }}</p>
            <span class="lca-card__meta">ترتيب {{ f.sort_order }}</span>
          </div>
          <AppCrudActions
            :edit-url="`${ROUTES.LANDING_ABOUT}/features/${f.id}/edit`"
            :delete-url="`${ROUTES.LANDING_ABOUT}/features/${f.id}`"
            permission-edit="landing.about.edit"
            permission-delete="landing.about.delete"
            delete-confirm-message="حذف هذه الميزة؟"
            size="small"
          />
        </article>
      </div>
    </section>

    <!-- Process steps -->
    <section class="lca-block">
      <div class="lca-block__head">
        <div>
          <h2 class="lca-block__title">
            <VIcon icon="tabler-list-check" size="22" class="me-1" />
            خطوات العمل
          </h2>
          <p class="lca-block__sub">أيقونة + عنوان + وصف لكل خطوة في المنهجية</p>
        </div>
        <VBtn
          v-if="hasPermission('landing.about.create') && processReady"
          color="primary"
          prepend-icon="tabler-plus"
          min-height="44"
          @click="router.visit(`${ROUTES.LANDING_ABOUT}/process/create`)"
        >
          إضافة خطوة
        </VBtn>
      </div>

      <div v-if="!props.processSteps?.length" class="pa-2">
        <DsEmptyState compact title="لا توجد خطوات" description="أضف خطوات المنهجية بأيقونات احترافية." icon="tabler-list-check" />
      </div>
      <div v-else class="lca-cards">
        <article v-for="(p, idx) in props.processSteps" :key="p.id" class="lca-card">
          <div class="lca-card__step">{{ String(idx + 1).padStart(2, '0') }}</div>
          <div class="lca-card__icon">
            <VIcon :icon="p.icon || 'tabler-circle-check'" size="26" />
          </div>
          <div class="lca-card__body">
            <div class="d-flex align-center gap-2 flex-wrap">
              <h3 class="lca-card__title">{{ p.title }}</h3>
              <VChip :color="p.is_active ? 'success' : 'secondary'" size="x-small" variant="tonal">
                {{ p.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </div>
            <p class="lca-card__desc">{{ p.description || '—' }}</p>
            <span class="lca-card__meta">ترتيب {{ p.sort_order }}</span>
          </div>
          <AppCrudActions
            :edit-url="`${ROUTES.LANDING_ABOUT}/process/${p.id}/edit`"
            :delete-url="`${ROUTES.LANDING_ABOUT}/process/${p.id}`"
            permission-edit="landing.about.edit"
            permission-delete="landing.about.delete"
            delete-confirm-message="حذف هذه الخطوة؟"
            size="small"
          />
        </article>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss">
.lca {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 32px;
  box-sizing: border-box;
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
}

.lca-hero {
  position: relative;
  overflow: hidden;
  border-radius: 22px;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary) 45%, var(--brand-primary) 100%);
  color: #fff;
  box-shadow: 0 22px 48px rgba(var(--brand-secondary-rgb), 0.28);
}

.lca-hero__glow {
  position: absolute;
  inset: auto -20% -40% 30%;
  height: 70%;
  background: radial-gradient(circle, rgba(255, 255, 255, 0.22), transparent 60%);
  pointer-events: none;
}

.lca-hero__inner {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 1.25rem;
  flex-wrap: wrap;
  padding: 1.6rem 1.5rem 1.5rem;
}

.lca-hero__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  margin: 0 0 0.55rem;
  font-size: 0.78rem;
  font-weight: 700;
  opacity: 0.85;
}

.lca-hero__title {
  margin: 0 0 0.45rem;
  font-size: clamp(1.35rem, 2.4vw, 1.85rem);
  font-weight: 800;
  letter-spacing: -0.02em;
}

.lca-hero__sub {
  margin: 0;
  max-width: 40rem;
  font-size: 0.92rem;
  line-height: 1.7;
  color: rgba(255, 255, 255, 0.78);
}

.lca-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.55rem;
}

.lca-hero__btn-light {
  color: var(--brand-secondary) !important;
  font-weight: 700;
}

.lca-hero__btn-primary {
  background: rgba(255, 255, 255, 0.16) !important;
  border: 1px solid rgba(255, 255, 255, 0.28);
  font-weight: 700;
}

.lca-shell {
  border-radius: 20px;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.08);
  background: #fff;
  box-shadow: 0 12px 32px rgba(15, 23, 42, 0.05);
  overflow: hidden;
}

.lca-tabs {
  display: flex;
  gap: 0.25rem;
  overflow-x: auto;
  padding: 0.65rem 0.75rem;
  background: linear-gradient(180deg, rgba(var(--brand-primary-rgb), 0.05), transparent);
  border-bottom: 1px solid rgba(var(--brand-secondary-rgb), 0.06);
}

.lca-tabs__item {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  white-space: nowrap;
  border: 0;
  background: transparent;
  color: rgba(var(--brand-secondary-rgb), 0.62);
  font-weight: 700;
  font-size: 0.84rem;
  padding: 0.55rem 0.85rem;
  border-radius: 12px;
  cursor: pointer;
  transition: all 0.2s ease;

  &:hover {
    background: rgba(var(--brand-primary-rgb), 0.08);
    color: var(--brand-secondary);
  }

  &--active {
    background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));
    color: #fff;
    box-shadow: 0 8px 18px rgba(var(--brand-primary-rgb), 0.28);
  }
}

.lca-tabs__icon {
  display: inline-flex;
}

.lca-body {
  padding: 1.25rem 1.25rem 0.5rem;
}

.lca-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(260px, 0.85fr);
  gap: 1.25rem;
  align-items: start;

  &--single {
    grid-template-columns: 1fr;
    max-width: 720px;
  }
}

.lca-fields {
  display: flex;
  flex-direction: column;
  gap: 0.9rem;
}

.lca-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
}

.lca-section-label {
  font-size: 0.78rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  color: var(--brand-primary);
  text-transform: uppercase;
  margin-bottom: 0.15rem;
}

.lca-help {
  margin: -0.35rem 0 0;
  font-size: 0.8125rem;
  color: rgba(var(--brand-secondary-rgb), 0.55);
}

.lca-highlight-card {
  display: grid;
  grid-template-columns: minmax(160px, 220px) 1fr auto;
  gap: 0.65rem;
  align-items: center;
  padding: 0.75rem;
  border-radius: 16px;
  border: 1px solid rgba(var(--brand-primary-rgb), 0.12);
  background: rgba(var(--brand-primary-rgb), 0.03);
}

.lca-preview {
  position: sticky;
  top: 88px;
}

.lca-preview__label {
  font-size: 0.75rem;
  font-weight: 800;
  color: rgba(var(--brand-secondary-rgb), 0.5);
  margin-bottom: 0.55rem;
}

.lca-preview-hero {
  border-radius: 18px;
  padding: 1.35rem 1.2rem;
  min-height: 220px;
  background:
    linear-gradient(160deg, rgba(7, 26, 69, 0.92), rgba(var(--brand-primary-rgb), 0.78)),
    var(--brand-secondary);
  color: #fff;
  box-shadow: 0 16px 36px rgba(var(--brand-secondary-rgb), 0.22);
}

.lca-preview-hero__brand {
  margin: 0 0 0.65rem;
  font-weight: 800;
  font-size: 0.95rem;
  opacity: 0.9;
}

.lca-preview-hero__title {
  margin: 0 0 0.55rem;
  font-size: 1.25rem;
  font-weight: 800;
  line-height: 1.4;
  color: #fff;
}

.lca-preview-hero__sub {
  margin: 0 0 1rem;
  font-size: 0.85rem;
  line-height: 1.7;
  opacity: 0.82;
}

.lca-preview-hero__btns {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}

.lca-preview-hero__btn {
  display: inline-flex;
  align-items: center;
  padding: 0.45rem 0.8rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 700;
  border: 1px solid rgba(255, 255, 255, 0.35);
  background: rgba(255, 255, 255, 0.08);

  &--primary {
    background: #fff;
    color: var(--brand-secondary);
    border-color: #fff;
  }
}

.lca-preview-about {
  display: grid;
  gap: 0.85rem;
}

.lca-preview-about__content {
  border-radius: 16px;
  padding: 1.1rem;
  background: var(--brand-surface-warm, #f7f9fc);
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.06);

  h3 {
    margin: 0.35rem 0;
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--brand-secondary);
  }
}

.lca-preview-about__eyebrow {
  display: inline-flex;
  padding: 0.25rem 0.55rem;
  border-radius: 999px;
  background: rgba(var(--brand-primary-rgb), 0.1);
  color: var(--brand-primary);
  font-size: 0.72rem;
  font-weight: 800;
}

.lca-preview-about__sub {
  margin: 0 0 0.55rem;
  color: rgba(var(--brand-secondary-rgb), 0.7);
  font-weight: 600;
  font-size: 0.875rem;
}

.lca-preview-about__body {
  margin: 0;
  font-size: 0.84rem;
  line-height: 1.75;
  color: rgba(var(--brand-secondary-rgb), 0.75);
}

.lca-preview-about__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-top: 0.85rem;
}

.lca-preview-about__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.35rem 0.55rem;
  border-radius: 10px;
  background: #fff;
  border: 1px solid rgba(var(--brand-primary-rgb), 0.12);
  font-size: 0.72rem;
  font-weight: 700;
  color: var(--brand-secondary);
}

.lca-preview-about__panel {
  border-radius: 16px;
  padding: 1.25rem 1rem;
  text-align: center;
  color: #fff;
  background: linear-gradient(155deg, var(--brand-secondary), var(--brand-primary));
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.35rem;
  box-shadow: 0 14px 30px rgba(var(--brand-secondary-rgb), 0.2);

  strong {
    font-size: 1rem;
  }

  small {
    opacity: 0.8;
    font-size: 0.75rem;
  }
}

.lca-preview-cta {
  border-radius: 16px;
  padding: 1.35rem 1.15rem;
  background: linear-gradient(145deg, var(--brand-secondary), var(--brand-primary));
  color: #fff;
  text-align: center;
  box-shadow: 0 14px 30px rgba(var(--brand-secondary-rgb), 0.2);

  h3 {
    margin: 0 0 0.45rem;
    font-size: 1.05rem;
    font-weight: 800;
    color: #fff;
  }

  p {
    margin: 0 0 1rem;
    font-size: 0.84rem;
    opacity: 0.82;
    line-height: 1.6;
  }

  span {
    display: inline-flex;
    padding: 0.5rem 1rem;
    border-radius: 999px;
    background: #fff;
    color: var(--brand-secondary);
    font-weight: 800;
    font-size: 0.8rem;
  }
}

.lca-footer {
  display: flex;
  justify-content: flex-end;
  padding: 1rem 1.25rem 1.25rem;
  border-top: 1px solid rgba(var(--brand-secondary-rgb), 0.06);
  background: rgba(var(--brand-primary-rgb), 0.02);
}

.lca-block {
  border-radius: 20px;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.08);
  background: #fff;
  box-shadow: 0 10px 28px rgba(15, 23, 42, 0.04);
  padding: 1.1rem 1.15rem 1.25rem;
}

.lca-block__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  margin-bottom: 1rem;
}

.lca-block__title {
  margin: 0;
  font-size: 1.1rem;
  font-weight: 800;
  color: var(--brand-secondary);
  display: flex;
  align-items: center;
}

.lca-block__sub {
  margin: 0.25rem 0 0;
  font-size: 0.8125rem;
  color: rgba(var(--brand-secondary-rgb), 0.55);
}

.lca-cards {
  display: grid;
  gap: 0.75rem;
}

.lca-card {
  display: grid;
  grid-template-columns: auto auto 1fr auto;
  gap: 0.85rem;
  align-items: center;
  padding: 0.95rem 1rem;
  border-radius: 16px;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.07);
  background: linear-gradient(145deg, rgba(var(--brand-primary-rgb), 0.03), #fff);
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-1px);
    box-shadow: 0 10px 24px rgba(var(--brand-secondary-rgb), 0.07);
  }
}

.lca-card__step {
  font-weight: 800;
  font-size: 0.9rem;
  color: rgba(var(--brand-primary-rgb), 0.55);
  min-width: 1.6rem;
}

.lca-card__icon {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--brand-primary);
  background: linear-gradient(145deg, rgba(var(--brand-primary-rgb), 0.14), rgba(var(--brand-secondary-rgb), 0.08));
  border: 1px solid rgba(var(--brand-primary-rgb), 0.12);
}

.lca-card__title {
  margin: 0;
  font-size: 0.98rem;
  font-weight: 800;
  color: var(--brand-secondary);
}

.lca-card__desc {
  margin: 0.25rem 0 0;
  font-size: 0.84rem;
  line-height: 1.55;
  color: rgba(var(--brand-secondary-rgb), 0.65);
}

.lca-card__meta {
  display: inline-block;
  margin-top: 0.35rem;
  font-size: 0.72rem;
  color: rgba(var(--brand-secondary-rgb), 0.4);
  font-weight: 600;
}

@media (max-width: 1024px) {
  .lca-grid {
    grid-template-columns: 1fr;
  }
  .lca-preview {
    position: static;
  }
}

@media (max-width: 700px) {
  .lca {
    padding: 2px 10px 24px;
  }
  .lca-row,
  .lca-highlight-card,
  .lca-card {
    grid-template-columns: 1fr;
  }
  .lca-card {
    text-align: start;
  }
}
</style>
