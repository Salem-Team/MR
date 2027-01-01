<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import AttendanceLocations, { type AttendanceLocation } from '@/components/AttendanceLocations.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  users: Array<{ id: number; name: string; employee_code: string | null }>
  canSelectUser: boolean
  workSites: { id: number; name: string }[]
}>()

const form = useForm({
  user_id: props.canSelectUser ? null as number | null : (props.users.length > 0 ? props.users[0].id : null),
  date: new Date().toLocaleDateString('en-CA'),
  check_in: '',
  check_out: '',
  work_from: 'office',
  notes: '',
  locations: [] as AttendanceLocation[],
})

const workFromOptions = [
  { title: 'مكتب', value: 'office' },
  { title: 'عن بُعد', value: 'remote' },
  { title: 'مكتب وعن بُعد', value: 'hybrid' },
]

function submit() {
  form.post('/hr/attendance', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="إضافة سجل حضور" />

  <AppPageHeader
    title="إضافة سجل حضور"
    icon="tabler-calendar-plus"
  />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                v-if="canSelectUser"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.user_id"
                  :items="users.map(u => ({ title: `${u.name}${u.employee_code ? ` (${u.employee_code})` : ''}`, value: u.id }))"
                  label="الموظف *"
                  :required="canSelectUser"
                  :disabled="!canSelectUser"
                  :error-messages="form.errors.user_id"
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
                    @click="$inertia.visit('/hr/attendance')"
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
