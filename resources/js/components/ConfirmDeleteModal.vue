<script setup lang="ts">
/**
 * Reusable delete confirmation component.
 * Use this name for the global delete-confirmation pattern.
 *
 * The actual modal UI is GlobalConfirmDialog (mounted once in App.vue).
 * This component triggers that dialog when open is true and emits confirmed/cancelled.
 *
 * Preferred usage in script: useDialog().showConfirmDelete(message) then router.delete(url).
 * For declarative usage in template: bind open, message, and @confirm.
 */
import { watch } from 'vue'
import { useDialog } from '@/composables/useDialog'

const props = withDefaults(
  defineProps<{
    open: boolean
    message: string
    title?: string
  }>(),
  { title: 'تأكيد الحذف' },
)

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void
  (e: 'confirm'): void
  (e: 'cancel'): void
}>()

const { showConfirmDelete } = useDialog()

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen)
      return
    const confirmed = await showConfirmDelete(props.message, props.title)
    emit('update:open', false)
    if (confirmed)
      emit('confirm')
    else emit('cancel')
  },
)
</script>

<template>
  <!-- No DOM: this component only triggers the global confirm dialog when open becomes true -->
  <span v-if="false" />
</template>
