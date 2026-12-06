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
    address: string
    locality: string
    governorate: string
    map_url?: string | null
    telephone?: string | null
  }
  services: Array<{
    id: number
    title: string
    slug: string
    description?: string | null
    icon?: string | null
    category?: string | null
  }>
  seo: { title: string; description: string; keywords: string; canonicalPath: string }
  jsonLdGraph: Record<string, unknown>
}>()

const siteOrigin = ref('')

const areaLabel = computed(() => `${props.branch.locality}، ${props.branch.governorate}`)

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  if (typeof document === 'undefined') return
  const id = 'ld-json-location-show'
  if (document.getElementById(id)) return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.setAttribute('data-ld', 'location-show')
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  document.getElementById('ld-json-location-show')?.remove()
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
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color" />
    </Head>

    <PublicSiteNavbar current-page="locations" />

    <main class="loc-main">
      <nav class="loc-breadcrumb" aria-label="مسار التنقل">
        <a href="/">الرئيسية</a>
        <span aria-hidden="true"> / </span>
        <a href="/locations">الفروع</a>
        <span aria-hidden="true"> / </span>
        <span>{{ branch.label }}</span>
      </nav>

      <section class="loc-hero loc-hero--compact" data-on-dark>
        <div class="loc-hero__inner">
          <p class="loc-hero__brand">{{ displayName }}</p>
          <h1 class="loc-hero__title">{{ branch.label }}</h1>
          <p class="loc-hero__lead">
            {{ branding.websiteDescription || `خدمات ${displayName} في ${areaLabel}.` }}
          </p>
          <div class="loc-hero__actions">
            <a href="/#contact" class="loc-btn loc-btn--white">احجز استشارة مجانية</a>
            <a
              v-if="branch.map_url"
              :href="branch.map_url"
              target="_blank"
              rel="noopener noreferrer"
              class="loc-btn loc-btn--ghost-white"
            >عرض على الخريطة</a>
            <a
              v-if="branch.telephone"
              :href="`tel:${branch.telephone}`"
              class="loc-btn loc-btn--ghost-white"
            >اتصل الآن</a>
          </div>
        </div>
      </section>

      <section class="loc-detail">
        <div class="loc-detail__card">
          <h2 class="loc-detail__title">عنوان الفرع</h2>
          <p class="loc-detail__text">{{ branch.address }}</p>
          <div class="loc-detail__meta">
            <p v-if="branch.telephone">
              <strong>هاتف:</strong>
              <a :href="`tel:${branch.telephone}`">{{ branch.telephone }}</a>
            </p>
            <p><strong>المنطقة:</strong> {{ areaLabel }}</p>
          </div>
        </div>

        <div class="loc-detail__card">
          <h2 class="loc-detail__title">لماذا تختار {{ displayName }} في {{ branch.locality }}؟</h2>
          <ul class="loc-detail__list">
            <li>خبرة عملية موثوقة في {{ areaLabel }}</li>
            <li>عملاء يثقون بخدمات {{ displayName }}</li>
            <li>تنفيذ دقيق وفق احتياجات أعمالك</li>
            <li>استشارات مهنية ومتابعة مستمرة</li>
            <li>سرية تامة لبيانات العملاء</li>
          </ul>
        </div>
      </section>

      <section v-if="services.length" class="loc-section">
        <h2 class="loc-section__title">خدماتنا في {{ branch.locality }}</h2>
        <div class="loc-grid">
          <article
            v-for="s in services"
            :key="s.id"
            class="loc-card"
          >
            <h3 class="loc-card__title">{{ s.title }}</h3>
            <p v-if="s.description" class="loc-card__address">{{ s.description }}</p>
            <div class="loc-card__actions">
              <a :href="`/locations/${branch.slug}/${s.slug}`" class="loc-btn loc-btn--primary">
                {{ s.title }} في {{ branch.locality }}
              </a>
              <a :href="`/services/${s.slug}`" class="loc-btn loc-btn--ghost">تفاصيل الخدمة</a>
            </div>
          </article>
        </div>
      </section>

      <section class="loc-faq">
        <h2 class="loc-faq__title">أسئلة شائعة عن {{ displayName }} في {{ branch.locality }}</h2>
        <details class="loc-faq__item">
          <summary>أين يقع {{ displayName }} في {{ areaLabel }}؟</summary>
          <p>يقع الفرع على العنوان: {{ branch.address }}.</p>
        </details>
        <details class="loc-faq__item">
          <summary>ما الخدمات المتاحة في {{ branch.locality }}؟</summary>
          <p>نقدم إعداد القوائم المالية، مراجعة الحسابات، الإقرارات الضريبية، الاستشارات المالية، تأسيس الشركات، وإدارة الحسابات.</p>
        </details>
        <details class="loc-faq__item">
          <summary>هل يمكن حجز استشارة مجانية؟</summary>
          <p>نعم، يمكنك حجز استشارة مجانية عبر نموذج التواصل في الموقع أو الاتصال بأرقام الفرع مباشرة.</p>
        </details>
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

.loc-main { flex: 1; max-width: 1100px; margin: 0 auto; width: 100%; padding: 0 clamp(16px, 4vw, 40px) 40px; }

@media (max-width: 768px) {
  .loc-main {
    padding: 0 max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) max(28px, env(safe-area-inset-bottom, 0px));
  }
  .loc-hero {
    padding: 100px max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) 48px;
    border-radius: 18px;
  }
}

.loc-breadcrumb {
  padding: 20px 0 8px;
  font-size: 0.9rem;
  color: $mu;
}

.loc-breadcrumb a { color: $p; text-decoration: none; }

.loc-hero {
  position: relative;
  overflow: hidden;
  background:
    radial-gradient(ellipse 55% 70% at 88% 12%, rgba(var(--brand-accent-rgb), 0.3), transparent 55%),
    linear-gradient(135deg, var(--brand-secondary) 0%, $p 52%, var(--brand-secondary) 100%);
  color: #fff;
  border-radius: 22px;
  padding: 40px 30px;
  margin-bottom: 24px;
}

.loc-hero__brand {
  margin: 0 0 0.55rem;
  font-size: clamp(1.7rem, 4vw, 2.4rem);
  font-weight: 800;
  line-height: 1.15;
}

.loc-hero__title {
  font-size: clamp(1.15rem, 2.5vw, 1.45rem);
  font-weight: 600;
  margin: 0 0 10px;
  line-height: 1.4;
  opacity: 0.95;
}

.loc-hero__lead { margin: 0 0 18px; line-height: 1.7; opacity: 0.86; max-width: 40ch; }

.loc-hero__actions { display: flex; flex-wrap: wrap; gap: 10px; }

.loc-btn--white { background: #fff; color: $p; border-radius: 999px; font-weight: 700; }
.loc-btn--ghost-white {
  background: rgba(255, 255, 255, 0.1);
  color: #fff;
  border: 1px solid rgba(255, 255, 255, 0.35);
  border-radius: 999px;
  font-weight: 700;
}

.loc-detail {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 16px;
  margin-bottom: 28px;
}

.loc-detail__card {
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  padding: 22px;
}

.loc-detail__title { margin: 0 0 10px; color: $p; font-size: 1.1rem; }
.loc-detail__text, .loc-detail__meta p { margin: 0 0 8px; line-height: 1.7; }

.loc-detail__list {
  margin: 0;
  padding-inline-start: 20px;
  line-height: 1.8;
}

.loc-section__title { margin: 0 0 16px; color: $p; font-size: 1.25rem; }

.loc-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
}

.loc-card {
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  padding: 20px;
  transition:
    transform 0.45s cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 0.45s cubic-bezier(0.22, 1, 0.36, 1),
    border-color 0.3s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-6px);
      border-color: rgba(var(--brand-secondary-rgb), 0.16);
      box-shadow: 0 18px 40px rgba(var(--brand-secondary-rgb), 0.1);
    }
  }
}

.loc-card__title { margin: 0 0 8px; font-size: 1.05rem; color: $p; }
.loc-card__address { margin: 0 0 14px; color: $mu; line-height: 1.6; font-size: 0.92rem; }
.loc-card__actions { display: flex; flex-wrap: wrap; gap: 8px; }

.loc-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 9px 14px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.88rem;
  text-decoration: none;
  transition:
    transform 0.4s cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 0.4s cubic-bezier(0.22, 1, 0.36, 1),
    background 0.25s ease;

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
.loc-btn--ghost-white { background: rgba(255, 255, 255, 0.15); color: #fff; }

.loc-faq {
  margin-top: 28px;
  background: #fff;
  border-radius: 14px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  padding: 22px;
}

.loc-faq__title { margin: 0 0 14px; color: $p; font-size: 1.15rem; }

.loc-faq__item {
  border-top: 1px solid rgba(15, 23, 42, 0.08);
  padding: 12px 0;
}

.loc-faq__item summary {
  cursor: pointer;
  font-weight: 600;
  color: $tx;
}

.loc-faq__item p {
  margin: 10px 0 0;
  color: $mu;
  line-height: 1.7;
}
</style>
