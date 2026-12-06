<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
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

const { displayName, logoUrl } = useBranding()
const vuetifyTheme = useTheme()
const configStore = useConfigStore()
const preferredColorScheme = usePreferredColorScheme()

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

const recoveryMode = ref(false)

const form = useForm({
  code: '',
  recovery_code: '',
})

const hasErrors = computed(() => Object.keys(form.errors).length > 0)

function submit() {
  if (recoveryMode.value) {
    form.code = ''
    form.post('/two-factor-challenge', {
      onFinish: () => form.reset('recovery_code'),
    })
    return
  }

  form.recovery_code = ''
  form.post('/two-factor-challenge', {
    onFinish: () => form.reset('code'),
  })
}

function toggleRecovery() {
  recoveryMode.value = !recoveryMode.value
  form.clearErrors()
  form.reset('code', 'recovery_code')
}
</script>

<template>
  <Head :title="`التحقق بخطوتين | ${displayName}`">
    <meta name="description" :content="`التحقق الثنائي لتسجيل الدخول إلى ${displayName}`">
  </Head>
  <div class="auth-login" dir="rtl" :class="{ 'auth-login--dark': isDark }">
    <aside class="auth-login__brand">
      <div class="auth-login__brand-bg" aria-hidden="true">
        <div class="auth-login__brand-grid" />
        <div class="auth-login__brand-shape auth-login__brand-shape--1" />
        <div class="auth-login__brand-shape auth-login__brand-shape--2" />
        <div class="auth-login__brand-shape auth-login__brand-shape--3" />
      </div>
      <div class="auth-login__brand-content">
        <img
          :src="logoUrl"
          :alt="displayName"
          class="auth-login__brand-logo"
          width="200"
          height="200"
          loading="lazy"
        >
        <div class="auth-login__brand-text">
          <h1 class="auth-login__brand-title">
            حماية إضافية
          </h1>
          <p class="auth-login__brand-sub">
            التحقق بخطوتين يمنع الدخول غير المصرّح به حتى لو سُرقت كلمة المرور
          </p>
        </div>
      </div>
    </aside>

    <main class="auth-login__main">
      <div class="auth-login__toolbar">
        <a href="/login" class="auth-login__home-btn" aria-label="العودة لتسجيل الدخول">
          <LoginInlineIcon name="login" :size="22" class="auth-login__home-icon" />
          <span class="auth-login__home-text">تسجيل الدخول</span>
        </a>
        <button
          type="button"
          class="auth-login__theme-toggle"
          :aria-label="isDark ? 'تفعيل الوضع الفاتح' : 'تفعيل الوضع الداكن'"
          @click="toggleTheme"
        >
          <LoginInlineIcon :name="isDark ? 'sun' : 'moon'" :size="22" class="auth-login__theme-toggle-icon" />
        </button>
      </div>

      <div class="auth-login__main-inner">
        <div class="auth-login__card">
          <header class="auth-login__card-header">
            <img :src="logoUrl" alt="" class="auth-login__card-logo" width="56" height="56" role="presentation">
            <h2 class="auth-login__card-title">
              التحقق بخطوتين
            </h2>
            <p class="auth-login__card-subtitle">
              {{ recoveryMode
                ? 'أدخل أحد رموز الاسترداد المحفوظة مسبقاً'
                : 'أدخل الرمز المكوّن من 6 أرقام من تطبيق المصادقة' }}
            </p>
          </header>

          <form class="auth-login__form" novalidate @submit.prevent="submit">
            <div v-if="hasErrors" class="auth-login__alert auth-login__alert--error" role="alert">
              <LoginInlineIcon name="alert-circle" :size="20" class="auth-login__alert-icon" />
              <span>{{ form.errors.code || form.errors.recovery_code || 'رمز غير صالح. حاول مرة أخرى.' }}</span>
            </div>

            <div v-if="!recoveryMode" class="auth-login__field">
              <label for="auth-2fa-code" class="auth-login__label">رمز التحقق</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="shield-lock" :size="20" />
                </span>
                <input
                  id="auth-2fa-code"
                  v-model="form.code"
                  type="text"
                  inputmode="numeric"
                  pattern="[0-9]*"
                  autocomplete="one-time-code"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="000000"
                  maxlength="8"
                  required
                  autofocus
                  :disabled="form.processing"
                >
              </div>
              <p v-if="form.errors.code" class="auth-login__error">
                {{ form.errors.code }}
              </p>
            </div>

            <div v-else class="auth-login__field">
              <label for="auth-2fa-recovery" class="auth-login__label">رمز الاسترداد</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="lock" :size="20" />
                </span>
                <input
                  id="auth-2fa-recovery"
                  v-model="form.recovery_code"
                  type="text"
                  autocomplete="off"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="xxxx-xxxx"
                  required
                  autofocus
                  :disabled="form.processing"
                >
              </div>
              <p v-if="form.errors.recovery_code" class="auth-login__error">
                {{ form.errors.recovery_code }}
              </p>
            </div>

            <p class="auth-login__secure-note" role="note">
              <LoginInlineIcon name="shield-lock" :size="16" class="auth-login__secure-icon" />
              لا تشارك رموز التحقق مع أي شخص
            </p>

            <button type="submit" class="auth-login__submit" :disabled="form.processing">
              <span v-if="form.processing" class="auth-login__spinner" aria-hidden="true" />
              <LoginInlineIcon v-else name="check" :size="22" class="auth-login__submit-icon" />
              <span class="auth-login__submit-text">{{ form.processing ? 'جاري التحقق…' : 'تأكيد الدخول' }}</span>
            </button>

            <button
              type="button"
              class="auth-login__link"
              style="margin-inline: auto; background: none; border: 0; cursor: pointer; display: block; margin-top: 1rem;"
              :disabled="form.processing"
              @click="toggleRecovery"
            >
              {{ recoveryMode ? 'استخدام رمز التطبيق بدلاً من ذلك' : 'استخدام رمز استرداد' }}
            </button>
          </form>
        </div>

        <AuthRootkFooter />
      </div>
    </main>
  </div>
</template>

<style lang="scss" src="./auth-login-shell.scss"></style>
