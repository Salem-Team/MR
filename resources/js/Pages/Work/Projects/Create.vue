<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clients: Array<{ id: number; name: string; company: string | null; email?: string | null; client_number?: number | null }>
  users: Array<{ id: number; name: string; email: string }>
  preselected_client_id?: number | null
  default_project_name?: string | null
  /** صلاحية work.projects.optional_honorarium — بدونها يُلزَم حقل الأتعاب */
  can_optional_honorarium?: boolean
}>()

const canOptionalHonorarium = () => Boolean(props.can_optional_honorarium)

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

const form = useForm({
  code: '',
  name: '',
  description: '',
  government_entity: '',
  city: '',
  client_id: null as number | null,
  status: 'planning',
  start_date: '',
  end_date: '',
  budget: {
    fees: null as number | null,
    honorarium: null as number | null,
    total: null as number | null,
  },
  currency: 'EGP',
  project_manager_id: null as number | null,
  team_members: [] as number[],
  attachments: [] as File[],
})

const urlClientId = (() => {
  if (typeof window === 'undefined')
    return null
  const value = new URLSearchParams(window.location.search).get('client_id')
  if (!value)
    return null
  const id = Number(value)
  return Number.isNaN(id) ? null : id
})()

const effectiveClientId = props.preselected_client_id ?? urlClientId
if (effectiveClientId && props.clients.some(c => c.id === effectiveClientId))
  form.client_id = effectiveClientId

watch(
  () => props.default_project_name,
  (n) => {
    if (n && typeof n === 'string' && !String(form.name || '').trim())
      form.name = n
  },
  { immediate: true },
)

watch(
  () => [form.budget.fees, form.budget.honorarium],
  () => {
    form.budget.total
      = (Number(form.budget.fees) || 0) + (Number(form.budget.honorarium) || 0)
  },
  { deep: true },
)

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

function submit() {
  form.post('/work/projects', {
    forceFormData: true,
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="إضافة مشروع جديد" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إضافة مشروع جديد</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.code"
                  label="كود المشروع"
                  placeholder="اتركه فارغاً للإنشاء التلقائي"
                  :error-messages="form.errors.code"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.name"
                  label="اسم المشروع"
                  required
                  :error-messages="form.errors.name"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  rows="3"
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

              <VCol
                cols="12"
                md="6"
              >
                <AppAutocomplete
                  v-model="form.client_id"
                  :items="clientSelectItems"
                  label="العميل"
                  placeholder="ابحث بالرقم أو الاسم أو الشركة…"
                  clearable
                  :error-messages="form.errors.client_id"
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
                  v-model="form.start_date"
                  label="تاريخ البدء"
                  required
                  :error-messages="form.errors.start_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.end_date"
                  label="تاريخ الانتهاء"
                  :error-messages="form.errors.end_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.budget.fees"
                  label="الرسوم"
                  type="number"
                  :error-messages="form.errors['budget.fees']"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.budget.honorarium"
                  label="الأتعاب"
                  type="number"
                  :required="!canOptionalHonorarium"
                  :hint="canOptionalHonorarium ? undefined : 'مطلوب ما لم تُمنح صلاحية تجاوز إلزام الأتعاب'"
                  persistent-hint
                  :error-messages="form.errors['budget.honorarium']"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model.number="form.budget.total"
                  label="الإجمالي"
                  type="number"
                  readonly
                  bg-color="rgba(var(--v-theme-primary), 0.06)"
                  :error-messages="form.errors['budget.total']"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.currency"
                  label="العملة"
                  :error-messages="form.errors.currency"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.project_manager_id"
                  :items="users.map(u => ({ title: u.name, value: u.id }))"
                  label="مدير المشروع (موظف)"
                  :error-messages="form.errors.project_manager_id"
                />
              </VCol>

              <VCol cols="12">
                <AppSelect
                  v-model="form.team_members"
                  :items="users.map(u => ({ title: u.name, value: u.id }))"
                  label="أعضاء الفريق (موظفون فقط)"
                  multiple
                  :error-messages="form.errors.team_members"
                />
              </VCol>

              <VCol cols="12">
                <p class="text-body-2 font-weight-medium mb-2">
                  مرفقات المشروع (PDF، صور، Word، Excel) — اختياري
                </p>
                <VFileInput
                  :model-value="form.attachments"
                  label="اختر ملفات (PDF، JPG، PNG، GIF، WebP، DOC، DOCX، XLS، XLSX)"
                  accept=".pdf,.doc,.docx,.xls,.xlsx,image/jpeg,image/png,image/gif,image/webp"
                  multiple
                  prepend-inner-icon="tabler-file-upload"
                  :error-messages="form.errors.attachments"
                  clearable
                  show-size
                  @update:model-value="onFilesChange"
                />
                <p class="text-caption text-medium-emphasis mt-1">
                  يمكنك رفع أكثر من ملف. الحجم الأقصى 10 ميجا لكل ملف.
                </p>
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
                    @click="$inertia.visit('/work/projects')"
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
