<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clientFile: {
    id: number
    file_number: string
    client_id: number | null
    legal_entity: string | null
    ats: string | null
    period: string | null
    work_code: string | null
    qm: string | null
    activity: string | null
    client_phone: string | null
    phone_number: string | null
    funder_name: string | null
    funder_address: string | null
    mailing_address: string | null
    declaration_signature: string | null
    card_number: string | null
    notes: string | null
  }
  clients: Array<{ id: number; name: string; company: string | null; phone: string | null; address: string | null; email: string | null }>
  legalEntityOptions: Record<string, string>
}>()

const form = useForm({
  file_number: props.clientFile.file_number || '',
  client_id: props.clientFile.client_id,
  legal_entity: props.clientFile.legal_entity || '',
  ats: props.clientFile.ats || '',
  period: props.clientFile.period || '',
  work_code: props.clientFile.work_code || '',
  qm: props.clientFile.qm || '',
  activity: props.clientFile.activity || '',
  client_phone: props.clientFile.client_phone || '',
  phone_number: props.clientFile.phone_number || '',
  funder_name: props.clientFile.funder_name || '',
  funder_address: props.clientFile.funder_address || '',
  mailing_address: props.clientFile.mailing_address || '',
  declaration_signature: props.clientFile.declaration_signature || '',
  card_number: props.clientFile.card_number || '',
  notes: props.clientFile.notes || '',
})

const legalEntityItems = Object.entries(props.legalEntityOptions || {}).map(([value, title]) => ({ title, value }))

const clientItems = props.clients.map(c => ({
  title: c.company ? `${c.name} - ${c.company}` : c.name,
  value: c.id,
}))

function onClientChange() {
  if (form.client_id) {
    const client = props.clients.find(c => c.id === form.client_id)
    if (client) {
      form.client_phone = form.client_phone || client.phone || ''
      form.funder_name = form.funder_name || client.name || ''
      form.funder_address = form.funder_address || client.address || ''
    }
  }
}

function submit() {
  form.put(`/finance/client-files/${props.clientFile.id}`, { preserveScroll: true })
}
</script>

<template>
  <Head :title="`تعديل ملف تسوية ${clientFile.file_number}`" />
  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="show-info-card">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
            <span class="text-h5">تعديل ملف تسوية — {{ clientFile.file_number }}</span>
            <VBtn
              variant="tonal"
              color="primary"
              :href="`/finance/client-files/${clientFile.id}`"
              prepend-icon="tabler-arrow-left"
            >
              رجوع للكشف
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <!-- بيانات الملف والعميل -->
              <VRow>
                <VCol cols="12" md="4">
                  <VTextField
                    v-model="form.file_number"
                    label="رقم الملف *"
                    density="comfortable"
                    :error-messages="form.errors.file_number"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.client_id"
                    :items="clientItems"
                    item-title="title"
                    item-value="value"
                    label="اسم العميل"
                    placeholder="اختر العميل"
                    clearable
                    density="comfortable"
                    :error-messages="form.errors.client_id"
                    @update:model-value="onClientChange"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <VSelect
                    v-model="form.legal_entity"
                    :items="legalEntityItems"
                    item-title="title"
                    item-value="value"
                    label="الكيان القانوني"
                    placeholder="جمعية / شركة / فردي"
                    clearable
                    density="comfortable"
                    :error-messages="form.errors.legal_entity"
                  />
                </VCol>
              </VRow>

              <VRow>
                <VCol cols="12" md="3">
                  <VTextField
                    v-model="form.ats"
                    label="ا.ت.ص"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.ats"
                  />
                </VCol>
                <VCol cols="12" md="3">
                  <VTextField
                    v-model="form.period"
                    label="الفترة (مثل: ق 6-2025)"
                    placeholder="ق 6-2025"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.period"
                  />
                </VCol>
                <VCol cols="12" md="3">
                  <VTextField
                    v-model="form.work_code"
                    label="ك.عمل"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.work_code"
                  />
                </VCol>
                <VCol cols="12" md="3">
                  <VTextField
                    v-model="form.qm"
                    label="ق.م"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.qm"
                  />
                </VCol>
              </VRow>

              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.activity"
                    label="النشاط"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.activity"
                  />
                </VCol>
              </VRow>

              <VDivider class="my-4" />

              <!-- الاتصال والعنوان -->
              <h3 class="text-h6 mb-3">
                بيانات الاتصال والعنوان
              </h3>
              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.client_phone"
                    label="تليفون العميل"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.client_phone"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.phone_number"
                    label="رقم تليفون"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.phone_number"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.funder_name"
                    label="اسم الممول"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.funder_name"
                  />
                </VCol>
                <VCol cols="12">
                  <VTextField
                    v-model="form.funder_address"
                    label="عنوان الممول"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.funder_address"
                  />
                </VCol>
                <VCol cols="12">
                  <VTextField
                    v-model="form.mailing_address"
                    label="عنوان المراسلات"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.mailing_address"
                  />
                </VCol>
              </VRow>

              <VDivider class="my-4" />

              <!-- توقيع الإقرار ورقم البطاقة -->
              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.declaration_signature"
                    label="توقيع الإقرار"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.declaration_signature"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.card_number"
                    label="رقم البطاقة"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.card_number"
                  />
                </VCol>
                <VCol cols="12">
                  <VTextarea
                    v-model="form.notes"
                    label="ملاحظات"
                    rows="3"
                    density="comfortable"
                    clearable
                    :error-messages="form.errors.notes"
                  />
                </VCol>
              </VRow>

              <VDivider class="my-4" />

              <div class="d-flex gap-2 justify-end">
                <VBtn
                  type="button"
                  variant="outlined"
                  :href="`/finance/client-files/${clientFile.id}`"
                >
                  إلغاء
                </VBtn>
                <VBtn
                  type="submit"
                  color="primary"
                  :loading="form.processing"
                >
                  حفظ التعديلات
                </VBtn>
              </div>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
