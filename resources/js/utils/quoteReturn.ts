import { openExportInNewTab } from '@/utils/listExport'

/** «معاينة العرض»: بعد الحفظ يفتح نفس طباعة صفحة العرض. */
export function openPrintAfterSave(page: { component: string; props: any }) {
  if (page.component === 'Finance/PriceQuotes/Show' && !page.props.flash?.error)
    openExportInNewTab(`/finance/price-quotes/${page.props.quote.id}/export`, { format: 'print', autoprint: 1 })
}

/** عرض السعر المفتوح من «العقود» أو من رحلة العميل يرجع من حيث جاء (?return=). */
export function quoteReturn(url: string, clientId?: number | string | null) {
  const from = new URLSearchParams(url.split('?')[1] ?? '').get('return')
  if (from === 'contracts')
    return { from, query: '?return=contracts', backUrl: '/work/contracts?kind=3d', backLabel: 'رجوع للعقود' }
  if (from === 'journey' && clientId)
    return { from, query: '?return=journey', backUrl: `/leads/${clientId}?tab=journey`, backLabel: 'رجوع لرحلة العميل' }

  return { from: null, query: '', backUrl: '/finance/price-quotes', backLabel: 'رجوع للقائمة' }
}
