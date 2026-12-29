<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useBranding } from '@/composables/useBranding'

const props = defineProps<{
  department: {
    id: number
    name: string
    code: string
    description: string | null
    color: string | null
    icon: string | null
    is_active: boolean
  }
}>()

const { t } = useI18n()
const { primaryColor } = useBranding()

const form = useForm({
  name: props.department.name,
  code: props.department.code,
  description: props.department.description || '',
  color: props.department.color || primaryColor.value,
  icon: props.department.icon || '',
  is_active: props.department.is_active,
})

function submit() {
  form.put(`/hr/departments/${props.department.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="`${t('hr.departments.editTitle')}: ${department.name}`" />

  <div class="enterprise-dashboard" dir="rtl">
    <!-- Hero Header section -->
    <div class="dashboard-hero mb-8">
      <div class="hero-content d-flex align-center justify-space-between flex-wrap gap-6">
        <div class="greeting-zone">
          <div class="d-flex align-center gap-4 mb-2">
            <div class="brand-logo">
              <VIcon icon="tabler-edit" size="32" color="primary" />
            </div>
            <h1 class="text-h4 font-weight-bold letter-spacing-tight mb-0">
              {{ t('hr.departments.editTitle') }}
            </h1>
          </div>
          <p class="text-body-1 text-medium-emphasis opacity-80 mb-0">
            {{ t('hr.departments.updateSubtitle') }} <span class="font-weight-bold text-primary">{{ department.name }}</span>
          </p>
        </div>

        <div class="quick-access">
          <VBtn
            variant="tonal"
            color="secondary"
            size="large"
            class="glass-btn-compact"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit(`/hr/departments/${department.id}`)"
          >
            {{ t('CancelAndBack') }}
          </VBtn>
        </div>
      </div>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow justify="center">
        <VCol cols="12" lg="8">
          <VCard class="glass-morph py-6 px-4" elevation="4">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-settings-search" color="primary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('EditData') }}</span>
            </VCardTitle>
            <VDivider class="mb-6" />

            <VCardText class="pa-6">
              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.name"
                    :label="`${t('hr.departments.nameLabel')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.name"
                    prepend-inner-icon="tabler-building"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.code"
                    :label="`${t('Code')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.code"
                    prepend-inner-icon="tabler-hash"
                  />
                </VCol>

                <VCol cols="12">
                  <VTextarea
                    v-model="form.description"
                    :label="t('Description')"
                    variant="outlined"
                    density="comfortable"
                    rows="4"
                    :error-messages="form.errors.description"
                    prepend-inner-icon="tabler-align-left"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <div class="d-flex flex-column gap-2 mb-4">
                    <span class="text-subtitle-2 text-medium-emphasis ms-1">{{ t('hr.departments.identityColor') }}</span>
                    <div class="d-flex align-center gap-4">
                      <VTextField
                        v-model="form.color"
                        type="color"
                        variant="outlined"
                        density="compact"
                        hide-details
                        class="color-picker-input input-max-100"
                      />
                      <VTextField
                        v-model="form.color"
                        variant="outlined"
                        density="compact"
                        hide-details
                        placeholder="#000000"
                      />
                    </div>
                    <span v-if="form.errors.color" class="text-error text-caption ms-1">{{ form.errors.color }}</span>
                  </div>
                </VCol>

                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.icon"
                    :label="t('hr.departments.iconLabel')"
                    variant="outlined"
                    density="comfortable"
                    placeholder="e.g., tabler-building"
                    :error-messages="form.errors.icon"
                    prepend-inner-icon="tabler-vector"
                  />
                </VCol>

                <VCol cols="12">
                  <div class="d-flex align-center p-4 rounded-lg bg-surface-variant-opacity ps-6">
                    <VSwitch
                      v-model="form.is_active"
                      color="success"
                      hide-details
                      inset
                    >
                      <template #label>
                        <span class="ms-3 font-weight-medium">{{ t('hr.departments.isActiveInSystem') }}</span>
                      </template>
                    </VSwitch>
                  </div>
                </VCol>
              </VRow>

              <VDivider class="my-8" />

              <div class="d-flex gap-4 px-2">
                <VBtn
                  size="large"
                  color="primary"
                  type="submit"
                  :loading="form.processing"
                  prepend-icon="tabler-device-floppy"
                  class="px-10 elevation-4"
                >
                  {{ t('SaveSubstantiveChanges') }}
                </VBtn>
                <VBtn
                  size="large"
                  variant="tonal"
                  color="secondary"
                  class="px-10"
                  @click="router.visit(`/hr/departments/${department.id}`)"
                >
                  {{ t('Cancel') }}
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  .dashboard-hero {
    background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.15) 0%, rgba(var(--v-theme-surface), 0.05) 100%);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 24px;
    padding: 32px;
    position: relative;
    overflow: hidden;

    &::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -10%;
      width: min(400px, 90vmin);
      height: min(400px, 90vmin);
      max-width: 100%;
      background: radial-gradient(circle, rgba(var(--v-theme-primary), 0.1) 0%, transparent 70%);
      pointer-events: none;
    }
  }

  .brand-logo {
    width: 64px;
    min-width: 48px;
    height: 64px;
    background: rgb(var(--v-theme-surface));
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
  }

  .glass-morph {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    border-radius: 24px !important;
  }

  .letter-spacing-tight {
    letter-spacing: -0.025em;
  }

  .glass-btn-compact {
    backdrop-filter: blur(4px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.05);
  }

  .bg-surface-variant-opacity {
    background: rgba(var(--v-theme-on-surface), 0.04);
  }
}

:deep(.v-field) {
  border-radius: 12px !important;
}

:deep(.color-picker-input .v-field__input) {
  padding: 2px !important;
  height: 36px !important;
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
    .dashboard-hero { padding: 24px; }
  }
}
</style>
