<script setup lang="ts">
import { useAbility } from '@casl/vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AddEditPermissionDialog from '@/components/components/dialogs/AddEditPermissionDialog.vue'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  permissions?: Record<string, any[]>
  roles?: any[]
}>()

const { showConfirmDelete, showAlert } = useDialog()

const { can } = useAbility()

const searchQuery = ref('')
const selectedModule = ref<string | null>(null)
const isPermissionDialogVisible = ref(false)
const isPermissionDetailsDialogVisible = ref(false)
const selectedPermission = ref<any | null>(null)

const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  work: 'إدارة العمل',
  branches: 'الفروع',
  hr: 'الموارد البشرية',
  finance: 'المالية',
  inventory: 'المخزون',
  calendar: 'التقويم',
  tickets: 'الشكاوى',
  qr: 'رموز QR',
  reports: 'التقارير',
  settings: 'الإعدادات والصلاحيات',
  users: 'المستخدمين',
  audit_logs: 'سجل التدقيق',
  financial_records: 'السجلات المالية',
}

const moduleOptions = computed(() =>
  Object.keys(props.permissions || {}).map(m => ({
    title: moduleLabels[m] || m,
    value: m,
  })),
)

const totalPermissions = computed(() => {
  const perms = props.permissions || {}
  return Object.values(perms).reduce((sum, list) => sum + list.length, 0)
})

const emptyPermissionsDescription = computed(() =>
  searchQuery.value || selectedModule.value
    ? 'لم يتم العثور على صلاحيات مطابقة للبحث أو الوحدة. جرّب مسح المرشحات.'
    : 'لا توجد صلاحيات في النظام بعد — يمكن إضافتها عند توفر صلاحية الإدارة.',
)

const hasPermissionFilters = computed(() => !!(searchQuery.value || selectedModule.value))

function resetPermissionFilters() {
  searchQuery.value = ''
  selectedModule.value = null
}

const filteredPermissions = computed(() => {
  let perms = props.permissions || {}

  if (selectedModule.value)
    perms = { [selectedModule.value]: perms[selectedModule.value] || [] }

  if (searchQuery.value) {
    const query = searchQuery.value.toLowerCase()
    const filtered: Record<string, any[]> = {}
    Object.keys(perms).forEach((module) => {
      const list = perms[module].filter((p: any) =>
        p.name?.toLowerCase().includes(query)
        || p.name_ar?.toLowerCase().includes(query)
        || p.slug?.toLowerCase().includes(query),
      )
      if (list.length)
        filtered[module] = list
    })
    return filtered
  }

  return perms
})

function openAddPermission() {
  selectedPermission.value = null
  isPermissionDialogVisible.value = true
}

function openEditPermission(permission: any) {
  selectedPermission.value = permission
  isPermissionDialogVisible.value = true
}

function openPermissionDetails(permission: any) {
  selectedPermission.value = permission
  isPermissionDetailsDialogVisible.value = true
}

async function deletePermission(permissionId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الصلاحية؟')) {
    router.delete(`/permissions/${permissionId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['permissions'] })
      },
      onError: (errors: any) => {
        showAlert(errors?.error || 'حدث خطأ أثناء حذف الصلاحية', 'error')
      },
    })
  }
}
</script>

<template>
  <Head title="الصلاحيات" />

  <div class="permissions-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="permissions-header-card mb-4 mb-sm-6" variant="flat" elevation="0">
          <VCardText class="pa-4 pa-sm-6">
            <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-4">
              <div class="min-w-0">
                <h4 class="text-h4 text-sm-h4 mb-1 text-truncate">
                  قائمة الصلاحيات
                </h4>
                <p class="text-body-2 text-sm-body-1 mb-0 text-medium-emphasis d-none d-sm-block">
                  إدارة جميع الصلاحيات المتاحة في النظام وتوزيعها على الأدوار.
                </p>
              </div>
              <div class="d-flex align-center gap-2 flex-wrap flex-shrink-0">
                <VChip color="info" variant="tonal" class="font-weight-bold">
                  {{ totalPermissions }} صلاحية
                </VChip>
                <VBtn
                  :href="route('permissions.matrix')"
                  variant="tonal"
                  :prepend-icon="$vuetify.display.smAndDown ? undefined : 'tabler-grid-dots'"
                  :icon="$vuetify.display.smAndDown ? 'tabler-grid-dots' : undefined"
                  size="small"
                  class="rounded-lg"
                >
                  <span class="d-none d-sm-inline">مصفوفة الصلاحيات</span>
                </VBtn>
                <VBtn
                  v-if="can('manage', 'settings.permissions')"
                  color="primary"
                  :prepend-icon="$vuetify.display.smAndDown ? undefined : 'tabler-plus'"
                  :icon="$vuetify.display.smAndDown ? 'tabler-plus' : undefined"
                  size="small"
                  class="rounded-lg"
                  @click="openAddPermission"
                >
                  <span class="d-none d-sm-inline">إضافة صلاحية</span>
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard class="permissions-filter-card mb-4">
          <VCardText class="pa-4">
            <VRow align="center">
              <VCol cols="12" sm="6" md="5">
                <AppTextField
                  v-model="searchQuery"
                  placeholder="بحث في الصلاحيات..."
                  prepend-inner-icon="tabler-search"
                  density="compact"
                  hide-details
                  clearable
                  class="permissions-search rounded-lg"
                />
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <AppSelect
                  v-model="selectedModule"
                  :items="moduleOptions"
                  placeholder="جميع الوحدات"
                  clearable
                  density="compact"
                  hide-details
                  class="permissions-module-select rounded-lg"
                />
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        v-for="(modulePerms, module) in filteredPermissions"
        :key="module"
        cols="12"
      >
        <VCard class="permissions-module-card overflow-hidden">
          <VCardTitle class="permissions-module-title d-flex align-center justify-space-between flex-wrap gap-2 pa-4">
            <div class="d-flex align-center gap-2">
              <VAvatar size="36" color="primary" variant="tonal" class="rounded-lg">
                <VIcon icon="tabler-shield" size="20" />
              </VAvatar>
              <div>
                <h5 class="text-h6 text-sm-h5 mb-0">
                  {{ moduleLabels[module] || module }}
                </h5>
                <p class="text-caption text-medium-emphasis mb-0 mt-1">
                  {{ modulePerms.length }} صلاحية
                </p>
              </div>
            </div>
          </VCardTitle>

          <VDivider />

          <!-- Desktop: table -->
          <div class="permissions-table-wrapper d-none d-sm-block">
            <VTable class="permissions-table" density="compact">
              <thead>
                <tr>
                  <th class="text-start">
                    الاسم
                  </th>
                  <th class="text-start">
                    المعرف
                  </th>
                  <th class="text-center">
                    الأدوار
                  </th>
                  <th class="text-center col-min-120">
                    الإجراءات
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="perm in modulePerms" :key="perm.id">
                  <td>
                    <div>
                      <div class="font-weight-medium">
                        {{ perm.name_ar || perm.name }}
                      </div>
                      <div v-if="perm.description_ar || perm.description" class="text-caption text-medium-emphasis text-truncate text-truncate-max-lg">
                        {{ perm.description_ar || perm.description }}
                      </div>
                    </div>
                  </td>
                  <td>
                    <VChip size="small" variant="tonal" color="primary" class="font-mono">
                      {{ perm.slug }}
                    </VChip>
                  </td>
                  <td class="text-center">
                    <VChip size="small" variant="tonal" color="info">
                      {{ perm.roles_count || 0 }} دور
                    </VChip>
                  </td>
                  <td>
                    <div class="d-flex gap-1 justify-center">
                      <IconBtn size="small" title="عرض" @click="openPermissionDetails(perm)">
                        <VIcon icon="tabler-eye" size="18" />
                      </IconBtn>
                      <IconBtn v-if="can('manage', 'settings.permissions')" size="small" color="primary" title="تعديل" @click="openEditPermission(perm)">
                        <VIcon icon="tabler-pencil" size="18" />
                      </IconBtn>
                      <IconBtn v-if="can('manage', 'settings.permissions')" size="small" color="error" title="حذف" @click="deletePermission(perm.id)">
                        <VIcon icon="tabler-trash" size="18" />
                      </IconBtn>
                    </div>
                  </td>
                </tr>
              </tbody>
            </VTable>
          </div>

          <!-- Mobile: cards list -->
          <div class="d-sm-none permissions-mobile-list">
            <div
              v-for="perm in modulePerms"
              :key="perm.id"
              class="permission-mobile-card"
            >
              <div class="d-flex align-start justify-space-between gap-2">
                <div class="flex-grow-1 min-w-0">
                  <div class="font-weight-medium text-body-2">
                    {{ perm.name_ar || perm.name }}
                  </div>
                  <VChip size="x-small" variant="tonal" color="primary" class="mt-1 font-mono">
                    {{ perm.slug }}
                  </VChip>
                  <div v-if="perm.description_ar || perm.description" class="text-caption text-medium-emphasis mt-1 line-clamp-2">
                    {{ perm.description_ar || perm.description }}
                  </div>
                  <VChip size="x-small" variant="tonal" color="info" class="mt-2">
                    {{ perm.roles_count || 0 }} دور
                  </VChip>
                </div>
                <div class="d-flex gap-1 flex-shrink-0">
                  <VBtn icon size="small" variant="text" @click="openPermissionDetails(perm)">
                    <VIcon icon="tabler-eye" size="20" />
                  </VBtn>
                  <VBtn v-if="can('manage', 'settings.permissions')" icon size="small" variant="text" color="primary" @click="openEditPermission(perm)">
                    <VIcon icon="tabler-pencil" size="20" />
                  </VBtn>
                  <VBtn v-if="can('manage', 'settings.permissions')" icon size="small" variant="text" color="error" @click="deletePermission(perm.id)">
                    <VIcon icon="tabler-trash" size="20" />
                  </VBtn>
                </div>
              </div>
            </div>
          </div>
        </VCard>
      </VCol>

      <VCol v-if="Object.keys(filteredPermissions).length === 0" cols="12">
        <VCard>
          <VCardText class="py-8 px-4">
            <DsEmptyState
              compact
              title="لا توجد صلاحيات"
              :description="emptyPermissionsDescription"
              icon="tabler-shield-off"
            >
              <VBtn
                v-if="hasPermissionFilters"
                variant="tonal"
                color="secondary"
                @click="resetPermissionFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else-if="can('manage', 'settings.permissions')"
                color="primary"
                prepend-icon="tabler-plus"
                @click="openAddPermission"
              >
                إضافة صلاحية
              </VBtn>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <AddEditPermissionDialog
      v-model:is-dialog-visible="isPermissionDialogVisible"
      :permission="selectedPermission"
      :modules="moduleOptions"
      :default-module="selectedModule || 'settings'"
    />

    <VDialog
      v-model="isPermissionDetailsDialogVisible"
      :max-width="$vuetify.display.smAndDown ? '100%' : 560"
      :fullscreen="$vuetify.display.xs"
      transition="dialog-bottom-transition"
      content-class="permissions-details-dialog"
    >
      <VCard class="rounded-0 rounded-t-lg">
        <VCardTitle class="d-flex align-center justify-space-between pa-4">
          <span class="text-h6">تفاصيل الصلاحية</span>
          <VBtn icon variant="text" size="small" @click="isPermissionDetailsDialogVisible = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText v-if="selectedPermission" class="pa-4">
          <VList density="compact" class="py-0">
            <VListItem class="px-0">
              <VListItemTitle class="text-caption text-medium-emphasis">
                الاسم
              </VListItemTitle>
              <VListItemSubtitle class="text-body-1 font-weight-medium">
                {{ selectedPermission.name_ar || selectedPermission.name }}
              </VListItemSubtitle>
            </VListItem>
            <VListItem class="px-0">
              <VListItemTitle class="text-caption text-medium-emphasis">
                المعرف
              </VListItemTitle>
              <VListItemSubtitle>
                <VChip size="small" variant="tonal" color="primary" class="font-mono">
                  {{ selectedPermission.slug }}
                </VChip>
              </VListItemSubtitle>
            </VListItem>
            <VListItem class="px-0">
              <VListItemTitle class="text-caption text-medium-emphasis">
                الوحدة
              </VListItemTitle>
              <VListItemSubtitle>{{ moduleLabels[selectedPermission.module] || selectedPermission.module }}</VListItemSubtitle>
            </VListItem>
            <VListItem class="px-0">
              <VListItemTitle class="text-caption text-medium-emphasis">
                الأدوار المرتبطة
              </VListItemTitle>
              <VListItemSubtitle>{{ selectedPermission.roles_count || 0 }} دور</VListItemSubtitle>
            </VListItem>
            <VListItem v-if="selectedPermission.description_ar || selectedPermission.description" class="px-0">
              <VListItemTitle class="text-caption text-medium-emphasis">
                الوصف
              </VListItemTitle>
              <VListItemSubtitle class="text-body-2">
                {{ selectedPermission.description_ar || selectedPermission.description }}
              </VListItemSubtitle>
            </VListItem>
          </VList>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.permissions-page {
  min-height: 0;
}

.permissions-header-card {
  background: rgba(var(--v-theme-surface), 0.6);
  backdrop-filter: blur(8px);
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.permissions-filter-card {
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.permissions-module-card {
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

.permissions-table-wrapper {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.permissions-table {
  min-width: 500px;
}

.permissions-table th {
  font-weight: 700;
  font-size: 0.8rem;
  letter-spacing: 0.02em;
  color: rgba(var(--v-theme-on-surface), 0.75);
}

.permission-mobile-card {
  padding: 14px 16px;
  border-bottom: 1px solid rgba(var(--v-border-color), 0.08);
  transition: background 0.2s;
  &:last-of-type { border-bottom: none; }
  &:active { background: rgba(var(--v-theme-on-surface), 0.04); }
}

.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
