<script setup lang="ts">
import PmRowActions from '@/components/work/PmRowActions.vue'
import { computed, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import PmNameCell from '@/components/work/PmNameCell.vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmFormDialog from '@/components/work/PmFormDialog.vue'
import type { PmField } from '@/components/work/PmFormDialog.vue'
import PmPager from '@/components/work/PmPager.vue'
import PmSelectionBar from '@/components/work/PmSelectionBar.vue'
import { pmVisit, usePmSelection } from '@/components/work/usePmList'
import type { Paged } from '@/components/work/usePmList'
import PmTabs from '@/components/work/PmTabs.vue'
import { TASK_STATUS } from '@/components/work/projectStatus'
import { formatDate } from '@/utils/date'

type Supplier = { id: number; name: string; category: string | null; phone: string | null; status: string; orders: number; projects: string[] }
type Option = { id: number; name: string }

const props = defineProps<{
  tab: string
  tabs: string[]
  tasks?: Paged<{ id: number; name: string; status: string; project: string | null; assignee: string | null; due_date: string | null; overdue: boolean; priority: string | null; description: string | null }>
  taskCounts?: Record<string, number>
  taskProjects?: { id: number; name: string; assignable_users: Option[] }[]
  projectId?: number | null
  projectOptions?: Option[]
  assets?: Paged<{ id: number; name: string | null; tag: string | null; status: string; holder: string | null; since: string | null }>
  assignForm?: { assets: Option[]; holders: Option[] }
  materials?: Paged<{ id: number; item: string | null; unit: string | null; quantity: number; kind: string; project: string | null; client: string | null; date: string | null; reversible: boolean }>
  canExportMovements?: boolean
  issueForm?: { projects: { id: number; name: string; client_id: number }[]; items: { id: number; name: string; unit: string | null }[] }
  suppliers?: Paged<Supplier>
  canCreateSupplier?: boolean
  canEditSupplier?: boolean
  taskCan?: { edit: boolean; delete: boolean }
  assetCan?: { edit: boolean; return: boolean }
  canReverse?: boolean
}>()

const columns = ['todo', 'in_progress', 'review', 'completed']
const loading = ref(false)

const filterProject = (id: number | null) => pmVisit({ project_id: id, page: null }, loading)
const goTo = (page: number, key = 'page') => pmVisit({ [key]: page }, loading)
const setPerPage = (perPage: number) => pmVisit({ per_page: perPage, page: null, assets_page: null }, loading)

const materialSelection = usePmSelection(() => props.materials?.data.map(m => m.id) ?? [], () => props.tab)
const supplierSelection = usePmSelection(() => props.suppliers?.data.map(s => s.id) ?? [], () => props.tab)

type Dialog = { title: string; url: string | ((d: Record<string, any>) => string); method?: 'post' | 'put'; fields: PmField[]; initial: Record<string, any>; extend?: (d: Record<string, any>) => Record<string, any> }
const dialog = ref<Dialog | null>(null)

const statusItems = columns.map(id => ({ id, name: TASK_STATUS[id].title }))
const PRIORITY: Record<string, { title: string; color: string; icon: string }> = {
  low: { title: 'منخفضة', color: 'default', icon: 'tabler-arrow-down' },
  medium: { title: 'متوسطة', color: 'info', icon: 'tabler-minus' },
  high: { title: 'عالية', color: 'warning', icon: 'tabler-arrow-up' },
  urgent: { title: 'عاجلة', color: 'error', icon: 'tabler-flame' },
}
const priorityItems = Object.entries(PRIORITY).map(([id, p]) => ({ id, name: p.title }))

const canAddTask = computed(() => !!props.taskProjects?.length)

function addTask() {
  const projects = props.taskProjects ?? []
  dialog.value = {
    title: 'مهمة جديدة',
    url: '/work/tasks',
    fields: [
      { key: 'name', label: 'اسم المهمة', required: true, full: true },
      { key: 'project_id', label: 'المشروع', type: 'select', required: true, items: projects },
      { key: 'assigned_to', label: 'المسؤول', type: 'select', items: d => projects.find(p => p.id === d.project_id)?.assignable_users ?? [] },
      { key: 'status', label: 'الحالة', type: 'select', required: true, items: statusItems },
      { key: 'priority', label: 'الأولوية', type: 'select', required: true, items: priorityItems },
      { key: 'due_date', label: 'تاريخ التسليم', type: 'date' },
    ],
    initial: { name: '', project_id: projects.some(p => p.id === props.projectId) ? props.projectId : null, assigned_to: null, status: 'todo', priority: 'medium', due_date: null },
  }
}

function assignAsset() {
  dialog.value = {
    title: 'تسليم عهدة',
    url: d => `/assets/${d.asset_id}/assign`,
    fields: [
      { key: 'asset_id', label: 'الأصل', type: 'select', required: true, items: props.assignForm!.assets },
      { key: 'user_id', label: 'صاحب العهدة', type: 'select', required: true, items: props.assignForm!.holders },
    ],
    initial: { asset_id: null, user_id: null },
  }
}

function issueMaterial() {
  const { projects, items } = props.issueForm!
  dialog.value = {
    title: 'صرف خامة لمشروع',
    url: '/inventory/warehouses/movements',
    fields: [
      { key: 'project_id', label: 'المشروع', type: 'select', required: true, items: projects },
      { key: 'item_id', label: 'الصنف', type: 'select', required: true, items: items.map(i => ({ id: i.id, name: i.unit ? `${i.name} (${i.unit})` : i.name })) },
      { key: 'quantity', label: 'الكمية', type: 'number', required: true },
    ],
    initial: { type: 'out', project_id: null, item_id: null, quantity: 1 },
    extend: d => ({ client_id: projects.find(p => p.id === d.project_id)?.client_id ?? null }),
  }
}

function editSupplier(s?: Supplier) {
  dialog.value = {
    title: s ? 'تعديل المورد' : 'مورد جديد',
    url: s ? `/inventory/supply/suppliers/${s.id}` : '/inventory/supply/suppliers',
    method: s ? 'put' : 'post',
    fields: [
      { key: 'name', label: 'المورد', required: true, full: true },
      { key: 'category', label: 'التصنيف' },
      { key: 'phone', label: 'الهاتف' },
    ],
    initial: { name: s?.name ?? '', category: s?.category ?? '', phone: s?.phone ?? '', status: s?.status ?? 'active' },
  }
}
</script>

<template>
  <Head title="التنفيذ والموارد" />
  <div class="page-content-theme" dir="rtl">
    <AppPageHeader title="التنفيذ والموارد" icon="tabler-tools" />
    <PmTabs group="execution" :active="tab" :only="tabs" />

    <template v-if="tab === 'tasks'">
      <div class="d-flex flex-wrap align-center gap-3 mb-4">
        <VAutocomplete
          :model-value="projectId"
          :items="projectOptions"
          item-title="name"
          item-value="id"
          label="المشروع"
          placeholder="الكل"
          persistent-placeholder
          clearable
          :loading="loading"
          hide-details
          class="flex-grow-1"
          style="max-inline-size: 360px;"
          @update:model-value="filterProject"
        />
        <VBtn href="/work/tasks/kanban" variant="tonal" color="default" prepend-icon="tabler-layout-grid" min-height="44">
          فتح لوحة المهام
        </VBtn>
        <VSpacer />
        <VBtn v-if="canAddTask" prepend-icon="tabler-plus" min-height="44" @click="addTask">
          مهمة جديدة
        </VBtn>
      </div>
      <VCard v-if="tasks" class="glass-card data-table-card tasks-card" variant="flat" :aria-busy="loading">
        <VTable v-if="tasks.data.length" v-mobile-cards hover class="tasks-table">
          <thead>
            <tr>
              <th>#</th>
              <th>المهمة</th>
              <th>الأولوية</th>
              <th><VIcon icon="tabler-calendar" size="18" class="me-1" />تاريخ الاستحقاق</th>
              <th><VIcon icon="tabler-clock-check" size="18" class="me-1" />الحالة</th>
              <th>الملاحظات</th>
              <th>الإجراءات</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(t, i) in tasks.data" :key="t.id">
              <td><span class="tasks-number">{{ (tasks.current_page - 1) * tasks.per_page + i + 1 }}</span></td>
              <td class="tasks-name">
                <Link :href="`/work/tasks/${t.id}`" class="font-weight-bold text-high-emphasis text-decoration-none">{{ t.name }}</Link>
                <div class="text-body-2 text-medium-emphasis">{{ t.project }} — {{ t.assignee || 'غير مسند' }}</div>
              </td>
              <td>
                <VChip v-if="t.priority && PRIORITY[t.priority]" :color="PRIORITY[t.priority].color" :prepend-icon="PRIORITY[t.priority].icon" variant="tonal">{{ PRIORITY[t.priority].title }}</VChip>
                <span v-else class="text-medium-emphasis">— غير محدد</span>
              </td>
              <td class="text-no-wrap">
                <span v-if="t.due_date" :class="{ 'text-error': t.overdue }">
                  <VIcon :icon="t.overdue ? 'tabler-alert-triangle' : 'tabler-calendar'" size="18" class="me-1" />
                  {{ t.overdue ? 'متأخرة · ' : '' }}{{ formatDate(t.due_date) }}
                </span>
                <span v-else class="text-medium-emphasis">— غير محدد</span>
              </td>
              <td>
                <!-- primary قد يكون أسود فيختفي في الوضع الداكن -->
                <VChip :color="TASK_STATUS[t.status]?.color === 'primary' ? 'info' : TASK_STATUS[t.status]?.color" :prepend-icon="TASK_STATUS[t.status]?.icon" variant="tonal">{{ TASK_STATUS[t.status]?.title ?? t.status }}</VChip>
              </td>
              <td>
                <div v-if="t.description" class="tasks-notes" :title="t.description">{{ t.description }}</div>
                <span v-else class="text-medium-emphasis">— غير محدد</span>
              </td>
              <td class="text-no-wrap">
                <PmRowActions
                  :name="t.name"
                  :view="`/work/tasks/${t.id}`"
                  :edit="taskCan?.edit ? `/work/tasks/${t.id}/edit` : undefined"
                  :remove="taskCan?.delete ? { url: `/work/tasks/${t.id}`, message: `حذف المهمة «${t.name}»؟` } : null"
                />
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-clipboard-off" title="لا توجد مهام" />
        <PmPager :page="tasks.current_page" :last-page="tasks.last_page" :per-page="tasks.per_page" :total="tasks.total" noun="مهمة" @page="goTo" @per-page="setPerPage" />
      </VCard>
    </template>

    <template v-else-if="tab === 'resources'">
      <VCard v-if="assets" class="glass-card data-table-card mb-4" variant="flat">
        <PmTableToolbar title="الأصول في عهدة فرق المشاريع" icon="tabler-device-laptop">
          <VBtn v-if="assignForm" prepend-icon="tabler-plus" min-height="44" @click="assignAsset">تسليم عهدة</VBtn>
        </PmTableToolbar>
        <VTable v-if="assets.data.length" v-mobile-cards hover>
          <thead><tr><th>#</th><th>الأصل</th><th>الرقم</th><th>الحالة</th><th>صاحب العهدة</th><th>منذ</th><th>الإجراءات</th></tr></thead>
          <tbody>
            <tr v-for="(a, i) in assets.data" :key="a.id">
              <td class="text-medium-emphasis">{{ (assets.current_page - 1) * assets.per_page + i + 1 }}</td>
              <td><PmNameCell :name="a.name || '—'" icon="tabler-device-laptop" /></td><td>{{ a.tag || '—' }}</td><td><VChip size="small" variant="tonal" label>{{ a.status }}</VChip></td><td>{{ a.holder || '—' }}</td><td class="text-no-wrap">{{ a.since ? formatDate(a.since) : '—' }}</td>
              <td class="text-no-wrap">
                <PmRowActions
                  :name="a.name || a.tag || ''"
                  :view="`/assets/${a.id}`"
                  :edit="assetCan?.edit ? `/assets/${a.id}/edit` : undefined"
                  :remove="assetCan?.return ? { url: `/assets/${a.id}/unassign`, method: 'post', label: 'إرجاع العهدة', icon: 'tabler-arrow-back-up', message: `إرجاع «${a.name || a.tag}» من عهدة ${a.holder || ''}؟` } : null"
                />
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-device-laptop-off" title="لا توجد أصول في عهدة فرق المشاريع" description="تظهر الأصول عند تسليم عهدة لمدير أو عضو في أحد المشاريع." />
        <PmPager :page="assets.current_page" :last-page="assets.last_page" :per-page="assets.per_page" :total="assets.total" @page="(p: number) => goTo(p, 'assets_page')" @per-page="setPerPage" />
      </VCard>
      <VCard v-if="materials" class="glass-card data-table-card" variant="flat">
        <PmTableToolbar title="خامات منصرفة ووارد مخازن المشاريع" icon="tabler-package">
          <VBtn v-if="issueForm" prepend-icon="tabler-plus" min-height="44" @click="issueMaterial">صرف خامة</VBtn>
        </PmTableToolbar>
        <PmSelectionBar
          v-if="canExportMovements"
          :selected="materialSelection.selected.value"
          :total="materials.total"
          export-url="/inventory/warehouses/movements/export"
          :formats="[{ value: 'excel', title: 'تصدير Excel' }]"
          @select-all="materialSelection.selectAllMatching"
          @clear="materialSelection.selected.value = []"
        />
        <VTable v-if="materials.data.length" v-mobile-cards hover>
          <thead><tr><th v-if="canExportMovements"><VCheckboxBtn :model-value="materialSelection.allSelected.value" aria-label="تحديد الصفحة" @update:model-value="materialSelection.togglePage" /></th><th>#</th><th>الصنف</th><th>الحركة</th><th>الكمية</th><th>المشروع</th><th>العميل</th><th>التاريخ</th><th v-if="canReverse">الإجراءات</th></tr></thead>
          <tbody>
            <tr v-for="(m, i) in materials.data" :key="m.id">
              <td v-if="canExportMovements"><VCheckboxBtn :model-value="materialSelection.selected.value.includes(m.id)" :aria-label="`تحديد ${m.item}`" @update:model-value="materialSelection.toggle(m.id)" /></td>
              <td class="text-medium-emphasis">{{ (materials.current_page - 1) * materials.per_page + i + 1 }}</td>
              <td><PmNameCell :name="m.item || '—'" icon="tabler-package" /></td><td><VChip size="small" variant="tonal" label>{{ m.kind }}</VChip></td><td class="ds-number text-no-wrap"><bdi>{{ new Intl.NumberFormat('en-US').format(m.quantity) }} {{ m.unit }}</bdi></td><td><span :class="{ 'text-medium-emphasis': !m.project }">{{ m.project || 'غير محددة المشروع' }}</span></td><td>{{ m.client || '—' }}</td><td class="text-no-wrap">{{ m.date ? formatDate(m.date) : '—' }}</td>
              <td v-if="canReverse">
                <PmRowActions
                  v-if="m.reversible"
                  :name="m.item || ''"
                  :remove="{ url: `/inventory/warehouses/movements/${m.id}/reverse`, method: 'post', label: 'إلغاء الصرف', icon: 'tabler-arrow-back-up', message: `إلغاء صرف «${m.item}»؟ الكمية ترجع للمخزن.` }"
                />
              </td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-package-off" title="لا توجد حركات خامات" description="تظهر بعد صرف خامة لعميل أحد المشاريع أو دخولها مخزناً مربوطاً بمشروع." />
        <PmPager :page="materials.current_page" :last-page="materials.last_page" :per-page="materials.per_page" :total="materials.total" @page="goTo" @per-page="setPerPage" />
      </VCard>
    </template>

    <template v-else>
      <VCard v-if="suppliers" class="glass-card data-table-card mb-4" variant="flat">
        <PmTableToolbar title="موردو أوامر التوريد لعملاء المشاريع" icon="tabler-truck">
          <VBtn v-if="canCreateSupplier" prepend-icon="tabler-plus" min-height="44" @click="editSupplier()">مورد جديد</VBtn>
        </PmTableToolbar>
        <PmSelectionBar
          :selected="supplierSelection.selected.value"
          :total="suppliers.total"
          export-url="/inventory/supply/suppliers/export"
          :formats="[{ value: 'excel', title: 'تصدير Excel' }]"
          @select-all="supplierSelection.selectAllMatching"
          @clear="supplierSelection.selected.value = []"
        />
        <VTable v-if="suppliers.data.length" v-mobile-cards hover>
          <thead><tr><th><VCheckboxBtn :model-value="supplierSelection.allSelected.value" aria-label="تحديد الصفحة" @update:model-value="supplierSelection.togglePage" /></th><th>#</th><th>المورد</th><th>التصنيف</th><th>الهاتف</th><th>عدد الأوامر</th><th>المشاريع</th><th v-if="canEditSupplier">الإجراءات</th></tr></thead>
          <tbody>
            <tr v-for="(s, i) in suppliers.data" :key="s.id">
              <td><VCheckboxBtn :model-value="supplierSelection.selected.value.includes(s.id)" :aria-label="`تحديد ${s.name}`" @update:model-value="supplierSelection.toggle(s.id)" /></td>
              <td class="text-medium-emphasis">{{ (suppliers.current_page - 1) * suppliers.per_page + i + 1 }}</td>
              <td><PmNameCell :name="s.name" icon="tabler-truck" /></td><td>{{ s.category || '—' }}</td><td><a v-if="s.phone" :href="`tel:${s.phone}`" dir="ltr" class="d-inline-flex align-center" style="min-block-size: 44px;">{{ s.phone }}</a><span v-else>—</span></td><td class="ds-number">{{ s.orders }}</td><td>{{ s.projects.join('، ') }}</td>
              <td v-if="canEditSupplier"><div class="row-actions"><VBtn icon variant="text" color="secondary" size="small" :aria-label="`تعديل ${s.name}`" title="تعديل" @click="editSupplier(s)"><VIcon icon="tabler-edit" size="20" /></VBtn></div></td>
            </tr>
          </tbody>
        </VTable>
        <DsEmptyState v-else icon="tabler-truck-off" title="لا توجد أوامر توريد من موردين لعملاء المشاريع" description="يظهر المورد بعد إنشاء أمر توريد له لعميل أحد المشاريع." />
        <PmPager :page="suppliers.current_page" :last-page="suppliers.last_page" :per-page="suppliers.per_page" :total="suppliers.total" @page="goTo" @per-page="setPerPage" />
      </VCard>
      <VCard title="المقاولون">
        <DsEmptyState icon="tabler-users-group" title="لا يوجد سجل مقاولين في النظام بعد" description="المعروض حالياً الموردون فقط من أوامر التوريد." />
      </VCard>
    </template>

    <PmFormDialog v-if="dialog" v-bind="dialog" @close="dialog = null" />
  </div>
</template>

<style scoped lang="scss">
/* كحلي لهذه الصفحة بدل الأسود الافتراضي؛ لون العلامة إن وُجد يبقى */
:deep(.app-page-header__bar) {
  background: linear-gradient(135deg, color-mix(in srgb, var(--brand-panel-color, #0f1b3d) 88%, #fff) 0%, var(--brand-panel-color, #0f1b3d) 55%);
}

.tasks-table {
  :deep(:is(th, td) + :is(th, td)) {
    border-inline-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }

  :deep(th) {
    white-space: nowrap;
  }

  :deep(:is(th, td):not(.tasks-name)) {
    text-align: center !important;
  }

  /* عمود المهمة محاذى لبداية السطر */
  :deep(:is(th:nth-child(2), td.tasks-name)) {
    min-inline-size: 16rem;
    text-align: start !important;
  }

  :deep(td) {
    padding-block: 0.75rem !important;
  }

  :deep(.row-actions) {
    justify-content: center;
    gap: 0.5rem;

    .v-btn {
      background: rgba(var(--v-theme-on-surface), 0.05);
      border-radius: 10px;
    }

    .v-btn[aria-label^='تعديل'] {
      background: rgba(var(--v-theme-info), 0.1);
      color: rgb(var(--v-theme-info)) !important;
    }

    .v-btn.text-error {
      background: rgba(var(--v-theme-error), 0.1);
    }
  }
}

.tasks-number {
  display: inline-grid;
  place-items: center;
  min-inline-size: 2rem;
  block-size: 2rem;
  border-radius: 8px;
  background: rgba(var(--v-theme-primary), 0.08);
  font-weight: 700;
}

.tasks-notes {
  display: -webkit-box;
  overflow: hidden;
  max-inline-size: 16rem;
  margin-inline: auto;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
</style>
