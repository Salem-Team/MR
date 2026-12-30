<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  recentAttendances: Array<{
    id: number
    date: string
    check_in: string | null
    check_out: string | null
  }>
}>()

const form = useForm({
  attendance_id: null as number | null,
  date: new Date().toLocaleDateString('en-CA'),
  request_type: 'correction',
  requested_check_in: '',
  requested_check_out: '',
  reason: '',
})

const requestTypeOptions = [
  { title: 'تصحيح سجل موجود', value: 'correction' },
  { title: 'إدخال سجل مفقود', value: 'missing_entry' },
]

const showAttendanceSelection = computed(() => form.request_type === 'correction')
const showTimeFields = computed(() => form.request_type === 'correction' || form.request_type === 'missing_entry')

const attendanceOptions = computed(() => {
  return props.recentAttendances.map(att => ({
    title: `${att.date} - ${att.check_in || 'لا يوجد'} / ${att.check_out || 'لا يوجد'}`,
    value: att.id,
  }))
})

function selectAttendance(attendanceId: number) {
  const attendance = props.recentAttendances.find(a => a.id === attendanceId)
  if (attendance) {
    form.attendance_id = attendanceId
    form.date = attendance.date
    if (attendance.check_in)
      form.requested_check_in = attendance.check_in.substring(11, 16) // Extract time from datetime

    if (attendance.check_out)
      form.requested_check_out = attendance.check_out.substring(11, 16)
  }
}

function submit() {
  form.post('/hr/attendance/correction-request', {
    preserveScroll: true,
    onSuccess: () => {
      router.visit('/hr/attendance/correction-requests')
    },
  })
}
</script>

<template>
  <Head title="طلب تصحيح حضور" />

  <AppPageHeader
    title="طلب تصحيح حضور"
    icon="tabler-clock-edit"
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
                <AppSelect
                  v-model="form.request_type"
                  :items="requestTypeOptions"
                  label="نوع الطلب *"
                  required
                  :error-messages="form.errors.request_type"
                />
              </VCol>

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
                v-if="showAttendanceSelection && attendanceOptions.length > 0"
                cols="12"
              >
                <AppSelect
                  v-model="form.attendance_id"
                  :items="attendanceOptions"
                  label="اختر السجل المراد تصحيحه (اختياري)"
                  clearable
                  @update:model-value="selectAttendance"
                />
                <p class="text-caption text-medium-emphasis mt-2">
                  يمكنك اختيار سجل من السجلات الأخيرة أو ترك الحقل فارغاً
                </p>
              </VCol>

              <VCol
                v-if="showTimeFields"
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.requested_check_in"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت الحضور المطلوب"
                  :error-messages="form.errors.requested_check_in"
                />
              </VCol>

              <VCol
                v-if="showTimeFields"
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.requested_check_out"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت الانصراف المطلوب"
                  :error-messages="form.errors.requested_check_out"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.reason"
                  label="السبب *"
                  required
                  rows="4"
                  placeholder="يرجى توضيح سبب طلب التصحيح..."
                  :error-messages="form.errors.reason"
                />
              </VCol>

              <VCol cols="12">
                <VAlert
                  type="info"
                  variant="tonal"
                >
                  <p class="text-body-2 mb-0">
                    سيتم مراجعة طلبك من قبل الإدارة. سيتم إشعارك عند الموافقة أو الرفض.
                  </p>
                </VAlert>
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
                    @click="router.visit('/hr/attendance/correction-requests')"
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
