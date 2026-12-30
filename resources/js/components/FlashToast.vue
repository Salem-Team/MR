<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

const page = usePage()
const show = ref(false)
const message = ref('')
const isError = ref(false)
// كل رسالة تبدأ وقتها من جديد بدل أن تختفي بوقت الرسالة السابقة
const shown = ref(0)

watch(
  () => page.props.flash as { success?: string; error?: string; export_feedback?: boolean | null },
  (flash) => {
    // تصدير: يُعرض حوار + صوت في ExportFlashFeedback؛ نتجنب ازدواجية مع الـ snackbar
    if (flash?.export_feedback && flash?.error) {
      show.value = false
      return
    }
    const val = flash?.success ?? flash?.error
    if (val) {
      message.value = String(val).trim()
      isError.value = !!flash?.error
      show.value = true
      shown.value++
    }
    else {
      show.value = false
    }
  },
  // لا deep: التحديث الجزئي يبقي نفس كائن flash، ومع deep كان يعيد عرض نفس الرسالة
  { immediate: true },
)

// أخطاء العمليات (errors.error) في صفحات المخزون والمالية وسلة المحذوفات فقط؛ باقي الوحدات تعرضها بنفسها.
watch(() => page.props.errors, (errors) => {
  const { error, ledger } = (errors ?? {}) as { error?: string; ledger?: string }
  // ledger: فشل القيد المحاسبي، يظهر في أي صفحة
  const val = ledger || (/^((Inventory|Warehouses|Assets|Finance\/(Invoices|ProgressClaims|Suppliers|Liabilities|Treasury|Cheques|BankInstruments))\/|Finance\/(Expenses|CostCenters|FiscalPeriods|Payments)\/(Index|Show)|System\/Trash$)/.test(page.component) ? error : undefined)
  if (val) {
    message.value = val
    isError.value = true
    show.value = true
    shown.value++
  }
}, { immediate: true })
</script>

<template>
  <VSnackbar
    :key="shown"
    v-model="show"
    :color="isError ? 'error' : 'success'"
    location="top center"
    variant="flat"
    :timeout="4500"
    transition="v-slide-y-transition"
    content-class="flash-toast-snackbar"
  >
    <div class="d-flex align-center gap-2">
      <VIcon :icon="isError ? 'tabler-alert-circle' : 'tabler-circle-check'" size="24" />
      <span>{{ message }}</span>
    </div>
  </VSnackbar>
</template>
