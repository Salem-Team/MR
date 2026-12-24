<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'

// أزرار عرض/تعديل/حذف لصفوف موديول المشاريع. «الحذف» قد يكون إرجاع عهدة أو عكس حركة (post).
const props = defineProps<{
  name: string
  view?: string
  edit?: string
  remove?: { url: string; message: string; method?: 'delete' | 'post'; label?: string; icon?: string } | null
}>()

const { showConfirm, showConfirmDelete, showAlert } = useDialog()

async function run() {
  const r = props.remove!
  const ok = r.method === 'post' ? await showConfirm(r.message) : await showConfirmDelete(r.message)
  if (ok)
    router.visit(r.url, { method: r.method ?? 'delete', preserveScroll: true, onError: errors => showAlert(Object.values(errors).join(' ')) })
}
</script>

<template>
  <div class="row-actions" @click.stop>
    <slot />
    <VBtn v-if="view" icon variant="text" color="secondary" size="small" :href="view" @click.exact.prevent="router.visit(view)" :aria-label="`عرض ${name}`" title="عرض">
      <VIcon icon="tabler-eye" size="20" />
    </VBtn>
    <VBtn v-if="edit" icon variant="text" color="secondary" size="small" :href="edit" @click.exact.prevent="router.visit(edit)" :aria-label="`تعديل ${name}`" title="تعديل">
      <VIcon icon="tabler-edit" size="20" />
    </VBtn>
    <VBtn v-if="remove" icon variant="text" size="small" color="error" :aria-label="`${remove.label ?? 'حذف'} ${name}`" :title="remove.label ?? 'حذف'" @click="run">
      <VIcon :icon="remove.icon ?? 'tabler-trash'" size="20" />
    </VBtn>
  </div>
</template>
