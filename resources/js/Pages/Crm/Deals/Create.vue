<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clients: Array<{ id: number; name: string; company?: string | null }>
  owners: Array<{ id: number; name: string }>
  stages: Record<string, string>
  quotes: Array<{ id: number; quote_number: string; client_id: number | null }>
  contracts: Array<{ id: number; contract_number: string; client_id: number | null; subject?: string }>
  defaultCurrency: string
  client_id?: number | null
}>()

const form = useForm({
  client_id: (props.client_id ?? null) as number | null,
  title: '',
  value: null as number | null,
  currency: props.defaultCurrency || 'EGP',
  stage: 'qualification',
  owner_id: null as number | null,
  expected_close_date: null as string | null,
  price_quote_id: null as number | null,
  contract_id: null as number | null,
  notes: '',
})

const stageItems = computed(() => Object.entries(props.stages).map(([value, title]) => ({ title, value })))
const filteredQuotes = computed(() => props.quotes.filter(q => !form.client_id || q.client_id === form.client_id))
const filteredContracts = computed(() => props.contracts.filter(c => !form.client_id || c.client_id === form.client_id))

watch(() => form.client_id, () => {
  form.price_quote_id = null
  form.contract_id = null
})

function submit() {
  form.post('/crm/deals')
}
</script>

<template>
  <Head title="صفقة جديدة" />

  <div
    class="premium-page-container"
    dir="rtl"
  >
    <VCard class="glass-card mb-6">
      <VCardText class="pa-6">
        <h1 class="text-h4 font-weight-bold mb-1">
          صفقة جديدة
        </h1>
        <p class="text-medium-emphasis mb-0">
          ربط فرصة بيعية بعميل ومتابعة مرحلتها
        </p>
      </VCardText>
    </VCard>

    <VCard class="glass-card">
      <VCardText class="pa-6">
        <FormFeedbackSummary :form="form" />
        <VRow>
          <VCol
            cols="12"
            md="6"
          >
            <VSelect
              v-model="form.client_id"
              :items="clients"
              item-title="name"
              item-value="id"
              label="العميل *"
              :error-messages="form.errors.client_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VTextField
              v-model="form.title"
              label="عنوان الصفقة *"
              :error-messages="form.errors.title"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VTextField
              v-model.number="form.value"
              type="number"
              label="القيمة"
              :error-messages="form.errors.value"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VTextField
              v-model="form.currency"
              label="العملة *"
              :error-messages="form.errors.currency"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VSelect
              v-model="form.stage"
              :items="stageItems"
              item-title="title"
              item-value="value"
              label="المرحلة *"
              :error-messages="form.errors.stage"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VSelect
              v-model="form.owner_id"
              :items="owners"
              item-title="name"
              item-value="id"
              label="المالك"
              clearable
              :error-messages="form.errors.owner_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VTextField
              v-model="form.expected_close_date"
              type="date"
              label="تاريخ الإغلاق المتوقع"
              :error-messages="form.errors.expected_close_date"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VSelect
              v-model="form.price_quote_id"
              :items="filteredQuotes"
              item-title="quote_number"
              item-value="id"
              label="عرض السعر (اختياري)"
              clearable
              :error-messages="form.errors.price_quote_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VSelect
              v-model="form.contract_id"
              :items="filteredContracts"
              :item-title="(c: any) => c.contract_number + (c.subject ? ` — ${c.subject}` : '')"
              item-value="id"
              label="العقد (اختياري)"
              clearable
              :error-messages="form.errors.contract_id"
            />
          </VCol>
          <VCol cols="12">
            <VTextarea
              v-model="form.notes"
              label="ملاحظات"
              rows="3"
              :error-messages="form.errors.notes"
            />
          </VCol>
        </VRow>
        <div class="d-flex gap-3 justify-end mt-4">
          <VBtn
            variant="tonal"
            color="secondary"
            :href="'/crm/deals'"
          >
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            :loading="form.processing"
            @click="submit"
          >
            حفظ
          </VBtn>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>
