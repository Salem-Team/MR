<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'

const props = defineProps<{
  contact: {
    id: number
    name: string
    email: string | null
    phone: string | null
    message: string
    created_at: string
  }
}>()

definePage({
  meta: { layout: 'default' },
})

const form = useForm({
  name: props.contact.name,
  email: props.contact.email ?? '',
  phone: props.contact.phone ?? '',
  message: props.contact.message,
})

const submitting = ref(false)

function submit() {
  submitting.value = true
  form.put(`/landing/contacts/${props.contact.id}`, {
    preserveScroll: true,
    onFinish: () => { submitting.value = false },
  })
}
</script>

<template>
  <Head :title="`تعديل رسالة — ${contact.name}`" />
  <div dir="rtl">
    <VCard variant="flat">
      <VCardTitle class="d-flex align-center gap-2">
        <VIcon icon="tabler-edit" />
        تعديل الرسالة
      </VCardTitle>
      <VCardText>
        <form class="d-flex flex-column gap-4" @submit.prevent="submit">
          <VTextField
            v-model="form.name"
            label="الاسم"
            :error-messages="form.errors.name"
            density="comfortable"
            maxlength="255"
            show-counter
          />
          <VTextField
            v-model="form.email"
            type="email"
            label="البريد الإلكتروني (اختياري)"
            :error-messages="form.errors.email"
            density="comfortable"
          />
          <VTextField
            v-model="form.phone"
            label="الهاتف"
            :error-messages="form.errors.phone"
            density="comfortable"
            maxlength="30"
          />
          <VTextarea
            v-model="form.message"
            label="الرسالة"
            :error-messages="form.errors.message"
            density="comfortable"
            rows="4"
            maxlength="2000"
            show-counter
          />
          <div class="d-flex gap-2">
            <VBtn
              type="submit"
              color="primary"
              :loading="submitting"
              :disabled="form.processing"
            >
              حفظ التغييرات
            </VBtn>
            <VBtn
              variant="tonal"
              color="secondary"
              :href="`/landing/contacts/${contact.id}`"
              :component="Link"
            >
              إلغاء
            </VBtn>
          </div>
        </form>
      </VCardText>
    </VCard>
  </div>
</template>
