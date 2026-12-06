<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import SiteIconPicker from '@/components/site/SiteIconPicker.vue'

const props = defineProps<{ item: any }>()

definePage({ meta: { layout: 'default' } })

const form = useForm({
  title: props.item?.title ?? '',
  slug: props.item?.slug ?? '',
  description: props.item?.description ?? '',
  meta_title: props.item?.meta_title ?? '',
  meta_description: props.item?.meta_description ?? '',
  icon: props.item?.icon ?? 'tabler-briefcase',
  category: props.item?.category ?? '',
  sort_order: props.item?.sort_order ?? 0,
  is_active: props.item?.is_active ?? true,
})
</script>

<template>
  <Head title="تعديل الخدمة" />
  <div dir="rtl" class="site-services-page site-admin-fill">
    <VCard variant="flat" class="mb-6 service-hero">
      <VCardText class="pa-5 pa-md-7">
        <div class="d-flex align-center justify-space-between flex-wrap gap-3">
          <div class="d-flex align-center gap-3 min-w-0">
            <Link href="/site/services" class="v-btn v-btn--icon v-btn--variant-text flex-shrink-0">
              <VIcon icon="tabler-arrow-right" />
            </Link>
            <div class="min-w-0">
              <h1 class="text-h4 font-weight-bold mb-1">
                تعديل الخدمة
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                حدّث البيانات واختر أيقونة احترافية من مكتبة الأيقونات.
              </p>
            </div>
          </div>
          <VChip size="small" color="primary" variant="tonal">
            <VIcon icon="tabler-edit" start size="16" /> تعديل مباشر
          </VChip>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="service-form-card">
      <VCardText class="pa-5 pa-md-7">
        <form class="d-flex flex-column gap-4" @submit.prevent="form.put(`/site/services/${props.item.id}`)">
          <AppTextField v-model="form.title" label="عنوان الخدمة" density="comfortable" :error-messages="form.errors.title" required />
          <AppTextField v-model="form.slug" label="Slug" density="comfortable" :error-messages="form.errors.slug" hint="للصفحة العامة /services/{slug}" />
          <AppTextField v-model="form.description" label="الوصف" density="comfortable" :error-messages="form.errors.description" type="textarea" rows="3" />
          <AppTextField v-model="form.meta_title" label="عنوان SEO (اختياري)" density="comfortable" :error-messages="form.errors.meta_title" />
          <AppTextField v-model="form.meta_description" label="وصف SEO (اختياري)" density="comfortable" :error-messages="form.errors.meta_description" type="textarea" rows="2" />

          <SiteIconPicker
            v-model="form.icon"
            label="أيقونة الخدمة"
            hint="اختر أيقونة احترافية كما ستظهر في صفحة الخدمات واللاندينغ"
            :allow-empty="false"
            default-icon="tabler-briefcase"
            :max-height="340"
          />

          <AppTextField v-model="form.category" label="التصنيف" density="comfortable" :error-messages="form.errors.category" />
          <AppTextField v-model.number="form.sort_order" type="number" label="ترتيب العرض" density="comfortable" :error-messages="form.errors.sort_order" min="0" />
          <VSwitch v-model="form.is_active" label="نشط" color="primary" />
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
