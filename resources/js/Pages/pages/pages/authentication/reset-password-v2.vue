<script setup lang="ts">
import BrandMark from '@/components/branding/BrandMark.vue'
import { h } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'

import { route } from 'ziggy-js'
import { useGenerateImageVariant } from '@core/composable/useGenerateImageVariant'
import { VNodeRenderer } from '@layouts/components/VNodeRenderer'
import { themeConfig } from '@themeConfig'

import authV2ResetPasswordIllustrationDark from '@images/pages/auth-v2-reset-password-illustration-dark.png'
import authV2ResetPasswordIllustrationLight from '@images/pages/auth-v2-reset-password-illustration-light.png'
import authV2MaskDark from '@images/pages/misc-mask-dark.png'
import authV2MaskLight from '@images/pages/misc-mask-light.png'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  token: string
  email: string
}>()

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})


const { displayName } = useBranding()
const form = useForm({
  token: props.token,
  email: props.email,
  password: '',
  password_confirmation: '',
})

const authThemeImg = useGenerateImageVariant(authV2ResetPasswordIllustrationLight,
  authV2ResetPasswordIllustrationDark,
)

const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark)

const isPasswordVisible = ref(false)
const isConfirmPasswordVisible = ref(false)

function onSubmit() {
  form.post(route('password.update'), {
    onFinish: () => {
      form.reset('password', 'password_confirmation')
    },
  })
}
</script>

<template>
  <Head :title="`إعادة تعيين كلمة المرور | ${displayName}`">
    <meta name="description" :content="`إعادة تعيين كلمة المرور — ${displayName}. أدخل كلمة المرور الجديدة لحسابك.`">
  </Head>
  <div class="layout-wrapper layout-blank">
    <BrandMark href="/" title-class="auth-title" :size="40" />

    <VRow
      no-gutters
      class="auth-wrapper bg-surface"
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
              max-width="451"
              :src="authThemeImg"
              class="auth-illustration mt-16 mb-2"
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
              Reset Password 🔒
            </h4>
            <p class="mb-0">
              Your new password must be different from previously used passwords
            </p>
          </VCardText>

          <VCardText>
            <VForm @submit.prevent="onSubmit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- password -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.password"
                    autofocus
                    label="New Password"
                    placeholder="············"
                    :type="isPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="form.errors.password"
                    @click:append-inner="isPasswordVisible = !isPasswordVisible"
                  />
                </VCol>

                <!-- Confirm Password -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.password_confirmation"
                    label="Confirm Password"
                    placeholder="············"
                    :type="isConfirmPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isConfirmPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="form.errors.password_confirmation"
                    @click:append-inner="isConfirmPasswordVisible = !isConfirmPasswordVisible"
                  />
                </VCol>

                <!-- Set password -->
                <VCol cols="12">
                  <VBtn
                    block
                    type="submit"
                    :disabled="form.processing"
                  >
                    Set New Password
                  </VBtn>
                </VCol>

                <!-- back to login -->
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
                    <span>Back to login</span>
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
