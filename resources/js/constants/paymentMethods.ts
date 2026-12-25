/** طرق الدفع الموحّدة (نفس قيم المصروفات والدفعات). "custody" خاصة بالتحصيل على عهدة. */
export const paymentMethodLabels: Record<string, string> = {
  cash: 'نقدي',
  bank_transfer: 'تحويل بنكي',
  instapay: 'إنستاباي',
  credit_card: 'بطاقة ائتمانية',
  cheque: 'شيك',
  online: 'دفع إلكتروني',
  custody: 'على العهدة',
  other: 'أخرى',
}

export const paymentMethodLabel = (value?: string | null): string => (value ? paymentMethodLabels[value] ?? value : '—')

export const paymentMethodItems = (withCustody = false) =>
  Object.entries(paymentMethodLabels)
    .filter(([value]) => withCustody || value !== 'custody')
    .map(([value, title]) => ({ title, value }))

/** طرق صرف الرواتب والعهد والسلف والنثريات والرحلات. */
export const basicPaymentMethods = ['cash', 'bank_transfer', 'instapay']

export const nonCashMethods = ['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card']
