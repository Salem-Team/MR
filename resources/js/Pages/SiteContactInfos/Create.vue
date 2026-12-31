<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

const props = defineProps<{ types: Record<string, string> }>()

definePage({ meta: { layout: 'default' } })

const form = useForm({
  type: 'phone_mobile',
  label: '',
  value: '',
  value_extra: '',
  slug: '',
  locality: '',
  governorate: '',
  telephone: '',
  sort_order: 0,
  is_active: true,
})

const typeOptions = Object.entries(props.types).map(([k, v]) => ({ value: k, title: v }))
const isBranch = computed(() => form.type === 'branch')

const valueLabel = computed(() => {
  if (form.type === 'email') return 'البريد الإلكتروني'
  if (form.type === 'phone_mobile' || form.type === 'phone_landline') return 'رقم الهاتف'
  if (form.type === 'branch') return 'العنوان الكامل'
  return 'القيمة'
})

const extraLabel = computed(() => {
  if (form.type === 'phone_mobile') return 'رقم واتساب (دولي بدون +)'
  if (form.type === 'phone_landline') return 'رقم الاتصال لـ tel'
  if (form.type === 'branch') return 'رابط فتح الخريطة (Google Maps)'
  return 'قيمة إضافية'
})
</script>

<template>
  <Head title="إضافة عنصر اتصال" />
  <div dir="rtl" class="site-admin-fill">
    <VCard variant="flat" class="mb-6 contact-hero-card" elevation="0">
      <VCardText>
        <div class="d-flex align-center gap-3">
          <Link href="/site/contact-infos" class="v-btn v-btn--icon v-btn--variant-text">
            <VIcon icon="tabler-arrow-right" />
          </Link>
          <div>
            <h1 class="text-h4 font-weight-bold mb-1">
              إضافة عنصر اتصال
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              التعديلات تظهر مباشرة في الموقع الخارجي وصفحات الفروع
            </p>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="contact-form-card" elevation="0">
      <VCardText>
        <form class="d-flex flex-column gap-4" @submit.prevent="form.post('/site/contact-infos')">
          <AppSelect
            v-model="form.type"
            :items="typeOptions"
            label="نوع العنصر"
            density="comfortable"
            :error-messages="form.errors.type"
          />

          <AppTextField
            v-model="form.label"
            :label="isBranch ? 'اسم الفرع' : 'التسمية (اختياري)'"
            density="comfortable"
            :error-messages="form.errors.label"
            :hint="isBranch ? 'مثال: فرع فيصل' : undefined"
            :persistent-hint="isBranch"
          />

          <AppTextField
            v-model="form.value"
            :label="valueLabel"
            density="comfortable"
            :error-messages="form.errors.value"
            required
            :hint="isBranch ? 'اكتب العنوان الكامل كما سيظهر للزائر' : undefined"
            :persistent-hint="isBranch"
          />

          <template v-if="isBranch">
            <div class="d-flex flex-wrap gap-4">
              <AppTextField
                v-model="form.locality"
                label="المنطقة / الحي"
                density="comfortable"
                class="flex-grow-1"
                :error-messages="form.errors.locality"
                hint="مثال: فيصل"
                persistent-hint
              />
              <AppTextField
                v-model="form.governorate"
                label="المحافظة"
                density="comfortable"
                class="flex-grow-1"
                :error-messages="form.errors.governorate"
                hint="مثال: الجيزة"
                persistent-hint
              />
            </div>
            <AppTextField
              v-model="form.telephone"
              label="هاتف الفرع"
              density="comfortable"
              :error-messages="form.errors.telephone"
              hint="يظهر في صفحة الفرع وزر اتصل الآن"
              persistent-hint
            />
            <AppTextField
              v-model="form.slug"
              label="رابط الفرع (اختياري)"
              density="comfortable"
              dir="ltr"
              :error-messages="form.errors.slug"
              hint="بالإنجليزية فقط — مثال: faisal-giza. إن تُرك فارغاً يُولَّد تلقائياً."
              persistent-hint
            />
          </template>

          <AppTextField
            v-model="form.value_extra"
            :label="extraLabel"
            density="comfortable"
            :error-messages="form.errors.value_extra"
            :hint="isBranch
              ? 'رابط فتح الموقع على الخرائط (ليس كود iframe). كود التضمين من إعدادات الفوتر.'
              : 'موبايل: رقم واتساب دولي بدون +'"
            persistent-hint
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
            <Link href="/site/contact-infos" class="v-btn v-btn--variant-tonal">
              إلغاء
            </Link>
            <Link href="/locations" target="_blank" class="v-btn v-btn--variant-text">
              معاينة الفروع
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

.contact-hero-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08), rgba(var(--v-theme-info), 0.05));
}

.contact-form-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
}
</style>
