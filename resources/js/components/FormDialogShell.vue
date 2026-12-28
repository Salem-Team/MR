<script setup lang="ts">
// نفس شكل نافذة «عميل جديد»: عنوان + إغلاق + جسم قابل للتمرير + فوتر
// الضغط خارجها لا يغلقها حتى لا تضيع البيانات؛ الإغلاق بـ × أو «إلغاء» أو Esc
defineProps<{ title: string; subtitle?: string; submitLabel?: string; loading?: boolean; disabled?: boolean; maxWidth?: number | string }>()
const emit = defineEmits<{ close: []; submit: [] }>()

// Esc داخل قائمة منسدلة مفتوحة يقفل القائمة فقط. capture: القائمة تقفل نفسها قبل أن يصعد الحدث
function onEsc(e: KeyboardEvent) {
  if (!(e.target as HTMLElement).closest('[aria-expanded="true"]'))
    emit('close')
}
</script>

<template>
  <VDialog :model-value="true" :max-width="maxWidth ?? 720" scrollable persistent class="client-wizard-overlay" @keydown.esc.capture="onEsc">
    <VCard tag="form" class="client-wizard" dir="rtl" novalidate @submit.prevent="emit('submit')">
      <div class="d-flex align-start gap-3 pa-4 pa-sm-6">
        <div class="flex-grow-1">
          <h2 class="text-h6 font-weight-bold mb-1">
            {{ title }}
          </h2>
          <p v-if="subtitle" class="text-body-2 text-medium-emphasis mb-0">
            {{ subtitle }}
          </p>
        </div>
        <VBtn icon="tabler-x" variant="outlined" color="secondary" size="small" rounded="lg" aria-label="إغلاق" @click="emit('close')" />
      </div>
      <VDivider />
      <VCardText class="pa-4 pa-sm-6">
        <slot />
      </VCardText>
      <VDivider />
      <div class="wizard-footer d-flex align-center gap-2 pa-4">
        <slot name="footer-start">
          <VBtn variant="text" color="secondary" @click="emit('close')">
            إلغاء
          </VBtn>
        </slot>
        <VSpacer />
        <slot name="footer-extra" />
        <VBtn type="submit" color="primary" :loading="loading" :disabled="disabled">
          {{ submitLabel ?? 'حفظ' }}
        </VBtn>
      </div>
    </VCard>
  </VDialog>
</template>

<style scoped lang="scss">
.wizard-footer {
  background: rgba(var(--v-theme-on-surface), 0.03);
}
</style>

<style lang="scss">
.client-wizard-overlay > .v-overlay__scrim {
  backdrop-filter: blur(6px);
}
</style>
