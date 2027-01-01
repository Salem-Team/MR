<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

definePage({ meta: { layout: 'default' } })

const form = useForm({
  name: '',
  show_name: true,
  icon: 'tabler-building',
  logo: null as File | null,
  sort_order: 0,
  is_active: true,
})

const selectedLogoPreview = computed(() => {
  if (!form.logo)
    return null
  return URL.createObjectURL(form.logo)
})
</script>

<template>
  <Head title="إضافة عنصر — يثق بنا" />
  <div dir="rtl" class="trust-form-page site-admin-fill">
    <VCard variant="flat" class="mb-6 trust-panel" elevation="0">
      <VCardText>
        <div class="d-flex align-center gap-3">
          <Link href="/landing/trust" class="v-btn v-btn--icon v-btn--variant-text">
            <VIcon icon="tabler-arrow-right" />
          </Link>
          <h1 class="text-h4 font-weight-bold">
            إضافة شعار أو جهة
          </h1>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="trust-form-card" elevation="0">
      <VCardText class="pa-5 pa-md-7">
        <form class="d-flex flex-column gap-4" @submit.prevent="form.post('/landing/trust/partners', { forceFormData: true })">
          <FormFeedbackSummary :inertia-form="form" />
          <AppTextField
            v-model="form.name"
            label="الاسم (يُستخدم للوصولية؛ يمكن أن يكون اسم شركة أو «شريك استراتيجي»)"
            density="comfortable"
            :error-messages="form.errors.name"
            maxlength="255"
            required
          />
          <VSwitch
            v-model="form.show_name"
            label="إظهار اسم الشركة في الموقع"
            color="primary"
            inset
            :hint="form.show_name ? 'سيظهر الاسم أسفل الشعار بشكل احترافي.' : 'سيظهر الشعار/الأيقونة فقط بدون الاسم.'"
            persistent-hint
          />
          <AppFileInput
            accept="image/png,image/jpeg,image/webp,image/svg+xml"
            label="لوجو الشركة (اختياري)"
            density="comfortable"
            prepend-icon="tabler-photo"
            show-size
            clearable
            :error-messages="form.errors.logo"
            @update:model-value="(files) => form.logo = Array.isArray(files) ? (files[0] ?? null) : (files as File | null)"
          />
          <div class="logo-preview-box">
            <div class="text-caption text-medium-emphasis mb-2">
              معاينة الشعار
            </div>
            <VAvatar rounded size="120" class="mx-auto d-flex align-center justify-center" variant="tonal" color="primary">
              <VImg v-if="selectedLogoPreview" :src="selectedLogoPreview" cover />
              <VIcon v-else :icon="form.icon || 'tabler-building'" size="48" />
            </VAvatar>
          </div>
          <AppTextField
            v-model="form.icon"
            label="أيقونة احتياطية (اختياري)"
            density="comfortable"
            :error-messages="form.errors.icon"
            hint="تظهر فقط إذا لم يتم رفع لوجو"
          />
          <AppTextField
            v-model.number="form.sort_order"
            type="number"
            label="ترتيب العرض"
            density="comfortable"
            :error-messages="form.errors.sort_order"
            min="0"
          />
          <VSwitch v-model="form.is_active" label="نشط (يظهر في الموقع)" color="primary" />
          <div class="d-flex gap-2">
            <VBtn type="submit" color="primary" :loading="form.processing">
              حفظ
            </VBtn>
            <Link href="/landing/trust" class="v-btn v-btn--variant-tonal">
              إلغاء
            </Link>
          </div>
        </form>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.site-admin-fill {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  box-sizing: border-box;

  @media (max-width: 1100px) {
    padding: 4px 14px 22px;
  }

  @media (max-width: 680px) {
    padding: 2px 8px 18px;
  }
}

.trust-panel {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
}

.trust-form-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
}
.logo-preview-box { border: 1px dashed rgba(var(--v-theme-primary), .35); border-radius: 14px; padding: 12px; text-align: center; background: rgba(var(--v-theme-surface), .65); }
</style>
