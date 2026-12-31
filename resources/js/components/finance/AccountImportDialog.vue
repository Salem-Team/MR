<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'

interface Preview {
  added: number
  updated: number
  same: number
  analyses: number
  rows: Array<{ row: number; action: string; account: string; changes: Array<{ label: string; old: string; new: string }> }>
}

const model = defineModel<boolean>({ required: true })
const URL = '/finance/chart-of-accounts/import'
const page = usePage()
const form = useForm<{ file: File | null; confirm: boolean }>({ file: null, confirm: false })
const preview = ref<Preview | null>(null)
const nothing = computed(() => !!preview.value && !preview.value.added && !preview.value.updated && !preview.value.analyses)
const counts = computed(() => preview.value
  ? [
      ['حساب جديد', preview.value.added, 'success'],
      ['حساب سيتعدل', preview.value.updated, 'info'],
      ['بلا تغيير', preview.value.same, 'secondary'],
      ['تحليل جديد', preview.value.analyses, 'warning'],
    ] as const
  : [])

function pick(file: File | File[] | null) {
  form.file = Array.isArray(file) ? file[0] ?? null : file
  form.clearErrors()
  preview.value = null
}

watch(model, (open) => {
  if (!open)
    pick(null)
})

function send(confirm: boolean) {
  form.confirm = confirm
  form.post(URL, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      if (confirm)
        model.value = false
      else
        preview.value = page.props.importPreview as Preview | null
    },
    onError: () => { preview.value = null },
  })
}
</script>

<template>
  <VDialog v-model="model" max-width="720" scrollable>
    <VCard class="accounts-page" title="استيراد دليل الحسابات من Excel">
      <VCardText>
        <p class="mb-2">
          ارفع ملف التصدير بعد تعديله، أو النموذج الفارغ. سترى كل ما سيتغير قبل الحفظ، ولو فيه خطأ في أي صف لا يُحفظ شيء.
        </p>
        <VBtn variant="text" prepend-icon="tabler-file-spreadsheet" :href="`${URL}/template`" class="mb-4">
          تحميل النموذج
        </VBtn>
        <AppFileInput label="ملف الحسابات *" accept=".xlsx,.xls,.csv" @update:model-value="pick" />
        <VAlert v-if="form.errors.file" type="error" variant="tonal" class="import-errors mt-4">
          {{ form.errors.file }}
        </VAlert>

        <div v-if="preview" class="mt-4" role="status">
          <div class="d-flex flex-wrap gap-2 mb-3">
            <VChip v-for="[label, count, color] in counts" :key="label" :color="color">
              {{ label }}: {{ count }}
            </VChip>
          </div>
          <VAlert v-if="nothing" type="info" variant="tonal">
            الملف مطابق لما في النظام، لا يوجد ما يُحفظ.
          </VAlert>
          <div v-for="row in preview.rows" :key="row.row" class="change">
            <p class="mb-1 font-weight-medium">
              <VChip size="x-small" :color="row.action === 'added' ? 'success' : 'info'">
                {{ row.action === 'added' ? 'جديد' : 'تعديل' }}
              </VChip>
              صف {{ row.row }}: {{ row.account }}
            </p>
            <p v-for="change in row.changes" :key="change.label" class="text-body-2 mb-0">
              {{ change.label }}:
              <template v-if="row.action === 'updated'">
                <del class="text-error"><bdi>{{ change.old || 'فارغ' }}</bdi></del> ←
              </template>
              <b><bdi>{{ change.new || 'فارغ' }}</bdi></b>
            </p>
          </div>
          <p v-if="preview.added + preview.updated > preview.rows.length" class="text-medium-emphasis mt-2 mb-0">
            و{{ preview.added + preview.updated - preview.rows.length }} حساب آخر.
          </p>
        </div>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="model = false">
          إلغاء
        </VBtn>
        <VBtn v-if="preview" color="primary" variant="flat" :disabled="nothing" :loading="form.processing" @click="send(true)">
          حفظ التغييرات
        </VBtn>
        <VBtn v-else color="primary" variant="flat" :disabled="!form.file" :loading="form.processing" @click="send(false)">
          معاينة
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.import-errors {
  white-space: pre-line;
}

.change {
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  padding-block: 10px;
}
</style>
