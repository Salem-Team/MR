<script setup lang="ts">
import { ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'

defineProps<{ warning?: string | null; loading?: boolean }>()
const emit = defineEmits<{ close: []; confirm: [reason: string] }>()
const reason = ref('')
</script>

<template>
  <FormDialogShell title="إلغاء المشروع" subtitle="تأكيد تغيير الحالة إلى ملغي" submit-label="تأكيد الإلغاء" :max-width="500" :loading="loading" :disabled="!reason.trim()" @close="emit('close')" @submit="reason.trim() && emit('confirm', reason.trim())">
    <VAlert type="warning" variant="tonal" density="compact" class="mb-4">
      {{ warning || 'تأكد من تسوية الفواتير المفتوحة والعقد النشط قبل الإلغاء.' }}
    </VAlert>
    <AppTextarea v-model="reason" label="سبب الإلغاء *" rows="3" counter="1000" maxlength="1000" />
  </FormDialogShell>
</template>
