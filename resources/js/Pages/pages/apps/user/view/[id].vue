<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import UserBioPanel from '@/views/apps/user/view/UserBioPanel.vue'
import UserTabAccount from '@/views/apps/user/view/UserTabAccount.vue'
import UserTabBillingsPlans from '@/views/apps/user/view/UserTabBillingsPlans.vue'
import UserTabConnections from '@/views/apps/user/view/UserTabConnections.vue'
import UserTabNotifications from '@/views/apps/user/view/UserTabNotifications.vue'
import UserTabSecurity from '@/views/apps/user/view/UserTabSecurity.vue'

const props = defineProps<{
  user?: any
  stats?: any
  projects?: any[]
  tasks?: any[]
  recentActivity?: any[]
}>()

const userTab = ref(null)

const tabs = [
  { icon: 'tabler-users', title: 'الحساب' },
  { icon: 'tabler-lock', title: 'الأمان' },
  { icon: 'tabler-bookmark', title: 'الفوترة والخطط' },
  { icon: 'tabler-bell', title: 'الإشعارات' },
  { icon: 'tabler-link', title: 'الاتصالات' },
]
</script>

<template>
  <Head :title="user?.name || 'User Profile'" />

  <VRow v-if="user">
    <VCol
      cols="12"
      md="5"
      lg="4"
    >
      <UserBioPanel
        :user-data="user"
        :stats="props.stats"
      />
    </VCol>

    <VCol
      cols="12"
      md="7"
      lg="8"
    >
      <VTabs
        v-model="userTab"
        class="v-tabs-pill"
      >
        <VTab
          v-for="tab in tabs"
          :key="tab.icon"
        >
          <VIcon
            :size="18"
            :icon="tab.icon"
            class="me-1"
          />
          <span>{{ tab.title }}</span>
        </VTab>
      </VTabs>

      <VWindow
        v-model="userTab"
        class="mt-6 disable-tab-transition"
        :touch="false"
      >
        <VWindowItem>
          <UserTabAccount
            :user-data="user"
            :projects="props.projects"
            :tasks="props.tasks"
            :recent-activity="props.recentActivity"
          />
        </VWindowItem>

        <VWindowItem>
          <UserTabSecurity :user-data="user" />
        </VWindowItem>

        <VWindowItem>
          <UserTabBillingsPlans :user-data="user" />
        </VWindowItem>

        <VWindowItem>
          <UserTabNotifications :user-data="user" />
        </VWindowItem>

        <VWindowItem>
          <UserTabConnections :user-data="user" />
        </VWindowItem>
      </VWindow>
    </VCol>
  </VRow>
  <div v-else>
    <VAlert
      type="error"
      variant="tonal"
    >
      User not found!
    </VAlert>
  </div>
</template>
