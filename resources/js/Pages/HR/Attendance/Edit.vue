<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import AttendanceLocations, { type AttendanceLocation } from '@/components/AttendanceLocations.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  attendance: {
    id: number
    user_id: number
    date: string
    check_in: string | null
    check_out: string | null
    work_from: string | null
    notes: string | null
    status: string
    locations?: AttendanceLocation[] | null
  }
  workSites: { id: number; name: string }[]
  employees: Array<{ id: number; name: string }>
}>()

// Extract time portion from datetime (HH:MM:SS or datetime) to HH:MM format
function extractTime(datetime: string | null): string {
  if (!datetime)
    return ''
  // If it's a full datetime (YYYY-MM-DD HH:MM:SS), extract time part
  // If it's just time (HH:MM:SS or HH:MM), use as is
  const timeMatch = datetime.match(/(\d{2}:\d{2})(:\d{2})?/)
  return timeMatch ? timeMatch[1] : ''
}

const form = useForm({
  date: props.attendance.date,
  check_in: extractTime(props.attendance.check_in),
  check_out: extractTime(props.attendance.check_out),
  work_from: props.attendance.work_from || 'office',
  notes: props.attendance.notes || '',
  status: props.attendance.status,
  locations: (props.attendance.locations ?? []).map(l => ({ label: l.label, work_site_id: l.work_site_id ?? null, map_url: l.map_url ?? null })) as AttendanceLocation[],
})

const workFromOptions = [
  { title: 'مكتب', value: 'office' },
  { title: 'عن بُعد', value: 'remote' },
  { title: 'مكتب وعن بُعد', value: 'hybrid' },
]

const statusOptions = [
  { title: 'حاضر', value: 'present' },
  { title: 'غائب', value: 'absent' },
  { title: 'متأخر', value: 'late' },
  { title: 'في إجازة', value: 'on_leave' },
]

function submit() {
  form.put(`/hr/attendance/${props.attendance.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      // Redirect to show page after successful update
      window.location.href = `/hr/attendance/${props.attendance.id}`
    },
  })
}
</script>

<template>
  <Head title="تعديل سجل حضور" />

  <AppPageHeader
    title="تعديل سجل حضور"
    icon="tabler-edit"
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
                  label="التاريخ"
                  required
                  :error-messages="form.errors.date"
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
                  required
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.check_in"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت الحضور"
                  required
                  :error-messages="form.errors.check_in"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.check_out"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت الانصراف"
                  :error-messages="form.errors.check_out"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.work_from"
                  :items="workFromOptions"
                  label="مكان العمل"
                  :error-messages="form.errors.work_from"
                />
              </VCol>

              <VCol
                v-if="!['office', 'hybrid'].includes(form.work_from) || form.locations.length"
                cols="12"
              >
                <AttendanceLocations
                  v-model="form.locations"
                  :work-sites="workSites"
                  :errors="form.errors"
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
                    حفظ
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit(`/hr/attendance/${attendance.id}`)"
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
