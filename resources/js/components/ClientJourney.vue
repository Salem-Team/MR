<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { normalizeHtmlDateInputValue } from '@/utils/date'

interface Stage { key: string; label: string; completed_at: string | null; note: string | null }

const props = defineProps<{ clientId: number; stages: Stage[]; canEdit: boolean }>()

const editing = ref<Stage | null>(null)
const form = useForm({ completed_at: '' as string | null, note: '' as string | null })

function edit(stage: Stage) {
  form.clearErrors()
  // الخادم يعيد التواريخ بصيغة 2027/1/12؛ منتقي التاريخ يحتاج yyyy-MM-dd
  form.completed_at = normalizeHtmlDateInputValue(stage.completed_at)
  form.note = stage.note ?? ''
  editing.value = stage
}
function save() {
  form.put(`/clients/${props.clientId}/journey/${editing.value!.key}`, {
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
    <VListItem v-for="stage in stages" :key="stage.key">
      <template #prepend>
        <VIcon :icon="stage.completed_at ? 'tabler-circle-check' : 'tabler-circle'" :color="stage.completed_at ? 'success' : undefined" class="me-3" />
      </template>
      <VListItemTitle class="font-weight-bold">{{ stage.label }}</VListItemTitle>
      <VListItemSubtitle>
        {{ stage.completed_at ? `تم الإنجاز: ${stage.completed_at}` : 'لم تنجز بعد' }}<template v-if="stage.note"> — {{ stage.note }}</template>
      </VListItemSubtitle>
      <template v-if="canEdit" #append>
        <VBtn icon="tabler-edit" size="small" variant="text" :aria-label="`تعديل مرحلة ${stage.label}`" @click="edit(stage)" />
      </template>
    </VListItem>
  </VList>

  <VDialog :model-value="!!editing" max-width="480" @update:model-value="editing = null">
    <VCard :title="editing?.label">
      <VCardText>
        <AppDateTimePicker v-model="form.completed_at" label="تاريخ الإنجاز" clearable :error-messages="form.errors.completed_at" class="mb-3" />
        <VTextarea v-model="form.note" label="ملاحظة" rows="3" maxlength="2000" :error-messages="form.errors.note" />
      </VCardText>
      <VCardActions>
        <VBtn color="primary" variant="elevated" :loading="form.processing" @click="save">حفظ</VBtn>
        <VSpacer />
        <VBtn variant="text" @click="editing = null">إلغاء</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
