<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  roles: Array<{ id: number; name: string; name_ar: string; slug: string; is_system: boolean; permission_ids: number[] }>
  permissionsByModule: Record<string, Array<{ id: number; slug: string; name: string }>>
}>()

const { showConfirm, showAlert } = useDialog()

const { hasPermission } = usePermission()
const page = usePage()
const canManage = computed(() => {
  const u = (page.props as { auth?: { user?: { is_superadmin?: boolean; isSuperAdmin?: boolean } } }).auth?.user
  if (u?.is_superadmin || u?.isSuperAdmin)
    return true

  return hasPermission('settings.permissions.manage')
})

// Local state for optimistic updates (clone roles so we can mutate permission_ids)
const localRoles = ref<Array<{ id: number; name: string; name_ar: string; slug: string; is_system: boolean; permission_ids: number[] }>>([])
watch(() => props.roles, (r) => {
  localRoles.value = (r || []).map(role => ({
    ...role,
    permission_ids: [...(role.permission_ids || [])],
  }))
}, { immediate: true })

const flatPermissions = computed(() => {
  const out: Array<{ id: number; slug: string; name: string; module: string }> = []
  Object.entries(props.permissionsByModule || {}).forEach(([module, perms]) => {
    perms.forEach((p: any) => out.push({ ...p, module }))
  })
  return out
})

const searchQuery = ref('')
const moduleFilter = ref<string>('')

const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
  calendar: 'التقويم',
  tickets: 'الشكاوى',
  qr: 'رموز QR',
  users: 'المستخدمين',
  branches: 'الفروع',
  audit_logs: 'سجل التدقيق',
  financial_records: 'السجلات المالية',
}

const modulesList = computed(() => {
  const set = new Set<string>()
  flatPermissions.value.forEach(p => set.add(p.module))
  return Array.from(set).sort()
})

const moduleOptions = computed(() => [
  { title: 'كل الوحدات', value: '' },
  ...modulesList.value.map(m => ({ title: moduleLabels[m] || m, value: m })),
])

const filteredPermissions = computed(() => {
  let list = flatPermissions.value
  if (moduleFilter.value)
    list = list.filter(p => p.module === moduleFilter.value)

  if (searchQuery.value.trim()) {
    const q = searchQuery.value.trim().toLowerCase()
    list = list.filter(p =>
      (p.name && p.name.toLowerCase().includes(q))
      || (p.slug && p.slug.toLowerCase().includes(q)),
    )
  }
  return list
})

const criticalPermissionSlugs = ['settings.permissions.manage', 'settings.roles.manage', 'settings.roles.view', 'settings.permissions.view']

function roleHasPermission(role: { permission_ids: number[]; slug?: string }, permissionId: number): boolean {
  if (role.slug === 'superadmin')
    return true
  return (role.permission_ids || []).includes(permissionId)
}

const toggling = ref<Set<string>>(new Set())
function toggleKey(roleId: number, permissionId: number) {
  return `${roleId}-${permissionId}`
}

function getPermissionSlugById(permissionId: number): string {
  const p = flatPermissions.value.find(perm => perm.id === permissionId)
  return p?.slug ?? ''
}

async function togglePermission(role: { id: number; name: string; name_ar: string; slug: string; is_system: boolean; permission_ids: number[] }, permissionId: number) {
  if (!canManage.value)
    return
  if (role.is_system && role.slug === 'superadmin')
    return

  const key = toggleKey(role.id, permissionId)
  if (toggling.value.has(key))
    return
  const currentlyGranted = roleHasPermission(role, permissionId)
  const newGranted = !currentlyGranted
  const permSlug = getPermissionSlugById(permissionId)
  if (!newGranted && criticalPermissionSlugs.includes(permSlug)) {
    const ok = await showConfirm({ title: 'تأكيد', message: 'هذه صلاحية حساسة. هل تريد إزالتها من هذا الدور؟', variant: 'warning' })
    if (!ok)
      return
  }

  // Optimistic update
  const roleRow = localRoles.value.find(r => r.id === role.id)
  if (roleRow) {
    if (newGranted)
      roleRow.permission_ids = [...roleRow.permission_ids, permissionId]
    else roleRow.permission_ids = roleRow.permission_ids.filter(id => id !== permissionId)
  }

  toggling.value.add(key)
  try {
    const { data } = await axios.post(route('permissions.matrix.toggle'), {
      role_id: role.id,
      permission_id: permissionId,
      granted: newGranted,
    }, { headers: { Accept: 'application/json' } })
    if (!data?.ok)
      throw new Error(data?.message || 'فشل التحديث')
  }
  catch (err: any) {
    // Revert on error
    if (roleRow) {
      if (currentlyGranted)
        roleRow.permission_ids = [...roleRow.permission_ids, permissionId]
      else roleRow.permission_ids = roleRow.permission_ids.filter(id => id !== permissionId)
    }
    const msg = err?.response?.data?.message || err?.message || 'حدث خطأ'
    console.error(msg)
    showAlert(msg, 'error')
  }
  finally {
    toggling.value.delete(key)
  }
}
</script>

<template>
  <Head title="مصفوفة الصلاحيات" />
  <div class="matrix-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="matrix-card overflow-hidden">
          <VCardTitle class="matrix-header d-flex align-center flex-wrap gap-2 pa-4">
            <VBtn
              :href="route('permissions.index')"
              variant="text"
              icon="tabler-arrow-right"
              size="small"
              class="ms-1"
            />
            <span class="text-body-1 text-sm-h6">مصفوفة الصلاحيات (أدوار × صلاحيات)</span>
          </VCardTitle>
          <VCardText class="pa-4">
            <VRow class="mb-4">
              <VCol cols="12" sm="6" md="4">
                <VTextField
                  v-model="searchQuery"
                  placeholder="بحث بالاسم أو المعرف..."
                  density="compact"
                  hide-details
                  clearable
                  class="matrix-search rounded-lg"
                />
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <VSelect
                  v-model="moduleFilter"
                  :items="moduleOptions"
                  item-title="title"
                  item-value="value"
                  density="compact"
                  hide-details
                  label="الوحدة"
                  class="matrix-module-filter rounded-lg"
                />
              </VCol>
              <VCol cols="12" class="d-flex align-center">
                <VChip
                  v-if="searchQuery || moduleFilter"
                  color="primary"
                  size="small"
                  variant="tonal"
                >
                  {{ filteredPermissions.length }} صلاحية
                </VChip>
              </VCol>
            </VRow>
            <div class="table-responsive matrix-table-wrap">
              <table class="permission-matrix-table">
                <thead>
                  <tr>
                    <th class="text-start sticky-col">
                      الدور / الصلاحية
                    </th>
                    <th
                      v-for="perm in filteredPermissions"
                      :key="perm.id"
                      class="text-center perm-header"
                      :title="perm.slug"
                    >
                      <span class="perm-name">{{ perm.name_ar || perm.name }}</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="role in localRoles" :key="role.id">
                    <td class="sticky-col font-weight-medium">
                      <span>{{ role.name_ar || role.name }}</span>
                      <VChip v-if="role.is_system" size="x-small" color="primary" class="ms-1">
                        نظام
                      </VChip>
                    </td>
                    <td
                      v-for="perm in filteredPermissions"
                      :key="perm.id"
                      class="text-center"
                    >
                      <VCheckbox
                        v-if="canManage && !(role.is_system && role.slug === 'superadmin')"
                        :model-value="roleHasPermission(role, perm.id)"
                        :loading="toggling.has(toggleKey(role.id, perm.id))"
                        :disabled="toggling.has(toggleKey(role.id, perm.id))"
                        hide-details
                        density="compact"
                        color="primary"
                        class="matrix-checkbox"
                        @update:model-value="togglePermission(role, perm.id)"
                      />
                      <template v-else>
                        <VIcon
                          v-if="roleHasPermission(role, perm.id)"
                          icon="tabler-check"
                          color="success"
                          size="small"
                        />
                        <span v-else class="text-disabled">—</span>
                      </template>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.matrix-page {
  min-height: 0;
}

.matrix-card {
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.matrix-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-inline: -4px;
  padding-inline: 4px;
  border-radius: 8px;
}

.table-responsive {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.permission-matrix-table {
  width: max-content;
  border-collapse: collapse;
  font-size: 0.8125rem;
  min-width: 100%;
}

.permission-matrix-table th,
.permission-matrix-table td {
  padding: 0.4rem 0.35rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  white-space: normal;
}

@media (max-width: 600px) {
  .permission-matrix-table th,
  .permission-matrix-table td {
    padding: 0.35rem 0.25rem;
    font-size: 0.75rem;
  }
}

.sticky-col {
  position: sticky;
  left: 0;
  background: rgb(var(--v-theme-surface));
  z-index: 1;
  min-width: 150px;
  box-shadow: 2px 0 6px rgba(0, 0, 0, 0.04);
}

@media (min-width: 600px) {
  .sticky-col {
    min-width: 180px;
  }
}

.perm-header {
  min-width: 140px;
  max-width: none;
}

@media (min-width: 960px) {
  .perm-header {
    min-width: 170px;
  }
}

.perm-name {
  display: block;
  max-width: none;
  overflow: visible;
  text-overflow: clip;
  white-space: normal;
  overflow-wrap: anywhere;
  vertical-align: middle;
  font-size: inherit;
  line-height: 1.35;
}

@media (max-width: 600px) {
  .perm-name {
    line-height: 1.3;
  }
}

.matrix-checkbox {
  display: inline-flex;
  justify-content: center;
}

.matrix-checkbox :deep(.v-selection-control) {
  flex: none;
}
</style>
