<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { visitOptionsWithOptionalFile } from '@/composables/useVisitOptionsWithOptionalFile'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { safeRoute } from '@/utils/route'

const props = defineProps<{
  leaveTypes: Array<{ id: number; name: string; name_ar: string | null; requires_attachment?: boolean }>
  leaveBalance?: Array<{
    id: number
    leave_type_id: number
    remaining: number
    total_allocated: number
    used: number
    carried_forward: number
    leaveType: { name: string; name_ar: string | null }
  }>
  employee?: { id: number; name: string } | null
  date?: string | null
  team?: Array<{ id: number; name: string; employee_code: string | null }>
}>()

const teamItems = computed(() => [
  { title: 'لنفسي', value: null },
  ...(props.team ?? []).map(u => ({ title: u.employee_code ? `${u.name} (${u.employee_code})` : u.name, value: u.id })),
])

// إعادة تحميل الصفحة ليظهر رصيد الموظف المختار
function pickEmployee(id: number | null) {
  router.get(safeRoute('hr.leaves.create'), id ? { user_id: id } : {})
}

const attachmentFiles = ref<File[]>([])

const form = useForm({
  user_id: props.employee?.id ?? null,
  leave_type_id: null as number | null,
  start_date: props.date ?? '',
  end_date: props.date ?? '',
  reason: '',
  attachment: null as File | null,
  is_paid: false,
})

function handleFileChange(files: File | File[]) {
  const fileArray = Array.isArray(files) ? files : [files]
  if (fileArray && fileArray.length > 0) {
    form.attachment = fileArray[0]
    attachmentFiles.value = fileArray
  }
  else {
    form.attachment = null
    attachmentFiles.value = []
  }
}

const leaveTypeItems = computed(() =>
  props.leaveTypes.map(lt => ({ title: lt.name_ar || lt.name, value: lt.id })),
)

const needsProof = computed(() =>
  !!props.leaveTypes.find(lt => lt.id === form.leave_type_id)?.requires_attachment,
)

function submit() {
  form.post(safeRoute('hr.leaves.store'), visitOptionsWithOptionalFile(form.attachment, {
    preserveScroll: true,
  }))
}
</script>

<template>
  <Head title="طلب إجازة جديد" />

  <VContainer fluid class="fill-height justify-center pa-0 page-content-shell leaves-form-page">
    <VRow justify="center">
      <VCol cols="12" md="10" lg="8">
        <AppPageHeader
          title="طلب إجازة جديد"
          icon="tabler-calendar-plus"
        >
          <template #actions>
            <VBtn
              variant="text"
              color="secondary"
              prepend-icon="tabler-arrow-left"
              @click="router.visit(safeRoute('hr.leaves.index'))"
            >
              رجوع
            </VBtn>
          </template>
        </AppPageHeader>

        <AppSelect
          v-if="props.team?.length"
          :model-value="props.employee?.id ?? null"
          :items="teamItems"
          label="الموظف"
          class="mb-6"
          @update:model-value="pickEmployee"
        />

        <!-- Balance Info -->
        <div v-if="props.leaveBalance && props.leaveBalance.length > 0" class="mb-6">
          <h6 class="text-h6 mb-3 text-medium-emphasis">
            رصيد الإجازات
          </h6>
          <VRow>
            <VCol
              v-for="balance in props.leaveBalance"
              :key="balance.id"
              cols="12"
              sm="6"
              md="4"
            >
              <VCard border class="balance-card">
                <VCardText>
                  <div class="d-flex align-center justify-space-between mb-2">
                    <span class="text-subtitle-1 font-weight-medium">
                      {{ balance.leaveType?.name_ar || balance.leaveType?.name }}
                    </span>
                    <VAvatar color="primary" variant="tonal" size="32" rounded>
                      <VIcon icon="tabler-chart-pie" size="18" />
                    </VAvatar>
                  </div>

                  <div class="d-flex justify-space-between align-center text-caption text-medium-emphasis mb-1">
                    <span>الإجمالي: {{ balance.total_allocated + balance.carried_forward }}</span>
                    <span>المستخدم: {{ balance.used }}</span>
                  </div>

                  <VDivider class="my-2" />

                  <div class="d-flex align-center justify-space-between mt-2">
                    <span class="text-caption">المتبقي</span>
                    <span class="text-h6 font-weight-bold text-primary">
                      {{ balance.remaining }} <span class="text-body-2 text-medium-emphasis">يوم</span>
                    </span>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </div>

        <DsEmptyState
          v-else
          class="mb-6"
          title="لا رصيد إجازات متاح"
          description="لم يُفعّل لك رصيد إجازات في النظام — تواصل مع الموارد البشرية لتخصيص الرصيد أو مراجعة السياسة."
          icon="tabler-calendar-off"
        />

        <VCard class="pa-2">
          <VCardText class="px-6 py-4">
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VAlert v-if="props.employee" type="info" variant="tonal" density="compact" class="mb-4">
                طلب إجازة للموظف: {{ props.employee.name }}
              </VAlert>

              <VRow>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.leave_type_id"
                    :items="leaveTypeItems"
                    label="نوع الإجازة *"
                    placeholder="اختر نوع الإجازة"
                    required
                    :error-messages="form.errors.leave_type_id"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <div class="d-flex h-100 align-center">
                    <VCheckbox
                      v-model="form.is_paid"
                      label="إجازة مدفوعة الأجر"
                      color="primary"
                      hide-details
                    />
                  </div>
                </VCol>

                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="من تاريخ *"
                    placeholder="YYYY-MM-DD"
                    required
                    :error-messages="form.errors.start_date"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="إلى تاريخ *"
                    placeholder="YYYY-MM-DD"
                    required
                    :error-messages="form.errors.end_date"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.reason"
                    label="سبب الإجازة"
                    placeholder="سبب طلب الإجازة (اختياري)"
                    rows="4"
                    :error-messages="form.errors.reason"
                    auto-grow
                  />
                </VCol>

                <VCol cols="12">
                  <AppFileInput
                    v-model="attachmentFiles"
                    :label="needsProof ? 'الإثبات المرضي (روشتة أو تقرير طبي) *' : 'المرفقات'"
                    :placeholder="needsProof ? 'قم بإرفاق الإثبات المرضي' : 'قم بإرفاق ملف (اختياري)'"
                    :required="needsProof"
                    prepend-icon=""
                    prepend-inner-icon="tabler-paperclip"
                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                    :error-messages="form.errors.attachment"
                    show-size
                    variant="outlined"
                    @update:model-value="handleFileChange"
                  />
                  <div class="text-caption text-medium-emphasis mt-1">
                    الملفات المسموحة: PDF, JPG, PNG, DOC (Max 5MB)
                  </div>
                </VCol>

                <VCol v-if="Object.keys(form.errors).length > 0" cols="12">
                  <VAlert type="error" variant="tonal" border="start" density="compact" class="mb-0">
                    <div v-for="(error, key) in form.errors" :key="key" class="text-caption">
                      {{ Array.isArray(error) ? error.join(', ') : error }}
                    </div>
                  </VAlert>
                </VCol>

                <VCol cols="12" class="mt-4">
                  <div class="d-flex gap-4 justify-end">
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      size="large"
                      @click="router.visit(safeRoute('hr.leaves.index'))"
                    >
                      إلغاء
                    </VBtn>
                    <VBtn
                      type="submit"
                      color="primary"
                      size="large"
                      :loading="form.processing"
                      prepend-icon="tabler-send"
                    >
                      إرسال الطلب
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </VContainer>
</template>

<style lang="scss" scoped>
.leaves-form-page {
  padding-block: clamp(0.5rem, 2vw, 1.25rem);
}

.balance-card {
    transition: all 0.2s ease-in-out;
    background: rgb(var(--v-theme-surface));

    &:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        border-color: rgb(var(--v-theme-primary));
    }
}
</style>
