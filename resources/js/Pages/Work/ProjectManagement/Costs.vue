<script setup lang="ts">
import PmProjectActions from '@/components/work/PmProjectActions.vue'
import PmRowActions from '@/components/work/PmRowActions.vue'
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import PmNameCell from '@/components/work/PmNameCell.vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import PmFormDialog from '@/components/work/PmFormDialog.vue'
import type { PmField } from '@/components/work/PmFormDialog.vue'
import PmPager from '@/components/work/PmPager.vue'
import PmSelectionBar from '@/components/work/PmSelectionBar.vue'
import { pmVisit, usePmSelection } from '@/components/work/usePmList'
import type { Paged } from '@/components/work/usePmList'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmTabs from '@/components/work/PmTabs.vue'
import { formatAmount, openRow } from '@/components/work/projectStatus'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  tab: string
  tabs: string[]
  projectId: number | null
  projectOptions: { id: number; name: string }[]
  showActual?: boolean
  showEstimate?: boolean
  rows?: Paged<{ id: number; code: string; name: string; currency: string | null; contract: number | null; actual: number | null; boq?: number | null; estimate?: number | null; remaining?: number | null; spend_pct?: number | null }>
  contracts?: Paged<{ id: number; number: string | null; subject: string | null; project: string | null; value: number; currency: string | null; status: string; end_date: string | null }>
  documents?: Paged<{ id: number; source: 'project' | 'client'; name: string; size: string; project: string | null; uploader: string | null; date: string | null; view_url: string; download_url: string; delete_url: string | null }>
  canCreateExpense?: boolean
  canApproveExpense?: boolean
  canCreateContract?: boolean
  canExport?: boolean
  canUpload?: boolean
  projectCan?: { edit: boolean; delete: boolean }
  contractCan?: { edit: boolean; delete: boolean }
}>()

const TITLES: Record<string, { title: string; icon: string }> = {
  costs: { title: 'تكاليف المشاريع', icon: 'tabler-report-money' },
  contracts: { title: 'عقود المشاريع', icon: 'tabler-file-certificate' },
  documents: { title: 'مستندات المشاريع', icon: 'tabler-files' },
}

const loading = ref(false)

const filterProject = (id: number | null) => pmVisit({ project_id: id, page: null }, loading)
const goTo = (page: number) => pmVisit({ page }, loading)
const setPerPage = (perPage: number) => pmVisit({ per_page: perPage, page: null }, loading)

const contractSelection = usePmSelection(() => props.contracts?.data.map(c => c.id) ?? [], () => `${props.tab}|${props.projectId}`)

type Dialog = { title: string; url: string | ((d: Record<string, any>) => string); fields: PmField[]; initial: Record<string, any> }
const dialog = ref<Dialog | null>(null)

// القيم نفسها في نموذج المصروفات الأصلي
const options = (map: Record<string, string>) => Object.entries(map).map(([id, name]) => ({ id, name }))
const categories = options({ operating: 'مصروفات تشغيلية', administrative: 'مصروفات إدارية', marketing: 'مصروفات تسويقية', maintenance: 'مصروفات صيانة', travel: 'مصروفات سفر', other: 'مصروفات أخرى' })
const currencies = options({ EGP: 'جنيه مصري (EGP)', USD: 'دولار أمريكي (USD)', EUR: 'يورو (EUR)', GBP: 'جنيه إسترليني (GBP)' })
const expenseStatuses = options({ draft: 'مسودة', pending: 'قيد المراجعة', ...(props.canApproveExpense && { approved: 'موافق عليه', paid: 'مدفوعة', rejected: 'مرفوض' }) })

const paymentMethods = options({ cash: 'نقد', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', cheque: 'شيك', other: 'أخرى' })

const projectField = (): PmField => ({ key: 'project_id', label: 'المشروع', type: 'select', required: true, items: props.projectOptions })

function addExpense() {
  dialog.value = {
    title: 'مصروف جديد',
    url: '/finance/expenses',
    fields: [
      projectField(),
      { key: 'category', label: 'الفئة', type: 'select', required: true, items: categories },
      { key: 'description', label: 'الوصف', required: true, full: true },
      { key: 'amount', label: 'المبلغ', type: 'number', required: true },
      { key: 'currency', label: 'العملة', type: 'select', required: true, items: currencies },
      { key: 'expense_date', label: 'تاريخ المصروف', type: 'date', required: true },
      { key: 'status', label: 'الحالة', type: 'select', required: true, items: expenseStatuses },
      { key: 'payment_method', label: 'طريقة الدفع', type: 'select', required: true, items: paymentMethods },
    ],
    initial: { project_id: props.projectId, category: null, description: '', amount: null, currency: 'EGP', payment_method: 'cash', expense_date: new Date().toLocaleDateString('en-CA'), status: 'draft' },
  }
}

function uploadDocument() {
  dialog.value = {
    title: 'رفع مستند',
    url: d => `/projects/${d.project_id}/attachments`,
    fields: [
      projectField(),
      { key: 'file', label: 'الملف', type: 'file', required: true, hint: 'PDF أو صورة أو Word أو Excel حتى 10 ميجابايت' },
    ],
    initial: { project_id: props.projectId, file: null },
  }
}
</script>

<template>
  <Head title="التكاليف والمستندات" />
  <div class="page-content-theme" dir="rtl">
    <AppPageHeader title="التكاليف والمستندات" icon="tabler-report-money" />
    <PmTabs group="costs" :active="tab" :only="tabs" />

    <VCard class="glass-card data-table-card" variant="flat">
      <PmTableToolbar :title="TITLES[tab].title" :icon="TITLES[tab].icon">
        <VAutocomplete
          :model-value="projectId"
          :items="projectOptions"
          item-title="name"
          item-value="id"
          placeholder="كل المشاريع"
          aria-label="المشروع"
          density="compact"
          variant="outlined"
          rounded="lg"
          clearable
          :loading="loading"
          hide-details
          style="flex: 0 1 320px; min-inline-size: 220px;"
          @update:model-value="filterProject"
        />
        <VBtn v-if="tab === 'costs' && canCreateExpense" prepend-icon="tabler-plus" min-height="44" @click="addExpense">
          مصروف جديد
        </VBtn>
        <VBtn v-if="tab === 'contracts' && canCreateContract" href="/work/contracts/create" prepend-icon="tabler-plus" min-height="44">
          عقد جديد
        </VBtn>
        <VBtn v-if="tab === 'documents' && canUpload && projectOptions.length" prepend-icon="tabler-upload" min-height="44" @click="uploadDocument">
          رفع مستند
        </VBtn>
      </PmTableToolbar>

      <template v-if="tab === 'costs'">
        <VTable v-if="rows?.data.length" v-mobile-cards hover>
          <thead>
            <tr>
              <th>#</th>
              <th>المشروع</th>
              <th v-if="showEstimate">المقايسة المسعّرة</th>
              <th v-if="showEstimate">التكلفة التقديرية</th>
              <th>قيمة العقد / الميزانية</th>
              <th v-if="showActual">الفعلي</th>
              <template v-if="showEstimate && showActual"><th>الفرق</th><th>نسبة الصرف</th></template>
              <th>الإجراءات</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(r, i) in rows.data" :key="r.id" class="cursor-pointer" @click="openRow($event, `/projects/${r.id}`)">
              <td class="text-medium-emphasis">{{ (rows.current_page - 1) * rows.per_page + i + 1 }}</td>
              <td><PmNameCell :name="r.name" icon="tabler-briefcase" :sub="r.code" :href="`/projects/${r.id}`" /></td>
              <td v-if="showEstimate" class="ds-currency text-no-wrap">
                <span v-if="r.boq == null" class="text-medium-emphasis">لم تُجمّد</span>
                <bdi v-else dir="ltr">{{ formatAmount(r.boq, r.currency) }}</bdi>
              </td>
              <td v-if="showEstimate" class="ds-currency text-no-wrap">
                <span v-if="r.estimate === null" class="text-medium-emphasis">لم تُحدد</span>
                <bdi v-else dir="ltr">{{ formatAmount(r.estimate ?? null, r.currency) }}</bdi>
              </td>
              <td class="ds-currency text-no-wrap"><bdi dir="ltr">{{ formatAmount(r.contract, r.currency) }}</bdi></td>
              <td v-if="showActual" class="ds-currency text-no-wrap"><bdi dir="ltr">{{ formatAmount(r.actual, r.currency) }}</bdi></td>
              <template v-if="showEstimate && showActual">
                <td class="ds-currency text-no-wrap" :class="{ 'text-error': (r.remaining ?? 0) < 0 }">
                  <VIcon v-if="(r.remaining ?? 0) < 0" icon="tabler-alert-triangle" size="16" aria-label="تجاوز" />
                  <bdi dir="ltr">{{ formatAmount(r.remaining ?? null, r.currency) }}</bdi>
                </td>
                <td>
                  <VChip v-if="r.spend_pct != null" size="small" variant="tonal" :color="r.spend_pct > 100 ? 'error' : 'primary'" :prepend-icon="r.spend_pct > 100 ? 'tabler-alert-triangle' : 'tabler-percentage'">{{ r.spend_pct }}%{{ r.spend_pct > 100 ? ' · تجاوز' : '' }}</VChip>
                  <span v-else>—</span>
                </td>
              </template>
              <td class="text-no-wrap"><PmProjectActions :id="r.id" :name="r.name" :can="projectCan" /></td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-folder-off" title="لا توجد مشاريع لعرضها" description="يُفتح المشروع عند توقيع العقد. امسح فلتر المشروع إن كان محدداً." />
        <PmPager v-if="rows" :page="rows.current_page" :last-page="rows.last_page" :per-page="rows.per_page" :total="rows.total" @page="goTo" @per-page="setPerPage" />
      </template>

      <template v-else-if="tab === 'contracts'">
        <PmSelectionBar
          v-if="canExport && contracts"
          :selected="contractSelection.selected.value"
          :total="contracts.total"
          export-url="/work/contracts/export"
          :formats="[{ value: 'excel', title: 'تصدير Excel' }, { value: 'pdf', title: 'تصدير PDF' }]"
          @select-all="contractSelection.selectAllMatching"
          @clear="contractSelection.selected.value = []"
        />
        <VTable v-if="contracts?.data.length" v-mobile-cards hover>
          <thead><tr><th v-if="canExport"><VCheckboxBtn :model-value="contractSelection.allSelected.value" aria-label="تحديد الصفحة" @update:model-value="contractSelection.togglePage" /></th><th>#</th><th>العقد</th><th>المشروع</th><th>القيمة</th><th>الحالة</th><th>ينتهي</th><th>الإجراءات</th></tr></thead>
          <tbody>
            <tr v-for="(c, i) in contracts.data" :key="c.id" class="cursor-pointer" @click="openRow($event, `/work/contracts/${c.id}`)">
              <td v-if="canExport" @click.stop><VCheckboxBtn :model-value="contractSelection.selected.value.includes(c.id)" :aria-label="`تحديد العقد ${c.number || c.id}`" @update:model-value="contractSelection.toggle(c.id)" /></td>
              <td class="text-medium-emphasis">{{ (contracts.current_page - 1) * contracts.per_page + i + 1 }}</td>
              <td><PmNameCell :name="c.number || `#${c.id}`" icon="tabler-file-certificate" :sub="c.subject" :href="`/work/contracts/${c.id}`" /></td>
              <td>{{ c.project || '—' }}</td>
              <td class="ds-currency text-no-wrap"><bdi dir="ltr">{{ formatAmount(c.value, c.currency) }}</bdi></td>
              <td><VChip size="small" variant="tonal" label>{{ c.status }}</VChip></td>
              <td class="text-no-wrap">{{ c.end_date ? formatDate(c.end_date) : '—' }}</td>
              <td class="text-no-wrap">
                <PmRowActions
                  :name="`العقد ${c.number || c.id}`"
                  :view="`/work/contracts/${c.id}`"
                  :edit="contractCan?.edit ? `/work/contracts/${c.id}/edit` : undefined"
                  :remove="contractCan?.delete ? { url: `/work/contracts/${c.id}`, message: `حذف العقد «${c.number || c.subject || c.id}»؟` } : null"
                />
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-file-off" title="لا توجد عقود مرتبطة بمشاريع" description="يظهر العقد هنا بعد ربطه بمشروع. امسح فلتر المشروع إن كان محدداً." />
        <PmPager v-if="contracts" :page="contracts.current_page" :last-page="contracts.last_page" :per-page="contracts.per_page" :total="contracts.total" @page="goTo" @per-page="setPerPage" />
      </template>

      <template v-else>
        <VTable v-if="documents?.data.length" v-mobile-cards hover>
          <thead><tr><th>#</th><th>الملف</th><th>المشروع</th><th>الحجم</th><th>رفعه</th><th>التاريخ</th><th>الإجراءات</th></tr></thead>
          <tbody>
            <tr v-for="(d, i) in documents.data" :key="`${d.source}-${d.id}`">
              <td class="text-medium-emphasis">{{ (documents.current_page - 1) * documents.per_page + i + 1 }}</td>
              <td class="text-break"><PmNameCell :name="d.name" icon="tabler-file-text" /></td>
              <td>{{ d.project || '—' }}</td>
              <td class="ds-number text-no-wrap"><bdi dir="ltr">{{ d.size }}</bdi></td>
              <td>{{ d.uploader || '—' }}</td>
              <td class="text-no-wrap">{{ d.date ? formatDate(d.date) : '—' }}</td>
              <td>
                <PmRowActions :name="d.name" :remove="d.delete_url ? { url: d.delete_url, message: d.source === 'client' ? `حذف «${d.name}»؟ سيُحذف من صفحة العميل أيضاً.` : `حذف «${d.name}»؟` } : null">
                  <VBtn icon variant="text" color="secondary" size="small" :href="d.view_url" target="_blank" aria-label="عرض الملف" title="عرض"><VIcon icon="tabler-eye" size="20" /></VBtn>
                  <VBtn icon variant="text" color="secondary" size="small" :href="d.download_url" :download="d.source === 'client' ? d.name : undefined" aria-label="تنزيل الملف" title="تنزيل"><VIcon icon="tabler-download" size="20" /></VBtn>
                </PmRowActions>
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-files-off" title="لا توجد مستندات للمشاريع أو لعملائها" description="ارفع الملفات من هنا أو من صفحة المشروع." />
        <PmPager v-if="documents" :page="documents.current_page" :last-page="documents.last_page" :per-page="documents.per_page" :total="documents.total" @page="goTo" @per-page="setPerPage" />
      </template>
    </VCard>

    <PmFormDialog v-if="dialog" v-bind="dialog" @close="dialog = null" />
  </div>
</template>
