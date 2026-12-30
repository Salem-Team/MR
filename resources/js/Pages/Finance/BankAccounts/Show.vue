<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  bankAccount: {
    id: number
    account_name: string
    bank_name: string
    account_number: string
    iban: string | null
    swift_code: string | null
    currency: string
    balance_currency: string
    balance: number
    opening_balance: number
    status: string
    status_label: string
    opening_date: string
    closing_date: string | null
    notes: string | null
    created_at: string
    created_at_formatted: string
  }
}>()

const { showConfirmDelete } = useDialog()

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'warning',
    closed: 'error',
  }
  return colors[status] || 'default'
}

async function deleteBankAccount() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الحساب البنكي؟')) {
    router.delete(`/finance/bank-accounts/${props.bankAccount.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/bank-accounts')
      },
    })
  }
}
</script>

<template>
  <Head :title="`حساب بنكي ${bankAccount.account_name}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <div class="d-flex align-center gap-4">
              <VAvatar
                color="primary"
                size="56"
              >
                <VIcon
                  icon="tabler-building-bank"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ bankAccount.account_name }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  {{ bankAccount.bank_name }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/bank-accounts/${bankAccount.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                @click="deleteBankAccount"
              >
                حذف
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/bank-accounts')"
              >
                <VIcon
                  icon="tabler-arrow-right"
                  start
                />
                رجوع
              </VBtn>
            </div>
          </VCardTitle>

          <VDivider />

          <VCardText>
            <!-- Account Status -->
            <div class="mb-6">
              <VChip
                :color="getStatusColor(bankAccount.status)"
                size="large"
                label
              >
                {{ bankAccount.status_label }}
              </VChip>
            </div>

            <!-- Account Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات الحساب
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>اسم الحساب:</strong> {{ bankAccount.account_name }}
                    </div>
                    <div class="mb-2">
                      <strong>اسم البنك:</strong> {{ bankAccount.bank_name }}
                    </div>
                    <div class="mb-2">
                      <strong>رقم الحساب:</strong> {{ bankAccount.account_number }}
                    </div>
                    <div
                      v-if="bankAccount.iban"
                      class="mb-2"
                    >
                      <strong>IBAN:</strong> {{ bankAccount.iban }}
                    </div>
                    <div
                      v-if="bankAccount.swift_code"
                      class="mb-2"
                    >
                      <strong>SWIFT Code:</strong> {{ bankAccount.swift_code }}
                    </div>
                    <div class="mb-2">
                      <strong>العملة:</strong> {{ bankAccount.currency }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات مالية
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>الرصيد الحالي:</strong>
                      <span class="font-weight-bold text-h6">
                        {{ formatCurrency(bankAccount.balance, bankAccount.balance_currency) }}
                      </span>
                    </div>
                    <div class="mb-2">
                      <strong>الرصيد الافتتاحي:</strong>
                      {{ formatCurrency(bankAccount.opening_balance, bankAccount.balance_currency) }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ الافتتاح:</strong> {{ formatDate(bankAccount.opening_date) }}
                    </div>
                    <div
                      v-if="bankAccount.closing_date"
                      class="mb-2"
                    >
                      <strong>تاريخ الإغلاق:</strong> {{ formatDate(bankAccount.closing_date) }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ الإنشاء:</strong> {{ formatDate(bankAccount.created_at) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Notes -->
            <VRow
              v-if="bankAccount.notes"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات
                  </VCardTitle>
                  <VCardText>
                    {{ bankAccount.notes }}
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
