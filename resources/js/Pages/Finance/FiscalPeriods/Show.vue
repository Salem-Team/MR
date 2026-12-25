<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useLayoutConfigStore } from '@layouts/stores/config'
import { ContentWidth } from '@layouts/enums'
import { onMounted, onUnmounted } from 'vue'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  period: {
    id: number
    period_name: string
    start_date: string
    end_date: string
    fiscal_year: number
    period_number: number
    status: string
    notes: string | null
    closed_at: string | null
    closed_by: {
      name: string
    } | null
  }
  stats: {
    total_entries: number
    posted_entries: number
    total_invoices: number
    total_expenses: number
    total_payments: number
  }
  can: { close: boolean; edit: boolean; reopen: boolean }
}>()
const layoutStore = useLayoutConfigStore()
const { showConfirm } = useDialog()
const originalContentWidth = layoutStore.appContentWidth.value

onMounted(() => {
  layoutStore.appContentWidth = ContentWidth.Fluid
})

onUnmounted(() => {
  layoutStore.appContentWidth = originalContentWidth
})

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    Open: 'success',
    Closed: 'error',
  }
  return colors[status] || 'default'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    Open: 'مفتوحة',
    Closed: 'مغلقة',
  }
  return labels[status] || 'غير محدد'
}

function closePeriod() {
  showConfirm({ title: 'تأكيد الإغلاق', message: 'هل أنت متأكد من إغلاق هذه الفترة المالية؟', confirmText: 'إغلاق', variant: 'warning' }).then((ok) => {
    if (ok) {
      router.post(`/finance/fiscal-periods/${props.period.id}/close`, {}, {
        preserveScroll: true,
      })
    }
  })
}

function reopenPeriod() {
  showConfirm({ title: 'إعادة فتح الفترة', message: 'بعد إعادة الفتح هيقدر أي مستخدم يسجل ويعدل في هذه الفترة. هل أنت متأكد؟', confirmText: 'إعادة فتح', variant: 'warning' }).then((ok) => {
    if (ok) {
      router.post(`/finance/fiscal-periods/${props.period.id}/reopen`, {}, {
        preserveScroll: true,
      })
    }
  })
}
</script>

<template>
  <Head :title="`فترة ${period.period_name}`" />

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
                  icon="tabler-calendar"
                  size="28"
                />
              </VAvatar>
              <div>
                <h2 class="text-h5 mb-1">
                  {{ period.period_name }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  السنة المالية: {{ period.fiscal_year }}
                </p>
              </div>
            </div>
            <div class="d-flex gap-2">
              <VBtn
                v-if="period.status === 'Open' && can.close"
                color="error"
                prepend-icon="tabler-lock"
                @click="closePeriod"
              >
                إغلاق الفترة
              </VBtn>
              <VBtn
                v-if="period.status === 'Open' && can.edit"
                color="primary"
                prepend-icon="tabler-edit"
                @click="$inertia.visit(`/finance/fiscal-periods/${period.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="period.status === 'Closed' && can.reopen"
                color="warning"
                prepend-icon="tabler-lock-open"
                @click="reopenPeriod"
              >
                إعادة فتح الفترة
              </VBtn>
              <VBtn
                variant="text"
                @click="$inertia.visit('/finance/fiscal-periods')"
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
            <!-- Period Status -->
            <div class="mb-6">
              <VChip
                :color="getStatusColor(period.status)"
                size="large"
                label
              >
                {{ getStatusLabel(period.status) }}
              </VChip>
            </div>

            <!-- Period Information -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    معلومات الفترة
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>اسم الفترة:</strong> {{ period.period_name }}
                    </div>
                    <div class="mb-2">
                      <strong>السنة المالية:</strong> {{ period.fiscal_year }}
                    </div>
                    <div class="mb-2">
                      <strong>رقم الفترة:</strong> {{ period.period_number }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ البداية:</strong> {{ formatDate(period.start_date) }}
                    </div>
                    <div class="mb-2">
                      <strong>تاريخ النهاية:</strong> {{ formatDate(period.end_date) }}
                    </div>
                    <div
                      v-if="period.closed_at"
                      class="mb-2"
                    >
                      <strong>تاريخ الإغلاق:</strong> {{ formatDate(period.closed_at) }}
                    </div>
                    <div
                      v-if="period.closed_by"
                      class="mb-2"
                    >
                      <strong>أغلقها:</strong> {{ period.closed_by.name }}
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
                    الإحصائيات
                  </VCardTitle>
                  <VCardText>
                    <div class="mb-2">
                      <strong>إجمالي القيود:</strong> {{ stats.total_entries }}
                    </div>
                    <div class="mb-2">
                      <strong>القيود المرحلة:</strong> {{ stats.posted_entries }}
                    </div>
                    <div class="mb-2">
                      <strong>إجمالي الفواتير:</strong> {{ stats.total_invoices }}
                    </div>
                    <div class="mb-2">
                      <strong>إجمالي المصروفات:</strong> {{ stats.total_expenses }}
                    </div>
                    <div class="mb-2">
                      <strong>إجمالي المدفوعات:</strong> {{ stats.total_payments }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Notes -->
            <VRow
              v-if="period.notes"
            >
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle class="text-h6">
                    ملاحظات
                  </VCardTitle>
                  <VCardText>
                    {{ period.notes }}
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
