<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { toItems, today } from './overviewFormat'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

/** إضافة أو تعديل تسهيل أو خطاب ضمان أو اعتماد مستندي. */
const props = defineProps<{
  kind: 'facility' | 'guarantee' | 'lc'
  path: string
  config: { types: Record<string, string>; statuses: Record<string, string> }
  instrument?: any
  banks: any[]
  suppliers: { id: number; name: string }[]
  projects: { id: number; name: string }[]
}>()
const emit = defineEmits<{ close: [] }>()

const i = props.instrument
const form = useForm({
  type: i?.type ?? Object.keys(props.config.types)[0],
  number: i?.number ?? '',
  bank_name: i?.bank_name ?? '',
  bank_contact: i?.bank_contact ?? '',
  bank_account_id: i?.bank_account_id ?? null,
  beneficiary: i?.beneficiary ?? '',
  supplier_id: i?.supplier_id ?? null,
  project_id: i?.project_id ?? null,
  amount: i?.amount ?? '',
  currency: i?.currency ?? 'EGP',
  exchange_rate: i?.exchange_rate ?? 1,
  start_date: i?.start_date ?? today(),
  end_date: i?.end_date ?? '',
  due_date: i?.due_date ?? '',
  status: i?.status ?? Object.keys(props.config.statuses)[0],
  documents: (i?.documents ?? (props.kind === 'lc' ? ['فاتورة تجارية', 'بوليصة الشحن', 'شهادة المنشأ', 'بيان التعبئة'].map(name => ({ name, received: false })) : [])) as { name: string; received: boolean }[],
  notes: i?.notes ?? '',
})

function submit() {
  const options = { preserveScroll: true, onSuccess: () => emit('close') }
  if (i)
    form.put(`/finance/bank-instruments/${i.id}`, options)
  else
    form.post(props.path, options)
}
</script>

<template>
  <FormDialogShell :title="instrument ? 'تعديل البيانات' : 'إضافة جديدة'" :loading="form.processing" @close="emit('close')" @submit="submit">
    <FormFeedbackSummary :inertia-form="form" />
    <VRow>
      <VCol cols="12" md="6">
        <AppSelect v-model="form.type" :items="toItems(config.types)" label="النوع *" :error-messages="form.errors.type" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.number" label="الرقم *" :error-messages="form.errors.number" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.bank_name" :label="kind === 'facility' ? 'البنك أو جهة التمويل *' : 'البنك المُصدر *'" :error-messages="form.errors.bank_name" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.bank_contact" label="مسؤول التواصل في الجهة (الاسم / الهاتف)" :error-messages="form.errors.bank_contact" />
      </VCol>
      <VCol cols="12" md="6">
        <AppSelect v-model="form.bank_account_id" :items="banks" label="حسابنا البنكي للحركات" clearable :error-messages="form.errors.bank_account_id" />
      </VCol>
      <VCol v-if="kind === 'lc'" cols="12" md="6">
        <AppAutocomplete v-model="form.supplier_id" :items="suppliers" item-title="name" item-value="id" label="المورد *" :error-messages="form.errors.supplier_id" />
      </VCol>
      <VCol v-if="kind !== 'facility'" cols="12" md="6">
        <AppTextField v-model="form.beneficiary" :label="kind === 'lc' ? 'المستفيد (لو غير المورد)' : 'المستفيد *'" :error-messages="form.errors.beneficiary" />
      </VCol>
      <VCol cols="12" md="6">
        <AppTextField v-model="form.amount" type="number" step="0.01" min="0.01" :label="kind === 'facility' ? 'الحد *' : 'القيمة *'" :error-messages="form.errors.amount" />
      </VCol>
      <VCol cols="6" md="3">
        <AppSelect v-model="form.currency" :items="['EGP', 'USD', 'EUR', 'GBP']" label="العملة *" />
      </VCol>
      <VCol v-if="form.currency !== 'EGP'" cols="6" md="3">
        <AppTextField v-model="form.exchange_rate" type="number" step="0.0001" min="0.0001" label="سعر الصرف *" :error-messages="form.errors.exchange_rate" />
      </VCol>
      <VCol cols="12" md="4">
        <AppDateTimePicker v-model="form.start_date" :label="kind === 'facility' ? 'البداية *' : 'الإصدار *'" :error-messages="form.errors.start_date" />
      </VCol>
      <VCol cols="12" md="4">
        <AppDateTimePicker v-model="form.end_date" label="الانتهاء *" :error-messages="form.errors.end_date" />
      </VCol>
      <VCol v-if="kind === 'lc'" cols="12" md="4">
        <AppDateTimePicker v-model="form.due_date" label="استحقاق السداد" :error-messages="form.errors.due_date" />
      </VCol>
      <VCol cols="12" md="4">
        <AppSelect v-model="form.status" :items="toItems(config.statuses)" label="الحالة *" :error-messages="form.errors.status" />
      </VCol>
      <VCol cols="12" md="8">
        <AppAutocomplete v-model="form.project_id" :items="projects" item-title="name" item-value="id" label="المشروع" clearable :error-messages="form.errors.project_id" />
      </VCol>
      <VCol v-if="kind === 'lc'" cols="12">
        <div class="text-subtitle-2 mb-2">
          المستندات المطلوبة
        </div>
        <div v-for="(doc, n) in form.documents" :key="n" class="d-flex align-center gap-2 mb-2">
          <VCheckbox v-model="doc.received" label="وصل" hide-details />
          <AppTextField v-model="doc.name" aria-label="اسم المستند" placeholder="اسم المستند *" hide-details class="flex-grow-1" />
          <VBtn icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف المستند" @click="form.documents.splice(n, 1)" />
        </div>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-plus" @click="form.documents.push({ name: '', received: false })">
          مستند
        </VBtn>
      </VCol>
      <VCol cols="12">
        <AppTextarea v-model="form.notes" label="ملاحظات" rows="2" :error-messages="form.errors.notes" />
      </VCol>
    </VRow>
  </FormDialogShell>
</template>
