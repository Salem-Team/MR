<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { money, today } from '@/components/finance/overviewFormat'

interface Item { description: string; unit: string | null; contract_quantity: number; previous_quantity: number; quantity: number; unit_price: number }

const props = defineProps<{
  direction: 'client' | 'subcontractor'
  claim: any | null
  projects: { id: number; name: string; client_id: number | null; client?: { name: string } }[]
  contracts: { id: number; title: string; project_id: number | null; client_id: number | null }[]
  subcontractors: { id: number; name: string }[]
  previous: any | null
  advance_available: number
}>()

const isClient = props.direction === 'client'
const query = new URLSearchParams(window.location.search)
const blank = (): Item => ({ description: '', unit: '', contract_quantity: 0, previous_quantity: 0, quantity: 0, unit_price: 0 })
const source = props.claim ?? props.previous

const form = useForm({
  project_id: (props.claim?.project_id ?? (Number(query.get('project_id')) || null)) as number | null,
  supplier_id: (props.claim?.supplier_id ?? (Number(query.get('supplier_id')) || null)) as number | null,
  contract_id: (source?.contract_id ?? null) as number | null,
  claim_date: props.claim?.claim_date ?? today(),
  due_date: props.claim?.due_date ?? '',
  items: (source?.items?.map((i: Item) => ({ ...i })) ?? [blank()]) as Item[],
  retention_percent: source?.retention_percent ?? 0,
  tax_percent: source?.tax_percent ?? 0,
  withholding_percent: source?.withholding_percent ?? 0,
  advance_deduction: props.claim?.advance_deduction ?? 0,
  other_deductions: props.claim?.other_deductions ?? 0,
  deductions_note: props.claim?.deductions_note ?? '',
  notes: props.claim?.notes ?? '',
})

const project = computed(() => props.projects.find(p => p.id === form.project_id))
const contractItems = computed(() => props.contracts.filter(c => c.project_id === form.project_id || (project.value?.client_id && c.client_id === project.value.client_id)))

// اختيار المشروع/المقاول يجلب بنود آخر مستخلص له من الباكند
watch(() => [form.project_id, form.supplier_id], () => {
  if (props.claim)
    return
  router.get(`/finance/${props.direction}-claims/create`, { project_id: form.project_id || undefined, supplier_id: form.supplier_id || undefined }, { preserveState: false, preserveScroll: true, replace: true })
})

// معاينة فقط: الباكند يعيد الحساب عند الحفظ
const amount = (i: Item) => Math.round(Number(i.quantity) * Number(i.unit_price) * 100) / 100
const progress = (i: Item) => Number(i.contract_quantity) > 0 ? `${((Number(i.previous_quantity) + Number(i.quantity)) / Number(i.contract_quantity) * 100).toFixed(1)}%` : '—'
const gross = computed(() => form.items.reduce((sum, i) => sum + amount(i), 0))
const part = (percent: number) => gross.value * Number(percent) / 100
const net = computed(() => gross.value + part(form.tax_percent) - part(form.retention_percent) - part(form.withholding_percent) - Number(form.advance_deduction) - Number(form.other_deductions))

const errors = computed(() => form.errors as Record<string, string>)

function submit() {
  if (props.claim)
    form.put(`/finance/progress-claims/${props.claim.id}`, { preserveScroll: true })
  else
    form.post(`/finance/${props.direction}-claims`, { preserveScroll: true })
}
</script>

<template>
  <Head :title="claim ? `تعديل ${claim.number}` : 'مستخلص جديد'" />

  <VCard dir="rtl" :title="claim ? `تعديل المستخلص ${claim.number}` : isClient ? 'مستخلص عميل جديد' : 'مستخلص مقاول جديد'">
    <VCardText>
      <VForm @submit.prevent="submit">
        <FormFeedbackSummary :inertia-form="form" />
        <VAlert v-if="previous && !claim" type="info" variant="tonal" class="mb-4">
          البنود من آخر مستخلص {{ previous.number }}، وكمياته نُقلت إلى خانة «السابق».
        </VAlert>
        <VRow>
          <VCol cols="12" md="4">
            <AppAutocomplete v-model="form.project_id" :items="projects" item-title="name" item-value="id" label="المشروع *" :disabled="!!claim" :hint="isClient && project?.client ? `العميل: ${project.client.name}` : ''" persistent-hint :error-messages="errors.project_id" />
          </VCol>
          <VCol v-if="!isClient" cols="12" md="4">
            <AppAutocomplete v-model="form.supplier_id" :items="subcontractors" item-title="name" item-value="id" label="المقاول *" :disabled="!!claim" no-data-text="أضف المقاول من «حسابات الموردين والمقاولين»" :error-messages="errors.supplier_id" />
          </VCol>
          <VCol cols="12" md="4">
            <AppAutocomplete v-model="form.contract_id" :items="contractItems" item-value="id" label="العقد" clearable :error-messages="errors.contract_id" />
          </VCol>
          <VCol cols="12" md="4">
            <AppDateTimePicker v-model="form.claim_date" label="تاريخ المستخلص *" :error-messages="errors.claim_date" />
          </VCol>
          <VCol cols="12" md="4">
            <AppDateTimePicker v-model="form.due_date" label="تاريخ الاستحقاق" :error-messages="errors.due_date" />
          </VCol>
        </VRow>

        <h3 class="text-subtitle-1 font-weight-bold mt-6 mb-3">
          البنود
        </h3>
        <VTable class="claim-items">
          <thead>
            <tr>
              <th style="min-inline-size: 240px;">
                البند <span class="required-star">*</span>
              </th><th>الوحدة</th><th>كمية العقد</th><th>السابق</th><th>الحالي <span class="required-star">*</span></th><th>السعر <span class="required-star">*</span></th><th>الإنجاز</th><th>القيمة</th><th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, i) in form.items" :key="i">
              <td><AppTextField v-model="item.description" aria-label="البند" hide-details="auto" :error-messages="errors[`items.${i}.description`]" /></td>
              <td><AppTextField v-model="item.unit" aria-label="الوحدة" hide-details /></td>
              <td><AppTextField v-model="item.contract_quantity" type="number" step="any" min="0" aria-label="كمية العقد" hide-details /></td>
              <td><AppTextField v-model="item.previous_quantity" :readonly="!!previous" type="number" step="any" min="0" aria-label="الكمية السابقة" hide-details /></td>
              <td><AppTextField v-model="item.quantity" type="number" step="any" aria-label="الكمية الحالية" hide-details="auto" :error-messages="errors[`items.${i}.quantity`]" /></td>
              <td><AppTextField v-model="item.unit_price" type="number" step="any" min="0" aria-label="السعر" hide-details="auto" :error-messages="errors[`items.${i}.unit_price`]" /></td>
              <td>{{ progress(item) }}</td>
              <td>{{ money(amount(item)) }}</td>
              <td><VBtn icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف البند" :disabled="form.items.length === 1" @click="form.items.splice(i, 1)" /></td>
            </tr>
          </tbody>
        </VTable>
        <VBtn class="mt-3" variant="tonal" prepend-icon="tabler-plus" @click="form.items.push(blank())">
          إضافة بند
        </VBtn>

        <h3 class="text-subtitle-1 font-weight-bold mt-6 mb-3">
          الضريبة والخصومات
        </h3>
        <VRow>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.tax_percent" type="number" step="0.01" min="0" max="100" label="ضريبة القيمة المضافة % *" :error-messages="errors.tax_percent" />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.retention_percent" type="number" step="0.01" min="0" max="100" label="محتجز ضمان الأعمال % *" :error-messages="errors.retention_percent" />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.withholding_percent" type="number" step="0.01" min="0" max="100" label="خصم وإضافة % *" :error-messages="errors.withholding_percent" />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.advance_deduction" type="number" step="0.01" min="0" label="استرداد دفعة مقدمة *" :hint="`المتاح: ${money(advance_available)}`" persistent-hint :error-messages="errors.advance_deduction" />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.other_deductions" type="number" step="0.01" min="0" label="خصومات أخرى *" :error-messages="errors.other_deductions" />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField v-model="form.deductions_note" label="سبب الخصم" :error-messages="errors.deductions_note" />
          </VCol>
          <VCol cols="12">
            <AppTextarea v-model="form.notes" label="ملاحظات" rows="2" :error-messages="errors.notes" />
          </VCol>
        </VRow>

        <div class="d-flex flex-wrap align-center gap-6 mt-4">
          <div>إجمالي الأعمال: <strong>{{ money(gross) }}</strong></div>
          <div :class="{ 'text-error': net < 0 }">
            الصافي المستحق: <strong dir="ltr">{{ money(net) }}</strong>
          </div>
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="router.visit(claim ? `/finance/progress-claims/${claim.id}` : `/finance/${direction}-claims`)">
            إلغاء
          </VBtn>
          <VBtn type="submit" :loading="form.processing">
            حفظ كمسودة
          </VBtn>
        </div>
      </VForm>
    </VCardText>
  </VCard>
</template>

<style scoped>
.claim-items :deep(td) {
  min-inline-size: 110px;
  padding-block: 6px;
}
</style>
