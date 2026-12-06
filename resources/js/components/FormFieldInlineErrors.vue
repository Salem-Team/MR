<script setup lang="ts">
import { computed } from 'vue'
import { normalizeFieldErrorMessages } from '@/utils/formFieldErrors'

const props = defineProps<{
  /** قيمة ‎error-messages‎ من Vuetify / Inertia */
  messages?: string | string[] | null | undefined
}>()

const lines = computed(() => normalizeFieldErrorMessages(props.messages))
</script>

<template>
  <Transition name="form-field-inline-errors-fade">
    <div
      v-if="lines.length"
      role="alert"
      class="form-field-inline-errors"
    >
      <VIcon
        icon="tabler-alert-circle"
        size="18"
        class="form-field-inline-errors__icon flex-shrink-0"
        aria-hidden="true"
      />
      <div class="form-field-inline-errors__body">
        <p
          v-for="(line, i) in lines"
          :key="i"
          class="form-field-inline-errors__line"
          :class="{ 'mb-1': i < lines.length - 1 }"
        >
          {{ line }}
        </p>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.form-field-inline-errors {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  margin-top: 0.5rem;
  padding: 0.5rem 0.75rem;
  border-radius: 10px;
  border-inline-start: 3px solid rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-on-surface));
  font-size: 0.8125rem;
  line-height: 1.5;
  box-shadow: 0 1px 2px rgba(var(--v-theme-on-surface), 0.06);
}

.form-field-inline-errors__icon {
  margin-top: 1px;
  color: rgb(var(--v-theme-error));
}

.form-field-inline-errors__line {
  margin: 0;
  color: rgba(var(--v-theme-on-surface), 0.92);
}

.form-field-inline-errors-fade-enter-active,
.form-field-inline-errors-fade-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}

.form-field-inline-errors-fade-enter-from,
.form-field-inline-errors-fade-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}
</style>
