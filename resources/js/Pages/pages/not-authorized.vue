<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import pages401 from '@images/pages/401.png'
import miscMaskDark from '@images/pages/misc-mask-dark.png'
import miscMaskLight from '@images/pages/misc-mask-light.png'

import { useGenerateImageVariant } from '@core/composable/useGenerateImageVariant'

const props = defineProps<{ intended?: string }>()

definePage({
  alias: '/pages/misc/not-authorized',
  meta: {
    layout: 'blank',
    public: true,
  },
})

const authThemeMask = useGenerateImageVariant(miscMaskLight, miscMaskDark)
const { displayName } = useBranding()
const goHome = () => router.visit('/dashboard')
const goIntended = () => props.intended && router.visit(props.intended)
</script>

<template>
  <Head :title="`عدم وجود صلاحية | ${displayName}`">
    <meta name="description" :content="`ليس لديك صلاحية للوصول إلى هذه الصفحة. ${displayName}.`">
  </Head>
  <div class="misc-wrapper">
    <ErrorHeader
      status-code="403"
      title="لا يوجد صلاحية للوصول"
      description="You don’t have صلاحية لعرض هذه الصفحة."
    />

    <div class="d-flex gap-2 mb-11 flex-wrap justify-center">
      <VBtn color="primary" @click="goHome">
        لوحة التحكم
      </VBtn>
      <VBtn v-if="intended && intended !== '/dashboard'" variant="tonal" @click="goIntended">
        العودة للمحاولة
      </VBtn>
    </div>

    <!-- 👉 Image -->
    <div class="misc-avatar w-100 text-center">
      <VImg
        :src="pages401"
        alt="not autorized"
        :max-height="$vuetify.display.smAndDown ? 350 : 500"
        class="mx-auto"
      />
    </div>

    <img
      class="misc-footer-img d-none d-md-block"
      :src="authThemeMask"
      alt="misc-footer-img"
      height="320"
    >
  </div>
</template>

<style lang="scss">
@use "@core/scss/template/pages/misc.scss";
</style>
