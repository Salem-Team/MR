<script setup lang="ts">
import BrandMark from '@/components/branding/BrandMark.vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'

import { VNodeRenderer } from '@layouts/components/VNodeRenderer'
import { themeConfig } from '@themeConfig'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useBranding } from '@/composables/useBranding'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

// ─── Security: لا نخزن كلمة المرور أبداً في localStorage/sessionStorage؛ الفورم في الذاكرة فقط ويُمسح بعد الإرسال
const form = useForm({
  email: '',
  password: '',
  remember: false,
})

const isPasswordVisible = ref(false)
const showDemoAccounts = ref(false)

const page = usePage()
const flashError = computed(() => {
  const flash = (page.props as { flash?: { error?: string } }).flash
  return typeof flash?.error === 'string' ? flash.error : null
})

const csrfToken = computed(() => {
  const t = (page.props as { csrf_token?: string }).csrf_token
  return typeof t === 'string' ? t : ''
})

// ─── Validation: قواعد احترافية (email format, password min length)
const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const PASSWORD_MIN_LENGTH = 6

function validateLoginForm(email: string, password: string): { valid: boolean; errors: { email?: string; password?: string } } {
  const errors: { email?: string; password?: string } = {}
  const trimmedEmail = email?.trim() ?? ''
  if (!trimmedEmail)
    errors.email = 'البريد الإلكتروني مطلوب'
  else if (!EMAIL_REGEX.test(trimmedEmail))
    errors.email = 'أدخل بريداً إلكترونياً صحيحاً'

  if (!password || (typeof password === 'string' && !password.trim()))
    errors.password = 'كلمة المرور مطلوبة'
  else if (password.length < PASSWORD_MIN_LENGTH)
    errors.password = `كلمة المرور يجب أن تكون ${PASSWORD_MIN_LENGTH} أحرف على الأقل`

  return { valid: Object.keys(errors).length === 0, errors }
}

function loginOptions() {
  return {
    transform: (data: Record<string, unknown>) => ({ ...data, _token: csrfToken.value }),
    onFinish: () => {
      form.reset('password')
    // Security: التأكد من عدم بقاء كلمة المرور في حالة الفورم بعد الانتهاء
    },
  }
}

const demoAccounts = [
  { email: 'superadmin@admin.com', password: 'admin123', role: 'مدير عام', color: 'error', icon: 'tabler-shield-filled' },
  { email: 'admin@demo.com', password: 'admin', role: 'مدير', color: 'primary', icon: 'tabler-shield-check' },
  { email: 'staff@demo.com', password: 'staff', role: 'موظف إداري', color: 'info', icon: 'tabler-briefcase' },
  { email: 'employee@demo.com', password: 'employee', role: 'موظف', color: 'warning', icon: 'tabler-user-check' },
  { email: 'client@demo.com', password: 'client', role: 'عميل', color: 'success', icon: 'tabler-user-circle' },
  { email: 'partner@demo.com', password: 'partner', role: 'شريك', color: 'secondary', icon: 'tabler-handshake' },
]

const loginUrl = '/login'
const forgotPasswordUrl = '/forgot-password'
const registerUrl = '/register'

function loginWithDemo(account: (typeof demoAccounts)[0]) {
  if (form.processing)
    return
  form.email = account.email
  form.password = account.password
  form.clearErrors()
  form.post(loginUrl, loginOptions())
}

const firstErrorMessage = computed(() => {
  if (flashError.value)
    return flashError.value
  const e = form.errors
  if (e.email)
    return Array.isArray(e.email) ? e.email[0] : e.email
  if (e.password)
    return Array.isArray(e.password) ? e.password[0] : e.password
  const flat = Object.values(e).flat()
  return (flat[0] as string) ?? ''
})

function onSubmit() {
  if (form.processing)
    return
  form.clearErrors()

  const normalizedEmail = (form.email ?? '').trim().toLowerCase()
  const password = form.password ?? ''

  const { valid, errors } = validateLoginForm(normalizedEmail, password)
  if (!valid) {
    if (errors.email)
      form.setError('email', errors.email)
    if (errors.password)
      form.setError('password', errors.password)
    return
  }

  form.email = normalizedEmail
  form.password = password
  form.post(loginUrl, loginOptions())
}

const { displayName, branding } = useBranding()
const appName = displayName
const appNameEn = computed(() => branding.value.displayName || displayName.value)
const systemTagline = 'Secure system for managing office operations'
</script>

<template>
  <Head :title="`تسجيل الدخول — ${displayName}`" />
  <div class="enterprise-login" dir="rtl">
    <!-- ═══════════════════════════════════════════════════════════════ -->
    <!-- LEFT: Branding panel (desktop)                                  -->
    <!-- ═══════════════════════════════════════════════════════════════ -->
    <aside class="enterprise-login__brand">
      <div class="enterprise-login__brand-bg" aria-hidden="true" />
      <div class="enterprise-login__brand-dots" aria-hidden="true" />
      <div class="enterprise-login__brand-content">
        <h2 class="enterprise-login__brand-headline">
          {{ displayName }}
        </h2>
        <p class="enterprise-login__brand-tagline">
          {{ systemTagline }}
        </p>
      </div>
    </aside>

    <!-- ═══════════════════════════════════════════════════════════════ -->
    <!-- RIGHT: Form panel                                               -->
    <!-- ═══════════════════════════════════════════════════════════════ -->
    <main class="enterprise-login__main">
      <!-- Mobile: logo + title at top -->
      <div class="enterprise-login__mobile-header">
        <Link href="/" class="enterprise-login__mobile-logo">
          <BrandMark href="/" :show-title="false" :size="40" />
        </Link>
        <h1 class="enterprise-login__mobile-title">
          {{ appName }}
        </h1>
        <p class="enterprise-login__mobile-subtitle">
          {{ appNameEn }}
        </p>
      </div>

      <!-- Card: logo + form -->
      <div class="enterprise-login__card">
        <!-- Loading overlay: يمنع التفاعل ويظهر حالة التحميل بوضوح -->
        <Transition name="enterprise-login-fade">
          <div
            v-if="form.processing"
            class="enterprise-login__loading-overlay"
            aria-live="polite"
            aria-busy="true"
          >
            <VProgressCircular
              indeterminate
              color="primary"
              size="48"
              width="4"
              class="enterprise-login__spinner"
            />
            <span class="enterprise-login__loading-text">جاري تسجيل الدخول...</span>
          </div>
        </Transition>

        <div class="enterprise-login__card-logo">
          <BrandMark href="/" :show-title="false" :size="40" />
        </div>
        <h2 class="enterprise-login__card-title">
          {{ appName }}
        </h2>
        <p class="enterprise-login__card-subtitle">
          {{ appNameEn }}
        </p>

        <VAlert
          v-if="firstErrorMessage"
          type="error"
          variant="tonal"
          density="compact"
          class="enterprise-login__alert"
          closable
        >
          {{ firstErrorMessage }}
        </VAlert>

        <VForm class="enterprise-login__form" @submit.prevent="onSubmit">
          <FormFeedbackSummary :inertia-form="form" />

          <fieldset class="enterprise-login__fieldset" :disabled="form.processing">
            <div class="enterprise-login__field">
              <AppTextField
                v-model="form.email"
                autofocus
                label="البريد الإلكتروني"
                type="email"
                placeholder="example@company.com"
                :error-messages="form.errors.email"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                class="enterprise-login__input"
                autocomplete="email"
                :disabled="form.processing"
              >
                <template #prepend-inner>
                  <VIcon icon="tabler-mail" size="20" class="enterprise-login__input-icon" />
                </template>
              </AppTextField>
            </div>
            <div class="enterprise-login__field">
              <AppTextField
                v-model="form.password"
                label="كلمة المرور"
                placeholder="••••••••"
                :type="isPasswordVisible ? 'text' : 'password'"
                :error-messages="form.errors.password"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                class="enterprise-login__input"
                autocomplete="current-password"
                :disabled="form.processing"
                @click:append-inner="isPasswordVisible = !isPasswordVisible"
              >
                <template #prepend-inner>
                  <VIcon icon="tabler-lock" size="20" class="enterprise-login__input-icon" />
                </template>
                <template #append-inner>
                  <VIcon
                    :icon="isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    size="20"
                    class="enterprise-login__toggle"
                    @click="isPasswordVisible = !isPasswordVisible"
                  />
                </template>
              </AppTextField>
            </div>

            <div class="enterprise-login__options">
              <VCheckbox
                v-model="form.remember"
                label="تذكرني"
                density="compact"
                hide-details
                color="primary"
                :disabled="form.processing"
              />
              <Link :href="forgotPasswordUrl" class="enterprise-login__link">
                نسيت كلمة المرور؟
              </Link>
            </div>

            <VBtn
              type="submit"
              block
              size="large"
              color="primary"
              :loading="form.processing"
              :disabled="form.processing"
              class="enterprise-login__submit"
              prepend-icon="tabler-login"
            >
              تسجيل الدخول
            </VBtn>
          </fieldset>
        </VForm>

        <p class="enterprise-login__register">
          <span class="text-medium-emphasis">ليس لديك حساب؟</span>
          <Link :href="registerUrl" class="enterprise-login__link enterprise-login__link--bold">
            إنشاء حساب
          </Link>
        </p>

        <div class="enterprise-login__demo">
          <button
            type="button"
            class="enterprise-login__demo-toggle"
            :disabled="form.processing"
            :aria-busy="form.processing"
            @click="showDemoAccounts = !showDemoAccounts"
          >
            <VIcon icon="tabler-key" size="18" class="enterprise-login__demo-icon" />
            <VIcon :icon="showDemoAccounts ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="18" />
            <span>تسجيل دخول تجريبي</span>
          </button>
          <VExpandTransition>
            <div v-show="showDemoAccounts" class="enterprise-login__demo-list">
              <button
                v-for="account in demoAccounts"
                :key="account.email"
                type="button"
                class="enterprise-login__demo-btn"
                :class="`enterprise-login__demo-btn--${account.color}`"
                :disabled="form.processing"
                @click="loginWithDemo(account)"
              >
                <VIcon :icon="account.icon" size="18" class="enterprise-login__demo-btn-icon" />
                <span class="enterprise-login__demo-role">{{ account.role }}</span>
                <span class="enterprise-login__demo-email">{{ account.email }}</span>
              </button>
            </div>
          </VExpandTransition>
        </div>
      </div>

      <footer class="enterprise-login__footer">
        <p class="enterprise-login__footer-copy">
          &copy; {{ new Date().getFullYear() }} {{ appName }}. جميع الحقوق محفوظة.
        </p>
      </footer>
    </main>
  </div>
</template>

<style lang="scss" scoped>
@use "@core/scss/template/pages/page-auth.scss";

$u: 8px;
$primary: var(--brand-primary);
$primary-dark: var(--brand-secondary);
$success: #16a34a;
$error: #dc2626;
$bg-light: #f8fafc;
$radius: 12px;
$radius-lg: 16px;
$shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.08), 0 2px 4px -2px rgba(0, 0, 0, 0.06);
$shadow-lg: 0 20px 40px -12px rgba(0, 0, 0, 0.12), 0 0 0 1px rgba(0, 0, 0, 0.04);

.enterprise-login {
  min-height: 100dvh;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: $bg-light;
  overflow-x: hidden;
}

:root.dark .enterprise-login,
.v-theme--dark .enterprise-login {
  background: rgb(var(--v-theme-surface));
}

/* ─── Left: Brand panel ─── */
.enterprise-login__brand {
  display: none;
  flex: 1;
  min-height: 100dvh;
  position: relative;
  overflow: hidden;
  background: linear-gradient(152deg, $primary 0%, $primary-dark 50%, var(--brand-secondary) 100%);

  @media (min-width: 960px) {
    display: flex;
    align-items: center;
    justify-content: center;
  }
}

.enterprise-login__brand-bg {
  position: absolute;
  inset: 0;
  opacity: 0.06;
  background-image: radial-gradient(circle at 20% 80%, #fff 1.5px, transparent 1.5px),
    radial-gradient(circle at 80% 20%, #fff 1.5px, transparent 1.5px);
  background-size: 48px 48px;
}

.enterprise-login__brand-dots {
  position: absolute;
  inset: 0;
  opacity: 0.04;
  background-image: linear-gradient(135deg, transparent 40%, rgba(255, 255, 255, 0.2) 50%, transparent 60%);
  background-size: 200% 200%;
}

.enterprise-login__brand-content {
  position: relative;
  z-index: 2;
  padding: $u * 6;
  max-width: min(420px, 100%);
  width: 100%;
  text-align: center;
  box-sizing: border-box;
}

.enterprise-login__brand-headline {
  font-size: 1.75rem;
  font-weight: 700;
  color: #fff;
  margin: 0 0 $u * 2;
  letter-spacing: -0.02em;
  line-height: 1.3;
}

.enterprise-login__brand-tagline {
  font-size: 1rem;
  color: rgba(255, 255, 255, 0.88);
  margin: 0;
  line-height: 1.5;
}

/* ─── Right: Main ─── */
.enterprise-login__main {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: $u * 2 $u * 1.5 $u * 4;
  width: 100%;
  min-width: 0;
  box-sizing: border-box;

  @media (min-width: 375px) {
    padding: $u * 3 $u * 2 $u * 5;
  }
  @media (min-width: 600px) {
    padding: $u * 4 $u * 3 $u * 6;
  }
  @media (min-width: 960px) {
    padding: $u * 6;
    width: 50%;
    max-width: 520px;
    margin-inline-start: auto;
  }
}

.enterprise-login__mobile-header {
  text-align: center;
  margin-bottom: $u * 4;

  @media (min-width: 960px) {
    display: none;
  }
}

.enterprise-login__mobile-logo {
  display: inline-flex;
  text-decoration: none;
  margin-bottom: $u * 2;

  :deep(img) {
    max-height: 40px;
    height: auto;
    width: auto;
  }
}

.enterprise-login__mobile-title {
  font-size: 1.35rem;
  font-weight: 700;
  color: rgb(var(--v-theme-on-surface));
  margin: 0 0 $u;
}

.enterprise-login__mobile-subtitle {
  font-size: 0.875rem;
  color: rgba(var(--v-theme-on-surface), 0.7);
  margin: 0;
}

/* Card */
.enterprise-login__card {
  position: relative;
  width: 100%;
  max-width: min(420px, 100%);
  padding: $u * 4;
  border-radius: $radius-lg;
  background: rgb(var(--v-theme-surface));
  box-shadow: $shadow;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  box-sizing: border-box;
  min-width: 0;
  transition: box-shadow 0.2s ease;

  @media (min-width: 600px) {
    padding: $u * 5 $u * 6;
    border-radius: 20px;
    box-shadow: $shadow-lg;
  }
}

/* Loading overlay + spinner */
.enterprise-login__loading-overlay {
  position: absolute;
  inset: 0;
  z-index: 10;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: $u * 2;
  background: rgba(var(--v-theme-surface), 0.92);
  border-radius: inherit;
  backdrop-filter: blur(4px);
}

.enterprise-login__spinner {
  flex-shrink: 0;
}

.enterprise-login__loading-text {
  font-size: 0.9375rem;
  font-weight: 500;
  color: rgb(var(--v-theme-on-surface));
}

.enterprise-login-fade-enter-active,
.enterprise-login-fade-leave-active {
  transition: opacity 0.2s ease;
}
.enterprise-login-fade-enter-from,
.enterprise-login-fade-leave-to {
  opacity: 0;
}

.enterprise-login__fieldset {
  border: none;
  padding: 0;
  margin: 0;
  min-width: 0;
}
.enterprise-login__fieldset:disabled {
  pointer-events: none;
  opacity: 0.85;
}

.enterprise-login__card:hover {
  box-shadow: 0 24px 48px -16px rgba(0, 0, 0, 0.14), 0 0 0 1px rgba(var(--v-theme-on-surface), 0.06);
}

.enterprise-login__card-logo {
  display: flex;
  justify-content: center;
  margin-bottom: $u * 2;

  :deep(img) {
    max-height: 44px;
    height: auto;
    width: auto;
  }
}

.enterprise-login__card-title {
  font-size: 1.5rem;
  font-weight: 700;
  text-align: center;
  color: rgb(var(--v-theme-on-surface));
  margin: 0 0 $u;
  letter-spacing: -0.02em;
}

.enterprise-login__card-subtitle {
  font-size: 0.875rem;
  text-align: center;
  color: rgba(var(--v-theme-on-surface), 0.7);
  margin: 0 0 $u * 4;
}

.enterprise-login__alert {
  margin-bottom: $u * 3;
  border-radius: $radius;
}

.enterprise-login__form {
  display: flex;
  flex-direction: column;
  gap: 0;
}

.enterprise-login__field {
  margin-bottom: $u * 2;
}

.enterprise-login__input {
  border-radius: $radius !important;
  transition: box-shadow 0.2s ease, border-color 0.2s ease;

  :deep(.v-field) {
    border-radius: $radius;
  }
  :deep(.v-field--focused) {
    box-shadow: 0 0 0 2px rgba($primary, 0.25);
  }
}

.enterprise-login__input-icon {
  color: $primary !important;
  opacity: 0.9;
}

.enterprise-login__toggle {
  color: rgba(var(--v-theme-on-surface), 0.5) !important;
  cursor: pointer;
  transition: color 0.2s;
}

.enterprise-login__toggle:hover {
  color: rgba(var(--v-theme-on-surface), 0.8) !important;
}

.enterprise-login__options {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: $u * 2;
  margin-bottom: $u * 3;
}

.enterprise-login__link {
  font-size: 0.875rem;
  color: $primary;
  text-decoration: none;
  transition: opacity 0.2s, color 0.2s;

  &:hover {
    opacity: 0.9;
    text-decoration: underline;
  }
  &:focus-visible {
    outline: 2px solid $primary;
    outline-offset: 2px;
    border-radius: 4px;
  }
}

.enterprise-login__link--bold {
  font-weight: 600;
  margin-inline-start: 4px;
}

.enterprise-login__submit {
  margin-bottom: $u * 3;
  text-transform: none;
  font-weight: 600;
  letter-spacing: 0.02em;
  min-height: 50px;
  border-radius: $radius;
  transition: transform 0.15s ease, box-shadow 0.2s ease;

  &:hover:not(.v-btn--disabled) {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba($primary, 0.35);
  }
  &:active:not(.v-btn--disabled) {
    transform: translateY(0);
  }
}

.enterprise-login__register {
  text-align: center;
  font-size: 0.9375rem;
  margin: 0 0 $u * 3;
}

.enterprise-login__demo {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding-top: $u * 3;
}

.enterprise-login__demo-toggle {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: $u;
  width: 100%;
  padding: $u * 1.5 $u * 2;
  background: transparent;
  border: none;
  border-radius: $radius;
  font-size: 0.875rem;
  color: rgba(var(--v-theme-on-surface), 0.72);
  cursor: pointer;
  transition: background 0.2s;

  &:hover {
    background: rgba(var(--v-theme-on-surface), 0.04);
  }
}

.enterprise-login__demo-icon {
  color: $primary !important;
}

.enterprise-login__demo-list {
  display: flex;
  flex-direction: column;
  gap: $u;
  margin-top: $u * 2;
}

.enterprise-login__demo-btn {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: $u;
  padding: $u * 2 $u * 2.5;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
  font-size: 0.875rem;
  text-align: right;
  cursor: pointer;
  transition: background 0.2s, border-color 0.2s, transform 0.15s;

  &:hover:not(:disabled) {
    background: rgba($primary, 0.06);
    border-color: rgba($primary, 0.35);
    transform: translateX(-2px);
  }
  &:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }
}

.enterprise-login__demo-btn-icon {
  flex-shrink: 0;
  margin-inline-end: 10px;
}

.enterprise-login__demo-btn--primary { --demo-accent: #{$primary}; }
.enterprise-login__demo-btn--error { --demo-accent: #{$error}; }
.enterprise-login__demo-btn--success { --demo-accent: #{$success}; }
.enterprise-login__demo-btn--info { --demo-accent: var(--brand-accent); }
.enterprise-login__demo-btn--warning { --demo-accent: #eab308; }
.enterprise-login__demo-btn--secondary { --demo-accent: #64748b; }

.enterprise-login__demo-role {
  font-weight: 600;
  color: var(--demo-accent);
}

.enterprise-login__demo-email {
  font-size: 0.8125rem;
  color: rgba(var(--v-theme-on-surface), 0.65);
}

.enterprise-login__footer {
  margin-top: auto;
  padding-top: $u * 4;
  text-align: center;
}

.enterprise-login__footer-powered {
  font-size: 0.8125rem;
  color: rgba(var(--v-theme-on-surface), 0.6);
  margin: 0 0 $u;

  strong {
    color: $primary;
    font-weight: 600;
  }
}

.enterprise-login__footer-copy {
  font-size: 0.75rem;
  color: rgba(var(--v-theme-on-surface), 0.5);
  margin: 0;
}
</style>
