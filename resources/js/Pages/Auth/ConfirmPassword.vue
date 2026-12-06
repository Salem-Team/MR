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

const form = useForm({
  password: '',
})

const showPassword = ref(false)
const hasErrors = computed(() => Object.keys(form.errors).length > 0)

function submit() {
  form.post('/user/confirm-password', {
    onFinish: () => form.reset('password'),
  })
}
</script>

<template>
  <Head :title="`تأكيد كلمة المرور | ${displayName}`" />
  <div class="auth-login" dir="rtl" :class="{ 'auth-login--dark': isDark }">
    <aside class="auth-login__brand">
      <div class="auth-login__brand-bg" aria-hidden="true">
        <div class="auth-login__brand-grid" />
        <div class="auth-login__brand-shape auth-login__brand-shape--1" />
        <div class="auth-login__brand-shape auth-login__brand-shape--2" />
      </div>
      <div class="auth-login__brand-content">
        <img :src="logoUrl" :alt="displayName" class="auth-login__brand-logo" width="200" height="200" loading="lazy">
        <div class="auth-login__brand-text">
          <h1 class="auth-login__brand-title">
            تأكيد الهوية
          </h1>
          <p class="auth-login__brand-sub">
            مطلوب تأكيد كلمة المرور قبل المتابعة لإجراء حسّاس
          </p>
        </div>
      </div>
    </aside>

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
          <LoginInlineIcon :name="isDark ? 'sun' : 'moon'" :size="22" />
        </button>
      </div>

      <div class="auth-login__main-inner">
        <div class="auth-login__card">
          <header class="auth-login__card-header">
            <h2 class="auth-login__card-title">
              تأكيد كلمة المرور
            </h2>
            <p class="auth-login__card-subtitle">
              أعد إدخال كلمة المرور للمتابعة بأمان
            </p>
          </header>

          <form class="auth-login__form" novalidate @submit.prevent="submit">
            <div v-if="hasErrors" class="auth-login__alert auth-login__alert--error" role="alert">
              <LoginInlineIcon name="alert-circle" :size="20" class="auth-login__alert-icon" />
              <span>{{ form.errors.password || 'كلمة المرور غير صحيحة.' }}</span>
            </div>

            <div class="auth-login__field">
              <label for="confirm-password" class="auth-login__label">كلمة المرور</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading auth-login__input-wrap--password">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="lock" :size="20" />
                </span>
                <input
                  id="confirm-password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  class="auth-login__input auth-login__input--with-leading auth-login__input--password"
                  autocomplete="current-password"
                  required
                  autofocus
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
            </div>

            <button type="submit" class="auth-login__submit" :disabled="form.processing">
              <span v-if="form.processing" class="auth-login__spinner" aria-hidden="true" />
              <LoginInlineIcon v-else name="check" :size="22" class="auth-login__submit-icon" />
              <span class="auth-login__submit-text">{{ form.processing ? 'جاري التأكيد…' : 'تأكيد' }}</span>
            </button>
          </form>
        </div>

        <AuthRootkFooter />
      </div>
    </main>
  </div>
</template>

<style lang="scss" src="./auth-login-shell.scss"></style>
