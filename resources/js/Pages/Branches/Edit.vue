<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

import { useI18n } from 'vue-i18n'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  branch: {
    id: number
    name: string
    code: string
    description: string | null
    address: string | null
    phone: string | null
    email: string | null
    manager_name: string | null
    manager_id: number | null
    is_active: boolean
    notes: string | null
  }
  managers: Array<{
    id: number
    name: string
    email: string
  }>
}>()

const { t } = useI18n()

const form = useForm({
  name: props.branch.name,
  code: props.branch.code,
  description: props.branch.description || '',
  address: props.branch.address || '',
  phone: props.branch.phone || '',
  email: props.branch.email || '',
  manager_name: props.branch.manager_name || '',
  manager_id: props.branch.manager_id,
  is_active: props.branch.is_active,
  notes: props.branch.notes || '',
})

const managerOptions = computed(() => {
  if (!props.managers)
    return []
  return props.managers.map(manager => ({
    title: `${manager.name} (${manager.email})`,
    value: manager.id,
  }))
})

const managerSelectMenuProps = {
  location: 'bottom' as const,
  offset: 6,
  scrollStrategy: 'close' as const,
  maxHeight: 320,
  contentClass: 'branch-form-select-overlay',
}

function submit() {
  form.put(`/branches/${props.branch.id}`, {
    preserveScroll: true,
  })
}

const goBack = () => router.visit(`/branches/${props.branch.id}`)
</script>

<template>
  <Head title="تعديل الفرع" />

  <div class="form-page-layout branch-form-page" dir="rtl">
    <!-- Hero Header -->
    <div class="page-header-wrapper">
      <VCard class="page-header hero-card" variant="flat">
        <VCardText class="pa-5 pa-sm-6 pa-md-8">
          <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-4">
            <div class="d-flex align-center gap-4">
              <div class="header-icon-box">
                <VIcon icon="tabler-edit" size="28" color="white" />
              </div>
              <div class="min-width-0">
                <h1 class="text-h4 text-sm-h3 font-weight-bold mb-1 mb-sm-2 text-white">
                  تعديل الفرع: {{ branch.name }}
                </h1>
                <p class="text-body-2 text-sm-body-1 mb-0 text-white opacity-90">
                  تحديث بيانات الفرع والمواقع الخاصة بالمؤسسة.
                </p>
              </div>
            </div>
            <VBtn variant="tonal" color="white" size="default" class="header-btn flex-shrink-0" prepend-icon="tabler-arrow-right" @click="goBack">
              العودة للبيانات
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <!-- Main Info Section -->
        <VCol cols="12" lg="8">
          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-info-circle" color="primary" size="22" />
                <h2 class="section-title__heading">
                  المعلومات الأساسية
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12" md="8">
                  <AppTextField
                    v-model="form.name"
                    label="اسم الفرع *"
                    placeholder="أدخل اسم الفرع"
                    :error-messages="form.errors.name"
                    persistent-placeholder
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField
                    v-model="form.code"
                    label="كود الفرع"
                    placeholder="BR-001"
                    :error-messages="form.errors.code"
                    persistent-placeholder
                  />
                </VCol>
                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description"
                    label="وصف الفرع"
                    placeholder="أدخل وصفاً للفرع..."
                    rows="3"
                    :error-messages="form.errors.description"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-map-pin" color="primary" size="22" />
                <h2 class="section-title__heading">
                  معلومات الموقع والاتصال
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12">
                  <AppTextField
                    v-model="form.address"
                    label="العنوان"
                    placeholder="أدخل العنوان التفصيلي"
                    prepend-inner-icon="tabler-map-pin"
                    :error-messages="form.errors.address"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.phone"
                    label="رقم الهاتف"
                    placeholder="01XXXXXXXX"
                    prepend-inner-icon="tabler-phone"
                    :error-messages="form.errors.phone"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.email"
                    label="البريد الإلكتروني"
                    type="email"
                    placeholder="branch@company.com"
                    prepend-inner-icon="tabler-mail"
                    :error-messages="form.errors.email"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <!-- Sidebar -->
        <VCol cols="12" lg="4">
          <div class="form-actions-sticky">
            <VCard class="glass-card branch-mgmt-card mb-5 mb-lg-6" variant="outlined" elevation="0">
              <VCardText>
                <div class="section-title d-flex align-center gap-2">
                  <VIcon icon="tabler-user-cog" color="primary" size="22" />
                  <h2 class="section-title__heading">
                    الإدارة والحالة
                  </h2>
                </div>
                <VRow dense>
                  <VCol cols="12">
                    <AppSelect
                      v-model="form.manager_id"
                      :items="managerOptions"
                      item-title="title"
                      item-value="value"
                      label="المدير المسؤول"
                      placeholder="اختر مديراً"
                      clearable
                      density="comfortable"
                      :menu-props="managerSelectMenuProps"
                      class="branch-manager-select"
                      :error-messages="form.errors.manager_id"
                    />
                  </VCol>
                  <VCol cols="12">
                    <AppTextField
                      v-model="form.manager_name"
                      label="اسم المدير (نصي)"
                      placeholder="أدخل اسم المدير"
                      hint="يستخدم إذا لم يتوفر المدير في القائمة أعلاه"
                      :error-messages="form.errors.manager_name"
                    />
                  </VCol>
                  <VCol cols="12">
                    <div
                      class="branch-status-toggle"
                      :data-active="form.is_active ? '1' : '0'"
                    >
                      <div class="branch-status-toggle__lead">
                        <div
                          class="branch-status-toggle__icon"
                          :class="form.is_active ? 'branch-status-toggle__icon--on' : 'branch-status-toggle__icon--off'"
                        >
                          <VIcon
                            :icon="form.is_active ? 'tabler-circle-check' : 'tabler-circle-x'"
                            size="22"
                          />
                        </div>
                        <div class="branch-status-toggle__copy">
                          <span class="branch-status-toggle__title">حالة الفرع</span>
                          <span class="branch-status-toggle__hint">
                            {{ form.is_active ? 'نشط — الظهور في القوائم والتقارير' : 'غير نشط — إخفاء مؤقت دون حذف البيانات' }}
                          </span>
                        </div>
                      </div>
                      <VSwitch
                        v-model="form.is_active"
                        color="primary"
                        hide-details
                        inset
                        density="comfortable"
                        class="branch-status-toggle__switch"
                      />
                    </div>
                  </VCol>
                </VRow>
              </VCardText>
            </VCard>

            <VCard class="glass-card mb-5" variant="outlined" elevation="0">
              <VCardText>
                <div class="section-title d-flex align-center gap-2">
                  <VIcon icon="tabler-note" color="primary" size="22" />
                  <h2 class="section-title__heading">
                    ملاحظات
                  </h2>
                </div>
                <AppTextarea
                  v-model="form.notes"
                  placeholder="ملاحظات إضافية..."
                  rows="3"
                  :error-messages="form.errors.notes"
                />
              </VCardText>
            </VCard>

            <div class="d-flex flex-column gap-2 branch-form-actions-mobile">
              <VBtn
                type="submit"
                color="primary"
                size="large"
                block
                class="primary-submit-btn"
                :loading="form.processing"
                prepend-icon="tabler-device-floppy"
              >
                حفظ التغييرات
              </VBtn>
              <VBtn variant="tonal" color="secondary" size="default" block @click="goBack">
                إلغاء
              </VBtn>
            </div>
          </div>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style scoped lang="scss">
.primary-submit-btn {
  box-shadow: 0 4px 14px rgba(var(--v-theme-primary), 0.25);
}

.branch-mgmt-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
  border-inline-start: 3px solid rgb(var(--v-theme-primary)) !important;
}

.branch-form-page :deep(.branch-manager-select.app-select) {
  flex-grow: 0;
  width: 100%;
  max-width: 100%;
}

.branch-status-toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.14);
  background: rgba(var(--v-theme-on-surface), 0.035);
  transition:
    border-color 0.2s ease,
    background 0.2s ease,
    box-shadow 0.2s ease;
}

.branch-status-toggle[data-active='1'] {
  border-color: rgba(var(--v-theme-success), 0.5);
  background: rgba(var(--v-theme-success), 0.09);
  box-shadow: 0 0 0 1px rgba(var(--v-theme-success), 0.12);
}

.branch-status-toggle[data-active='0'] {
  border-color: rgba(var(--v-theme-error), 0.28);
  background: rgba(var(--v-theme-error), 0.06);
}

.v-theme--dark .branch-status-toggle[data-active='1'] {
  background: rgba(var(--v-theme-success), 0.14);
}

.v-theme--dark .branch-status-toggle[data-active='0'] {
  background: rgba(var(--v-theme-error), 0.1);
}

.branch-status-toggle__lead {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  min-width: 0;
  flex: 1;
}

.branch-status-toggle__icon {
  flex-shrink: 0;
  width: 40px;
  height: 40px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.branch-status-toggle__icon--on {
  background: rgba(var(--v-theme-success), 0.18);
  color: rgb(var(--v-theme-success));
}

.branch-status-toggle__icon--off {
  background: rgba(var(--v-theme-error), 0.14);
  color: rgb(var(--v-theme-error));
}

.branch-status-toggle__copy {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.branch-status-toggle__title {
  font-weight: 700;
  font-size: 0.9375rem;
  color: rgb(var(--v-theme-on-surface));
}

.branch-status-toggle__hint {
  font-size: 0.8125rem;
  line-height: 1.45;
  color: rgba(var(--v-theme-on-surface), 0.68);
}

.branch-status-toggle__switch {
  flex-shrink: 0;
}

@media (max-width: 599px) {
  .branch-status-toggle {
    flex-direction: column;
    align-items: stretch;
    padding: 12px 14px;
  }

  .branch-status-toggle__switch {
    align-self: flex-end;
  }

  .branch-form-actions-mobile {
    padding-bottom: max(16px, env(safe-area-inset-bottom, 0px));
  }
}

@media (max-width: 959px) {
  .branch-form-page .form-actions-sticky {
    position: static;
    top: auto;
  }
}
</style>
