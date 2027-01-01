<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const form = useForm({
  date: new Date().toLocaleDateString('en-CA'),
  start_time: '',
  end_time: '',
  /** يجب أن تطابق قيم enum في DB وقواعد التحقق في ShortLeaveRequestController */
  type: 'other' as 'half_day' | 'early_leave' | 'late_arrival' | 'other',
  reason: '',
  attachment: null as File | File[] | null,
})

type ShortLeaveType = 'half_day' | 'early_leave' | 'late_arrival' | 'other'

const typeOptions: { title: string; value: ShortLeaveType }[] = [
  { title: 'نصف يوم', value: 'half_day' },
  { title: 'انصراف مبكر', value: 'early_leave' },
  { title: 'تأخر عن الحضور', value: 'late_arrival' },
  { title: 'أخرى', value: 'other' },
]

const ALLOWED_TYPES: readonly ShortLeaveType[] = ['half_day', 'early_leave', 'late_arrival', 'other']

/** VSelect أحياناً يمرّر كائن العنصر؛ FormData قد يفسد النوع — نضمن سلسلة صالحة للـ backend */
function coerceShortLeaveType(raw: unknown): ShortLeaveType {
  if (typeof raw === 'string' && (ALLOWED_TYPES as readonly string[]).includes(raw))
    return raw as ShortLeaveType
  if (raw && typeof raw === 'object' && 'value' in raw) {
    const v = (raw as { value: unknown }).value
    if (typeof v === 'string' && (ALLOWED_TYPES as readonly string[]).includes(v))
      return v as ShortLeaveType
  }
  return 'other'
}

const calculateDuration = computed(() => {
  if (!form.start_time || !form.end_time)
    return 0

  const [startHours, startMinutes] = form.start_time.split(':').map(Number)
  const [endHours, endMinutes] = form.end_time.split(':').map(Number)

  const startTotal = startHours * 60 + startMinutes
  const endTotal = endHours * 60 + endMinutes

  return endTotal - startTotal
})

function submit() {
  form.clearErrors()
  form.type = coerceShortLeaveType(form.type)

  const att = form.attachment
  const hasFile
    = att instanceof File
    || (Array.isArray(att) && att.some(f => f instanceof File))

  form.post('/hr/short-leave-requests', {
    preserveScroll: true,
    forceFormData: hasFile,
    onSuccess: () => {
      form.reset()
      form.type = 'other'
    },
  })
}
</script>

<template>
  <Head title="طلب إجازة قصيرة جديد" />

  <AppPageHeader
    title="طلب إجازة قصيرة جديد"
    icon="tabler-clock-plus"
  />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.date"
                  label="التاريخ *"
                  required
                  :error-messages="form.errors.date"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.type"
                  :items="typeOptions"
                  item-title="title"
                  item-value="value"
                  label="نوع الإجازة *"
                  required
                  :error-messages="form.errors.type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.start_time"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="من وقت"
                  required
                  :error-messages="form.errors.start_time"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.end_time"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="إلى وقت"
                  required
                  :error-messages="form.errors.end_time"
                />
              </VCol>

              <VCol
                v-if="calculateDuration > 0"
                cols="12"
              >
                <VAlert
                  type="info"
                  variant="tonal"
                >
                  المدة المتوقعة: {{ Math.floor(calculateDuration / 60) }} ساعة و {{ calculateDuration % 60 }} دقيقة
                </VAlert>
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.reason"
                  label="السبب *"
                  required
                  rows="4"
                  :error-messages="form.errors.reason"
                />
              </VCol>

              <VCol cols="12">
                <AppFileInput
                  v-model="form.attachment"
                  label="مرفق (اختياري)"
                  accept=".pdf,.jpg,.jpeg,.png"
                  :error-messages="form.errors.attachment"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    إرسال الطلب
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit('/hr/short-leave-requests')"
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
  </VRow>
</template>
