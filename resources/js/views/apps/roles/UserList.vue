<script setup lang="ts">
import { computed, ref } from 'vue'
import { useDisplay } from 'vuetify'
import { avatarText } from '@core/utils/formatters'

const props = defineProps<{
  users?: any[]
  currentRole?: { id: number; name?: string; name_ar?: string; slug?: string }
}>()

const emit = defineEmits<{
  (e: 'manage-access', user: any): void
  (e: 'remove-from-role', user: any): void
}>()

const { xs } = useDisplay()

const itemsPerPage = ref(10)
const page = ref(1)
const searchQuery = ref('')
const selectedRole = ref()

const headers = [
  { title: 'المستخدم', key: 'user' },
  { title: 'الأدوار', key: 'roles' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const filteredUsers = computed(() => {
  let users = props.users || []

  if (searchQuery.value) {
    const query = searchQuery.value.toLowerCase()
    users = users.filter((u: any) =>
      u.name?.toLowerCase().includes(query)
      || u.email?.toLowerCase().includes(query),
    )
  }

  if (selectedRole.value) {
    users = users.filter((u: any) =>
      u.roles?.some((r: any) => r.slug === selectedRole.value),
    )
  }

  return users
})

const paginatedUsers = computed(() => {
  const start = (page.value - 1) * itemsPerPage.value
  const end = start + itemsPerPage.value
  return filteredUsers.value.slice(start, end)
})

const totalUsers = computed(() => filteredUsers.value.length)

const availableRoles = computed(() => {
  const rolesMap = new Map<string, { title: string; value: string }>()
  props.users?.forEach((user: any) => {
    user.roles?.forEach((role: any) => {
      if (!rolesMap.has(role.slug)) {
        rolesMap.set(role.slug, {
          title: role.name_ar || role.name || role.slug,
          value: role.slug,
        })
      }
    })
  })
  return Array.from(rolesMap.values())
})

function resolveUserRoleVariant(roleSlug: string) {
  const role = roleSlug.toLowerCase()

  if (role === 'superadmin' || role === 'admin')
    return { color: 'error', icon: 'tabler-device-laptop' }
  if (role === 'staff' || role === 'employee')
    return { color: 'info', icon: 'tabler-user' }
  if (role === 'client')
    return { color: 'primary', icon: 'tabler-user' }
  if (role === 'partner')
    return { color: 'success', icon: 'tabler-handshake' }

  return { color: 'primary', icon: 'tabler-user' }
}

function resolveUserStatusVariant(stat: string) {
  const statLowerCase = stat?.toLowerCase()
  if (statLowerCase === 'pending')
    return 'warning'
  if (statLowerCase === 'active')
    return 'success'
  if (statLowerCase === 'inactive' || statLowerCase === 'suspended')
    return 'secondary'

  return 'primary'
}

// عرض الحالة بالعربية
const statusLabelAr: Record<string, string> = {
  active: 'نشط',
  pending: 'قيد الانتظار',
  inactive: 'غير نشط',
  suspended: 'موقوف',
}
const getStatusLabel = (stat: string) => statusLabelAr[stat?.toLowerCase()] || stat || 'نشط'
</script>

<template>
  <section class="user-list-section">
    <VCard class="glass-card mb-4 overflow-hidden border-0">
      <VCardText class="pa-4 pa-sm-6">
        <VRow align="center" dense>
          <VCol cols="12" md="4" class="d-flex align-center gap-3 flex-wrap">
            <div v-if="!xs" class="d-flex align-center gap-2">
              <span class="text-caption text-medium-emphasis">عرض</span>
              <AppSelect
                v-model="itemsPerPage"
                :items="[
                  { value: 10, title: '10' },
                  { value: 25, title: '25' },
                  { value: 50, title: '50' },
                  { value: 100, title: '100' },
                ]"
                class="rounded-lg max-inline-5rem"
              />
            </div>
            <VChip color="primary" variant="tonal" size="small" class="font-weight-bold">
              {{ totalUsers }} مستخدمين
            </VChip>
          </VCol>

          <VCol cols="12" md="8">
            <div class="users-filters d-flex align-center justify-end flex-wrap gap-3">
              <AppTextField
                v-model="searchQuery"
                placeholder="بحث سريع عن مستخدم..."
                prepend-inner-icon="tabler-search"
                clearable
                class="rounded-lg search-field shadow-sm filter-inline-18 users-filter-control"
              />

              <AppSelect
                v-model="selectedRole"
                placeholder="تصفية حسب الدور"
                :items="availableRoles"
                clearable
                clear-icon="tabler-x"
                prepend-inner-icon="tabler-filter"
                class="rounded-lg filter-field shadow-sm filter-inline-14 users-filter-control"
              />
            </div>
          </VCol>
        </VRow>
      </VCardText>

      <VDivider class="opacity-50" />

      <!-- موبايل: بطاقات بدل جدول مضغوط بتمرير أفقي -->
      <div v-if="xs" class="users-mobile-cards pa-3">
        <div
          v-if="filteredUsers.length === 0"
          class="text-center py-10 text-medium-emphasis text-body-2"
        >
          لا يوجد مستخدم يطابق البحث.
        </div>
        <VCard
          v-for="item in filteredUsers"
          :key="item.id"
          variant="outlined"
          rounded="lg"
          class="user-mobile-card mb-3"
        >
          <VCardText class="pa-4">
            <div class="d-flex align-center gap-3 mb-3">
              <VAvatar
                size="44"
                :variant="!item.profile_picture ? 'tonal' : undefined"
                :color="!item.profile_picture ? 'primary' : undefined"
                class="rounded-lg flex-shrink-0"
              >
                <VImg v-if="item.profile_picture" :src="item.profile_picture" />
                <span v-else class="text-h6">{{ avatarText(item.name) }}</span>
              </VAvatar>
              <div class="min-w-0 flex-grow-1">
                <div class="text-body-1 font-weight-bold text-high-emphasis text-truncate">
                  {{ item.name }}
                </div>
                <div class="text-caption text-medium-emphasis text-truncate">
                  {{ item.email }}
                </div>
              </div>
              <VChip
                :color="resolveUserStatusVariant(item.status)"
                size="x-small"
                variant="tonal"
                class="font-weight-black flex-shrink-0"
              >
                {{ getStatusLabel(item.status) }}
              </VChip>
            </div>

            <div class="d-flex flex-wrap gap-1 mb-3">
              <VChip
                v-for="role in item.roles"
                :key="role.id"
                size="x-small"
                :color="resolveUserRoleVariant(role.slug).color"
                variant="tonal"
                class="font-weight-bold"
              >
                <VIcon :icon="resolveUserRoleVariant(role.slug).icon" size="12" start />
                {{ role.name_ar || role.name || role.slug }}
              </VChip>
              <VChip
                v-if="item.direct_permissions_count > 0"
                color="warning"
                size="x-small"
                variant="tonal"
                prepend-icon="tabler-adjustments"
                class="font-weight-bold"
                @click="$emit('manage-access', item)"
              >
                {{ item.direct_permissions_count }} صلاحيات خاصة
              </VChip>
            </div>

            <div class="d-flex gap-2">
              <VBtn
                variant="tonal"
                color="primary"
                size="small"
                class="rounded-lg flex-grow-1 user-mobile-action"
                @click="$emit('manage-access', item)"
              >
                <VIcon icon="tabler-shield-lock" size="16" class="me-1" />
                الصلاحيات
              </VBtn>
              <VBtn
                v-if="currentRole && !currentRole.slug?.match(/^(superadmin|admin)$/)"
                variant="tonal"
                color="error"
                size="small"
                class="rounded-lg flex-grow-1 user-mobile-action"
                @click="$emit('remove-from-role', item)"
              >
                <VIcon icon="tabler-user-minus" size="16" class="me-1" />
                إزالة
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </div>

      <div v-else class="table-scroll-wrapper">
        <VDataTable
          v-model:items-per-page="itemsPerPage"
          v-model:page="page"
          :items="filteredUsers"
          :headers="headers"
          class="glass-table user-list-table"
          hover
          mobile-breakpoint="0"
        >
          <template #item.user="{ item }">
            <div class="d-flex align-center gap-x-4 py-3">
              <VAvatar
                size="40"
                :variant="!item.profile_picture ? 'tonal' : undefined"
                :color="!item.profile_picture ? 'primary' : undefined"
                class="rounded-lg shadow-sm"
              >
                <VImg
                  v-if="item.profile_picture"
                  :src="item.profile_picture"
                />
                <span v-else class="text-h6">{{ avatarText(item.name) }}</span>
              </VAvatar>
              <div class="d-flex flex-column">
                <span class="text-body-1 font-weight-bold text-high-emphasis">
                  {{ item.name }}
                </span>
                <span class="text-caption text-medium-emphasis">{{ item.email }}</span>
                <div v-if="item.direct_permissions_count > 0" class="mt-1">
                  <VChip
                    color="warning"
                    size="x-small"
                    variant="tonal"
                    prepend-icon="tabler-adjustments"
                    class="font-weight-bold cursor-pointer"
                    @click="$emit('manage-access', item)"
                  >
                    {{ item.direct_permissions_count }} صلاحيات خاصة
                    <VTooltip activator="parent" location="bottom">
                      انقر لعرض وتعديل الصلاحيات الخاصة
                    </VTooltip>
                  </VChip>
                </div>
              </div>
            </div>
          </template>

          <template #item.roles="{ item }">
            <div class="d-flex flex-wrap gap-2 py-3">
              <VChip
                v-for="role in item.roles"
                :key="role.id"
                size="small"
                :color="resolveUserRoleVariant(role.slug).color"
                variant="elevated"
                class="role-badge shadow-xs"
              >
                <template #prepend>
                  <VIcon :icon="resolveUserRoleVariant(role.slug).icon" size="14" class="me-1" />
                </template>
                {{ role.name_ar || role.name || role.slug }}
              </VChip>
            </div>
          </template>

          <template #item.status="{ item }">
            <VChip
              :color="resolveUserStatusVariant(item.status)"
              size="small"
              variant="tonal"
              class="font-weight-black status-chip"
            >
              {{ getStatusLabel(item.status) }}
            </VChip>
          </template>

          <template #item.actions="{ item }">
            <div class="d-flex align-center gap-2 flex-wrap">
              <VBtn
                variant="tonal"
                color="primary"
                size="small"
                class="rounded-lg px-2"
                @click="$emit('manage-access', item)"
              >
                <VIcon icon="tabler-shield-lock" size="16" class="me-1" />
                تعديل الصلاحيات
              </VBtn>
              <VBtn
                v-if="currentRole && !currentRole.slug?.match(/^(superadmin|admin)$/)"
                variant="tonal"
                color="error"
                size="small"
                class="rounded-lg px-2"
                @click="$emit('remove-from-role', item)"
              >
                <VIcon icon="tabler-user-minus" size="16" class="me-1" />
                إزالة من الدور
              </VBtn>
            </div>
          </template>

          <template #bottom>
            <VDivider class="opacity-50" />
            <div class="d-flex align-center justify-space-between flex-wrap pa-4 gap-4">
              <span class="text-caption text-medium-emphasis">
                عرض {{ ((page - 1) * itemsPerPage) + 1 }} إلى {{ Math.min(page * itemsPerPage, totalUsers) }} من أصل {{ totalUsers }} مستخدم
              </span>
              <TablePagination
                v-model:page="page"
                :items-per-page="itemsPerPage"
                :total-items="totalUsers"
              />
            </div>
          </template>
        </VDataTable>
      </div>
    </VCard>
  </section>
</template>

<style lang="scss">
.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05) !important;
}

.glass-table {
  background: transparent !important;

  .v-table__wrapper {
    background: transparent !important;
  }

  thead {
    background: rgba(var(--v-theme-on-surface), 0.03) !important;

    th {
      font-weight: 700 !important;
      text-transform: uppercase !important;
      font-size: 0.75rem !important;
      letter-spacing: 0.05em !important;
      color: rgba(var(--v-theme-on-surface), 0.6) !important;
      border-bottom: 2px solid rgba(var(--v-border-color), 0.05) !important;
    }
  }

  tbody tr {
    transition: all 0.2s ease;

    &:hover {
      background: rgba(var(--v-theme-primary), 0.04) !important;
      transform: scale(1.002);
    }

    td {
      border-bottom: 1px solid rgba(var(--v-border-color), 0.05) !important;
    }
  }
}

.role-badge {
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
  &.v-chip--elevated {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05) !important;
  }
}

.status-chip {
  letter-spacing: 0.05em;
  font-size: 0.7rem !important;
}

.transition-all {
  transition: all 0.2s ease;
  &:hover {
    color: rgb(var(--v-theme-primary)) !important;
    padding-inline-start: 4px;
  }
}

.glass-menu .v-list {
  background: rgba(var(--v-theme-surface), 0.9) !important;
  backdrop-filter: blur(10px) !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
}

.table-scroll-wrapper {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.user-list-table {
  min-width: 600px;
}

.users-filter-control {
  min-width: 0;
}

@media (max-width: 599px) {
  .users-filters {
    flex-direction: column;
    align-items: stretch;
  }

  .users-filter-control {
    width: 100%;
    max-width: 100% !important;
  }
}

.user-mobile-card {
  border-color: rgba(var(--v-border-color), 0.14) !important;
  background: rgba(var(--v-theme-surface), 0.85) !important;
}

.user-mobile-action {
  min-height: 40px;
}
</style>
