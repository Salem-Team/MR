<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3'
import PlatformShell from '@/components/platform/PlatformShell.vue'

const mustChange = (usePage().props.admin as { must_change_password: boolean } | null)?.must_change_password
const form = useForm({ current_password: '', password: '', password_confirmation: '' })

function submit() {
  form.put('/password', { onError: () => form.reset() })
}
</script>

<template>
  <PlatformShell
    title="تغيير كلمة المرور"
    icon="tabler-lock"
    :subtitle="mustChange ? 'كلمة المرور الحالية مؤقتة. اختر كلمة مرور جديدة للمتابعة.' : undefined"
  >
    <VCard class="glass-card password-card" variant="flat">
      <form class="password-form" @submit.prevent="submit">
        <AppTextField v-model="form.current_password" type="password" label="كلمة المرور الحالية" autocomplete="current-password" :error-messages="form.errors.current_password" />
        <AppTextField v-model="form.password" type="password" label="كلمة المرور الجديدة" hint="10 أحرف على الأقل، حروف وأرقام" persistent-hint autocomplete="new-password" :error-messages="form.errors.password" />
        <AppTextField v-model="form.password_confirmation" type="password" label="تأكيد كلمة المرور" autocomplete="new-password" />
        <VBtn type="submit" size="large" :loading="form.processing">
          حفظ
        </VBtn>
      </form>
    </VCard>
  </PlatformShell>
</template>

<style scoped>
.password-card { max-inline-size: 520px; }
.password-form { display: grid; gap: 20px; padding: 24px; }
</style>
