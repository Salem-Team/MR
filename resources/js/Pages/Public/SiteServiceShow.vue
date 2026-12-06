<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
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

const { displayName, branding } = useBranding()
const props = withDefaults(
  defineProps<{
    service: {
      id: number
      title: string
      slug: string
      description: string | null
      icon: string | null
      category: string | null
    }
    relatedArticles?: Array<{ id: number; title: string; slug: string; published_at: string | null }>
    seo: { title: string; description: string; canonicalPath: string }
    jsonLdGraph: Record<string, unknown>
  }>(),
  { relatedArticles: () => [] },
)

const siteOrigin = ref('')
const formName = ref('')
const formPhone = ref('')
const _formMessage = ref('')
const formErrors = ref<Record<string, string>>({})
const formLoading = ref(false)
const formSuccess = ref(false)
const formErrorMsg = ref('')

async function submitServiceForm() {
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

    const res = await fetch('/landing/contact', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify({
        name: formName.value,
        phone: formPhone.value,
        message: _formMessage.value || `أرغب في الاستفسار عن خدمة: ${props.service.title}`,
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

const keywords = computed(
  () => `${props.service.title}، ${displayName.value}`,
)

onMounted(() => {
  siteOrigin.value = typeof window !== 'undefined' ? window.location.origin : ''
  _formMessage.value = `أرغب في الاستفسار عن خدمة: ${props.service.title}`
  if (typeof document === 'undefined')
    return
  const id = 'ld-json-service-show'
  if (document.getElementById(id))
    return
  const el = document.createElement('script')
  el.id = id
  el.type = 'application/ld+json'
  el.setAttribute('data-ld', 'public-service')
  el.textContent = JSON.stringify(props.jsonLdGraph)
  document.head.appendChild(el)
})

onUnmounted(() => {
  if (typeof document === 'undefined')
    return
  document.getElementById('ld-json-service-show')?.remove()
})
</script>

<template>
  <div class="ps-show-page pe-public-shell" dir="rtl">
    <Head :title="seo.title">
      <meta name="description" :content="seo.description">
      <meta name="keywords" :content="keywords">
      <link
        rel="canonical"
        :href="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''"
      >
      <meta property="og:type" content="article">
      <meta property="og:title" :content="seo.title">
      <meta property="og:description" :content="seo.description">
      <meta property="og:url" :content="siteOrigin ? `${siteOrigin}${seo.canonicalPath}` : ''">
      <meta property="og:locale" content="ar_EG">
      <meta name="twitter:card" content="summary_large_image">
      <meta name="twitter:title" :content="seo.title">
      <meta name="twitter:description" :content="seo.description">
      <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color">
    </Head>

    <PublicSiteNavbar current-page="services" />

    <section class="ps-hero" data-on-dark>
      <div class="ps-hero__media" aria-hidden="true" />
      <div class="ps-hero__inner">
        <nav class="ps-breadcrumb pe-reveal" aria-label="مسار التنقل">
          <a href="/">الرئيسية</a>
          <span aria-hidden="true"> / </span>
          <a href="/services">الخدمات</a>
          <span aria-hidden="true"> / </span>
          <span>{{ service.title }}</span>
        </nav>
        <p class="ps-hero__brand pe-reveal pe-reveal--d1">
          {{ displayName }}
        </p>
        <h1 class="ps-hero__title pe-reveal pe-reveal--d2">
          {{ service.title }}
        </h1>
        <p v-if="service.description" class="ps-hero__lead pe-reveal pe-reveal--d3">
          {{ service.description }}
        </p>
        <div class="ps-hero__actions pe-reveal pe-reveal--d3">
          <a href="#service-request-form" class="ps-hero__btn ps-hero__btn--primary">اطلب هذه الخدمة</a>
          <a href="/#contact" class="ps-hero__btn ps-hero__btn--ghost">استشارة مجانية</a>
        </div>
      </div>
    </section>

    <main class="ps-show-page__main">
      <section v-if="relatedArticles.length" class="ps-related" aria-labelledby="related-title">
        <h2 id="related-title" class="ps-related__title">
          مقالات ذات صلة
        </h2>
        <ul class="ps-related__list" role="list">
          <li v-for="a in relatedArticles" :key="a.id">
            <a :href="`/resources/${a.slug}`" class="ps-related__link">{{ a.title }}</a>
          </li>
        </ul>
      </section>

      <section id="service-request-form" class="ps-request-section" aria-labelledby="request-form-title">
        <div v-if="formSuccess" class="ps-form-success">
          <div class="ps-form-success__icon">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M22 11.08V12a10 10 0 11-5.93-9.14" /><polyline points="22 4 12 14.01 9 11.01" />
            </svg>
          </div>
          <h3 class="ps-form-success__title">
            تم استلام طلبك بنجاح!
          </h3>
          <p class="ps-form-success__text">
            شكراً لاهتمامك، سيتواصل معك فريقنا قريباً.
          </p>
        </div>

        <template v-else>
          <div class="ps-request-section__head">
            <p class="ps-request-section__eyebrow">
              طلب خدمة
            </p>
            <h2 id="request-form-title" class="ps-request-section__title">
              اطلب {{ service.title }}
            </h2>
            <p class="ps-request-section__sub">
              أكمل بياناتك وسيتواصل معك فريقنا خلال 24 ساعة.
            </p>
          </div>

          <form class="ps-req-form" novalidate @submit.prevent="submitServiceForm">
            <p v-if="formErrorMsg" class="ps-req-form__error-msg">
              {{ formErrorMsg }}
            </p>

            <div class="ps-req-form__row">
              <div class="ps-req-form__field">
                <label class="ps-req-form__label">الاسم <span class="ps-req-form__required">*</span></label>
                <input
                  v-model="formName"
                  type="text"
                  class="ps-req-form__input"
                  :class="{ 'ps-req-form__input--error': formErrors.name }"
                  placeholder="الاسم الكامل"
                  autocomplete="name"
                >
                <span v-if="formErrors.name" class="ps-req-form__err">{{ formErrors.name }}</span>
              </div>
              <div class="ps-req-form__field">
                <label class="ps-req-form__label">الهاتف <span class="ps-req-form__required">*</span></label>
                <input
                  v-model="formPhone"
                  type="tel"
                  class="ps-req-form__input"
                  :class="{ 'ps-req-form__input--error': formErrors.phone }"
                  placeholder="01xxxxxxxxx"
                  autocomplete="tel"
                  dir="ltr"
                >
                <span v-if="formErrors.phone" class="ps-req-form__err">{{ formErrors.phone }}</span>
              </div>
            </div>

            <div class="ps-req-form__field">
              <label class="ps-req-form__label">رسالتك</label>
              <textarea
                v-model="_formMessage"
                class="ps-req-form__input ps-req-form__textarea"
                placeholder="اكتب استفسارك..."
                rows="3"
              />
            </div>

            <div class="ps-req-form__actions">
              <button type="submit" class="ps-btn" :disabled="formLoading">
                <span v-if="formLoading" class="ps-btn__spinner" />
                <span v-else>إرسال الطلب</span>
              </button>
              <a href="/services" class="ps-btn ps-btn--ghost">العودة لقائمة الخدمات</a>
            </div>

            <p class="ps-req-form__privacy">
              بياناتك آمنة ولن تُشارك مع أي جهة خارجية.
            </p>
          </form>
        </template>
      </section>
    </main>

    <PublicSiteFooter />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/public-elite' as *;
@use '@/styles/public-site-responsive' as *;

$p: $pe-navy;
$tx: $pe-text;
$mu: $pe-muted;
$bd: rgba(15, 23, 42, 0.08);

.ps-show-page {
  @include pe-page-shell;
  background: linear-gradient(180deg, var(--brand-surface-warm, #f7f9fc) 0%, #eef3f9 100%);
}

.ps-hero {
  position: relative;
  overflow: hidden;
  color: #fff;
  padding: 120px 24px 64px;
}

.ps-hero__media {
  @include pe-hero-media;
}

.ps-hero__inner {
  position: relative;
  z-index: 1;
  max-width: 820px;
  margin: 0 auto;
}

.ps-breadcrumb {
  font-size: 0.85rem;
  color: rgba(255, 255, 255, 0.7);
  margin-bottom: 1.25rem;

  a {
    color: rgba(255, 255, 255, 0.88);
    text-decoration: none;
    &:hover { color: #fff; }
  }
}

.ps-hero__brand {
  margin: 0 0 0.7rem;
  font-size: clamp(1.9rem, 4.8vw, 3rem);
  font-weight: 800;
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.ps-hero__title {
  margin: 0 0 0.85rem;
  font-size: clamp(1.25rem, 2.5vw, 1.7rem);
  font-weight: 600;
  line-height: 1.4;
  color: rgba(255, 255, 255, 0.95);
}

.ps-hero__lead {
  margin: 0 0 1.6rem;
  max-width: 42ch;
  color: rgba(255, 255, 255, 0.78);
  line-height: 1.75;
  font-size: 1.02rem;
  white-space: pre-wrap;
}

.ps-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}

.ps-hero__btn {
  &--primary { @include pe-btn-primary; }
  &--ghost { @include pe-btn-ghost; }
}

.ps-show-page__main {
  max-width: 820px;
  margin: 0 auto;
  padding: 28px 20px 56px;
  width: 100%;
  flex: 1;

  @media (max-width: 768px) {
    padding-inline: 14px;
  }
}

.ps-related {
  margin-bottom: 20px;
  padding: 22px 24px;
  @include pe-card;
}

.ps-related__title {
  font-size: 1.05rem;
  font-weight: 800;
  margin: 0 0 14px;
  color: $p;
}

.ps-related__list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.ps-related__link {
  color: $p;
  text-decoration: none;
  font-weight: 700;
  font-size: 0.95rem;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  transition: gap 0.25s $pe-ease;

  &::before {
    content: '←';
    font-size: 0.8em;
    opacity: 0.6;
  }

  &:hover { gap: 10px; }
}

.ps-request-section {
  background: #fff;
  border-radius: 22px;
  border: 1px solid $bd;
  box-shadow: 0 16px 44px rgba($tx, 0.06);
  overflow: hidden;
}

.ps-request-section__head {
  padding: 26px 28px 0;

  @media (max-width: 560px) {
    padding: 20px 18px 0;
  }
}

.ps-request-section__eyebrow {
  margin: 0 0 0.45rem;
  font-size: 0.8rem;
  font-weight: 800;
  color: $pe-blue;
}

.ps-request-section__title {
  font-size: 1.25rem;
  font-weight: 800;
  color: $p;
  margin: 0 0 6px;
}

.ps-request-section__sub {
  font-size: 0.9rem;
  color: $mu;
  margin: 0 0 16px;
}

.ps-req-form {
  padding: 0 28px 28px;
  display: flex;
  flex-direction: column;
  gap: 14px;

  @media (max-width: 560px) {
    padding: 0 18px 22px;
  }

  &__row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;

    @media (max-width: 500px) {
      grid-template-columns: 1fr;
    }
  }

  &__field { display: flex; flex-direction: column; gap: 6px; }
  &__label { font-size: 0.875rem; font-weight: 700; color: $tx; }
  &__required { color: #dc2626; }

  &__input {
    min-height: 48px;
    border-radius: 14px;
    border: 1.5px solid rgba(15, 23, 42, 0.1);
    padding: 0 14px;
    font: inherit;
    background: #f8fafc;
    transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;

    &:focus {
      outline: none;
      border-color: rgba(var(--brand-primary-rgb), 0.55);
      background: #fff;
      box-shadow: 0 0 0 4px rgba(var(--brand-primary-rgb), 0.12);
    }

    &--error {
      border-color: #ef4444;
      background: #fff5f5;
    }
  }

  &__textarea {
    min-height: 100px;
    padding-block: 12px;
    resize: vertical;
  }

  &__err { color: #dc2626; font-size: 0.8rem; }
  &__error-msg {
    background: #fef2f2;
    color: #b91c1c;
    border-radius: 12px;
    padding: 10px 12px;
    font-size: 0.875rem;
  }

  &__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 4px;
  }

  &__privacy {
    margin: 4px 0 0;
    font-size: 0.78rem;
    color: $mu;
  }
}

.ps-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 48px;
  padding: 0 22px;
  border-radius: 999px;
  border: none;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
  text-decoration: none;
  background: $p;
  color: #fff;
  transition: transform 0.3s $pe-ease, box-shadow 0.3s $pe-ease, background 0.2s;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(var(--brand-secondary-rgb), 0.28);
    background: color-mix(in srgb, $p 90%, #000);
  }

  &:disabled {
    opacity: 0.7;
    cursor: wait;
    transform: none;
  }

  &--ghost {
    background: rgba(var(--brand-secondary-rgb), 0.08);
    color: $p;
    &:hover {
      background: rgba(var(--brand-secondary-rgb), 0.14);
      box-shadow: none;
    }
  }

  &__spinner {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.35);
    border-top-color: #fff;
    animation: ps-spin 0.7s linear infinite;
  }
}

.ps-form-success {
  padding: 40px 28px;
  text-align: center;
}

.ps-form-success__icon {
  width: 56px;
  height: 56px;
  margin: 0 auto 14px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(16, 185, 129, 0.12);
  color: #059669;
}

.ps-form-success__title {
  margin: 0 0 6px;
  font-size: 1.2rem;
  font-weight: 800;
  color: $p;
}

.ps-form-success__text {
  margin: 0;
  color: $mu;
}

@keyframes ps-spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 768px) {
  .ps-hero {
    padding: 108px 16px 48px;
  }
}
</style>
