<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  /** وجوده يحوّل الفورم إلى وضع التعديل */
  project?: Record<string, any> | null
  clients: Array<{ id: number; name: string; company: string | null; client_number?: number | null }>
  users: Array<{ id: number; name: string }>
  team_member_ids?: number[]
  preselected_client_id?: number | null
  default_project_name?: string | null
  /** صلاحية work.projects.optional_honorarium — بدونها يُلزَم حقل الأتعاب */
  can_optional_honorarium?: boolean
  budget_hidden?: boolean
}>()

const project = props.project

function close() {
  // إزالة معامل الفتح من الرابط تُغلق الفورم وتبقي الصفحة كما هي
  const url = new URL(window.location.href)

  for (const key of ['create', 'edit', 'client_id'])
    url.searchParams.delete(key)
  router.visit(url, { only: ['project_form'], preserveState: true, preserveScroll: true, replace: true })
}

const form = useForm({
  code: project?.code ?? '',
  name: project?.name ?? props.default_project_name ?? '',
  description: project?.description ?? '',
  government_entity: project?.government_entity ?? '',
  city: project?.city ?? '',
  client_id: (project ? project.client_id : props.preselected_client_id) ?? null as number | null,
  status: project?.status ?? 'planning',
  start_date: project?.start_date ?? '',
  end_date: project?.end_date ?? '',
  budget: {
    fees: project?.budget?.fees ?? null as number | null,
    honorarium: project?.budget?.honorarium ?? null as number | null,
    total: project?.budget?.total ?? null as number | null,
  },
  currency: project?.currency ?? 'EGP',
  project_manager_id: project?.project_manager_id ?? null as number | null,
  team_members: [...(props.team_member_ids ?? [])],
  renewal_reminder_date: project?.renewal_reminder_date ?? '',
  renewal_note: project?.renewal_note ?? '',
  attachments: [] as File[],
})

watch(() => [form.budget.fees, form.budget.honorarium], ([fees, honorarium]) => {
  form.budget.total = (Number(fees) || 0) + (Number(honorarium) || 0)
})

watch(() => form.project_manager_id, id => {
  if (id && !form.team_members.includes(Number(id)))
    form.team_members = [...form.team_members, Number(id)]
})

/** عنوان القائمة: رقم العميل ثم الاسم ثم الشركة — بنفس ترتيب سجل العملاء القادم من السيرفر */
const clientItems = computed(() => props.clients.map(c => {
  const name = [c.name?.trim(), c.company?.trim()].filter(Boolean).join(' — ')

  return { title: `${c.client_number ? `${c.client_number} · ` : ''}${name}` || `#${c.id}`, value: c.id }
}))

const userItems = computed(() => props.users.map(u => ({ title: u.name, value: u.id })))

const statusOptions = [
  { title: 'قيد التخطيط', value: 'planning' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'متوقف', value: 'on_hold' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
]

const errors = computed(() => form.errors as Record<string, string>)
const attachmentError = computed(() => Object.entries(errors.value).find(([k]) => k.startsWith('attachments'))?.[1])

function submit() {
  form
    .transform(data => project ? { ...data, _method: 'PUT' } : data)
    .post(project ? `/projects/${project.id}` : '/projects', { forceFormData: true, preserveScroll: true })
}
</script>

<template>
  <FormDialogShell
    :title="project ? 'تعديل المشروع' : 'مشروع جديد'"
    :subtitle="project ? project.name : 'أدخل بيانات المشروع وفريقه.'"
    :submit-label="project ? 'حفظ التغييرات' : 'حفظ المشروع'"
    :loading="form.processing"
    @close="close"
    @submit="submit"
  >
    <FormFeedbackSummary :inertia-form="form" form-scoped />
    <VRow dense>
      <VCol cols="12" md="4">
        <AppTextField v-model="form.code" :label="project ? 'كود المشروع *' : 'كود المشروع'" :placeholder="project ? '' : 'تلقائي لو تُرك فارغاً'" :error-messages="errors.code" />
      </VCol>
      <VCol cols="12" md="8">
        <AppTextField v-model="form.name" label="اسم المشروع *" :error-messages="errors.name" />
      </VCol>
      <VCol cols="12" md="6">
        <AppAutocomplete v-model="form.client_id" :items="clientItems" label="العميل" placeholder="ابحث بالرقم أو الاسم أو الشركة…" clearable :error-messages="errors.client_id" />
      </VCol>
      <VCol cols="12" md="6">
        <AppSelect v-model="form.status" :items="statusOptions" label="الحالة *" :error-messages="errors.status" />
      </VCol>
      <VCol cols="12">
        <AppTextarea v-model="form.description" label="وصف المشروع" rows="3" :error-messages="errors.description" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.government_entity" label="الجهة / الجهة الحكومية" :error-messages="errors.government_entity" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.city" label="المدينة" :error-messages="errors.city" />
      </VCol>
      <VCol cols="12" md="6">
        <AppDateTimePicker v-model="form.start_date" label="تاريخ البدء *" :error-messages="errors.start_date" />
      </VCol>
      <VCol cols="12" md="6">
        <AppDateTimePicker v-model="form.end_date" label="تاريخ الانتهاء" :error-messages="errors.end_date" />
      </VCol>
      <template v-if="!budget_hidden">
        <VCol cols="12" md="4">
          <AppTextField v-model.number="form.budget.fees" label="الرسوم" type="number" :error-messages="errors['budget.fees']" />
        </VCol>
        <VCol cols="12" md="4">
          <AppTextField
            v-model.number="form.budget.honorarium"
            :label="can_optional_honorarium ? 'الأتعاب' : 'الأتعاب *'"
            type="number"
            :error-messages="errors['budget.honorarium']"
          />
        </VCol>
        <VCol cols="12" md="4">
          <AppTextField :model-value="form.budget.total" label="الإجمالي" type="number" readonly :error-messages="errors['budget.total']" />
        </VCol>
      </template>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.currency" label="العملة" :error-messages="errors.currency" />
      </VCol>
      <VCol cols="12" md="6">
        <AppSelect v-model="form.project_manager_id" :items="userItems" label="مدير المشروع (موظف)" clearable :error-messages="errors.project_manager_id" />
      </VCol>
      <VCol cols="12">
        <AppSelect v-model="form.team_members" :items="userItems" label="أعضاء الفريق (موظفون فقط)" multiple chips closable-chips :error-messages="errors.team_members" />
      </VCol>
      <template v-if="project">
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.renewal_reminder_date" label="تاريخ تذكير التجديد / المراجعة" :error-messages="errors.renewal_reminder_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.renewal_note" label="وصف التذكير (اختياري)" :error-messages="errors.renewal_note" />
        </VCol>
        <VCol cols="12">
          <p class="text-caption text-medium-emphasis mb-0">
            يظهر الموعد في التقويم ويُرسل إشعار يوم التاريخ (مرة واحدة) لمدير المشروع وأعضاء الفريق.
          </p>
        </VCol>
      </template>
      <VCol v-if="project?.attachments?.length" cols="12">
        <p class="text-body-2 font-weight-medium mb-2">
          المرفقات الحالية
        </p>
        <div class="d-flex flex-wrap gap-2">
          <VChip v-for="att in project.attachments" :key="att.id" :href="att.view_url" target="_blank" prepend-icon="tabler-paperclip">
            {{ att.original_filename }}
          </VChip>
        </div>
      </VCol>
      <VCol cols="12">
        <VFileInput
          v-model="form.attachments"
          label="مرفقات المشروع (اختياري)"
          accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx"
          multiple
          clearable
          show-size
          hint="PDF وصور وWord وExcel — 10 ميجا لكل ملف"
          persistent-hint
          :error-messages="attachmentError"
        />
      </VCol>
    </VRow>
  </FormDialogShell>
</template>
