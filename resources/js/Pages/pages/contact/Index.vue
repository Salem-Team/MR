<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { ref } from 'vue'
import { BRANCHES, EMAIL, PHONES, mailtoLink } from '@/data/business'

const { displayName, logoUrl } = useBranding()

const pageTitle = 'معلومات الاتصال'
const mapLoaded = ref<Record<string, boolean>>({})

function loadMap(branchId: string) {
  mapLoaded.value[branchId] = true
}
</script>

<template>
  <Head :title="pageTitle" />
  <div class="contact-page">
    <div class="contact-page__header mb-6">
      <h1 class="text-h4 font-weight-semibold mb-1">
        {{ pageTitle }}
      </h1>
      <p class="text-body-1 text-medium-emphasis mb-0">
        عناوين وفروع {{ displayName }} وأرقام الهواتف والبريد الإلكتروني
      </p>
    </div>

    <VRow>
      <!-- Branches -->
      <VCol
        v-for="branch in BRANCHES"
        :key="branch.id"
        cols="12"
        md="6"
      >
        <VCard class="h-100">
          <VCardItem class="pb-2">
            <div class="d-flex align-center gap-2">
              <VAvatar
                size="40"
                color="primary"
                variant="tonal"
                rounded
              >
                <VIcon
                  :icon="branch.id === 'main' ? 'tabler-map-pin' : 'tabler-building'"
                  size="22"
                />
              </VAvatar>
              <div>
                <VCardTitle class="text-body-1 font-weight-semibold pa-0">
                  {{ branch.label }}
                </VCardTitle>
              </div>
            </div>
          </VCardItem>
          <VCardText class="pt-0">
            <p class="text-body-2 mb-3 text-high-emphasis">
              {{ branch.address }}
            </p>
            <VBtn
              v-if="branch.mapUrl"
              :href="branch.mapUrl"
              target="_blank"
              rel="noopener noreferrer"
              variant="tonal"
              color="primary"
              size="small"
              class="me-2"
            >
              <VIcon
                icon="tabler-map"
                size="18"
                start
              />
              عرض على الخريطة
            </VBtn>
          </VCardText>
          <!-- Lazy iframe placeholder: optional; can show link only -->
          <div
            v-if="branch.mapUrl && mapLoaded[branch.id]"
            class="contact-page__map-wrap pa-3 pt-0"
          >
            <iframe
              :src="`https://www.google.com/maps?q=${encodeURIComponent(branch.address)}&output=embed`"
              class="contact-page__map-iframe"
              loading="lazy"
              title="خريطة الموقع"
            />
          </div>
          <VCardText
            v-else-if="branch.mapUrl"
            class="pt-0"
          >
            <VBtn
              variant="text"
              color="primary"
              size="small"
              @click="loadMap(branch.id)"
            >
              تحميل الخريطة
            </VBtn>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Phones -->
      <VCol
        cols="12"
        md="6"
      >
        <VCard class="h-100">
          <VCardItem class="pb-2">
            <div class="d-flex align-center gap-2">
              <VAvatar
                size="40"
                color="primary"
                variant="tonal"
                rounded
              >
                <VIcon
                  icon="tabler-phone"
                  size="22"
                />
              </VAvatar>
              <VCardTitle class="text-body-1 font-weight-semibold pa-0">
                هواتف
              </VCardTitle>
            </div>
          </VCardItem>
          <VCardText class="pt-0">
            <div class="d-flex flex-column gap-2">
              <a
                v-for="p in PHONES.mobile"
                :key="p.number"
                :href="`tel:${p.tel}`"
                class="contact-page__link text-body-2 d-flex align-center gap-2"
              >
                <VIcon
                  icon="tabler-device-mobile"
                  size="18"
                />
                {{ p.number }}
              </a>
              <div class="text-caption text-medium-emphasis mt-1">
                أرضي:
              </div>
              <a
                v-for="p in PHONES.landline"
                :key="p.number"
                :href="`tel:${p.tel}`"
                class="contact-page__link text-body-2 d-flex align-center gap-2"
              >
                <VIcon
                  icon="tabler-phone"
                  size="18"
                />
                {{ p.label }} {{ p.number }}
              </a>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Email -->
      <VCol
        cols="12"
        md="6"
      >
        <VCard class="h-100">
          <VCardItem class="pb-2">
            <div class="d-flex align-center gap-2">
              <VAvatar
                size="40"
                color="primary"
                variant="tonal"
                rounded
              >
                <VIcon
                  icon="tabler-mail"
                  size="22"
                />
              </VAvatar>
              <VCardTitle class="text-body-1 font-weight-semibold pa-0">
                البريد الإلكتروني
              </VCardTitle>
            </div>
          </VCardItem>
          <VCardText class="pt-0">
            <a
              :href="mailtoLink()"
              class="contact-page__link text-body-2 d-flex align-center gap-2"
            >
              <VIcon
                icon="tabler-mail"
                size="18"
              />
              {{ EMAIL }}
            </a>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.contact-page {
  max-width: 100%;
}

.contact-page__header {
  color: rgb(var(--v-theme-on-surface));
}

.contact-page__link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  transition: opacity 0.2s ease;
}

.contact-page__link:hover {
  opacity: 0.85;
  text-decoration: underline;
}

.contact-page__map-wrap {
  max-width: 100%;
}

.contact-page__map-iframe {
  width: 100%;
  height: 200px;
  border: 0;
  border-radius: var(--ds-radius-sm, 8px);
}
</style>
