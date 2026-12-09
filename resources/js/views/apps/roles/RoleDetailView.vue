<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import { router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import UserList from '@/views/apps/roles/UserList.vue'
import UserAccessDialog from '@/components/components/dialogs/UserAccessDialog.vue'

const props = defineProps<{
  role: any
  allUsers: any[]
}>()

const emit = defineEmits<{
  (e: 'edit', role: any): void
  (e: 'delete', role: any): void
  (e: 'create-from-role', role: any): void
}>()

const { showConfirm } = useDialog()
const activeTab = ref('overview')

// State for User Access Dialog
const isUserAccessDialogVisible = ref(false)
const selectedUserForAccess = ref<any>(null)

// State for "Add Exception" selection (users in this role - customize permissions)
const isAddExceptionDialogVisible = ref(false)
// State for "Add user to this role" (users not in role)
const isAssignUserDialogVisible = ref(false)
// State for "Manage any user permissions" (all users)
const isAnyUserAccessDialogVisible = ref(false)
/** عرض من لديهم صلاحيات مباشرة فقط (بديل تبديل «الكل» الذي أزيل من الواجهة) */
const showSpecialUsersOnly = ref(false)
const isAssigningUser = ref(false)
const assigningUserId = ref<number | null>(null)
const assignUserSearch = ref('')
const assignSubmitError = ref<string | null>(null)
const exceptionUserSearch = ref('')
const anyUserSearch = ref('')

function pickFirstFormError(errors: Record<string, unknown>): string {
  for (const v of Object.values(errors)) {
    if (typeof v === 'string' && v.trim())
      return v
    if (Array.isArray(v) && typeof v[0] === 'string' && v[0].trim())
      return v[0]
  }
  return ''
}

const filteredUsersNotInRole = computed(() => {
  const q = assignUserSearch.value.trim().toLowerCase()
  const list = usersNotInRole.value
  if (!q)
    return list
  return list.filter((u: any) =>
    String(u.name || '').toLowerCase().includes(q)
    || String(u.email || '').toLowerCase().includes(q),
  )
})

const filteredRoleUsersForException = computed(() => {
  const q = exceptionUserSearch.value.trim().toLowerCase()
  const list = roleUsers.value
  if (!q)
    return list
  return list.filter((u: any) =>
    String(u.name || '').toLowerCase().includes(q)
    || String(u.email || '').toLowerCase().includes(q),
  )
})

const filteredAllUsersForPicker = computed(() => {
  const q = anyUserSearch.value.trim().toLowerCase()
  const list = props.allUsers || []
  if (!q)
    return list
  return list.filter((u: any) =>
    String(u.name || '').toLowerCase().includes(q)
    || String(u.email || '').toLowerCase().includes(q),
  )
})

watch(isAssignUserDialogVisible, (open) => {
  if (open) {
    assignSubmitError.value = null
    assignUserSearch.value = ''
    assigningUserId.value = null
  }
})

watch(isAddExceptionDialogVisible, (open) => {
  if (open)
    exceptionUserSearch.value = ''
})

watch(isAnyUserAccessDialogVisible, (open) => {
  if (open)
    anyUserSearch.value = ''
})

watch(() => props.role?.id, () => {
  showSpecialUsersOnly.value = false
})

// Filter users for this specific role (مطابقة بالـ slug أو id لأن بعض السجلات قد لا تُرجع slug متطابقاً)
const roleUsers = computed(() => {
  const list = props.allUsers || []
  const slug = props.role?.slug
  const id = props.role?.id
  return list.filter((user: any) =>
    user.roles?.some((r: any) =>
      (slug != null && r.slug === slug) || (id != null && Number(r.id) === Number(id)),
    )
    || (slug != null && user.role === slug),
  )
})

// Users that don't have this role (for "add to role")
const usersNotInRole = computed(() => {
  const inRoleIds = new Set(roleUsers.value.map((u: any) => u.id))
  return (props.allUsers || []).filter((u: any) => !inRoleIds.has(u.id))
})

const specialAccessUsers = computed(() => {
  return roleUsers.value.filter(user => user.direct_permissions_count > 0)
})

// Group permissions visual matrix
const groupedPermissions = computed(() => {
  if (!props.role.permissions)
    return {}

  const groups: Record<string, any[]> = {}
  props.role.permissions.forEach((perm: any) => {
    if (!groups[perm.module])
      groups[perm.module] = []

    groups[perm.module].push(perm)
  })
  return groups
})

// تسميات الوحدات بالعربية
const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
  calendar: 'التقويم',
  tickets: 'الشكاوي',
  qr: 'رموز QR',
  kpis: 'مؤشرات الأداء',
  users: 'المستخدمين',
  roles: 'الأدوار',
  permissions: 'الصلاحيات',
  branches: 'الفروع',
  audit_logs: 'سجل التدقيق',
  financial_records: 'السجلات المالية',
  workflow: 'المكتب الفني',
}

// مستوى الصلاحية (بالعربية)
const roleStrength = computed(() => {
  const count = props.role.permissionsCount || 0
  if (count > 50)
    return { label: 'مستوى إداري', color: 'error', value: 100 }
  if (count > 20)
    return { label: 'وصول عالي', color: 'warning', value: 75 }
  if (count > 5)
    return { label: 'قياسي', color: 'info', value: 50 }
  return { label: 'محدود', color: 'success', value: 25 }
})

function getModuleIcon(moduleName: string) {
  const map: Record<string, string> = {
    users: 'tabler-users',
    roles: 'tabler-shield-lock',
    settings: 'tabler-settings',
    finance: 'tabler-currency-dollar',
    hr: 'tabler-briefcase',
    projects: 'tabler-layout-kanban',
    tasks: 'tabler-checkbox',
  }
  return map[moduleName.toLowerCase()] || 'tabler-box'
}

function openUserAccessDialog(user: any) {
  selectedUserForAccess.value = user
  isUserAccessDialogVisible.value = true
}

function handleUserAccessSaved() {
  router.reload({ only: ['roles', 'users'] })
}

function assignUserToRole(user: any) {
  if (!user?.id || !props.role?.id || isAssigningUser.value)
    return
  isAssigningUser.value = true
  assigningUserId.value = user.id
  assignSubmitError.value = null
  router.post(`/roles/${props.role.id}/assign-user`, { user_id: user.id }, {
    preserveScroll: true,
    onSuccess: () => {
      isAssigningUser.value = false
      assigningUserId.value = null
      isAssignUserDialogVisible.value = false
    },
    onError: (errors) => {
      isAssigningUser.value = false
      assigningUserId.value = null
      const bag = errors as Record<string, unknown>
      const userIdMsg = bag.user_id
      const userIdStr = Array.isArray(userIdMsg) ? userIdMsg[0] : userIdMsg
      const errMsg = bag.error
      const errStr = Array.isArray(errMsg) ? errMsg[0] : errMsg
      assignSubmitError.value
        = (typeof userIdStr === 'string' && userIdStr)
        || (typeof errStr === 'string' && errStr)
        || pickFirstFormError(bag)
        || 'تعذر إضافة المستخدم. تحقق من الصلاحيات أو البيانات وحاول مرة أخرى.'
    },
  })
}

function selectExceptionUser(user: any) {
  if (!user)
    return
  isAddExceptionDialogVisible.value = false
  nextTick(() => {
    openUserAccessDialog(user)
  })
}

function selectAnyUserFromPicker(user: any) {
  if (!user)
    return
  onSelectAnyUserForAccess(user)
}

function openAnyUserAccessDialog() {
  isAnyUserAccessDialogVisible.value = true
}

function onSelectAnyUserForAccess(user: any) {
  if (!user)
    return
  isAnyUserAccessDialogVisible.value = false
  nextTick(() => {
    openUserAccessDialog(user)
  })
}

async function removeUserFromRole(user: any) {
  if (!user?.id || !props.role?.id)
    return
  const ok = await showConfirm({
    title: 'تأكيد الإزالة',
    message: `إزالة "${user.name}" من دور "${props.role.name_ar || props.role.name}"؟`,
    confirmText: 'إزالة',
    variant: 'warning',
  })
  if (!ok)
    return
  router.post(`/roles/${props.role.id}/remove-user`, { user_id: user.id }, {
    preserveScroll: true,
  })
}

function duplicateRole() {
  if (!props.role?.id || props.role?.isSystem)
    return
  router.post(`/roles/${props.role.id}/duplicate`, {}, { preserveScroll: true })
}

const { mobile: isMobile } = useDisplay()
const avatarSize = computed(() => (isMobile.value ? 52 : 64))
</script>

<template>
  <div class="role-detail-view h-100 d-flex flex-column">
    <!-- Hero Header: professional + responsive -->
    <div class="role-detail-header position-relative">
      <div class="header-bg-shape shape-1" />
      <div class="header-bg-shape shape-2" />

      <div class="position-relative z-10 header-inner">
        <!-- Row: Avatar + Info + Permission + Actions -->
        <div class="header-row">
          <!-- Avatar + Title block -->
          <div class="header-info">
            <VAvatar
              :size="avatarSize"
              :color="role.isSystem ? 'warning' : 'primary'"
              variant="elevated"
              class="role-avatar elevation-10"
            >
              <VIcon
                :icon="role.isSystem ? 'tabler-lock-open' : 'tabler-shield-lock'"
                :size="avatarSize / 2"
                color="white"
              />
            </VAvatar>
            <div class="header-text">
              <div class="header-title-row">
                <h2 class="role-title">
                  {{ role.name_ar || role.name }}
                </h2>
                <VChip
                  :color="role.isActive ? 'success' : 'error'"
                  size="small"
                  variant="flat"
                  class="role-status-chip"
                >
                  {{ role.isActive ? 'نشط' : 'غير نشط' }}
                </VChip>
              </div>
              <p class="role-description">
                {{ role.description_ar || role.description || 'لا يوجد وصف متاح لهذا الدور.' }}
              </p>
            </div>
          </div>

          <!-- Permission level + Actions -->
          <div class="header-meta">
            <div v-if="role.permissionsCount > 0" class="permission-level">
              <span class="permission-level-label">مستوى الصلاحية</span>
              <div class="permission-level-value">
                <VProgressCircular
                  :model-value="roleStrength.value"
                  :color="roleStrength.color"
                  size="28"
                  width="3"
                  class="flex-shrink-0"
                />
                <span class="font-weight-bold" :class="`text-${roleStrength.color}`">{{ roleStrength.label }}</span>
              </div>
            </div>
            <div class="header-actions">
              <VTooltip text="تعديل الدور" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    color="primary"
                    variant="flat"
                    size="small"
                    class="action-btn action-btn--with-icon"
                    @click="$emit('edit', role)"
                  >
                    <VIcon icon="tabler-edit" size="20" class="action-btn__icon" />
                    <span v-if="!isMobile" class="action-btn__label">تعديل</span>
                  </VBtn>
                </template>
              </VTooltip>
              <VTooltip v-if="!role.isSystem" text="نسخ الدور (نسخة بنفس الصلاحيات)" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    variant="tonal"
                    color="secondary"
                    size="small"
                    class="action-btn action-btn--with-icon"
                    @click="duplicateRole"
                  >
                    <VIcon icon="tabler-copy" size="20" class="action-btn__icon" />
                    <span v-if="!isMobile" class="action-btn__label">نسخ</span>
                  </VBtn>
                </template>
              </VTooltip>
              <VTooltip v-if="!role.isSystem" text="إنشاء دور جديد اعتماداً على صلاحيات هذا الدور" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    variant="outlined"
                    color="primary"
                    size="small"
                    class="action-btn action-btn--with-icon"
                    @click="$emit('create-from-role', role)"
                  >
                    <VIcon icon="tabler-file-plus" size="20" class="action-btn__icon" />
                    <span v-if="!isMobile" class="action-btn__label">دور جديد</span>
                  </VBtn>
                </template>
              </VTooltip>
              <VTooltip :text="role.isSystem ? 'لا يمكن حذف أدوار النظام' : 'حذف الدور'" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    icon
                    color="error"
                    variant="tonal"
                    size="small"
                    class="action-btn"
                    :disabled="role.isSystem"
                    @click="$emit('delete', role)"
                  >
                    <VIcon icon="tabler-trash" size="20" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </div>
        </div>

        <!-- Tabs -->
        <nav class="custom-tabs slim-scrollbar" aria-label="تبويبات الدور">
          <button
            v-for="tab in ['overview', 'permissions', 'users']"
            :key="tab"
            type="button"
            class="tab-btn flex-shrink-0"
            :class="{ active: activeTab === tab }"
            :aria-current="activeTab === tab ? 'page' : undefined"
            @click="activeTab = tab"
          >
            {{ tab === 'overview' ? 'نظرة عامة' : tab === 'permissions' ? `الصلاحيات (${role.permissionsCount})` : `المستخدمين (${roleUsers.length})` }}
          </button>
        </nav>
      </div>
    </div>

    <!-- Scrollable Content Area with Transitions -->
    <div class="content-section flex-grow-1 overflow-y-auto pa-6 bg-surface-subtle">
      <Transition name="fade-slide" mode="out-in">
        <div :key="activeTab" class="h-100">
          <!-- Overview Tab -->
          <div v-if="activeTab === 'overview'">
            <VRow dense>
              <!-- KPI Cards: صف مضغوط من 3 حتى على الموبايل -->
              <VCol cols="4">
                <VCard class="glass-card kpi-card h-100 border-0 shadow-soft hover-lift">
                  <VCardText class="kpi-card__body d-flex flex-column align-center justify-center text-center">
                    <div class="icon-ring primary kpi-card__ring">
                      <VIcon icon="tabler-users" class="kpi-card__icon" />
                    </div>
                    <h3 class="kpi-card__value font-weight-black">
                      {{ roleUsers.length }}
                    </h3>
                    <span class="kpi-card__label text-medium-emphasis">مستخدم نشط</span>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol cols="4">
                <VCard class="glass-card kpi-card h-100 border-0 shadow-soft hover-lift">
                  <VCardText class="kpi-card__body d-flex flex-column align-center justify-center text-center">
                    <div class="icon-ring success kpi-card__ring">
                      <VIcon icon="tabler-shield-check" class="kpi-card__icon" />
                    </div>
                    <h3 class="kpi-card__value font-weight-black">
                      {{ role.permissionsCount }}
                    </h3>
                    <span class="kpi-card__label text-medium-emphasis">صلاحية معتمدة</span>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol cols="4">
                <VCard class="glass-card kpi-card h-100 border-0 shadow-soft hover-lift">
                  <VCardText class="kpi-card__body d-flex flex-column align-center justify-center text-center">
                    <div class="icon-ring warning kpi-card__ring">
                      <VIcon :icon="role.isSystem ? 'tabler-lock' : 'tabler-settings'" class="kpi-card__icon" />
                    </div>
                    <h3 class="kpi-card__value kpi-card__value--text font-weight-black">
                      {{ role.isSystem ? 'نظام' : 'مخصص' }}
                    </h3>
                    <span class="kpi-card__label text-medium-emphasis">نوع الدور</span>
                  </VCardText>
                </VCard>
              </VCol>

              <!-- Permission Distribution Bar -->
              <VCol cols="12">
                <div class="mt-4">
                  <h4 class="text-h5 font-weight-bold mb-4 d-flex align-center">
                    <VIcon icon="tabler-chart-pie" class="me-2" />
                    توزيع الصلاحيات
                  </h4>
                  <div class="d-flex flex-wrap gap-4">
                    <VCard
                      v-for="(perms, module) in groupedPermissions"
                      :key="module"
                      class="glass-card flex-grow-1 border-0 shadow-xs"
                      min-width="200"
                    >
                      <VCardText class="pa-4">
                        <div class="d-flex align-center justify-space-between mb-3">
                          <div class="d-flex align-center gap-2">
                            <VAvatar size="28" color="secondary" variant="tonal" rounded>
                              <VIcon :icon="getModuleIcon(module)" size="16" />
                            </VAvatar>
                            <span class="font-weight-bold">{{ moduleLabels[module] || module }}</span>
                          </div>
                          <VChip size="x-small" color="primary" variant="elevated" class="font-weight-bold">
                            {{ perms.length }}
                          </VChip>
                        </div>
                        <VProgressLinear :model-value="(perms.length / role.permissionsCount) * 100" color="primary" height="6" rounded />
                      </VCardText>
                    </VCard>
                  </div>
                </div>
              </VCol>
            </VRow>
          </div>

          <!-- Permissions Tab (Visual Matrix) -->
          <div v-if="activeTab === 'permissions'">
            <div class="permissions-matrix">
              <template v-for="(perms, module) in groupedPermissions" :key="module">
                <div class="module-section mb-6">
                  <div class="d-flex align-center gap-3 mb-4">
                    <VAvatar size="36" color="primary" variant="tonal" class="rounded-lg">
                      <VIcon :icon="getModuleIcon(module)" size="20" />
                    </VAvatar>
                    <h5 class="text-h6 font-weight-bold">
                      {{ moduleLabels[module] || module }}
                    </h5>
                    <VDivider class="flex-grow-1 opacity-50" />
                  </div>

                  <div class="permission-grid">
                    <VCard
                      v-for="perm in perms"
                      :key="perm.id"
                      class="permission-card bg-surface border-0 d-flex align-center px-4 py-3"
                      variant="flat"
                    >
                      <VIcon icon="tabler-check" color="success" size="16" class="me-2" />
                      <span class="text-body-2 font-weight-medium">{{ perm.name_ar || perm.name }}</span>
                    </VCard>
                  </div>
                </div>
              </template>

              <div v-if="role.permissionsCount === 0" class="empty-state text-center py-16">
                <div class="illustration-placeholder mb-4">
                  <VIcon icon="tabler-shield-off" size="64" class="text-disabled opacity-20" />
                </div>
                <h4 class="text-h5 font-weight-bold text-disabled">
                  لا توجد صلاحيات
                </h4>
                <p class="text-body-1 text-disabled">
                  لم يتم تعيين أي صلاحيات لهذا الدور حتى الآن.
                </p>
              </div>
            </div>
          </div>

          <!-- Users Tab -->
          <div v-if="activeTab === 'users'">
            <div class="users-tab-toolbar mb-4">
              <div class="users-toolbar-flex">
                <div class="users-toolbar-meta">
                  <span class="users-count-label">
                    {{ roleUsers.length }} مستخدم في هذا الدور
                  </span>
                  <VBtn
                    v-if="specialAccessUsers.length > 0"
                    type="button"
                    size="small"
                    variant="tonal"
                    :color="showSpecialUsersOnly ? 'warning' : 'default'"
                    class="text-none special-filter-btn"
                    rounded="lg"
                    @click="showSpecialUsersOnly = !showSpecialUsersOnly"
                  >
                    <VIcon
                      :icon="showSpecialUsersOnly ? 'tabler-circle-check' : 'tabler-filter'"
                      size="18"
                      class="me-1"
                    />
                    صلاحيات خاصة
                    <VChip size="x-small" label class="ms-2" color="warning" variant="flat">
                      {{ specialAccessUsers.length }}
                    </VChip>
                  </VBtn>
                </div>
                <div class="users-actions-wrap">
                  <VBtn
                    type="button"
                    prepend-icon="tabler-user-plus"
                    color="primary"
                    variant="tonal"
                    size="small"
                    class="rounded-lg users-action-btn"
                    :disabled="usersNotInRole.length === 0"
                    @click.stop="isAssignUserDialogVisible = true"
                  >
                    <span class="users-action-btn__text">إضافة لهذا الدور</span>
                  </VBtn>
                  <VBtn
                    type="button"
                    prepend-icon="tabler-shield-lock"
                    color="secondary"
                    variant="tonal"
                    size="small"
                    class="rounded-lg users-action-btn any-user-access-btn"
                    title="اختر أي مستخدم لتعديل أدواره والصلاحيات المباشرة"
                    @click.stop="openAnyUserAccessDialog"
                  >
                    <span class="users-action-btn__text">إدارة صلاحيات أي مستخدم</span>
                  </VBtn>
                  <VBtn
                    v-if="roleUsers.length > 0"
                    type="button"
                    prepend-icon="tabler-adjustments"
                    variant="outlined"
                    size="small"
                    class="rounded-lg users-action-btn"
                    @click.stop="isAddExceptionDialogVisible = true"
                  >
                    <span class="users-action-btn__text users-action-btn__text--long">تخصيص صلاحيات (هذا الدور)</span>
                  </VBtn>
                </div>
              </div>
            </div>

            <UserList
              :users="showSpecialUsersOnly ? specialAccessUsers : roleUsers"
              :current-role="role"
              @manage-access="openUserAccessDialog"
              @remove-from-role="removeUserFromRole"
            />
          </div>
        </div>
      </Transition>
    </div>

    <!-- User Use Access Dialog -->
    <UserAccessDialog
      v-if="isUserAccessDialogVisible"
      v-model:is-dialog-visible="isUserAccessDialogVisible"
      :user="selectedUserForAccess"
      @saved="handleUserAccessSaved"
    />

    <!-- Add Exception: choose user in this role to customize permissions -->
    <VDialog
      v-model="isAddExceptionDialogVisible"
      max-width="520"
      scrollable
      content-class="role-user-picker-overlay"
    >
      <DialogCloseBtn @click="isAddExceptionDialogVisible = false" />
      <VCard class="role-user-picker-card rounded-xl overflow-hidden">
        <div class="role-user-picker-hero role-user-picker-hero--secondary pa-5 pb-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="secondary" variant="flat" size="48" rounded="lg">
              <VIcon icon="tabler-adjustments" size="26" color="white" />
            </VAvatar>
            <div class="min-w-0">
              <h3 class="text-h6 font-weight-bold mb-1">
                تخصيص صلاحيات مستخدم
              </h3>
              <p class="text-body-2 text-medium-emphasis mb-0 text-truncate">
                ضمن دور «{{ role.name_ar || role.name }}» — اختر مستخدماً لفتح شاشة الصلاحيات المباشرة.
              </p>
            </div>
          </div>
        </div>
        <VCardText class="pa-4 pt-2">
          <AppTextField
            v-model="exceptionUserSearch"
            density="comfortable"
            variant="outlined"
            hide-details="auto"
            clearable
            placeholder="ابحث بالاسم أو البريد..."
            prepend-inner-icon="tabler-search"
            class="mb-3"
          />
          <div
            v-if="filteredRoleUsersForException.length === 0"
            class="role-user-picker-empty text-center py-10 text-medium-emphasis text-body-2"
          >
            لا يوجد مستخدم يطابق البحث.
          </div>
          <VList
            v-else
            class="role-user-picker-list rounded-lg slim-scrollbar"
            lines="two"
          >
            <VListItem
              v-for="u in filteredRoleUsersForException"
              :key="u.id"
              class="role-user-picker-item"
              rounded="lg"
              @click="selectExceptionUser(u)"
            >
              <template #prepend>
                <VAvatar
                  :image="u.profile_picture"
                  size="44"
                  color="primary"
                  variant="tonal"
                >
                  {{ u.name?.charAt(0) }}
                </VAvatar>
              </template>
              <VListItemTitle class="font-weight-semibold">
                {{ u.name }}
              </VListItemTitle>
              <VListItemSubtitle class="text-truncate">
                {{ u.email }}
              </VListItemSubtitle>
              <template #append>
                <VIcon icon="tabler-chevron-left" class="text-medium-emphasis" />
              </template>
            </VListItem>
          </VList>
        </VCardText>
        <VCardActions class="pa-4 pt-0 justify-end role-user-picker-actions">
          <VBtn variant="text" class="text-medium-emphasis" @click="isAddExceptionDialogVisible = false">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Assign user to this role -->
    <VDialog
      v-model="isAssignUserDialogVisible"
      max-width="560"
      scrollable
      content-class="role-user-picker-overlay"
    >
      <DialogCloseBtn @click="isAssignUserDialogVisible = false" />
      <VCard class="role-user-picker-card rounded-xl overflow-hidden">
        <div class="role-user-picker-hero pa-5 pb-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="flat" size="48" rounded="lg">
              <VIcon icon="tabler-user-plus" size="26" color="white" />
            </VAvatar>
            <div class="min-w-0">
              <h3 class="text-h6 font-weight-bold mb-1">
                إضافة مستخدم للدور
              </h3>
              <p class="text-body-2 text-medium-emphasis mb-0 text-truncate">
                «{{ role.name_ar || role.name }}» — المستخدمون أدناه لا يملكون هذا الدور بعد.
              </p>
            </div>
          </div>
        </div>
        <VCardText class="pa-4 pt-2">
          <VAlert
            v-if="assignSubmitError"
            type="error"
            variant="tonal"
            border="start"
            prominent
            rounded="lg"
            prepend-icon="tabler-alert-circle"
            density="comfortable"
            class="mb-3"
          >
            {{ assignSubmitError }}
          </VAlert>
          <AppTextField
            v-model="assignUserSearch"
            density="comfortable"
            variant="outlined"
            hide-details="auto"
            clearable
            :disabled="isAssigningUser"
            placeholder="ابحث بالاسم أو البريد..."
            prepend-inner-icon="tabler-search"
            class="mb-3"
          />
          <div
            v-if="filteredUsersNotInRole.length === 0"
            class="role-user-picker-empty text-center py-10 text-medium-emphasis text-body-2"
          >
            {{ usersNotInRole.length === 0 ? 'جميع المستخدمين لديهم هذا الدور بالفعل.' : 'لا يوجد مستخدم يطابق البحث.' }}
          </div>
          <VList
            v-else
            class="role-user-picker-list rounded-lg slim-scrollbar"
            lines="two"
          >
            <VListItem
              v-for="u in filteredUsersNotInRole"
              :key="u.id"
              class="role-user-picker-item"
              rounded="lg"
              :disabled="isAssigningUser"
              @click="assignUserToRole(u)"
            >
              <template #prepend>
                <VAvatar
                  :image="u.profile_picture"
                  size="44"
                  color="primary"
                  variant="tonal"
                >
                  {{ u.name?.charAt(0) }}
                </VAvatar>
              </template>
              <VListItemTitle class="font-weight-semibold">
                {{ u.name }}
              </VListItemTitle>
              <VListItemSubtitle class="text-truncate">
                {{ u.email }}
              </VListItemSubtitle>
              <template #append>
                <VBtn
                  color="primary"
                  variant="tonal"
                  size="small"
                  rounded="lg"
                  class="text-none"
                  :loading="assigningUserId === u.id"
                  :disabled="isAssigningUser"
                  @click.stop="assignUserToRole(u)"
                >
                  إضافة
                </VBtn>
              </template>
            </VListItem>
          </VList>
        </VCardText>
        <VCardActions class="pa-4 pt-0 justify-end role-user-picker-actions">
          <VBtn variant="text" class="text-medium-emphasis" :disabled="isAssigningUser" @click="isAssignUserDialogVisible = false">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Manage any user/employee permissions -->
    <VDialog
      v-model="isAnyUserAccessDialogVisible"
      max-width="520"
      scrollable
      content-class="role-user-picker-overlay"
    >
      <DialogCloseBtn @click="isAnyUserAccessDialogVisible = false" />
      <VCard class="role-user-picker-card rounded-xl overflow-hidden">
        <div class="role-user-picker-hero role-user-picker-hero--info pa-5 pb-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="info" variant="flat" size="48" rounded="lg">
              <VIcon icon="tabler-shield-lock" size="26" color="white" />
            </VAvatar>
            <div class="min-w-0">
              <h3 class="text-h6 font-weight-bold mb-1">
                إدارة صلاحيات مستخدم
              </h3>
              <p class="text-body-2 text-medium-emphasis mb-0">
                اختر أي مستخدم أو موظف لفتح شاشة الأدوار والصلاحيات المباشرة.
              </p>
            </div>
          </div>
        </div>
        <VCardText class="pa-4 pt-2">
          <AppTextField
            v-model="anyUserSearch"
            density="comfortable"
            variant="outlined"
            hide-details="auto"
            clearable
            placeholder="ابحث بالاسم أو البريد..."
            prepend-inner-icon="tabler-search"
            class="mb-3"
          />
          <div
            v-if="filteredAllUsersForPicker.length === 0"
            class="role-user-picker-empty text-center py-10 text-medium-emphasis text-body-2"
          >
            لا يوجد مستخدم يطابق البحث.
          </div>
          <VList
            v-else
            class="role-user-picker-list rounded-lg slim-scrollbar"
            lines="two"
          >
            <VListItem
              v-for="u in filteredAllUsersForPicker"
              :key="u.id"
              class="role-user-picker-item"
              rounded="lg"
              @click="selectAnyUserFromPicker(u)"
            >
              <template #prepend>
                <VAvatar
                  :image="u.profile_picture"
                  size="44"
                  color="primary"
                  variant="tonal"
                >
                  {{ u.name?.charAt(0) }}
                </VAvatar>
              </template>
              <VListItemTitle class="font-weight-semibold">
                {{ u.name }}
              </VListItemTitle>
              <VListItemSubtitle class="text-truncate">
                {{ u.email }}
              </VListItemSubtitle>
              <template #append>
                <VIcon icon="tabler-chevron-left" class="text-medium-emphasis" />
              </template>
            </VListItem>
          </VList>
        </VCardText>
        <VCardActions class="pa-4 pt-0 justify-end role-user-picker-actions">
          <VBtn variant="text" class="text-medium-emphasis" @click="isAnyUserAccessDialogVisible = false">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.header-section {
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.95) 0%, rgba(var(--v-theme-surface), 0.8) 100%);
  backdrop-filter: blur(20px);
  border-bottom: 1px solid rgba(var(--v-border-color), 0.1);
}

/* Role detail header: professional + responsive */
.role-detail-header {
  z-index: 10;
  background: linear-gradient(135deg, rgba(var(--v-theme-surface), 0.98) 0%, rgba(var(--v-theme-surface), 0.92) 100%);
  backdrop-filter: blur(16px);
  border-radius: 0 0 16px 16px;
  padding: 1rem;
  border-bottom: 1px solid rgba(var(--v-border-color), 0.08);
}

@media (min-width: 600px) {
  .role-detail-header {
    padding: 1.25rem 1.5rem;
  }
}

.header-inner {
  max-width: 100%;
}

.header-row {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  align-items: stretch;
}

@media (min-width: 600px) {
  .header-row {
    flex-direction: row;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1.25rem;
  }
}

.header-info {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
  flex-grow: 1;
}

@media (min-width: 600px) {
  .header-info {
    gap: 1rem;
  }
}

.role-avatar {
  flex-shrink: 0;
}

.header-text {
  min-width: 0;
  flex-grow: 1;
}

.header-title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.25rem;
}

@media (min-width: 600px) {
  .header-title-row {
    gap: 0.75rem;
  }
}

.role-title {
  font-size: 1.25rem;
  font-weight: 800;
  color: rgb(var(--v-theme-on-surface));
  margin: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

@media (min-width: 600px) {
  .role-title {
    font-size: 1.5rem;
  }
}

.role-status-chip {
  flex-shrink: 0;
  text-transform: uppercase;
  font-weight: 700;
}

.role-description {
  font-size: 0.8125rem;
  color: rgba(var(--v-theme-on-surface), 0.7);
  margin: 0;
  line-height: 1.4;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

@media (min-width: 600px) {
  .role-description {
    font-size: 0.875rem;
  }
}

.header-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  justify-content: flex-end;
}

@media (min-width: 600px) {
  .header-meta {
    gap: 1rem;
  }
}

.permission-level {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.25rem;
}

.permission-level-label {
  font-size: 0.6875rem;
  font-weight: 700;
  text-transform: uppercase;
  color: rgba(var(--v-theme-on-surface), 0.5);
}

.permission-level-value {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-weight: 700;
  font-size: 0.8125rem;
}

.header-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  justify-content: flex-end;
}

@media (min-width: 600px) {
  .header-actions {
    gap: 0.5rem;
  }
}

.action-btn {
  min-height: 44px;
  min-width: 44px;
}

.action-btn--with-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
}

.action-btn__icon {
  flex-shrink: 0;
  opacity: 1;
}

@media (min-width: 600px) {
  .action-btn {
    min-height: 40px;
    min-width: auto;
  }
}

.header-bg-shape {
  position: absolute;
  border-radius: 50%;
  filter: blur(80px);
  z-index: 0;
  opacity: 0.15;

  &.shape-1 {
    top: -50%;
    right: -10%;
    width: 300px;
    height: 300px;
    background: rgb(var(--v-theme-primary));
  }
  &.shape-2 {
    bottom: -50%;
    left: 10%;
    width: 200px;
    height: 200px;
    background: rgb(var(--v-theme-secondary));
  }
}

.custom-tabs {
  border-bottom: 2px solid rgba(var(--v-border-color), 0.1);
  display: flex;
  gap: 0.25rem;
  padding-bottom: 0;
  margin-top: 0.75rem;

  @media (min-width: 600px) {
    margin-top: 1.25rem;
  }

  .tab-btn {
    position: relative;
    background: none;
    border: none;
    color: rgba(var(--v-theme-on-surface), 0.6);
    cursor: pointer;
    font-weight: 600;
    font-size: 0.8125rem;
    padding: 0.5rem 0.5rem 0.75rem;
    min-height: 44px;
    transition: all 0.2s ease;

    @media (min-width: 600px) {
      font-size: 0.875rem;
      padding: 0.5rem 0.75rem 0.75rem;
    }

    &::after {
      content: '';
      position: absolute;
      bottom: -2px;
      left: 0;
      width: 100%;
      height: 2px;
      background: rgb(var(--v-theme-primary));
      transform: scaleX(0);
      transition: transform 0.2s ease;
    }

    &:hover {
      color: rgb(var(--v-theme-primary));
    }

    &.active {
      color: rgb(var(--v-theme-primary));
      &::after {
        transform: scaleX(1);
      }
    }
  }
}

.icon-ring {
  width: 56px;
  height: 56px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-surface), 0.5);

  &.primary {
    border: 2px solid rgba(var(--v-theme-primary), 0.2);
    color: rgb(var(--v-theme-primary));
    box-shadow: 0 0 15px rgba(var(--v-theme-primary), 0.15);
  }
  &.success {
    border: 2px solid rgba(var(--v-theme-success), 0.2);
    color: rgb(var(--v-theme-success));
    box-shadow: 0 0 15px rgba(var(--v-theme-success), 0.15);
  }
  &.warning {
    border: 2px solid rgba(var(--v-theme-warning), 0.2);
    color: rgb(var(--v-theme-warning));
    box-shadow: 0 0 15px rgba(var(--v-theme-warning), 0.15);
  }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.6);
  backdrop-filter: blur(10px);
  transition: all 0.3s ease;
}

/* KPI: مقاسات سائلة تعمل من 320px حتى الديسكتوب */
.kpi-card__body {
  padding: clamp(0.75rem, 2.5vw, 2rem) clamp(0.4rem, 1.5vw, 1rem);
}

.kpi-card__ring {
  margin-bottom: clamp(0.5rem, 1.5vw, 1rem);
  width: clamp(38px, 7vw, 56px);
  height: clamp(38px, 7vw, 56px);
}

.kpi-card__icon {
  font-size: clamp(18px, 3.5vw, 28px);
}

.kpi-card__value {
  font-size: clamp(1.35rem, 4.5vw, 2.75rem);
  line-height: 1.15;
  margin-bottom: 2px;
}

.kpi-card__value--text {
  font-size: clamp(1.05rem, 3.5vw, 1.9rem);
}

.kpi-card__label {
  font-size: clamp(0.62rem, 1.8vw, 0.75rem);
  font-weight: 700;
  letter-spacing: 0.02em;
}

.shadow-soft {
  box-shadow: 0 10px 30px -10px rgba(0,0,0,0.08);
}

.hover-lift:hover {
  transform: translateY(-5px);
  box-shadow: 0 15px 35px -10px rgba(0,0,0,0.12);
}

.permission-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr));
  gap: 12px;
}

.slim-scrollbar {
  &::-webkit-scrollbar { height: 4px; }
  &::-webkit-scrollbar-thumb { background: rgba(var(--v-theme-on-surface), 0.15); border-radius: 4px; }
}

/* Users tab: ملخص العدد + فلتر صلاحيات خاصة + أزرار */
.users-tab-toolbar {
  padding: 4px 0;
}

.users-toolbar-flex {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 12px;
}

@media (min-width: 960px) {
  .users-toolbar-flex {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
  }
}

.users-toolbar-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.users-count-label {
  font-size: 0.875rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.78);
  white-space: nowrap;
}

.special-filter-btn {
  min-height: 40px;
}

.users-actions-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  width: 100%;
}

@media (min-width: 960px) {
  .users-actions-wrap {
    width: auto;
    flex: 1 1 280px;
    justify-content: flex-end;
  }
}

.users-action-btn {
  flex: 1 1 auto;
  min-width: min(100%, 160px);
  min-height: 44px;
  text-transform: none;
}

.users-action-btn__text {
  display: inline;
  line-height: 1.3;
}

@media (max-width: 599px) {
  .users-action-btn {
    flex: 1 1 calc(50% - 4px);
    min-width: calc(50% - 4px);
  }

  .any-user-access-btn {
    flex-basis: 100%;
    min-width: 100%;
  }

  .users-action-btn__text--long {
    font-size: 0.8125rem;
  }
}

@media (max-width: 1199.98px) {
  .role-detail-header {
    border-radius: 0 0 12px 12px;
    padding: 0.75rem 0.875rem;
  }

  .header-row {
    gap: 0.75rem;
  }

  .header-meta {
    width: 100%;
    justify-content: space-between;
  }

  .header-actions {
    width: 100%;
    justify-content: flex-start;
  }

  .content-section {
    padding: 0.75rem !important;
  }

  .permission-grid {
    grid-template-columns: 1fr;
    gap: 8px;
  }

  .custom-tabs {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    padding-bottom: 2px;
    margin-top: 0.5rem;

    .tab-btn {
      flex-shrink: 0;
      white-space: nowrap;
    }
  }

  .role-title {
    white-space: normal;
    line-height: 1.25;
  }
}

@media (max-width: 599.98px) {
  .role-detail-header {
    padding: 0.625rem 0.75rem;
  }

  .role-title {
    font-size: 1.125rem;
  }

  .action-btn--with-icon .action-btn__label {
    display: none;
  }

  .users-toolbar-meta {
    flex-direction: column;
    align-items: flex-start;
  }

  .users-count-label {
    white-space: normal;
  }
}

.permission-card {
  transition: transform 0.2s ease;
  &:hover {
    transform: scale(1.02);
    background: rgba(var(--v-theme-primary), 0.05) !important;
  }
}

.line-height-1 {
  line-height: 1;
}

/* Animations */
.fade-slide-enter-active,
.fade-slide-leave-active {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.fade-slide-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.fade-slide-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

.role-user-picker-card {
  position: relative;
}

.role-user-picker-hero {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.14) 0%,
    rgba(var(--v-theme-surface), 1) 72%
  );
  border-bottom: 1px solid rgba(var(--v-border-color), 0.08);
}

.role-user-picker-hero--secondary {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-secondary), 0.12) 0%,
    rgba(var(--v-theme-surface), 1) 72%
  );
}

.role-user-picker-hero--info {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-info), 0.12) 0%,
    rgba(var(--v-theme-surface), 1) 72%
  );
}

.role-user-picker-list {
  max-height: min(52vh, 420px);
  overflow-y: auto;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  background: rgba(var(--v-theme-surface), 1);
}

.role-user-picker-item {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.06);

  &:last-child {
    border-bottom: none;
  }

  &:hover {
    background: rgba(var(--v-theme-primary), 0.04);
  }
}

.role-user-picker-actions {
  border-top: 1px solid rgba(var(--v-border-color), 0.08);
}
</style>
