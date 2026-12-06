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
  branch: {
    slug: string
    label: string
    locality: string
    governorate: string
    address: string
    telephone?: string | null
  }
  service: {
    id: number
    title: string
    slug: string
    description: string | null
    icon?: string | null
    category?: string | null
  }
  seo: { title: string; description: string; keywords: string; canonicalPath: string }
  jsonLdGraph: Record<string, unknown>
}>()

const siteOrigin = ref('')
const areaLabel = computed(() => `${props.branch.locality}، ${props.branch.governorate}`)

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  if (typeof document === 'undefined') return
  const id = 'ld-json-location-service-show'
  if (document.getElementById(id)) return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.setAttribute('data-ld', 'location-service-show')
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  document.getElementById('ld-json-location-service-show')?.remove()
})
</script>

<template>
  <div class="loc-page pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description" />
      <meta name="keywords" :content="seo.keywords" />
      <link rel="canonical" :href="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:type" content="article" />
      <meta property="og:title" :content="seo.title" />
      <meta property="og:description" :content="seo.description" />
      <meta property="og:url" :content="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:image" :content="logoUrl" />
      <meta property="og:locale" content="ar_EG" />
      <meta name="twitter:card" content="summary_large_image" />
      <meta name="twitter:title" :content="seo.title" />
      <meta name="twitter:description" :content="seo.description" />
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color" />
    </Head>

    <PublicSiteNavbar current-page="locations" />

    <main class="loc-main">
      <nav class="loc-breadcrumb" aria-label="مسار التنقل">
        <a href="/">الرئيسية</a>
        <span aria-hidden="true"> / </span>
        <a href="/locations">الفروع</a>
        <span aria-hidden="true"> / </span>
        <a :href="`/locations/${branch.slug}`">{{ branch.label }}</a>
        <span aria-hidden="true"> / </span>
        <span>{{ service.title }}</span>
      </nav>

      <section class="loc-hero loc-hero--compact" data-on-dark>
        <div class="loc-hero__inner">
          <p class="loc-hero__brand">{{ displayName }}</p>
          <h1 class="loc-hero__title">{{ service.title }} في {{ branch.locality }}</h1>
          <p v-if="service.description" class="loc-hero__lead">{{ service.description }}</p>
          <div class="loc-hero__actions">
            <a href="/#contact" class="loc-btn loc-btn--white">اطلب الخدمة الآن</a>
            <a :href="`/services/${service.slug}`" class="loc-btn loc-btn--ghost-white">تفاصيل الخدمة</a>
          </div>
        </div>
      </section>

      <section class="loc-detail">
        <div class="loc-detail__card">
          <h2 class="loc-detail__title">الفرع المقدّم للخدمة</h2>
          <p class="loc-detail__text"><strong>{{ branch.label }}</strong> — {{ branch.address }}</p>
          <p v-if="branch.telephone" class="loc-detail__text">
            هاتف: <a :href="`tel:${branch.telephone}`">{{ branch.telephone }}</a>
          </p>
        </div>
        <div class="loc-detail__card">
          <h2 class="loc-detail__title">لماذا {{ displayName }} لـ {{ service.title }}؟</h2>
          <ul class="loc-detail__list">
            <li>فريق متخصص ومدعوم بالخبرة</li>
            <li>التزام كامل باللوائح الضريبية المصرية</li>
            <li>متابعة مستمرة ودعم بعد تسليم الخدمة</li>
            <li>خبرة عملية مع الشركات في {{ branch.locality }} و{{ branch.governorate }}</li>
          </ul>
        </div>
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

.loc-main { flex: 1; max-width: 900px; margin: 0 auto; width: 100%; padding: 0 clamp(16px, 4vw, 40px) 40px; }

@media (max-width: 768px) {
  .loc-main {
    padding: 0 max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) max(28px, env(safe-area-inset-bottom, 0px));
  }
}
.loc-breadcrumb { padding: 20px 0 8px; font-size: 0.9rem; color: $mu; }
.loc-breadcrumb a { color: $p; text-decoration: none; }

.loc-hero {
  position: relative;
  overflow: hidden;
  background:
    radial-gradient(ellipse 55% 70% at 88% 12%, rgba(var(--brand-accent-rgb), 0.3), transparent 55%),
    linear-gradient(135deg, var(--brand-secondary) 0%, $p 52%, var(--brand-secondary) 100%);
  color: #fff;
  border-radius: 22px;
  padding: 36px 28px;
  margin-bottom: 20px;
}

.loc-hero__brand {
  margin: 0 0 0.5rem;
  font-size: clamp(1.6rem, 3.5vw, 2.2rem);
  font-weight: 800;
  line-height: 1.15;
}

.loc-hero__title {
  margin: 0 0 12px;
  font-size: clamp(1.15rem, 2.5vw, 1.45rem);
  font-weight: 600;
  line-height: 1.4;
  opacity: 0.95;
}

.loc-hero__lead { margin: 0 0 16px; line-height: 1.7; opacity: 0.86; max-width: 42ch; }
.loc-hero__actions { display: flex; flex-wrap: wrap; gap: 10px; }

.loc-btn--white,
.loc-btn--ghost-white {
  border-radius: 999px;
  font-weight: 700;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 10px 18px;
}

.loc-btn--white { background: #fff; color: $p; }
.loc-btn--ghost-white {
  background: rgba(255, 255, 255, 0.1);
  color: #fff;
  border: 1px solid rgba(255, 255, 255, 0.4);
}

.loc-detail {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 14px;
}

.loc-detail__card {
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  padding: 20px;
}

.loc-detail__title { margin: 0 0 10px; color: $p; }
.loc-detail__text { margin: 0 0 8px; line-height: 1.7; }
.loc-detail__list { margin: 0; padding-inline-start: 20px; line-height: 1.8; }

.loc-btn {
  display: inline-flex;
  padding: 9px 14px;
  border-radius: 10px;
  font-weight: 600;
  font-size: 0.88rem;
  text-decoration: none;
}

.loc-btn--white { background: #fff; color: $p; }
.loc-btn--ghost-white { background: rgba(255, 255, 255, 0.15); color: #fff; }
</style>
