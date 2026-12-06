<script setup lang="ts">
import BrandMark from '@/components/branding/BrandMark.vue'
import { h } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'

import { route } from 'ziggy-js'
import { useGenerateImageVariant } from '@core/composable/useGenerateImageVariant'
import { themeConfig } from '@themeConfig'

import authV2RegisterIllustrationBorderedDark from '@images/pages/auth-v2-register-illustration-bordered-dark.png'
import authV2RegisterIllustrationBorderedLight from '@images/pages/auth-v2-register-illustration-bordered-light.png'
import authV2RegisterIllustrationDark from '@images/pages/auth-v2-register-illustration-dark.png'
import authV2RegisterIllustrationLight from '@images/pages/auth-v2-register-illustration-light.png'
import authV2MaskDark from '@images/pages/misc-mask-dark.png'
import authV2MaskLight from '@images/pages/misc-mask-light.png'
import { VNodeRenderer } from '@/@layouts/components/VNodeRenderer'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const form = useForm({
  name: '',
  email: '',
  password: '',
  privacyPolicies: false,
})

const imageVariant = useGenerateImageVariant(authV2RegisterIllustrationLight,
  authV2RegisterIllustrationDark,
  authV2RegisterIllustrationBorderedLight,
  authV2RegisterIllustrationBorderedDark, true)

const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark)

const isPasswordVisible = ref(false)

function onSubmit() {
  form.post(route('register'), {
    onFinish: () => {
      form.reset('password')
    },
  })
}
</script>

<template>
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
            class="d-flex align-center justify-center w-100 h-100 auth-illustration-padding--compact"
          >
            <VImg
              max-width="500"
              :src="imageVariant"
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
          class="mt-12 pa-6"
        >
          <VCardText>
            <h4 class="text-h4 mb-1">
              Adventure starts here 🚀
            </h4>
            <p class="mb-0">
              Make your app management easy and fun!
            </p>
          </VCardText>

          <VCardText>
            <VForm @submit.prevent="onSubmit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- Username -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.name"
                    autofocus
                    label="Username"
                    placeholder="Johndoe"
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <!-- email -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.email"
                    label="Email"
                    type="email"
                    placeholder="johndoe@email.com"
                    :error-messages="form.errors.email"
                  />
                </VCol>

                <!-- password -->
                <VCol cols="12">
                  <AppTextField
                    v-model="form.password"
                    label="Password"
                    placeholder="············"
                    :type="isPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="form.errors.password"
                    @click:append-inner="isPasswordVisible = !isPasswordVisible"
                  />

                  <div class="d-flex align-center my-6">
                    <VCheckbox
                      id="privacy-policy"
                      v-model="form.privacyPolicies"
                      inline
                    />
                    <VLabel
                      for="privacy-policy"
                      style="opacity: 1;"
                    >
                      <span class="me-1 text-high-emphasis">I agree to</span>
                      <a
                        href="javascript:void(0)"
                        class="text-primary"
                      >privacy policy & terms</a>
                    </VLabel>
                  </div>

                  <VBtn
                    block
                    type="submit"
                    :disabled="form.processing"
                  >
                    Sign up
                  </VBtn>
                </VCol>

                <!-- create account -->
                <VCol
                  cols="12"
                  class="text-center text-base"
                >
                  <span class="d-inline-block">Already have an account?</span>
                  <Link
                    class="text-primary ms-1 d-inline-block"
                    :href="route('login')"
                  >
                    Sign in instead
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
