<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'

import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  designations: Array<{ id: number; name: string; name_ar: string | null }>
}>()

const { t } = useI18n()

const form = useForm({
  name: '',
  name_ar: '',
  description: '',
  level: 'mid',
  parent_id: null as number | null,
  responsibilities: [] as string[],
  requirements: [] as string[],
  min_salary: null as number | null,
  max_salary: null as number | null,
  is_active: true,
})

const levelOptions = [
  { title: 'مبتدئ (Junior)', value: 'junior' },
  { title: 'متوسط (Mid)', value: 'mid' },
  { title: 'كبير (Senior)', value: 'senior' },
  { title: 'قائد (Lead)', value: 'lead' },
  { title: 'مدير (Manager)', value: 'manager' },
  { title: 'مدير عام (Director)', value: 'director' },
  { title: 'تنفيذي (Executive)', value: 'executive' },
]

const parentOptions = computed(() => [
  { title: 'بدون تبعية مباشرة', value: null },
  ...props.designations.map(d => ({ title: d.name_ar || d.name, value: d.id })),
])

const levelLabel = computed(() => {
  return levelOptions.find(i => i.value === form.level)?.title || 'غير محدد'
})

const salaryRangeInvalid = computed(() => {
  if (form.min_salary == null || form.max_salary == null)
    return false
  return Number(form.max_salary) < Number(form.min_salary)
})

const canSubmit = computed(() => {
  return !form.processing && !salaryRangeInvalid.value
})

function submit() {
  if (salaryRangeInvalid.value)
    return
  form.post('/hr/designations', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('hr.designations.add')" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      :title="t('hr.designations.createTitle')"
      icon="tabler-briefcase"
    >
      <template #meta>
        <p>
          {{ t('hr.designations.createSubtitle') }}
        </p>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-narrow-right"
          @click="router.visit('/hr/designations')"
        >
          {{ t('CancelAndBack') }}
        </VBtn>
      </template>
    </AppPageHeader>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow justify="center">
        <VCol cols="12" lg="8">
          <VCard class="overflow-hidden">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-settings" color="primary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.designations.settings') }}</span>
            </VCardTitle>
            <VDivider />

            <VCardText class="pa-8">
              <VRow>
                <VCol cols="12">
                  <div class="form-section-card">
                    <div class="d-flex align-center gap-2 mb-4">
                      <div class="section-indicator" />
                      <span class="text-subtitle-1 font-weight-bold">{{ t('BasicInfo') }}</span>
                    </div>
                    <VRow>
                      <VCol cols="12" md="6">
                        <VTextField
                          v-model="form.name_ar"
                          :label="t('hr.designations.titleAr')"
                          variant="outlined"
                          density="comfortable"
                          required
                          :error-messages="form.errors.name_ar"
                          prepend-inner-icon="tabler-signature"
                          hint="الاسم الذي يظهر في واجهات النظام العربية."
                          persistent-hint
                        />
                      </VCol>

                      <VCol cols="12" md="6">
                        <VTextField
                          v-model="form.name"
                          :label="`${t('hr.designations.titleEn')} *`"
                          variant="outlined"
                          density="comfortable"
                          required
                          :error-messages="form.errors.name"
                          prepend-inner-icon="tabler-letter-case"
                          hint="اختياري للتقارير أو التكاملات الإنجليزية."
                          persistent-hint
                        />
                      </VCol>

                      <VCol cols="12">
                        <VTextarea
                          v-model="form.description"
                          :label="t('hr.designations.descriptionAndResponsibilities')"
                          variant="outlined"
                          density="comfortable"
                          rows="4"
                          :error-messages="form.errors.description"
                          prepend-inner-icon="tabler-align-justified"
                        />
                      </VCol>
                    </VRow>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="form-section-card">
                    <div class="d-flex align-center gap-2 mb-4">
                      <div class="section-indicator" />
                      <span class="text-subtitle-1 font-weight-bold">{{ t('hr.designations.hierarchyAndLevel') }}</span>
                    </div>
                    <VRow>
                      <VCol cols="12" md="6">
                        <VSelect
                          v-model="form.level"
                          :items="levelOptions"
                          :label="`${t('hr.designations.jobGrade')} *`"
                          variant="outlined"
                          density="comfortable"
                          required
                          :error-messages="form.errors.level"
                          prepend-inner-icon="tabler-stairs-up"
                        />
                      </VCol>

                      <VCol cols="12" md="6">
                        <VSelect
                          v-model="form.parent_id"
                          :items="parentOptions"
                          :label="t('hr.designations.parentDesignationLabel')"
                          variant="outlined"
                          density="comfortable"
                          clearable
                          :error-messages="form.errors.parent_id"
                          prepend-inner-icon="tabler-hierarchy-3"
                        />
                      </VCol>
                    </VRow>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="form-section-card">
                    <div class="d-flex align-center gap-2 mb-4">
                      <div class="section-indicator" />
                      <span class="text-subtitle-1 font-weight-bold">{{ t('hr.designations.compensationRange') }}</span>
                    </div>
                    <VRow>
                      <VCol cols="12" md="6">
                        <VTextField
                          v-model.number="form.min_salary"
                          :label="t('hr.designations.minSalary')"
                          variant="outlined"
                          density="comfortable"
                          type="number"
                          :suffix="t('Currency.EGP')"
                          :error-messages="form.errors.min_salary"
                          prepend-inner-icon="tabler-coin"
                        />
                      </VCol>

                      <VCol cols="12" md="6">
                        <VTextField
                          v-model.number="form.max_salary"
                          :label="t('hr.designations.maxSalary')"
                          variant="outlined"
                          density="comfortable"
                          type="number"
                          :suffix="t('Currency.EGP')"
                          :error-messages="form.errors.max_salary"
                          prepend-inner-icon="tabler-coin-monochrome"
                        />
                      </VCol>
                    </VRow>

                    <VAlert
                      v-if="salaryRangeInvalid"
                      type="warning"
                      variant="tonal"
                      density="comfortable"
                      class="mt-2"
                    >
                      الحد الأقصى للراتب يجب أن يكون أكبر من أو يساوي الحد الأدنى.
                    </VAlert>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="form-section-card">
                    <div class="d-flex align-center gap-2 mb-4">
                      <div class="section-indicator" />
                      <span class="text-subtitle-1 font-weight-bold">المهام والمتطلبات (اختياري)</span>
                    </div>
                    <VRow>
                      <VCol cols="12" md="6">
                        <VCombobox
                          v-model="form.responsibilities"
                          chips
                          closable-chips
                          multiple
                          clearable
                          label="المهام الرئيسية"
                          prepend-inner-icon="tabler-list-check"
                          hint="أضف كل مهمة ثم اضغط Enter."
                          persistent-hint
                        />
                      </VCol>
                      <VCol cols="12" md="6">
                        <VCombobox
                          v-model="form.requirements"
                          chips
                          closable-chips
                          multiple
                          clearable
                          label="المتطلبات والمهارات"
                          prepend-inner-icon="tabler-checklist"
                          hint="مثال: خبرة 3 سنوات - إجادة Excel."
                          persistent-hint
                        />
                      </VCol>
                    </VRow>
                  </div>
                </VCol>

                <VCol cols="12">
                  <div class="d-flex align-center p-4 rounded-lg bg-surface-variant-opacity ps-6 mt-4">
                    <VSwitch
                      v-model="form.is_active"
                      color="success"
                      hide-details
                      inset
                    >
                      <template #label>
                        <span class="ms-3 font-weight-medium">{{ t('hr.designations.activateImmediately') }}</span>
                      </template>
                    </VSwitch>
                  </div>
                </VCol>
              </VRow>

              <VDivider class="my-8" />

              <div class="d-flex gap-4 flex-wrap">
                <VBtn
                  size="large"
                  color="primary"
                  type="submit"
                  :loading="form.processing"
                  :disabled="!canSubmit"
                  prepend-icon="tabler-device-floppy"
                  class="px-10 elevation-4"
                >
                  {{ t('SaveData') }}
                </VBtn>
                <VBtn
                  size="large"
                  variant="tonal"
                  color="secondary"
                  class="px-10"
                  @click="router.visit('/hr/designations')"
                >
                  {{ t('Cancel') }}
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" lg="4">
          <VCard class="preview-card">
            <VCardTitle class="d-flex align-center gap-2">
              <VIcon icon="tabler-eye" color="primary" />
              <span class="font-weight-bold">معاينة قبل الحفظ</span>
            </VCardTitle>
            <VDivider />
            <VCardText>
              <div class="preview-title">
                {{ form.name_ar || form.name || '—' }}
              </div>
              <div class="text-body-2 text-medium-emphasis mt-2">
                المستوى: <span class="font-weight-medium">{{ levelLabel }}</span>
              </div>
              <div class="text-body-2 text-medium-emphasis mt-1">
                الحالة:
                <VChip size="small" :color="form.is_active ? 'success' : 'secondary'" class="ms-1">
                  {{ form.is_active ? 'نشط' : 'غير نشط' }}
                </VChip>
              </div>
              <div class="text-body-2 text-medium-emphasis mt-4">
                نطاق الراتب:
                <span class="font-weight-medium">
                  {{ form.min_salary ?? '—' }} - {{ form.max_salary ?? '—' }} {{ t('Currency.EGP') }}
                </span>
              </div>
              <VAlert
                v-if="salaryRangeInvalid"
                type="warning"
                variant="tonal"
                density="compact"
                class="mt-4"
              >
                يوجد تعارض في نطاق الراتب.
              </VAlert>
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

  .section-indicator {
    width: 4px;
    height: 24px;
    background: rgb(var(--v-theme-primary));
    border-radius: 4px;
  }

  .form-section-card {
    border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    border-radius: 16px;
    padding: 18px;
    background: rgba(var(--v-theme-surface), 0.55);
  }

  .preview-card {
    position: sticky;
    top: 90px;
    border-radius: 18px !important;
  }

  .preview-title {
    font-size: 1.2rem;
    font-weight: 700;
    line-height: 1.4;
  }
}

:deep(.v-field) {
  border-radius: 12px !important;
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}
</style>
