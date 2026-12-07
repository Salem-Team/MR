<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { useReloadSharedData } from '@/composables/useReloadSharedData'
import { jsonInertiaFetchHeaders, readCsrfMetaContent } from '@/utils/xsrfHeaders'

const props = withDefaults(defineProps<{
  isDialogVisible: boolean
  user: any
  canEdit?: boolean
}>(), { canEdit: true })
const emit = defineEmits<{
  (e: 'update:isDialogVisible', val: boolean): void
  (e: 'saved'): void
}>()
const { showConfirm } = useDialog()
const page = usePage()
const { reloadAuth } = useReloadSharedData()

// State
const isLoading = ref(false)
const isSaving = ref(false)
const selectedRoles = ref<number[]>([])
const directPermissions = ref<string[]>([])
const permissionOverrides = ref<Array<{ permission_id: number; granted: boolean }>>([])
const effectivePermissions = ref<string[]>([])
const availableRoles = ref<any[]>([])
const allPermissions = ref<Record<string, any[]>>({})
const activeTab = ref('roles')
const searchQuery = ref('')
const filterStatus = ref('all')
const userStatus = ref<'active' | 'inactive'>('active')
const resetPermissionsRequested = ref(false)
const saveError = ref('')

// Flatten all permissions for 'all' tab view
const allPermissionsFlat = computed(() => {
  const flat: any[] = []
  Object.entries(allPermissions.value).forEach(([module, perms]) => {
    perms.forEach((perm: any) => {
      flat.push({ ...perm, module })
    })
  })
  return flat.sort((a, b) => a.module.localeCompare(b.module) || a.name.localeCompare(b.name))
})

// Module labels in Arabic
const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'إدارة المشاريع',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
  tasks: 'المهام',
  users: 'المستخدمين',
  roles: 'الأدوار',
  permissions: 'الصلاحيات',
  projects: 'المشاريع',
  contracts: 'العقود',
  calendar: 'التقويم',
  tickets: 'التذاكر',
  qr: 'QR',
  kpis: 'مؤشرات الأداء',
  custodies: 'العهد',
  branches: 'الفروع',
}

// Computed
const dialogVisible = computed({
  get: () => props.isDialogVisible,
  set: val => emit('update:isDialogVisible', val),
})

const inheritedPermissions = computed(() => {
  const permissions = new Set<string>()
  selectedRoles.value.forEach((roleId) => {
    const role = availableRoles.value.find(r => r.id === roleId)
    if (role && role.permissions)
      role.permissions.forEach((p: string) => permissions.add(p))
  })
  return Array.from(permissions)
})

const effectiveCount = computed(() => effectivePermissions.value.length)

const filteredPermissions = computed(() => {
  // If 'all' tab is selected, show all permissions
  const currentModulePerms = activeTab.value === 'all'
    ? allPermissionsFlat.value
    : (allPermissions.value[activeTab.value] || [])

  return currentModulePerms.filter((perm) => {
    // Search Filter
    const matchesSearch
        = perm.name.toLowerCase().includes(searchQuery.value.toLowerCase())
        || (perm.name_ar && perm.name_ar.includes(searchQuery.value))
        || perm.slug.toLowerCase().includes(searchQuery.value.toLowerCase())

    if (!matchesSearch)
      return false

    // Status Filter
    const status = getPermissionStatus(perm)
    if (filterStatus.value === 'all')
      return true
    if (filterStatus.value === 'granted')
      return status === 'granted' || status === 'inherited'
    if (filterStatus.value === 'denied')
      return status === 'denied'
    if (filterStatus.value === 'modified')
      return permissionOverrides.value.some(o => o.permission_id === perm.id)

    return true
  })
})

const modifiedCount = computed(() => permissionOverrides.value.length)

// Fetch Data
async function fetchData() {
  if (!props.user?.id)
    return
  isLoading.value = true
  try {
    const res = await fetch(`/user-access/${props.user.id}/edit`, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
    if (res.ok) {
      const data = await res.json()
      selectedRoles.value = (data.user?.roles || []).map((id: any) => Number(id))
      directPermissions.value = data.user?.direct_permissions || []
      permissionOverrides.value = (data.permission_overrides || data.user?.permission_overrides || []).map((o: any) => ({
        permission_id: Number(o.permission_id),
        granted: Boolean(o.granted),
      }))
      effectivePermissions.value = data.effective_permissions || []
      userStatus.value = (data.user?.status === 'inactive' ? 'inactive' : 'active') as 'active' | 'inactive'
      resetPermissionsRequested.value = false
      availableRoles.value = (data.available_roles || []).map((r: any) => ({ ...r, id: Number(r.id) }))
      allPermissions.value = { ...(data.all_permissions || {}) }
    }
  }
  catch {
    //
  }
  finally {
    isLoading.value = false
  }
}

watch(() => props.isDialogVisible, (val) => {
  if (val) {
    saveError.value = ''
    fetchData()
    activeTab.value = 'roles'
    searchQuery.value = ''
    filterStatus.value = 'all'
  }
})

async function requestResetPermissions() {
  if (!(await showConfirm('إعادة تعيين التجاوزات؟ سيتم إزالة كل التعديلات المباشرة على الصلاحيات ويبقى المستخدم على صلاحيات الأدوار فقط.')))
    return
  permissionOverrides.value = []
  resetPermissionsRequested.value = true
}

function togglePermission(perm: { id: number; slug: string }) {
  const status = getPermissionStatus(perm)
  const idx = permissionOverrides.value.findIndex(o => o.permission_id === perm.id)
  if (idx >= 0)
    permissionOverrides.value.splice(idx, 1)
  if (status === 'denied')
    return
  if (status === 'granted' || status === 'inherited')
    permissionOverrides.value.push({ permission_id: perm.id, granted: false })
  else
    permissionOverrides.value.push({ permission_id: perm.id, granted: true })
}

function resetPermission(perm: { id: number }) {
  permissionOverrides.value = permissionOverrides.value.filter(o => o.permission_id !== perm.id)
}

function getPermissionStatus(perm: { id: number; slug: string }) {
  const override = permissionOverrides.value.find(o => o.permission_id === perm.id)
  if (override)
    return override.granted ? 'granted' : 'denied'
  if (inheritedPermissions.value.includes(perm.slug))
    return 'inherited'
  return 'none'
}

async function save() {
  if (!props.canEdit)
    return
  saveError.value = ''
  isSaving.value = true
  try {
    const xsrfFallback
          = String((page.props as Record<string, unknown>).csrf_token ?? '') || readCsrfMetaContent()
    const res = await fetch(`/user-access/${props.user.id}`, {
      method: 'PUT',
      headers: jsonInertiaFetchHeaders(xsrfFallback),
      credentials: 'same-origin',
      body: JSON.stringify({
        roles: selectedRoles.value,
        permission_overrides: resetPermissionsRequested.value ? [] : permissionOverrides.value,
        reset_permissions: resetPermissionsRequested.value,
        status: userStatus.value,
      }),
    })

    if (res.ok) {
      emit('saved')
      dialogVisible.value = false
      const currentUserId = (page.props.auth as { user?: { id?: number } })?.user?.id
      if (currentUserId != null && props.user?.id === currentUserId)
        reloadAuth()
    }
    else {
      const err = await res.json().catch(() => ({}))
      const msg = err?.message || (res.status === 403 ? 'ليس لديك صلاحية تعديل الصلاحيات' : 'فشل حفظ الصلاحيات')
      saveError.value = msg
    }
  }
  catch {
    saveError.value = 'حدث خطأ في الاتصال. حاول مرة أخرى.'
  }
  finally {
    isSaving.value = false
  }
}
</script>

<template>
  <VDialog
    v-model="dialogVisible"
    max-width="1000"
    persistent
    class="user-access-dialog"
    transition="dialog-bottom-transition"
  >
    <VCard class="glass-dialog-card overflow-hidden">
      <!-- Header -->
      <VCardTitle class="d-flex justify-space-between align-center pa-6 pb-4 bg-surface-subtle border-b">
        <div class="d-flex align-center gap-4">
          <div class="avatar-glow">
            <VAvatar color="primary" variant="elevated" size="48">
              <VIcon icon="tabler-shield-lock" size="28" color="white" />
            </VAvatar>
          </div>
          <div>
            <h3 class="text-h5 font-weight-black mb-1">
              إدارة الصلاحيات المتقدمة
            </h3>
            <div v-if="user" class="d-flex align-center gap-2">
              <VAvatar size="20" :image="user.profile_picture" color="primary" variant="tonal">
                <span v-if="!user.profile_picture" class="text-xs">{{ user.name.charAt(0) }}</span>
              </VAvatar>
              <span class="text-body-2 text-medium-emphasis">{{ user.name }}</span>
              <span class="text-caption text-disabled px-2">•</span>
              <span class="text-caption text-disabled">{{ user.email }}</span>
            </div>
          </div>
        </div>

        <div class="d-flex gap-2">
          <VBtn icon variant="text" color="default" @click="dialogVisible = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </div>
      </VCardTitle>

      <VCardText class="pa-0 d-flex user-access-dialog-body">
        <!-- Loading State -->
        <div v-if="isLoading" class="d-flex justify-center align-center w-100 h-100">
          <div class="text-center">
            <VProgressCircular indeterminate color="primary" size="64" class="mb-4" />
            <p class="text-body-1 font-weight-medium">
              جاري تحميل بيانات الصلاحيات...
            </p>
            <p class="text-caption text-disabled mt-2">
              يرجى الانتظار...
            </p>
          </div>
        </div>

        <!-- Loaded State -->
        <div v-else class="d-flex w-100 h-100">
          <!-- Sidebar: Modules & Roles Navigation -->
          <div class="sidebar-tabs border-e d-flex flex-column bg-surface-subtle user-access-sidebar">
            <!-- Roles Section -->
            <div class="pa-4 pb-2">
              <p class="text-xs font-weight-bold text-uppercase text-disabled mb-3 px-2">
                التكوين الأساسي
              </p>
              <div
                class="nav-item d-flex align-center px-4 py-3 rounded-lg mb-2 cursor-pointer transition-all"
                :class="{ 'active elevation-2': activeTab === 'roles', 'bg-surface': activeTab !== 'roles' }"
                @click="activeTab = 'roles'"
              >
                <VIcon icon="tabler-users-group" size="20" class="me-3" :color="activeTab === 'roles' ? 'primary' : 'disabled'" />
                <div class="d-flex flex-column">
                  <span class="font-weight-bold text-sm">الأدوار والوظائف</span>
                  <span class="text-caption text-disabled">{{ selectedRoles.length }} أدوار محددة</span>
                </div>
              </div>
            </div>

            <VDivider class="mx-4 my-2" />

            <!-- Modules List -->
            <div class="flex-grow-1 overflow-y-auto px-4 py-2 custom-scrollbar">
              <p class="text-xs font-weight-bold text-uppercase text-disabled mb-3 px-2">
                وحدات النظام
              </p>

              <!-- All Permissions Option -->
              <div
                class="nav-item d-flex align-center px-4 py-3 rounded-lg mb-2 cursor-pointer transition-all"
                :class="{ 'active-module': activeTab === 'all' }"
                @click="activeTab = 'all'"
              >
                <VIcon :icon="activeTab === 'all' ? 'tabler-stack-2' : 'tabler-stack'" size="20" class="me-3 opacity-70" />
                <div class="d-flex flex-column flex-grow-1">
                  <span class="text-body-2 font-weight-medium">جميع الصلاحيات</span>
                  <span class="text-caption text-disabled">عرض كل الصلاحيات مرة واحدة</span>
                </div>
                <VBadge :content="allPermissionsFlat.length" color="primary" text-color="white" inline />
              </div>

              <VDivider class="my-3 mx-2" />

              <div
                v-for="(perms, module) in allPermissions"
                :key="module"
                class="nav-item d-flex align-center px-4 py-2 rounded-lg mb-1 cursor-pointer transition-all"
                :class="{ 'active-module': activeTab === module }"
                @click="activeTab = module"
              >
                <VIcon :icon="activeTab === module ? 'tabler-folder-open' : 'tabler-folder'" size="18" class="me-3 opacity-70" />
                <span class="text-body-2 text-capitalize flex-grow-1">{{ moduleLabels[module] || module }}</span>
                <VBadge v-if="perms.length" :content="perms.length" color="surface-variant" text-color="on-surface" inline />
              </div>
            </div>
          </div>

          <!-- Main Content Area -->
          <div class="flex-grow-1 d-flex flex-column bg-surface h-100">
            <!-- Search & Filter Bar (Only for Permissions) -->
            <div v-if="activeTab !== 'roles'" class="filters-bar px-6 py-4 border-b d-flex align-center gap-4 bg-surface">
              <VTextField
                v-model="searchQuery"
                placeholder="بحث عن صلاحية محددة..."
                prepend-inner-icon="tabler-search"
                variant="outlined"
                density="compact"
                hide-details
                class="flex-grow-1"
                bg-color="surface"
              />

              <VBtnToggle
                v-model="filterStatus"
                mandatory
                density="compact"
                variant="outlined"
                class="filter-toggle"
                color="primary"
              >
                <VBtn value="all" size="small">
                  الكل
                </VBtn>
                <VBtn value="granted" size="small" prepend-icon="tabler-check" color="success">
                  الممنوحة
                </VBtn>
                <VBtn value="denied" size="small" prepend-icon="tabler-ban" color="error">
                  المحظورة
                </VBtn>
                <VBtn value="modified" size="small" prepend-icon="tabler-edit">
                  المعدلة
                </VBtn>
              </VBtnToggle>
            </div>

            <!-- Scrollable Content -->
            <div class="content-scroll overflow-y-auto pa-6 flex-grow-1 custom-scrollbar">
              <!-- Permissions Summary Banner (shown when not in roles tab) -->
              <div v-if="activeTab !== 'roles'" class="permissions-summary mb-6">
                <VCard variant="outlined" color="primary" class="bg-primary-lighten-5">
                  <VCardText class="pa-4">
                    <div class="d-flex flex-wrap align-center justify-space-between gap-4">
                      <div class="d-flex align-center gap-6">
                        <div class="text-center">
                          <div class="text-h6 font-weight-bold text-primary">
                            {{ inheritedPermissions.length }}
                          </div>
                          <div class="text-caption">
                            موروثة
                          </div>
                        </div>
                        <VDivider vertical class="user-access-stat-divider" />
                        <div class="text-center">
                          <div class="text-h6 font-weight-bold text-success">
                            {{ effectiveCount }}
                          </div>
                          <div class="text-caption">
                            فعّالة
                          </div>
                        </div>
                        <VDivider vertical class="user-access-stat-divider" />
                        <div class="text-center">
                          <div class="text-h6 font-weight-bold text-warning">
                            {{ modifiedCount }}
                          </div>
                          <div class="text-caption">
                            تجاوزات
                          </div>
                        </div>
                      </div>
                      <div class="text-body-2 text-medium-emphasis">
                        <VIcon icon="tabler-info-circle" size="16" class="me-1" />
                        اضغط على أي صلاحية لتغيير حالتها
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </div>

              <!-- Roles View -->
              <div v-if="activeTab === 'roles'">
                <div class="text-center mb-6">
                  <h2 class="text-h4 font-weight-bold mb-2">
                    تعيين الأدوار
                  </h2>
                  <p class="text-body-1 text-medium-emphasis max-w-md mx-auto">
                    حدد الأدوار التي ينتمي إليها هذا المستخدم. سيرث المستخدم جميع الصلاحيات المرتبطة بهذه الأدوار تلقائياً.
                  </p>
                </div>

                <!-- Account status & reset -->
                <VCard variant="outlined" class="mb-6">
                  <VCardText class="d-flex flex-wrap align-center justify-space-between gap-4">
                    <div class="d-flex align-center gap-4">
                      <div class="d-flex align-center gap-2">
                        <span class="text-body-1 font-weight-medium">تفعيل الحساب</span>
                        <VSwitch
                          v-model="userStatus"
                          true-value="active"
                          false-value="inactive"
                          color="primary"
                          hide-details
                        />
                        <span class="text-caption text-medium-emphasis">{{ userStatus === 'active' ? 'نشط' : 'معطل' }}</span>
                      </div>
                      <VBtn
                        variant="tonal"
                        color="warning"
                        size="small"
                        prepend-icon="tabler-refresh"
                        @click="requestResetPermissions"
                      >
                        إعادة تعيين التجاوزات
                      </VBtn>
                      <VChip v-if="resetPermissionsRequested" color="warning" size="small">
                        سيتم إزالة كل التجاوزات عند الحفظ
                      </VChip>
                    </div>
                  </VCardText>
                </VCard>

                <div class="roles-grid">
                  <div
                    v-for="role in availableRoles"
                    :key="role.id"
                    class="role-checkbox-card"
                    :class="{ selected: selectedRoles.includes(role.id) }"
                    @click="selectedRoles.includes(role.id) ? selectedRoles = selectedRoles.filter(id => id !== role.id) : selectedRoles.push(role.id)"
                  >
                    <div class="d-flex justify-space-between align-start w-100">
                      <div class="d-flex align-center gap-3">
                        <VCheckboxBtn :model-value="selectedRoles.includes(role.id)" readonly />
                        <div>
                          <h4 class="font-weight-bold">
                            {{ role.name_ar || role.name }}
                          </h4>
                          <div class="text-caption text-disabled">
                            @{{ role.slug }}
                          </div>
                        </div>
                      </div>
                      <VChip v-if="selectedRoles.includes(role.id)" size="x-small" color="primary" variant="flat">
                        نشط
                      </VChip>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Permissions Matrix View -->
              <div v-else>
                <div v-if="filteredPermissions.length === 0" class="empty-state text-center py-12">
                  <VIcon icon="tabler-search-off" size="48" class="text-disabled mb-3 opacity-50" />
                  <p class="text-body-1 text-medium-emphasis">
                    لا توجد صلاحيات تطابق بحثك في هذا القسم.
                  </p>
                  <VBtn variant="text" color="primary" @click="searchQuery = ''; filterStatus = 'all'">
                    إعادة تعيين الفلاتر
                  </VBtn>
                </div>

                <div v-else class="permissions-grid">
                  <div
                    v-for="perm in filteredPermissions"
                    :key="perm.id"
                    class="permission-item-card"
                    :class="getPermissionStatus(perm)"
                    @click="togglePermission(perm)"
                  >
                    <div class="d-flex justify-space-between align-center mb-2">
                      <div class="flex-grow-1">
                        <h5 class="font-weight-bold text-body-1">
                          {{ perm.name_ar || perm.name }}
                        </h5>
                        <!-- Show module badge when viewing all permissions -->
                        <VChip
                          v-if="activeTab === 'all'"
                          size="x-small"
                          color="secondary"
                          variant="tonal"
                          class="mt-1"
                        >
                          {{ moduleLabels[perm.module] || perm.module }}
                        </VChip>
                      </div>

                      <!-- Status Badge -->
                      <VChip
                        v-if="getPermissionStatus(perm) === 'granted'"
                        color="success"
                        size="x-small"
                        variant="elevated"
                        prepend-icon="tabler-check"
                      >
                        ممنوح
                      </VChip>

                      <VChip
                        v-else-if="getPermissionStatus(perm) === 'denied'"
                        color="error"
                        size="x-small"
                        variant="elevated"
                        prepend-icon="tabler-ban"
                      >
                        محظور
                      </VChip>

                      <VChip
                        v-else-if="getPermissionStatus(perm) === 'inherited'"
                        color="primary"
                        size="x-small"
                        variant="tonal"
                        prepend-icon="tabler-users"
                      >
                        موروث
                      </VChip>

                      <VChip
                        v-else
                        color="default"
                        size="x-small"
                        variant="text"
                        class="opacity-50"
                      >
                        غير مفعّل
                      </VChip>
                    </div>

                    <div class="text-caption text-disabled mb-3 font-mono">
                      {{ perm.slug }}
                    </div>

                    <div class="action-footer d-flex align-center justify-space-between mt-auto pt-2 border-t border-opacity-10">
                      <span class="text-xs text-medium-emphasis action-hint">
                        {{ getPermissionStatus(perm) === 'none' ? 'اضغط للمنح' : 'اضغط للتغيير' }}
                      </span>

                      <VBtn
                        v-if="permissionOverrides.some(o => o.permission_id === perm.id)"
                        size="x-small"
                        color="secondary"
                        variant="text"
                        prepend-icon="tabler-rotate"
                        @click.stop="resetPermission(perm)"
                      >
                        استعادة الافتراضي
                      </VBtn>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </VCardText>

      <VDivider />

      <!-- Footer -->
      <VCardActions class="pa-4 bg-surface-subtle flex-wrap align-center">
        <div class="d-flex flex-column gap-1 flex-grow-1 px-4 order-first order-md-0 w-100">
          <VAlert v-if="saveError" type="error" density="compact" closable class="mb-0" @click:close="saveError = ''">
            {{ saveError }}
          </VAlert>
          <div class="text-caption text-medium-emphasis">
            <span v-if="modifiedCount > 0" class="text-warning font-weight-bold">
              <VIcon icon="tabler-alert-circle" size="14" class="me-1" />
              يوجد {{ modifiedCount }} تعديلات خاصة على الصلاحيات
            </span>
            <span v-else>لا توجد تعديلات خاصة (يتم استخدام صلحيات الدور)</span>
          </div>
        </div>

        <div class="d-flex gap-3">
          <VBtn variant="tonal" color="secondary" :disabled="isSaving" height="40" class="px-6" @click="dialogVisible = false">
            إلغاء
          </VBtn>
          <VBtn v-if="canEdit" variant="elevated" color="primary" :loading="isSaving" height="40" class="px-8 shadow-md" @click="save">
            <VIcon icon="tabler-device-floppy" class="me-2" />
            حفظ وتطبيق
          </VBtn>
          <VChip v-else color="warning" variant="tonal" size="small">
            عرض فقط — لا صلاحية تعديل
          </VChip>
        </div>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped lang="scss">
.glass-dialog-card {
  background: rgb(var(--v-theme-surface)) !important;
  border-radius: 16px !important;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25) !important;
}

.user-access-dialog-body {
  height: min(65vh, 75dvh);
  min-height: 240px;
  max-height: min(85dvh, 900px);
}

.user-access-stat-divider.v-divider--vertical {
  height: 40px;
  min-height: 40px;
  align-self: center;
}

.avatar-glow {
    position: relative;
    &::after {
        content: '';
        position: absolute;
        top: -4px;
        left: -4px;
        right: -4px;
        bottom: -4px;
        border-radius: 50%;
        background: rgba(var(--v-theme-primary), 0.2);
        z-index: 0;
        filter: blur(8px);
    }
}

// Sidebar Styles — responsive: لا يتجاوز عرض الشاشة
.user-access-sidebar.sidebar-tabs,
.sidebar-tabs.user-access-sidebar {
  width: 100%;
  max-width: 260px;
  min-width: 0;
  flex-shrink: 0;
  @media (max-width: 600px) {
    max-width: 100%;
    min-width: 0;
  }
}
.sidebar-tabs {
  background-color: rgb(var(--v-theme-surface), 0.97);
}

.nav-item {
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    &:hover {
        background-color: rgba(var(--v-theme-on-surface), 0.04);
        transform: translateX(4px);
    }

    &.active {
        background-color: rgb(var(--v-theme-surface));
        border: 1px solid rgba(var(--v-border-color), 0.5);
    }

    &.active-module {
        background-color: rgba(var(--v-theme-primary), 0.1);
        color: rgb(var(--v-theme-primary));
        font-weight: 600;

        .v-icon {
            color: rgb(var(--v-theme-primary));
            opacity: 1 !important;
        }
    }
}

// Role Cards
.roles-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
}

.role-checkbox-card {
    border: 2px solid rgba(var(--v-border-color), 0.15);
    border-radius: 12px;
    padding: 16px;
    cursor: pointer;
    transition: all 0.2s ease;
    background: rgb(var(--v-theme-surface));

    &:hover {
        border-color: rgba(var(--v-theme-primary), 0.4);
        transform: translateY(-2px);
    }

    &.selected {
        border-color: rgb(var(--v-theme-primary));
        background: rgba(var(--v-theme-primary), 0.03);
        box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.15);
    }
}

// Permission Cards
.permissions-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 16px;
}

.permission-item-card {
    border: 1px solid rgba(var(--v-border-color), 0.15);
    border-radius: 12px;
    padding: 16px;
    cursor: pointer;
    background: rgb(var(--v-theme-surface));
    transition: all 0.2s ease;
    display: flex;
    flex-direction: column;
    min-height: 120px;

    &:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(0,0,0,0.05);
    }

    &.granted {
        border-color: rgb(var(--v-theme-success));
        background: linear-gradient(to bottom right, rgba(var(--v-theme-success), 0.05), transparent);
    }

    &.denied {
        border-color: rgb(var(--v-theme-error));
        background: linear-gradient(to bottom right, rgba(var(--v-theme-error), 0.05), transparent);
        opacity: 0.9;
    }

    &.inherited {
        border-color: rgb(var(--v-theme-primary));
        border-style: dashed;
        background: rgba(var(--v-theme-primary), 0.02);
    }

    .action-footer {
        opacity: 0.6;
        transition: opacity 0.2s;
    }

    &:hover .action-footer {
        opacity: 1;
    }
}

// Scrollbars
.custom-scrollbar {
  &::-webkit-scrollbar {
    width: 6px;
  }
  &::-webkit-scrollbar-track {
    background: transparent;
  }
  &::-webkit-scrollbar-thumb {
    background: rgba(var(--v-border-color), 0.2);
    border-radius: 10px;
    &:hover {
        background: rgba(var(--v-border-color), 0.4);
    }
  }
}
</style>
