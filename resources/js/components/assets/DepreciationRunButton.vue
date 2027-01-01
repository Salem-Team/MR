<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'

const open = ref(false)
const form = useForm({ period: new Date().toISOString().slice(0, 7) })
const run = () => form.post('/assets/depreciate', { preserveScroll: true, onSuccess: () => { open.value = false } })
</script>

<template>
  <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-calculator" @click="open = true">احتساب الإهلاك</VBtn>
  <FormDialogShell v-if="open" title="احتساب إهلاك شهر" :loading="form.processing" :max-width="420" @close="open = false" @submit="run">
    <p class="mb-3">يُنشأ قيد إهلاك لكل أصل مستحق. الأصل المسجَّل له قسط هذا الشهر لا يتكرر.</p>
    <AppTextField v-model="form.period" type="month" label="الشهر *" :error-messages="form.errors.period" />
  </FormDialogShell>
</template>
