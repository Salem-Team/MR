<script lang="ts" setup>
interface ProfileItem {
  property: string
  value: string
  icon?: string
}

interface Props {
  data: {
    about?: ProfileItem[]
    contacts?: ProfileItem[]
    teams?: ProfileItem[]
    overview?: ProfileItem[]
  }
}
const props = defineProps<Props>()
</script>

<template>
  <VCard class="profile-about-card mb-4" elevation="0">
    <VCardText class="pa-4">
      <p class="profile-section-label mb-3">
        البيانات الأساسية
      </p>
      <VList class="card-list text-medium-emphasis" density="comfortable">
        <VListItem
          v-for="item in (props.data.about || [])"
          :key="item.property"
          class="profile-list-item px-0"
        >
          <template #prepend>
            <VAvatar size="36" color="primary" variant="tonal" class="me-3">
              <VIcon :icon="item.icon || 'tabler-circle'" size="18" color="primary" />
            </VAvatar>
          </template>
          <VListItemTitle class="d-flex flex-wrap align-center gap-1">
            <span class="font-weight-medium text-high-emphasis">{{ item.property }}:</span>
            <span>{{ item.value }}</span>
          </VListItemTitle>
        </VListItem>
      </VList>
    </VCardText>
  </VCard>

  <VCard class="profile-contacts-card" elevation="0">
    <VCardText class="pa-4">
      <p class="profile-section-label mb-3">
        جهات الاتصال
      </p>
      <VList class="card-list text-medium-emphasis" density="comfortable">
        <VListItem
          v-for="item in (props.data.contacts || [])"
          :key="item.property"
          class="profile-list-item px-0"
        >
          <template #prepend>
            <VAvatar size="36" color="primary" variant="tonal" class="me-3">
              <VIcon :icon="item.icon || 'tabler-phone'" size="18" color="primary" />
            </VAvatar>
          </template>
          <VListItemTitle class="d-flex flex-wrap align-center gap-1">
            <span class="font-weight-medium text-high-emphasis">{{ item.property }}:</span>
            <span>{{ item.value }}</span>
          </VListItemTitle>
        </VListItem>
      </VList>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.card-list {
  --v-card-list-gap: 4px;
}

.profile-section-label {
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.profile-about-card,
.profile-contacts-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  border-radius: 12px;
  transition: box-shadow 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
  }
}

.profile-list-item {
  border-radius: 8px;
  transition: background-color 0.2s ease;
  &:hover {
    background: rgba(var(--v-theme-primary), 0.04);
  }
}
</style>
