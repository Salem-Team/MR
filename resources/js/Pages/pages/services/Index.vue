<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { SERVICES, SERVICE_CATEGORIES } from '@/data/business'

const { displayName, logoUrl } = useBranding()

const pageTitle = 'الخدمات'
</script>

<template>
  <Head :title="pageTitle" />
  <div class="services-page">
    <div class="services-page__header mb-6">
      <h1 class="text-h4 font-weight-semibold mb-1">
        {{ pageTitle }}
      </h1>
      <p class="text-body-1 text-medium-emphasis mb-0">
        خدمات {{ displayName }}
      </p>
    </div>

    <!-- Flat grid: all services as cards -->
    <VRow class="services-page__grid">
      <VCol
        v-for="service in SERVICES"
        :key="service.id"
        cols="12"
        sm="6"
        lg="4"
      >
        <VCard class="h-100 services-page__card">
          <VCardItem class="pb-2">
            <div class="d-flex align-start gap-3">
              <VAvatar
                size="44"
                color="primary"
                variant="tonal"
                rounded
              >
                <VIcon
                  :icon="service.icon || 'tabler-briefcase'"
                  size="24"
                />
              </VAvatar>
              <div class="flex-grow-1 min-w-0">
                <VCardTitle class="text-body-1 font-weight-semibold pa-0 line-height-tight">
                  {{ service.title }}
                </VCardTitle>
                <VChip
                  v-if="SERVICE_CATEGORIES[service.category]"
                  size="x-small"
                  variant="tonal"
                  color="primary"
                  class="mt-1"
                >
                  {{ SERVICE_CATEGORIES[service.category] }}
                </VChip>
              </div>
            </div>
          </VCardItem>
          <VCardText class="pt-0 text-body-2 text-medium-emphasis">
            {{ service.description }}
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.services-page {
  max-width: 100%;
}

.services-page__header {
  color: rgb(var(--v-theme-on-surface));
}

.services-page__grid {
  --services-gap: var(--ds-space-5, 1.25rem);
}

.services-page__card {
  transition: box-shadow var(--ds-transition-base), border-color var(--ds-transition-base);
}

.services-page__card:hover {
  box-shadow: var(--ds-shadow-md, 0 4px 12px rgba(0, 0, 0, 0.08));
}
</style>
