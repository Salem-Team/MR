<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'
import { useBranding } from '@/composables/useBranding'

const props = defineProps<{
  department: {
    id: number
    name: string
    code: string
    description: string | null
    color: string | null
    icon: string | null
    is_active: boolean
    users_count: number
    created_at: string
    updated_at: string
  }
}>()

const { t, locale } = useI18n()
const { primaryColor } = useBranding()

const getStatusColor = (active: boolean) => active ? 'success' : 'error'
const getStatusLabel = (active: boolean) => active ? t('hr.employees.status.active') : t('hr.employees.status.inactive')
</script>

<template>
  <Head :title="department.name" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      variant="gradient"
      class="mb-8 hr-dept-show-header"
      :title="department.name"
      :icon="department.icon || 'tabler-building'"
    >
      <template #title-append>
        <VChip
          :color="getStatusColor(department.is_active)"
          size="small"
          variant="tonal"
          class="px-4 font-weight-medium hr-dept-show-chip"
        >
          {{ getStatusLabel(department.is_active) }}
        </VChip>
      </template>
      <template #after>
        <div class="d-flex align-center gap-4 flex-wrap hr-dept-show-meta">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-hash" size="18" class="hr-dept-show-meta-icon" />
            <span class="text-h6 font-weight-medium">{{ department.code }}</span>
          </div>
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-users" size="18" class="hr-dept-show-meta-icon" />
            <span class="text-body-1">{{ department.users_count }} {{ t('hr.employees.employeeSingular') }}</span>
          </div>
        </div>
      </template>
      <template #actions>
        <div class="d-flex flex-wrap gap-3">
          <VBtn
            variant="flat"
            size="large"
            class="hr-dept-show-glass"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit('/hr/departments')"
          >
            {{ t('Back') }}
          </VBtn>
          <VBtn
            color="primary"
            prepend-icon="tabler-edit"
            size="large"
            class="hr-dept-show-primary"
            @click="router.visit(`/hr/departments/${department.id}/edit`)"
          >
            {{ t('hr.departments.editTitle') }}
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <VRow>
      <VCol cols="12" md="8">
        <!-- Main Info Card -->
        <VCard class="glass-morph mb-6 overflow-hidden" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-info-circle" color="primary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.departments.details') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="info-item mb-8">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-2">{{ t('Description') }}</span>
              <p class="text-h6 font-weight-regular line-height-relaxed">
                {{ department.description || t('hr.departments.noDescription') }}
              </p>
            </div>

            <VRow>
              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.departments.foundedDate') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-calendar-time" size="20" color="info" />
                    <span class="text-h6">{{ formatDate(department.created_at) }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.departments.identityColor') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <div
                      class="color-swatch-md elevation-2"
                      :style="{ backgroundColor: department.color || primaryColor }"
                    />
                    <span class="text-h6 font-family-monospace">{{ department.color || 'Default' }}</span>
                  </div>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <!-- Quick Stats / Sidebar Info -->
        <VCard class="glass-morph sticky-top" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-chart-pie" color="secondary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('QuickStats') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="d-flex flex-column gap-6">
              <div class="stat-block p-4 rounded-xl bg-primary-lighten-5 d-flex align-center justify-space-between">
                <div>
                  <span class="text-caption font-weight-bold opacity-70 d-block">{{ t('hr.employees.totalEmployees') }}</span>
                  <span class="text-h4 font-weight-bold">{{ department.users_count }}</span>
                </div>
                <VAvatar color="primary" variant="tonal" size="48">
                  <VIcon icon="tabler-users-group" size="24" />
                </VAvatar>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('LastUpdate') }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-history" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">
                    {{ formatDate(department.updated_at) }}
                  </span>
                </div>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('SystemID') }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-database" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">#{{ department.id }}</span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  :deep(.hr-dept-show-header .hr-dept-show-meta) {
    color: rgba(255, 255, 255, 0.92);
  }

  :deep(.hr-dept-show-header .hr-dept-show-meta-icon) {
    color: rgba(255, 255, 255, 0.88) !important;
  }

  :deep(.hr-dept-show-header .hr-dept-show-glass) {
    background: rgba(255, 255, 255, 0.18) !important;
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #fff !important;
    font-weight: 600;
  }

  :deep(.hr-dept-show-header .hr-dept-show-primary) {
    background: rgba(255, 255, 255, 0.95) !important;
    color: rgb(var(--v-theme-primary)) !important;
    font-weight: 700;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  }

  .glass-morph {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    border-radius: 20px !important;
  }

  .sticky-top {
    position: sticky;
    top: 24px;
  }

  .letter-spacing-tight {
    letter-spacing: -0.025em;
  }

  .info-item {
    transition: transform 0.2s ease;
    &:hover {
      transform: translateX(-4px);
    }
  }

  .line-height-relaxed {
    line-height: 1.6;
  }

  .bg-primary-lighten-5 {
    background: rgba(var(--v-theme-primary), 0.05);
  }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;

    .sticky-top {
      position: static;
    }
  }
}
</style>
