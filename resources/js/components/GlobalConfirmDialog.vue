<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import { useDisplay } from 'vuetify'
import { storeToRefs } from 'pinia'
import { useDialogStore } from '@/stores/dialogStore'

const store = useDialogStore()
const { confirmState } = storeToRefs(store)
const { smAndDown } = useDisplay()
const isCompact = computed(() => smAndDown.value)

const confirmColor = computed(() => {
  const v = confirmState.value.variant
  if (v === 'danger')
    return 'error'
  if (v === 'warning')
    return 'warning'
  if (v === 'success')
    return 'success'
  return 'primary'
})

const icon = computed(() => {
  const v = confirmState.value.variant
  if (v === 'danger')
    return 'tabler-trash'
  if (v === 'warning')
    return 'tabler-alert-triangle'
  if (v === 'success')
    return 'tabler-circle-check'
  return 'tabler-help-circle'
})

const showIrreversible = computed(() =>
  confirmState.value.variant === 'danger' && !!confirmState.value.irreversibleMessage?.trim(),
)

function onConfirm() {
  store.confirmClose(true)
}

function onCancel() {
  store.confirmClose(false)
}

/** إغلاق من VDialog (مثل ESC داخل الطبقة) — لا نُكمل إذا حُلّ الوعد بالفعل (بعد تأكيد/إلغاء صريح). */
function onDialogModelUpdate(open: boolean) {
  if (open)
    return
  if (!confirmState.value.resolve)
    return
  onCancel()
}

function onKeydown(e: KeyboardEvent) {
  if (!confirmState.value.visible)
    return
  if (e.key === 'Escape') {
    e.preventDefault()
    onCancel()
  }
  // For destructive (danger) dialogs, do not confirm on Enter to avoid accidental delete
  if (e.key === 'Enter' && !(e.target as HTMLElement)?.closest?.('input, textarea')) {
    e.preventDefault()
    if (confirmState.value.variant === 'danger')
      onCancel()
    else
      onConfirm()
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
})
onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <!-- خارج شجرة التخطيط/VApp — يتجنب قصّ overflow، سياقات stacking، أو inert على أسلاف -->
  <Teleport to="body">
    <VDialog
      :model-value="confirmState.visible"
      :max-width="isCompact ? 380 : 460"
      :z-index="24000"
      :retain-focus="false"
      persistent
      content-class="global-confirm-dialog global-confirm-dialog--destructive"
      transition="dialog-transition"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="global-confirm-title"
      aria-describedby="global-confirm-desc"
      @update:model-value="onDialogModelUpdate"
    >
      <VCard class="confirm-dialog-card overflow-hidden rounded-xl">
        <div
          class="confirm-dialog-content pa-6"
          :class="{ 'confirm-dialog-content--compact': isCompact }"
        >
          <div
            class="confirm-dialog-head d-flex align-start gap-4"
            :class="{ 'confirm-dialog-head--compact': isCompact }"
          >
            <VAvatar
              :color="confirmColor"
              variant="tonal"
              :size="isCompact ? 52 : 56"
              rounded
              aria-hidden="true"
            >
              <VIcon :icon="icon" :size="isCompact ? 24 : 28" />
            </VAvatar>
            <div class="flex-grow-1 text-start">
              <h3
                id="global-confirm-title"
                class="confirm-dialog-title text-h6 font-weight-semibold mb-1"
              >
                {{ confirmState.title }}
              </h3>
              <p
                id="global-confirm-desc"
                class="confirm-dialog-message text-body-2 text-medium-emphasis mb-0"
              >
                {{ confirmState.message }}
              </p>
              <p
                v-if="showIrreversible"
                class="confirm-dialog-irreversible text-body-2 text-error mt-2 mb-0 font-weight-medium"
              >
                {{ confirmState.irreversibleMessage }}
              </p>
            </div>
          </div>
          <div
            class="confirm-dialog-actions d-flex justify-end gap-2 pt-2"
            :class="{ 'confirm-dialog-actions--compact': isCompact }"
          >
            <VBtn
              type="button"
              variant="tonal"
              color="secondary"
              class="confirm-dialog-btn confirm-dialog-btn--cancel"
              @click.stop="onCancel"
            >
              {{ confirmState.cancelText }}
            </VBtn>
            <VBtn
              type="button"
              :color="confirmColor"
              variant="flat"
              class="confirm-dialog-btn confirm-dialog-btn--confirm"
              @click.stop="onConfirm"
            >
              {{ confirmState.confirmText }}
            </VBtn>
          </div>
        </div>
      </VCard>
    </VDialog>
  </Teleport>
</template>

<style scoped>
.global-confirm-dialog :deep(.v-overlay__content) {
  align-items: center;
  justify-content: center;
  inline-size: min(100vw - 24px, 460px);
  margin-inline: 12px;
}

.global-confirm-dialog :deep(.v-card) {
  inline-size: 100%;
  block-size: auto !important;
  max-block-size: min(88vh, 520px);
  overflow-y: auto;
}

.confirm-dialog-content {
  direction: rtl;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.confirm-dialog-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  box-shadow: 0 24px 56px rgba(0, 0, 0, 0.2);
}

.confirm-dialog-head {
  align-items: center;
}

.confirm-dialog-title {
  line-height: 1.35;
}

.confirm-dialog-message,
.confirm-dialog-irreversible {
  line-height: 1.65;
  white-space: pre-line;
}

.confirm-dialog-actions {
  margin-top: 4px;
}

.confirm-dialog-btn {
  min-inline-size: 96px;
}

.confirm-dialog-btn--confirm {
  font-weight: 700;
}

@media (max-width: 600px) {
  .confirm-dialog-content {
    padding: 18px !important;
    gap: 12px;
  }

  .confirm-dialog-content--compact {
    padding: 16px !important;
  }

  .confirm-dialog-head--compact {
    align-items: flex-start;
    gap: 12px !important;
  }

  .confirm-dialog-title {
    font-size: 1rem !important;
  }

  .confirm-dialog-message,
  .confirm-dialog-irreversible {
    font-size: 0.85rem !important;
  }

  .confirm-dialog-actions--compact {
    flex-direction: column-reverse;
    align-items: stretch;
    gap: 8px !important;
    padding-top: 0 !important;
  }

  .confirm-dialog-actions--compact .confirm-dialog-btn {
    inline-size: 100%;
    min-inline-size: 0;
    block-size: 42px;
  }
}
</style>
