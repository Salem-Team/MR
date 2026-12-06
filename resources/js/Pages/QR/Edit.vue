<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  qrCode: {
    id: number
    title: string
    content: string
    type: string
    status: string
    size: number
    margin: number
    backgroundColor: string
    foregroundColor: string
    expiresAt: string | null
    notes: string | null
    qrImageUrl: string | null
  }
}>()

const form = useForm({
  title: props.qrCode.title,
  content: props.qrCode.content,
  type: props.qrCode.type,
  status: props.qrCode.status,
  size: props.qrCode.size,
  margin: props.qrCode.margin,
  background_color: props.qrCode.backgroundColor,
  foreground_color: props.qrCode.foregroundColor,
  expires_at: props.qrCode.expiresAt,
  notes: props.qrCode.notes || '',
})

const typeOptions = [
  { title: 'نص', value: 'text' },
  { title: 'رابط', value: 'url' },
  { title: 'واي فاي', value: 'wifi' },
  { title: 'هاتف', value: 'phone' },
  { title: 'رسالة نصية', value: 'sms' },
  { title: 'واتساب', value: 'whatsapp' },
  { title: 'بريد إلكتروني', value: 'email' },
  { title: 'بطاقة اتصال', value: 'vcard' },
  { title: 'موقع جغرافي', value: 'location' },
]

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'منتهي', value: 'expired' },
]

function submit() {
  form.put(`/qr/${props.qrCode.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/qr/${props.qrCode.id}`)
    },
  })
}
</script>

<template>
  <Head :title="`تعديل رمز QR: ${qrCode.title}`" />

  <VRow>
    <VCol
      cols="12"
      md="8"
    >
      <VCard>
        <VCardTitle>تعديل رمز QR</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="form.title"
                  label="العنوان"
                  required
                  :error-messages="form.errors.title"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.type"
                  :items="typeOptions"
                  label="نوع رمز QR"
                  required
                  :error-messages="form.errors.type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة"
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.content"
                  label="المحتوى"
                  required
                  rows="4"
                  :error-messages="form.errors.content"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.size"
                  label="حجم رمز QR (بكسل)"
                  type="number"
                  min="100"
                  max="1000"
                  :error-messages="form.errors.size"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.margin"
                  label="الهامش"
                  type="number"
                  min="0"
                  max="100"
                  :error-messages="form.errors.margin"
                />
              </VCol>

              <VCol
                cols="12"
                md="2"
              >
                <AppTextField
                  v-model="form.background_color"
                  label="لون الخلفية"
                  type="color"
                  :error-messages="form.errors.background_color"
                />
              </VCol>

              <VCol
                cols="12"
                md="2"
              >
                <AppTextField
                  v-model="form.foreground_color"
                  label="لون المقدمة"
                  type="color"
                  :error-messages="form.errors.foreground_color"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.expires_at"
                  label="تاريخ انتهاء الصلاحية (اختياري)"
                  :error-messages="form.errors.expires_at"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="form.errors.notes"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    حفظ التغييرات
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit(`/qr/${qrCode.id}`)"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>

    <VCol
      cols="12"
      md="4"
    >
      <VCard variant="tonal">
        <VCardTitle>معاينة</VCardTitle>
        <VDivider />
        <VCardText class="text-center">
          <div
            v-if="qrCode.qrImageUrl"
            class="mb-4"
          >
            <img
              :src="qrCode.qrImageUrl"
              :alt="qrCode.title"
              class="text-truncate-max w-100"
            >
          </div>
          <VAlert
            v-else
            type="info"
            variant="tonal"
          >
            سيتم إنشاء صورة رمز QR بعد الحفظ
          </VAlert>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
