<script lang="ts" setup>
import { computed } from 'vue'
import { useDisplay } from 'vuetify'

const props = defineProps<{
  user?: {
    name?: string
    email?: string
    role_label?: string
    role?: string
    profile_picture?: string | null
    status?: string
  } | null
}>()

const displayName = computed(() => props.user?.name || 'المستخدم')
const initials = computed(() => {
  const name = displayName.value
  if (!name)
    return '؟'
  const parts = name.trim().split(/\s+/)
  if (parts.length >= 2)
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  return name.slice(0, 2).toUpperCase()
})

const display = useDisplay()
const avatarSize = computed(() => (display.xs.value ? 88 : 112))
</script>

<template>
  <VCard class="user-profile-page-header mb-6" dir="rtl" elevation="0">
    <div class="profile-header-bg" />
    <VCardText class="profile-header-content">
      <div class="d-flex flex-column flex-sm-row align-center gap-5">
        <VAvatar
          :size="avatarSize"
          class="profile-header-avatar flex-shrink-0"
          color="primary"
          variant="tonal"
        >
          <VImg
            v-if="user?.profile_picture"
            :src="user.profile_picture"
            cover
            alt=""
          />
          <span v-else class="text-h2 font-weight-bold">{{ initials }}</span>
        </VAvatar>
        <div class="profile-header-info text-center text-sm-start flex-grow-1">
          <h1 class="profile-header-name font-weight-semibold mb-2">
            {{ displayName }}
          </h1>
          <p v-if="user?.email" class="text-medium-emphasis mb-3 profile-header-email">
            {{ user.email }}
          </p>
          <VChip
            v-if="user?.role_label || user?.role"
            size="small"
            color="primary"
            variant="tonal"
            class="profile-header-chip"
          >
            {{ user?.role_label || user?.role }}
          </VChip>
        </div>
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.user-profile-page-header {
  position: relative;
  overflow: hidden;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 18px;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.06);
  @media (max-width: 599px) {
    border-radius: 18px;
  }
}

.profile-header-bg {
  position: absolute;
  inset: 0;
  height: 148px;
  background: linear-gradient(
    125deg,
    rgba(var(--v-theme-primary), 0.18) 0%,
    rgba(var(--v-theme-primary), 0.06) 42%,
    rgba(var(--v-theme-surface), 0) 72%
  );
  @media (max-width: 599px) {
    height: 128px;
  }
}

.profile-header-content {
  position: relative;
  padding: 1.5rem 1rem 1.35rem;
  @media (min-width: 600px) {
    padding: 2rem 1.5rem 1.75rem;
  }
}

.profile-header-name {
  font-size: 1.35rem;
  line-height: 1.3;
  letter-spacing: -0.02em;
  @media (min-width: 600px) {
    font-size: 1.75rem;
  }
  @media (min-width: 960px) {
    font-size: 2rem;
  }
}

.profile-header-avatar {
  border: 4px solid rgb(var(--v-theme-surface));
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  transition: transform 0.2s ease;
}

.profile-header-email {
  opacity: 0.9;
  font-size: 0.875rem;
  line-height: 1.45;
  word-break: break-word;
  @media (min-width: 600px) {
    font-size: 1rem;
  }
}

.profile-header-chip {
  font-weight: 500;
}
</style>
