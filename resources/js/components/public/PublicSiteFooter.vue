<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { computed, ref } from 'vue'
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'

const { displayName, logoUrl, releaseVersion } = useBranding()

const page = usePage()

const year = new Date().getFullYear()
const logoLoaded = ref(true)

const isLoggedIn = computed(() => {
  const u = (page.props as any).auth?.user
  return u && u.id != null && u.id !== ''
})

const contactInfos = computed(() => {
  const props = page.props as any
  return props.siteContactInfos ?? props.footer_contact_infos ?? []
})

const phone = computed(() => {
  const fromDb = contactInfos.value.find((c: any) => c.type === 'phone_mobile')
  return fromDb?.value || ''
})

const email = computed(() => {
  const fromDb = contactInfos.value.find((c: any) => c.type === 'email')
  return fromDb?.value || ''
})

const branchCount = computed(() =>
  contactInfos.value.filter((c: any) => c.type === 'branch').length,
)

const showFooterVendor = computed(() => true)
</script>

<template>
  <footer class="psf" data-on-dark dir="rtl">
    <div class="psf__main">
      <a href="/" class="psf__brand">
        <img
          v-show="logoLoaded"
          :src="logoUrl"
          :alt="displayName"
          class="psf__logo"
          width="36"
          height="36"
          loading="lazy"
          @error="logoLoaded = false"
        >
        <span class="psf__name">{{ displayName }}</span>
      </a>

      <nav class="psf__nav" aria-label="روابط الموقع">
        <a href="/" class="psf__link">الرئيسية</a>
        <a href="/services" class="psf__link">الخدمات</a>
        <a href="/locations" class="psf__link">الفروع</a>
        <a href="/resources" class="psf__link">المقالات</a>
        <a href="/#contact" class="psf__link">تواصل معنا</a>
        <a v-if="isLoggedIn" href="/dashboard" class="psf__link">لوحة التحكم</a>
        <a v-else href="/login" class="psf__link">تسجيل الدخول</a>
      </nav>

      <div class="psf__contact">
        <a v-if="phone" :href="`tel:${phone}`" class="psf__chip">{{ phone }}</a>
        <a v-if="email" :href="`mailto:${email}`" class="psf__chip">{{ email }}</a>
        <a href="/locations" class="psf__chip psf__chip--accent">
          {{ branchCount > 0 ? `${branchCount} فروع` : 'فروعنا' }}
        </a>
      </div>
    </div>

    <div class="psf__legal">
      <span class="psf__copy">
        &copy; {{ year }} {{ displayName }}. جميع الحقوق محفوظة.
        <span class="psf__version" dir="ltr">{{ releaseVersion }}</span>
      </span>
      <a
        v-if="showFooterVendor"
        href="https://rootk-eg.com/"
        target="_blank"
        rel="noopener noreferrer"
        class="psf__vendor"
        aria-label="ROOTK Systems — rootk-eg.com"
      >
        <RootkMarkIcon class="psf__vendor-icon" />
        <span>Developed by ROOTK SYSTEMS</span>
      </a>
    </div>
  </footer>
</template>

<style scoped lang="scss">
.psf {
  background: var(--brand-secondary);
  color: rgba(255, 255, 255, 0.75);
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
  margin-top: auto;
}

.psf__main {
  max-width: 1100px;
  margin: 0 auto;
  padding: 26px max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px), clamp(16px, 4vw, 40px));
  display: flex;
  align-items: center;
  gap: 20px;
  flex-wrap: wrap;
}

.psf__brand {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  text-decoration: none;
  color: #fff;
  font-weight: 700;
  font-size: 1rem;
  flex-shrink: 0;
}

.psf__logo {
  height: 36px;
  width: auto;
  object-fit: contain;
}

.psf__nav {
  display: flex;
  align-items: center;
  gap: 4px 18px;
  flex-wrap: wrap;
  margin-inline-start: auto;
}

.psf__link {
  color: rgba(255, 255, 255, 0.62);
  text-decoration: none;
  font-size: 0.875rem;
  padding: 4px 0;
  transition: color 0.18s;

  &:hover { color: #fff; }
}

.psf__contact {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  width: 100%;
}

.psf__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  background: rgba(255, 255, 255, 0.04);
  color: rgba(255, 255, 255, 0.78);
  text-decoration: none;
  font-size: 0.8125rem;
  font-weight: 600;
  transition: background 0.18s, border-color 0.18s, color 0.18s;

  &:hover {
    background: rgba(255, 255, 255, 0.09);
    border-color: rgba(255, 255, 255, 0.22);
    color: #fff;
  }

  &--accent {
    border-color: rgba(var(--brand-accent-rgb), 0.35);
    color: var(--brand-accent);
  }
}

.psf__legal {
  border-top: 1px solid rgba(255, 255, 255, 0.07);
  background: rgba(0, 0, 0, 0.22);
  padding: 12px clamp(16px, 4vw, 40px);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.psf__copy {
  font-size: 0.8rem;
  color: rgba(255, 255, 255, 0.42);
}

.psf__version {
  margin-inline-start: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  color: rgba(255, 255, 255, 0.7);
  background: rgba(255, 255, 255, 0.08);
  border: 1px solid rgba(255, 255, 255, 0.12);
}

.psf__vendor {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  text-decoration: none;
  color: rgba(255, 255, 255, 0.45);
  font-size: 0.78rem;
  font-weight: 600;
  transition: color 0.18s;

  &:hover { color: rgba(255, 255, 255, 0.8); }
}

.psf__vendor-icon {
  width: 1rem;
  height: 1rem;
  opacity: 0.65;
}

@media (max-width: 640px) {
  .psf__main {
    flex-direction: column;
    align-items: flex-start;
    gap: 14px;
    padding-block: 22px 18px;
  }

  .psf__nav {
    margin-inline-start: 0;
    width: 100%;
    gap: 6px 14px;
  }

  .psf__link {
    min-height: 40px;
    display: inline-flex;
    align-items: center;
    padding: 6px 2px;
    touch-action: manipulation;
  }

  .psf__contact {
    gap: 8px;
  }

  .psf__chip {
    min-height: 40px;
    padding: 8px 12px;
    touch-action: manipulation;
  }
}

@media (max-width: 400px) {
  .psf__brand span {
    font-size: 0.92rem;
  }

  .psf__chip {
    font-size: 0.78rem;
  }
}
</style>
