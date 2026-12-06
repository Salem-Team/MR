<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import SiteIconPicker from '@/components/site/SiteIconPicker.vue'

definePage({ meta: { layout: 'default' } })

const form = useForm({
  title: '',
  slug: '',
  description: '',
  meta_title: '',
  meta_description: '',
  icon: 'tabler-briefcase',
  category: '',
  sort_order: 0,
  is_active: true,
})
</script>

<template>
  <Head title="إضافة خدمة" />
  <div dir="rtl" class="site-services-page site-admin-fill">
    <VCard variant="flat" class="mb-6 service-hero" elevation="0">
      <VCardText>
        <div class="d-flex align-center gap-3">
          <Link href="/site/services" class="v-btn v-btn--icon v-btn--variant-text">
            <VIcon icon="tabler-arrow-right" />
          </Link>
          <h1 class="text-h4 font-weight-bold">
            إضافة خدمة
          </h1>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="service-form-card" elevation="0">
      <VCardText>
        <form class="d-flex flex-column gap-4" @submit.prevent="form.post('/site/services')">
          <AppTextField v-model="form.title" label="عنوان الخدمة" density="comfortable" :error-messages="form.errors.title" required />
          <AppTextField v-model="form.slug" label="Slug (اختياري)" density="comfortable" :error-messages="form.errors.slug" hint="بالإنجليزية للرابط العام، مثل tax-returns — يُولَّد تلقائياً إن تُرك فارغاً" />
          <AppTextField v-model="form.description" label="الوصف" density="comfortable" :error-messages="form.errors.description" type="textarea" rows="3" />
          <AppTextField v-model="form.meta_title" label="عنوان SEO (اختياري)" density="comfortable" :error-messages="form.errors.meta_title" hint="يظهر في نتائج Google؛ إن تُرك يُستخدم عنوان الخدمة" />
          <AppTextField v-model="form.meta_description" label="وصف SEO (اختياري)" density="comfortable" :error-messages="form.errors.meta_description" type="textarea" rows="2" hint="حتى 320 حرفاً تقريباً" />
          <SiteIconPicker
            v-model="form.icon"
            label="أيقونة الخدمة"
            hint="اختر أيقونة احترافية كما ستظهر في صفحة الخدمات واللاندينغ"
            :allow-empty="false"
            default-icon="tabler-briefcase"
            :max-height="340"
          />
          <AppTextField v-model="form.category" label="التصنيف (اختياري)" density="comfortable" :error-messages="form.errors.category" />
          <AppTextField v-model.number="form.sort_order" type="number" label="ترتيب العرض" density="comfortable" :error-messages="form.errors.sort_order" min="0" />
          <VSwitch v-model="form.is_active" label="نشط (يظهر في الموقع)" color="primary" />
          <div class="d-flex gap-2">
            <VBtn type="submit" color="primary" :loading="form.processing">
              حفظ
            </VBtn>
            <Link href="/site/services" class="v-btn v-btn--variant-tonal">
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

.service-hero {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08), rgba(var(--v-theme-info), 0.05));
}

.service-form-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
}
</style>
