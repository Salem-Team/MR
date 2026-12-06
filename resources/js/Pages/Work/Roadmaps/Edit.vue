<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  roadmap: any
  projects: Array<{ id: number; name: string; code: string }>
}>()

definePage({
  meta: {
    layout: 'default',
  },
})

const form = useForm({
  name: props.roadmap.name,
  description: props.roadmap.description || '',
  type: props.roadmap.type || 'project',
  project_id: props.roadmap.project_id ?? props.roadmap.project?.id ?? null,
  status: props.roadmap.status,
  start_date: props.roadmap.start_date,
  end_date: props.roadmap.end_date ?? '',
})

watch(() => form.type, (type) => {
  if (type === 'company')
    form.project_id = null
})

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'نشط', value: 'active' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

function submit() {
  const payload = { ...form.data() }
  if (payload.type === 'company')
    payload.project_id = null
  form.transform(() => payload).put(`/work/roadmap/${props.roadmap.id}`, { preserveScroll: true })
}

const goBack = () => router.visit(`/work/roadmap/${props.roadmap.id}`)
</script>

<template>
  <Head title="تعديل الخارطة الزمنية" />

  <div class="form-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <VCard class="page-header hero-card" variant="flat">
        <VCardText class="pa-5 pa-sm-6 pa-md-8">
          <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-4">
            <div class="d-flex align-center gap-4">
              <div class="header-icon-box">
                <VIcon icon="tabler-map-2" size="28" color="white" />
              </div>
              <div class="min-width-0">
                <h1 class="text-h4 text-sm-h3 font-weight-bold mb-1 mb-sm-2 text-white">
                  تعديل الخارطة الزمنية
                </h1>
                <p class="text-body-2 text-sm-body-1 mb-0 text-white opacity-90">
                  {{ roadmap.name }}
                </p>
              </div>
            </div>
            <VBtn
              variant="tonal"
              color="white"
              size="default"
              class="header-btn flex-shrink-0"
              prepend-icon="tabler-arrow-right"
              @click="goBack"
            >
              العودة للعرض
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <VCol cols="12" lg="8">
          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-info-circle" color="primary" size="22" />
                <h2 class="section-title__heading">
                  البيانات الأساسية
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.name"
                    label="الاسم *"
                    placeholder="اسم الخارطة الزمنية"
                    :error-messages="form.errors.name"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.type"
                    :items="[
                      { title: 'مشروع', value: 'project' },
                      { title: 'شركة', value: 'company' },
                    ]"
                    label="النوع *"
                    :error-messages="form.errors.type"
                  />
                </VCol>
                <VCol v-if="form.type === 'project'" cols="12" md="6">
                  <AppSelect
                    v-model="form.project_id"
                    :items="projects.map(p => ({ title: `${p.name} (${p.code})`, value: p.id }))"
                    label="المشروع *"
                    placeholder="اختر المشروع"
                    :error-messages="form.errors.project_id"
                  />
                </VCol>
                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description"
                    label="الوصف"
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
                <VIcon icon="tabler-calendar" color="primary" size="22" />
                <h2 class="section-title__heading">
                  التواريخ والحالة
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.status"
                    :items="statusOptions"
                    label="الحالة *"
                    :error-messages="form.errors.status"
                  />
                </VCol>
                <VCol cols="12" md="6" />
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="تاريخ البدء *"
                    :error-messages="form.errors.start_date"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="تاريخ الانتهاء"
                    :error-messages="form.errors.end_date"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" lg="4">
          <div class="form-actions-sticky">
            <div class="d-flex flex-column gap-2">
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
</style>
