<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { CRM_FINANCE_EXPORT_QUEUED_EVENT } from '@/constants/crm-events'

const show = ref(false)
const text = ref('')

function onQueued(e: Event) {
  const d = (e as CustomEvent<{ message?: string }>).detail
  text.value = (d?.message && String(d.message).trim() !== '')
    ? String(d.message)
    : 'تم بدء التصدير. ستصلك إشعار عند جاهزية الملف.'
  show.value = true
}

onMounted(() => {
  window.addEventListener(CRM_FINANCE_EXPORT_QUEUED_EVENT, onQueued as EventListener)
})

onBeforeUnmount(() => {
  window.removeEventListener(CRM_FINANCE_EXPORT_QUEUED_EVENT, onQueued as EventListener)
})
</script>

<template>
  <VSnackbar
    v-model="show"
    location="bottom"
    color="success"
    variant="flat"
    :timeout="9000"
    multi-line
    class="global-export-queued-snackbar"
  >
    <div class="d-flex align-start ga-3" dir="rtl">
      <VIcon icon="tabler-circle-check" size="22" class="mt-0 flex-shrink-0" />
      <div class="text-body-2">
        <strong class="d-block mb-1">تم طلب التصدير</strong>
        <span class="text-high-emphasis">{{ text }}</span>
        <span class="d-block text-caption text-medium-emphasis mt-2">
          راقب أيقونة الإشعارات — عند الجاهزية اضغط «تحميل» من الإشعار.
        </span>
      </div>
    </div>
  </VSnackbar>
</template>
