<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import FormWizard from '@/components/FormWizard.vue'
import { customInitial } from '@/utils/clientForm'
import type { ClientForm, ClientFormField } from '@/utils/clientForm'

const props = defineProps<{
  /** الخطوات والحقول من إعدادات المشاريع */
  definition: ClientForm
  /** وجوده يحوّل الفورم إلى وضع التعديل */
  project?: Record<string, any> | null
  clients: Array<{ id: number; name: string; company: string | null; client_number?: number | null }>
  users: Array<{ id: number; name: string }>
  team_member_ids?: number[]
  preselected_client_id?: number | null
  default_project_name?: string | null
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
  custom_fields: customInitial(props.definition, project?.custom_fields),
})

watch(() => [form.budget.fees, form.budget.honorarium], ([fees, honorarium]) => {
  form.budget.total = (Number(fees) || 0) + (Number(honorarium) || 0)
})

watch(() => form.project_manager_id, (id) => {
  if (id && !form.team_members.includes(Number(id)))
    form.team_members = [...form.team_members, Number(id)]
})

/** عنوان القائمة: رقم العميل ثم الاسم ثم الشركة — بنفس ترتيب سجل العملاء القادم من السيرفر */
const clientItems = computed(() => props.clients.map((c) => {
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

const itemsOf = (f: ClientFormField) => f.key === 'status' ? statusOptions : [...new Set([...f.options, project?.custom_fields?.[f.key]].filter(Boolean))].map(v => ({ title: v, value: v }))
/** الإجمالي يظهر بعد آخر حقل مبلغ */
const lastMoney = props.definition.fields.filter(f => f.type === 'money' && f.visible).at(-1)?.key

function reviewRows(f: ClientFormField): Array<[string, unknown]> | undefined {
  const names = (ids: unknown[]) => ids.map(id => userItems.value.find(u => u.value === id)?.title).join('، ')
  switch (f.type) {
    case 'client': return [[f.label, clientItems.value.find(c => c.value === form.client_id)?.title]]
    case 'employee': return [[f.label, names([form.project_manager_id])]]
    case 'employees': return [[f.label, names(form.team_members)]]
    case 'files': return [[f.label, form.attachments.map(a => a.name).join('، ')]]
  }
}

function submit(onError: (errors: Record<string, string>) => void) {
  form
    .transform(data => project ? { ...data, _method: 'PUT' } : data)
    .post(project ? `/projects/${project.id}` : '/projects', { forceFormData: true, preserveScroll: true, onError })
}
</script>

<template>
  <FormWizard
    :definition="definition"
    :form="form"
    :editing="!!project"
    :title="project ? 'تعديل المشروع' : 'مشروع جديد'"
    :subtitle="project ? project.name : 'أدخل بيانات المشروع وفريقه.'"
    :submit-label="project ? 'حفظ التغييرات' : 'حفظ المشروع'"
    :items="itemsOf"
    :rows="reviewRows"
    @close="close"
    @submit="submit"
  >
    <template #code="{ f, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppTextField v-model="form.code" :label="project ? `${f.label} *` : f.label" :placeholder="project ? '' : 'تلقائي لو تُرك فارغاً'" :error-messages="error" />
      </VCol>
    </template>
    <template #client="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppAutocomplete v-model="form.client_id" :items="clientItems" :label="label" placeholder="ابحث بالرقم أو الاسم أو الشركة…" clearable :error-messages="error" />
      </VCol>
    </template>
    <template #money="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppTextField v-model.number="form.budget[f.key === 'budget.fees' ? 'fees' : 'honorarium']" :label="label" type="number" :error-messages="error" />
      </VCol>
      <VCol v-if="f.key === lastMoney" cols="12" :md="f.half ? 6 : 12">
        <AppTextField :model-value="form.budget.total" label="الإجمالي" type="number" readonly :error-messages="errors['budget.total']" />
      </VCol>
    </template>
    <template #employee="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppSelect v-model="form.project_manager_id" :items="userItems" :label="label" clearable :error-messages="error" />
      </VCol>
    </template>
    <template #employees="{ f, label, error }">
      <VCol cols="12" :md="f.half ? 6 : 12">
        <AppSelect v-model="form.team_members" :items="userItems" :label="label" multiple chips closable-chips :error-messages="error" />
      </VCol>
    </template>
    <template #files="{ f, label }">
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
      <VCol cols="12" :md="f.half ? 6 : 12">
        <VFileInput
          v-model="form.attachments"
          :label="label"
          accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx"
          multiple
          clearable
          show-size
          hint="PDF وصور وWord وExcel — 10 ميجا لكل ملف"
          persistent-hint
          :error-messages="attachmentError"
        />
      </VCol>
    </template>
  </FormWizard>
</template>
