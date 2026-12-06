<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  designation: {
    id: number
    name: string
    name_ar: string | null
    description: string | null
    level: string
    parent: { id: number; name: string; name_ar: string | null; level: string } | null
    children: Array<{
      id: number
      name: string
      name_ar: string | null
      level: string
      employees_count: number
      is_active: boolean
    }>
    min_salary: number | null
    max_salary: number | null
    is_active: boolean
    employees_count: number
    created_at: string
  }
  levelOrder: string[]
}>()

const { t, locale } = useI18n()

function getLevelLabel(level: string) {
  const labels: Record<string, string> = {
    junior: 'مبتدئ (Junior)',
    mid: 'متوسط (Mid)',
    senior: 'كبير (Senior)',
    lead: 'قائد (Lead)',
    manager: 'مدير (Manager)',
    director: 'مدير عام (Director)',
    executive: 'تنفيذي (Executive)',
  }
  return labels[level] || level
}

function getLevelColor(level: string) {
  const colors: Record<string, string> = {
    junior: 'secondary',
    mid: 'info',
    senior: 'primary',
    lead: 'success',
    manager: 'warning',
    director: 'error',
    executive: 'primary',
  }
  return colors[level] || 'secondary'
}

const levelIndex = (level: string) => props.levelOrder?.indexOf(level) ?? -1
</script>

<template>
  <Head :title="designation.name_ar || designation.name" />

  <div class="enterprise-dashboard" dir="rtl">
    <!-- Profile Hero Header -->
    <div class="dashboard-hero mb-8">
      <div class="hero-content d-flex align-center justify-space-between flex-wrap gap-6">
        <div class="d-flex align-center gap-6">
          <div class="brand-logo profile-avatar">
            <VAvatar size="80" color="primary" variant="tonal" class="elevation-4">
              <VIcon icon="tabler-briefcase" size="40" />
            </VAvatar>
          </div>
          <div class="greeting-zone">
            <div class="d-flex align-center gap-3 mb-1">
              <h1 class="text-h3 font-weight-bold letter-spacing-tight mb-0">
                {{ designation.name_ar || designation.name }}
              </h1>
              <VChip
                :color="designation.is_active ? 'success' : 'error'"
                size="small"
                variant="tonal"
                class="px-4 font-weight-medium"
              >
                {{ designation.is_active ? t('hr.employees.status.active') : t('hr.employees.status.inactive') }}
              </VChip>
            </div>
            <div class="d-flex align-center gap-4 flex-wrap">
              <div class="d-flex align-center gap-2 opacity-80">
                <VIcon icon="tabler-align-justify" size="18" color="primary" />
                <span class="text-h6 font-weight-medium">{{ getLevelLabel(designation.level) }}</span>
              </div>
              <div class="d-flex align-center gap-4">
                <div class="d-flex align-center gap-2 opacity-80">
                  <VIcon icon="tabler-users" size="18" color="secondary" />
                  <span class="text-body-1">{{ designation.employees_count ?? 0 }} {{ t('hr.employees.currentEmployee') }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="quick-access d-flex gap-3">
          <VBtn
            variant="tonal"
            color="secondary"
            size="large"
            class="glass-btn-compact"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit('/hr/designations')"
          >
            {{ t('Back') }}
          </VBtn>
          <VBtn
            color="primary"
            prepend-icon="tabler-edit"
            size="large"
            class="elevation-8"
            @click="router.visit(`/hr/designations/${designation.id}/edit`)"
          >
            {{ t('hr.designations.editTitle') }}
          </VBtn>
        </div>
      </div>
    </div>

    <VRow>
      <VCol cols="12" md="8">
        <!-- Hierarchy & Details Card -->
        <VCard class="glass-morph mb-6 overflow-hidden" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-binary-tree" color="primary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.designations.jobGradeHierarchy') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <!-- Level Progression UI -->
            <div class="level-progression mb-8 p-4 rounded-xl bg-surface-variant-opacity">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-4 ps-2">{{ t('hr.designations.jobGradeSequence') }}</span>
              <div class="d-flex align-center gap-2 flex-wrap justify-space-between ps-2">
                <template v-for="(lev, idx) in (levelOrder || ['junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive'])" :key="lev">
                  <div class="level-step d-flex align-center gap-2">
                    <VChip
                      :color="getLevelColor(lev)"
                      :variant="designation.level === lev ? 'flat' : 'tonal'"
                      size="small"
                      class="font-weight-bold px-3"
                      :class="{ 'elevation-4 scale-110': designation.level === lev }"
                    >
                      {{ getLevelLabel(lev) }}
                    </VChip>
                    <VIcon
                      v-if="idx < (levelOrder?.length || 7) - 1"
                      icon="tabler-chevron-left"
                      size="16"
                      class="opacity-30"
                    />
                  </div>
                </template>
              </div>
            </div>

            <VRow>
              <VCol cols="12" sm="6">
                <div class="info-item mb-6">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.designations.parentDesignation') }}</span>
                  <div class="mt-1">
                    <template v-if="designation.parent">
                      <VBtn variant="text" color="primary" class="ps-0 font-weight-bold text-h6" @click="router.visit(`/hr/designations/${designation.parent.id}`)">
                        <VIcon icon="tabler-corner-down-left" class="me-2" />
                        {{ designation.parent.name_ar || designation.parent.name }}
                      </VBtn>
                    </template>
                    <span v-else class="text-h6 text-medium-emphasis">{{ t('hr.designations.noParent') }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item mb-6">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.designations.salaryRange') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-cash" size="20" color="success" />
                    <span v-if="designation.min_salary || designation.max_salary" class="text-h6 font-weight-bold">
                      {{ designation.min_salary ?? '...' }} - {{ designation.max_salary ?? '...' }} {{ t('Currency.EGP') }}
                    </span>
                    <span v-else class="text-h6 text-medium-emphasis">{{ t('filters.all') }}</span>
                  </div>
                </div>
              </VCol>
            </VRow>

            <div class="info-item">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-2">{{ t('hr.designations.descriptionAndTasks') }}</span>
              <p class="text-h6 font-weight-regular line-height-relaxed mb-0">
                {{ designation.description || t('hr.designations.noDescription') }}
              </p>
            </div>
          </VCardText>
        </VCard>

        <!-- Sub-Designations Card -->
        <VCard class="glass-morph mb-6 overflow-hidden" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-topology-complex" color="secondary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.designations.subDesignations') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-0">
            <VList v-if="designation.children?.length" class="bg-transparent pa-0">
              <VListItem
                v-for="sub in designation.children"
                :key="sub.id"
                class="px-6 py-4 designation-child-item"
                @click="router.visit(`/hr/designations/${sub.id}`)"
              >
                <template #prepend>
                  <VAvatar size="44" color="secondary" variant="tonal" class="me-4 elevation-2">
                    <VIcon icon="tabler-briefcase" size="22" />
                  </VAvatar>
                </template>
                <VListItemTitle class="text-h6 font-weight-bold mb-1">
                  {{ sub.name_ar || sub.name }}
                </VListItemTitle>
                <VListItemSubtitle>
                  <div class="d-flex align-center gap-3">
                    <VChip :color="getLevelColor(sub.level)" size="x-small" variant="tonal">
                      {{ getLevelLabel(sub.level) }}
                    </VChip>
                    <span class="text-caption opacity-70 d-flex align-center gap-1">
                      <VIcon icon="tabler-users" size="14" />
                      {{ sub.employees_count }} موظف
                    </span>
                  </div>
                </VListItemSubtitle>
                <template #append>
                  <VBtn icon variant="text" size="small" color="primary">
                    <VIcon icon="tabler-chevron-left" />
                  </VBtn>
                </template>
              </VListItem>
            </VList>
            <div v-else class="pa-8 text-center text-medium-emphasis opacity-60">
              <VIcon icon="tabler-topology-star" size="48" class="mb-2" />
              <p class="text-body-1 mb-0">
                {{ t('hr.designations.noSubDesignations') }}
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <!-- Sidebar Stats -->
        <VCard class="glass-morph sticky-top" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-chart-dots" color="info" class="opacity-70" />
            <span class="font-weight-bold">{{ t('Overview') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="d-flex flex-column gap-6">
              <div class="stat-block p-4 rounded-xl d-flex align-center justify-space-between stat-highlight-bg">
                <div>
                  <span class="text-caption font-weight-bold opacity-70 d-block">{{ t('hr.employees.totalEmployees') }}</span>
                  <span class="text-h4 font-weight-bold">{{ designation.employees_count ?? 0 }}</span>
                </div>
                <VAvatar color="primary" variant="tonal" size="48" class="elevation-2">
                  <VIcon icon="tabler-users-group" size="24" />
                </VAvatar>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('CreatedAt') }}</span>
                <div class="d-flex align-center gap-3">
                  <VIcon icon="tabler-calendar" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">
                    {{ formatDate(designation.created_at) }}
                  </span>
                </div>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.designations.designationId') }}</span>
                <div class="d-flex align-center gap-3">
                  <VIcon icon="tabler-hash" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium text-family-monospace">DES-{{ designation.id.toString().padStart(4, '0') }}</span>
                </div>
              </div>

              <VBtn block variant="tonal" color="primary" size="large" prepend-icon="tabler-search" class="mt-4" @click="router.visit(`/hr/employees?designation_id=${designation.id}`)">
                {{ t('hr.employees.viewEmployees') }}
              </VBtn>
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

  .dashboard-hero {
    background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.15) 0%, rgba(var(--v-theme-surface), 0.05) 100%);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 24px;
    padding: 32px;
    position: relative;
    overflow: hidden;

    &::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -10%;
      width: min(400px, 90vmin);
      height: min(400px, 90vmin);
      max-width: 100%;
      background: radial-gradient(circle, rgba(var(--v-theme-primary), 0.1) 0%, transparent 70%);
      pointer-events: none;
    }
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

  .glass-btn-compact {
    backdrop-filter: blur(4px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.05);
  }

  .bg-surface-variant-opacity {
    background: rgba(var(--v-theme-on-surface), 0.04);
  }

  .stat-highlight-bg {
    background: linear-gradient(to right, rgba(var(--v-theme-primary), 0.08), transparent);
  }

  .designation-child-item {
    cursor: pointer;
    transition: all 0.2s ease;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.05);

    &:last-child {
      border-bottom: none;
    }

    &:hover {
      background: rgba(var(--v-theme-primary), 0.04);
      transform: scale(0.998);
    }
  }

  .line-height-relaxed {
    line-height: 1.7;
  }

  .scale-110 {
    transform: scale(1.1);
  }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
    .dashboard-hero { padding: 24px; }
    .sticky-top { position: static; }
  }
}
</style>
