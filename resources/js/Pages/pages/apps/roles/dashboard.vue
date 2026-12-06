<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  roles: Array<{
    id: number
    name: string
    name_ar?: string | null
    slug: string
    description?: string | null
    description_ar?: string | null
    is_system: boolean
    is_active: boolean
    users_count: number
    permissions_count: number
    updated_at?: string | null
  }>
  recentlyModifiedRoles: Array<{
    id: number
    name: string
    name_ar?: string | null
    slug: string
    permissions_count: number
    updated_at?: string | null
  }>
  rolesWithPermissions: Array<{
    id: number
    name: string
    name_ar?: string | null
    slug: string
    permissions: Record<string, Array<{ id: number; slug: string; name: string; name_ar?: string }>>
  }>
  totalUsersWithRoles: number
}>()

const totalRoles = computed(() => props.roles?.length ?? 0)
const totalPermissionsAcrossRoles = computed(() =>
  props.roles?.reduce((sum, r) => sum + (r.permissions_count || 0), 0) ?? 0,
)

const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
  calendar: 'التقويم',
  tickets: 'التذاكر',
  qr: 'رموز QR',
  kpis: 'مؤشرات الأداء',
  users: 'المستخدمين',
  roles: 'الأدوار',
  permissions: 'الصلاحيات',
  branches: 'الفروع',
}

function formatDate(iso: string | null | undefined): string {
  if (!iso)
    return '—'
  try {
    const d = new Date(iso)
    return new Intl.DateTimeFormat('ar-SA', {
      dateStyle: 'short',
      timeStyle: 'short',
    }).format(d)
  }
  catch {
    return iso
  }
}

function goToRole(role: { id: number }) {
  router.visit(`/roles/${role.id}`)
}
</script>

<template>
  <Head title="لوحة صلاحيات الإدارة" />

  <div class="permission-dashboard pa-6" dir="rtl">
    <div class="d-flex align-center justify-space-between flex-wrap gap-4 mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold mb-1">
          لوحة صلاحيات الإدارة
        </h1>
        <p class="text-body-2 text-medium-emphasis mb-0">
          نظرة عامة على الأدوار والمستخدمين والصلاحيات وآخر التعديلات
        </p>
      </div>
      <VBtn
        color="primary"
        variant="tonal"
        prepend-icon="tabler-shield"
        @click="router.visit('/roles')"
      >
        إدارة الأدوار
      </VBtn>
    </div>

    <!-- Stats -->
    <VRow class="mb-6">
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="primary" class="pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="flat" size="48" rounded>
              <VIcon icon="tabler-shield" size="28" />
            </VAvatar>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ totalRoles }}
              </div>
              <div class="text-caption text-medium-emphasis">
                إجمالي الأدوار
              </div>
            </div>
          </div>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="success" class="pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="success" variant="flat" size="48" rounded>
              <VIcon icon="tabler-users" size="28" />
            </VAvatar>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ totalUsersWithRoles }}
              </div>
              <div class="text-caption text-medium-emphasis">
                مستخدمين مع أدوار
              </div>
            </div>
          </div>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="info" class="pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="info" variant="flat" size="48" rounded>
              <VIcon icon="tabler-key" size="28" />
            </VAvatar>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ totalPermissionsAcrossRoles }}
              </div>
              <div class="text-caption text-medium-emphasis">
                صلاحيات معينة (مرتبطة)
              </div>
            </div>
          </div>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="warning" class="pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar color="warning" variant="flat" size="48" rounded>
              <VIcon icon="tabler-clock" size="28" />
            </VAvatar>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ recentlyModifiedRoles?.length ?? 0 }}
              </div>
              <div class="text-caption text-medium-emphasis">
                آخر الأدوار المعدّلة
              </div>
            </div>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <!-- All roles cards -->
      <VCol cols="12" lg="8">
        <VCard class="mb-6">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-shield" />
            جميع الأدوار
          </VCardTitle>
          <VCardText>
            <div class="roles-grid">
              <VCard
                v-for="role in roles"
                :key="role.id"
                variant="outlined"
                class="role-card cursor-pointer"
                @click="goToRole(role)"
              >
                <VCardText class="pa-4">
                  <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                    <div class="d-flex align-center gap-3">
                      <VAvatar color="primary" variant="tonal" size="40" rounded>
                        <VIcon icon="tabler-shield" />
                      </VAvatar>
                      <div>
                        <div class="font-weight-bold text-body-1">
                          {{ role.name_ar || role.name }}
                        </div>
                        <div class="text-caption text-disabled">
                          @{{ role.slug }}
                        </div>
                      </div>
                    </div>
                    <div class="d-flex align-center gap-4">
                      <div class="text-center">
                        <div class="text-h6 font-weight-bold text-success">
                          {{ role.users_count }}
                        </div>
                        <div class="text-caption">
                          مستخدمين
                        </div>
                      </div>
                      <div class="text-center">
                        <div class="text-h6 font-weight-bold text-info">
                          {{ role.permissions_count }}
                        </div>
                        <div class="text-caption">
                          صلاحيات
                        </div>
                      </div>
                    </div>
                  </div>
                  <div v-if="role.description_ar || role.description" class="text-caption text-medium-emphasis mt-2">
                    {{ role.description_ar || role.description }}
                  </div>
                  <div class="d-flex align-center gap-2 mt-2">
                    <VChip v-if="role.is_system" size="x-small" color="secondary">
                      نظام
                    </VChip>
                    <VChip v-if="!role.is_active" size="x-small" color="error">
                      غير نشط
                    </VChip>
                    <VSpacer />
                    <VBtn size="small" variant="text" color="primary" @click.stop="goToRole(role)">
                      عرض التفاصيل
                      <VIcon icon="tabler-arrow-left" size="18" class="ms-1" />
                    </VBtn>
                  </div>
                </VCardText>
              </VCard>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Recently modified -->
      <VCol cols="12" lg="4">
        <VCard class="mb-6">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-clock" />
            آخر الأدوار المعدّلة
          </VCardTitle>
          <VCardText>
            <VList v-if="recentlyModifiedRoles?.length" lines="two" density="compact">
              <VListItem
                v-for="r in recentlyModifiedRoles"
                :key="r.id"
                class="cursor-pointer rounded-lg mb-2"
                @click="goToRole(r)"
              >
                <template #prepend>
                  <VAvatar color="primary" variant="tonal" size="36" rounded>
                    <VIcon icon="tabler-shield" size="18" />
                  </VAvatar>
                </template>
                <VListItemTitle>{{ r.name_ar || r.name }}</VListItemTitle>
                <VListItemSubtitle>
                  {{ r.permissions_count }} صلاحيات — {{ formatDate(r.updated_at) }}
                </VListItemSubtitle>
                <template #append>
                  <VIcon icon="tabler-chevron-left" size="20" class="text-disabled" />
                </template>
              </VListItem>
            </VList>
            <DsEmptyState
              v-else
              compact
              title="لا يوجد تعديلات حديثة"
              description="لم يُحدَّث أي دور مؤخراً — ستظهر هنا آخر الأدوار التي تم تعديلها."
              icon="tabler-clock"
            />
          </VCardText>
        </VCard>

        <!-- Permissions per role (collapsible) -->
        <VCard>
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-key" />
            الصلاحيات حسب الدور
          </VCardTitle>
          <VCardText>
            <VExpansionPanels variant="accordion" class="permission-panels">
              <VExpansionPanel
                v-for="role in rolesWithPermissions"
                :key="role.id"
                class="rounded-lg mb-2"
              >
                <VExpansionPanelTitle class="font-weight-medium">
                  {{ role.name_ar || role.name }}
                  <VChip size="x-small" color="primary" variant="tonal" class="ms-2">
                    {{ Object.values(role.permissions || {}).flat().length }} صلاحية
                  </VChip>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <div
                    v-for="(perms, module) in (role.permissions || {})"
                    :key="module"
                    class="mb-3"
                  >
                    <div class="text-caption font-weight-bold text-medium-emphasis mb-1">
                      {{ moduleLabels[module] || module }}
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                      <VChip
                        v-for="p in perms"
                        :key="p.id"
                        size="x-small"
                        variant="tonal"
                        color="default"
                        class="font-mono"
                      >
                        {{ p.slug }}
                      </VChip>
                    </div>
                  </div>
                  <VBtn
                    size="small"
                    variant="text"
                    color="primary"
                    block
                    @click="goToRole(role)"
                  >
                    تعديل الدور
                  </VBtn>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.permission-dashboard {
  max-width: min(1400px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  box-sizing: border-box;
}

.roles-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: 16px;
}

.role-card {
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  &:hover {
    border-color: rgb(var(--v-theme-primary));
    box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.15);
  }
}

.permission-panels {
  :deep(.v-expansion-panel-title) {
    min-height: 48px;
  }
}

@media (max-width: 960px) {
  .roles-grid {
    grid-template-columns: 1fr;
  }
}
</style>
