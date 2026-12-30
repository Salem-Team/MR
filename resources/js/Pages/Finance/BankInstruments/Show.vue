<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import BankInstrumentDialog from '@/components/finance/BankInstrumentDialog.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, toItems, today } from '@/components/finance/overviewFormat'

const props = defineProps<{
  instrument: any
  path: string
  config: { title: string; types: Record<string, string>; statuses: Record<string, string>; movements: Record<string, string> }
  movements: any[]
  banks: any[]
  expenseAccounts: { value: number; title: string }[]
  suppliers: { id: number; name: string }[]
  projects: { id: number; name: string }[]
}>()

const { can } = useCan()
const { showConfirmDelete } = useDialog()
const editing = ref(false)
const canEdit = computed(() => can('finance.bank_instruments.edit'))
const foreign = computed(() => props.instrument.currency !== 'EGP')

const figures = computed(() => [
  { label: props.instrument.kind === 'facility' ? 'الحد' : 'القيمة', value: props.instrument.amount },
  ...(props.instrument.kind === 'guarantee' ? [{ label: 'المُسيَّل', value: props.instrument.used, color: 'error' }] : [{ label: 'المستخدم', value: props.instrument.used, color: 'warning' }, { label: 'المتاح', value: props.instrument.available, color: 'success' }]),
  ...(props.instrument.kind === 'facility' ? [] : [{ label: 'الغطاء المحجوز', value: props.instrument.cover }]),
  { label: 'العمولات والمصروفات', value: props.instrument.fees },
])

const adding = ref(false)
const form = useForm({
  type: Object.keys(props.config.movements)[0],
  amount: '' as string | number,
  exchange_rate: props.instrument.exchange_rate,
  due_date: today(),
  end_date: props.instrument.end_date,
  bank_account_id: props.instrument.bank_account_id,
  account_id: null as number | null,
  scheduled: false,
  installments: 1,
  notes: '',
})
const amendment = computed(() => form.type === 'amendment')
const canSchedule = computed(() => ['repayment', 'fee'].includes(form.type))

function pickType() {
  form.scheduled = false
}
// المبلغ المكتوب يبقى عند تغيير النوع، إلا مع التعديل فهو القيمة الجديدة كاملة
watch(amendment, (on) => { form.amount = on ? props.instrument.amount : '' })

function submit() {
  form.post(`/finance/bank-instruments/${props.instrument.id}/movements`, { preserveScroll: true, onSuccess: () => { adding.value = false; form.reset() } })
}

const posting = ref<any>(null)
const post = useForm({ date: today(), bank_account_id: props.instrument.bank_account_id })

async function destroy(url: string, message: string) {
  if (await showConfirmDelete(message))
    router.delete(url, { preserveScroll: true })
}
</script>

<template>
  <Head :title="`${config.title} - ${instrument.number}`" />

  <div dir="rtl">
    <AppPageHeader :title="`${{ facility: 'تسهيل', guarantee: 'خطاب ضمان', lc: 'اعتماد' }[instrument.kind as string]} ${instrument.type_label} رقم ${instrument.number}`" icon="tabler-certificate">
      <template #actions>
        <VBtn v-if="can('finance.bank_instruments.delete')" variant="tonal" color="error" @click="destroy(`/finance/bank-instruments/${instrument.id}`, 'حذف المستند؟')">
          حذف
        </VBtn>
        <VBtn v-if="canEdit" variant="tonal" @click="editing = true">
          تعديل البيانات والحالة
        </VBtn>
        <VBtn v-if="canEdit" color="primary" prepend-icon="tabler-plus" @click="adding = true">
          حركة
        </VBtn>
        <VBtn prepend-icon="tabler-arrow-right" @click="router.visit(path)">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards :items="figures" />

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap gap-6">
        <span>البنك: {{ instrument.bank_name }}</span>
        <span v-if="instrument.bank_contact">التواصل: {{ instrument.bank_contact }}</span>
        <span>الحالة: {{ instrument.status_label }}</span>
        <span>العملة: {{ instrument.currency }}<template v-if="foreign"> (سعر {{ instrument.exchange_rate }})</template></span>
        <span>من {{ instrument.start_date }} إلى <span :class="{ 'text-error': instrument.expired }">{{ instrument.end_date }}</span></span>
        <span v-if="instrument.due_date">استحقاق السداد: {{ instrument.due_date }}</span>
        <span v-if="instrument.beneficiary">المستفيد: {{ instrument.beneficiary }}</span>
        <span v-if="instrument.supplier">المورد: {{ instrument.supplier }}</span>
        <span v-if="instrument.project">المشروع: {{ instrument.project }}</span>
        <span v-if="instrument.notes">{{ instrument.notes }}</span>
      </VCardText>
      <VCardText v-if="instrument.documents?.length" class="d-flex flex-wrap gap-2 pt-0">
        <VChip v-for="(d, i) in instrument.documents" :key="i" size="small" :color="d.received ? 'success' : 'warning'" :prepend-icon="d.received ? 'tabler-check' : 'tabler-clock'">
          {{ d.name }}
        </VChip>
      </VCardText>
    </VCard>

    <DsTableCard title="الحركات والأقساط">
      <VTable>
        <thead>
          <tr>
            <th>الاستحقاق</th><th>النوع</th><th>المبلغ ({{ instrument.currency }})</th><th v-if="foreign">
              سعر الصرف
            </th><th>تاريخ التنفيذ</th><th>ملاحظات</th><th />
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in movements" :key="m.id">
            <td :class="{ 'text-error': m.late }">
              {{ m.due_date }}
            </td>
            <td>{{ m.type_label }}</td>
            <td>{{ money(m.amount) }}</td>
            <td v-if="foreign">
              {{ m.exchange_rate }}
            </td>
            <td>{{ m.posted_on || 'لم يُسدد' }}</td>
            <td>{{ m.notes }}</td>
            <td class="text-no-wrap">
              <VBtn v-if="!m.posted_on && canEdit" size="small" variant="tonal" @click="posting = m; post.reset(); post.clearErrors()">
                سداد
              </VBtn>
              <VBtn v-if="m.type !== 'amendment' && can('finance.bank_instruments.delete')" icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف" @click="destroy(`/finance/bank-instrument-movements/${m.id}`, 'حذف الحركة يعكس قيدها إن وُجد. متابعة؟')" />
            </td>
          </tr>
          <tr v-if="!movements.length">
            <td colspan="7" class="text-center text-medium-emphasis">
              لا توجد حركات
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <BankInstrumentDialog v-if="editing" :kind="instrument.kind" :path="path" :config="config" :instrument="instrument" :banks="banks" :suppliers="suppliers" :projects="projects" @close="editing = false" />

    <FormDialogShell v-if="adding" title="تسجيل حركة" :loading="form.processing" @close="adding = false" @submit="submit">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.type" :items="toItems(config.movements)" label="نوع الحركة *" @update:model-value="pickType" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.amount" type="number" step="0.01" min="0.01" :label="amendment ? 'القيمة الجديدة *' : `المبلغ (${instrument.currency}) *`" :error-messages="form.errors.amount" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.due_date" :label="form.scheduled ? 'استحقاق أول قسط *' : 'التاريخ *'" :error-messages="form.errors.due_date" />
        </VCol>
        <VCol v-if="amendment" cols="12" md="6">
          <AppDateTimePicker v-model="form.end_date" label="تاريخ الانتهاء الجديد *" :error-messages="form.errors.end_date" />
        </VCol>
        <template v-else>
          <VCol v-if="form.type === 'forfeit'" cols="12" md="6">
            <AppAutocomplete v-model="form.account_id" :items="expenseAccounts" label="حساب المصروف *" :error-messages="form.errors.account_id" />
          </VCol>
          <VCol v-else cols="12" md="6">
            <AppSelect v-model="form.bank_account_id" :items="banks" label="الحساب البنكي" clearable :error-messages="form.errors.bank_account_id" />
          </VCol>
          <VCol v-if="foreign" cols="12" md="6">
            <AppTextField v-model="form.exchange_rate" type="number" step="0.0001" min="0.0001" label="سعر الصرف يوم الحركة" :error-messages="form.errors.exchange_rate" />
          </VCol>
        </template>
        <VCol v-if="canSchedule" cols="12" md="6">
          <VCheckbox v-model="form.scheduled" label="جدولة فقط (تُسدد لاحقاً)" hide-details />
        </VCol>
        <VCol v-if="form.scheduled" cols="12" md="6">
          <AppTextField v-model="form.installments" type="number" min="1" max="120" label="عدد الأقساط الشهرية" :error-messages="form.errors.installments" />
        </VCol>
        <VCol cols="12">
          <AppTextField v-model="form.notes" label="ملاحظات" :error-messages="form.errors.notes" />
        </VCol>
      </VRow>
    </FormDialogShell>

    <FormDialogShell v-if="posting" :title="`سداد ${posting.type_label} - ${money(posting.amount)}`" submit-label="سداد" max-width="520" :loading="post.processing" @close="posting = null" @submit="post.post(`/finance/bank-instrument-movements/${posting.id}/post`, { preserveScroll: true, onSuccess: () => { posting = null; post.reset() } })">
      <FormFeedbackSummary :inertia-form="post" />
      <AppDateTimePicker v-model="post.date" label="التاريخ *" class="mb-4" :error-messages="post.errors.date" />
      <AppSelect v-model="post.bank_account_id" :items="banks" label="الحساب البنكي" clearable :error-messages="post.errors.bank_account_id" />
    </FormDialogShell>
  </div>
</template>
