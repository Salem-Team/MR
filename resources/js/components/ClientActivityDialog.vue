<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'

const props = defineProps<{
  clientId: number
  statuses: Array<{ id: number; key?: string; name: string; label: string; sub_statuses?: Array<{ id: number; name: string }> }>
  lossReasons?: string[]
  activityTypes?: string[]
  currentStatusId?: number | null
}>()
const open = defineModel<boolean>({ default: false })

const form = useForm({ type: props.activityTypes?.[0] ?? '', note: '', follow_up_at: '' as string | null, lead_status_id: null as number | null, lead_sub_status_id: null as number | null, loss_reason: null as string | null })
const subStatuses = computed(() => props.statuses.find(s => s.id === (form.lead_status_id ?? props.currentStatusId))?.sub_statuses ?? [])
watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })
const isLost = computed(() => props.statuses.find(s => s.id === form.lead_status_id)?.key === 'lost')

function save() {
  form.transform(d => ({ ...d, loss_reason: isLost.value ? d.loss_reason : null })).post(`/leads/${props.clientId}/activities`, {
    preserveScroll: true,
    onSuccess: () => { form.reset(); open.value = false },
  })
}
</script>

<template>
  <VDialog v-model="open" max-width="520">
    <VCard title="تسجيل نشاط">
      <VCardText>
        <AppSelect v-model="form.type" :items="activityTypes ?? []" label="نوع النشاط *" :error-messages="form.errors.type" class="mb-3" />
        <AppTextarea v-model="form.note" label="الملاحظة *" rows="3" maxlength="2000" :error-messages="form.errors.note" class="mb-3" />
        <AppDateTimePicker v-model="form.follow_up_at" label="موعد المتابعة القادم (اختياري)" clearable :error-messages="form.errors.follow_up_at" class="mb-3" />
        <AppSelect v-model="form.lead_status_id" :items="statuses" item-title="label" item-value="id" label="تغيير مرحلة المتابعة (اختياري)" clearable :error-messages="form.errors.lead_status_id" />
        <AppSelect v-if="subStatuses.length" v-model="form.lead_sub_status_id" :items="subStatuses" item-title="name" item-value="id" label="الحالة الفرعية (اختياري)" clearable :error-messages="form.errors.lead_sub_status_id" class="mt-3" />
        <AppCombobox v-if="isLost" v-model="form.loss_reason" :items="lossReasons ?? []" label="سبب الخسارة *" :error-messages="form.errors.loss_reason" class="mt-3" />
      </VCardText>
      <VCardActions>
        <VBtn color="primary" variant="elevated" :loading="form.processing" :disabled="!form.note.trim()" @click="save">حفظ</VBtn>
        <VSpacer />
        <VBtn variant="text" @click="open = false">إلغاء</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
