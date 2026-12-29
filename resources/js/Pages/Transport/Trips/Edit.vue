<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  projects: Array<{ id: number; name: string }>
  trip: {
    project_id: number | null
    id: number
    vehicle_id: number
    trip_name: string
    description: string | null
    trip_date: string
    start_time: string | null
    end_time: string | null
    origin: string | null
    destination: string | null
    distance_km: number | null
    cost: number
    driver_type: 'employee' | 'external'
    driver_id: number | null
    external_driver_name: string | null
    external_driver_phone: string | null
    external_driver_id_number: string | null
    notes: string | null
    payment_method?: string | null
    sections: Array<{
      name: string
      fields: Array<{ key: string; value: string }>
    }>
  }
  vehicles: Array<{ id: number; name: string; plate_number: string; type: string | null }>
  employees: Array<{ id: number; name: string; employee_code: string | null }>
}>()

const form = useForm({
  vehicle_id: props.trip.vehicle_id,
  trip_name: props.trip.trip_name,
  description: props.trip.description || '',
  trip_date: props.trip.trip_date,
  start_time: props.trip.start_time || '',
  end_time: props.trip.end_time || '',
  origin: props.trip.origin || '',
  destination: props.trip.destination || '',
  distance_km: props.trip.distance_km,
  cost: props.trip.cost,
  driver_type: props.trip.driver_type,
  driver_id: props.trip.driver_id,
  external_driver_name: props.trip.external_driver_name || '',
  external_driver_phone: props.trip.external_driver_phone || '',
  external_driver_id_number: props.trip.external_driver_id_number || '',
  notes: props.trip.notes || '',
  payment_method: (props.trip.payment_method ?? null) as string | null,
  bank_account_id: (props.trip.bank_account_id ?? null) as number | null,
  project_id: (props.trip.project_id ?? null) as number | null,
  sections: props.trip.sections || [] as Array<{
    name: string
    fields: Array<{ key: string; value: string }>
  }>,
})

const vehicleOptions = computed(() => [
  { title: 'اختر السيارة', value: null },
  ...props.vehicles.map(v => ({
    title: `${v.name} (${v.plate_number})${v.type ? ` - ${v.type}` : ''}`,
    value: v.id,
  })),
])

const employeeOptions = computed(() => [
  { title: 'اختر السائق', value: null },
  ...props.employees.map(emp => ({
    title: `${emp.name}${emp.employee_code ? ` (${emp.employee_code})` : ''}`,
    value: emp.id,
  })),
])

const durationMinutes = computed(() => {
  if (form.start_time && form.end_time && form.trip_date) {
    const start = new Date(`${form.trip_date}T${form.start_time}`)
    const end = new Date(`${form.trip_date}T${form.end_time}`)
    if (end > start)
      return Math.round((end.getTime() - start.getTime()) / (1000 * 60))
  }
  return null
})

function addSection() {
  form.sections.push({
    name: '',
    fields: [],
  })
}

function removeSection(index: number) {
  form.sections.splice(index, 1)
}

function addField(sectionIndex: number) {
  form.sections[sectionIndex].fields.push({
    key: '',
    value: '',
  })
}

function removeField(sectionIndex: number, fieldIndex: number) {
  form.sections[sectionIndex].fields.splice(fieldIndex, 1)
}

function submit() {
  form.put(`/transport/trips/${props.trip.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/transport/trips/${props.trip.id}`)
    },
  })
}
</script>

<template>
  <Head title="تعديل الرحلة" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>تعديل الرحلة</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.vehicle_id"
                  :items="vehicleOptions"
                  label="السيارة"
                  required
                  :error-messages="form.errors.vehicle_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.trip_name"
                  label="اسم الرحلة"
                  required
                  :error-messages="form.errors.trip_name"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="وصف الرحلة"
                  rows="2"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppDateTimePicker
                  v-model="form.trip_date"
                  label="تاريخ الرحلة"
                  required
                  :error-messages="form.errors.trip_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppDateTimePicker
                  v-model="form.start_time"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت البدء"
                  :error-messages="form.errors.start_time"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppDateTimePicker
                  v-model="form.end_time"
                  :config="{ enableTime: true, noCalendar: true }"
                  label="وقت الانتهاء"
                  :error-messages="form.errors.end_time"
                />
              </VCol>

              <VCol
                v-if="durationMinutes"
                cols="12"
              >
                <VAlert
                  type="info"
                  variant="tonal"
                >
                  المدة المحسوبة: {{ durationMinutes }} دقيقة
                </VAlert>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.origin"
                  label="نقطة الانطلاق"
                  :error-messages="form.errors.origin"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.destination"
                  label="الوجهة"
                  :error-messages="form.errors.destination"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.distance_km"
                  label="المسافة (كم)"
                  type="number"
                  min="0"
                  :error-messages="form.errors.distance_km"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.cost"
                  label="التكلفة"
                  type="number"
                  required
                  min="0"
                  :error-messages="form.errors.cost"
                />
              </VCol>

              <VCol cols="12">
                <VDivider class="my-4" />
                <VCardTitle class="pa-0 mb-4">
                  معلومات السائق
                </VCardTitle>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.driver_type"
                  :items="[
                    { title: 'موظف', value: 'employee' },
                    { title: 'خارجي', value: 'external' },
                  ]"
                  label="نوع السائق"
                  required
                  :error-messages="form.errors.driver_type"
                />
              </VCol>

              <VCol
                v-if="form.driver_type === 'employee'"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.driver_id"
                  :items="employeeOptions"
                  label="السائق"
                  required
                  :error-messages="form.errors.driver_id"
                />
              </VCol>

              <template v-if="form.driver_type === 'external'">
                <VCol
                  cols="12"
                  md="4"
                >
                  <AppTextField
                    v-model="form.external_driver_name"
                    label="اسم السائق الخارجي"
                    required
                    :error-messages="form.errors.external_driver_name"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="4"
                >
                  <AppTextField
                    v-model="form.external_driver_phone"
                    label="رقم الهاتف"
                    :error-messages="form.errors.external_driver_phone"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="4"
                >
                  <AppTextField
                    v-model="form.external_driver_id_number"
                    label="رقم الهوية"
                    :error-messages="form.errors.external_driver_id_number"
                  />
                </VCol>
              </template>

              <!-- Dynamic Sections -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <div class="d-flex align-center justify-space-between mb-4">
                  <VCardTitle class="pa-0">
                    أقسام إضافية
                  </VCardTitle>
                  <VBtn
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="addSection"
                  >
                    إضافة قسم جديد
                  </VBtn>
                </div>

                <VExpansionPanels
                  v-if="form.sections.length > 0"
                  class="mb-4"
                >
                  <VExpansionPanel
                    v-for="(section, sectionIndex) in form.sections"
                    :key="sectionIndex"
                  >
                    <VExpansionPanelTitle>
                      <div class="d-flex align-center justify-space-between w-100">
                        <span>{{ section.name || `قسم ${sectionIndex + 1}` }}</span>
                        <VBtn
                          icon
                          size="small"
                          color="error"
                          variant="text"
                          @click.stop="removeSection(sectionIndex)"
                        >
                          <VIcon
                            size="20"
                            icon="tabler-trash"
                          />
                        </VBtn>
                      </div>
                    </VExpansionPanelTitle>
                    <VExpansionPanelText>
                      <VRow>
                        <VCol cols="12">
                          <AppTextField
                            v-model="section.name"
                            label="اسم القسم"
                            required
                            placeholder="مثال: تفاصيل الوقود"
                          />
                        </VCol>
                        <VCol cols="12">
                          <div class="d-flex align-center justify-space-between mb-2">
                            <span class="text-body-2">الحقول</span>
                            <VBtn
                              size="small"
                              variant="tonal"
                              prepend-icon="tabler-plus"
                              @click="addField(sectionIndex)"
                            >
                              إضافة حقل
                            </VBtn>
                          </div>
                          <VCard
                            v-if="section.fields.length > 0"
                            variant="outlined"
                          >
                            <VCardText>
                              <VList>
                                <VListItem
                                  v-for="(field, fieldIndex) in section.fields"
                                  :key="fieldIndex"
                                >
                                  <VRow class="align-center">
                                    <VCol
                                      cols="12"
                                      md="5"
                                    >
                                      <AppTextField
                                        v-model="field.key"
                                        label="اسم الحقل"
                                        placeholder="مثال: كمية الوقود"
                                        required
                                        density="compact"
                                      />
                                    </VCol>
                                    <VCol
                                      cols="12"
                                      md="6"
                                    >
                                      <AppTextField
                                        v-model="field.value"
                                        label="القيمة"
                                        placeholder="مثال: 50 لتر"
                                        density="compact"
                                      />
                                    </VCol>
                                    <VCol
                                      cols="12"
                                      md="1"
                                    >
                                      <VBtn
                                        icon
                                        size="small"
                                        color="error"
                                        variant="text"
                                        @click="removeField(sectionIndex, fieldIndex)"
                                      >
                                        <VIcon
                                          size="20"
                                          icon="tabler-trash"
                                        />
                                      </VBtn>
                                    </VCol>
                                  </VRow>
                                </VListItem>
                              </VList>
                            </VCardText>
                          </VCard>
                          <VAlert
                            v-else
                            type="info"
                            variant="tonal"
                          >
                            لا توجد حقول. اضغط "إضافة حقل" لإضافة حقول key-value
                          </VAlert>
                        </VCol>
                      </VRow>
                    </VExpansionPanelText>
                  </VExpansionPanel>
                </VExpansionPanels>

                <VAlert
                  v-else
                  type="info"
                  variant="tonal"
                >
                  يمكنك إضافة أقسام ديناميكية لتسجيل معلومات إضافية
                </VAlert>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppAutocomplete
                  v-model="form.project_id"
                  :items="projects.map(p => ({ title: p.name, value: p.id }))"
                  label="المشروع (اختياري)"
                  clearable
                  :error-messages="form.errors.project_id"
                />
              </VCol>

              <VCol cols="12" md="6">
                <PaymentMethodSelect
                  v-model="form.payment_method"
                  basic
                  v-model:bank-account-id="form.bank_account_id"
                  :bank-error-messages="form.errors.bank_account_id"
                  clearable
                  :error-messages="form.errors.payment_method"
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
                    @click="router.visit(`/transport/trips/${props.trip.id}`)"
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
