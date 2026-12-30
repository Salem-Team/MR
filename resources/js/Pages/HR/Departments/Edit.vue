<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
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
    <AppPageHeader
      :title="t('hr.departments.editTitle')"
      icon="tabler-edit"
    >
      <template #meta>
        <p>
          {{ t('hr.departments.updateSubtitle') }} <span class="font-weight-bold">{{ department.name }}</span>
        </p>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-narrow-right"
          @click="router.visit(`/hr/departments/${department.id}`)"
        >
          {{ t('CancelAndBack') }}
        </VBtn>
      </template>
    </AppPageHeader>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow justify="center">
        <VCol cols="12" lg="8">
          <VCard class="py-6 px-4">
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
                    :model-value="department.code"
                    :label="t('Code')"
                    variant="outlined"
                    density="comfortable"
                    disabled
                    hint="يتولد تلقائياً ولا يمكن تعديله"
                    persistent-hint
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
  }
}
</style>
