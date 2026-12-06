<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { onMounted, onUnmounted, ref } from 'vue'
import PublicSiteNavbar from '@/components/public/PublicSiteNavbar.vue'
import PublicSiteFooter from '@/components/public/PublicSiteFooter.vue'

definePage({
  meta: { layout: 'blank', public: true, hideBlankFooter: true },
})


const { displayName, logoUrl, branding } = useBranding()
const props = defineProps<{
  branches: Array<{
    slug: string
    label: string
    address: string
    locality: string
    governorate: string
    map_url?: string | null
    telephone?: string | null
  }>
  services: Array<{ id: number; title: string; slug: string }>
  seo: { title: string; description: string; keywords: string; canonicalPath: string }
  jsonLdGraph: Record<string, unknown>
}>()

const siteOrigin = ref('')

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  if (typeof document === 'undefined') return
  const id = 'ld-json-locations-index'
  if (document.getElementById(id)) return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.setAttribute('data-ld', 'locations-index')
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  document.getElementById('ld-json-locations-index')?.remove()
})
</script>

<template>
  <div class="loc-page pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description" />
      <meta name="keywords" :content="seo.keywords" />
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
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color" />
    </Head>

    <PublicSiteNavbar current-page="locations" />

    <main class="loc-main">
      <section class="loc-hero" data-on-dark>
        <div class="loc-hero__media" aria-hidden="true" />
        <div class="loc-hero__inner">
          <p class="loc-hero__brand">{{ displayName }}</p>
          <h1 class="loc-hero__title">فروعنا في مصر</h1>
          <p class="loc-hero__lead">
            اختر أقرب فرع لخدمات احترافية بالقرب منك.
          </p>
        </div>
      </section>

      <section class="loc-section">
        <div class="loc-grid">
          <article
            v-for="b in branches"
            :key="b.slug"
            class="loc-card"
          >
            <div class="loc-card__head">
              <h2 class="loc-card__title">{{ b.label }}</h2>
              <span v-if="b.locality || b.governorate" class="loc-card__area">
                {{ [b.locality, b.governorate].filter(Boolean).join('، ') }}
              </span>
            </div>
            <p class="loc-card__address">{{ b.address }}</p>
            <div class="loc-card__actions">
              <a :href="`/locations/${b.slug}`" class="loc-btn loc-btn--primary">تفاصيل الفرع</a>
              <a
                v-if="b.map_url"
                :href="b.map_url"
                target="_blank"
                rel="noopener noreferrer"
                class="loc-btn loc-btn--ghost"
              >عرض على الخريطة</a>
              <a
                v-if="b.telephone"
                :href="`tel:${b.telephone}`"
                class="loc-btn loc-btn--ghost"
              >اتصل الآن</a>
            </div>
          </article>
        </div>
      </section>

      <section v-if="services.length" class="loc-services">
        <h2 class="loc-services__title">خدماتنا في كل الفروع</h2>
        <ul class="loc-services__list">
          <li v-for="s in services" :key="s.id">
            <a :href="`/services/${s.slug}`">{{ s.title }}</a>
          </li>
        </ul>
      </section>

      <section class="loc-cta">
        <h2 class="loc-cta__title">هل تبحث عن فرع قريب منك؟</h2>
        <p class="loc-cta__sub">احجز استشارة مجانية مع فريق {{ displayName }} اليوم.</p>
        <a href="/#contact" class="loc-btn loc-btn--white">احجز استشارة مجانية</a>
      </section>
    </main>

    <PublicSiteFooter />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/public-elite' as *;
@use '@/styles/public-site-responsive' as *;

$p: var(--brand-secondary);
$tx: #0f172a;
$mu: #64748b;

.loc-page {
  @include pe-page-shell;
}

.loc-main { flex: 1; }

.loc-hero {
  position: relative;
  overflow: hidden;
  background: var(--brand-secondary);
  color: #fff;
  padding: 120px clamp(16px, 4vw, 40px) 64px;
}

.loc-hero__media {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(ellipse 50% 60% at 80% 15%, rgba(var(--brand-primary-rgb), 0.4), transparent 60%),
    linear-gradient(120deg, rgba(var(--brand-secondary-rgb), 0.95) 0%, rgba(var(--brand-secondary-rgb), 0.86) 100%),
    url('/images/landing-hero.webp') center / cover no-repeat;
  pointer-events: none;
}

.loc-hero__inner {
  position: relative;
  z-index: 1;
  max-width: 900px;
  margin: 0 auto;
}

.loc-hero__brand {
  margin: 0 0 0.75rem;
  font-size: clamp(2rem, 5vw, 3.2rem);
  font-weight: 800;
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.loc-hero__title {
  font-size: clamp(1.2rem, 2.4vw, 1.65rem);
  font-weight: 600;
  margin: 0 0 0.85rem;
  line-height: 1.4;
  opacity: 0.94;
}

.loc-hero__lead {
  margin: 0;
  font-size: 1.05rem;
  line-height: 1.7;
  opacity: 0.8;
  max-width: 36ch;
}

.loc-section {
  max-width: 1100px;
  margin: 0 auto;
  padding: 40px clamp(16px, 4vw, 40px);
}

.loc-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 20px;
}

.loc-card {
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 20px;
  padding: 26px;
  position: relative;
  overflow: hidden;
  box-shadow:
    0 1px 0 rgba(255, 255, 255, 0.8) inset,
    0 10px 28px rgba(15, 23, 42, 0.05);
  transition:
    transform 0.5s $pe-ease,
    box-shadow 0.5s $pe-ease,
    border-color 0.3s ease;

  &::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(120deg, transparent 28%, rgba(255, 255, 255, 0.5) 48%, transparent 68%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-8px);
      border-color: rgba(var(--brand-secondary-rgb), 0.18);
      box-shadow: 0 22px 48px rgba(var(--brand-secondary-rgb), 0.12);

      &::before {
        opacity: 1;
        animation: pe-shine 1.05s linear;
      }
    }
  }
}

.loc-card__title {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 800;
  color: $p;
}

.loc-card__area {
  display: inline-block;
  margin-top: 8px;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(var(--brand-secondary-rgb), 0.07);
  color: $p;
  font-size: 0.82rem;
  font-weight: 700;
}

.loc-card__address {
  margin: 16px 0 18px;
  line-height: 1.75;
  color: rgba(15, 23, 42, 0.82);
}

.loc-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.loc-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 10px 16px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.9rem;
  text-decoration: none;
  transition:
    transform 0.4s $pe-ease,
    box-shadow 0.4s $pe-ease,
    background 0.25s ease,
    opacity 0.2s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 22px rgba(var(--brand-secondary-rgb), 0.14);
    }
  }
}

.loc-btn--primary { background: $p; color: #fff; }
.loc-btn--ghost { background: rgba(var(--brand-secondary-rgb), 0.08); color: $p; }
.loc-btn--white { background: #fff; color: $p; }

.loc-services {
  max-width: 1100px;
  margin: 0 auto;
  padding: 0 clamp(16px, 4vw, 40px) 32px;
}

.loc-services__title {
  font-size: 1.25rem;
  margin: 0 0 12px;
  color: $p;
}

.loc-services__list {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 18px;
  list-style: none;
  margin: 0;
  padding: 0;
}

.loc-services__list a {
  color: $p;
  text-decoration: none;
  font-weight: 600;
}

.loc-cta {
  max-width: 1100px;
  margin: 0 auto 40px;
  padding: 36px clamp(16px, 4vw, 40px);
  background:
    radial-gradient(ellipse 50% 80% at 90% 10%, rgba(var(--brand-accent-rgb), 0.28), transparent 55%),
    linear-gradient(135deg, var(--brand-secondary) 0%, $p 55%, var(--brand-secondary) 100%);
  color: #fff;
  border-radius: 22px;
  text-align: center;
}

.loc-cta__title { margin: 0 0 8px; font-size: 1.3rem; }
.loc-cta__sub { margin: 0 0 18px; opacity: 0.9; }
</style>
