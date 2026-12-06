<script setup lang="ts">
import BrandMark from '@/components/branding/BrandMark.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { route } from 'ziggy-js'
import { useGenerateImageVariant } from '@core/composable/useGenerateImageVariant'
import authV2ForgotPasswordIllustrationDark from '@images/pages/auth-v2-forgot-password-illustration-dark.png'
import authV2ForgotPasswordIllustrationLight from '@images/pages/auth-v2-forgot-password-illustration-light.png'
import authV2MaskDark from '@images/pages/misc-mask-dark.png'
import authV2MaskLight from '@images/pages/misc-mask-light.png'
import { VNodeRenderer } from '@layouts/components/VNodeRenderer'
import { themeConfig } from '@themeConfig'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})


const { displayName } = useBranding()
const form = useForm({
  email: '',
  full_name: '',
  phone: '',
  preferred_contact_method: 'either',
  notes: '',
})

const authThemeImg = useGenerateImageVariant(
  authV2ForgotPasswordIllustrationLight,
  authV2ForgotPasswordIllustrationDark,
)

const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark)

function onSubmit() {
  form.post(route('password.email'))
}
</script>

<template>
  <Head :title="`طلب استعادة كلمة المرور | ${displayName}`">
    <meta name="description" content="أرسل طلب استعادة كلمة المرور وسيقوم فريق الإدارة بمراجعة الطلب والتواصل معك بشكل آمن وسريع.">
  </Head>
  <div class="layout-wrapper layout-blank">
    <BrandMark href="/" title-class="auth-title" :size="40" />

    <VRow
      class="auth-wrapper bg-surface"
      no-gutters
    >
      <VCol
        md="8"
        class="d-none d-md-flex"
      >
        <div class="position-relative bg-background w-100 me-0">
          <div
            class="d-flex align-center justify-center w-100 h-100 auth-illustration-padding"
          >
            <VImg
              max-width="468"
              :src="authThemeImg"
              class="auth-illustration mt-16 mb-2 flip-in-rtl"
            />
          </div>

          <img
            class="auth-footer-mask flip-in-rtl"
            :src="authThemeMask"
            alt="auth-footer-mask"
            height="280"
            width="100"
          >
        </div>
      </VCol>

      <VCol
        cols="12"
        md="4"
        class="auth-card-v2 d-flex align-center justify-center"
      >
        <VCard
          flat
          :max-width="500"
          class="mt-12 mt-sm-0 pa-6"
        >
          <VCardText>
            <h4 class="text-h4 mb-1">
              طلب استعادة كلمة المرور
            </h4>
            <p class="mb-2 text-body-2 text-medium-emphasis">
              لأعلى مستوى أمان، يتم مراجعة الطلب من الإدارة ثم التواصل معك مباشرة.
            </p>
            <p class="mb-0 text-caption text-medium-emphasis">
              أدخل بياناتك الأساسية بدقة لتسريع التنفيذ.
            </p>
          </VCardText>

          <VCardText>
            <VForm @submit.prevent="onSubmit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- email -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.email"
                    autofocus
                    label="البريد الإلكتروني"
                    placeholder="name@company.com"
                    type="email"
                    :error-messages="form.errors.email"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.full_name"
                    label="الاسم (اختياري)"
                    placeholder="الاسم كما هو مسجل"
                    :error-messages="form.errors.full_name"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.phone"
                    label="رقم الهاتف (اختياري)"
                    placeholder="01xxxxxxxxx"
                    type="tel"
                    :error-messages="form.errors.phone"
                  />
                </VCol>

                <VCol cols="12">
                  <AppSelect
                    v-model="form.preferred_contact_method"
                    label="طريقة التواصل المفضلة"
                    :items="[
                      { title: 'أي وسيلة متاحة', value: 'either' },
                      { title: 'البريد الإلكتروني', value: 'email' },
                      { title: 'الهاتف', value: 'phone' },
                    ]"
                    item-title="title"
                    item-value="value"
                    :error-messages="form.errors.preferred_contact_method"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.notes"
                    label="ملاحظات إضافية (اختياري)"
                    placeholder="يمكنك إضافة أي معلومات تساعد الإدارة على التحقق السريع."
                    rows="3"
                    auto-grow
                    :error-messages="form.errors.notes"
                  />
                </VCol>

                <VCol cols="12">
                  <VBtn
                    block
                    type="submit"
                    :disabled="form.processing"
                  >
                    {{ form.processing ? 'جارٍ إرسال الطلب...' : 'إرسال الطلب للإدارة' }}
                  </VBtn>
                </VCol>

                <VCol cols="12">
                  <Link
                    class="d-flex align-center justify-center"
                    :href="route('login')"
                  >
                    <VIcon
                      icon="tabler-chevron-left"
                      size="20"
                      class="me-1 flip-in-rtl"
                    />
                    <span>العودة لتسجيل الدخول</span>
                  </Link>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss">
@use "@core/scss/template/pages/page-auth.scss";

.layout-wrapper.layout-blank {
  flex-direction: column;
  min-height: 100vh;
  display: flex;
}
</style>
