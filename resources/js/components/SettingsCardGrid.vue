<script setup lang="ts">
import { router } from '@inertiajs/vue3'

defineProps<{
  sections: Array<{
    title: string
    cards: Array<{ title: string; description: string; icon: string; href: string }>
  }>
}>()
</script>

<template>
  <section
    v-for="s in sections"
    :key="s.title"
    class="mb-6"
  >
    <h5 class="text-h5 mb-4">
      {{ s.title }}
    </h5>
    <VRow>
      <VCol
        v-for="c in s.cards"
        :key="c.href"
        cols="12"
        md="6"
      >
        <VCard
          class="h-100"
          :href="c.href"
          @click.exact.prevent="router.visit(c.href)"
        >
          <VCardText class="d-flex align-center gap-4">
            <VAvatar
              rounded
              variant="tonal"
              color="primary"
              size="44"
            >
              <VIcon :icon="c.icon" />
            </VAvatar>
            <div class="flex-grow-1 min-w-0">
              <div class="text-subtitle-1 font-weight-medium">
                {{ c.title }}
              </div>
              <div class="text-body-2 text-medium-emphasis text-truncate">
                {{ c.description }}
              </div>
            </div>
            <VIcon icon="tabler-chevron-left" />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </section>
</template>
