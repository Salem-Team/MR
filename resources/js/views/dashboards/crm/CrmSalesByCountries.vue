<script setup lang="ts">
import auFlag from '@images/icons/countries/au.png'
import brFlag from '@images/icons/countries/br.png'
import cnFlag from '@images/icons/countries/cn.png'
import frFlag from '@images/icons/countries/fr.png'
import inFlag from '@images/icons/countries/in.png'
import usFlag from '@images/icons/countries/us.png'

const props = defineProps<{
  salesByRegions?: Array<{
    region: string
    stats: string
    subtitle: string
    profitLoss: number
    flag: string
  }>
}>()

const flagMap: Record<string, string> = {
  us: usFlag,
  br: brFlag,
  in: inFlag,
  au: auFlag,
  fr: frFlag,
  cn: cnFlag,
}

const salesByCountries = computed(() => {
  if (!props.salesByRegions || props.salesByRegions.length === 0)
    return []

  return props.salesByRegions.map(item => ({
    avatarImg: flagMap[item.flag] || usFlag,
    stats: item.stats,
    subtitle: item.subtitle,
    profitLoss: item.profitLoss,
  }))
})

const moreList = [
  { title: 'Refresh', value: 'refresh' },
  { title: 'Download', value: 'Download' },
  { title: 'View All', value: 'View All' },
]
</script>

<template>
  <VCard
    title="Sales by Region"
    subtitle="Monthly sales performance overview"
    class="h-100 d-flex flex-column"
  >
    <template #append>
      <div class="mt-n4 me-n2">
        <MoreBtn
          size="small"
          :menu-list="moreList"
        />
      </div>
    </template>

    <VCardText class="flex-grow-1">
      <VList
        v-if="salesByCountries.length > 0"
        class="card-list crm-sales-region-list"
      >
        <VListItem
          v-for="country in salesByCountries"
          :key="country.stats"
        >
          <template #prepend>
            <VAvatar
              size="34"
              color="secondary"
              variant="tonal"
              class="me-1"
              :image="country.avatarImg"
            />
          </template>

          <VListItemTitle class="font-weight-medium">
            {{ country.stats }}
          </VListItemTitle>
          <VListItemSubtitle>
            {{ country.subtitle }}
          </VListItemSubtitle>

          <template #append>
            <div :class="`d-flex align-center font-weight-medium ${country.profitLoss > 0 ? 'text-success' : 'text-error'}`">
              <VIcon
                :icon="country.profitLoss > 0 ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                size="20"
                class="me-1"
              />
              <div class="font-weight-medium">
                {{ Math.abs(country.profitLoss).toFixed(1) }}%
              </div>
            </div>
          </template>
        </VListItem>
      </VList>
      <div
        v-else
        class="text-center py-8"
      >
        <p class="text-body-2 text-medium-emphasis">
          No sales data available
        </p>
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.card-list {
  --v-card-list-gap: 1rem;
}
.crm-sales-region-list {
  min-height: min(200px, 35vh);
}
</style>
