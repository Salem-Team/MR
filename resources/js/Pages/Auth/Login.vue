<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import { usePreferredColorScheme } from '@vueuse/core'
import { applyThemeToDocument, resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import LoginInlineIcon from '@/components/auth/LoginInlineIcon.vue'
import AuthRootkFooter from '@/components/auth/AuthRootkFooter.vue'
import { useBranding } from '@/composables/useBranding'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const props = withDefaults(defineProps<{
  canResetPassword?: boolean
  status?: string | null
}>(), {
  canResetPassword: true,
  status: null,
})

const page = usePage()
const { branding, displayName, logoUrl } = useBranding()

const vuetifyTheme = useTheme()
const configStore = useConfigStore()
const preferredColorScheme = usePreferredColorScheme()

/** يطابق Pinia + DOM (محرك الثيم) — لا تعتمد فقط على Vuetify.current لتفادي تعارض مع html/body و .auth-login--dark */
const effectiveTheme = computed(() =>
  resolveEffectiveTheme(configStore.theme, preferredColorScheme),
)
const isDark = computed(() => effectiveTheme.value === 'dark')

async function toggleTheme() {
  const next = isDark.value ? 'light' : 'dark'
  configStore.theme = next
  const effective = resolveEffectiveTheme(next, preferredColorScheme)
  vuetifyTheme.global.name.value = effective
  applyThemeToDocument(effective)
  await nextTick()
  vuetifyTheme.global.name.value = effective
}

const form = useForm({
  email: '',
  password: '',
  remember: false,
  /** Honeypot — must stay empty (bots that autofill hidden fields are rejected server-side). */
  website: '',
})

const showPassword = ref(false)
const statusMessage = computed(() => {
  const fromProps = props.status ?? (page.props as { status?: string | null }).status
  return typeof fromProps === 'string' && fromProps.trim() !== '' ? fromProps : null
})
/** بدون useDisplay (أخف) — نفس حد Vuetify sm (~959px) */
const smAndDown = ref(
  typeof window !== 'undefined' && window.matchMedia('(max-width: 959px)').matches,
)
let smMql: MediaQueryList | null = null
function syncSmAndDown() {
  smAndDown.value
    = typeof window !== 'undefined' && window.matchMedia('(max-width: 959px)').matches
}
onMounted(() => {
  smMql = window.matchMedia('(max-width: 959px)')
  syncSmAndDown()
  smMql.addEventListener('change', syncSmAndDown)
})
onUnmounted(() => {
  smMql?.removeEventListener('change', syncSmAndDown)
})
function login() {
  form.post('/login', {
    onFinish: () => form.reset('password'),
  })
}

const hasErrors = computed(() => Object.keys(form.errors).length > 0)

/** اسم المكتب من طبقة Branding المركزية */
const officeBrandLines = computed(() => {
  const primary = displayName.value || branding.value.websiteTitle
  const secondary = branding.value.websiteDescription
    && branding.value.websiteDescription !== 'Business management platform.'
    && branding.value.websiteDescription !== 'منصة إدارة الأعمال.'
    ? branding.value.websiteDescription
    : ''
  return { primary, secondary }
})
</script>

<template>
  <Head :title="`تسجيل الدخول | ${displayName}`">
    <meta name="description" :content="`تسجيل الدخول إلى نظام ${displayName}`">
  </Head>
  <div class="auth-login" :class="{ 'auth-login--dark': isDark }">
    <!-- Left: Brand Experience -->
    <aside class="auth-login__brand">
      <div class="auth-login__brand-bg" aria-hidden="true">
        <div class="auth-login__brand-grid" />
        <div class="auth-login__brand-shape auth-login__brand-shape--1" />
        <div class="auth-login__brand-shape auth-login__brand-shape--2" />
        <div class="auth-login__brand-shape auth-login__brand-shape--3" />
        <div class="auth-login__brand-shape auth-login__brand-shape--4" />
      </div>
      <div class="auth-login__brand-content">
        <!-- this panel is dark in both themes -->
        <img
          :src="branding.logoDarkUrl"
          :alt="displayName"
          class="auth-login__brand-logo"
          width="200"
          height="200"
          loading="lazy"
          fetchpriority="low"
        >
        <div class="auth-login__brand-text">
          <h1 class="auth-login__brand-title">
            {{ officeBrandLines.primary }}
          </h1>
          <p v-if="officeBrandLines.secondary" class="auth-login__brand-sub">
            {{ officeBrandLines.secondary }}
          </p>
        </div>
      </div>
    </aside>

    <!-- Right: Login Area -->
    <main class="auth-login__main">
      <div class="auth-login__toolbar">
        <a href="/" class="auth-login__home-btn" aria-label="الصفحة الرئيسية">
          <LoginInlineIcon name="home" :size="22" class="auth-login__home-icon" />
          <span class="auth-login__home-text">الرئيسية</span>
        </a>
        <button
          type="button"
          class="auth-login__theme-toggle"
          :aria-label="isDark ? 'تفعيل الوضع الفاتح' : 'تفعيل الوضع الداكن'"
          @click="toggleTheme"
        >
          <!-- LoginInlineIcon: يعمل بدون تسجيل أيقونات Vuetify (تخطيط blank قد لا يحمّل tabler-*) -->
          <LoginInlineIcon :name="isDark ? 'sun' : 'moon'" :size="22" class="auth-login__theme-toggle-icon" />
        </button>
      </div>
      <div class="auth-login__main-inner">
        <div class="auth-login__card">
          <header class="auth-login__card-header">
            <img :src="logoUrl" alt="" class="auth-login__card-logo" width="56" height="56" role="presentation">
            <h2 class="auth-login__card-title">
              تسجيل الدخول
            </h2>
            <p class="auth-login__card-subtitle">
              أدخل بياناتك للوصول إلى لوحة التحكم بأمان
            </p>
          </header>

          <form class="auth-login__form" novalidate @submit.prevent="login">
            <div v-if="statusMessage" class="auth-login__alert auth-login__alert--success" role="status">
              <LoginInlineIcon name="check" :size="20" class="auth-login__alert-icon" />
              <span>{{ statusMessage }}</span>
            </div>

            <div v-if="hasErrors" class="auth-login__alert auth-login__alert--error" role="alert">
              <LoginInlineIcon name="alert-circle" :size="20" class="auth-login__alert-icon" />
              <span>{{ form.errors.email || form.errors.password || 'يرجى تصحيح البيانات والمحاولة مرة أخرى.' }}</span>
            </div>

            <!-- Honeypot: hidden from users, rejected if filled -->
            <div class="auth-login__honeypot" aria-hidden="true">
              <label for="auth-website">الموقع</label>
              <input
                id="auth-website"
                v-model="form.website"
                type="text"
                name="website"
                tabindex="-1"
                autocomplete="off"
              >
            </div>

            <div class="auth-login__field">
              <label for="auth-email" class="auth-login__label">البريد الإلكتروني أو رقم الهاتف</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="mail" :size="20" />
                </span>
                <input
                  id="auth-email"
                  v-model="form.email"
                  type="text"
                  inputmode="email"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="name@company.com / 01000000000"
                  autocomplete="username"
                  autocapitalize="off"
                  autocorrect="off"
                  spellcheck="false"
                  required
                  autofocus
                  :disabled="form.processing"
                  :aria-invalid="Boolean(form.errors.email)"
                  :aria-describedby="form.errors.email ? 'auth-email-error' : undefined"
                >
              </div>
              <p v-if="form.errors.email" id="auth-email-error" class="auth-login__error">
                {{ form.errors.email }}
              </p>
            </div>

            <div class="auth-login__field">
              <label for="auth-password" class="auth-login__label">كلمة المرور</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading auth-login__input-wrap--password">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="lock" :size="20" />
                </span>
                <input
                  id="auth-password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  class="auth-login__input auth-login__input--with-leading auth-login__input--password"
                  placeholder="••••••••"
                  autocomplete="current-password"
                  autocapitalize="off"
                  autocorrect="off"
                  spellcheck="false"
                  required
                  :disabled="form.processing"
                >
                <button
                  type="button"
                  class="auth-login__toggle-password"
                  :aria-label="showPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
                  :aria-pressed="showPassword"
                  @click="showPassword = !showPassword"
                >
                  <LoginInlineIcon :name="showPassword ? 'eye-off' : 'eye'" :size="22" />
                </button>
              </div>
              <p v-if="form.errors.password" class="auth-login__error">
                {{ form.errors.password }}
              </p>
            </div>

            <div class="auth-login__options">
              <label class="auth-login__remember">
                <input v-model="form.remember" type="checkbox" class="auth-login__checkbox">
                <span>تذكرني على هذا الجهاز</span>
              </label>
              <a
                v-if="props.canResetPassword"
                href="/forgot-password"
                class="auth-login__link"
              >نسيت كلمة المرور؟</a>
            </div>

            <p class="auth-login__secure-note" role="note">
              <LoginInlineIcon name="shield-lock" :size="16" class="auth-login__secure-icon" />
              اتصال مشفّر — لا تشارك كلمة المرور مع أحد
            </p>

            <button type="submit" class="auth-login__submit" :disabled="form.processing">
              <span v-if="form.processing" class="auth-login__spinner" aria-hidden="true" />
              <LoginInlineIcon v-else name="login" :size="22" class="auth-login__submit-icon" />
              <span class="auth-login__submit-text">{{ form.processing ? 'جاري تسجيل الدخول…' : 'تسجيل الدخول' }}</span>
            </button>
          </form>
        </div>

        <AuthRootkFooter />
      </div>
    </main>
  </div>
</template>

<style lang="scss" src="./auth-login-shell.scss"></style>
