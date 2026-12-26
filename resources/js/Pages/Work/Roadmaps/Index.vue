<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { formatDate } from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import DsTableCard from '@/components/DsTableCard.vue'

const props = defineProps<{
  roadmaps: any
  projects: Array<{ id: number; name: string; code: string }>
  filters: {
    type?: string
    project_id?: number | string
    status?: string
  }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

definePage({
  meta: {
    layout: 'default',
  },
})

const headers = [
  { title: 'الاسم', key: 'name' },
  { title: 'النوع', key: 'type' },
  { title: 'المشروع', key: 'project' },
  { title: 'الحالة', key: 'status' },
  { title: 'التقدم', key: 'progress' },
  { title: 'تاريخ البدء', key: 'start_date' },
  { title: 'تاريخ الانتهاء', key: 'end_date' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const selectedType = ref<string>(props.filters?.type ?? '')
const selectedProject = ref<number | string>(props.filters?.project_id ?? '')
const selectedStatus = ref<string>(props.filters?.status ?? '')
const itemsPerPage = ref(props.roadmaps?.per_page ?? 15)
const page = ref(props.roadmaps?.current_page ? props.roadmaps.current_page - 1 : 0)

watch(() => props.roadmaps?.current_page, (newPage) => {
  if (newPage != null)
    page.value = newPage - 1
})
watch(() => props.roadmaps?.per_page, (newPerPage) => {
  if (newPerPage != null)
    itemsPerPage.value = newPerPage
})

function refresh(opts?: { page?: number; per_page?: number }) {
  const p = opts?.page ?? page.value + 1
  const per = opts?.per_page ?? itemsPerPage.value
  router.get('/work/roadmap', {
    type: selectedType.value || undefined,
    project_id: selectedProject.value || undefined,
    status: selectedStatus.value || undefined,
    page: p,
    per_page: per,
  }, { preserveState: true, preserveScroll: true })
}

const refreshFilters = useDebounceFn(() => refresh({ page: 1 }), 400)

watch([selectedType, selectedProject, selectedStatus], () => {
  refreshFilters()
})

const roadmapsList = computed(() => props.roadmaps?.data ?? [])
const totalRoadmaps = computed(() => props.roadmaps?.total ?? 0)

const roadmapTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalRoadmaps.value / per))
})

function goToRoadmapPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  refresh({ page: oneBased, per_page: itemsPerPage.value })
}

function updateOptions(options: any) {
  const newPage = options.page != null ? options.page : page.value + 1
  const newPerPage = options.itemsPerPage ?? itemsPerPage.value
  if (newPage === page.value + 1 && newPerPage === itemsPerPage.value)
    return
  page.value = newPage - 1
  itemsPerPage.value = newPerPage
  refresh({ page: newPage, per_page: newPerPage })
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'info',
    active: 'primary',
    completed: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    active: 'نشط',
    completed: 'مكتمل',
    cancelled: 'ملغي',
  }
  return labels[status] || 'غير محدد'
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'نشط', value: 'active' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

const projectOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...props.projects.map(p => ({ title: `${p.name} (${p.code})`, value: p.id })),
])

const typeOptions = [
  { title: 'الكل', value: '' },
  { title: 'شركة', value: 'company' },
  { title: 'مشروع', value: 'project' },
]

async function deleteRoadmap(roadmapId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الخارطة الزمنية؟ لا يمكن التراجع عن هذا الإجراء.')) {
    router.delete(`/work/roadmap/${roadmapId}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

const hasRoadmapFilters = computed(() =>
  !!(selectedType.value || selectedProject.value || selectedStatus.value),
)

function resetRoadmapFilters() {
  selectedType.value = ''
  selectedProject.value = ''
  selectedStatus.value = ''
  page.value = 0
  refresh({ page: 1 })
}

const emptyRoadmapsDescription = computed(() =>
  hasRoadmapFilters.value
    ? 'لم نجد خرائط زمنية تطابق النوع أو المشروع أو الحالة. جرّب مسح الفلاتر.'
    : 'أنشئ خارطة لشركتك أو لمشروع محدد، ثم أضف مراحل ومهاماً — التقدّم يُحدَّث تلقائياً من حالات المهام.',
)

const filterChips = computed(() => [
  selectedType.value && { label: `النوع: ${typeOptions.find(i => i.value === selectedType.value)?.title ?? selectedType.value}`, clear: () => { selectedType.value = '' } },
  selectedProject.value && { label: `المشروع: ${projectOptions.value.find(i => i.value === selectedProject.value)?.title ?? selectedProject.value}`, clear: () => { selectedProject.value = '' } },
  selectedStatus.value && { label: `الحالة: ${statusOptions.find(i => i.value === selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = '' } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="الخرائط الزمنية" />

  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="الخرائط الزمنية"
        icon="tabler-map-2"
      >
        <template #actions>
          <VBtn
            v-if="hasPermission('work.roadmap.create')"
            color="white"
            class="header-btn primary-btn-light flex-shrink-0"
            prepend-icon="tabler-plus"
            @click="router.visit('/work/roadmap/create')"
          >
            إضافة خارطة زمنية
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <!-- Filters -->
    <DsTableCard
      title="الخرائط الزمنية"
      class="glass-card"
      :chips="filterChips"
      @reset="resetRoadmapFilters"
      body-class="pa-0"
    >
      <template #tools>
        <span class="text-body-2 text-medium-emphasis roadmap-index-count">
          إجمالي <strong>{{ totalRoadmaps }}</strong> خارطة
        </span>
      </template>
      <template #filters>
        <AppSelect
          v-model="selectedType"
          :items="typeOptions"
          placeholder="النوع"
          density="comfortable"
          class="filter-field-120-160"
        />
        <AppSelect
          v-model="selectedProject"
          :items="projectOptions"
          placeholder="المشروع"
          density="comfortable"
          clearable
          class="filter-field-180-220"
        />
        <AppSelect
          v-model="selectedStatus"
          :items="statusOptions"
          placeholder="الحالة"
          density="comfortable"
          class="filter-field-120-160"
        />
      </template>
      <div
        v-if="showMobileCards"
        class="pa-3"
      >
        <template v-if="roadmapsList.length">
          <VCard
            v-for="item in roadmapsList"
            :key="item.id"
            variant="outlined"
            class="roadmap-mobile-card mb-3"
            elevation="0"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-2 mb-2">
                <span class="font-weight-bold text-body-1">{{ item.name }}</span>
                <VChip
                  :color="getStatusColor(item.status)"
                  size="small"
                  variant="tonal"
                >
                  {{ getStatusLabel(item.status) }}
                </VChip>
              </div>
              <div class="d-flex flex-wrap gap-2 mb-2">
                <VChip size="small" variant="tonal">
                  {{ item.type === 'company' ? 'شركة' : 'مشروع' }}
                </VChip>
              </div>
              <div class="text-body-2 text-medium-emphasis mb-3">
                {{ item.project?.name ?? '—' }}
              </div>
              <div class="d-flex align-center gap-2 mb-3">
                <VProgressLinear
                  :model-value="item.progress"
                  color="primary"
                  height="8"
                  rounded
                  class="flex-grow-1 roadmap-progress-bar-mobile"
                />
                <span class="text-body-2">{{ item.progress }}%</span>
              </div>
              <div class="text-caption text-medium-emphasis mb-3">
                {{ formatDate(item.start_date) }} — {{ formatDate(item.end_date) }}
              </div>
              <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-eye"
                  @click="router.visit(`/work/roadmap/${item.id}`)"
                >
                  عرض
                </VBtn>
                <VBtn
                  color="info"
                  v-if="hasPermission('work.roadmap.edit')"
                  size="small"
                  variant="tonal"
                  prepend-icon="tabler-edit"
                  @click="router.visit(`/work/roadmap/${item.id}/edit`)"
                >
                  تعديل
                </VBtn>
                <VBtn
                  v-if="hasPermission('work.roadmap.delete')"
                  size="small"
                  variant="tonal"
                  color="error"
                  prepend-icon="tabler-trash"
                  @click="deleteRoadmap(item.id)"
                >
                  حذف
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </template>
        <DsEmptyState
          v-else
          compact
          title="لا توجد خرائط زمنية"
          :description="emptyRoadmapsDescription"
          icon="tabler-map-route"
        >
          <VBtn
            v-if="hasRoadmapFilters"
            variant="tonal"
            color="secondary"
            @click="resetRoadmapFilters"
          >
            إعادة تعيين الفلاتر
          </VBtn>
          <VBtn
            v-else-if="hasPermission('work.roadmap.create')"
            color="primary"
            prepend-icon="tabler-plus"
            @click="router.visit('/work/roadmap/create')"
          >
            إضافة خارطة
          </VBtn>
        </DsEmptyState>
        <div
          v-if="roadmapsList.length && roadmapTotalPages > 1"
          class="d-flex justify-center pt-2"
        >
          <CrmPagination
            :model-value="page + 1"
            :length="roadmapTotalPages"
            @update:model-value="goToRoadmapPage"
          />
        </div>
      </div>

      <VDataTableServer
        v-else
        v-model:items-per-page="itemsPerPage"
        :page="page + 1" @update:page="(v: number) => page = v - 1"
        :headers="headers"
        :items="roadmapsList"
        :items-length="totalRoadmaps"
        item-value="id"
        :items-per-page-options="[5, 10, 15, 25, 50]"
        class="roadmap-table"
        @update:options="updateOptions"
      >
        <template #item.name="{ item }">
          <span class="font-weight-medium text-body-1">{{ item.name }}</span>
        </template>

        <template #item.type="{ item }">
          <VChip size="small" variant="tonal">
            {{ item.type === 'company' ? 'شركة' : 'مشروع' }}
          </VChip>
        </template>

        <template #item.project="{ item }">
          <span class="text-body-2">{{ item.project?.name ?? '—' }}</span>
        </template>

        <template #item.status="{ item }">
          <VChip :color="getStatusColor(item.status)" size="small" variant="tonal">
            {{ getStatusLabel(item.status) }}
          </VChip>
        </template>

        <template #item.progress="{ item }">
          <div class="d-flex align-center gap-2">
            <VProgressLinear
              :model-value="item.progress"
              color="primary"
              height="8"
              rounded
              class="roadmap-progress-bar"
            />
            <span class="text-body-2">{{ item.progress }}%</span>
          </div>
        </template>

        <template #item.start_date="{ item }">
          <span class="text-body-2">{{ formatDate(item.start_date) }}</span>
        </template>

        <template #item.end_date="{ item }">
          <span class="text-body-2">{{ formatDate(item.end_date) }}</span>
        </template>

        <template #item.actions="{ item }">
          <div class="d-flex gap-1">
            <VBtn
              class="rounded-lg"
              icon
              size="small"
              variant="tonal"
              color="primary"
              @click="router.visit(`/work/roadmap/${item.id}`)"
            >
              <VIcon size="20" icon="tabler-eye" />
            </VBtn>
            <VBtn
              class="rounded-lg"
              color="info"
              v-if="hasPermission('work.roadmap.edit')"
              icon
              size="small"
              variant="tonal"
              @click="router.visit(`/work/roadmap/${item.id}/edit`)"
            >
              <VIcon size="20" icon="tabler-edit" />
            </VBtn>
            <VBtn
              class="rounded-lg"
              v-if="hasPermission('work.roadmap.delete')"
              icon
              size="small"
              variant="tonal"
              color="error"
              @click="deleteRoadmap(item.id)"
            >
              <VIcon size="20" icon="tabler-trash" />
            </VBtn>
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد خرائط زمنية"
            :description="emptyRoadmapsDescription"
            icon="tabler-map-route"
          >
            <VBtn
              v-if="hasRoadmapFilters"
              variant="tonal"
              color="secondary"
              @click="resetRoadmapFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
          <VBtn
            v-else-if="hasPermission('work.roadmap.create')"
            color="primary"
            size="large"
            prepend-icon="tabler-plus"
            @click="router.visit('/work/roadmap/create')"
          >
            إضافة خارطة زمنية
          </VBtn>
          </DsEmptyState>
        </template>
      </VDataTableServer>
    </DsTableCard>
  </div>
</template>

<style scoped lang="scss">
.primary-btn-light {
  color: rgb(var(--v-theme-primary)) !important;
}

.roadmap-progress-bar {
  min-width: 60px;
  max-width: 100px;
}

.roadmap-progress-bar-mobile {
  min-width: min(120px, 40vw);
  max-width: 100%;
}

.roadmap-mobile-card {
  border-radius: 12px;
}

.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.roadmap-table {
  :deep(thead th) {
    font-weight: 700;
    text-transform: none;
  }
  :deep(tbody td) {
    vertical-align: middle;
  }
}
</style>
