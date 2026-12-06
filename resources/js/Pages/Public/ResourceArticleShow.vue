<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PublicSiteNavbar from '@/components/public/PublicSiteNavbar.vue'
import PublicSiteFooter from '@/components/public/PublicSiteFooter.vue'

definePage({
  meta: {
    layout: 'blank',
    public: true,
    hideBlankFooter: true,
  },
})


const { displayName, logoUrl, branding } = useBranding()
const props = defineProps<{
  article: {
    id: number
    title: string
    slug: string
    content: string
    keywords: string | null
    published_at: string | null
    cover_image_url: string | null
    show_cta_button: boolean
    cta_button_text: string
    primary_site_service: { id: number; title: string; slug: string } | null
    faq_json: Array<{ question: string; answer: string }> | null
  }
  seo: { title: string; description: string; canonicalPath: string; coverImageUrl?: string | null }
  jsonLdGraph: Record<string, unknown>
}>()

const siteOrigin = ref('')
const bodyReady  = ref(false)
const keywords   = computed(() => props.article.keywords || `مقالات، ${displayName.value}، إرشادات`)

const page = usePage()
const sectionNavLabel = computed(() => {
  const s = (page.props as { blog_section?: { section_label?: string } }).blog_section?.section_label
  const t = (s && String(s).trim()) || ''
  return t || 'المقالات'
})

// ── CTA Form state ─────────────────────────────────────────────────────────
const showCtaForm  = ref(false)
const formName     = ref('')
const formPhone    = ref('')
const formEmail    = ref('')
const formMessage  = ref('')
const formErrors   = ref<Record<string, string>>({})
const formLoading  = ref(false)
const formSuccess  = ref(false)
const formErrorMsg = ref('')

async function submitLead() {
  formErrors.value = {}
  formErrorMsg.value = ''

  if (!formName.value.trim()) {
    formErrors.value.name = 'الاسم مطلوب.'
    return
  }
  if (!formPhone.value.trim()) {
    formErrors.value.phone = 'رقم الهاتف مطلوب.'
    return
  }

  formLoading.value = true

  try {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''

    const res = await fetch(`/resources/${props.article.slug}/register`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify({
        name:    formName.value,
        phone:   formPhone.value,
        email:   formEmail.value || undefined,
        message: formMessage.value || undefined,
      }),
    })

    const data = await res.json()

    if (!res.ok) {
      if (data.errors) {
        formErrors.value = Object.fromEntries(
          Object.entries(data.errors).map(([k, v]) => [k, Array.isArray(v) ? (v as string[])[0] : String(v)]),
        )
      }
      else {
        formErrorMsg.value = data.message || 'حدث خطأ، حاول مرة أخرى.'
      }
      return
    }

    formSuccess.value = true
  }
  catch {
    formErrorMsg.value = 'حدث خطأ في الاتصال، حاول مرة أخرى.'
  }
  finally {
    formLoading.value = false
  }
}

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  requestAnimationFrame(() => { bodyReady.value = true })

  if (typeof document === 'undefined') return
  const id = 'ld-json-resource-article'
  if (document.getElementById(id)) return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.setAttribute('data-ld', 'resource-article')
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  document.getElementById('ld-json-resource-article')?.remove()
})
</script>

<template>
  <div class="ap pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description" />
      <meta name="keywords" :content="keywords" />
      <link rel="canonical" :href="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:type" content="article" />
      <meta property="og:title" :content="seo.title" />
      <meta property="og:description" :content="seo.description" />
      <meta property="og:url" :content="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''" />
      <meta property="og:image" :content="seo.coverImageUrl || (logoUrl)" />
      <meta property="og:locale" content="ar_EG" />
      <meta name="twitter:card" content="summary_large_image" />
      <meta name="twitter:title" :content="seo.title" />
      <meta name="twitter:description" :content="seo.description" />
      <meta name="twitter:image" :content="seo.coverImageUrl || (logoUrl)" />
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color" />
    </Head>

    <PublicSiteNavbar current-page="article" />

    <!-- ══ HERO ══════════════════════════════════════════════════════════════ -->
    <section class="ap__hero" data-on-dark :class="{ 'ap__hero--no-cover': !article.cover_image_url }">
      <img
        v-if="article.cover_image_url"
        :src="article.cover_image_url"
        :alt="article.title"
        class="ap__hero-bg"
        loading="eager"
        decoding="async"
      />
      <div class="ap__hero-overlay" />

        <div class="ap__hero-inner">
        <!-- Breadcrumb -->
        <nav class="ap__breadcrumb" aria-label="مسار التنقل">
          <a href="/">الرئيسية</a>
          <span class="ap__bc-sep" aria-hidden="true">/</span>
          <a href="/resources">{{ sectionNavLabel }}</a>
          <span class="ap__bc-sep" aria-hidden="true">/</span>
          <span class="ap__bc-current">{{ article.title }}</span>
        </nav>

        <p class="ap__hero-brand">{{ displayName }}</p>
        <h1 class="ap__hero-title">{{ article.title }}</h1>

        <div class="ap__hero-meta">
          <span v-if="article.published_at" class="ap__meta-chip">
            {{ new Date(article.published_at).toLocaleDateString('ar-EG') }}
          </span>
          <a
            v-if="article.primary_site_service"
            :href="`/services/${article.primary_site_service.slug}`"
            class="ap__meta-chip ap__meta-chip--service"
          >
            {{ article.primary_site_service.title }}
          </a>
        </div>
      </div>
    </section>

    <!-- ══ BODY ══════════════════════════════════════════════════════════════ -->
    <main class="ap__main">
      <div class="ap__layout">

        <!-- ── Article column ──────────────────────────────────────────────── -->
        <article class="ap__article">

          <!-- Body -->
          <div
            v-show="bodyReady"
            class="ap__body resource-prose"
            v-html="article.content"
          />

          <!-- FAQ -->
          <section v-if="article.faq_json?.length" class="ap__faq" aria-labelledby="faq-h">
            <h2 id="faq-h" class="ap__section-title">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
              </svg>
              أسئلة شائعة
            </h2>
            <div class="ap__faq-list">
              <details v-for="(f, i) in article.faq_json" :key="i" class="ap__details">
                <summary>
                  <span>{{ f.question }}</span>
                  <svg class="ap__details-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                </summary>
                <p>{{ f.answer }}</p>
              </details>
            </div>
          </section>

          <!-- ── CTA Section (Mobile — shown inside article on small screens) ── -->
          <section v-if="article.show_cta_button" class="ap__cta-mobile" aria-label="التسجيل">
            <div v-if="formSuccess" class="cta-success">
              <div class="cta-success__icon">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M22 11.08V12a10 10 0 11-5.93-9.14" /><polyline points="22 4 12 14.01 9 11.01" />
                </svg>
              </div>
              <h3 class="cta-success__title">تم تسجيل طلبك بنجاح!</h3>
              <p class="cta-success__text">شكراً لاهتمامك، سيتواصل معك فريقنا قريباً.</p>
            </div>
            <div v-else-if="!showCtaForm" class="cta-banner">
              <div class="cta-banner__content">
                <div class="cta-banner__icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" /><circle cx="9" cy="7" r="4" />
                    <path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75" />
                  </svg>
                </div>
                <div class="cta-banner__text">
                  <strong>هل تريد الاستفادة من خدماتنا؟</strong>
                  <p>سجّل بياناتك وسنتواصل معك.</p>
                </div>
              </div>
              <button class="cta-banner__btn" type="button" @click="showCtaForm = true">
                {{ article.cta_button_text || 'سجل معانا' }}
              </button>
            </div>
            <div v-else class="cta-form-wrap">
              <div class="cta-form-header">
                <h3 class="cta-form-header__title">{{ article.cta_button_text || 'سجل معانا' }}</h3>
                <button class="cta-form-header__close" type="button" @click="showCtaForm = false">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <line x1="18" y1="6" x2="6" y2="18" /><line x1="6" y1="6" x2="18" y2="18" />
                  </svg>
                </button>
              </div>
              <form class="cta-form" @submit.prevent="submitLead">
                <p v-if="formErrorMsg" class="cta-form__error-msg">{{ formErrorMsg }}</p>
                <div class="cta-form__row">
                  <div class="cta-form__field">
                    <label class="cta-form__label">الاسم <span class="cta-form__required">*</span></label>
                    <input v-model="formName" type="text" class="cta-form__input" :class="{ 'cta-form__input--error': formErrors.name }" placeholder="الاسم الكامل" autocomplete="name" />
                    <span v-if="formErrors.name" class="cta-form__err">{{ formErrors.name }}</span>
                  </div>
                  <div class="cta-form__field">
                    <label class="cta-form__label">الهاتف <span class="cta-form__required">*</span></label>
                    <input v-model="formPhone" type="tel" class="cta-form__input" :class="{ 'cta-form__input--error': formErrors.phone }" placeholder="01xxxxxxxxx" autocomplete="tel" dir="ltr" />
                    <span v-if="formErrors.phone" class="cta-form__err">{{ formErrors.phone }}</span>
                  </div>
                </div>
                <div class="cta-form__field">
                  <label class="cta-form__label">البريد الإلكتروني (اختياري)</label>
                  <input v-model="formEmail" type="email" class="cta-form__input" placeholder="example@email.com" autocomplete="email" dir="ltr" />
                </div>
                <div class="cta-form__field">
                  <label class="cta-form__label">رسالتك (اختياري)</label>
                  <textarea v-model="formMessage" class="cta-form__input cta-form__textarea" placeholder="اكتب استفسارك..." rows="3" />
                </div>
                <button type="submit" class="cta-form__submit" :disabled="formLoading">
                  <span v-if="formLoading" class="cta-form__spinner" />
                  <span v-else>إرسال الطلب</span>
                </button>
                <p class="cta-form__privacy">بياناتك آمنة ولن تُشارك مع أي جهة خارجية.</p>
              </form>
            </div>
          </section>

          <!-- Standard CTA (no registration) — mobile -->
          <aside v-if="!article.show_cta_button" class="ap__cta-std-mobile" aria-label="دعوة لاتخاذ إجراء">
            <p class="ap__cta-text">هل تحتاج مساعدة في تطبيق ذلك على شركتك؟</p>
            <div class="ap__cta-btns">
              <a
                :href="`/?service=${encodeURIComponent(article.primary_site_service?.title || article.title)}#contact`"
                class="ap__btn"
              >اطلب استشارة</a>
              <a v-if="article.primary_site_service" :href="`/services/${article.primary_site_service.slug}`" class="ap__btn ap__btn--ghost">صفحة الخدمة</a>
            </div>
          </aside>

        </article>

        <!-- ── Sticky Sidebar ──────────────────────────────────────────────── -->
        <aside class="ap__sidebar">

          <!-- CTA Card (with form) -->
          <div v-if="article.show_cta_button" class="ap__sidebar-cta">
            <div v-if="formSuccess" class="cta-success">
              <div class="cta-success__icon">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M22 11.08V12a10 10 0 11-5.93-9.14" /><polyline points="22 4 12 14.01 9 11.01" />
                </svg>
              </div>
              <h3 class="cta-success__title">تم تسجيل طلبك!</h3>
              <p class="cta-success__text">سيتواصل معك فريقنا قريباً.</p>
            </div>

            <template v-else>
              <div class="ap__sidebar-cta-head">
                <div class="ap__sidebar-cta-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" /><circle cx="9" cy="7" r="4" />
                    <path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75" />
                  </svg>
                </div>
                <div>
                  <h3 class="ap__sidebar-cta-title">هل تريد الاستفادة؟</h3>
                  <p class="ap__sidebar-cta-sub">سجّل بياناتك وسنتواصل معك</p>
                </div>
              </div>

              <form class="cta-form cta-form--sidebar" @submit.prevent="submitLead">
                <p v-if="formErrorMsg" class="cta-form__error-msg">{{ formErrorMsg }}</p>
                <div class="cta-form__field">
                  <label class="cta-form__label">الاسم <span class="cta-form__required">*</span></label>
                  <input v-model="formName" type="text" class="cta-form__input" :class="{ 'cta-form__input--error': formErrors.name }" placeholder="الاسم الكامل" autocomplete="name" />
                  <span v-if="formErrors.name" class="cta-form__err">{{ formErrors.name }}</span>
                </div>
                <div class="cta-form__field">
                  <label class="cta-form__label">الهاتف <span class="cta-form__required">*</span></label>
                  <input v-model="formPhone" type="tel" class="cta-form__input" :class="{ 'cta-form__input--error': formErrors.phone }" placeholder="01xxxxxxxxx" autocomplete="tel" dir="ltr" />
                  <span v-if="formErrors.phone" class="cta-form__err">{{ formErrors.phone }}</span>
                </div>
                <div class="cta-form__field">
                  <label class="cta-form__label">البريد (اختياري)</label>
                  <input v-model="formEmail" type="email" class="cta-form__input" placeholder="example@email.com" autocomplete="email" dir="ltr" />
                </div>
                <div class="cta-form__field">
                  <label class="cta-form__label">رسالتك (اختياري)</label>
                  <textarea v-model="formMessage" class="cta-form__input cta-form__textarea" placeholder="اكتب استفسارك..." rows="3" />
                </div>
                <button type="submit" class="cta-form__submit" :disabled="formLoading">
                  <span v-if="formLoading" class="cta-form__spinner" />
                  <span v-else>{{ article.cta_button_text || 'إرسال الطلب' }}</span>
                </button>
                <p class="cta-form__privacy">بياناتك آمنة ولن تُشارك مع أي جهة.</p>
              </form>
            </template>
          </div>

          <!-- Standard CTA (no registration) -->
          <div v-if="!article.show_cta_button" class="ap__sidebar-std-cta">
            <p class="ap__cta-text">هل تحتاج مساعدة في تطبيق ذلك على شركتك؟</p>
            <div class="ap__cta-btns">
              <a
                :href="`/?service=${encodeURIComponent(article.primary_site_service?.title || article.title)}#contact`"
                class="ap__btn ap__btn--full"
              >اطلب استشارة</a>
              <a v-if="article.primary_site_service" :href="`/services/${article.primary_site_service.slug}`" class="ap__btn ap__btn--ghost ap__btn--full">صفحة الخدمة</a>
            </div>
          </div>

          <!-- Related service card -->
          <div v-if="article.primary_site_service" class="ap__sidebar-service">
            <p class="ap__sidebar-service-label">الخدمة المرتبطة</p>
            <a :href="`/services/${article.primary_site_service.slug}`" class="ap__sidebar-service-link">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
              {{ article.primary_site_service.title }}
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="ap__arrow-icon"><polyline points="9 18 15 12 9 6"/></svg>
            </a>
          </div>

          <!-- Share -->
          <div class="ap__sidebar-share">
            <p class="ap__sidebar-service-label">شارك المقال</p>
            <div class="ap__share-btns">
              <a
                :href="`https://wa.me/?text=${encodeURIComponent(article.title + ' ' + (siteOrigin + seo.canonicalPath))}`"
                target="_blank" rel="noopener noreferrer"
                class="ap__share-btn ap__share-btn--wa"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                واتساب
              </a>
              <a
                :href="`https://twitter.com/intent/tweet?text=${encodeURIComponent(article.title)}&url=${encodeURIComponent(siteOrigin + seo.canonicalPath)}`"
                target="_blank" rel="noopener noreferrer"
                class="ap__share-btn ap__share-btn--tw"
              >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.737-8.835L1.254 2.25H8.08l4.253 5.622zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                تويتر
              </a>
            </div>
          </div>
        </aside>
      </div>
    </main>

    <PublicSiteFooter />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/public-site-responsive' as *;
@use '@/styles/public-elite' as *;

// ─── Root ────────────────────────────────────────────────────────────────────
.ap {
  @include pe-page-shell;
  background: #f1f5f9;
}

// ─── Hero ─────────────────────────────────────────────────────────────────────
.ap__hero {
  position: relative;
  width: 100%;
  min-height: 380px;
  display: flex;
  align-items: flex-end;
  margin-top: 64px; // navbar height
  overflow: hidden;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary) 50%, var(--brand-primary) 100%);

  @media (max-width: 768px) {
    min-height: 300px;
    margin-top: 56px;
  }

  @media (max-width: 480px) {
    min-height: 260px;
  }
}

.ap__hero--no-cover {
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary) 40%, var(--brand-primary) 100%);
}

.ap__hero-bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.ap__hero-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    to top,
    rgba(var(--brand-secondary-rgb), 0.95) 0%,
    rgba(var(--brand-secondary-rgb), 0.7) 40%,
    rgba(var(--brand-secondary-rgb), 0.35) 70%,
    rgba(var(--brand-secondary-rgb), 0.15) 100%
  );
}

.ap__hero-inner {
  position: relative;
  z-index: 1;
  width: 100%;
  max-width: 1440px;
  margin: 0 auto;
  padding: 32px 48px 40px;

  @media (max-width: 1280px) {
    padding: 28px 32px 36px;
  }

  @media (max-width: 768px) {
    padding: 20px 20px 28px;
  }

  @media (max-width: 480px) {
    padding: 16px 14px 22px;
  }
}

.ap__breadcrumb {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: 0.82rem;
  margin-bottom: 14px;
  color: rgba(255,255,255,0.65);

  a {
    color: rgba(255,255,255,0.75);
    text-decoration: none;
    transition: color 0.15s;
    &:hover { color: #fff; }
  }
}

.ap__bc-sep {
  opacity: 0.45;
  font-size: 0.75rem;
}

.ap__bc-current {
  color: rgba(255,255,255,0.5);
  max-width: 240px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;

  @media (max-width: 480px) {
    max-width: 160px;
  }
}

.ap__hero-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(var(--brand-primary-rgb), 0.4);
  border: 1px solid rgba(255,255,255,0.2);
  border-radius: 20px;
  padding: 4px 12px;
  font-size: 0.78rem;
  color: rgba(255,255,255,0.9);
  margin-bottom: 12px;
  backdrop-filter: blur(8px);

  a {
    color: inherit;
    text-decoration: none;
    font-weight: 600;
    &:hover { color: #fff; }
  }
}

.ap__hero-brand {
  margin: 0 0 0.65rem;
  font-size: clamp(1.7rem, 4vw, 2.6rem);
  font-weight: 800;
  line-height: 1.1;
  color: #fff;
  letter-spacing: -0.02em;
  text-shadow: 0 8px 28px rgba(0, 0, 0, 0.28);
}

.ap__hero-title {
  font-size: clamp(1.1rem, 2vw, 1.55rem);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.94);
  margin: 0 0 16px;
  line-height: 1.4;
  max-width: 820px;
}

.ap__hero-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
}

.ap__meta-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.82rem;
  color: rgba(255,255,255,0.9);
  background: rgba(255,255,255,0.12);
  border: 1px solid rgba(255,255,255,0.2);
  border-radius: 999px;
  padding: 6px 12px;
  backdrop-filter: blur(8px);
  text-decoration: none;
  font-weight: 700;
  transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;

  &:hover {
    background: rgba(255,255,255,0.2);
    border-color: rgba(255,255,255,0.35);
    color: #fff;
  }

  &--service {
    background: rgba(var(--brand-primary-rgb), 0.3);
    color: #fff;
  }
}

// ─── Main layout ──────────────────────────────────────────────────────────────
.ap__main {
  flex: 1;
  width: 100%;
  max-width: 1440px;
  margin: 0 auto;
  padding: 40px 48px 64px;

  @media (max-width: 1280px) {
    padding: 36px 32px 56px;
  }

  @media (max-width: 1024px) {
    padding: 28px 24px 48px;
  }

  @media (max-width: 768px) {
    padding: 20px 16px 40px;
  }

  @media (max-width: 480px) {
    padding: 16px 12px 32px;
  }
}

.ap__layout {
  display: grid;
  grid-template-columns: 1fr 360px;
  gap: 32px;
  align-items: start;

  @media (max-width: 1200px) {
    grid-template-columns: 1fr 320px;
    gap: 24px;
  }

  @media (max-width: 960px) {
    grid-template-columns: 1fr;
    gap: 20px;
  }
}

// ─── Article card ─────────────────────────────────────────────────────────────
.ap__article {
  background: #fff;
  border-radius: 16px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06);
  overflow: hidden;
  min-width: 0;
}

.ap__body {
  padding: 36px 40px 32px;
  content-visibility: auto;
  contain-intrinsic-size: auto 600px;

  @media (max-width: 768px) {
    padding: 24px 20px;
  }

  @media (max-width: 480px) {
    padding: 18px 14px;
  }
}

// ─── Section title ────────────────────────────────────────────────────────────
.ap__section-title {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 1.15rem;
  font-weight: 800;
  color: var(--brand-secondary);
  margin: 0 0 16px;
}

// ─── FAQ ──────────────────────────────────────────────────────────────────────
.ap__faq {
  padding: 28px 40px 32px;
  border-top: 1px solid rgba(15, 23, 42, 0.07);

  @media (max-width: 768px) {
    padding: 24px 20px 28px;
  }

  @media (max-width: 480px) {
    padding: 20px 16px 24px;
  }
}

.ap__details {
  margin-bottom: 10px;
  border: 1px solid rgba(15, 23, 42, 0.1);
  border-radius: 12px;
  overflow: hidden;
  transition: box-shadow 0.2s;

  &[open] {
    box-shadow: 0 4px 16px rgba(var(--brand-secondary-rgb), 0.08);
    border-color: rgba(var(--brand-secondary-rgb), 0.18);
  }

  summary {
    cursor: pointer;
    font-weight: 700;
    color: #0f172a;
    list-style: none;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 14px 18px;
    user-select: none;
    transition: background 0.15s;

    &:hover { background: rgba(var(--brand-secondary-rgb), 0.03); }
    &::marker, &::-webkit-details-marker { display: none; }
  }

  p {
    margin: 0;
    padding: 0 18px 16px;
    color: #475569;
    line-height: 1.8;
    font-size: 0.92rem;
  }
}

.ap__details-arrow {
  flex-shrink: 0;
  transition: transform 0.2s;
  color: #94a3b8;

  details[open] & {
    transform: rotate(180deg);
  }
}

// ─── CTA (mobile only) ────────────────────────────────────────────────────────
.ap__cta-mobile,
.ap__cta-std-mobile {
  padding: 24px 40px 32px;
  border-top: 1px solid rgba(15, 23, 42, 0.07);
  display: none; // hidden on desktop, shown on mobile

  @media (max-width: 960px) {
    display: block;
  }

  @media (max-width: 768px) {
    padding: 20px 20px 28px;
  }

  @media (max-width: 480px) {
    padding: 16px 14px 22px;
  }
}

// ─── Sidebar ──────────────────────────────────────────────────────────────────
.ap__sidebar {
  display: flex;
  flex-direction: column;
  gap: 20px;
  position: sticky;
  top: 90px;

  @media (max-width: 960px) {
    display: none; // sidebar hidden on mobile, CTAs appear inline in article
  }
}

.ap__sidebar-cta {
  background: #fff;
  border-radius: 16px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06);
  overflow: hidden;
}

.ap__sidebar-cta-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 20px 20px 0;
  margin-bottom: 16px;
}

.ap__sidebar-cta-icon {
  width: 44px;
  height: 44px;
  background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  flex-shrink: 0;
}

.ap__sidebar-cta-title {
  font-size: 1rem;
  font-weight: 800;
  color: var(--brand-secondary);
  margin: 0 0 3px;
}

.ap__sidebar-cta-sub {
  font-size: 0.82rem;
  color: #64748b;
  margin: 0;
}

.ap__sidebar-std-cta {
  background: #fff;
  border-radius: 16px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06);
  padding: 20px;
  text-align: center;
}

.ap__sidebar-service {
  background: #fff;
  border-radius: 14px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
  padding: 16px 20px;
}

.ap__sidebar-service-label {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #94a3b8;
  margin: 0 0 10px;
}

.ap__sidebar-service-link {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--brand-secondary);
  font-weight: 700;
  font-size: 0.9rem;
  text-decoration: none;
  transition: color 0.15s;

  &:hover { color: var(--brand-primary); }
}

.ap__arrow-icon {
  margin-inline-start: auto;
  opacity: 0.5;
}

.ap__sidebar-share {
  background: #fff;
  border-radius: 14px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
  padding: 16px 20px;
}

.ap__share-btns {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

.ap__share-btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 8px 16px;
  border-radius: 10px;
  font-size: 0.83rem;
  font-weight: 700;
  text-decoration: none;
  transition: filter 0.15s, transform 0.15s;

  &:hover {
    filter: brightness(1.1);
    transform: translateY(-1px);
  }

  &--wa {
    background: #25d366;
    color: #fff;
  }

  &--tw {
    background: #0f172a;
    color: #fff;
  }
}

// ─── Standard CTA buttons ────────────────────────────────────────────────────
.ap__cta-text {
  font-weight: 600;
  color: #0f172a;
  margin: 0 0 14px;
  font-size: 0.92rem;
}

.ap__cta-btns {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  justify-content: center;
}

.ap__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 42px;
  padding: 0 20px;
  border-radius: 10px;
  font-weight: 700;
  font-size: 0.9rem;
  text-decoration: none;
  background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));
  color: #fff;
  transition: filter 0.15s, transform 0.15s;

  &:hover {
    filter: brightness(1.08);
    transform: translateY(-1px);
  }

  &--ghost {
    background: transparent;
    color: var(--brand-secondary);
    border: 2px solid rgba(var(--brand-secondary-rgb), 0.3);

    &:hover { background: rgba(var(--brand-secondary-rgb), 0.04); }
  }

  &--full {
    width: 100%;
  }
}

// ─── CTA Success ──────────────────────────────────────────────────────────────
.cta-success {
  padding: 24px;
  text-align: center;
  background: linear-gradient(135deg, #f0fdf4, #dcfce7);
  border-radius: 14px;
  border: 1px solid #86efac;

  &__icon {
    width: 52px;
    height: 52px;
    background: #22c55e;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    color: #fff;
  }

  &__title {
    font-size: 1rem;
    font-weight: 800;
    color: #15803d;
    margin: 0 0 6px;
  }

  &__text {
    font-size: 0.88rem;
    color: #166534;
    margin: 0;
    line-height: 1.6;
  }
}

// ─── CTA Banner (mobile) ──────────────────────────────────────────────────────
.cta-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 18px 22px;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-primary) 100%);
  border-radius: 14px;
  flex-wrap: wrap;

  &__content {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    flex: 1;
    min-width: 180px;
  }

  &__icon {
    width: 40px;
    height: 40px;
    background: rgba(255,255,255,0.15);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    flex-shrink: 0;
  }

  &__text {
    color: rgba(255,255,255,0.9);
    font-size: 0.87rem;
    line-height: 1.5;

    strong {
      display: block;
      font-size: 0.95rem;
      color: #fff;
      margin-bottom: 2px;
    }

    p { margin: 0; opacity: 0.8; }
  }

  &__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 22px;
    background: #fff;
    color: var(--brand-secondary);
    border-radius: 10px;
    font-weight: 800;
    font-size: 0.9rem;
    border: none;
    cursor: pointer;
    font-family: inherit;
    white-space: nowrap;
    transition: transform 0.15s, box-shadow 0.15s;

    &:hover {
      transform: translateY(-1px);
      box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    }
  }
}

// ─── CTA Form ─────────────────────────────────────────────────────────────────
.cta-form-wrap {
  background: #fff;
  border: 1.5px solid rgba(var(--brand-secondary-rgb), 0.12);
  border-radius: 14px;
  overflow: hidden;
}

.cta-form-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 18px;
  background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));

  &__title {
    color: #fff;
    font-size: 0.95rem;
    font-weight: 700;
    margin: 0;
  }

  &__close {
    width: 28px;
    height: 28px;
    background: rgba(255,255,255,0.15);
    border: none;
    border-radius: 7px;
    color: #fff;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s;

    &:hover { background: rgba(255,255,255,0.25); }
  }
}

.cta-form {
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 12px;

  &--sidebar {
    padding: 0 20px 20px;
  }

  &__row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;

    @media (max-width: 500px) {
      grid-template-columns: 1fr;
    }
  }

  &__field {
    display: flex;
    flex-direction: column;
    gap: 5px;
  }

  &__label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #334155;
  }

  &__required { color: #ef4444; }

  &__input {
    width: 100%;
    padding: 9px 13px;
    border: 1.5px solid rgba(15, 23, 42, 0.13);
    border-radius: 9px;
    font-size: 0.87rem;
    font-family: inherit;
    background: #f8fafc;
    color: #0f172a;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    box-sizing: border-box;

    &:focus {
      border-color: var(--brand-primary);
      box-shadow: 0 0 0 3px rgba(var(--brand-primary-rgb), 0.08);
      background: #fff;
    }

    &--error { border-color: #ef4444; }
    &::placeholder { color: #94a3b8; }
  }

  &__textarea {
    resize: vertical;
    min-height: 72px;
  }

  &__err {
    font-size: 0.76rem;
    color: #ef4444;
  }

  &__error-msg {
    padding: 9px 13px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 8px;
    color: #dc2626;
    font-size: 0.85rem;
    margin: 0;
  }

  &__submit {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 12px;
    background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 0.92rem;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    transition: filter 0.15s, transform 0.15s;

    &:hover:not(:disabled) {
      filter: brightness(1.08);
      transform: translateY(-1px);
    }

    &:disabled { opacity: 0.7; cursor: not-allowed; }
  }

  &__spinner {
    width: 16px;
    height: 16px;
    border: 2px solid rgba(255,255,255,0.35);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
  }

  &__privacy {
    font-size: 0.74rem;
    color: #94a3b8;
    text-align: center;
    margin: 0;
  }
}

@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>

<style lang="scss">
/* ── Article HTML content (from CMS) ── */
.resource-prose :deep(h1) {
  font-size: clamp(1.3rem, 2.5vw, 1.6rem);
  font-weight: 800;
  color: var(--brand-secondary);
  margin: 0 0 18px;
  line-height: 1.35;
}
.resource-prose :deep(h2) {
  font-size: clamp(1.05rem, 2vw, 1.2rem);
  font-weight: 800;
  color: var(--brand-secondary);
  margin: 28px 0 12px;
  padding-bottom: 8px;
  border-bottom: 2px solid rgba(var(--brand-secondary-rgb), 0.1);
}
.resource-prose :deep(h3) {
  font-size: 1.05rem;
  font-weight: 700;
  color: var(--brand-ink, var(--brand-secondary));
  margin: 20px 0 8px;
}
.resource-prose :deep(p) {
  margin: 0 0 16px;
  line-height: 1.9;
  color: #334155;
  font-size: 0.97rem;
}
.resource-prose :deep(ul),
.resource-prose :deep(ol) {
  margin: 0 0 16px;
  padding-right: 1.4rem;
}
.resource-prose :deep(li) {
  margin-bottom: 8px;
  line-height: 1.75;
  color: #334155;
  font-size: 0.97rem;
}
.resource-prose :deep(a) {
  color: var(--brand-primary);
  font-weight: 600;
  text-decoration: underline;
  text-underline-offset: 3px;
  &:hover { color: var(--brand-secondary); }
}
.resource-prose :deep(img) {
  max-width: 100%;
  height: auto;
  border-radius: 12px;
  margin: 14px 0;
  box-shadow: 0 4px 20px rgba(15,23,42,0.08);
}
.resource-prose :deep(blockquote) {
  border-right: 4px solid var(--brand-primary);
  margin: 18px 0;
  padding: 12px 18px;
  background: rgba(var(--brand-primary-rgb), 0.05);
  border-radius: 0 10px 10px 0;
  color: #334155;
  font-style: italic;
}
.resource-prose :deep(table) {
  width: 100%;
  border-collapse: collapse;
  margin: 16px 0;
  font-size: 0.91rem;
  display: block;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.resource-prose :deep(th) {
  background: var(--brand-secondary);
  color: #fff;
  padding: 10px 14px;
  text-align: right;
  font-weight: 700;
}
.resource-prose :deep(td) {
  padding: 9px 14px;
  border-bottom: 1px solid rgba(15,23,42,0.08);
  color: #334155;
}
.resource-prose :deep(tr:nth-child(even) td) {
  background: rgba(var(--brand-secondary-rgb),0.025);
}
.resource-prose :deep(code) {
  background: rgba(var(--brand-secondary-rgb),0.07);
  border-radius: 5px;
  padding: 2px 7px;
  font-size: 0.88em;
  color: var(--brand-secondary);
}
.resource-prose :deep(pre) {
  background: #0f172a;
  color: #e2e8f0;
  border-radius: 10px;
  padding: 16px 20px;
  overflow-x: auto;
  margin: 14px 0;

  code {
    background: transparent;
    color: inherit;
    padding: 0;
  }
}

@media (max-width: 560px) {
  .resource-prose :deep(h1) { font-size: 1.25rem; }
  .resource-prose :deep(h2) { font-size: 1.02rem; margin: 22px 0 10px; }
  .resource-prose :deep(h3) { font-size: 0.97rem; }
  .resource-prose :deep(p),
  .resource-prose :deep(li) { font-size: 0.95rem; line-height: 1.85; }
}
</style>
