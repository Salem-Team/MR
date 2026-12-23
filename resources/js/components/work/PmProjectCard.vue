<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { PROJECT_STATUS } from '@/components/work/projectStatus'

// بطاقة مشروع تفتح صفحته بالضغط؛ الـ slot لتفاصيل إضافية
defineProps<{ project: { id: number; code: string; name: string; status: string; progress: number; late: boolean; client?: string | null } }>()
</script>

<template>
  <Link :href="`/projects/${project.id}`" class="d-block h-100 text-decoration-none">
    <VCard class="h-100" variant="outlined" hover>
      <VCardText class="d-flex flex-column gap-2 text-high-emphasis">
        <div>
          <div class="font-weight-medium text-truncate" :title="project.name">{{ project.name }}</div>
          <div class="text-body-2 text-medium-emphasis text-truncate">{{ project.code }} — {{ project.client || 'بدون عميل' }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <VChip size="small" variant="tonal" :color="PROJECT_STATUS[project.status]?.color" :prepend-icon="PROJECT_STATUS[project.status]?.icon">
            {{ PROJECT_STATUS[project.status]?.title || project.status }}
          </VChip>
          <VChip v-if="project.late" size="small" color="error" variant="tonal" prepend-icon="tabler-alert-triangle">متأخر</VChip>
        </div>
        <div class="d-flex align-center gap-2">
          <VProgressLinear :model-value="project.progress" :color="project.late ? 'error' : 'primary'" height="6" rounded :aria-label="`إنجاز ${project.name}`" />
          <bdi dir="ltr" class="text-body-2 ds-number">{{ project.progress }}%</bdi>
        </div>
        <slot />
      </VCardText>
    </VCard>
  </Link>
</template>
