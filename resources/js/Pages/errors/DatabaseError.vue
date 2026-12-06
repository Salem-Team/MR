<script setup lang="ts">
/**
 * Professional database error page — repair instructions, matches system design.
 */
import { Head, Link } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'

const props = withDefaults(
  defineProps<{
    message: string
    fix_command: string
    auto_repair_started?: boolean
  }>(),
  { auto_repair_started: false },
)

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const { displayName, logoUrl } = useBranding()
</script>

<template>
  <Head :title="`خطأ قاعدة البيانات | ${displayName}`" />
  <div class="error-page auth-wrapper bg-surface">
    <Link href="/" class="error-page__brand">
      <img :src="logoUrl" :alt="displayName" class="error-page__brand-logo" width="40" height="40">
      <span class="error-page__brand-title">{{ displayName }}</span>
    </Link>

    <div class="error-page__card-wrap">
      <VCard class="error-page__card db-error-card" max-width="560" dir="rtl" elevation="2">
        <VCardText class="pa-6 pa-sm-8">
          <div class="db-error">
            <div class="db-error__icon-wrap">
              <VIcon icon="tabler-database-off" size="48" class="db-error__icon" />
            </div>
            <h1 class="db-error__title">
              ملف قاعدة البيانات تالف
            </h1>
            <p class="db-error__description">
              {{ message }}
            </p>

            <VAlert
              v-if="auto_repair_started"
              type="success"
              variant="tonal"
              class="db-error__alert"
              border
              density="comfortable"
            >
              جاري الإصلاح تلقائياً... انتظر نحو 30 ثانية ثم حدّث الصفحة أو اضغط "العودة لتسجيل الدخول".
            </VAlert>

            <div class="db-error__section">
              <p class="db-error__section-title">
                إصلاح بنقرة واحدة
              </p>
              <p class="db-error__section-text">
                انقر مرتين على الملف <code>repair-db.bat</code> في مجلد المشروع (Windows).
              </p>
            </div>

            <div class="db-error__section">
              <p class="db-error__section-title">
                أو يدوياً
              </p>
              <ol class="db-error__steps">
                <li>أوقف السيرفر (اضغط <strong>Ctrl+C</strong> في نافذة <code>php artisan serve</code>).</li>
                <li>في الطرفية نفّذ: <code class="db-error__code">{{ fix_command }}</code></li>
                <li>شغّل السيرفر مرة أخرى: <code>php artisan serve --port=8001</code></li>
              </ol>
            </div>

            <Link href="/login" class="db-error__btn-link">
              <VBtn
                color="primary"
                variant="flat"
                size="large"
                block
                class="db-error__btn"
              >
                <VIcon icon="tabler-login" start />
                العودة لتسجيل الدخول
              </VBtn>
            </Link>
          </div>
        </VCardText>
      </VCard>
    </div>
  </div>
</template>

<style scoped>
.error-page {
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
}

.error-page__brand {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  text-decoration: none;
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 2rem;
  transition: opacity 0.2s;
}

.error-page__brand:hover {
  opacity: 0.85;
}

.error-page__brand :deep(.app-logo-img),
.error-page__brand-logo {
  height: 40px;
  width: auto;
  max-width: 120px;
  object-fit: contain;
}

.error-page__brand-title {
  font-size: 1.25rem;
  font-weight: 700;
  letter-spacing: -0.01em;
}

.error-page__card-wrap {
  width: 100%;
  max-width: 560px;
  flex: 1;
  display: flex;
  align-items: flex-start;
  justify-content: center;
}

.error-page__card {
  border-radius: 16px;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05), 0 1px 2px rgba(15, 23, 42, 0.03);
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
}

.error-page__card:hover {
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08), 0 2px 4px rgba(15, 23, 42, 0.04);
  border-color: rgba(var(--v-theme-primary), 0.15);
}

.db-error {
  text-align: center;
}

.db-error__icon-wrap {
  width: 96px;
  height: 96px;
  margin: 0 auto 1.5rem;
  border-radius: 50%;
  background: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-error));
  display: flex;
  align-items: center;
  justify-content: center;
}

.db-error__title {
  font-size: 1.5rem;
  font-weight: 700;
  margin: 0 0 0.75rem;
  color: rgb(var(--v-theme-on-surface));
}

.db-error__description {
  font-size: 1rem;
  line-height: 1.6;
  color: rgba(var(--v-theme-on-surface), 0.78);
  margin: 0 0 1.5rem;
}

.db-error__alert {
  margin-bottom: 1.5rem;
}

.db-error__section {
  text-align: start;
  background: rgba(var(--v-theme-surface-variant), 0.4);
  border-radius: 12px;
  padding: 1rem 1.25rem;
  margin-bottom: 1rem;
}

.db-error__section-title {
  font-size: 0.875rem;
  font-weight: 600;
  margin: 0 0 0.5rem;
  color: rgb(var(--v-theme-on-surface));
}

.db-error__section-text {
  font-size: 0.9375rem;
  line-height: 1.5;
  color: rgba(var(--v-theme-on-surface), 0.85);
  margin: 0;
}

.db-error__steps {
  margin: 0;
  padding-inline-start: 1.25rem;
  line-height: 1.8;
  color: rgba(var(--v-theme-on-surface), 0.85);
}

.db-error__code {
  display: block;
  margin-top: 0.5rem;
  padding: 0.5rem 0.75rem;
  background: rgba(var(--v-theme-on-surface), 0.06);
  border-radius: 8px;
  font-size: 0.875rem;
}

.db-error__btn-link {
  display: block;
  margin-top: 1.5rem;
  text-decoration: none;
}

.db-error__btn {
  text-transform: none;
  font-weight: 600;
}
</style>
