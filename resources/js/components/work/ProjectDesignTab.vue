<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

interface DesignFile { id: number; name: string; size: string; view_url: string; download_url?: string }

export interface DesignStage {
  type: string
  label: string
  status: string | null
  effective_status: string
  assignee_id: number | null
  assignee: string | null
  due_date: string | null
  files: DesignFile[]
  client_files: DesignFile[]
}

const props = defineProps<{
  projectId: number
  stages: DesignStage[]
  users: Array<{ id: number; name: string }>
  canEdit: boolean
}>()

const { showConfirmDelete } = useDialog()

const statuses: Record<string, { title: string; color: string }> = {
  not_started: { title: 'لسه', color: 'secondary' },
  in_progress: { title: 'شغال', color: 'warning' },
  done: { title: 'خلص', color: 'success' },
}
const statusItems = Object.entries(statuses).map(([value, s]) => ({ value, title: s.title }))

const userItems = computed(() => props.users.map(u => ({ value: u.id, title: u.name })))

const forms = reactive<Record<string, { status: string | null; assignee_id: number | null; due_date: string | null }>>({})
const errors = reactive<Record<string, string>>({})
const busy = ref('')

// تُعاد المزامنة للبطاقة المحفوظة فقط حتى لا تضيع تعديلات بطاقة أخرى
function sync(stage: DesignStage) {
  forms[stage.type] = { status: stage.status, assignee_id: stage.assignee_id, due_date: stage.due_date }
}
props.stages.forEach(sync)
watch(() => props.projectId, () => props.stages.forEach(sync))

const options = (type: string) => ({
  preserveScroll: true,
  preserveState: true,
  onStart: () => {
    busy.value = type
    errors[type] = ''
  },
  onError: (e: Record<string, string>) => { errors[type] = Object.values(e)[0] ?? '' },
  onFinish: () => { busy.value = '' },
})

function save(stage: DesignStage) {
  router.put(`/projects/${props.projectId}/design/${stage.type}`, { ...forms[stage.type] }, options(stage.type))
}

const pick = (event: MouseEvent) => ((event.currentTarget as HTMLElement).nextElementSibling as HTMLInputElement).click()

function upload(stage: DesignStage, event: Event) {
  const input = event.target as HTMLInputElement
  const files = [...(input.files ?? [])]
  input.value = ''
  if (files.length)
    router.post(`/projects/${props.projectId}/design/${stage.type}/files`, { files }, { ...options(stage.type), forceFormData: true })
}

async function remove(stage: DesignStage, file: DesignFile) {
  if (await showConfirmDelete(`حذف «${file.name}»؟`))
    router.delete(`/projects/${props.projectId}/attachments/${file.id}`, options(stage.type))
}
</script>

<template>
  <VRow>
    <VCol v-for="stage in stages" :key="stage.type" cols="12" md="6">
      <VCard class="project-surface-card h-100" variant="flat" elevation="0">
        <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2 pa-4">
          {{ stage.label }}
          <VChip size="small" variant="tonal" :color="statuses[stage.effective_status].color">
            {{ statuses[stage.effective_status].title }}
          </VChip>
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VRow v-if="canEdit" dense>
            <VCol cols="12" sm="6">
              <AppSelect v-model="forms[stage.type].status" :items="statusItems" label="الحالة" :placeholder="statuses[stage.effective_status].title" clearable />
            </VCol>
            <VCol cols="12" sm="6">
              <AppAutocomplete v-model="forms[stage.type].assignee_id" :items="userItems" label="المسؤول" clearable />
            </VCol>
            <VCol cols="12">
              <AppDateTimePicker v-model="forms[stage.type].due_date" label="تاريخ التسليم" clearable />
            </VCol>
            <VCol cols="12" class="d-flex flex-wrap gap-2">
              <VBtn size="small" :loading="busy === stage.type" @click="save(stage)">
                حفظ
              </VBtn>
              <VBtn size="small" variant="tonal" prepend-icon="tabler-upload" :disabled="busy === stage.type" @click="pick">
                رفع ملفات
              </VBtn>
              <input
                type="file"
                multiple
                hidden
                accept=".pdf,.doc,.docx,.xls,.xlsx,image/jpeg,image/png,image/gif,image/webp"
                @change="upload(stage, $event)"
              >
            </VCol>
          </VRow>
          <div v-else class="d-flex flex-wrap gap-4 text-body-2">
            <span>المسؤول: {{ stage.assignee || '—' }}</span>
            <span>تاريخ التسليم: {{ stage.due_date ? formatDate(stage.due_date) : '—' }}</span>
          </div>

          <VAlert v-if="errors[stage.type]" type="error" variant="tonal" density="compact" class="mt-3">
            {{ errors[stage.type] }}
          </VAlert>

          <VList v-if="stage.files.length || stage.client_files.length" class="bg-transparent mt-2" density="compact">
            <VListItem v-for="file in stage.files" :key="file.id" class="px-0" :title="file.name" :subtitle="file.size">
              <template #append>
                <VBtn size="small" variant="text" icon="tabler-eye" :href="file.view_url" target="_blank" rel="noopener" title="عرض" aria-label="عرض" />
                <VBtn size="small" variant="text" icon="tabler-download" :href="file.download_url" title="تحميل" aria-label="تحميل" />
                <VBtn v-if="canEdit" size="small" variant="text" color="error" icon="tabler-trash" title="حذف" aria-label="حذف" @click="remove(stage, file)" />
              </template>
            </VListItem>
            <VListItem v-for="file in stage.client_files" :key="`c${file.id}`" class="px-0" :title="file.name" :subtitle="`من ملف العميل · ${file.size}`">
              <template #append>
                <VBtn size="small" variant="text" icon="tabler-eye" :href="file.view_url" target="_blank" rel="noopener" title="عرض" aria-label="عرض" />
              </template>
            </VListItem>
          </VList>
          <p v-else class="text-body-2 text-medium-emphasis mt-3 mb-0">
            لا ملفات بعد
          </p>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
