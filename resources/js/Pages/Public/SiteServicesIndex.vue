<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PublicSiteNavbar from '@/components/public/PublicSiteNavbar.vue'
import PublicSiteFooter from '@/components/public/PublicSiteFooter.vue'

definePage({
  meta: { layout: 'blank', public: true, hideBlankFooter: true },
})


const { displayName, logoUrl, branding } = useBranding()
const props = defineProps<{
  services: Array<{
    id: number
    title: string
    slug: string
    description: string | null
    icon: string | null
    category: string | null
  }>
  seo: { title: string; description: string; keywords?: string; canonicalPath: string }
  jsonLdGraph?: Record<string, unknown>
}>()

const siteOrigin = ref('')
const keywords = computed(() => props.seo.keywords || `${displayName.value}، خدمات، إدارة أعمال`)

const categoryLabels: Record<string, string> = {
  operations: 'العمليات',
  consulting: 'الاستشارات',
  support: 'الدعم',
  accounting: 'محاسبة',
  audit: 'مراجعة',
  tax: 'ضرائب',
  advisory: 'استشارات',
  incorporation: 'تأسيس شركات',
  legal: 'قانونية',
  other: 'أخرى',
}

const categoryColors: Record<string, string> = {
  operations: 'var(--brand-primary)',
  consulting: '#d97706',
  support: '#0891b2',
  accounting: 'var(--brand-secondary)',
  audit: '#7c3aed',
  tax: '#059669',
  advisory: '#d97706',
  incorporation: '#dc2626',
  legal: '#0891b2',
  other: '#64748b',
}

function getCategoryLabel(cat: string | null): string {
  if (!cat) return ''
  return categoryLabels[cat] ?? cat
}

function getCategoryColor(cat: string | null): string {
  return categoryColors[cat ?? ''] ?? '#64748b'
}

// Group services by category
const groupedServices = computed(() => {
  const groups: Record<string, typeof props.services> = {}
  props.services.forEach(s => {
    const k = s.category ?? 'other'
    if (!groups[k]) groups[k] = []
    groups[k].push(s)
  })
  return groups
})

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  if (!props.jsonLdGraph || typeof document === 'undefined') return
  const id = 'ld-json-services-index'
  if (document.getElementById(id)) return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  document.getElementById('ld-json-services-index')?.remove()
})
</script>

<template>
  <div class="srv-page pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description" />
      <meta name="keywords" :content="keywords" />
      <link rel="canonical" :href="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:type" content="website" />
      <meta property="og:title" :content="seo.title" />
      <meta property="og:description" :content="seo.description" />
      <meta property="og:url" :content="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:image" :content="logoUrl" />
      <meta property="og:locale" content="ar_EG" />
      <meta name="twitter:card" content="summary_large_image" />
      <meta name="twitter:title" :content="seo.title" />
      <meta name="twitter:description" :content="seo.description" />
      <meta name="twitter:image" :content="logoUrl" />
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color || 'var(--brand-secondary)'" />
    </Head>

    <PublicSiteNavbar current-page="services" />

    <main class="srv-main">
      <!-- Hero -->
      <section class="srv-hero" data-on-dark>
        <div class="srv-hero__media" aria-hidden="true" />
        <div class="srv-hero__inner">
          <div class="srv-hero__text">
            <p class="srv-hero__brand">{{ displayName }}</p>
            <h1 class="srv-hero__title">خدمات {{ displayName }}</h1>
            <p class="srv-hero__lead">
              {{ branding.websiteDescription || 'حلول متكاملة للشركات والمؤسسات — اختر الخدمة للاطلاع على التفاصيل.' }}
            </p>
            <div class="srv-hero__actions">
              <a href="/#contact" class="srv-btn srv-btn--primary">
                اطلب استشارة مجانية
              </a>
              <a href="/resources" class="srv-btn srv-btn--ghost">
                اقرأ مقالاتنا
              </a>
            </div>
          </div>
        </div>
      </section>

      <!-- Services grid -->
      <section class="srv-section">
        <p v-if="services.length === 0" class="srv-empty">لا توجد خدمات منشورة حالياً.</p>

        <div v-else class="srv-grid">
          <a
            v-for="s in services"
            :key="s.id"
            :href="`/services/${s.slug}`"
            class="srv-card"
          >
            <div class="srv-card__top">
              <span class="srv-card__icon-wrap">
                <VIcon :icon="s.icon || 'tabler-briefcase'" size="26" />
              </span>
              <span
                v-if="s.category"
                class="srv-card__badge"
                :style="{ background: `${getCategoryColor(s.category)}18`, color: getCategoryColor(s.category) }"
              >
                {{ getCategoryLabel(s.category) }}
              </span>
            </div>
            <div class="srv-card__body">
              <h2 class="srv-card__title">{{ s.title }}</h2>
              <p v-if="s.description" class="srv-card__desc">{{ s.description }}</p>
            </div>
            <div class="srv-card__footer">
              <span class="srv-card__cta">
                اعرف أكثر
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 12H5M5 12l7 7M5 12l7-7"/></svg>
              </span>
            </div>
          </a>
        </div>
      </section>

      <!-- CTA strip -->
      <section class="srv-cta-strip" data-on-dark>
        <div class="srv-cta-strip__inner">
          <div>
            <h2 class="srv-cta-strip__title">هل تحتاج مساعدة في اختيار الخدمة المناسبة؟</h2>
            <p class="srv-cta-strip__sub">فريقنا جاهز للإجابة على استفساراتك وتقديم الحل الأمثل لعملك.</p>
          </div>
          <a href="/#contact" class="srv-btn srv-btn--white">تواصل معنا الآن</a>
        </div>
      </section>
    </main>

    <PublicSiteFooter />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/public-elite' as *;
@use '@/styles/public-site-responsive' as *;

$p:  var(--brand-secondary);
$pm: var(--brand-primary);
$tx: #0f172a;
$mu: #64748b;
$bd: rgba(15,23,42,0.08);

.srv-page {
  @include pe-page-shell;
}

/* ── Hero ─────────────────────────────────────────────────────────────── */
.srv-hero {
  position: relative;
  overflow: hidden;
  background: var(--brand-secondary);
  padding: 132px 24px 72px;

  @media (max-width: 768px) { padding: 110px 16px 52px; }
}

.srv-hero__media {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(ellipse 50% 60% at 85% 20%, rgba(var(--brand-primary-rgb), 0.45), transparent 60%),
    linear-gradient(120deg, rgba(var(--brand-secondary-rgb), 0.96) 0%, rgba(var(--brand-secondary-rgb), 0.88) 55%, rgba(var(--brand-secondary-rgb), 0.82) 100%),
    url('/images/landing-hero.webp') center / cover no-repeat;
  pointer-events: none;
}

.srv-hero__inner {
  position: relative;
  z-index: 1;
  max-width: 1280px;
  margin: 0 auto;
  display: block;
}

.srv-hero__text { max-width: 720px; }

.srv-hero__brand {
  margin: 0 0 0.85rem;
  font-size: clamp(2rem, 5vw, 3.4rem);
  font-weight: 800;
  line-height: 1.1;
  color: #fff;
  letter-spacing: -0.02em;
}

.srv-hero__title {
  font-size: clamp(1.25rem, 2.4vw, 1.75rem);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.94);
  margin: 0 0 0.9rem;
  line-height: 1.4;
}

.srv-hero__lead {
  color: rgba(255,255,255,0.78);
  line-height: 1.75;
  font-size: 1.05rem;
  margin: 0 0 1.75rem;
  max-width: 38ch;
}

.srv-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

/* ── Buttons ────────────────────────────────────────────────────────── */
.srv-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 48px;
  padding: 0 26px;
  border-radius: 999px;
  font-size: 0.95rem;
  font-weight: 700;
  text-decoration: none;
  position: relative;
  overflow: hidden;
  isolation: isolate;
  transition:
    transform 0.45s $pe-ease,
    box-shadow 0.45s $pe-ease,
    background 0.3s ease,
    border-color 0.3s ease;

  &--primary {
    @include pe-btn-primary;
    min-height: 48px;
    padding: 0 26px;
  }

  &--ghost {
    @include pe-btn-ghost;
    min-height: 48px;
    padding: 0 26px;
  }

  &--white {
    background: #fff;
    color: $p;
    font-size: 1rem;
    min-height: 50px;
    padding: 0 28px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        transform: translateY(-3px) scale(1.015);
        box-shadow: 0 14px 32px rgba(0,0,0,0.22);
        background: var(--brand-surface-warm, #f8fafc);
      }
    }
  }
}

/* ── Services Section ────────────────────────────────────────────────── */
.srv-section {
  max-width: 1280px;
  margin: 0 auto;
  padding: 52px 24px;
  width: 100%;

  @media (max-width: 768px) { padding: 32px 16px; }
}

.srv-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 22px;

  @media (max-width: 1024px) { grid-template-columns: repeat(2, 1fr); }
  @media (max-width: 600px)  { grid-template-columns: 1fr; gap: 14px; }
}

.srv-card {
  background: #fff;
  border: 1px solid $bd;
  border-radius: 22px;
  padding: 0;
  display: flex;
  flex-direction: column;
  text-decoration: none;
  color: inherit;
  overflow: hidden;
  position: relative;
  box-shadow:
    0 1px 0 rgba(255, 255, 255, 0.8) inset,
    0 10px 28px rgba($tx, 0.045);
  transition:
    box-shadow 0.5s $pe-ease,
    transform 0.5s $pe-ease,
    border-color 0.3s ease;

  &::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(120deg, transparent 28%, rgba(255, 255, 255, 0.55) 48%, transparent 68%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
    z-index: 1;
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      box-shadow: 0 24px 52px rgba(var(--brand-secondary-rgb), 0.14);
      transform: translateY(-8px);
      border-color: rgba(var(--brand-secondary-rgb), 0.22);

      &::before {
        opacity: 1;
        animation: pe-shine 1.05s linear;
      }

      .srv-card__icon-wrap {
        transform: scale(1.08) rotate(-4deg);
      }

      .srv-card__cta {
        gap: 10px;
        transform: translateX(-2px);
      }
    }
  }

  &__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 22px 22px 14px;
  }

  &__icon-wrap {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: linear-gradient(135deg, rgba(var(--brand-secondary-rgb),0.08), rgba(var(--brand-primary-rgb),0.06));
    display: flex;
    align-items: center;
    justify-content: center;
    color: $p;
    flex-shrink: 0;
    transition: transform 0.45s $pe-ease-spring;
  }

  &__badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.74rem;
    font-weight: 700;
  }

  &__body {
    padding: 0 22px 16px;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 8px;
  }

  &__title {
    font-size: 1.05rem;
    font-weight: 800;
    color: $tx;
    margin: 0;
    line-height: 1.4;
  }

  &__desc {
    font-size: 0.87rem;
    color: $mu;
    line-height: 1.6;
    margin: 0;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  &__footer {
    padding: 14px 22px 18px;
    border-top: 1px solid $bd;
    margin-top: auto;
  }

  &__cta {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.86rem;
    font-weight: 700;
    color: $p;
    transition: gap 0.35s $pe-ease, transform 0.35s $pe-ease;
  }
}

/* ── CTA Strip ───────────────────────────────────────────────────────── */
.srv-cta-strip {
  background: linear-gradient(135deg, $p 0%, $pm 100%);
  padding: 48px 24px;
  margin-top: auto;

  &__inner {
    max-width: 1280px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;

    @media (max-width: 768px) { flex-direction: column; text-align: center; }
  }

  &__title {
    font-size: clamp(1.1rem, 2.5vw, 1.4rem);
    font-weight: 800;
    color: #fff;
    margin: 0 0 6px;
  }

  &__sub {
    font-size: 0.92rem;
    color: rgba(255,255,255,0.8);
    margin: 0;
  }
}

.srv-empty {
  text-align: center;
  color: $mu;
  padding: 64px 24px;
  font-size: 1rem;
}

.srv-main { flex: 1; display: flex; flex-direction: column; }
</style>
