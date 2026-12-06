<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { computed, onMounted, ref, watch } from 'vue'
import PublicSiteNavbar from '@/components/public/PublicSiteNavbar.vue'
import PublicSiteFooter from '@/components/public/PublicSiteFooter.vue'

definePage({ meta: { layout: 'blank', public: true, hideBlankFooter: true } })


const { displayName, logoUrl, branding } = useBranding()
interface Article {
  id: number
  title: string
  slug: string
  meta_description: string | null
  published_at: string | null
  cover_image_url: string | null
  category: string | null
  tags: string | null
  is_free: boolean
  price: number | null
  price_currency: string | null
  price_label: string | null
  formatted_price: string | null
}

const props = defineProps<{
  articles: Article[]
  allCategories: string[]
  allTags: string[]
  priceStats: { min: number; max: number; count: number }
  totalStats: { total: number; free: number; paid: number }
  activeFilters: { category: string; price: string; price_min: string; price_max: string; q: string; tag: string; sort: string }
  setting: { is_visible: boolean; section_label: string; section_description: string | null }
  seo: { title: string; description: string; canonicalPath: string }
}>()

const siteOrigin = ref('')
const keywords   = computed(() => `مدونة، مقالات، إرشادات، ${displayName.value}`)

// ── Filters ────────────────────────────────────────────────────────────────
const searchQ     = ref(props.activeFilters.q)
const selCategory = ref(props.activeFilters.category)
const selPrice    = ref(props.activeFilters.price)
const selTag      = ref(props.activeFilters.tag)
const selSort     = ref(props.activeFilters.sort || 'newest')
const viewMode    = ref<'grid' | 'list'>('grid')

// Price range
const rangeMin    = ref<number>(props.activeFilters.price_min ? Number(props.activeFilters.price_min) : props.priceStats.min)
const rangeMax    = ref<number>(props.activeFilters.price_max ? Number(props.activeFilters.price_max) : props.priceStats.max)

// Keep range in bounds when priceStats arrive
watch(() => props.priceStats, (s) => {
  if (!props.activeFilters.price_min) rangeMin.value = s.min
  if (!props.activeFilters.price_max) rangeMax.value = s.max
})

const showPriceRange = computed(() => selPrice.value === 'paid' && props.priceStats.count > 1)
const rangeSpan      = computed(() => props.priceStats.max - props.priceStats.min || 1)
const thumbMinPct    = computed(() => ((rangeMin.value - props.priceStats.min) / rangeSpan.value) * 100)
const thumbMaxPct    = computed(() => ((rangeMax.value - props.priceStats.min) / rangeSpan.value) * 100)

function onRangeMinInput(e: Event) {
  const v = Number((e.target as HTMLInputElement).value)
  rangeMin.value = Math.min(v, rangeMax.value)
}
function onRangeMaxInput(e: Event) {
  const v = Number((e.target as HTMLInputElement).value)
  rangeMax.value = Math.max(v, rangeMin.value)
}

const filteredCount = computed(() => props.articles.length)

const sectionTitle = computed(
  () => (props.setting.section_label && String(props.setting.section_label).trim()) || 'المقالات',
)

const priceOptions = [
  { label: 'الكل',   value: '',     icon: 'all' },
  { label: 'مجاني',  value: 'free', icon: 'free' },
  { label: 'مدفوع',  value: 'paid', icon: 'paid' },
]

const sortOptions = [
  { label: 'الأحدث أولاً',    value: 'newest' },
  { label: 'الأقدم أولاً',    value: 'oldest' },
  { label: 'العنوان (أ-ي)',   value: 'title_asc' },
  { label: 'السعر: الأقل أولاً', value: 'price_asc' },
  { label: 'السعر: الأعلى أولاً', value: 'price_desc' },
]

function applyFilters() {
  const params: Record<string, string | undefined> = {
    q:        searchQ.value || undefined,
    category: selCategory.value || undefined,
    price:    selPrice.value || undefined,
    tag:      selTag.value || undefined,
    sort:     selSort.value !== 'newest' ? selSort.value : undefined,
  }
  if (selPrice.value === 'paid' && props.priceStats.count > 0) {
    if (rangeMin.value > props.priceStats.min) params.price_min = String(rangeMin.value)
    if (rangeMax.value < props.priceStats.max) params.price_max = String(rangeMax.value)
  }
  router.get('/resources', params, { preserveState: true, replace: true })
}

function clearFilters() {
  searchQ.value     = ''
  selCategory.value = ''
  selPrice.value    = ''
  selTag.value      = ''
  selSort.value     = 'newest'
  rangeMin.value    = props.priceStats.min
  rangeMax.value    = props.priceStats.max
  router.get('/resources', {}, { preserveState: false })
}

const hasActiveFilters = computed(() =>
  !!(props.activeFilters.q
    || props.activeFilters.category
    || props.activeFilters.price
    || props.activeFilters.price_min
    || props.activeFilters.price_max
    || props.activeFilters.tag
    || (props.activeFilters.sort && props.activeFilters.sort !== 'newest')),
)

function formatDate(iso: string | null) {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString('ar-EG', { year: 'numeric', month: 'long', day: 'numeric' })
}

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
})
</script>

<template>
  <div class="public-resources-page pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description" />
      <meta name="keywords" :content="keywords" />
      <link rel="canonical" :href="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:type" content="website" />
      <meta property="og:title" :content="seo.title" />
      <meta property="og:description" :content="seo.description" />
      <meta property="og:url" :content="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:locale" content="ar_EG" />
      <meta name="twitter:card" content="summary_large_image" />
      <meta name="twitter:title" :content="seo.title" />
      <meta name="twitter:description" :content="seo.description" />
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color" />
    </Head>

    <PublicSiteNavbar current-page="resources" />

    <main class="public-resources-page__main">
      <!-- ── Hero ────────────────────────────────────────────────────────── -->
      <section class="rp-hero" data-on-dark>
        <div class="rp-hero__media" aria-hidden="true" />
        <div class="rp-hero__inner">
          <div class="rp-hero__text">
            <p class="rp-hero__brand">{{ displayName }}</p>
            <h1 class="rp-hero__title">{{ sectionTitle }}</h1>
            <p v-if="setting.section_description" class="rp-hero__lead">{{ setting.section_description }}</p>
            <p v-else class="rp-hero__lead">
              مقالات وإرشادات عملية للشركات والفرق المهنية.
            </p>
            <div class="rp-hero__actions">
              <a href="/#contact" class="rp-hero-btn rp-hero-btn--primary">
                اطلب استشارة مجانية
              </a>
              <a href="/services" class="rp-hero-btn rp-hero-btn--ghost">
                استعرض خدماتنا
              </a>
            </div>
          </div>
        </div>
      </section>

      <!-- content wrapper -->
      <div class="rp-body-wrap">

      <div class="pr-toolbar">
        <div class="pr-toolbar__inner">
        <!-- Search -->
        <div class="rp-search">
          <svg class="rp-search__ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
          <input
            v-model="searchQ"
            type="search"
            class="rp-search__input"
            :placeholder="`ابحث في ${sectionTitle}...`"
            @keyup.enter="applyFilters"
          />
          <button v-if="searchQ" class="rp-search__clear" type="button" @click="searchQ = ''; applyFilters()">×</button>
        </div>

        <!-- Category pills -->
        <div class="rp-cats">
          <button
            class="rp-cat"
            :class="{ 'rp-cat--on': selCategory === '' }"
            type="button"
            @click="selCategory = ''; applyFilters()"
          >
            الكل
          </button>
          <button
            v-for="cat in allCategories"
            :key="cat"
            class="rp-cat"
            :class="{ 'rp-cat--on': selCategory === cat }"
            type="button"
            @click="selCategory = selCategory === cat ? '' : cat; applyFilters()"
          >
            {{ cat }}
          </button>
        </div>

        <!-- Tag pills -->
        <div v-if="allTags.length" class="rp-cats rp-cats--tags">
          <button
            class="rp-cat rp-cat--tag"
            :class="{ 'rp-cat--on': selTag === '' }"
            type="button"
            @click="selTag = ''; applyFilters()"
          >
            كل الوسوم
          </button>
          <button
            v-for="tag in allTags.slice(0, 10)"
            :key="tag"
            class="rp-cat rp-cat--tag"
            :class="{ 'rp-cat--on': selTag === tag }"
            type="button"
            @click="selTag = selTag === tag ? '' : tag; applyFilters()"
          >
            #{{ tag }}
          </button>
        </div>

        <!-- Sort + price type + view mode -->
        <div class="pr-toolbar__right">
          <!-- Sort -->
          <div class="rp-sort">
            <label class="rp-sort__label" for="resources-sort">ترتيب</label>
            <select id="resources-sort" v-model="selSort" class="rp-sort__select" @change="applyFilters">
              <option v-for="opt in sortOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>

          <!-- Price type tabs -->
          <div class="rp-price-tabs">
            <button
              v-for="opt in priceOptions"
              :key="opt.value"
              class="rp-price-tab"
              :class="{ 'rp-price-tab--on': selPrice === opt.value }"
              type="button"
              @click="selPrice = opt.value; if (opt.value !== 'paid') { rangeMin = priceStats.min; rangeMax = priceStats.max; } applyFilters()"
            >
              <span class="rp-price-tab__dot" :class="`rp-price-tab__dot--${opt.icon}`" />
              {{ opt.label }}
            </button>
          </div>

          <!-- View switch -->
          <div class="rp-view-switch">
            <button
              class="rp-view-btn"
              :class="{ 'rp-view-btn--on': viewMode === 'grid' }"
              type="button"
              title="عرض شبكة"
              @click="viewMode = 'grid'"
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
              </svg>
            </button>
            <button
              class="rp-view-btn"
              :class="{ 'rp-view-btn--on': viewMode === 'list' }"
              type="button"
              title="عرض قائمة"
              @click="viewMode = 'list'"
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>
              </svg>
            </button>
          </div>
        </div>
      </div>

      <!-- Price range row (shows only when "paid" selected and there are paid articles) -->
      <div v-if="showPriceRange" class="pr-price-range-row">
        <div class="pr-price-range-row__head">
          <span class="pr-price-range-row__label">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
            نطاق السعر
          </span>
          <span class="pr-price-range-row__vals">
            <strong>{{ rangeMin.toLocaleString('ar-EG') }}</strong>
            &nbsp;—&nbsp;
            <strong>{{ rangeMax.toLocaleString('ar-EG') }}</strong>
            &nbsp;{{ 'EGP' }}
          </span>
        </div>

        <!-- Dual-thumb track -->
        <div class="pr-dual-range">
          <div
            class="pr-dual-range__fill"
            :style="{ left: thumbMinPct + '%', width: (thumbMaxPct - thumbMinPct) + '%' }"
          />
          <input
            type="range"
            class="pr-dual-range__thumb pr-dual-range__thumb--min"
            :min="priceStats.min"
            :max="priceStats.max"
            :step="priceStats.max > 1000 ? 50 : 10"
            :value="rangeMin"
            @input="onRangeMinInput"
            @change="applyFilters"
          />
          <input
            type="range"
            class="pr-dual-range__thumb pr-dual-range__thumb--max"
            :min="priceStats.min"
            :max="priceStats.max"
            :step="priceStats.max > 1000 ? 50 : 10"
            :value="rangeMax"
            @input="onRangeMaxInput"
            @change="applyFilters"
          />
        </div>

        <div class="pr-price-range-row__limits">
          <span>{{ priceStats.min.toLocaleString('ar-EG') }} EGP</span>
          <span>{{ priceStats.max.toLocaleString('ar-EG') }} EGP</span>
        </div>
      </div>

      <!-- Active filters strip -->
      <div v-if="hasActiveFilters" class="rp-active-filters">
        <span class="rp-active-filters__label">فلاتر نشطة:</span>
        <span v-if="activeFilters.q" class="rp-chip">
          بحث: {{ activeFilters.q }}
          <button type="button" @click="searchQ = ''; applyFilters()">×</button>
        </span>
        <span v-if="activeFilters.category" class="rp-chip">
          {{ activeFilters.category }}
          <button type="button" @click="selCategory = ''; applyFilters()">×</button>
        </span>
        <span v-if="activeFilters.price" class="rp-chip">
          {{ activeFilters.price === 'free' ? 'مجاني' : 'مدفوع' }}
          <template v-if="(activeFilters.price_min || activeFilters.price_max)">
            ({{ activeFilters.price_min || priceStats.min }} — {{ activeFilters.price_max || priceStats.max }} EGP)
          </template>
          <button type="button" @click="selPrice = ''; rangeMin = priceStats.min; rangeMax = priceStats.max; applyFilters()">×</button>
        </span>
        <span v-if="activeFilters.tag" class="rp-chip">
          #{{ activeFilters.tag }}
          <button type="button" @click="selTag = ''; applyFilters()">×</button>
        </span>
        <span v-if="activeFilters.sort && activeFilters.sort !== 'newest'" class="rp-chip">
          {{ sortOptions.find(s => s.value === activeFilters.sort)?.label }}
          <button type="button" @click="selSort = 'newest'; applyFilters()">×</button>
        </span>
        <button class="rp-clear-all" type="button" @click="clearFilters">مسح الكل</button>
      </div>
    </div>

      <!-- Empty state -->
      <div v-if="!articles.length" class="rp-empty">
        <div class="rp-empty__icon">
          <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2">
            <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
        </div>
        <h3 class="rp-empty__title">لا توجد مقالات {{ hasActiveFilters ? 'تطابق الفلتر' : 'منشورة' }}</h3>
        <p class="rp-empty__sub">{{ hasActiveFilters ? 'جرّب تعديل معايير البحث' : 'تابعنا قريباً لمقالات جديدة' }}</p>
        <button v-if="hasActiveFilters" class="rp-empty__btn" type="button" @click="clearFilters">
          إزالة الفلاتر
        </button>
      </div>

      <!-- GRID VIEW -->
      <div v-else-if="viewMode === 'grid'" class="rp-grid">
        <article v-for="a in articles" :key="a.id" class="rp-card">
          <!-- Cover image -->
          <div class="rp-card__img-wrap">
            <img
              v-if="a.cover_image_url"
              :src="a.cover_image_url"
              :alt="a.title"
              loading="lazy"
              class="rp-card__img"
            />
            <div v-else class="rp-card__img-ph">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2">
                <path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
              </svg>
            </div>

            <!-- Badges -->
            <div class="rp-card__badges">
              <span v-if="a.category" class="rp-badge rp-badge--cat">{{ a.category }}</span>
              <span
                class="rp-badge"
                :class="a.is_free ? 'rp-badge--free' : 'rp-badge--paid'"
              >
                {{ a.is_free ? 'مجاني' : a.formatted_price }}
              </span>
            </div>
          </div>

          <!-- Content -->
          <div class="rp-card__body">
            <time v-if="a.published_at" class="rp-card__date">{{ formatDate(a.published_at) }}</time>
            <h2 class="rp-card__title">{{ a.title }}</h2>
            <p v-if="a.meta_description" class="rp-card__desc">{{ a.meta_description }}</p>

            <!-- Tags -->
            <div v-if="a.tags" class="rp-card__tags">
              <span v-for="tag in a.tags.split(',').slice(0,3)" :key="tag" class="rp-tag">{{ tag.trim() }}</span>
            </div>
          </div>

          <!-- Footer CTA -->
          <div class="rp-card__footer">
            <a :href="`/resources/${a.slug}`" class="rp-card__cta">
              اقرأ المقال
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <path d="M19 12H5M5 12l7 7M5 12l7-7"/>
              </svg>
            </a>
            <a v-if="!a.is_free" :href="`/resources/${a.slug}`" class="rp-card__price-cta">
              {{ a.formatted_price }}
              <span v-if="a.price_label" class="rp-card__price-label">{{ a.price_label }}</span>
            </a>
          </div>
        </article>
      </div>

      <!-- LIST VIEW -->
      <div v-else class="rp-list">
        <article v-for="a in articles" :key="a.id" class="rp-row">
          <div class="rp-row__img-wrap">
            <img
              v-if="a.cover_image_url"
              :src="a.cover_image_url"
              :alt="a.title"
              loading="lazy"
              class="rp-row__img"
            />
            <div v-else class="rp-row__img-ph">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4">
                <path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14"/>
              </svg>
            </div>
          </div>
          <div class="rp-row__body">
            <div class="rp-row__meta">
              <span v-if="a.category" class="rp-badge rp-badge--cat rp-badge--sm">{{ a.category }}</span>
              <span class="rp-badge rp-badge--sm" :class="a.is_free ? 'rp-badge--free' : 'rp-badge--paid'">
                {{ a.is_free ? 'مجاني' : a.formatted_price }}
              </span>
              <time v-if="a.published_at" class="rp-row__date">{{ formatDate(a.published_at) }}</time>
            </div>
            <h2 class="rp-row__title">{{ a.title }}</h2>
            <p v-if="a.meta_description" class="rp-row__desc">{{ a.meta_description }}</p>
            <div v-if="a.tags" class="rp-card__tags">
              <span v-for="tag in a.tags.split(',').slice(0,4)" :key="tag" class="rp-tag">{{ tag.trim() }}</span>
            </div>
          </div>
          <div class="rp-row__action">
            <a :href="`/resources/${a.slug}`" class="rp-row__btn">
              عرض المقال
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <path d="M19 12H5M5 12l7 7M5 12l7-7"/>
              </svg>
            </a>
          </div>
        </article>
      </div>

      <div class="rp-footer-cta">
        <a href="/services" class="rp-btn">استعراض الخدمات</a>
        <a href="/#contact" class="rp-btn rp-btn--ghost">تواصل مع فريقنا</a>
      </div>
    </div><!-- /rp-body-wrap -->
    </main>

    <PublicSiteFooter />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/public-site-responsive' as *;
@use '@/styles/public-elite' as *;

$p:   var(--brand-secondary);
$pm:  var(--brand-primary);
$tx:  #0f172a;
$mu:  #64748b;
$bd:  rgba(15, 23, 42, 0.09);

/* Page wrapper */
.public-resources-page {
  @include pe-page-shell;
  background: linear-gradient(165deg, #f8fafc 0%, color-mix(in srgb, var(--brand-surface-warm, #f8fafc) 94%, var(--brand-primary)) 100%);
}

/* Main content area */
.public-resources-page__main {
  flex: 1;
  display: flex;
  flex-direction: column;
}

/* ── Hero ─────────────────────────────────────────────────────────────── */
.rp-hero {
  position: relative;
  overflow: hidden;
  background: var(--brand-secondary);
  padding: 128px 24px 68px;

  @media (max-width: 768px) { padding: 110px 16px 52px; }
}

.rp-hero__media {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(ellipse 50% 60% at 85% 20%, rgba(var(--brand-primary-rgb), 0.42), transparent 60%),
    linear-gradient(120deg, rgba(var(--brand-secondary-rgb), 0.96) 0%, rgba(var(--brand-secondary-rgb), 0.86) 100%),
    url('/images/landing-hero.webp') center / cover no-repeat;
  pointer-events: none;
}

.rp-hero__inner {
  position: relative;
  z-index: 1;
  max-width: 1280px;
  margin: 0 auto;
  display: block;
}

.rp-hero__text { max-width: 720px; }

.rp-hero__brand {
  margin: 0 0 0.85rem;
  font-size: clamp(2rem, 5vw, 3.3rem);
  font-weight: 800;
  line-height: 1.1;
  color: #fff;
  letter-spacing: -0.02em;
  font-family: 'Cairo', sans-serif;
}

.rp-hero__title {
  font-size: clamp(1.25rem, 2.4vw, 1.75rem);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.94);
  margin: 0 0 0.9rem;
  line-height: 1.4;
  font-family: 'Cairo', sans-serif;
}

.rp-hero__lead {
  color: rgba(255,255,255,0.78);
  line-height: 1.75;
  font-size: 1.05rem;
  margin: 0 0 1.75rem;
  max-width: 38ch;
}

.rp-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.rp-hero-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 48px;
  padding: 0 26px;
  border-radius: 999px;
  font-size: 0.95rem;
  font-weight: 700;
  text-decoration: none;
  transition: all 0.22s;

  &--primary {
    background: #fff;
    color: $p;
    &:hover { background: #f1f5f9; transform: translateY(-1px); }
  }

  &--ghost {
    background: rgba(255,255,255,0.12);
    color: #fff;
    border: 1.5px solid rgba(255,255,255,0.35);
    &:hover { background: rgba(255,255,255,0.2); }
  }
}

/* ── Body wrapper (max-width content below hero) ──────────────────────── */
.rp-body-wrap {
  max-width: 1280px;
  margin: 0 auto;
  padding: 32px 28px 60px;
  width: 100%;
  flex: 1;

  @media (max-width: 768px) {
    padding: 24px 16px 48px;
  }
}

.rp-meta-line {
  margin: 0 0 20px;
  font-size: 0.9rem;
  color: #64748b;
  strong {
    color: var(--brand-secondary);
    font-weight: 700;
  }
}

.rp-footer-cta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 36px;
}

.rp-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 0 22px;
  border-radius: 999px;
  font-weight: 700;
  font-family: 'Cairo', inherit;
  text-decoration: none;
  background: $p;
  color: #fff;
  transition:
    transform 0.4s $pe-ease,
    box-shadow 0.4s $pe-ease,
    background 0.25s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      background: var(--brand-primary-hover, var(--brand-secondary));
      transform: translateY(-3px);
      box-shadow: 0 12px 28px rgba(var(--brand-secondary-rgb), 0.32);
    }
  }

  &--ghost {
    background: transparent;
    color: $p;
    border: 2px solid rgba(var(--brand-secondary-rgb), 0.3);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: rgba(var(--brand-secondary-rgb), 0.05);
        border-color: rgba(var(--brand-secondary-rgb), 0.5);
        box-shadow: 0 10px 22px rgba(var(--brand-secondary-rgb), 0.12);
      }
    }
  }
}

/* شريط البحث والفلاتر داخل بطاقة */
.pr-toolbar {
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  margin-bottom: 24px;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}

.pr-toolbar__inner {
  padding: 14px 16px;
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.pr-toolbar__right {
  margin-right: auto;
  display: flex;
  align-items: center;
  gap: 10px;
  @media (max-width: 768px) {
    margin-right: 0;
    width: 100%;
    justify-content: flex-start;
  }
}

.rp-sort {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.rp-sort__label {
  font-size: 0.78rem;
  color: #64748b;
  font-weight: 700;
}

.rp-sort__select {
  border: 1.5px solid $bd;
  border-radius: 8px;
  padding: 7px 10px;
  background: #fff;
  font-family: inherit;
  font-size: 0.8rem;
  color: $tx;
  outline: none;
}

/* Search */
.rp-search {
  display: flex; align-items: center; gap: 8px;
  padding: 8px 14px;
  border: 1.5px solid $bd; border-radius: 10px;
  background: #fafbfc; min-width: 200px; max-width: 260px;
  transition: border-color 0.18s;

  &:focus-within { border-color: $pm; background: #fff; }

  &__ico { color: $mu; flex-shrink: 0; }

  &__input {
    border: none; background: transparent;
    font-size: 0.87rem; font-family: inherit; color: $tx;
    outline: none; flex: 1;
    &::placeholder { color: #a8b5c8; }
  }

  &__clear {
    background: none; border: none;
    color: #94a3b8; cursor: pointer; font-size: 1rem; line-height: 1;
    padding: 0; flex-shrink: 0;
    &:hover { color: #475569; }
  }
}

/* Category pills */
.rp-cats {
  display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
}

.rp-cats--tags {
  border-inline-start: 1px solid rgba(15, 23, 42, 0.08);
  padding-inline-start: 10px;
}

.rp-cat {
  padding: 6px 14px; border-radius: 20px;
  border: 1.5px solid $bd; background: #fafbfc;
  font-size: 0.8rem; font-weight: 600; font-family: inherit;
  color: $mu; cursor: pointer; white-space: nowrap;
  transition: all 0.15s;

  &--on { border-color: $p; color: $p; background: rgba(var(--brand-secondary-rgb), 0.07); }
  &:hover:not(.rp-cat--on) { border-color: rgba(var(--brand-secondary-rgb), 0.3); color: $p; }
}

.rp-cat--tag {
  background: #fff;
}

/* Price tabs */
.rp-price-tabs {
  display: flex; border: 1.5px solid $bd; border-radius: 10px; overflow: hidden;
}

.rp-price-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 14px; border: none;
  background: #fafbfc; font-size: 0.8rem; font-weight: 600; font-family: inherit;
  color: $mu; cursor: pointer; white-space: nowrap;
  transition: all 0.15s;
  border-left: 1px solid $bd;
  &:first-child { border-left: none; }
  &--on { background: $p; color: #fff; }
  &:hover:not(.rp-price-tab--on) { background: #f1f5f9; }

  &__dot {
    width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
    &--all  { background: #94a3b8; }
    &--free { background: #22c55e; }
    &--paid { background: #f97316; }
  }
}

/* ── Price range row ──────────────────────────────────────────────────── */
.pr-price-range-row {
  padding: 14px 18px 16px;
  border-top: 1px solid $bd;
  background: linear-gradient(to bottom, #fafbff, #fff);
}

.pr-price-range-row__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 10px;
}

.pr-price-range-row__label {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.78rem;
  font-weight: 700;
  color: $mu;
  svg { color: $p; }
}

.pr-price-range-row__vals {
  font-size: 0.82rem;
  font-weight: 700;
  color: $p;
  strong { font-size: 0.9rem; }
}

.pr-price-range-row__limits {
  display: flex;
  justify-content: space-between;
  font-size: 0.72rem;
  color: #94a3b8;
  margin-top: 6px;
}

/* Dual range slider */
.pr-dual-range {
  position: relative;
  height: 6px;
  background: #e2e8f0;
  border-radius: 10px;
  margin: 8px 0 0;

  &__fill {
    position: absolute;
    top: 0;
    height: 100%;
    background: linear-gradient(90deg, $p, $pm);
    border-radius: 10px;
    pointer-events: none;
  }

  &__thumb {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    width: 100%;
    height: 22px;
    -webkit-appearance: none;
    appearance: none;
    background: transparent;
    pointer-events: none;
    outline: none;

    &--min { z-index: 3; }
    &--max { z-index: 4; }

    &::-webkit-slider-thumb {
      -webkit-appearance: none;
      appearance: none;
      width: 18px; height: 18px;
      border-radius: 50%;
      background: #fff;
      border: 2.5px solid $p;
      box-shadow: 0 2px 8px rgba(var(--brand-secondary-rgb), 0.25);
      cursor: pointer;
      pointer-events: all;
      transition: transform 0.15s, box-shadow 0.15s;

      &:hover {
        transform: scale(1.15);
        box-shadow: 0 4px 12px rgba(var(--brand-secondary-rgb), 0.35);
      }
    }

    &::-moz-range-thumb {
      width: 18px; height: 18px;
      border-radius: 50%;
      background: #fff;
      border: 2.5px solid $p;
      box-shadow: 0 2px 8px rgba(var(--brand-secondary-rgb), 0.25);
      cursor: pointer;
      pointer-events: all;
    }
  }
}

/* View switch */
.rp-view-switch {
  display: flex; border: 1.5px solid $bd; border-radius: 9px; overflow: hidden;
}

.rp-view-btn {
  display: flex; align-items: center; justify-content: center;
  width: 34px; height: 34px;
  border: none; background: #fafbfc; color: $mu; cursor: pointer;
  transition: background 0.15s;
  border-left: 1px solid $bd;
  &:first-child { border-left: none; }
  &--on { background: $p; color: #fff; }
  &:hover:not(.rp-view-btn--on) { background: #f1f5f9; }
}

/* Active filters strip */
.rp-active-filters {
  padding: 8px 16px 14px;
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  border-top: 1px solid $bd;

  &__label { font-size: 0.78rem; color: $mu; font-weight: 600; }
}

.rp-chip {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 3px 10px; border-radius: 20px;
  background: rgba(var(--brand-secondary-rgb), 0.08); color: $p;
  font-size: 0.78rem; font-weight: 600;

  button {
    background: none; border: none; color: $p; cursor: pointer;
    font-size: 0.9rem; line-height: 1; padding: 0;
    &:hover { opacity: 0.7; }
  }
}

.rp-clear-all {
  background: none; border: none; color: #ef4444;
  font-size: 0.78rem; font-weight: 700; font-family: inherit;
  cursor: pointer; text-decoration: underline;
  &:hover { opacity: 0.8; }
}

/* ── Grid ───────────────────────────────────────────────────────────────── */
.rp-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 22px;

  @media (max-width: 640px) {
    grid-template-columns: 1fr;
    gap: 14px;
  }
}

/* ── Card ───────────────────────────────────────────────────────────────── */
.rp-card {
  background: #fff;
  border-radius: 16px;
  border: 1px solid $bd;
  overflow: hidden;
  display: flex; flex-direction: column;
  position: relative;
  box-shadow: 0 2px 10px rgba(15,23,42,0.04);
  transition:
    box-shadow 0.5s $pe-ease,
    transform 0.5s $pe-ease,
    border-color 0.3s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      box-shadow: 0 22px 48px rgba(var(--brand-secondary-rgb),0.13);
      transform: translateY(-8px);
      border-color: rgba(var(--brand-secondary-rgb), 0.2);

      .rp-card__img { transform: scale(1.06); }
      .rp-card__cta { gap: 10px; }
    }
  }

  &__img-wrap {
    position: relative;
    aspect-ratio: 16/9;
    overflow: hidden;
    background: #f1f5f9;
  }

  &__img {
    width: 100%; height: 100%; object-fit: cover; display: block;
    transition: transform 0.7s $pe-ease;
  }

  &__img-ph {
    width: 100%; height: 100%;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, #e2e8f0, #f1f5f9);
    color: #94a3b8;
  }

  &__badges {
    position: absolute; top: 10px; right: 10px;
    display: flex; gap: 5px; flex-wrap: wrap;
  }

  &__body {
    padding: 18px 18px 12px; flex: 1;
    display: flex; flex-direction: column; gap: 8px;
  }

  &__date {
    font-size: 0.75rem; color: $mu; display: block;
  }

  &__title {
    font-size: 1rem; font-weight: 700; color: $tx; margin: 0;
    line-height: 1.45;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }

  &__desc {
    font-size: 0.85rem; color: #475569; line-height: 1.55; margin: 0;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }

  &__tags { display: flex; flex-wrap: wrap; gap: 4px; }

  &__footer {
    padding: 12px 18px 16px;
    border-top: 1px solid $bd;
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
  }

  &__cta {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 0.85rem; font-weight: 700; color: $p;
    text-decoration: none;
    transition: gap 0.35s $pe-ease, transform 0.35s $pe-ease;
  }

  &__price-cta {
    display: inline-flex; flex-direction: column; align-items: flex-end;
    text-decoration: none;
  }

  &__price-label {
    font-size: 0.68rem; color: $mu; display: block;
  }
}

/* ── List View ──────────────────────────────────────────────────────────── */
.rp-list {
  display: flex; flex-direction: column; gap: 12px;
}

.rp-row {
  display: flex; align-items: flex-start; gap: 18px;
  background: #fff; border: 1px solid $bd; border-radius: 14px;
  padding: 18px; overflow: hidden;
  transition: box-shadow 0.2s;
  &:hover { box-shadow: 0 8px 28px rgba(var(--brand-secondary-rgb),0.09); }

  @media (max-width: 600px) { flex-direction: column; }

  &__img-wrap {
    width: 140px; height: 100px; flex-shrink: 0;
    border-radius: 10px; overflow: hidden; background: #f1f5f9;
    @media (max-width: 600px) { width: 100%; height: 180px; }
  }

  &__img { width: 100%; height: 100%; object-fit: cover; display: block; }

  &__img-ph {
    width: 100%; height: 100%;
    display: flex; align-items: center; justify-content: center;
    color: #94a3b8;
    background: linear-gradient(135deg, #e2e8f0, #f1f5f9);
  }

  &__body { flex: 1; display: flex; flex-direction: column; gap: 7px; }

  &__meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }

  &__date { font-size: 0.75rem; color: $mu; }

  &__title {
    font-size: 1rem; font-weight: 700; color: $tx; margin: 0; line-height: 1.4;
  }

  &__desc {
    font-size: 0.84rem; color: #475569; line-height: 1.55; margin: 0;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }

  &__action { display: flex; align-items: flex-start; flex-shrink: 0; }

  &__btn {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 9px 18px; border-radius: 9px;
    background: linear-gradient(135deg, $p, $pm);
    color: #fff; text-decoration: none;
    font-size: 0.84rem; font-weight: 700; white-space: nowrap;
    transition: filter 0.15s;
    &:hover { filter: brightness(1.1); }
  }
}

/* ── Badges ─────────────────────────────────────────────────────────────── */
.rp-badge {
  display: inline-flex; align-items: center; padding: 3px 10px;
  border-radius: 20px; font-size: 0.73rem; font-weight: 700;
  white-space: nowrap;

  &--cat  { background: rgba(var(--brand-secondary-rgb), 0.1); color: $p; }
  &--free { background: rgba(22,163,74,0.1); color: #15803d; }
  &--paid { background: rgba(234,88,12,0.1); color: #c2410c; }
  &--sm   { padding: 2px 8px; font-size: 0.7rem; }
}

.rp-tag {
  display: inline-block; padding: 2px 8px;
  border-radius: 4px; background: rgba(15,23,42,0.05);
  color: $mu; font-size: 0.72rem; font-weight: 500;
}

/* ── Empty ─────────────────────────────────────────────────────────────── */
.rp-empty {
  text-align: center; padding: 64px 24px;
  display: flex; flex-direction: column; align-items: center; gap: 12px;

  &__icon { color: #cbd5e1; margin-bottom: 4px; }
  &__title { font-size: 1.1rem; font-weight: 700; color: $tx; margin: 0; }
  &__sub   { font-size: 0.9rem; color: $mu; margin: 0; }
  &__btn {
    margin-top: 8px; padding: 9px 22px;
    background: $p; color: #fff; border: none; border-radius: 9px;
    font-size: 0.88rem; font-weight: 700; font-family: inherit; cursor: pointer;
    &:hover { filter: brightness(1.1); }
  }
}

</style>
