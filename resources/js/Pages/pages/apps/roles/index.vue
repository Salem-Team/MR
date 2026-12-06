<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useDisplay } from 'vuetify'
import { safeRouterOn } from '@/utils/inertiaRouterSafe'
import RoleListSidebar from '@/views/apps/roles/RoleListSidebar.vue'
import RoleDetailView from '@/views/apps/roles/RoleDetailView.vue'
import AddEditRoleDialog from '@/components/components/dialogs/AddEditRoleDialog.vue'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  roles?: any[]
  users?: any[]
}>()

const { showConfirmDelete } = useDialog()

const page = usePage()
const { mobile, width } = useDisplay()

// على الموبايل: الشريط الجانبي داخل درج يفتح بزر
const isMobileDrawerOpen = ref(false)
const isMobile = computed(() => mobile.value || width.value < 960)

// State
const selectedRole = ref<any>(null)
const isSidebarCollapsed = ref(false)
const isAddRoleDialogVisible = ref(false)
const isEditRoleDialogVisible = ref(false)
const roleToEdit = ref<any>(null)
const permissions = ref<Record<string, any[]>>({})
const initialPermissionIds = ref<number[]>([])
const cloneFromRole = ref<{ id: number; name: string; slug: string } | null>(null)
const snackbar = ref(false)
const snackbarMessage = ref('')
const snackbarColor = ref<'success' | 'error'>('success')

// Show flash messages after redirects (Inertia يرسل القيم محلّة وليس دوالاً)
function showFlashIfAny() {
  const p = page.props as Record<string, any>
  const flash = p.flash
  const success = flash?.success
  const error = flash?.error
  const flashFormErrors = flash?.errors
  const pageErrors = p.errors as Record<string, string | string[]> | undefined
  const bagError = pageErrors?.error
  const firstFlashError = error || (flashFormErrors && typeof flashFormErrors === 'object' && Object.values(flashFormErrors).flat()[0])
  if (success) {
    snackbarMessage.value = success
    snackbarColor.value = 'success'
    snackbar.value = true
  }
  const errMsg = bagError || firstFlashError
  if (errMsg) {
    snackbarMessage.value = Array.isArray(errMsg) ? errMsg[0] : errMsg
    snackbarColor.value = 'error'
    snackbar.value = true
  }
}

// Formatted Roles (Shared logic)
const formattedRoles = computed(() => {
  if (!props.roles)
    return []
  return props.roles.map(role => ({
    id: role.id,
    name: role.name_ar || role.name || role.slug,
    name_ar: role.name_ar || role.name,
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

// Select first role by default and show flash
onMounted(() => {
  if (formattedRoles.value.length > 0)
    selectedRole.value = formattedRoles.value[0]

  showFlashIfAny()
})

safeRouterOn('finish', () => showFlashIfAny())

// Actions
function handleRoleSelect(role: any) {
  selectedRole.value = role
  if (isMobile.value)
    isMobileDrawerOpen.value = false
}

function toggleSidebar() {
  isSidebarCollapsed.value = !isSidebarCollapsed.value
}

async function openAddRoleDialog(cloneFromRoleId?: number) {
  roleToEdit.value = null
  initialPermissionIds.value = []
  cloneFromRole.value = null
  await fetchPermissions(cloneFromRoleId)
  await nextTick()
  isAddRoleDialogVisible.value = true
}

async function openEditRoleDialog(role: any) {
  roleToEdit.value = role
  await fetchRoleData(role.id)
  await nextTick()
  isEditRoleDialogVisible.value = true
}

async function deleteRole(role: any) {
  if (await showConfirmDelete(`هل أنت متأكد من حذف الدور "${role.name_ar || role.name}"؟`)) {
    router.delete(`/roles/${role.id}`, {
      onSuccess: () => {
        // If deleted role was selected, select the first available one
        if (selectedRole.value?.id === role.id) {
          const remaining = formattedRoles.value.filter(r => r.id !== role.id)
          selectedRole.value = remaining.length > 0 ? remaining[0] : null
        }
      },
    })
  }
}

// Data Fetching Helpers (optional clone_from query for "clone from role")
async function fetchPermissions(cloneFromRoleId?: number) {
  try {
    const url = cloneFromRoleId
      ? `/roles/create?clone_from=${cloneFromRoleId}`
      : '/roles/create'
    const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    if (res.ok) {
      const data = await res.json()
      permissions.value = data.permissions || {}
      initialPermissionIds.value = data.initial_permission_ids || []
      cloneFromRole.value = data.clone_from_role || null
    }
  }
  catch (e) {
    console.error(e)
  }
}

async function fetchRoleData(id: number) {
  try {
    const res = await fetch(`/roles/${id}/edit`, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    if (res.ok) {
      const data = await res.json()
      permissions.value = data.permissions || {}
      if (data.role)
        roleToEdit.value = data.role
    }
  }
  catch (e) {
    console.error(e)
  }
}
</script>

<template>
  <div class="roles-page-root">
    <Head title="إدارة الأدوار" />

    <div class="roles-page-wrapper" dir="rtl">
      <AppPageHeader
        title="إدارة الأدوار"
        subtitle="إدارة الأدوار والصلاحيات والمستخدمين."
        icon="tabler-shield"
        class="roles-page-header mb-4"
      >
        <template #actions>
          <div class="d-flex align-center gap-2 flex-shrink-0">
            <VBtn
              class="d-md-none"
              icon
              variant="tonal"
              color="primary"
              @click="isMobileDrawerOpen = true"
            >
              <VIcon icon="tabler-menu-2" />
            </VBtn>
            <VBtn
              color="primary"
              prepend-icon="tabler-plus"
              size="large"
              class="roles-add-btn"
              @click="openAddRoleDialog()"
            >
              <span class="d-none d-sm-inline">إضافة دور</span>
              <VIcon v-if="$vuetify.display.smAndDown" icon="tabler-plus" class="d-sm-none" />
            </VBtn>
          </div>
        </template>
      </AppPageHeader>

      <div class="roles-master-detail-layout d-flex">
        <VCard class="roles-card h-100 overflow-hidden border-0 shadow-lg d-flex flex-grow-1 glass-container">
          <!-- Desktop sidebar -->
          <div
            class="roles-sidebar-wrapper transition-width d-none d-md-flex"
            :class="{
              'roles-sidebar--collapsed': isSidebarCollapsed,
              'roles-sidebar--expanded': !isSidebarCollapsed,
            }"
          >
            <RoleListSidebar
              :roles="formattedRoles"
              :selected-role-id="selectedRole?.id"
              :is-collapsed="isSidebarCollapsed"
              @select="handleRoleSelect"
              @create="openAddRoleDialog"
              @toggle-collapse="toggleSidebar"
            />
          </div>

          <!-- Mobile drawer for role list -->
          <VNavigationDrawer
            v-model="isMobileDrawerOpen"
            location="end"
            temporary
            class="roles-mobile-drawer d-md-none"
            width="280"
          >
            <div class="pa-4 pb-2 d-flex flex-column h-100">
              <div class="d-flex align-center justify-space-between mb-3 flex-shrink-0">
                <h6 class="text-h6 font-weight-bold mb-0">
                  اختر الدور
                </h6>
                <VBtn icon variant="text" size="small" @click="isMobileDrawerOpen = false">
                  <VIcon icon="tabler-x" />
                </VBtn>
              </div>
              <div class="flex-grow-1 overflow-hidden">
                <RoleListSidebar
                  :roles="formattedRoles"
                  :selected-role-id="selectedRole?.id"
                  :is-collapsed="false"
                  @select="(r) => { handleRoleSelect(r); isMobileDrawerOpen = false }"
                  @create="() => { openAddRoleDialog(); isMobileDrawerOpen = false }"
                  @toggle-collapse="() => {}"
                />
              </div>
            </div>
          </VNavigationDrawer>

          <!-- Mobile: horizontal quick-switch chips (أسرع من فتح الدرج لكل تبديل) -->
          <div v-if="formattedRoles.length > 0" class="roles-mobile-selector d-md-none pa-3 flex-shrink-0">
            <div class="roles-chip-strip slim-scrollbar-x" role="tablist" aria-label="تبديل الدور">
              <VChip
                v-for="r in formattedRoles"
                :key="r.id"
                :color="selectedRole?.id === r.id ? 'primary' : 'default'"
                :variant="selectedRole?.id === r.id ? 'flat' : 'tonal'"
                size="default"
                class="roles-switch-chip flex-shrink-0"
                role="tab"
                :aria-selected="selectedRole?.id === r.id"
                @click="handleRoleSelect(r)"
              >
                <VIcon :icon="r.isSystem ? 'tabler-lock' : 'tabler-user-shield'" size="15" start />
                {{ r.name_ar || r.name }}
                <span class="roles-switch-chip__count">{{ r.usersCount }}</span>
              </VChip>
            </div>
          </div>

          <div class="roles-content-wrapper flex-grow-1 bg-surface-subtle position-relative overflow-hidden min-w-0">
            <Transition name="fade" mode="out-in">
              <div v-if="selectedRole" :key="selectedRole.id" class="h-100">
                <RoleDetailView
                  :role="selectedRole"
                  :all-users="props.users || []"
                  @edit="openEditRoleDialog"
                  @delete="deleteRole"
                  @create-from-role="(r) => openAddRoleDialog(r.id)"
                />
              </div>
              <div
                v-else
                class="d-flex flex-column align-center justify-center h-100 text-medium-emphasis pa-8"
              >
                <div class="empty-state-icon mb-4">
                  <VIcon icon="tabler-shield" size="80" class="opacity-25" />
                </div>
                <h3 class="text-h5 font-weight-bold mb-2">
                  {{ formattedRoles.length === 0 ? 'لا توجد أدوار' : 'اختر دوراً لعرض التفاصيل' }}
                </h3>
                <p class="text-body-2 text-center max-w-md mb-0">
                  {{ formattedRoles.length === 0 ? 'أضف دوراً جديداً من الزر أعلاه أو من الشريط الجانبي.' : 'اختر دوراً من القائمة أو أضف دوراً جديداً.' }}
                </p>
              </div>
            </Transition>
          </div>
        </VCard>
      </div>
    </div>

    <VSnackbar
      v-model="snackbar"
      :color="snackbarColor"
      location="top"
      variant="tonal"
      :timeout="4000"
    >
      {{ snackbarMessage }}
    </VSnackbar>

    <AddEditRoleDialog
      v-if="isAddRoleDialogVisible"
      v-model:is-dialog-visible="isAddRoleDialogVisible"
      :permissions="permissions"
      :initial-permission-ids="initialPermissionIds"
      :clone-from-role="cloneFromRole"
    />

    <AddEditRoleDialog
      v-if="isEditRoleDialogVisible"
      v-model:is-dialog-visible="isEditRoleDialogVisible"
      :role="roleToEdit"
      :permissions="permissions"
    />
  </div>
</template>

<style scoped lang="scss">
.roles-page-root {
  min-height: 0;
  width: 100%;
}

.roles-page-wrapper {
  padding: 0;
  min-height: 0;
}

.roles-page-header {
  flex-shrink: 0;
}

.roles-master-detail-layout {
  height: calc(100vh - 240px) !important;
  min-height: 480px;
}

@media (max-width: 1199.98px) {
  .roles-master-detail-layout {
    height: calc(100vh - 180px) !important;
    min-height: 400px;
  }
}

.glass-container {
  background: rgba(var(--v-theme-surface), 0.5) !important;
  backdrop-filter: blur(10px);
}

.roles-sidebar-wrapper {
  flex-shrink: 0;
  border-left: 1px solid rgba(var(--v-border-color), 0.12);
  z-index: 2;
  will-change: width;

  &.roles-sidebar--collapsed {
    width: 80px;
    max-width: 80px;
  }

  &.roles-sidebar--expanded {
    width: min(280px, 100%);
    max-width: 280px;
  }
}

.transition-width {
  transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.roles-content-wrapper {
  z-index: 1;
}

.roles-card {
  flex-direction: row;
  min-height: 0;
}

.roles-mobile-selector {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.12);
  background: rgba(var(--v-theme-surface), 0.9);
}

.roles-chip-strip {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  padding-bottom: 2px;
  scrollbar-width: thin;
}

.roles-switch-chip {
  min-height: 38px; /* هدف لمس مريح */
  font-weight: 700;
}

.roles-switch-chip__count {
  margin-inline-start: 6px;
  font-size: 0.7rem;
  font-weight: 800;
  opacity: 0.75;
  background: rgba(var(--v-theme-on-surface), 0.1);
  border-radius: 10px;
  padding-inline: 6px;
  line-height: 1.5;
}

.slim-scrollbar-x {
  &::-webkit-scrollbar { height: 3px; }
  &::-webkit-scrollbar-thumb { background: rgba(var(--v-theme-on-surface), 0.15); border-radius: 4px; }
}

// Mobile: single column, full height for content
@media (max-width: 959px) {
  .roles-master-detail-layout {
    height: auto !important;
    min-height: 60vh;
  }

  .roles-card {
    flex-direction: column;
  }

  .roles-content-wrapper {
    min-height: 400px;
  }
}

.shadow-lg {
  box-shadow: 0 10px 30px rgba(0,0,0,0.08) !important;
}

.bg-surface-subtle {
  background-color: rgba(var(--v-theme-on-surface), 0.02);
}

.jump-animation {
  animation: jump 2s infinite ease-in-out;
}

@keyframes jump {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
