<script lang="ts" setup>
import { Head, router } from '@inertiajs/vue3'
import type { TeamsTabData } from '@db/pages/profile/types'
import { computed } from 'vue'
import { route } from 'ziggy-js'
import { useDisplay } from 'vuetify'
import UserProfileHeader from '@/views/pages/user-profile/UserProfileHeader.vue'
import UserConnections from '@/views/pages/user-profile/connections/index.vue'
import UserProfile from '@/views/pages/user-profile/profile/index.vue'
import UserProjects from '@/views/pages/user-profile/projects/index.vue'
import UserTeam from '@/views/pages/user-profile/team/index.vue'

const props = defineProps<{
  tab: string
  user: any
  teamData: TeamsTabData
  profileData: any
  userPermissions: Array<{ slug: string; name_ar: string }>
  projectsTabData: {
    projects: Array<{ id: number; name: string; code?: string; status?: string; progress?: number; client?: { id: number; name: string; phone?: string; email?: string } }>
    my_tasks: Array<{ id: number; name: string; status?: string; progress?: number; project?: { id: number; name: string; code?: string } }>
    team_with_me: Array<{
      user: { id: number; name: string; email?: string; phone?: string | null }
      project_names: string[]
      shared_projects?: Array<{ id: number; name: string; code?: string | null }>
      tasks_in_common: Array<{ task_id: number; task_name: string; project_name: string }>
    }>
    contacts: Array<{ type: string; id: number; name: string; company?: string; phone?: string; email?: string; label?: string }>
    documents: { by_task: any[]; by_project: any[]; by_client: any[] }
  } | null
  connectionsTabData: {
    categories: Array<{
      key: string
      title: string
      subtitle: string
      icon: string
      color: string
      contacts: Array<Record<string, unknown>>
    }>
    stats: { projects_count: number; colleagues_count: number; clients_count: number; admins_count: number }
  } | null
}>()

const display = useDisplay()
const tabsGrow = computed(() => !display.smAndDown.value)
const tabIconSize = computed(() => (display.xs.value ? 18 : 20))

const tabItems = computed(() => {
  const narrow = display.xs.value
  return [
    { title: narrow ? 'الملف' : 'الملف الشخصي', icon: 'tabler-user-check', tab: 'profile' },
    { title: 'الفريق', icon: 'tabler-users', tab: 'teams' },
    { title: narrow ? 'مشاريع' : 'المشاريع', icon: 'tabler-layout-grid', tab: 'projects' },
    { title: narrow ? 'اتصالات' : 'الاتصالات', icon: 'tabler-phone', tab: 'connections' },
  ]
})

const activeTab = computed({
  get: () => props.tab,
  set: (val) => {
    router.get(route('pages.user-profile.tab', { tab: val }), {}, {
      preserveState: true,
      replace: true,
    })
  },
})

const tabs = [
  { title: 'الملف الشخصي', icon: 'tabler-user-check', tab: 'profile' },
  { title: 'الفريق', icon: 'tabler-users', tab: 'teams' },
  { title: 'المشاريع', icon: 'tabler-layout-grid', tab: 'projects' },
  { title: 'الاتصالات', icon: 'tabler-link', tab: 'connections' },
]
</script>

<template>
  <Head title="الملف الشخصي" />
  <div class="user-profile-page" dir="rtl">
    <UserProfileHeader :user="user" />

    <div class="user-profile-tabs-sticky">
      <VCard class="user-profile-tabs-wrapper" elevation="0">
        <VTabs
          v-model="activeTab"
          class="user-profile-tabs"
          :grow="tabsGrow"
          show-arrows
          density="comfortable"
          color="primary"
          align-tabs="start"
        >
          <VTab
            v-for="item in tabItems"
            :key="item.tab"
            :value="item.tab"
            class="user-profile-tab"
            :ripple="true"
          >
            <VIcon :size="tabIconSize" start :icon="item.icon" class="user-profile-tab-icon" />
            <span class="user-profile-tab-label">{{ item.title }}</span>
          </VTab>
        </VTabs>
      </VCard>
    </div>

    <VWindow v-model="activeTab" class="user-profile-window" :transition="false">
      <VWindowItem value="profile">
        <UserProfile :profile-data="profileData" :user="user" :user-permissions="userPermissions" />
      </VWindowItem>
      <VWindowItem value="teams">
        <UserTeam :team-data="props.teamData" />
      </VWindowItem>
      <VWindowItem value="projects">
        <UserProjects :projects-tab-data="projectsTabData" />
      </VWindowItem>
      <VWindowItem value="connections">
        <UserConnections :connections-tab-data="connectionsTabData" />
      </VWindowItem>
    </VWindow>
  </div>
</template>

<style lang="scss" scoped>
$user-profile-bp: 600px;

.user-profile-page {
  max-width: 100%;
  min-width: 0;
  padding-inline: max(12px, env(safe-area-inset-left, 0px)) max(12px, env(safe-area-inset-right, 0px));
  padding-bottom: max(16px, env(safe-area-inset-bottom, 0px));
  padding-top: 4px;
  box-sizing: border-box;
}

.user-profile-tabs-sticky {
  position: sticky;
  top: max(0px, env(safe-area-inset-top, 0px));
  z-index: 8;
  margin-bottom: 1rem;
  @media (min-width: $user-profile-bp) {
    margin-bottom: 1.5rem;
  }
}

.user-profile-tabs-wrapper {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.09);
  border-radius: 16px;
  overflow: hidden;
  background: rgba(var(--v-theme-surface), 0.94);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  box-shadow: 0 6px 28px rgba(0, 0, 0, 0.06);
}

.user-profile-tabs {
  :deep(.v-slide-group__content) {
    gap: 2px;
  }
  :deep(.v-tab) {
    text-transform: none;
    font-weight: 600;
    letter-spacing: 0;
    min-height: 48px;
    min-width: 72px;
    padding-inline: 12px;
    border-radius: 10px;
    transition: background 0.15s ease, color 0.15s ease;
    @media (max-width: #{$user-profile-bp - 1px}) {
      min-height: 52px;
      min-width: 0;
      flex-shrink: 0;
      padding-inline: 14px;
    }
  }
  :deep(.v-tab--selected) {
    color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.1);
  }
  :deep(.v-tabs__slider) {
    height: 3px;
    border-radius: 3px 3px 0 0;
  }
  :deep(.v-slide-group) {
    scrollbar-width: none;
    &::-webkit-scrollbar {
      display: none;
    }
  }
}

.user-profile-tab-label {
  font-size: 0.8125rem;
  @media (min-width: $user-profile-bp) {
    font-size: 0.875rem;
  }
}

.user-profile-window {
  min-height: min(50dvh, 400px);
  padding-bottom: 8px;
}

@media (prefers-reduced-motion: reduce) {
  .user-profile-tabs :deep(.v-tab) {
    transition: none;
  }
}
</style>
