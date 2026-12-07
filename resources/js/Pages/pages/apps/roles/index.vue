<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { safeRouterOn } from '@/utils/inertiaRouterSafe'
import AddEditRoleDialog from '@/components/components/dialogs/AddEditRoleDialog.vue'
import UserAccessDialog from '@/components/components/dialogs/UserAccessDialog.vue'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'

interface Perm { id: number; name: string; name_ar: string | null; slug: string; module: string }

const props = defineProps<{
  roles?: any[]
  users?: any[]
  permissionsByModule?: Record<string, Perm[]>
  activity?: Array<{ id: number; role_id: number; description: string | null; user_name: string | null; created_at: string }> | null
}>()

const { showConfirm, showConfirmDelete } = useDialog()
const { hasPermission } = usePermission()
const page = usePage()

// تعديل تعريفات الأدوار للمدير العام فقط (يطابق فحص الخادم)
const isSuperAdmin = computed(() => {
  const u = (page.props as any).auth?.user
  return Boolean(u?.is_superadmin || u?.isSuperAdmin)
})
const canAssign = computed(() => isSuperAdmin.value || hasPermission('settings.roles.edit'))

const moduleLabels: Record<string, string> = {
  ai_brain: 'العقل الذكي',
  api: 'واجهة البرمجة',
  assets: 'الأصول',
  audit_logs: 'سجل التدقيق',
  branches: 'الفروع',
  calendar: 'التقويم',
  clients: 'العملاء',
  dashboard: 'لوحة التحكم',
  finance: 'المالية',
  financial_records: 'السجلات المالية',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  kpis: 'مؤشرات الأداء',
  landing: 'الموقع الإلكتروني',
  notifications: 'الإشعارات',
  qr: 'رموز QR',
  reports: 'التقارير',
  settings: 'الإعدادات',
  site: 'إدارة الموقع',
  tickets: 'الشكاوى',
  transport: 'النقل',
  users: 'المستخدمين',
  warehouses: 'المخازن',
  work: 'العمل',
}
const actionLabels: Record<string, string> = {
  view: 'عرض',
  view_all: 'عرض الكل',
  create: 'إنشاء',
  edit: 'تعديل',
  delete: 'حذف',
  approve: 'موافقة',
  export: 'تصدير',
  manage: 'إدارة',
}
const actionOf = (slug: string) => slug.slice(slug.lastIndexOf('.') + 1)

const allPerms = computed(() => Object.values(props.permissionsByModule || {}).flat())

// ─── Roles list ───
function usersOf(role: any) {
  return (props.users || []).filter((u: any) =>
    u.roles?.some((r: any) => Number(r.id) === Number(role.id)) || u.role === role.slug,
  )
}

const roleList = computed(() => (props.roles || []).map(r => ({
  ...r,
  label: r.name_ar || r.name || r.slug,
  about: r.description_ar || r.description || '',
  usersCount: usersOf(r).length,
})))

const roleSearch = ref('')
const roleFilter = ref<'all' | 'system' | 'custom'>('all')
const visibleRoles = computed(() => {
  const q = roleSearch.value?.trim().toLowerCase() || ''
  return roleList.value.filter(r =>
    (roleFilter.value === 'all' || (roleFilter.value === 'system') === Boolean(r.is_system))
    && (!q || `${r.label} ${r.name} ${r.slug}`.toLowerCase().includes(q)),
  )
})

const selectedId = ref<number | null>(null)
const role = computed(() => roleList.value.find(r => r.id === selectedId.value) || roleList.value[0] || null)
const isSuperRole = computed(() => role.value?.slug === 'superadmin')
const canEditMatrix = computed(() => isSuperAdmin.value && !isSuperRole.value)
const roleUsers = computed(() => (role.value ? usersOf(role.value) : []))

// ─── Matrix draft ───
const draft = ref<Set<number>>(new Set())
const savedIds = computed<number[]>(() => {
  if (!role.value)
    return []
  const ids = isSuperRole.value ? allPerms.value.map(p => p.id) : (role.value.permissions || []).map((p: any) => p.id)
  return [...ids].sort((a, b) => a - b)
})

// يعاد التحميل فقط عند تغيّر الدور أو صلاحياته المحفوظة، لا عند أي إعادة تحميل للصفحة
watch(() => `${role.value?.id}:${savedIds.value.join(',')}`, () => {
  draft.value = new Set(savedIds.value)
}, { immediate: true })

const isDirty = computed(() => draft.value.size !== savedIds.value.length || savedIds.value.some(id => !draft.value.has(id)))

async function selectRole(id: number) {
  if (id === role.value?.id)
    return
  if (isDirty.value && !await showConfirm({ title: 'تغييرات غير محفوظة', message: 'ستفقد التعديلات على المصفوفة. متابعة؟', variant: 'warning' }))
    return
  selectedId.value = id
}

const countIn = (perms: Perm[]) => perms.filter(p => draft.value.has(p.id)).length
const grantedCount = computed(() => countIn(allPerms.value))
const grantedModules = computed(() => Object.values(props.permissionsByModule || {}).filter(perms => countIn(perms) > 0).length)
const accessPercent = computed(() => (allPerms.value.length ? Math.round(grantedCount.value / allPerms.value.length * 100) : 0))

const viewMode = ref<'module' | 'action'>('module')
const permSearch = ref('')
const openGroups = ref<string[]>([])

const groups = computed(() => {
  const byKey: Record<string, Perm[]> = {}
  for (const p of allPerms.value) {
    const key = viewMode.value === 'module' ? p.module : actionOf(p.slug)
    ;(byKey[key] ||= []).push(p)
  }
  const labels = viewMode.value === 'module' ? moduleLabels : actionLabels
  const q = permSearch.value?.trim().toLowerCase() || ''
  return Object.entries(byKey).map(([key, perms]) => {
    const label = labels[key] || key
    const visible = !q || label.includes(q)
      ? perms
      : perms.filter(p => `${p.name_ar} ${p.name} ${p.slug}`.toLowerCase().includes(q))
    return { key, label, perms, visible }
  }).filter(g => g.visible.length)
})
const visiblePerms = computed(() => groups.value.flatMap(g => g.visible))

function setPerms(perms: Perm[], granted: boolean) {
  if (!canEditMatrix.value)
    return
  const next = new Set(draft.value)
  perms.forEach(p => (granted ? next.add(p.id) : next.delete(p.id)))
  draft.value = next
}
const allGranted = (perms: Perm[]) => perms.length > 0 && countIn(perms) === perms.length

// مستويات الوصول: «إدارة» لا تشمل الحذف ولا الصلاحيات الحساسة (مثل نسخ بيانات الدخول)
const levels = [
  { value: 'none', title: 'بدون وصول', actions: [] as string[] },
  { value: 'view', title: 'عرض فقط', actions: ['view', 'view_all'] },
  { value: 'manage', title: 'إدارة', actions: ['view', 'view_all', 'create', 'edit', 'approve', 'export', 'manage'] },
  { value: 'full', title: 'وصول كامل', actions: null },
]
const levelPerms = (perms: Perm[], actions: string[] | null) => (actions ? perms.filter(p => actions.includes(actionOf(p.slug))) : perms)

function levelOf(perms: Perm[]) {
  const count = countIn(perms)
  if (!count)
    return 'none'
  const matches = (actions: string[] | null) => {
    const set = levelPerms(perms, actions)
    return set.length === count && allGranted(set)
  }
  return ['full', 'manage', 'view'].find(v => matches(levels.find(l => l.value === v)!.actions)) ?? null
}

function setLevel(perms: Perm[], value: string | null) {
  const level = levels.find(l => l.value === value)
  if (!level)
    return
  setPerms(perms, false)
  setPerms(levelPerms(perms, level.actions), true)
}

const criticalSlugs = ['settings.permissions.manage', 'settings.roles.manage', 'settings.roles.view', 'settings.permissions.view']
const saving = ref(false)

async function saveMatrix() {
  const r = role.value
  if (!r || !canEditMatrix.value)
    return
  const removesCritical = allPerms.value.some(p => criticalSlugs.includes(p.slug) && savedIds.value.includes(p.id) && !draft.value.has(p.id))
  if (removesCritical && !await showConfirm({ title: 'تأكيد', message: 'ستزيل صلاحيات حساسة من هذا الدور. متابعة؟', variant: 'warning' }))
    return
  saving.value = true
  router.put(`/roles/${r.id}`, {
    name: r.name,
    name_ar: r.name_ar || r.name,
    slug: r.slug,
    description: r.description,
    description_ar: r.description_ar,
    is_active: r.is_active,
    permissions: [...draft.value],
  }, {
    preserveScroll: true,
    preserveState: true,
    onFinish: () => { saving.value = false },
  })
}

// ─── Tabs / activity ───
const tab = ref('overview')
const roleActivity = computed(() => (props.activity || []).filter(a => a.role_id === role.value?.id))
const formatDate = (value: string) => new Date(value).toLocaleString('ar-EG')
const grantedGroups = computed(() => Object.entries(props.permissionsByModule || {})
  .map(([key, perms]) => ({ key, label: moduleLabels[key] || key, perms: perms.filter(p => savedIds.value.includes(p.id)) }))
  .filter(g => g.perms.length))

// ─── Users ───
const userToAdd = ref<number | null>(null)
const userForAccess = ref<any>(null)
const isUserAccessVisible = ref(false)
const anyUserId = ref<number | null>(null)
const usersNotInRole = computed(() => (props.users || []).filter((u: any) => !roleUsers.value.some((x: any) => x.id === u.id)))
const userTitle = (u: any) => `${u.name} — ${u.email}`

function openUserAccess(user: any) {
  userForAccess.value = user
  isUserAccessVisible.value = true
}

watch(anyUserId, (id) => {
  const user = (props.users || []).find((u: any) => u.id === id)
  if (user)
    openUserAccess(user)
  anyUserId.value = null
})

function assignUser() {
  if (!role.value || !userToAdd.value)
    return
  router.post(`/roles/${role.value.id}/assign-user`, { user_id: userToAdd.value }, {
    preserveScroll: true,
    onSuccess: () => { userToAdd.value = null },
  })
}

async function removeUser(user: any) {
  const r = role.value
  if (!r || !await showConfirm({ title: 'تأكيد الإزالة', message: `إزالة "${user.name}" من دور "${r.label}"؟`, confirmText: 'إزالة', variant: 'warning' }))
    return
  router.post(`/roles/${r.id}/remove-user`, { user_id: user.id }, { preserveScroll: true })
}

// ─── Role actions ───
const isRoleDialogVisible = ref(false)
const roleToEdit = ref<any>(undefined)
const dialogPermissions = ref<Record<string, any[]>>({})
const initialPermissionIds = ref<number[]>([])
const cloneFromRole = ref<{ id: number; name: string; slug: string } | null>(null)

async function fetchJson(url: string) {
  try {
    const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    return res.ok ? await res.json() : null
  }
  catch (e) {
    console.error(e)
    return null
  }
}

async function openRoleDialog(url: string) {
  const data = await fetchJson(url)
  if (!data)
    return notify('تعذر تحميل بيانات الدور', 'error')
  roleToEdit.value = data.role
  dialogPermissions.value = data.permissions || {}
  initialPermissionIds.value = data.initial_permission_ids || []
  cloneFromRole.value = data.clone_from_role || null
  await nextTick()
  isRoleDialogVisible.value = true
}

async function deleteRole() {
  const r = role.value
  if (r && await showConfirmDelete(`هل أنت متأكد من حذف الدور "${r.label}"؟`))
    router.delete(`/roles/${r.id}`)
}

function duplicateRole() {
  if (role.value && !role.value.is_system)
    router.post(`/roles/${role.value.id}/duplicate`)
}

function exportPermissions() {
  // الاقتباس يمنع تنفيذ الصيغ عند فتح الملف في Excel
  const cell = (v: unknown) => `"${String(v ?? '').replace(/^[=+\-@]/, '\'$&').replace(/"/g, '""')}"`
  const rows = [
    ['الوحدة', 'الصلاحية', 'المفتاح', 'ممنوحة'],
    ...allPerms.value.map(p => [moduleLabels[p.module] || p.module, p.name_ar || p.name, p.slug, savedIds.value.includes(p.id) ? 'نعم' : 'لا']),
  ]
  const url = URL.createObjectURL(new Blob([`\uFEFF${rows.map(r => r.map(cell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8' }))
  const a = document.createElement('a')
  a.href = url
  a.download = `permissions-${role.value?.slug}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

// ─── Flash ───
const snackbar = ref(false)
const snackbarMessage = ref('')
const snackbarColor = ref<'success' | 'error'>('success')

function notify(message: string, color: 'success' | 'error') {
  snackbarMessage.value = message
  snackbarColor.value = color
  snackbar.value = true
}

function showFlashIfAny() {
  const p = page.props as Record<string, any>
  const flash = p.flash
  if (flash?.success)
    notify(flash.success, 'success')
  const err = p.errors?.error || flash?.error || Object.values(flash?.errors || {}).flat()[0]
  if (err)
    notify(String(Array.isArray(err) ? err[0] : err), 'error')
}

onMounted(showFlashIfAny)
safeRouterOn('finish', () => showFlashIfAny())
</script>

<template>
  <div dir="rtl">
    <Head title="الأدوار والصلاحيات" />

    <AppPageHeader title="الأدوار والصلاحيات" icon="tabler-shield" class="mb-4" />

    <div class="rp-grid">
      <!-- Role list (right) -->
      <VCard class="rp-list pa-3">
        <VTextField v-model="roleSearch" placeholder="ابحث في الأدوار..." aria-label="ابحث في الأدوار" density="compact" prepend-inner-icon="tabler-search" hide-details />
        <VChipGroup v-model="roleFilter" mandatory selected-class="text-primary" class="my-2">
          <VChip value="all">
            الكل
          </VChip>
          <VChip value="system">
            مدمج
          </VChip>
          <VChip value="custom">
            مخصص
          </VChip>
        </VChipGroup>
        <div class="rp-roles">
          <button
            v-for="r in visibleRoles"
            :key="r.id"
            type="button"
            class="rp-role"
            :class="{ 'rp-role--active': r.id === role?.id }"
            :aria-pressed="r.id === role?.id"
            @click="selectRole(r.id)"
          >
            <span class="d-flex align-center justify-space-between gap-2">
              <span class="font-weight-bold">{{ r.label }}</span>
              <VChip size="x-small" :color="r.is_system ? 'info' : 'success'">{{ r.is_system ? 'مدمج' : 'مخصص' }}</VChip>
            </span>
            <span v-if="r.about" class="d-block text-caption text-medium-emphasis">{{ r.about }}</span>
            <span class="d-block text-caption text-medium-emphasis">{{ r.usersCount }} المستخدمون</span>
          </button>
          <p v-if="!visibleRoles.length" class="text-center text-medium-emphasis py-4">
            لا توجد أدوار
          </p>
        </div>
      </VCard>

      <!-- Selected role (center) -->
      <VCard v-if="role" class="rp-main pa-4">
        <div class="d-flex align-start justify-space-between gap-2 mb-4">
          <div>
            <div class="d-flex align-center flex-wrap gap-2">
              <h2 class="text-h5 font-weight-bold">
                {{ role.label }}
              </h2>
              <VChip size="x-small" :color="role.is_active ? 'success' : 'error'">
                {{ role.is_active ? 'نشط' : 'غير نشط' }}
              </VChip>
              <VChip size="x-small" color="info">
                {{ role.is_system ? 'مدمج' : 'مخصص' }}
              </VChip>
            </div>
            <p class="text-body-2 text-medium-emphasis mb-0">
              {{ role.about || 'لا يوجد وصف لهذا الدور.' }}
            </p>
          </div>
          <VBtn v-if="isSuperAdmin" icon="tabler-dots" variant="text" size="small" aria-label="إجراءات الدور">
            <VIcon icon="tabler-dots" />
            <VMenu activator="parent">
              <VList>
                <VListItem prepend-icon="tabler-edit" title="تعديل" @click="openRoleDialog(`/roles/${role.id}/edit`)" />
                <VListItem prepend-icon="tabler-file-plus" title="دور جديد بنفس الصلاحيات" @click="openRoleDialog(`/roles/create?clone_from=${role.id}`)" />
                <VListItem prepend-icon="tabler-trash" title="حذف" base-color="error" :disabled="role.is_system" @click="deleteRole" />
              </VList>
            </VMenu>
          </VBtn>
        </div>

        <div class="rp-stats mb-4">
          <VCard
            v-for="stat in [
              { title: 'المستخدمون', value: roleUsers.length, icon: 'tabler-users' },
              { title: 'الموديولات', value: grantedModules, icon: 'tabler-layout-grid' },
              { title: 'الصلاحيات', value: grantedCount, icon: 'tabler-key' },
            ]"
            :key="stat.title"
            variant="outlined"
            class="pa-3"
          >
            <div class="d-flex align-center gap-3">
              <VAvatar size="36" color="primary" variant="tonal" rounded>
                <VIcon :icon="stat.icon" size="20" />
              </VAvatar>
              <div>
                <div class="text-caption text-medium-emphasis">
                  {{ stat.title }}
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ stat.value }}
                </div>
              </div>
            </div>
          </VCard>
          <VCard variant="outlined" class="pa-3">
            <div class="d-flex align-center gap-3">
              <VProgressCircular
                :model-value="accessPercent"
                color="primary"
                size="44"
                width="5"
              >
                <span class="text-caption font-weight-bold">{{ accessPercent }}%</span>
              </VProgressCircular>
              <div>
                <div class="d-flex align-center gap-1 text-caption text-medium-emphasis">
                  <VIcon icon="tabler-chart-pie" size="16" />
                  الوصول
                </div>
                <div class="text-body-2 text-medium-emphasis">
                  من إجمالي الصلاحيات
                </div>
              </div>
            </div>
          </VCard>
        </div>

        <VTabs v-model="tab" class="mb-4">
          <VTab value="overview">
            معلومات عامة
          </VTab>
          <VTab value="users">
            المستخدمون ({{ roleUsers.length }})
          </VTab>
          <VTab value="permissions">
            الصلاحيات
          </VTab>
          <VTab value="info">
            معلومات
          </VTab>
          <VTab v-if="activity" value="activity">
            النشاط
          </VTab>
        </VTabs>

        <!-- Matrix -->
        <div v-if="tab === 'overview'">
          <VAlert v-if="!canEditMatrix" type="info" variant="tonal" density="compact" class="mb-3">
            {{ isSuperRole ? 'المدير العام يملك كل الصلاحيات دائماً ولا يمكن تعديلها.' : 'للعرض فقط: تعديل الصلاحيات متاح للمدير العام.' }}
          </VAlert>
          <div class="d-flex flex-wrap align-center gap-2 mb-3">
            <VBtnToggle v-model="viewMode" mandatory density="compact" color="primary" @update:model-value="openGroups = []">
              <VBtn value="module" prepend-icon="tabler-layout-grid">
                عرض الموديولات
              </VBtn>
              <VBtn value="action" prepend-icon="tabler-list-check">
                عرض الإجراءات
              </VBtn>
            </VBtnToggle>
            <VTextField v-model="permSearch" placeholder="ابحث في الصلاحيات..." aria-label="ابحث في الصلاحيات" density="compact" prepend-inner-icon="tabler-search" hide-details class="rp-search" />
            <span class="text-body-2" dir="ltr">{{ grantedCount }}/{{ allPerms.length }}</span>
            <VCheckbox
              :model-value="allGranted(visiblePerms)"
              :disabled="!canEditMatrix"
              label="تحديد الكل"
              density="compact"
              hide-details
              @update:model-value="setPerms(visiblePerms, !!$event)"
            />
          </div>

          <VExpansionPanels v-model="openGroups" multiple variant="accordion">
            <VExpansionPanel v-for="g in groups" :key="g.key" :value="g.key">
              <VExpansionPanelTitle>
                <div class="w-100 pe-3">
                  <div class="d-flex align-center justify-space-between gap-2 mb-2">
                    <span class="font-weight-medium">{{ g.label }}</span>
                    <VBtn
                      v-if="canEditMatrix"
                      tag="span"
                      size="x-small"
                      variant="tonal"
                      tabindex="0"
                      @click.stop="setPerms(g.visible, !allGranted(g.visible))"
                      @keydown.enter.stop.prevent="setPerms(g.visible, !allGranted(g.visible))"
                    >
                      {{ allGranted(g.visible) ? 'إلغاء التحديد' : 'تحديد الكل' }}
                    </VBtn>
                  </div>
                  <div class="d-flex align-center gap-2">
                    <span class="text-caption font-weight-medium text-no-wrap rp-ratio" dir="ltr">{{ countIn(g.perms) }}/{{ g.perms.length }}</span>
                    <VProgressLinear
                      class="rp-module-progress flex-grow-1"
                      :model-value="countIn(g.perms) / g.perms.length * 100"
                      color="primary"
                      bg-color="rgba(var(--v-theme-on-surface), 0.08)"
                      rounded
                      height="9"
                    />
                  </div>
                </div>
              </VExpansionPanelTitle>
              <VExpansionPanelText>
                <VRadioGroup
                  v-if="viewMode === 'module'"
                  :model-value="levelOf(g.perms)"
                  :disabled="!canEditMatrix"
                  label="مستوى الوصول"
                  inline
                  hide-details
                  class="mb-2"
                  @update:model-value="setLevel(g.perms, $event)"
                >
                  <VRadio v-for="l in levels" :key="l.value" :value="l.value" :label="l.title" />
                </VRadioGroup>
                <div class="rp-perms">
                  <VCheckbox
                    v-for="p in g.visible"
                    :key="p.id"
                    :model-value="draft.has(p.id)"
                    :disabled="!canEditMatrix"
                    density="compact"
                    hide-details
                    @update:model-value="setPerms([p], !!$event)"
                  >
                    <template #label>
                      <span>
                        {{ p.name_ar || p.name }}
                        <small class="d-block text-medium-emphasis" dir="ltr">{{ p.slug }}</small>
                      </span>
                    </template>
                  </VCheckbox>
                </div>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>

          <VBtn v-if="canEditMatrix" class="mt-4" prepend-icon="tabler-device-floppy" :loading="saving" :disabled="!isDirty" @click="saveMatrix">
            حفظ المصفوفة
          </VBtn>
        </div>

        <!-- Users -->
        <div v-else-if="tab === 'users'">
          <div v-if="canAssign" class="d-flex flex-wrap align-center gap-2 mb-3">
            <VAutocomplete v-model="userToAdd" :items="usersNotInRole" :item-title="userTitle" item-value="id" label="إضافة لهذا الدور" density="compact" hide-details clearable class="rp-search" />
            <VBtn prepend-icon="tabler-user-plus" :disabled="!userToAdd" @click="assignUser">
              إضافة
            </VBtn>
            <VAutocomplete v-model="anyUserId" :items="props.users || []" :item-title="userTitle" item-value="id" label="إدارة صلاحيات أي مستخدم" density="compact" hide-details class="rp-search" />
          </div>
          <VList lines="two">
            <VListItem v-for="u in roleUsers" :key="u.id" :title="u.name" :subtitle="u.email">
              <template #append>
                <VChip v-if="u.direct_permissions_count" size="x-small" color="warning" class="me-2">
                  صلاحيات خاصة
                </VChip>
                <template v-if="canAssign">
                  <VBtn icon="tabler-adjustments" variant="text" size="small" aria-label="تخصيص صلاحيات المستخدم" @click="openUserAccess(u)" />
                  <VBtn icon="tabler-user-minus" variant="text" size="small" color="error" aria-label="إزالة من الدور" @click="removeUser(u)" />
                </template>
              </template>
            </VListItem>
          </VList>
          <p v-if="!roleUsers.length" class="text-center text-medium-emphasis py-6">
            لا يوجد مستخدمون في هذا الدور.
          </p>
        </div>

        <!-- Granted permissions -->
        <div v-else-if="tab === 'permissions'">
          <div v-for="g in grantedGroups" :key="g.key" class="mb-4">
            <h3 class="text-subtitle-1 font-weight-bold mb-2">
              {{ g.label }}
            </h3>
            <div class="d-flex flex-wrap gap-2">
              <VChip v-for="p in g.perms" :key="p.id" size="small" color="success">
                {{ p.name_ar || p.name }}
              </VChip>
            </div>
          </div>
          <p v-if="!grantedGroups.length" class="text-center text-medium-emphasis py-6">
            لا توجد صلاحيات.
          </p>
        </div>

        <!-- Info -->
        <VList v-else-if="tab === 'info'">
          <VListItem title="الاسم (إنجليزي)" :subtitle="role.name" />
          <VListItem title="الاسم (عربي)" :subtitle="role.name_ar || '—'" />
          <VListItem title="المعرف" :subtitle="role.slug" />
          <VListItem title="الوصف" :subtitle="role.about || '—'" />
          <VListItem title="النوع" :subtitle="role.is_system ? 'مدمج' : 'مخصص'" />
          <VListItem title="الحالة" :subtitle="role.is_active ? 'نشط' : 'غير نشط'" />
        </VList>

        <!-- Activity -->
        <div v-else-if="tab === 'activity' && activity">
          <VList lines="two">
            <VListItem v-for="a in roleActivity" :key="a.id" :title="a.description || '—'" :subtitle="`${a.user_name || '—'} · ${formatDate(a.created_at)}`" />
          </VList>
          <p v-if="!roleActivity.length" class="text-center text-medium-emphasis py-6">
            لا يوجد نشاط حديث.
          </p>
        </div>
      </VCard>

      <!-- Summary (left) -->
      <div v-if="role" class="rp-side d-flex flex-column gap-4">
        <VBtn v-if="isSuperAdmin" block prepend-icon="tabler-plus" color="primary" @click="openRoleDialog('/roles/create')">
          دور جديد
        </VBtn>
        <VCard title="ملخص الدور">
          <VCardText>
            <div class="d-flex justify-space-between mb-2">
              <span class="text-medium-emphasis">الحالة</span>
              <VChip size="x-small" :color="role.is_active ? 'success' : 'error'">
                {{ role.is_active ? 'نشط' : 'غير نشط' }}
              </VChip>
            </div>
            <div class="font-weight-bold">
              {{ role.label }}
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ role.about }}
            </div>
          </VCardText>
        </VCard>
        <VCard title="المستخدمون">
          <VCardText>
            <div v-for="u in roleUsers.slice(0, 5)" :key="u.id" class="d-flex align-center gap-2 mb-2">
              <VAvatar size="28" color="primary" variant="tonal">
                {{ u.name?.charAt(0) }}
              </VAvatar>
              <span>{{ u.name }}</span>
            </div>
            <VBtn v-if="roleUsers.length > 5" variant="text" size="small" @click="tab = 'users'">
              عرض الكل
            </VBtn>
            <span v-if="!roleUsers.length" class="text-medium-emphasis">لا يوجد مستخدمون</span>
          </VCardText>
        </VCard>
        <VCard title="إجراءات سريعة">
          <VCardText class="d-flex flex-column gap-2">
            <VBtn v-if="isSuperAdmin" variant="outlined" prepend-icon="tabler-copy" :disabled="role.is_system" @click="duplicateRole">
              نسخ الدور
            </VBtn>
            <VBtn variant="outlined" prepend-icon="tabler-download" @click="exportPermissions">
              تصدير
            </VBtn>
            <VBtn
              v-if="isSuperAdmin"
              variant="outlined"
              color="error"
              prepend-icon="tabler-trash"
              :disabled="role.is_system"
              @click="deleteRole"
            >
              حذف الدور
            </VBtn>
          </VCardText>
        </VCard>
      </div>
    </div>

    <VSnackbar v-model="snackbar" :color="snackbarColor" location="top" :timeout="4000">
      {{ snackbarMessage }}
    </VSnackbar>

    <AddEditRoleDialog
      v-if="isRoleDialogVisible"
      v-model:is-dialog-visible="isRoleDialogVisible"
      :role="roleToEdit"
      :permissions="dialogPermissions"
      :initial-permission-ids="initialPermissionIds"
      :clone-from-role="cloneFromRole"
    />

    <UserAccessDialog
      v-if="isUserAccessVisible"
      v-model:is-dialog-visible="isUserAccessVisible"
      :user="userForAccess"
      @saved="router.reload({ only: ['roles', 'users'] })"
    />
  </div>
</template>

<style scoped lang="scss">
.rp-grid {
  display: grid;
  align-items: start;
  gap: 16px;
  grid-template-columns: 260px minmax(0, 1fr) 240px;
}

.rp-roles {
  overflow-y: auto;
  max-block-size: 70vh;
}

.rp-role {
  display: block;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  inline-size: 100%;
  margin-block-end: 8px;
  padding: 10px;
  text-align: start;

  &--active {
    border-color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.08);
  }
}

.rp-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
}

.rp-perms {
  display: grid;
  gap: 4px 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}

.rp-search {
  min-inline-size: 200px;
}

.rp-ratio {
  min-inline-size: 2.5rem;
}

.rp-module-progress {
  :deep(.v-progress-linear__background),
  :deep(.v-progress-linear__determinate) {
    border-radius: 6px;
  }
}

@media (max-width: 1279.98px) {
  .rp-grid {
    grid-template-columns: 240px minmax(0, 1fr);
  }

  .rp-side {
    grid-column: 1 / -1;
  }
}

@media (max-width: 959.98px) {
  .rp-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .rp-roles {
    max-block-size: 260px;
  }
}
</style>
