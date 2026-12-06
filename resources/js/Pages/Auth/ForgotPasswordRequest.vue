<script setup lang="ts">
import { computed, nextTick } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import { usePreferredColorScheme } from '@vueuse/core'
import { applyThemeToDocument, resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import { route } from 'ziggy-js'
import LoginInlineIcon from '@/components/auth/LoginInlineIcon.vue'
import AuthRootkFooter from '@/components/auth/AuthRootkFooter.vue'
import { useBranding } from '@/composables/useBranding'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const page = usePage()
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
  email: '',
  full_name: '',
  phone: '',
  preferred_contact_method: 'either' as 'either' | 'phone' | 'email',
  notes: '',
})

function submit() {
  form.post(route('password.email'), {
    preserveScroll: true,
  })
}

const flashSuccess = computed(() => {
  const f = page.props.flash as { success?: string } | undefined
  const status = page.props.status as string | undefined
  return f?.success ?? status ?? null
})

const hasErrors = computed(() => Object.keys(form.errors).length > 0)

const firstErrorMessage = computed(() => {
  const e = form.errors
  const order = ['email', 'full_name', 'phone', 'preferred_contact_method', 'notes']
  for (const k of order) {
    if (e[k])
      return Array.isArray(e[k]) ? e[k][0] : String(e[k])
  }

  const vals = Object.values(e)
  if (vals.length && vals[0])
    return Array.isArray(vals[0]) ? vals[0][0] : String(vals[0])
  return 'يرجى تصحيح البيانات والمحاولة مرة أخرى.'
})

const contactMethods = [
  { value: 'either', label: 'أي وسيلة متاحة' },
  { value: 'email', label: 'البريد الإلكتروني' },
  { value: 'phone', label: 'الهاتف' },
] as const

const features = [
  { icon: 'shield-lock', text: 'مراجعة يدوية آمنة من الإدارة' },
  { icon: 'clock', text: 'التواصل في أقرب وقت ممكن' },
  { icon: 'mail', text: 'تأكيد عبر البريد أو الهاتف' },
]
</script>

<template>
  <Head :title="`طلب استعادة كلمة المرور | ${displayName}`">
    <meta
      name="description"
      content="قدّم طلب استعادة كلمة المرور — تصل تنبيهات للإدارة (سوبر أدمن ومن لديهم صلاحية عرض المستخدمين) لمراجعة الطلب والتواصل معك."
    >
  </Head>
  <div class="auth-login" dir="rtl" :class="{ 'auth-login--dark': isDark }">
    <aside class="auth-login__brand">
      <div class="auth-login__brand-bg" aria-hidden="true">
        <div class="auth-login__brand-grid" />
        <div class="auth-login__brand-shape auth-login__brand-shape--1" />
        <div class="auth-login__brand-shape auth-login__brand-shape--2" />
        <div class="auth-login__brand-shape auth-login__brand-shape--3" />
        <div class="auth-login__brand-shape auth-login__brand-shape--4" />
      </div>
      <div class="auth-login__brand-content">
        <img
          :src="logoUrl"
          :alt="displayName"
          class="auth-login__brand-logo"
          width="200"
          height="200"
          loading="lazy"
          fetchpriority="low"
        >
        <h1 class="auth-login__brand-title">
          استعادة كلمة المرور
        </h1>
        <p class="auth-login__brand-desc">
          لأسباب أمنية لا يُرسل النظام رابط إعادة تعيين تلقائياً. يصل طلبك إلى فريق الإدارة ليتم التحقق والتواصل معك.
        </p>
        <ul class="auth-login__features">
          <li v-for="(feat, i) in features" :key="i" class="auth-login__feature">
            <LoginInlineIcon :name="feat.icon" :size="22" class="auth-login__feature-icon" />
            <span>{{ feat.text }}</span>
          </li>
        </ul>
        <div class="auth-login__feature-strip" aria-hidden="true">
          <div v-for="(feat, i) in features" :key="`p-${i}`" class="auth-login__feature-pill">
            <LoginInlineIcon :name="feat.icon" :size="16" />
            <span>{{ feat.text }}</span>
          </div>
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
          <LoginInlineIcon :name="isDark ? 'sun' : 'moon'" :size="22" class="auth-login__theme-toggle-icon" />
        </button>
      </div>

      <div class="auth-login__main-inner">
        <div class="auth-login__card">
          <header class="auth-login__card-header">
            <img :src="logoUrl" alt="" class="auth-login__card-logo" width="56" height="56" role="presentation">
            <h2 class="auth-login__card-title">
              طلب استعادة كلمة المرور
            </h2>
            <p class="auth-login__card-subtitle">
              أدخل بريدك المسجّل في النظام. سيصل إشعار للإدارة (سوبر أدمن وذوي صلاحية عرض المستخدمين) لمراجعة الطلب.
            </p>
          </header>

          <form class="auth-login__form" novalidate @submit.prevent="submit">
            <div v-if="flashSuccess" class="auth-login__alert auth-login__alert--success" role="status">
              <LoginInlineIcon name="check" :size="20" class="auth-login__alert-icon" />
              <span>{{ flashSuccess }}</span>
            </div>

            <div v-else-if="hasErrors" class="auth-login__alert auth-login__alert--error" role="alert">
              <LoginInlineIcon name="alert-circle" :size="20" class="auth-login__alert-icon" />
              <span>{{ firstErrorMessage }}</span>
            </div>

            <div class="auth-login__field">
              <label for="fp-email" class="auth-login__label">البريد الإلكتروني</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="mail" :size="20" />
                </span>
                <input
                  id="fp-email"
                  v-model="form.email"
                  type="email"
                  inputmode="email"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="name@company.com"
                  autocomplete="email"
                  autocapitalize="off"
                  autocorrect="off"
                  spellcheck="false"
                  required
                  :disabled="form.processing"
                >
              </div>
              <p v-if="form.errors.email" class="auth-login__error">
                {{ form.errors.email }}
              </p>
            </div>

            <div class="auth-login__field">
              <label for="fp-name" class="auth-login__label">الاسم (اختياري)</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="user" :size="20" />
                </span>
                <input
                  id="fp-name"
                  v-model="form.full_name"
                  type="text"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="الاسم كما هو مسجّل لدينا"
                  autocomplete="name"
                  :disabled="form.processing"
                >
              </div>
              <p v-if="form.errors.full_name" class="auth-login__error">
                {{ form.errors.full_name }}
              </p>
            </div>

            <div class="auth-login__field">
              <label for="fp-phone" class="auth-login__label">رقم الهاتف (اختياري)</label>
              <div class="auth-login__input-wrap auth-login__input-wrap--leading">
                <span class="auth-login__input-leading" aria-hidden="true">
                  <LoginInlineIcon name="phone" :size="20" />
                </span>
                <input
                  id="fp-phone"
                  v-model="form.phone"
                  type="tel"
                  inputmode="tel"
                  class="auth-login__input auth-login__input--with-leading"
                  placeholder="01xxxxxxxxx"
                  autocomplete="tel"
                  :disabled="form.processing"
                >
              </div>
              <p v-if="form.errors.phone" class="auth-login__error">
                {{ form.errors.phone }}
              </p>
            </div>

            <div class="auth-login__field">
              <label for="fp-method" class="auth-login__label">طريقة التواصل المفضلة</label>
              <select
                id="fp-method"
                v-model="form.preferred_contact_method"
                class="auth-login__input"
                :disabled="form.processing"
              >
                <option v-for="opt in contactMethods" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </select>
              <p v-if="form.errors.preferred_contact_method" class="auth-login__error">
                {{ form.errors.preferred_contact_method }}
              </p>
            </div>

            <div class="auth-login__field">
              <label for="fp-notes" class="auth-login__label">ملاحظات (اختياري)</label>
              <textarea
                id="fp-notes"
                v-model="form.notes"
                class="auth-login__textarea"
                rows="3"
                placeholder="أي تفاصيل تساعد الإدارة على التحقق بسرعة"
                :disabled="form.processing"
              />
              <p v-if="form.errors.notes" class="auth-login__error">
                {{ form.errors.notes }}
              </p>
            </div>

            <p class="auth-login__secure-note" role="note">
              <LoginInlineIcon name="shield-lock" :size="16" class="auth-login__secure-icon" />
              لن يُشارك طلبك علناً — يُعالج ضمن سياسات الأمان الداخلية.
            </p>

            <button type="submit" class="auth-login__submit" :disabled="form.processing">
              <span v-if="form.processing" class="auth-login__spinner" aria-hidden="true" />
              <LoginInlineIcon v-else name="send" :size="22" class="auth-login__submit-icon" />
              <span class="auth-login__submit-text">
                {{ form.processing ? 'جاري إرسال الطلب…' : 'إرسال الطلب للإدارة' }}
              </span>
            </button>

            <div class="auth-login__options auth-login__options--center">
              <Link href="/login" class="auth-login__link">
                العودة لتسجيل الدخول
              </Link>
            </div>
          </form>
        </div>

        <AuthRootkFooter />
      </div>
    </main>
  </div>
</template>

<style lang="scss" src="./auth-login-shell.scss"></style>
