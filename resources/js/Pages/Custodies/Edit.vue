<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

import { ROUTES } from '@/routes/app-paths'

interface ClientFileOption {
  id: number
  file_number: string
  client_id: number | null
  client_name: string
  client_company: string
  activity: string
  label: string
}

interface ClientOption {
  title: string
  subtitle: string
  value: number
}

const props = defineProps<{
  custody: {
    id: number
    amount: number
    employee_id: number | null
    client_id: number | null
    client_file_id: number | null
    cost_center_id: number | null
    purpose: string | null
    payment_method?: string | null
    status: string
    notes: string | null
  }
  employees: Array<{ id: number; name: string; email: string }>
  clients?: Array<{ id: number; name: string; company: string | null; phone: string | null }>
  clientFiles?: ClientFileOption[]
  costCenters?: Array<{ id: number; code: string; name: string; project_id: number | null }>
}>()

const form = useForm({
  amount: Number(props.custody.amount ?? 0),
  employee_id: props.custody.employee_id ?? null,
  client_id: props.custody.client_id ?? null,
  client_file_id: props.custody.client_file_id ?? null,
  cost_center_id: props.custody.cost_center_id ?? null,
  purpose: props.custody.purpose ?? '',
  payment_method: (props.custody.payment_method ?? 'cash') as string | null,
  bank_account_id: (props.custody.bank_account_id ?? null) as number | null,
  notes: props.custody.notes ?? '',
})

// ── Client selector ──────────────────────────────────────────────────
const selectedClientId = ref<number | null>(props.custody.client_id ?? null)

const clientOptions = computed((): ClientOption[] => {
  if (!props.clients?.length) return []
  return props.clients.map(c => ({
    title: c.name,
    subtitle: c.company || c.phone || '',
    value: c.id,
  }))
})

const hasClients = computed(() => !!props.clients?.length)

function clearClientAndFile() {
  selectedClientId.value = null
  form.client_id = null
  form.client_file_id = null
  selectedFile.value = null
}

watch(selectedClientId, (clientId) => {
  form.client_id = clientId
  if (!clientId) return
  if (form.client_file_id) {
    const current = props.clientFiles?.find(f => f.id === form.client_file_id)
    if (current && current.client_id !== clientId) {
      form.client_file_id = null
      selectedFile.value = null
    }
  }
})

// ── File filter ─────────────────────────────────────────────
const selectedFile = ref<ClientFileOption | null>(
  props.clientFiles?.find(f => f.id === props.custody.client_file_id) ?? null,
)

const filteredClientFiles = computed(() => {
  if (!props.clientFiles?.length) return []
  let files = props.clientFiles
  if (selectedClientId.value)
    files = files.filter(f => f.client_id === selectedClientId.value)

  return files
})

const fileOptions = computed(() => {
  return filteredClientFiles.value.map(f => ({
    title: f.file_number + ' — ' + f.client_name,
    subtitle: f.client_company || f.activity || '',
    value: f.id,
  }))
})

watch(() => form.client_file_id, (id) => {
  if (!id) {
    selectedFile.value = null
    return
  }
  selectedFile.value = props.clientFiles?.find(f => f.id === id) ?? null
  if (selectedFile.value?.client_id && selectedFile.value.client_id !== selectedClientId.value) {
    selectedClientId.value = selectedFile.value.client_id
    form.client_id = selectedFile.value.client_id
  }
})

// ── Misc ─────────────────────────────────────────────────────────────
const employeeOptions = computed(() => {
  if (!props.employees?.length) return []
  return props.employees.map(emp => ({
    title: emp.name,
    subtitle: emp.email,
    value: emp.id,
  }))
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount || 0)
}

function clientFilter(_value: string, query: string, item: any): boolean {
  const q = query.toLowerCase().trim()
  if (!q) return true
  const title = (item?.raw?.title ?? '').toLowerCase()
  const subtitle = (item?.raw?.subtitle ?? '').toLowerCase()
  return title.includes(q) || subtitle.includes(q)
}

function submit() {
  form.put(`/custodies/${props.custody.id}`, { preserveScroll: true })
}
</script>

<script lang="ts">
export default {
  name: 'CustodiesEdit',
}
</script>

<template>
  <Head title="تعديل عهدة مالية" />

  <div class="custody-edit-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <!-- Header -->
        <VCard class="custody-header-card mb-5" elevation="0">
          <VCardText class="d-flex align-center justify-space-between flex-wrap gap-3 pa-5">
            <div class="d-flex align-center gap-3">
              <VAvatar color="warning" variant="tonal" size="52">
                <VIcon icon="tabler-edit" size="28" />
              </VAvatar>
              <div>
                <h1 class="text-h5 font-weight-bold mb-0">تعديل عهدة مالية</h1>
              </div>
            </div>
            <VBtn
              variant="tonal"
              color="secondary"
              rounded="lg"
              min-height="44"
              @click="$inertia.visit(ROUTES.CUSTODIES_INDEX)"
            >
              <VIcon icon="tabler-arrow-right" start />
              رجوع للقائمة
            </VBtn>
          </VCardText>
        </VCard>

        <VForm @submit.prevent="submit">
          <FormFeedbackSummary :inertia-form="form" />

          <VRow>
            <!-- Col 1: Employee + Amount + Purpose/Notes -->
            <VCol cols="12" lg="7">
              <VCard class="section-card h-100" elevation="0">
                <VCardTitle class="section-title d-flex align-center gap-2 pa-4 pb-2">
                  <VIcon icon="tabler-user-circle" color="primary" size="20" />
                  بيانات الموظف والمبلغ
                </VCardTitle>
                <VDivider />
                <VCardText class="pa-4">
                  <VRow>
                    <VCol cols="12">
                      <AppAutocomplete
                        v-model="form.employee_id"
                        :items="employeeOptions"
                        item-title="title"
                        item-value="value"
                        label="الموظف حامل العهدة *"
                        clearable
                        placeholder="اكتب اسم الموظف أو بريده للبحث..."
                        no-data-text="لا توجد نتائج"
                        prepend-inner-icon="tabler-user"
                        :custom-filter="clientFilter"
                        :error-messages="form.errors.employee_id"
                      >
                        <template #item="{ item, props: itemProps }">
                          <VListItem v-bind="itemProps" :title="item.raw.title">
                            <template v-if="item.raw.subtitle" #subtitle>
                              <span class="text-caption text-medium-emphasis">{{ item.raw.subtitle }}</span>
                            </template>
                          </VListItem>
                        </template>
                      </AppAutocomplete>
                    </VCol>

                    <VCol cols="12">
                      <AppTextField
                        v-model.number="form.amount"
                        label="مبلغ العهدة *"
                        type="number"
                        step="0.01"
                        min="0.01"
                        placeholder="0.00"
                        suffix="ج.م"
                        :error-messages="form.errors.amount"
                      />
                      <p class="text-caption text-success font-weight-medium mt-1 mb-0">
                        {{ formatCurrency(Number(form.amount) || 0) }}
                      </p>
                    </VCol>

                    <VCol cols="12">
                      <AppSelect
                        v-model="form.cost_center_id"
                        :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
                        label="مركز التكلفة (اختياري)"
                        clearable
                        :error-messages="form.errors.cost_center_id"
                      />
                    </VCol>

                    <VCol cols="12" md="6">
                      <PaymentMethodSelect
                        v-model="form.payment_method"
                        basic
                        v-model:bank-account-id="form.bank_account_id"
                        :bank-error-messages="form.errors.bank_account_id"
                        :label="custody.status === 'approved' ? 'طريقة الدفع *' : 'طريقة الدفع'"
                        clearable
                        :error-messages="form.errors.payment_method"
                      />
                    </VCol>

                    <VCol cols="12">
                      <AppTextarea
                        v-model="form.purpose"
                        label="الغرض"
                        placeholder="أدخل الغرض من العهدة"
                        rows="2"
                        :error-messages="form.errors.purpose"
                      />
                    </VCol>

                    <VCol cols="12">
                      <AppTextarea
                        v-model="form.notes"
                        label="ملاحظات عامة"
                        placeholder="أدخل أي ملاحظات إضافية"
                        rows="2"
                        :error-messages="form.errors.notes"
                      />
                    </VCol>
                  </VRow>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Col 2: Client + File Link -->
            <VCol cols="12" lg="5">
              <VCard
                class="section-card h-100"
                :class="{ 'file-linked': !!form.client_file_id, 'client-linked': !!selectedClientId && !form.client_file_id }"
                elevation="0"
              >
                <VCardTitle class="section-title d-flex align-center gap-2 pa-4 pb-2">
                  <VIcon icon="tabler-user-check" color="warning" size="20" />
                  ربط بعميل وملف
                  <VSpacer />
                  <VChip v-if="form.client_file_id" color="success" size="x-small">
                    <VIcon start icon="tabler-folder-filled" size="12" />
                    مرتبط بملف
                  </VChip>
                  <VChip v-else-if="selectedClientId" color="warning" size="x-small" variant="tonal">
                    <VIcon start icon="tabler-user" size="12" />
                    عميل محدد
                  </VChip>
                  <VChip v-else color="default" size="x-small" variant="tonal">
                    اختياري
                  </VChip>
                </VCardTitle>
                <VDivider />
                <VCardText class="pa-4">
                  <VAlert
                    type="info"
                    variant="tonal"
                    density="compact"
                    rounded="lg"
                    class="mb-4"
                    icon="tabler-info-circle"
                  >
                    <span class="text-body-2">
                      اختر العميل أولاً، ثم اختر الملف المحدد — أو اتركهما فارغَين.
                    </span>
                  </VAlert>

                  <!-- Step 1: Client -->
                  <div class="step-label text-caption text-medium-emphasis mb-1">
                    <VIcon icon="tabler-circle-number-1" size="14" class="me-1" />
                    اختر العميل
                  </div>
                  <AppAutocomplete
                    v-model="selectedClientId"
                    :items="clientOptions"
                    item-title="title"
                    item-value="value"
                    label="العميل (اختياري)"
                    clearable
                    :placeholder="hasClients ? 'اكتب اسم العميل أو الشركة للبحث...' : 'لا توجد عملاء مسجّلين'"
                    :disabled="!hasClients"
                    no-data-text="لا توجد نتائج"
                    class="mb-1"
                    :custom-filter="clientFilter"
                    :error-messages="form.errors.client_id"
                    @click:clear="clearClientAndFile"
                  >
                    <template #item="{ item, props: itemProps }">
                      <VListItem v-bind="itemProps" :title="item.raw.title">
                        <template v-if="item.raw.subtitle" #subtitle>
                          <span class="text-caption text-medium-emphasis">{{ item.raw.subtitle }}</span>
                        </template>
                      </VListItem>
                    </template>
                  </AppAutocomplete>

                  <!-- Selected client info -->
                  <Transition name="fade-slide">
                    <VCard
                      v-if="selectedClientId && !form.client_file_id"
                      class="file-detail-card mt-2 mb-2"
                      color="warning"
                      variant="tonal"
                      rounded="lg"
                    >
                      <VCardText class="pa-2 d-flex align-center gap-2">
                        <VIcon icon="tabler-user-check" size="16" />
                        <span class="text-caption font-weight-medium">
                          {{ clients?.find(c => c.id === selectedClientId)?.name }}
                        </span>
                        <span v-if="clients?.find(c => c.id === selectedClientId)?.company" class="text-caption text-medium-emphasis">
                          — {{ clients?.find(c => c.id === selectedClientId)?.company }}
                        </span>
                      </VCardText>
                    </VCard>
                  </Transition>

                  <div v-if="!hasClients" class="text-center py-3">
                    <VIcon icon="tabler-users-minus" size="36" color="warning" class="mb-1" />
                    <p class="text-body-2 text-medium-emphasis mb-0">
                      لا يوجد عملاء مسجّلون بعد.
                    </p>
                  </div>

                  <VDivider class="my-3" />

                  <!-- Step 2: File -->
                  <div class="step-label text-caption text-medium-emphasis mb-1">
                    <VIcon icon="tabler-circle-number-2" size="14" class="me-1" />
                    اختر الملف
                    <span v-if="selectedClientId && clientFiles?.length" class="text-warning ms-1">
                      ({{ filteredClientFiles.length }} ملف للعميل)
                    </span>
                    <span v-if="!clientFiles?.length" class="text-medium-emphasis ms-1 font-weight-normal">(لا توجد ملفات)</span>
                  </div>

                  <AppAutocomplete
                    v-model="form.client_file_id"
                    :items="fileOptions"
                    item-title="title"
                    item-value="value"
                    label="الملف (اختياري)"
                    clearable
                    placeholder="اكتب رقم الملف أو اسم العميل..."
                    :disabled="!clientFiles?.length"
                    :error-messages="form.errors.client_file_id"
                    no-data-text="لا توجد نتائج"
                    :custom-filter="clientFilter"
                  >
                    <template #item="{ item, props: itemProps }">
                      <VListItem v-bind="itemProps" :title="item.raw.title">
                        <template v-if="item.raw.subtitle" #subtitle>
                          <span class="text-caption text-medium-emphasis">{{ item.raw.subtitle }}</span>
                        </template>
                      </VListItem>
                    </template>
                  </AppAutocomplete>

                  <Transition name="fade-slide">
                    <VCard
                      v-if="selectedFile"
                      class="file-detail-card mt-4"
                      color="primary"
                      variant="tonal"
                      rounded="lg"
                    >
                      <VCardText class="pa-3">
                        <div class="d-flex align-center gap-2 mb-2">
                          <VIcon icon="tabler-folder-filled" size="18" />
                          <span class="text-body-2 font-weight-bold">{{ selectedFile.file_number }}</span>
                          <VSpacer />
                          <VChip size="x-small" color="primary">ملف محدد</VChip>
                        </div>
                        <div class="file-detail-row">
                          <VIcon icon="tabler-user" size="14" class="me-1" />
                          <span class="text-caption font-weight-medium">{{ selectedFile.client_name }}</span>
                        </div>
                        <div v-if="selectedFile.client_company" class="file-detail-row">
                          <VIcon icon="tabler-briefcase" size="14" class="me-1" />
                          <span class="text-caption text-medium-emphasis">{{ selectedFile.client_company }}</span>
                        </div>
                        <div v-if="selectedFile.activity" class="file-detail-row">
                          <VIcon icon="tabler-activity" size="14" class="me-1" />
                          <span class="text-caption text-medium-emphasis">{{ selectedFile.activity }}</span>
                        </div>
                      </VCardText>
                    </VCard>
                  </Transition>

                  <div v-if="!clientFiles?.length" class="text-center py-2">
                    <p class="text-caption text-medium-emphasis mb-0">
                      لا توجد ملفات — يمكن ربط العهدة بالعميل مباشرةً بالخطوة الأولى.
                    </p>
                  </div>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Actions -->
            <VCol cols="12">
              <div class="d-flex gap-3 justify-end flex-wrap">
                <VBtn
                  variant="tonal"
                  color="secondary"
                  min-height="44"
                  @click="$inertia.visit(ROUTES.CUSTODIES_INDEX)"
                >
                  إلغاء
                </VBtn>
                <VBtn
                  type="submit"
                  color="warning"
                  min-height="44"
                  min-width="140"
                  :loading="form.processing"
                  :disabled="!form.employee_id || Number(form.amount) <= 0"
                >
                  <VIcon icon="tabler-device-floppy" start />
                  حفظ التعديلات
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VForm>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.custody-edit-page {
  padding: 12px;
  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) {
    padding: 20px;
    max-width: min(1060px, var(--app-content-max-width, 100%));
    margin-inline: auto;
    box-sizing: border-box;
  }
}

.custody-header-card,
.section-card {
  border: 1px solid rgba(var(--v-border-color), 0.22);
  border-radius: 14px !important;
  overflow: visible;
}

.section-title {
  font-size: 0.9rem;
  font-weight: 700;
  letter-spacing: 0.01em;
  color: rgba(var(--v-theme-on-surface), 0.85);
}

.file-linked {
  border-color: rgba(var(--v-theme-success), 0.4) !important;
  box-shadow: 0 0 0 2px rgba(var(--v-theme-success), 0.12) !important;
}

.client-linked {
  border-color: rgba(var(--v-theme-warning), 0.4) !important;
  box-shadow: 0 0 0 2px rgba(var(--v-theme-warning), 0.10) !important;
}

.step-label {
  display: flex;
  align-items: center;
  font-weight: 600;
}

.file-detail-card {
  border: 1px solid rgba(var(--v-theme-primary), 0.2) !important;
}

.file-detail-row {
  display: flex;
  align-items: center;
  margin-bottom: 2px;
}

.fade-slide-enter-active,
.fade-slide-leave-active { transition: all 0.25s ease; }
.fade-slide-enter-from,
.fade-slide-leave-to { opacity: 0; transform: translateY(-8px); }
</style>
