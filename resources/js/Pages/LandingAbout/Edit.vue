<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import SiteIconPicker from '@/components/site/SiteIconPicker.vue'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  kind?: 'feature' | 'process'
  feature: {
    id: number
    icon: string
    title: string
    description: string | null
    sort_order: number
    is_active: boolean
  }
}>()

definePage({ meta: { layout: 'default' } })

const kind = computed(() => props.kind === 'process' ? 'process' : 'feature')
const isProcess = computed(() => kind.value === 'process')
const pageTitle = computed(() => isProcess.value ? 'تعديل خطوة عمل' : 'تعديل ميزة')
const submitUrl = computed(() => isProcess.value
  ? `${ROUTES.LANDING_ABOUT}/process/${props.feature.id}`
  : `${ROUTES.LANDING_ABOUT}/features/${props.feature.id}`)

const form = useForm({
  icon: props.feature.icon || (isProcess.value ? 'tabler-circle-check' : 'tabler-award'),
  title: props.feature.title || '',
  description: props.feature.description || '',
  sort_order: props.feature.sort_order ?? 0,
  is_active: props.feature.is_active ?? true,
})
</script>

<template>
  <Head :title="pageTitle" />
  <div dir="rtl" class="lca-form">
    <header class="lca-form__hero mb-6">
      <Link :href="ROUTES.LANDING_ABOUT" class="lca-form__back">
        <VIcon icon="tabler-arrow-right" size="20" />
      </Link>
      <div>
        <p class="lca-form__eyebrow">{{ isProcess ? 'المنهجية' : 'لماذا نحن' }}</p>
        <h1 class="lca-form__title">{{ pageTitle }}</h1>
        <p class="lca-form__sub">حدّث الأيقونة والنصوص بنفس جودة واجهة الموقع</p>
      </div>
    </header>

    <VCard variant="flat" class="lca-form__card" elevation="0">
      <VCardText class="pa-5 pa-md-7">
        <form class="d-flex flex-column gap-5" @submit.prevent="form.put(submitUrl)">
          <FormFeedbackSummary :inertia-form="form" />

          <SiteIconPicker
            v-model="form.icon"
            :label="isProcess ? 'أيقونة الخطوة' : 'أيقونة الميزة'"
            hint="اختر من المكتبة المصنّفة — البحث يدعم العربية والإنجليزية"
            :allow-empty="false"
            :default-icon="isProcess ? 'tabler-circle-check' : 'tabler-award'"
            :max-height="360"
          />

          <AppTextField
            v-model="form.title"
            :label="isProcess ? 'عنوان الخطوة' : 'عنوان الميزة'"
            density="comfortable"
            required
            maxlength="200"
            :error-messages="form.errors.title"
          />
          <AppTextarea
            v-model="form.description"
            label="الوصف (اختياري)"
            density="comfortable"
            rows="3"
            auto-grow
            maxlength="500"
            :error-messages="form.errors.description"
          />
          <AppTextField
            v-model="form.sort_order"
            type="number"
            label="الترتيب"
            density="comfortable"
            :error-messages="form.errors.sort_order"
          />
          <VSwitch v-model="form.is_active" label="نشط (يظهر في الموقع)" color="primary" inset />

          <div class="lca-form__preview">
            <div class="lca-form__preview-icon">
              <VIcon :icon="form.icon || (isProcess ? 'tabler-circle-check' : 'tabler-award')" size="28" />
            </div>
            <div>
              <strong>{{ form.title || 'معاينة العنوان' }}</strong>
              <p>{{ form.description || 'الوصف يظهر هنا كما على الموقع' }}</p>
            </div>
          </div>

          <div class="d-flex gap-3 flex-wrap">
            <VBtn type="submit" color="primary" min-height="44" :loading="form.processing" prepend-icon="tabler-device-floppy">
              حفظ التعديلات
            </VBtn>
            <VBtn :href="ROUTES.LANDING_ABOUT" variant="tonal" min-height="44">
              إلغاء
            </VBtn>
          </div>
        </form>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.lca-form {
  width: 100%;
  padding: 4px 20px 28px;
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
}
.lca-form__hero {
  display: flex;
  align-items: flex-start;
  gap: 0.85rem;
  padding: 1.25rem 1.35rem;
  border-radius: 20px;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary) 50%, var(--brand-primary) 100%);
  color: #fff;
  box-shadow: 0 18px 40px rgba(var(--brand-secondary-rgb), 0.24);
}
.lca-form__back {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  flex-shrink: 0;
}
.lca-form__eyebrow {
  margin: 0 0 0.3rem;
  font-size: 0.75rem;
  font-weight: 700;
  opacity: 0.8;
}
.lca-form__title {
  margin: 0 0 0.3rem;
  font-size: 1.35rem;
  font-weight: 800;
}
.lca-form__sub {
  margin: 0;
  font-size: 0.875rem;
  opacity: 0.78;
}
.lca-form__card {
  border-radius: 18px !important;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.08);
  box-shadow: 0 10px 28px rgba(15, 23, 42, 0.04);
  max-width: 820px;
}
.lca-form__preview {
  display: flex;
  align-items: flex-start;
  gap: 0.85rem;
  padding: 1rem;
  border-radius: 16px;
  background: linear-gradient(145deg, rgba(var(--brand-primary-rgb), 0.06), var(--brand-surface-warm, #f7f9fc));
  border: 1px solid rgba(var(--brand-primary-rgb), 0.12);
  strong {
    display: block;
    color: var(--brand-secondary);
    font-weight: 800;
    margin-bottom: 0.25rem;
  }
  p {
    margin: 0;
    font-size: 0.875rem;
    color: rgba(var(--brand-secondary-rgb), 0.65);
    line-height: 1.6;
  }
}
.lca-form__preview-icon {
  width: 52px;
  height: 52px;
  border-radius: 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--brand-primary);
  background: rgba(var(--brand-primary-rgb), 0.12);
  flex-shrink: 0;
}
</style>
