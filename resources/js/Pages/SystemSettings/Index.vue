<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'

defineProps<{
  modules: Array<{ slug: string; title: string; subtitle: string; icon: string }>
}>()

definePage({ meta: { layout: 'default' } })
</script>

<template>
  <Head title="الإعدادات" />
  <div dir="rtl">
    <VCard
      class="mb-6"
      :href="`${ROUTES.SYSTEM_SETTINGS}/general`"
      @click.prevent="$inertia.visit(`${ROUTES.SYSTEM_SETTINGS}/general`)"
    >
      <VCardText class="d-flex align-center gap-4">
        <VAvatar
          rounded
          variant="tonal"
          color="primary"
          size="48"
        >
          <VIcon icon="tabler-settings" />
        </VAvatar>
        <div class="flex-grow-1">
          <div class="text-h6">
            إعدادات النظام
          </div>
          <div class="text-body-2 text-medium-emphasis">
            ترقيم الملفات والفروع وسياسات عامة
          </div>
        </div>
        <VIcon icon="tabler-chevron-left" />
      </VCardText>
    </VCard>

    <h5 class="text-h5 mb-4">
      إعدادات الموديولات
    </h5>
    <VRow>
      <VCol
        v-for="m in modules"
        :key="m.slug"
        cols="12"
        md="6"
      >
        <VCard
          :href="`${ROUTES.SYSTEM_SETTINGS}/modules/${m.slug}`"
          @click.prevent="$inertia.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/${m.slug}`)"
        >
          <VCardText class="d-flex align-center gap-4">
            <VAvatar
              rounded
              variant="tonal"
              color="primary"
              size="44"
            >
              <VIcon :icon="m.icon" />
            </VAvatar>
            <div class="flex-grow-1">
              <div class="text-subtitle-1 font-weight-medium">
                {{ m.title }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                {{ m.subtitle }}
              </div>
            </div>
            <VIcon icon="tabler-chevron-left" />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
