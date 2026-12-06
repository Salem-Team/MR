<script setup lang="ts">
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'
import { useBranding } from '@/composables/useBranding'

const { releaseVersion } = useBranding()
</script>

<template>
  <footer class="auth-login__footer">
    <a
      href="https://rootk-eg.com/"
      target="_blank"
      rel="noopener noreferrer"
      class="auth-login__footer-link"
      aria-label="ROOTK Systems — rootk-eg.com"
    >
      <RootkMarkIcon class="auth-login__footer-rootk-icon" />
      <span>Developed by ROOTK SYSTEMS — تطوير بواسطة روتك سيستمز</span>
    </a>
    <span class="auth-login__footer-version" dir="ltr">{{ releaseVersion }}</span>
  </footer>
</template>
