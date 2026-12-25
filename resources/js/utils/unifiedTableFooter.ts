import { h } from 'vue'
import { VDataTableFooter } from 'vuetify/lib/components/VDataTable/VDataTableFooter.mjs'
import { usePagination } from 'vuetify/lib/components/VDataTable/composables/paginate.mjs'
import CrmPagination from '@/components/crm/CrmPagination.vue'

/** كل جداول Vuetify تعرض نفس ترقيم CRM (سهم، أرقام، سهم) بدل الفوتر الافتراضي. */
export function useUnifiedTableFooter() {
  ;(VDataTableFooter as any).setup = () => {
    const { page, pageCount, setPage } = usePagination()

    return () => pageCount.value > 1
      ? h('div', { class: 'd-flex justify-center pa-4' }, [
          h(CrmPagination, { 'modelValue': page.value, 'length': pageCount.value, 'onUpdate:modelValue': setPage }),
        ])
      : null
  }
}
