<script setup lang="ts">
export interface NextStage { label: string; department: string | null; receiver: string }

defineProps<{ next?: NextStage | null; note?: string; loading?: boolean }>()
defineEmits<{ confirm: [] }>()

const open = defineModel<boolean>({ required: true })
</script>

<template>
  <VDialog v-model="open" content-class="journey-overlay" max-width="460">
    <VCard title="إسناد المرحلة التالية">
      <VCardText v-if="next" class="d-flex flex-column gap-3">
        <VAlert v-if="note" type="info" variant="tonal" density="compact">
          {{ note }}
        </VAlert>
        <div class="d-flex justify-space-between gap-3">
          <span class="text-medium-emphasis">المرحلة</span>
          <strong>{{ next.label }}</strong>
        </div>
        <div v-if="next.department" class="d-flex justify-space-between gap-3">
          <span class="text-medium-emphasis">القسم اللي عليه الدور</span>
          <strong>{{ next.department }}</strong>
        </div>
        <div class="d-flex justify-space-between gap-3">
          <span class="text-medium-emphasis">يستلمها</span>
          <strong>{{ next.receiver }}</strong>
        </div>
        <p v-if="next.department" class="text-caption text-medium-emphasis mb-0">
          يوصل إشعار للمستلم، وهو يوزعها على موظف من القسم.
        </p>
      </VCardText>
      <VCardActions>
        <VBtn color="primary" variant="elevated" prepend-icon="tabler-send" :loading="loading" @click="open = false; $emit('confirm')">
          {{ next?.department ? `إسناد إلى ${next.department}` : 'إسناد وانتقال' }}
        </VBtn>
        <VSpacer />
        <VBtn variant="text" @click="open = false">
          إلغاء
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
