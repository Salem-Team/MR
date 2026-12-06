<script setup lang="ts">
import { computed, ref } from 'vue'
import { BRANCHES, EMAIL, PHONES, mailtoLink } from '@/data/business'

const props = withDefaults(defineProps<{ contactInfos?: any[] }>(), { contactInfos: () => [] })

const copySnackbarVisible = ref(false)

// عند وجود بيانات من قاعدة البيانات نعرضها؛ وإلا نستخدم business.ts
const branches = computed(() => {
  const fromDb = (props.contactInfos || []).filter((c: any) => c.type === 'branch')
  if (fromDb.length > 0)
    return fromDb.map((c: any, i: number) => ({ id: `branch-${c.id ?? i}`, label: c.label || 'فرع', address: c.value, mapUrl: c.value_extra }))

  return BRANCHES
})

const phonesMobile = computed(() => {
  const fromDb = (props.contactInfos || []).filter((c: any) => c.type === 'phone_mobile')
  if (fromDb.length > 0)
    return fromDb.map((c: any) => ({ number: c.value, tel: c.value_extra || c.value, label: c.label || 'موبايل' }))

  return PHONES.mobile
})

const phonesLandline = computed(() => {
  const fromDb = (props.contactInfos || []).filter((c: any) => c.type === 'phone_landline')
  if (fromDb.length > 0)
    return fromDb.map((c: any) => ({ number: c.value, tel: c.value_extra || c.value, label: c.label || 'أرضي' }))

  return PHONES.landline
})

const email = computed(() => {
  const fromDb = (props.contactInfos || []).find((c: any) => c.type === 'email')
  return fromDb?.value ?? EMAIL
})

function copyToClipboard(text: string) {
  if (typeof navigator?.clipboard?.writeText !== 'function')
    return
  navigator.clipboard.writeText(text).then(() => {
    copySnackbarVisible.value = true
  }).catch(() => {})
}
</script>

<template>
  <div class="app-footer-contact">
    <div class="app-footer-contact__inner">
      <div
        v-for="branch in branches"
        :key="branch.id"
        class="app-footer-contact__item"
      >
        <VIcon
          :icon="String(branch.id).startsWith('main') ? 'tabler-map-pin' : 'tabler-building'"
          size="20"
          class="app-footer-contact__icon"
        />
        <div class="app-footer-contact__content">
          <span class="app-footer-contact__label">{{ branch.label }}</span>
          <p class="app-footer-contact__text">
            {{ branch.address }}
          </p>
          <VTooltip
            :text="`نسخ عنوان ${branch.label}`"
            location="top"
          >
            <template #activator="{ props: tProps }">
              <VBtn
                v-bind="tProps"
                variant="text"
                size="x-small"
                color="primary"
                class="app-footer-contact__copy-btn"
                :aria-label="`نسخ عنوان ${branch.label}`"
                @click="copyToClipboard(branch.address)"
              >
                <VIcon icon="tabler-copy" size="14" aria-hidden="true" />
              </VBtn>
            </template>
          </VTooltip>
          <a
            v-if="branch.mapUrl"
            :href="branch.mapUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="app-footer-contact__map-link"
          >
            عرض على الخريطة
          </a>
        </div>
      </div>
      <div class="app-footer-contact__item">
        <VIcon icon="tabler-phone" size="20" class="app-footer-contact__icon" />
        <div class="app-footer-contact__content">
          <span class="app-footer-contact__label">هواتف</span>
          <div class="app-footer-contact__links">
            <a
              v-for="p in phonesMobile"
              :key="p.number"
              :href="`tel:${p.tel}`"
              class="app-footer-contact__link"
            >
              {{ p.number }}
            </a>
          </div>
          <div v-if="phonesLandline.length" class="app-footer-contact__landlines">
            <span class="app-footer-contact__landline-label">أرضي:</span>
            <a
              v-for="p in phonesLandline"
              :key="p.number"
              :href="`tel:${p.tel}`"
              class="app-footer-contact__link"
            >
              {{ p.label }} {{ p.number }}
            </a>
          </div>
        </div>
      </div>
      <div class="app-footer-contact__item">
        <VIcon icon="tabler-mail" size="20" class="app-footer-contact__icon" />
        <div class="app-footer-contact__content">
          <span class="app-footer-contact__label">البريد الإلكتروني</span>
          <a :href="`mailto:${email}`" class="app-footer-contact__link app-footer-contact__link-email">{{ email }}</a>
          <VTooltip
            text="نسخ البريد الإلكتروني"
            location="top"
          >
            <template #activator="{ props: tProps }">
              <VBtn
                v-bind="tProps"
                variant="text"
                size="x-small"
                color="primary"
                class="app-footer-contact__copy-btn"
                aria-label="نسخ البريد الإلكتروني"
                @click="copyToClipboard(email)"
              >
                <VIcon icon="tabler-copy" size="14" aria-hidden="true" />
              </VBtn>
            </template>
          </VTooltip>
        </div>
      </div>
    </div>
    <VSnackbar
      v-model="copySnackbarVisible"
      :timeout="2000"
      location="bottom"
      color="primary"
    >
      تم النسخ
    </VSnackbar>
  </div>
</template>

<style scoped lang="scss">
.app-footer-contact {
  padding: clamp(1.25rem, 3.5vw, 2rem) clamp(1rem, 3vw, 1.75rem);
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.app-footer-contact__inner {
  display: grid;
  grid-template-columns: 1fr;
  gap: clamp(1.125rem, 2.5vw, 1.75rem);
  max-width: 1200px;
  margin: 0 auto;
}

@media (min-width: 600px) {
  .app-footer-contact__inner {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: clamp(1.25rem, 2.5vw, 1.85rem);
  }
}

@media (min-width: 960px) {
  .app-footer-contact__inner {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: clamp(1.35rem, 2.2vw, 2rem);
  }
}

.app-footer-contact__item {
  display: flex;
  gap: clamp(0.65rem, 1.5vw, 0.85rem);
  align-items: flex-start;
  padding: clamp(0.85rem, 2vw, 1.1rem) clamp(0.85rem, 2vw, 1.15rem);
  border-radius: 14px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  background-color: rgba(var(--v-theme-on-surface), 0.02);
  box-shadow: 0 1px 0 rgba(255, 255, 255, 0.04);
  transition:
    border-color 0.25s ease,
    box-shadow 0.25s ease,
    transform 0.25s ease;
}

.app-footer-contact__item:hover {
  border-color: rgba(var(--v-theme-primary), 0.22);
  box-shadow: 0 6px 20px rgba(var(--v-theme-on-surface), 0.06);
  transform: translateY(-1px);
}

.app-footer-contact__icon {
  flex-shrink: 0;
  margin-top: 3px;
  color: rgb(var(--v-theme-primary));
  opacity: 0.92;
}

.app-footer-contact__content {
  flex: 1;
  min-width: 0;
}

.app-footer-contact__label {
  display: block;
  font-size: clamp(0.7rem, 1.4vw, 0.78rem);
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: rgba(var(--v-theme-on-surface), 0.85);
  margin-bottom: 6px;
}

.app-footer-contact__text {
  margin: 0 0 6px 0;
  line-height: 1.65;
  font-size: clamp(0.8125rem, 1.6vw, 0.9375rem);
  color: rgba(var(--v-theme-on-surface), 0.78);
}

.app-footer-contact__links {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-bottom: 4px;
}

.app-footer-contact__landlines {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
  align-items: center;
  font-size: 0.75rem;
}

.app-footer-contact__landline-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  margin-inline-end: 4px;
}

.app-footer-contact__link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  transition: color 0.2s ease, opacity 0.2s ease;
}

.app-footer-contact__link:hover {
  opacity: 0.85;
  text-decoration: underline;
}

.app-footer-contact__link-email {
  word-break: break-word;
  overflow-wrap: anywhere;
}

.app-footer-contact__copy-btn {
  min-width: 0 !important;
  padding: 2px !important;
  margin-top: 2px;
}

.app-footer-contact__map-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
  padding: 8px 14px;
  border-radius: 10px;
  font-size: clamp(0.78rem, 1.5vw, 0.875rem);
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  /* ألوان صريحة + حدود — متصفحات قديمة بدون color-mix */
  background-color: rgba(var(--v-theme-primary), 0.1);
  border: 1px solid rgba(var(--v-theme-primary), 0.28);
  -webkit-tap-highlight-color: transparent;
  transition:
    background-color 0.2s ease,
    border-color 0.2s ease,
    transform 0.2s ease,
    box-shadow 0.2s ease;
}
.app-footer-contact__map-link:hover {
  background-color: rgba(var(--v-theme-primary), 0.16);
  border-color: rgba(var(--v-theme-primary), 0.4);
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(var(--v-theme-on-surface), 0.08);
}

@media (max-width: 599px) {
  .app-footer-contact {
    padding: clamp(1rem, 4vw, 1.35rem) max(var(--app-gutter-x, 16px), env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }

  .app-footer-contact__item {
    padding: 0.85rem 0.95rem;
  }

  .app-footer-contact__copy-btn {
    min-width: 44px !important;
    min-height: 44px !important;
    padding: 0 !important;
    border-radius: 10px;
  }

  .app-footer-contact__map-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    margin-top: 8px;
    padding-inline: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .app-footer-contact__item,
  .app-footer-contact__map-link {
    transition: none;
  }
  .app-footer-contact__item:hover,
  .app-footer-contact__map-link:hover {
    transform: none;
  }
}
</style>
