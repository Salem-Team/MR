<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  project: any
  clients: Array<{ id: number; name: string; company: string | null; email?: string | null; client_number?: number | null }>
  users: Array<{ id: number; name: string; email: string }>
  team_member_ids: number[]
  can_optional_honorarium?: boolean
}>()

const canOptionalHonorarium = computed(() => Boolean(props.can_optional_honorarium))

/** عنوان القائمة: رقم العميل ثم الاسم ثم الشركة — بنفس ترتيب سجل العملاء القادم من السيرفر */
const clientSelectItems = computed(() =>
  (props.clients ?? []).map((c) => {
    const name = String(c.name ?? '').trim()
    const company = c.company ? String(c.company).trim() : ''
    const base = company ? `${name} — ${company}` : name
    const number = c.client_number ? `${c.client_number} · ` : ''
    return { title: `${number}${base}` || `#${c.id}`, value: c.id }
  }),
)

// Helper to format date for input
function formatDate(dateValue: any) {
  if (!dateValue)
    return ''
  const date = new Date(dateValue)
  if (Number.isNaN(date.getTime()))
    return dateValue
  return date.toISOString().split('T')[0]
}

const form = useForm({
  code: props.project.code,
  name: props.project.name,
  description: props.project.description || '',
  government_entity: props.project.government_entity || '',
  city: props.project.city || '',
  client_id: props.project.client_id,
  status: props.project.status,
  start_date: formatDate(props.project.start_date),
  end_date: formatDate(props.project.end_date),
  budget: props.project.budget || {
    fees: 0,
    honorarium: 0,
    total: 0,
  },
  currency: props.project.currency || 'EGP',
  project_manager_id: props.project.project_manager_id,
  team_members: props.team_member_ids,
  renewal_reminder_date: formatDate(props.project.renewal_reminder_date) || '',
  renewal_note: props.project.renewal_note || '',
  attachments: [] as File[],
})

// Auto-calculate budget total
watch([() => form.budget.fees, () => form.budget.honorarium], ([fees, honorarium]) => {
  form.budget.total = (Number(fees) || 0) + (Number(honorarium) || 0)
})

watch(
  () => form.project_manager_id,
  (id) => {
    if (id == null || id === '')
      return
    const n = Number(id)
    if (Number.isNaN(n))
      return
    if (!form.team_members.includes(n))
      form.team_members = [...form.team_members, n]
  },
)

const statusOptions = [
  { title: 'قيد التخطيط', value: 'planning' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'متوقف', value: 'on_hold' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

function onFilesChange(event: File[] | File | null) {
  const list = Array.isArray(event) ? event : event ? [event] : []
  form.attachments = list
}

const existingAttachments = computed(() => props.project.attachments ?? [])

function submit() {
  form.transform(data => ({
    ...data,
    _method: 'PUT',
  })).post(`/work/projects/${props.project.id}`, {
    forceFormData: true,
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="تعديل المشروع" />

  <div class="project-edit-page pb-10">
    <!-- Header Section -->
    <div class="d-flex align-center justify-space-between mb-6">
      <div>
        <div class="d-flex align-center gap-2 mb-1">
          <VIcon icon="tabler-edit" color="primary" size="28" />
          <h1 class="text-h4 font-weight-black letter-spacing-tight">
            تعديل المشروع
          </h1>
        </div>
        <p class="text-body-1 text-medium-emphasis mb-0">
          تحديث بيانات المشروع: <span class="font-weight-bold text-primary">{{ props.project.code }}</span>
        </p>
      </div>
      <div class="d-flex gap-3">
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-left"
          @click="router.visit(`/work/projects/${project.id}`)"
        >
          رجوع
        </VBtn>
        <VBtn
          color="primary"
          prepend-icon="tabler-device-floppy"
          :loading="form.processing"
          @click="submit"
        >
          حفظ التعديلات
        </VBtn>
      </div>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <!-- Left Column: Primary Data -->
        <VCol cols="12" lg="8">
          <VRow>
            <!-- General Info -->
            <VCol cols="12">
              <VCard class="glass-morph mb-6" elevation="0">
                <VCardItem class="pb-0">
                  <template #prepend>
                    <VAvatar size="40" color="primary" variant="tonal" class="me-3">
                      <VIcon icon="tabler-info-circle" size="24" />
                    </VAvatar>
                  </template>
                  <VCardTitle class="text-h6 font-weight-bold">
                    المعلومات الأساسية
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-6">
                  <VRow>
                    <VCol cols="12" md="4">
                      <AppTextField
                        v-model="form.code"
                        label="كود المشروع"
                        required
                        placeholder="PRJ-0000"
                        :error-messages="form.errors.code"
                      />
                    </VCol>
                    <VCol cols="12" md="8">
                      <AppTextField
                        v-model="form.name"
                        label="اسم المشروع"
                        required
                        placeholder="أدخل اسم المشروع..."
                        :error-messages="form.errors.name"
                      />
                    </VCol>
                    <VCol cols="12" md="6">
                      <AppAutocomplete
                        v-model="form.client_id"
                        :items="clientSelectItems"
                        label="العميل"
                        placeholder="ابحث بالرقم أو الاسم أو الشركة…"
                        clearable
                        :error-messages="form.errors.client_id"
                      />
                    </VCol>
                    <VCol cols="12" md="6">
                      <AppSelect
                        v-model="form.status"
                        :items="statusOptions"
                        label="حالة المشروع"
                        required
                        :error-messages="form.errors.status"
                      />
                    </VCol>
                    <VCol cols="12">
                      <AppTextarea
                        v-model="form.description"
                        label="وصف المشروع"
                        rows="4"
                        placeholder="تفاصيل المشروع..."
                        :error-messages="form.errors.description"
                      />
                    </VCol>
                    <VCol cols="12" md="6">
                      <AppTextField
                        v-model="form.government_entity"
                        label="الجهة / الجهة الحكومية"
                        placeholder="اكتب اسم الجهة يدوياً…"
                        prepend-inner-icon="tabler-building"
                        :error-messages="form.errors.government_entity"
                      />
                    </VCol>
                    <VCol cols="12" md="6">
                      <AppTextField
                        v-model="form.city"
                        label="المدينة"
                        placeholder="اكتب اسم المدينة يدوياً…"
                        prepend-inner-icon="tabler-map-pin"
                        :error-messages="form.errors.city"
                      />
                    </VCol>
                  </VRow>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Attachments -->
            <VCol cols="12">
              <VCard class="glass-morph" elevation="0">
                <VCardItem class="pb-0">
                  <template #prepend>
                    <VAvatar size="40" color="info" variant="tonal" class="me-3">
                      <VIcon icon="tabler-paperclip" size="24" />
                    </VAvatar>
                  </template>
                  <VCardTitle class="text-h6 font-weight-bold">
                    المرفقات والملفات
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-6">
                  <!-- Existing Attachments -->
                  <div v-if="existingAttachments.length > 0" class="mb-6">
                    <p class="text-subtitle-2 font-weight-bold mb-3">
                      المرفقات الحالية
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                      <div
                        v-for="att in existingAttachments"
                        :key="att.id"
                        class="attachment-chip d-flex align-center pa-2 rounded border attachment-chip-responsive"
                      >
                        <VIcon
                          :icon="att.mime_type?.startsWith('image/') ? 'tabler-photo' : 'tabler-file-text'"
                          color="info"
                          size="24"
                          class="me-2"
                        />
                        <div class="overflow-hidden flex-grow-1 min-w-0">
                          <p class="text-caption font-weight-bold mb-0 text-truncate attachment-filename">
                            {{ att.original_filename }}
                          </p>
                        </div>
                        <VSpacer />
                        <VBtn icon="tabler-external-link" size="x-small" variant="text" :href="att.view_url" target="_blank" />
                      </div>
                    </div>
                  </div>

                  <!-- Upload New -->
                  <div>
                    <p class="text-subtitle-2 font-weight-bold mb-3 text-medium-emphasis">
                      رفع مرفقات جديدة
                    </p>
                    <VFileInput
                      label="اسحب وأفلت الملفات هنا أو اضغط للاختيار"
                      multiple
                      prepend-inner-icon="tabler-upload"
                      prepend-icon=""
                      variant="outlined"
                      class="custom-file-input mb-2"
                      :error-messages="form.errors.attachments"
                      @update:model-value="onFilesChange"
                    />
                    <p class="text-caption text-medium-emphasis">
                      <VIcon icon="tabler-info-circle-filled" size="14" class="me-1" />
                      يدعم (PDF, Excel, Word, Images). الحد الأقصى 10 ميجا لكل ملف.
                    </p>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </VCol>

        <!-- Right Column: Secondary Data -->
        <VCol cols="12" lg="4">
          <VRow>
            <!-- Timeline -->
            <VCol cols="12">
              <VCard class="glass-morph mb-6" elevation="0">
                <VCardItem class="pb-0">
                  <template #prepend>
                    <VAvatar size="40" color="success" variant="tonal" class="me-3">
                      <VIcon icon="tabler-calendar" size="24" />
                    </VAvatar>
                  </template>
                  <VCardTitle class="text-h6 font-weight-bold">
                    الجدول الزمني
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-6">
                  <AppDateTimePicker
                    v-model="form.start_date"
                    label="تاريخ البدء"
                    required
                    class="mb-4"
                    :error-messages="form.errors.start_date"
                  />
                  <AppDateTimePicker
                    v-model="form.end_date"
                    label="تاريخ الانتهاء"
                    :error-messages="form.errors.end_date"
                  />
                  <AppDateTimePicker
                    v-model="form.renewal_reminder_date"
                    label="تاريخ تذكير التجديد / المراجعة (مثلاً بعد 5 سنوات)"
                    class="mt-4"
                    :error-messages="form.errors.renewal_reminder_date"
                  />
                  <AppTextarea
                    v-model="form.renewal_note"
                    label="وصف التذكير (اختياري)"
                    rows="2"
                    placeholder="مثال: مراجعة عقد المشروع، تجديد ترخيص، موعد مع العميل…"
                    class="mt-3"
                    :error-messages="form.errors.renewal_note"
                  />
                  <p class="text-caption text-medium-emphasis mt-2 mb-0">
                    يظهر الموعد في التقويم ويُرسل إشعار يوم التاريخ (مرة واحدة) لمدير المشروع وأعضاء الفريق.
                  </p>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Finance -->
            <VCol cols="12">
              <VCard class="glass-morph mb-6" elevation="0">
                <VCardItem class="pb-0">
                  <template #prepend>
                    <VAvatar size="40" color="warning" variant="tonal" class="me-3">
                      <VIcon icon="tabler-currency-dollar" size="24" />
                    </VAvatar>
                  </template>
                  <VCardTitle class="text-h6 font-weight-bold">
                    الميزانية والمالية
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-6">
                  <VRow>
                    <VCol cols="12">
                      <AppTextField
                        v-model.number="form.budget.fees"
                        label="الرسوم"
                        type="number"
                        placeholder="0.00"
                        suffix="EGP"
                        :error-messages="(form.errors as any)['budget.fees']"
                      />
                    </VCol>
                    <VCol cols="12">
                      <AppTextField
                        v-model.number="form.budget.honorarium"
                        label="الأتعاب"
                        type="number"
                        placeholder="0.00"
                        suffix="EGP"
                        :required="!canOptionalHonorarium"
                        :hint="canOptionalHonorarium ? undefined : 'مطلوب ما لم تُمنح صلاحية تجاوز إلزام الأتعاب'"
                        persistent-hint
                        :error-messages="(form.errors as any)['budget.honorarium']"
                      />
                    </VCol>
                    <VCol cols="12">
                      <AppTextField
                        v-model.number="form.budget.total"
                        label="إجمالي الميزانية"
                        type="number"
                        readonly
                        bg-color="rgba(var(--v-theme-primary), 0.05)"
                        class="font-weight-bold total-budget-field"
                        placeholder="0.00"
                        :error-messages="(form.errors as any)['budget.total']"
                      />
                    </VCol>
                    <VCol cols="12">
                      <AppTextField
                        v-model="form.currency"
                        label="العملة"
                        placeholder="EGP, USD..."
                        :error-messages="form.errors.currency"
                      />
                    </VCol>
                  </VRow>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Team Assignment -->
            <VCol cols="12">
              <VCard class="glass-morph" elevation="0">
                <VCardItem class="pb-0">
                  <template #prepend>
                    <VAvatar size="40" color="secondary" variant="tonal" class="me-3">
                      <VIcon icon="tabler-users" size="24" />
                    </VAvatar>
                  </template>
                  <VCardTitle class="text-h6 font-weight-bold">
                    إدارة الفريق
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-6">
                  <AppSelect
                    v-model="form.project_manager_id"
                    :items="users.map(u => ({ title: u.name, value: u.id }))"
                    label="مدير المشروع (موظف)"
                    placeholder="اختر المدير"
                    class="mb-4"
                    :error-messages="form.errors.project_manager_id"
                  />
                  <VDivider class="mb-4 d-none" />
                  <AppSelect
                    v-model="form.team_members"
                    :items="users.map(u => ({ title: u.name, value: u.id }))"
                    label="تعيين فريق العمل (موظفون فقط)"
                    placeholder="اختر الأعضاء"
                    multiple
                    chips
                    closable-chips
                    :error-messages="form.errors.team_members"
                  />
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </VCol>

        <!-- Final Submit -->
        <VCol cols="12" class="text-center mt-6">
          <VBtn
            size="large"
            color="primary"
            class="px-10"
            prepend-icon="tabler-cloud-upload"
            :loading="form.processing"
            @click="submit"
          >
            تحديث بيانات المشروع بالكامل
          </VBtn>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
/* Previous styles remain same */
.glass-morph {
  background: rgba(255, 255, 255, 0.03) !important;
  backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 16px !important;
  transition: transform 0.2s ease, border-color 0.2s ease;

  &:hover {
    border-color: rgba(var(--v-theme-primary), 0.3) !important;
  }
}

.attachment-chip {
  background: rgba(var(--v-theme-surface), 0.5);
  border-color: rgba(var(--v-theme-outline), 0.1) !important;
  transition: all 0.2s ease;

  &:hover {
    background: rgba(var(--v-theme-surface), 0.8);
    border-color: rgba(var(--v-theme-primary), 0.5) !important;
    transform: translateY(-2px);
  }
}

.total-budget-field :deep(.v-field__input) {
  color: rgb(var(--v-theme-primary)) !important;
  font-size: 1.1rem;
}

.project-edit-page {
  max-width: min(1400px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  box-sizing: border-box;
}

.attachment-chip-responsive {
  width: fit-content;
  min-width: min(200px, 100%);
  max-width: 100%;
}
.attachment-filename {
  max-width: min(150px, 100%);
}

.custom-file-input :deep(.v-field__outline) {
  border-style: dashed !important;
  border-width: 2px !important;
}
</style>
