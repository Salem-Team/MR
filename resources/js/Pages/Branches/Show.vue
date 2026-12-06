<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  branch: {
    id: number
    name: string
    code: string
    description: string | null
    address: string | null
    phone: string | null
    email: string | null
    manager_name: string | null
    manager: {
      id: number
      name: string
      email: string
    } | null
    is_active: boolean
    notes: string | null
    created_at: string
    updated_at: string
    users_count?: number
    custodies_count?: number
    clients_count?: number
  }
  employees?: Array<{
    id: number
    name: string
    email: string | null
    status: string | null
    role: string | null
  }>
  clients?: Array<{
    id: number
    name: string
    company: string | null
    email: string | null
    status: string
  }>
  can?: {
    edit?: boolean
    delete?: boolean
  }
}>()

const { showConfirmDelete } = useDialog()

async function deleteBranch() {
  if (await showConfirmDelete(`هل أنت متأكد من حذف الفرع "${props.branch.name}"؟ لا يمكن التراجع عن هذا الإجراء.`)) {
    router.delete(`/branches/${props.branch.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/branches')
      },
    })
  }
}

const goBack = () => router.visit('/branches')
const editBranch = () => router.visit(`/branches/${props.branch.id}/edit`)
const activeDirectoryTab = ref('employees')

const employeesList = computed(() => props.employees || [])
const clientsList = computed(() => props.clients || [])

function employeeStatusColor(status: string | null) {
  return status === 'active' ? 'success' : 'warning'
}

function employeeStatusLabel(status: string | null) {
  return status === 'active' ? 'نشط' : 'غير نشط'
}

function clientStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    pending: 'warning',
    prospect: 'info',
  }

  return colors[status] || 'secondary'
}

function clientStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: 'نشط',
    inactive: 'غير نشط',
    pending: 'قيد المراجعة',
    prospect: 'عميل محتمل',
  }

  return labels[status] || 'غير محدد'
}

function openEmployee(employeeId: number) {
  router.visit(`/hr/employees/${employeeId}`)
}

function openClient(clientId: number) {
  router.visit(`/clients/${clientId}`)
}
</script>

<template>
  <Head :title="`بيانات فرع ${branch.name}`" />

  <div class="show-page-layout" dir="rtl">
    <!-- Hero Header -->
    <div class="page-header-wrapper mb-8">
      <VCard class="page-header hero-card" variant="flat">
        <VCardText class="pa-8">
          <div class="d-flex align-center justify-space-between flex-wrap gap-6">
            <div class="d-flex align-center gap-5">
              <div class="header-icon-box">
                <VIcon icon="tabler-building" size="32" color="white" />
              </div>
              <div>
                <div class="d-flex align-center gap-3 mb-1">
                  <h1 class="text-h3 font-weight-bold text-white">
                    {{ branch.name }}
                  </h1>
                  <VChip :color="branch.is_active ? 'success' : 'error'" variant="flat" size="small" class="font-weight-bold">
                    {{ branch.is_active ? 'نشط' : 'غير نشط' }}
                  </VChip>
                </div>
                <p class="text-body-1 mb-0 text-white opacity-80">
                  كود الفرع: {{ branch.code }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-3">
              <VBtn
                variant="tonal"
                color="white"
                size="large"
                prepend-icon="tabler-arrow-right"
                class="header-btn"
                @click="goBack"
              >
                العودة
              </VBtn>
              <VBtn
                v-if="props.can?.edit"
                color="white"
                prepend-icon="tabler-edit"
                size="large"
                class="header-btn primary-btn-light"
                @click="editBranch"
              >
                تعديل الفرع
              </VBtn>
              <VBtn
                v-if="props.can?.delete"
                variant="tonal"
                color="white"
                icon
                size="large"
                class="header-btn rounded-lg"
                @click="deleteBranch"
              >
                <VIcon icon="tabler-trash" />
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>
    </div>

    <!-- Quick Stats Row -->
    <VRow class="mb-6 px-1">
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card stat-card" variant="flat">
          <VCardText class="pa-6 d-flex align-center gap-4">
            <div class="stat-icon-wrap bg-primary-alpha">
              <VIcon icon="tabler-users" color="primary" />
            </div>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ branch.users_count || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                عدد الموظفين
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card stat-card" variant="flat">
          <VCardText class="pa-6 d-flex align-center gap-4">
            <div class="stat-icon-wrap bg-warning-alpha">
              <VIcon icon="tabler-wallet" color="warning" />
            </div>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ branch.custodies_count || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                العهد المالية
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card stat-card" variant="flat">
          <VCardText class="pa-6 d-flex align-center gap-4">
            <div class="stat-icon-wrap bg-info-alpha">
              <VIcon icon="tabler-users-group" color="info" />
            </div>
            <div>
              <div class="text-h4 font-weight-bold">
                {{ branch.clients_count || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                عدد العملاء
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <!-- Detail Cards -->
      <VCol cols="12" md="8">
        <VCard class="glass-card mb-6" variant="flat">
          <VCardText class="pa-8">
            <div class="section-title d-flex align-center gap-2 mb-6">
              <VIcon icon="tabler-info-circle" color="primary" />
              <h2 class="text-h5 font-weight-bold">
                المعلومات الأساسية
              </h2>
            </div>

            <VRow>
              <VCol cols="12" sm="6" class="detail-item">
                <label>اسم الفرع</label>
                <div class="mt-1">
                  <BranchChip :branch-id="branch.id" :name="branch.name" />
                </div>
              </VCol>
              <VCol cols="12" sm="6" class="detail-item">
                <label>كود الفرع</label>
                <div class="mt-1">
                  <VChip color="primary" variant="tonal" size="small">
                    {{ branch.code }}
                  </VChip>
                </div>
              </VCol>
              <VCol v-if="branch.description" cols="12" class="detail-item">
                <label>الوصف</label>
                <div class="text-body-1 mt-1">
                  {{ branch.description }}
                </div>
              </VCol>
              <VCol cols="12" sm="6" class="detail-item">
                <label>تاريخ الإنشاء</label>
                <div class="text-body-1 mt-1 d-flex align-center gap-2">
                  <VIcon icon="tabler-calendar" size="18" color="medium-emphasis" />
                  {{ formatDate(branch.created_at) }}
                </div>
              </VCol>
              <VCol cols="12" sm="6" class="detail-item">
                <label>آخر تحديث</label>
                <div class="text-body-1 mt-1 d-flex align-center gap-2">
                  <VIcon icon="tabler-refresh" size="18" color="medium-emphasis" />
                  {{ formatDate(branch.updated_at) }}
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <VCard v-if="branch.notes" class="glass-card" variant="flat">
          <VCardText class="pa-8">
            <div class="section-title d-flex align-center gap-2 mb-4">
              <VIcon icon="tabler-note" color="primary" />
              <h2 class="text-h5 font-weight-bold">
                ملاحظات إضافية
              </h2>
            </div>
            <p class="text-body-1 line-height-relaxed">
              {{ branch.notes }}
            </p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <VCard class="glass-card mb-6" variant="flat">
          <VCardText class="pa-8">
            <div class="section-title d-flex align-center gap-2 mb-6">
              <VIcon icon="tabler-user-cog" color="primary" />
              <h2 class="text-h5 font-weight-bold">
                معلومات الإدارة
              </h2>
            </div>

            <div v-if="branch.manager" class="manager-profile d-flex flex-column align-center text-center p-4 bg-surface rounded-lg border mb-4">
              <VAvatar color="primary" size="64" class="mb-3">
                <VIcon icon="tabler-user" size="32" />
              </VAvatar>
              <div class="text-h6 font-weight-bold">
                {{ branch.manager.name }}
              </div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                مدير الفرع المعتمد
              </div>
              <div class="text-caption text-primary">
                {{ branch.manager.email }}
              </div>
            </div>
            <div v-else-if="branch.manager_name" class="manager-profile d-flex flex-column align-center text-center p-4 bg-surface rounded-lg border mb-4">
              <VAvatar color="secondary" variant="tonal" size="64" class="mb-3">
                <VIcon icon="tabler-user" size="32" />
              </VAvatar>
              <div class="text-h6 font-weight-bold">
                {{ branch.manager_name }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                مدير فرع (خارجي)
              </div>
            </div>
            <div v-else class="text-center pa-8 border rounded-lg border-dashed">
              <VIcon icon="tabler-user-off" size="32" color="medium-emphasis opacity-20" class="mb-2" />
              <div class="text-body-2 text-medium-emphasis">
                لم يتم تعيين مدير
              </div>
            </div>
          </VCardText>
        </VCard>

        <VCard class="glass-card" variant="flat">
          <VCardText class="pa-8">
            <div class="section-title d-flex align-center gap-2 mb-6">
              <VIcon icon="tabler-address-book" color="primary" />
              <h2 class="text-h5 font-weight-bold">
                بيانات الاتصال
              </h2>
            </div>

            <div class="d-flex flex-column gap-5">
              <div v-if="branch.address" class="contact-item d-flex gap-4">
                <VAvatar color="primary-alpha" rounded="lg" size="44">
                  <VIcon icon="tabler-map-pin" color="primary" />
                </VAvatar>
                <div>
                  <label class="text-caption text-medium-emphasis d-block mb-1">العنوان</label>
                  <span class="text-body-2 font-weight-medium">{{ branch.address }}</span>
                </div>
              </div>

              <div v-if="branch.phone" class="contact-item d-flex gap-4">
                <VAvatar color="success-alpha" rounded="lg" size="44">
                  <VIcon icon="tabler-phone" color="success" />
                </VAvatar>
                <div>
                  <label class="text-caption text-medium-emphasis d-block mb-1">الهاتف</label>
                  <a :href="`tel:${branch.phone}`" class="text-body-2 font-weight-medium decoration-none">{{ branch.phone }}</a>
                </div>
              </div>

              <div v-if="branch.email" class="contact-item d-flex gap-4">
                <VAvatar color="info-alpha" rounded="lg" size="44">
                  <VIcon icon="tabler-mail" color="info" />
                </VAvatar>
                <div>
                  <label class="text-caption text-medium-emphasis d-block mb-1">البريد الإلكتروني</label>
                  <a :href="`mailto:${branch.email}`" class="text-body-2 font-weight-medium decoration-none">{{ branch.email }}</a>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mt-2">
      <VCol cols="12">
        <VCard class="glass-card branch-directory-card" variant="flat">
          <VCardText class="pa-0">
            <div class="d-flex align-center justify-space-between flex-wrap gap-3 pa-6 pb-3">
              <div class="section-title d-flex align-center gap-2 mb-0">
                <VIcon icon="tabler-layout-grid" color="primary" />
                <h2 class="text-h5 font-weight-bold mb-0">
                  دليل الفرع
                </h2>
              </div>
            </div>

            <VTabs
              v-model="activeDirectoryTab"
              color="primary"
              class="branch-directory-tabs px-4 px-md-6"
            >
              <VTab value="employees" class="branch-directory-tab">
                <VIcon icon="tabler-users" size="18" class="me-2" />
                الموظفون
                <VChip size="x-small" color="primary" variant="tonal" class="ms-2">
                  {{ employeesList.length }}
                </VChip>
              </VTab>
              <VTab value="clients" class="branch-directory-tab">
                <VIcon icon="tabler-users-group" size="18" class="me-2" />
                العملاء
                <VChip size="x-small" color="info" variant="tonal" class="ms-2">
                  {{ clientsList.length }}
                </VChip>
              </VTab>
            </VTabs>

            <VWindow v-model="activeDirectoryTab" class="branch-directory-window">
              <VWindowItem value="employees">
                <div class="pa-6 pa-md-8 pt-4">
                  <div v-if="employeesList.length" class="entity-list">
                    <div
                      v-for="employee in employeesList"
                      :key="employee.id"
                      class="entity-row d-flex align-center justify-space-between gap-3"
                    >
                      <div class="d-flex align-center gap-3 min-w-0">
                        <VAvatar color="primary" variant="tonal" size="42">
                          <VIcon icon="tabler-user" size="20" />
                        </VAvatar>
                        <div class="min-w-0">
                          <div class="text-body-1 font-weight-medium text-truncate">
                            {{ employee.name }}
                          </div>
                          <div class="text-caption text-medium-emphasis text-truncate">
                            {{ employee.email || 'بدون بريد إلكتروني' }}
                          </div>
                        </div>
                      </div>
                      <div class="d-flex align-center gap-2">
                        <VChip :color="employeeStatusColor(employee.status)" variant="tonal" size="small">
                          {{ employeeStatusLabel(employee.status) }}
                        </VChip>
                        <VBtn size="small" variant="text" color="primary" @click="openEmployee(employee.id)">
                          عرض
                        </VBtn>
                      </div>
                    </div>
                  </div>
                  <DsEmptyState
                    v-else
                    compact
                    title="لا يوجد موظفون مرتبطون"
                    description="أضف موظفين واختر هذا الفرع من شاشة إدارة الموظفين."
                    icon="tabler-user-off"
                  />
                </div>
              </VWindowItem>

              <VWindowItem value="clients">
                <div class="pa-6 pa-md-8 pt-4">
                  <div v-if="clientsList.length" class="entity-list">
                    <div
                      v-for="client in clientsList"
                      :key="client.id"
                      class="entity-row d-flex align-center justify-space-between gap-3"
                    >
                      <div class="d-flex align-center gap-3 min-w-0">
                        <VAvatar color="info" variant="tonal" size="42">
                          <VIcon icon="tabler-briefcase" size="20" />
                        </VAvatar>
                        <div class="min-w-0">
                          <div class="text-body-1 font-weight-medium text-truncate">
                            {{ client.name }}
                          </div>
                          <div class="text-caption text-medium-emphasis text-truncate">
                            {{ client.company || client.email || 'بدون بيانات إضافية' }}
                          </div>
                        </div>
                      </div>
                      <div class="d-flex align-center gap-2">
                        <VChip :color="clientStatusColor(client.status)" variant="tonal" size="small">
                          {{ clientStatusLabel(client.status) }}
                        </VChip>
                        <VBtn size="small" variant="text" color="info" @click="openClient(client.id)">
                          عرض
                        </VBtn>
                      </div>
                    </div>
                  </div>
                  <DsEmptyState
                    v-else
                    compact
                    title="لا يوجد عملاء مرتبطون"
                    description="عند إضافة عميل واختيار هذا الفرع سيظهر هنا مباشرة."
                    icon="tabler-users-group"
                  />
                </div>
              </VWindowItem>
            </VWindow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.show-page-layout {
  padding: 1.5rem;
  background: radial-gradient(circle at top right, rgba(var(--v-theme-primary), 0.05) 0%, transparent 40%),
              radial-gradient(circle at bottom left, rgba(var(--v-theme-secondary), 0.05) 0%, transparent 40%);
  min-height: 100vh;
}

.page-header-wrapper {
  .hero-card {
    background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.8) 100%) !important;
    border-radius: 1.5rem;
    box-shadow: 0 10px 30px rgba(var(--v-theme-primary), 0.3) !important;
    position: relative;
    overflow: hidden;

    &::after {
      content: '';
      position: absolute;
      top: -50px;
      right: -50px;
      width: min(200px, 50vmin);
      height: min(200px, 50vmin);
      background: rgba(255, 255, 255, 0.1);
      border-radius: 50%;
    }
  }

  .header-icon-box {
    width: 64px;
    min-width: 48px;
    height: 64px;
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
    border-radius: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
  }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
  border-radius: 1.5rem !important;
}

.stat-icon-wrap {
  width: 48px;
  min-width: 40px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.bg-primary-alpha { background: rgba(var(--v-theme-primary), 0.1); }
.bg-warning-alpha { background: rgba(var(--v-theme-warning), 0.1); }
.bg-info-alpha { background: rgba(var(--v-theme-info), 0.1); }
.success-alpha { background: rgba(var(--v-theme-success), 0.1); }
.info-alpha { background: rgba(var(--v-theme-info), 0.1); }
.primary-alpha { background: rgba(var(--v-theme-primary), 0.1); }

.detail-item {
  label {
    display: block;
    font-size: 0.875rem;
    color: rgba(var(--v-theme-on-surface), 0.6);
    font-weight: 500;
  }
}

.header-btn {
  border-radius: 10px;
  text-transform: none;
  font-weight: 600;
}

.primary-btn-light {
  color: rgb(var(--v-theme-primary)) !important;
}

.decoration-none {
  text-decoration: none;
  color: inherit;
  &:hover {
    color: rgb(var(--v-theme-primary));
  }
}

.line-height-relaxed {
  line-height: 1.6;
}

.branch-directory-card {
  overflow: hidden;
}

.branch-directory-tabs {
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.branch-directory-tab {
  text-transform: none;
  font-weight: 700;
}

.entity-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.entity-row {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 12px;
  padding: 10px 12px;
  background: rgba(var(--v-theme-surface), 0.65);
}

.min-w-0 {
  min-width: 0;
}
</style>
