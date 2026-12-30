<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  entry: {
    id: number
    entry_number: string
    entry_date: string
    description: string
    narration: string | null
    status: string
    status_label: string
    payment_method_label: string | null
    total_debit: number
    total_credit: number
    created_at: string
    posted_at: string | null
    approved_by: number | null
    can_reverse: boolean
    lines: Array<{
      id: number
      account_id: number
      account: { account_code: string; account_name: string }
      description: string
      cost_center_name: string | null
      analysis_label: string | null
      debit_amount: number
      credit_amount: number
      notes: string | null
      line_order: number
    }>
    creator: { name: string } | null
    poster: { name: string } | null
  }
}>()

const { showAlert } = useDialog()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'decimal',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

const statusColor = props.entry.status === 'posted' ? 'success' : 'warning'

const showReverseDialog = ref(false)
const reverseReason = ref('')

function postEntry() {
  router.post(`/finance/journal-entries/${props.entry.id}/post`, {}, {
    preserveScroll: true,
    onSuccess: () => {},
    onError: (errors: any) => {
      if (errors?.post)
        showAlert(errors.post, 'error')
    },
  })
}

function approveEntry() {
  router.post(`/finance/journal-entries/${props.entry.id}/approve`, {}, {
    preserveScroll: true,
    onSuccess: () => {},
    onError: (errors: any) => {
      if (errors?.approve)
        showAlert(errors.approve, 'error')
    },
  })
}

function submitReverse() {
  if (!reverseReason.value.trim()) {
    showAlert('يرجى إدخال سبب العكس', 'error')
    return
  }
  router.post(`/finance/journal-entries/${props.entry.id}/reverse`, { reason: reverseReason.value }, {
    preserveScroll: false,
    onSuccess: () => {
      showReverseDialog.value = false
      reverseReason.value = ''
    },
    onError: (errors: any) => {
      if (errors?.reverse)
        showAlert(errors.reverse, 'error')
    },
  })
}
</script>

<template>
  <Head :title="`قيد ${entry.entry_number}`" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-3">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="tonal" size="48">
              <VIcon icon="tabler-book" size="24" />
            </VAvatar>
            <div>
              <h2 class="text-h5 mb-1">
                {{ entry.entry_number }}
              </h2>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ entry.entry_date }} — {{ entry.status_label }}<template v-if="entry.payment_method_label"> — طريقة الدفع: {{ entry.payment_method_label }}</template>
              </p>
            </div>
          </div>
          <div class="d-flex gap-2 flex-wrap">
            <VBtn
              variant="text"
              @click="router.visit('/finance/journal-entries')"
            >
              <VIcon icon="tabler-arrow-right" start />
              رجوع
            </VBtn>
            <VBtn
              v-if="entry.status === 'draft'"
              color="primary"
              variant="tonal"
              @click="router.visit(`/finance/journal-entries/${entry.id}/edit`)"
            >
              <VIcon icon="tabler-edit" start />
              تعديل
            </VBtn>
            <VBtn
              v-if="entry.status === 'draft'"
              color="success"
              @click="postEntry"
            >
              <VIcon icon="tabler-send" start />
              ترحيل القيد
            </VBtn>
            <VBtn
              v-if="entry.status === 'posted' && !entry.approved_by"
              color="info"
              variant="tonal"
              @click="approveEntry"
            >
              <VIcon icon="tabler-check" start />
              موافقة
            </VBtn>
            <VBtn
              v-if="entry.can_reverse"
              color="warning"
              variant="tonal"
              @click="showReverseDialog = true"
            >
              <VIcon icon="tabler-arrow-back" start />
              عكس القيد
            </VBtn>
          </div>
        </VCardTitle>

        <VDivider />

        <VCardText>
          <VRow>
            <VCol cols="12" md="6">
              <div class="text-body-2 text-medium-emphasis mb-1">
                البيان
              </div>
              <p class="text-body-1 mb-0">
                {{ entry.description }}
              </p>
              <p v-if="entry.narration" class="text-body-2 text-medium-emphasis mt-2 mb-0">
                {{ entry.narration }}
              </p>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-body-2 text-medium-emphasis mb-1">
                تاريخ القيد
              </div>
              <p class="text-body-1 mb-0">
                {{ entry.entry_date }}
              </p>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-body-2 text-medium-emphasis mb-1">
                الحالة
              </div>
              <VChip :color="statusColor" size="small" label>
                {{ entry.status_label }}
              </VChip>
            </VCol>
          </VRow>

          <div class="text-body-2 text-medium-emphasis mt-4 mb-2">
            تفاصيل الأسطر
          </div>
          <VTable class="journal-lines-table">
            <thead>
              <tr>
                <th class="text-start">
                  الحساب
                </th>
                <th class="text-start">
                  التحليل
                </th>
                <th class="text-start">
                  البيان
                </th>
                <th class="text-start">
                  مركز التكلفة
                </th>
                <th class="text-end">
                  مدين
                </th>
                <th class="text-end">
                  دائن
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="line in entry.lines" :key="line.id">
                <td>
                  <span class="font-weight-medium">{{ line.account.account_code }}</span>
                  — {{ line.account.account_name }}
                </td>
                <td>{{ line.analysis_label || '—' }}</td>
                <td>{{ line.description || '—' }}</td>
                <td>{{ line.cost_center_name || '—' }}</td>
                <td class="text-end">
                  {{ line.debit_amount > 0 ? formatCurrency(line.debit_amount) : '—' }}
                </td>
                <td class="text-end">
                  {{ line.credit_amount > 0 ? formatCurrency(line.credit_amount) : '—' }}
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="font-weight-bold">
                <td colspan="4" class="text-end">
                  الإجمالي
                </td>
                <td class="text-end">
                  {{ formatCurrency(entry.total_debit) }}
                </td>
                <td class="text-end">
                  {{ formatCurrency(entry.total_credit) }}
                </td>
              </tr>
            </tfoot>
          </VTable>

          <VRow class="mt-4">
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis">
                أنشئ بواسطة
              </div>
              <p class="text-body-2 mb-0">
                {{ entry.creator?.name ?? '—' }}
              </p>
            </VCol>
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis">
                تاريخ الإنشاء
              </div>
              <p class="text-body-2 mb-0">
                {{ entry.created_at }}
              </p>
            </VCol>
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis">
                مرحل بواسطة / التاريخ
              </div>
              <p class="text-body-2 mb-0">
                {{ entry.poster?.name ?? '—' }} {{ entry.posted_at ? `— ${entry.posted_at}` : '' }}
              </p>
            </VCol>
          </VRow>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>

  <!-- Reverse dialog -->
  <VDialog v-model="showReverseDialog" max-width="500" persistent>
    <VCard>
      <VCardTitle>عكس القيد</VCardTitle>
      <VCardText>
        <p class="text-body-2 mb-3">
          سيتم إنشاء قيد معاكس لهذا القيد وترحيله بتاريخ اليوم. يرجى إدخال سبب العكس.
        </p>
        <AppTextField
          v-model="reverseReason"
          label="سبب العكس *"
          placeholder="مثال: تصحيح خطأ أو إلغاء العملية"
          multiline
          rows="3"
        />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="showReverseDialog = false">
          إلغاء
        </VBtn>
        <VBtn color="warning" @click="submitReverse">
          تأكيد العكس
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.journal-lines-table tfoot tr {
  border-top: 2px solid rgb(var(--v-border-color));
}
</style>
