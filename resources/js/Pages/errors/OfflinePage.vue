<script setup lang="ts">
/**
 * Professional offline page — matches system design, clear actions.
 */
import { storeToRefs } from 'pinia'
import { Head, Link, router } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import ErrorPageContent from '@/components/ErrorPageContent.vue'
import { ERROR_TYPES } from '@/offline/errorTypes'
import { isSyncingRef, pendingCount } from '@/offline'
import { useNetworkStore } from '@/offline/networkStore'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const { displayName, logoUrl } = useBranding()
const networkStore = useNetworkStore()
const { status } = storeToRefs(networkStore)
const syncing = isSyncingRef
const pending = pendingCount
</script>

<template>
  <Head :title="`لا يوجد اتصال | ${displayName}`">
    <meta name="description" :content="`أنت غير متصل بالإنترنت. حاول مرة أخرى عند عودة الاتصال — ${displayName}.`">
  </Head>
  <div class="error-page auth-wrapper bg-surface">
    <Link href="/" class="error-page__brand">
      <img :src="logoUrl" :alt="displayName" class="error-page__brand-logo" width="40" height="40">
      <span class="error-page__brand-title">{{ displayName }}</span>
    </Link>

    <div class="error-page__card-wrap">
      <VCard class="error-page__card offline-card" max-width="560" dir="rtl" elevation="2">
        <VCardText class="pa-6 pa-sm-8">
          <ErrorPageContent
            :error-type="ERROR_TYPES.OFFLINE_MODE"
            :network-status="status"
          />
          <VAlert
            v-if="pending > 0 && !syncing"
            type="info"
            variant="tonal"
            class="offline-card__alert"
            border
            density="comfortable"
          >
            <strong>في انتظار المزامنة:</strong> {{ pending }} عملية ستُرسل تلقائياً عند عودة الاتصال.
          </VAlert>
          <VAlert
            v-if="syncing"
            type="success"
            variant="tonal"
            class="offline-card__alert"
            border
            density="comfortable"
          >
            جاري مزامنة التغييرات...
          </VAlert>
          <div class="offline-card__actions">
            <VBtn variant="flat" color="primary" size="large" @click="router.visit('/dashboard')">
              <VIcon icon="tabler-layout-dashboard" start />
              لوحة التحكم
            </VBtn>
            <VBtn variant="tonal" size="large" @click="window.location.reload()">
              <VIcon icon="tabler-refresh" start />
              تحديث الصفحة
            </VBtn>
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

.error-page__brand-logo {
  height: 40px;
  width: auto;
  max-width: 120px;
  object-fit: contain;
}

.error-page__brand:hover {
  opacity: 0.85;
}

.error-page__brand :deep(.app-logo-img) {
  height: 40px;
  width: auto;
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

.offline-card__alert {
  margin-top: 1.25rem;
}

.offline-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  justify-content: center;
  margin-top: 1.5rem;
}

.offline-card__actions .v-btn {
  text-transform: none;
  font-weight: 600;
}
</style>
