<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { safeRoute } from '@/utils/route'
import { goListExport } from '@/utils/listExport'
import { useDashboardStore } from '@/stores/dashboardStore'

const props = defineProps<{
  activeProjects?: Array<{
    id: number
    name: string
    client_name: string
    progress: number
    status: string
  }>
}>()
const { t } = useI18n()
const dashboardStore = useDashboardStore()

const avgProgress = computed(() => {
  if (!props.activeProjects || props.activeProjects.length === 0)
    return 0
  return Math.round(props.activeProjects.reduce((sum, p) => sum + p.progress, 0) / props.activeProjects.length)
})

const moreList = [
  { title: t('Refresh'), value: 'refresh' },
  { title: `${t('Export')} PDF`, value: 'download_pdf' },
  { title: `${t('Export')} Excel`, value: 'download_excel' },
  { title: `${t('Export')} CSV`, value: 'download_csv' },
  { title: 'طباعة', value: 'download_print' },
  { title: t('ViewAll'), value: 'view_all' },
]

function handleMenuSelect(action: string) {
  if (action === 'refresh') {
    const start = typeof dashboardStore.startDate === 'string' ? dashboardStore.startDate.trim() : ''
    const end = typeof dashboardStore.endDate === 'string' ? dashboardStore.endDate.trim() : ''
    router.visit(safeRoute('dashboard'), {
      data: start && end ? { start, end } : undefined,
      preserveScroll: true,
      preserveState: true,
      only: ['activeProjects'],
    })
  }
  if (action === 'download_pdf')
    goListExport(safeRoute('work.projects.export'), 'pdf', {})

  if (action === 'download_excel')
    goListExport(safeRoute('work.projects.export'), 'excel', {})

  if (action === 'download_csv')
    goListExport(safeRoute('work.projects.export'), 'csv', {})

  if (action === 'download_print')
    goListExport(safeRoute('work.projects.export'), 'print', {})

  if (action === 'view_all')
    router.visit(safeRoute('work.projects.index'))
}

function getProgressColor(progress: number) {
  if (progress >= 80)
    return 'success'
  if (progress >= 50)
    return 'primary'
  if (progress >= 30)
    return 'info'
  return 'warning'
}
</script>

<template>
  <VCard class="glass-morph h-100 d-flex flex-column overflow-hidden card-hover" elevation="4">
    <VCardItem class="px-6 py-4">
      <template #prepend>
        <VAvatar color="secondary" variant="tonal" rounded="lg" size="38" class="me-3 icon-pulse">
          <VIcon icon="tabler-presentation" size="22" />
        </VAvatar>
      </template>
      <VCardTitle class="font-weight-bold letter-spacing-tight line-height-1">
        {{ t('dashboard.activeProjects') }}
      </VCardTitle>
      <VCardSubtitle class="font-weight-medium crm-muted-line">
        {{ t('dashboard.activeProjectsTitle') }} • {{ avgProgress }}% {{ t('Completed') }}
      </VCardSubtitle>
      <template #append>
        <div class="me-n2">
          <MoreBtn
            size="small"
            :menu-list="moreList"
            @select="handleMenuSelect"
          />
        </div>
      </template>
    </VCardItem>

    <VDivider />

    <VCardText class="flex-grow-1 pa-0">
      <VList
        v-if="props.activeProjects && props.activeProjects.length > 0"
        class="card-list-enhanced pa-0"
      >
        <VListItem
          v-for="project in props.activeProjects"
          :key="project.id"
          class="project-item px-6 py-4 transition-all"
          @click="router.visit(`/work/projects/${project.id}`)"
        >
          <template #prepend>
            <VAvatar
              size="44"
              rounded="lg"
              class="me-4 elevation-2 avatar-glow"
              color="secondary"
              variant="tonal"
            >
              <VIcon icon="tabler-briefcase" size="22" />
            </VAvatar>
          </template>

          <VListItemTitle class="font-weight-black text-body-1 mb-1 item-title">
            {{ project.name }}
          </VListItemTitle>
          <VListItemSubtitle class="text-caption font-weight-medium crm-muted-line">
            {{ project.client_name }}
          </VListItemSubtitle>

          <template #append>
            <div class="d-flex flex-column align-end gap-1 crm-active-project-append">
              <div class="d-flex align-center justify-space-between w-100 mb-1">
                <span class="text-caption font-weight-black" :class="`text-${getProgressColor(project.progress)}`">{{ project.progress }}%</span>
              </div>
              <VProgressLinear
                :model-value="project.progress"
                :color="getProgressColor(project.progress)"
                height="8"
                rounded
                class="project-progress-bar rounded-pill"
              />
            </div>
          </template>
        </VListItem>
      </VList>

      <div
        v-else
        class="text-center py-12 d-flex flex-column align-center justify-center crm-empty-hint"
      >
        <VIcon icon="tabler-presentation-off" size="48" class="mb-3" />
        <p class="text-body-2 mb-0">
          {{ t('dashboard.noProjects') }}
        </p>
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.glass-morph {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(16px) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1) !important;
  border-radius: 24px !important;
  transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.card-hover:hover {
  transform: translateY(-6px);
  box-shadow: 0 15px 30px rgba(0, 0, 0, 0.25) !important;
  border-color: rgba(var(--v-theme-secondary), 0.3) !important;
}

.icon-pulse {
  transition: all 0.3s ease;
  .card-hover:hover & {
    transform: scale(1.1);
    background: rgba(var(--v-theme-secondary), 0.2) !important;
  }
}

.avatar-glow {
  position: relative;
  &::after {
    content: '';
    position: absolute;
    inset: -2px;
    border-radius: inherit;
    background: inherit;
    opacity: 0.15;
    z-index: -1;
    transition: all 0.3s ease;
  }
}

.letter-spacing-tight {
  letter-spacing: -0.05em;
}

.line-height-1 {
  line-height: 1 !important;
}

.card-list-enhanced {
  background: transparent !important;

  .project-item {
    border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.08);
    cursor: pointer;

    &:last-child {
      border-bottom: none;
    }

    .item-title {
      transition: all 0.3s ease;
    }

    &:hover {
      background-color: rgba(var(--v-theme-secondary), 0.04) !important;
      transform: translateX(6px);

      .item-title {
        color: rgb(var(--v-theme-secondary)) !important;
      }

      .avatar-glow::after {
        inset: -6px;
        opacity: 0.3;
      }
    }
  }
}

.project-progress-bar {
  background: rgba(var(--v-theme-on-surface), 0.08);
  box-shadow: inset 0 1px 2px rgba(0,0,0,0.1);
}

:deep(.v-list-item__append) {
  margin-inline-start: 16px !important;
}

.crm-active-project-append {
  min-width: min(120px, 100%);
}

/* تباين WCAG على سطوح داكنة — بدل opacity على لون أساس خاطئ */
.crm-muted-line {
  color: rgba(var(--v-theme-on-surface), 0.78) !important;
  opacity: 1 !important;
}

.crm-empty-hint {
  color: rgba(var(--v-theme-on-surface), 0.76);

  .v-icon {
    color: rgba(var(--v-theme-on-surface), 0.55);
  }
}
</style>
