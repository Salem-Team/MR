<script setup lang="ts">
import { useAbility } from '@casl/vue'
import { computed, ref } from 'vue'

const props = defineProps<{
  roles: any[]
  selectedRoleId?: number
  isCollapsed?: boolean
}>()

const emit = defineEmits<{
  (e: 'select', role: any): void
  (e: 'create'): void
  (e: 'toggle-collapse'): void
}>()

const { can } = useAbility()
const searchQuery = ref('')

const filteredRoles = computed(() => {
  if (!searchQuery.value)
    return props.roles
  const query = searchQuery.value.toLowerCase()
  return props.roles.filter(role =>
    (role.name_ar?.toLowerCase().includes(query))
    || (role.name?.toLowerCase().includes(query)),
  )
})
</script>

<template>
  <div
    class="role-list-sidebar d-flex flex-column h-100 transition-all"
    :class="{ collapsed: isCollapsed }"
  >
    <!-- Header Area -->
    <div class="sidebar-header pa-4 pb-2">
      <div class="d-flex align-center justify-space-between mb-4">
        <h6 v-if="!isCollapsed" class="text-h6 font-weight-bold mb-0 text-truncate">
          مركز الأدوار
        </h6>
        <VBtn
          icon
          variant="text"
          size="small"
          color="medium-emphasis"
          @click="$emit('toggle-collapse')"
        >
          <VIcon :icon="isCollapsed ? 'tabler-chevrons-right' : 'tabler-chevrons-left'" class="rtl-flip" />
        </VBtn>
      </div>

      <!-- Search Bar -->
      <div v-if="!isCollapsed" class="search-wrapper mb-4">
        <VTextField
          v-model="searchQuery"
          placeholder="بحث..."
          density="compact"
          variant="solo"
          class="glass-search"
          hide-details
          prepend-inner-icon="tabler-search"
        />
      </div>

      <!-- Create Button -->
      <VTooltip :text="isCollapsed ? 'إضافة دور جديد' : ''" location="end">
        <template #activator="{ props: tooltipProps }">
          <VBtn
            v-if="can('create', 'settings.roles')"
            v-bind="tooltipProps"
            block
            color="primary"
            class="mb-2 shadow-neon transition-all"
            :class="{ 'px-2': isCollapsed }"
            @click="$emit('create')"
          >
            <VIcon icon="tabler-plus" :class="{ 'me-2': !isCollapsed }" />
            <span v-if="!isCollapsed">إضافة دور جديد</span>
          </VBtn>
        </template>
      </VTooltip>
    </div>

    <!-- Scrollable List -->
    <div class="flex-grow-1 overflow-y-auto px-3 pb-4 slim-scrollbar">
      <div v-if="filteredRoles.length === 0 && !isCollapsed" class="text-center py-4 text-caption text-medium-emphasis">
        لا توجد نتائج
      </div>

      <div
        v-for="role in filteredRoles"
        :key="role.id"
        class="role-item mb-2 rounded-lg cursor-pointer"
        :class="{ 'active': selectedRoleId === role.id, 'justify-center': isCollapsed }"
        @click="$emit('select', role)"
      >
        <VTooltip :text="role.name_ar || role.name" location="end" :disabled="!isCollapsed">
          <template #activator="{ props: tooltipProps }">
            <div v-bind="tooltipProps" class="role-item-content pa-3 d-flex align-center gap-3">
              <div class="role-avatar-wrapper position-relative">
                <div v-if="selectedRoleId === role.id" class="glow-ring" />
                <VAvatar
                  :color="selectedRoleId === role.id ? 'primary' : 'secondary'"
                  variant="tonal"
                  size="40"
                  class="transition-colors"
                >
                  <VIcon :icon="role.isSystem ? 'tabler-lock' : 'tabler-user-shield'" size="20" />
                </VAvatar>
              </div>

              <div v-if="!isCollapsed" class="role-info flex-grow-1 overflow-hidden">
                <div class="d-flex align-center justify-space-between w-100 mb-1">
                  <span class="text-body-2 font-weight-bold text-truncate" :class="{ 'text-primary': selectedRoleId === role.id }">
                    {{ role.name_ar || role.name }}
                  </span>
                </div>

                <div class="d-flex align-center gap-2">
                  <span class="text-caption text-medium-emphasis">
                    {{ role.usersCount }} مستخدم
                  </span>
                  <VChip
                    v-if="role.isSystem"
                    size="x-small"
                    color="warning"
                    variant="tonal"
                    class="px-1 role-chip-system"
                  >
                    نظام
                  </VChip>
                </div>
              </div>
            </div>
          </template>
        </VTooltip>
      </div>
    </div>
  </div>
</template>

<style scoped lang="scss">
.role-chip-system {
  block-size: 16px;
  font-size: 0.65rem;
}

.role-list-sidebar {
  background: rgba(var(--v-theme-surface), 0.65);
  backdrop-filter: blur(12px) saturate(180%);
  border-left: 1px solid rgba(var(--v-border-color), 0.12);
  height: 100%;
  width: 280px; // Default width

  &.collapsed {
    width: 80px;

    .sidebar-header {
      padding-inline: 12px;
    }

    .role-item {
      border-radius: 12px;
    }
  }
}

.transition-all {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.role-item {
  border: 1px solid transparent;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  overflow: visible;

  &:hover {
    background: rgba(var(--v-theme-on-surface), 0.04);
    transform: translateY(-1px);
  }

  &.active {
    background: linear-gradient(90deg, rgba(var(--v-theme-primary), 0.1) 0%, rgba(var(--v-theme-primary), 0.05) 100%);
    border-color: rgba(var(--v-theme-primary), 0.2);

    // Neon glow effect at the start
    &::before {
      content: '';
      position: absolute;
      right: 0;
      top: 10%;
      bottom: 10%;
      width: 4px;
      background: rgb(var(--v-theme-primary));
      border-radius: 4px 0 0 4px;
      box-shadow: 0 0 10px rgba(var(--v-theme-primary), 0.6);
    }
  }
}

.glow-ring {
  position: absolute;
  top: -4px;
  left: -4px;
  right: -4px;
  bottom: -4px;
  border-radius: 50%;
  border: 2px solid rgba(var(--v-theme-primary), 0.3);
  animation: pulse-glow 2s infinite;
}

@keyframes pulse-glow {
  0% { transform: scale(0.95); opacity: 0.5; }
  50% { transform: scale(1.1); opacity: 0; }
  100% { transform: scale(0.95); opacity: 0; }
}

.shadow-neon {
  box-shadow: 0 0 15px rgba(var(--v-theme-primary), 0.4);

  &:hover {
    box-shadow: 0 0 25px rgba(var(--v-theme-primary), 0.6);
  }
}

.glass-search :deep(.v-field) {
  background: rgba(var(--v-theme-surface), 0.5);
  backdrop-filter: blur(4px);
  box-shadow: none;
  border: 1px solid rgba(var(--v-border-color), 0.2);

  &.v-field--focused {
    border-color: rgb(var(--v-theme-primary));
    box-shadow: 0 0 10px rgba(var(--v-theme-primary), 0.15);
  }
}

.rtl-flip {
  transform: scaleX(-1);
}

.slim-scrollbar {
  &::-webkit-scrollbar {
    width: 4px;
  }
  &::-webkit-scrollbar-thumb {
    background: rgba(var(--v-theme-on-surface), 0.15);
    border-radius: 4px;
  }
}
</style>
