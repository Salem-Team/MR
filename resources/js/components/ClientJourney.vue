<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { normalizeHtmlDateInputValue } from '@/utils/date'

interface Stage { key: string; label: string; completed_at: string | null; note: string | null }

interface Doc { id: number; name: string; file_type: string | null; mime_type: string | null; download_url: string; formatted_file_size: string }

const props = defineProps<{ clientId: number; stages: Stage[]; documents: Doc[]; canEdit: boolean }>()

// ملفات المرحلة هي مستندات العميل المصنّفة باسمها، فتظهر أيضاً في تبويب المستندات
const filesOf = (stage: Stage) => props.documents.filter(d => d.file_type === stage.label)
const stageFiles = computed(() => editing.value ? filesOf(editing.value) : [])
const upload = useForm({ file: null as File | null, file_type: '' })

function uploadFile(event: Event) {
  const input = event.target as HTMLInputElement
  if (!input.files?.[0])
    return
  upload.file = input.files[0]
  upload.file_type = editing.value!.label
  upload.post(`/leads/${props.clientId}/documents`, {
    preserveScroll: true,
    preserveState: true,
    onFinish: () => { input.value = '' },
  })
}
function remove(doc: Doc) {
  if (confirm(`حذف الملف «${doc.name}»؟`))
    upload.delete(`/leads/${props.clientId}/documents/${doc.id}`, { preserveScroll: true, preserveState: true })
}

const editing = ref<Stage | null>(null)
const form = useForm({ completed_at: '' as string | null, note: '' as string | null })

function edit(stage: Stage) {
  form.clearErrors()
  upload.clearErrors()
  // الخادم يعيد التواريخ بصيغة 2027/1/12؛ منتقي التاريخ يحتاج yyyy-MM-dd
  form.completed_at = normalizeHtmlDateInputValue(stage.completed_at)
  form.note = stage.note ?? ''
  editing.value = stage
}
function save() {
  form.put(`/leads/${props.clientId}/journey/${editing.value!.key}`, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => { editing.value = null },
  })
}
</script>

<template>
  <div class="premium-section-header mb-4">
    <VIcon icon="tabler-route" class="me-2 text-primary" />
    <span class="text-h6 font-weight-bold text-primary">رحلة العميل</span>
  </div>

  <VList lines="two" border rounded>
    <VListItem v-for="stage in stages" :key="stage.key" link @click="edit(stage)">
      <template #prepend>
        <VIcon :icon="stage.completed_at ? 'tabler-circle-check' : 'tabler-circle'" :color="stage.completed_at ? 'success' : undefined" class="me-3" />
      </template>
      <VListItemTitle class="font-weight-bold">{{ stage.label }}</VListItemTitle>
      <VListItemSubtitle>
        {{ stage.completed_at ? `تم الإنجاز: ${stage.completed_at}` : 'لم تنجز بعد' }}<template v-if="stage.note"> — {{ stage.note }}</template><template v-if="filesOf(stage).length"> — الملفات: {{ filesOf(stage).length }}</template>
      </VListItemSubtitle>
      <template #append>
        <VBtn v-if="stage.key === 'boq'" :href="route('clients.boq.show', clientId)" size="small" color="primary" variant="tonal" prepend-icon="tabler-file-invoice" class="me-2" @click.stop>فتح المقايسة</VBtn>
        <VBtn v-if="canEdit" icon="tabler-edit" size="small" variant="text" :aria-label="`تعديل مرحلة ${stage.label}`" @click.stop="edit(stage)" />
      </template>
    </VListItem>
  </VList>

  <VDialog :model-value="!!editing" max-width="480" @update:model-value="editing = null">
    <VCard :title="editing?.label">
      <VCardText>
        <template v-if="canEdit">
          <AppDateTimePicker v-model="form.completed_at" label="تاريخ الإنجاز" clearable :error-messages="form.errors.completed_at" class="mb-3" />
          <VTextarea v-model="form.note" label="ملاحظة" rows="3" maxlength="2000" :error-messages="form.errors.note" />
        </template>

        <template v-if="editing">
          <div class="font-weight-bold mt-4 mb-2">الصور والملفات</div>
          <p v-if="!stageFiles.length" class="text-body-2 text-medium-emphasis">لا توجد ملفات بعد</p>
          <VList v-else density="compact" border rounded class="mb-3">
            <!-- الصور وPDF تُعرض في تبويب جديد؛ ملفات CAD/3D يحمّلها المتصفح -->
            <VListItem v-for="doc in stageFiles" :key="doc.id" :href="doc.download_url" target="_blank" :title="doc.name" :subtitle="doc.formatted_file_size">
              <template #prepend>
                <VImg v-if="doc.mime_type?.startsWith('image/')" :src="doc.download_url" :alt="doc.name" width="48" height="48" cover class="rounded me-3" />
                <VIcon v-else icon="tabler-file" class="me-3" />
              </template>
              <template v-if="canEdit" #append>
                <VBtn icon="tabler-trash" size="small" variant="text" color="error" :aria-label="`حذف ${doc.name}`" @click.stop.prevent="remove(doc)" />
              </template>
            </VListItem>
          </VList>
          <template v-if="canEdit">
            <VBtn tag="label" variant="tonal" prepend-icon="tabler-upload" :loading="upload.processing">
              رفع ملف
              <input type="file" class="d-sr-only" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.zip,.rar,.dwg,.dxf,.skp,.max,.3ds,.obj,.stl,.fbx,.glb" @change="uploadFile">
            </VBtn>
            <div v-if="upload.errors.file" class="text-error text-caption mt-2">{{ upload.errors.file }}</div>
          </template>
        </template>
      </VCardText>
      <VCardActions>
        <VBtn v-if="canEdit" color="primary" variant="elevated" :loading="form.processing" @click="save">حفظ</VBtn>
        <VSpacer />
        <VBtn variant="text" @click="editing = null">إلغاء</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
