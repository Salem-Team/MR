<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  settings: {
    map_enabled: boolean
    map_height_px: number
    map_embed_url: string
    map_external_url: string
    footer_tagline: string
    footer_intro: string
    heading_about: string
    heading_services: string
    heading_quick_links: string
    heading_contact: string
    show_vendor_credit: boolean
  }
  footerTablesReady?: boolean
}>()

definePage({ meta: { layout: 'default' } })

const { hasPermission } = usePermission()
const page = usePage()
const tablesReady = computed(() => props.footerTablesReady !== false)

const form = useForm({
  map_enabled: props.settings.map_enabled,
  map_height_px: props.settings.map_height_px,
  map_embed_url: props.settings.map_embed_url ?? '',
  map_external_url: props.settings.map_external_url ?? '',
  footer_tagline: props.settings.footer_tagline ?? '',
  footer_intro: props.settings.footer_intro ?? '',
  heading_about: props.settings.heading_about ?? '',
  heading_services: props.settings.heading_services ?? '',
  heading_quick_links: props.settings.heading_quick_links ?? '',
  heading_contact: props.settings.heading_contact ?? '',
  show_vendor_credit: props.settings.show_vendor_credit,
})

function save() {
  form.put('/landing/footer', { preserveScroll: true })
}

const flashSuccess = () => (page.props.flash as { success?: string })?.success
const flashError = () => (page.props.flash as { error?: string })?.error
</script>

<template>
  <Head title="الفوتر والخريطة — الصفحة الرئيسية" />
  <div dir="rtl" class="site-admin-fill">
    <VAlert v-if="flashSuccess()" type="success" variant="tonal" class="mb-4" closable>
      {{ flashSuccess() }}
    </VAlert>
    <VAlert v-if="flashError()" type="error" variant="tonal" class="mb-4" closable>
      {{ flashError() }}
    </VAlert>
    <VAlert
      v-if="!tablesReady"
      type="warning"
      variant="tonal"
      prominent
      class="mb-4"
    >
      <div class="text-body-2">
        <strong>جدول الإعدادات غير موجود.</strong>
        نفّذ على السيرفر:
        <code class="mx-1 px-1 rounded text-caption" style="background: rgba(var(--v-theme-on-surface), 0.08)">php artisan migrate</code>
        ثم أعد تحميل الصفحة.
      </div>
    </VAlert>

    <VCard variant="flat" class="mb-6 footer-panel footer-panel--header" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VAvatar color="primary" variant="tonal" size="44" rounded="lg">
            <VIcon icon="tabler-layout-bottombar" size="26" />
          </VAvatar>
          <div>
            <h1 class="text-h5 font-weight-bold mb-1">
              الفوتر والخريطة
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              تحكم كامل في خريطة التضمين، الارتفاع، النصوص وعناوين الأعمدة في أسفل الصفحة الرئيسية
            </p>
          </div>
        </div>
        <VBtn
          variant="tonal"
          color="primary"
          prepend-icon="tabler-external-link"
          min-height="44"
          :href="ROUTES.LANDING"
          target="_blank"
          rel="noopener"
        >
          عرض الموقع
        </VBtn>
      </VCardText>
    </VCard>

    <form @submit.prevent="save">
      <VCard class="mb-6 footer-panel" variant="flat">
        <VCardTitle class="text-h6 d-flex align-center gap-2 pa-5 pb-2">
          <VAvatar color="info" variant="tonal" size="36" rounded="lg">
            <VIcon icon="tabler-map-2" size="20" />
          </VAvatar>
          الخريطة (iframe)
        </VCardTitle>
        <VDivider class="mx-4" />
        <VCardText class="d-flex flex-column gap-4 pt-4">
          <VSwitch
            v-model="form.map_enabled"
            label="إظهار الخريطة في الفوتر"
            color="primary"
            inset
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <VSlider
            v-model="form.map_height_px"
            :min="200"
            :max="700"
            :step="20"
            label="ارتفاع الخريطة (بكسل)"
            thumb-label
            color="primary"
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <AppTextarea
            v-model="form.map_embed_url"
            label="رابط تضمين الخريطة (src للـ iframe)"
            hint="يجب أن يبدأ بـ https — انسخ «رابط التضمين» من Google Maps أو OpenStreetMap."
            persistent-hint
            rows="3"
            auto-grow
            :error-messages="form.errors.map_embed_url"
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <AppTextField
            v-model="form.map_external_url"
            label="رابط «فتح في الخرائط» (اختياري)"
            hint="يُفتح في تبويب جديد؛ إن تُرك فارغاً يُستخدم رابط الفرع من معلومات الاتصال إن وُجد."
            :error-messages="form.errors.map_external_url"
            :disabled="!hasPermission('landing.footer.edit')"
          />
        </VCardText>
      </VCard>

      <VCard class="mb-6 footer-panel" variant="flat">
        <VCardTitle class="text-h6 d-flex align-center gap-2 pa-5 pb-2">
          <VAvatar color="secondary" variant="tonal" size="36" rounded="lg">
            <VIcon icon="tabler-typography" size="20" />
          </VAvatar>
          نصوص الفوتر وعناوين الأعمدة
        </VCardTitle>
        <VDivider class="mx-4" />
        <VCardText class="d-flex flex-column gap-4 pt-4">
          <AppTextField
            v-model="form.heading_about"
            label="عنوان عمود «عن المكتب»"
            placeholder="عن المكتب"
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <AppTextarea
            v-model="form.footer_intro"
            label="نص تعريفي تحت العنوان (عن المكتب)"
            hint="يظهر في العمود الأول؛ إن تُرك فارغاً يُعرض اسم المكتب من إعدادات العلامة."
            rows="3"
            auto-grow
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <AppTextField
            v-model="form.footer_tagline"
            label="سطر الوصف تحت الشعار"
            placeholder="خدمات واستشارات..."
            :disabled="!hasPermission('landing.footer.edit')"
          />
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.heading_services"
                label="عنوان عمود الخدمات"
                placeholder="الخدمات"
                :disabled="!hasPermission('landing.footer.edit')"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.heading_quick_links"
                label="عنوان عمود الروابط"
                placeholder="روابط سريعة"
                :disabled="!hasPermission('landing.footer.edit')"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.heading_contact"
                label="عنوان عمود التواصل"
                placeholder="تواصل معنا"
                :disabled="!hasPermission('landing.footer.edit')"
              />
            </VCol>
          </VRow>
        </VCardText>
      </VCard>

      <div class="d-flex flex-wrap gap-3">
        <VBtn
          type="submit"
          color="primary"
          size="large"
          :loading="form.processing"
          :disabled="!hasPermission('landing.footer.edit')"
        >
          حفظ الإعدادات
        </VBtn>
      </div>
    </form>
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

.footer-panel {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
  overflow: hidden;
  transition: box-shadow 0.2s ease;

  &:hover {
    box-shadow: 0 4px 20px rgba(15, 23, 42, 0.07);
  }
}

.footer-panel--header {
  border-radius: 16px !important;
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
}
</style>
