<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { paymentMethodItems } from '@/constants/paymentMethods'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  suppliers: { id: number; name: string }[]
  bankAccounts: { id: number; account_name: string; bank_name: string; kind: string }[]
  methods: string[]
  supplierId: number | null
  projects: { id: number; name: string }[]
  costCenters: { id: number; code: string; name: string; project_id: number | null }[]
}>()

const form = useForm({
  supplier_id: props.supplierId,
  amount: '' as string,
  payment_date: new Date().toLocaleDateString('en-CA'),
  payment_method: 'cash',
  bank_account_id: null as number | null,
  notes: '',
  is_advance: false,
  project_id: null as number | null,
  cost_center_id: null as number | null,
})

const methodItems = paymentMethodItems().filter(m => props.methods.includes(m.value))

// النقدي يخرج من خزينة، وغيره من بنك
const sources = computed(() => props.bankAccounts.filter(b => b.kind === (form.payment_method === 'cash' ? 'cash' : 'bank')))
// مركز تكلفة المشروع يُختار تلقائيًا ويمكن تغييره
watch(() => form.project_id, id => { form.cost_center_id = props.costCenters.find(c => id && c.project_id === id)?.id ?? null })
watch(() => form.payment_method, () => { form.bank_account_id = null })

function submit() {
  if (form.supplier_id)
    form.post(`/finance/supplier-payments/${form.supplier_id}`)
  else
    form.setError('supplier_id', 'اختر المورد')
}
</script>

<template>
  <Head title="دفعة مورد جديدة" />

  <VCard
    dir="rtl"
    title="دفعة مورد جديدة"
  >
    <VCardText>
      <VForm @submit.prevent="submit">
        <FormFeedbackSummary :inertia-form="form" />
        <VRow>
          <VCol
            cols="12"
            md="6"
          >
            <AppAutocomplete
              v-model="form.supplier_id"
              :items="suppliers.map(s => ({ title: s.name, value: s.id }))"
              label="المورد *"
              :error-messages="form.errors.supplier_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppTextField
              v-model="form.amount"
              label="المبلغ *"
              type="number"
              step="0.01"
              min="0.01"
              :error-messages="form.errors.amount"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppDateTimePicker
              v-model="form.payment_date"
              label="تاريخ الدفع *"
              :error-messages="form.errors.payment_date"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppSelect
              v-model="form.payment_method"
              :items="methodItems"
              label="طريقة الدفع *"
              :error-messages="form.errors.payment_method"
            />
          </VCol>
          <VCol
            v-if="form.payment_method !== 'cash' || sources.length"
            cols="12"
            md="6"
          >
            <AppSelect
              v-model="form.bank_account_id"
              :items="sources.map(b => ({ title: `${b.account_name} - ${b.bank_name}`, value: b.id }))"
              :label="form.payment_method === 'cash' ? 'الخزينة' : 'الحساب البنكي'"
              :placeholder="form.payment_method === 'cash' ? 'النقدية الرئيسية' : ''"
              clearable
              :error-messages="form.errors.bank_account_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppAutocomplete
              v-model="form.project_id"
              :items="projects"
              item-title="name"
              item-value="id"
              label="المشروع"
              clearable
              :error-messages="form.errors.project_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppAutocomplete
              v-model="form.cost_center_id"
              :items="costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
              label="مركز التكلفة"
              clearable
              :error-messages="form.errors.cost_center_id"
            />
          </VCol>
          <VCol cols="12">
            <VCheckbox
              v-model="form.is_advance"
              label="دفعة مقدمة تُسترد من مستخلصات المقاول"
              hide-details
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
          <VCol
            cols="12"
            class="d-flex gap-4"
          >
            <VBtn
              type="submit"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
            <VBtn
              variant="tonal"
              color="secondary"
              @click="router.visit('/finance/supplier-payments')"
            >
              إلغاء
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCardText>
  </VCard>
</template>
