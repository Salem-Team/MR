<script setup lang="ts">
import { useAbility } from '@casl/vue'
import girlUsingMobile from '@images/pages/girl-using-mobile.png'
import { router } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'
import AddEditRoleDialog from '@/components/components/dialogs/AddEditRoleDialog.vue'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  roles?: any[]
}>()

const { can } = useAbility()
const { showConfirmDelete, showAlert } = useDialog()
const isAddRoleDialogVisible = ref(false)
const isEditRoleDialogVisible = ref(false)
const selectedRole = ref<any>(null)
const permissions = ref<Record<string, any[]>>({})

// Convert backend roles to frontend format
const roles = computed(() => {
  if (!props.roles)
    return []

  return props.roles.map(role => ({
    id: role.id,
    name: role.name || role.name_ar || role.slug,
    name_ar: role.name_ar,
    slug: role.slug,
    description: role.description,
    description_ar: role.description_ar,
    usersCount: role.users_count || role.users?.length || 0,
    permissionsCount: role.permissions_count || role.permissions?.length || 0,
    isSystem: role.is_system,
    isActive: role.is_active,
    permissions: role.permissions || [],
  }))
})

async function openAddRole() {
  selectedRole.value = null
  // Fetch permissions for new role
  try {
    const response = await fetch('/roles/create', {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
    if (response.ok) {
      const data = await response.json()
      if (data.permissions)
        permissions.value = data.permissions
    }
  }
  catch (e) {
    console.error('Error fetching permissions:', e)
    permissions.value = {}
  }
  isAddRoleDialogVisible.value = true
}

async function openEditRole(role: any) {
  selectedRole.value = role
  // Fetch role with permissions
  try {
    const response = await fetch(`/roles/${role.id}/edit`, {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
    if (response.ok) {
      const data = await response.json()
      if (data.permissions)
        permissions.value = data.permissions

      if (data.role)
        selectedRole.value = data.role
    }
  }
  catch (e) {
    console.error('Error fetching role:', e)
    // Fallback: use role from props
    permissions.value = {}
    if (role.permissions) {
      // Group permissions by module
      const grouped: Record<string, any[]> = {}
      role.permissions.forEach((perm: any) => {
        if (!grouped[perm.module])
          grouped[perm.module] = []

        grouped[perm.module].push({
          ...perm,
          has_permission: true,
        })
      })
      permissions.value = grouped
    }
  }
  isEditRoleDialogVisible.value = true
}

async function deleteRole(roleId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الدور؟')) {
    router.delete(`/roles/${roleId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['roles'] })
      },
      onError: (errors: any) => {
        showAlert(errors?.error || 'حدث خطأ أثناء حذف الدور', 'error')
      },
    })
  }
}

function viewRole(role: any) {
  // Close any open dialogs before navigation
  if (isAddRoleDialogVisible.value)
    isAddRoleDialogVisible.value = false

  if (isEditRoleDialogVisible.value)
    isEditRoleDialogVisible.value = false

  // Use nextTick to ensure dialogs are closed before navigation
  nextTick(() => {
    router.visit(`/roles/${role.id}`)
  })
}
</script>

<template>
  <VRow class="roles-cards-container">
    <!-- 👉 Roles -->
    <VCol
      v-for="item in roles"
      :key="item.id"
      cols="12"
      sm="6"
      lg="4"
    >
      <VCard class="role-card glass-card h-100 overflow-hidden">
        <!-- Top Wave/Glow Decor -->
        <div class="card-glow" :class="item.isActive ? 'active' : 'inactive'" />

        <VCardText class="pa-6 position-relative">
          <div class="d-flex align-center justify-space-between mb-4">
            <div class="user-stats d-flex align-center gap-2">
              <VAvatar size="32" color="primary" variant="tonal" class="rounded-lg shadow-sm">
                <VIcon icon="tabler-users" size="18" />
              </VAvatar>
              <span class="text-body-2 font-weight-bold">إجمالي {{ item.usersCount }} مستخدم</span>
            </div>

            <VChip
              :color="item.isActive ? 'success' : 'error'"
              size="small"
              variant="tonal"
              class="font-weight-bold"
            >
              {{ item.isActive ? 'نشط' : 'غير نشط' }}
            </VChip>
          </div>

          <div class="role-identity mb-6">
            <h4 class="text-h4 font-weight-black text-truncate mb-1">
              {{ item.name_ar || item.name }}
            </h4>
            <div class="module-info d-flex align-center gap-2">
              <VIcon icon="tabler-shield-check" size="16" color="primary" />
              <span class="text-caption text-medium-emphasis">{{ item.permissionsCount }} صلاحية معتمدة</span>
              <VChip v-if="item.isSystem" size="x-small" label color="secondary" variant="outlined" class="text-uppercase font-weight-black opacity-75">
                نظام
              </VChip>
            </div>
          </div>

          <div class="role-description mb-6">
            <p v-if="item.description_ar || item.description" class="text-body-2 text-medium-emphasis line-clamp-2 min-h-2-lines mb-0">
              {{ item.description_ar || item.description }}
            </p>
            <p v-else class="text-body-2 text-disabled italic mb-0">
              لا يوجد وصف متاح لهذا الدور.
            </p>
          </div>

          <div class="d-flex justify-space-between align-center mt-auto">
            <div class="d-flex gap-2">
              <VBtn
                variant="tonal"
                color="primary"
                size="small"
                class="rounded-lg px-4"
                @click="viewRole(item)"
              >
                <VIcon icon="tabler-list-details" start size="16" />
                التفاصيل
              </VBtn>

              <VBtn
                v-if="can('update', 'settings.roles')"
                variant="tonal"
                color="info"
                size="small"
                icon="tabler-edit"
                class="rounded-lg"
                @click="openEditRole(item)"
              />
            </div>

            <div class="d-flex gap-1">
              <VBtn
                v-if="!item.isSystem && can('delete', 'settings.roles')"
                icon="tabler-trash"
                size="small"
                color="error"
                variant="text"
                class="hover-danger"
                @click="deleteRole(item.id)"
              />
            </div>
          </div>
        </VCardText>
      </VCard>
    </VCol>

    <!-- 👉 Add New Role Card -->
    <VCol cols="12" sm="6" lg="4">
      <VCard
        class="add-role-card glass-card dashed-border h-100 d-flex flex-column align-center justify-center text-center pa-8 cursor-pointer"
        @click="openAddRole"
      >
        <div class="add-role-content">
          <div class="icon-wrapper mb-6">
            <img :src="girlUsingMobile" alt="Add Role" width="100" class="floating-animation" loading="lazy" decoding="async">
            <div class="plus-overlay">
              <VIcon icon="tabler-plus" color="white" size="24" />
            </div>
          </div>
          <h4 class="text-h4 font-weight-bold mb-2">
            إضافة دور جديد
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-6">
            قم بتعريف صلاحيات جديدة مخصصة لاحتياجات نظامك
          </p>
          <VBtn
            v-if="can('create', 'settings.roles')"
            color="primary"
            variant="elevated"
            class="px-8 shadow-md rounded-lg"
          >
            البدء الآن
          </VBtn>
        </div>
      </VCard>
    </VCol>
  </VRow>

  <!-- Add Role Dialog -->
  <AddEditRoleDialog
    v-if="isAddRoleDialogVisible"
    v-model:is-dialog-visible="isAddRoleDialogVisible"
    :permissions="permissions"
  />

  <!-- Edit Role Dialog -->
  <AddEditRoleDialog
    v-if="isEditRoleDialogVisible"
    v-model:is-dialog-visible="isEditRoleDialogVisible"
    :role="selectedRole"
    :permissions="permissions"
  />
</template>

<style scoped lang="scss">
.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(16px) saturate(180%) !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 4px 30px rgba(0, 0, 0, 0.05) !important;

  &:hover {
    transform: translateY(-8px) scale(1.01);
    background: rgba(var(--v-theme-surface), 0.85) !important;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1) !important;
    border-color: rgba(var(--v-theme-primary), 0.3) !important;
  }
}

.role-card {
  .card-glow {
    position: absolute;
    top: -50px;
    right: -50px;
    width: 120px;
    height: 120px;
    border-radius: 50%;
    filter: blur(40px);
    opacity: 0.15;
    z-index: 0;
    transition: all 0.5s ease;

    &.active { background: rgb(var(--v-theme-success)); }
    &.inactive { background: rgb(var(--v-theme-error)); }
  }

  &:hover .card-glow {
    opacity: 0.3;
    transform: scale(1.5);
  }
}

.add-role-card {
  background: rgba(var(--v-theme-primary), 0.02) !important;
  border: 2px dashed rgba(var(--v-theme-primary), 0.2) !important;

  &:hover {
    background: rgba(var(--v-theme-primary), 0.05) !important;
    border-color: rgb(var(--v-theme-primary)) !important;

    .floating-animation {
      transform: translateY(-15px) rotate(5deg);
    }
  }

  .icon-wrapper {
    position: relative;
    display: inline-block;

    .plus-overlay {
      position: absolute;
      bottom: 0px;
      left: 10px;
      background: rgb(var(--v-theme-primary));
      border: 3px solid rgb(var(--v-theme-surface));
      border-radius: 50%;
      padding: 6px;
      box-shadow: 0 4px 10px rgba(var(--v-theme-primary), 0.4);
    }
  }
}

.floating-animation {
  transition: all 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.shadow-md {
  box-shadow: 0 8px 20px rgba(var(--v-theme-primary), 0.2) !important;
}

.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.min-h-2-lines {
  min-height: 3em;
}

.hover-danger:hover {
  background-color: rgba(var(--v-theme-error), 0.1) !important;
  color: rgb(var(--v-theme-error)) !important;
}
</style>
