<script setup lang="ts">
import { ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import LoginInlineIcon from '@/components/auth/LoginInlineIcon.vue'
import AuthRootkFooter from '@/components/auth/AuthRootkFooter.vue'
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'

const form = useForm({ email: '', password: '', remember: false })
const showPassword = ref(false)

function submit() {
  form.post('/login', { onFinish: () => form.reset('password') })
}
</script>

<template>
  <Head title="دخول الإدارة" />
  <div class="auth-login">
    <aside class="auth-login__brand">
      <div class="auth-login__brand-bg" aria-hidden="true">
        <div class="auth-login__brand-grid" />
      </div>
      <div class="auth-login__brand-content">
        <RootkMarkIcon class="platform-login__mark" />
        <div class="auth-login__brand-text">
          <h1 class="auth-login__brand-title">
            Rootk Systems
          </h1>
          <p class="auth-login__brand-sub">
            إدارة الشركات والاشتراكات والموديولات من مكان واحد
          </p>
        </div>
      </div>
    </aside>

    <main class="auth-login__main">
      <div class="auth-login__main-inner">
        <div class="auth-login__card">
          <header class="auth-login__card-header">
            <h2 class="auth-login__card-title">
              دخول الإدارة
            </h2>
            <p class="auth-login__card-subtitle">
              هذه اللوحة لإدارة المستأجرين فقط
            </p>
          </header>

          <form class="auth-login__form" novalidate @submit.prevent="submit">
            <div v-if="form.errors.email || form.errors.password" class="auth-login__alert auth-login__alert--error" role="alert">
              <LoginInlineIcon name="alert-circle" :size="20" class="auth-login__alert-icon" />
              <span>{{ form.errors.email || form.errors.password }}</span>
            </div>

            <div class="auth-login__field">
              <label for="pf-email" class="auth-login__label">البريد الإلكتروني</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true"><LoginInlineIcon name="mail" :size="20" /></span>
                <input
                  id="pf-email"
                  v-model="form.email"
                  type="email"
                  class="auth-login__input auth-login__input--with-leading"
                  autocomplete="username"
                  autocapitalize="off"
                  spellcheck="false"
                  required
                  autofocus
                >
              </div>
            </div>

            <div class="auth-login__field">
              <label for="pf-password" class="auth-login__label">كلمة المرور</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading auth-login__input-wrap--password">
                <span class="auth-login__input-leading" aria-hidden="true"><LoginInlineIcon name="lock" :size="20" /></span>
                <input
                  id="pf-password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  class="auth-login__input auth-login__input--with-leading auth-login__input--password"
                  autocomplete="current-password"
                  required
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

            <div class="auth-login__options">
              <label class="auth-login__remember">
                <input v-model="form.remember" type="checkbox" class="auth-login__checkbox">
                <span>تذكرني على هذا الجهاز</span>
              </label>
            </div>

            <button type="submit" class="auth-login__submit" :disabled="form.processing">
              <span v-if="form.processing" class="auth-login__spinner" aria-hidden="true" />
              <LoginInlineIcon v-else name="login" :size="22" class="auth-login__submit-icon" />
              <span class="auth-login__submit-text">{{ form.processing ? 'جارٍ الدخول…' : 'دخول' }}</span>
            </button>
          </form>
        </div>
        <AuthRootkFooter />
      </div>
    </main>
  </div>
</template>

<style lang="scss" src="../Auth/auth-login-shell.scss"></style>

<style scoped>
.platform-login__mark { inline-size: 160px; block-size: 160px; color: #fff; }
</style>
