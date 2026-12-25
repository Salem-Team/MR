import { usePage } from '@inertiajs/vue3'
import { nonCashMethods } from '@/constants/paymentMethods'

/** اختيار الحساب البنكي لحظة الصرف: يُطلب فقط لو الدفع غير نقدي وهناك أكثر من حساب. */
export function usePayBank(method: () => string | null | undefined, saved: () => number | null | undefined) {
  const page = usePage()
  const banks = computed(() => ((page.props as any).bank_account_options ?? []) as { value: number; title: string }[])
  const needsBank = computed(() => nonCashMethods.includes(method() ?? '') && banks.value.length > 1)
  const bankAccountId = ref<number | null>(saved() ?? null)
  const payload = () => (needsBank.value ? { bank_account_id: bankAccountId.value } : {})

  return { banks, needsBank, bankAccountId, payload }
}
