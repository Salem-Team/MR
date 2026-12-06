import { ref } from 'vue'
import { visitQueuedExport } from '@/utils/listExport'

/** أزرار تصدير تقارير المالية: مؤشر تحميل أثناء POST الطابور ثم إعادة تحميل Inertia */
export function useFinanceReportExportBusy() {
  const exportBusy = ref(false)

  function queueExport(path: string) {
    visitQueuedExport(path, {
      onStart: () => { exportBusy.value = true },
      onFinally: () => { exportBusy.value = false },
    })
  }

  return { exportBusy, queueExport }
}
