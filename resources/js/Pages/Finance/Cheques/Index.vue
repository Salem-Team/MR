<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import ExportButtons from '@/components/finance/ExportButtons.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, toItems, today } from '@/components/finance/overviewFormat'

const props = defineProps<{
  board: { status: string; label: string; count: number; total: number; cheques: any[] }[] | null
  cheques: { data: any[]; current_page: number; last_page: number }
  directions: Record<string, string>
  statuses: Record<string, string>
  next: Record<string, string[]>
  filters: Record<string, any>
  totals: { incoming: number; outgoing: number }
  clients: { id: number; name: string }[]
  invoices: { id: number; invoice_number: string; client_id: number; total: number }[]
  suppliers: { id: number; name: string }[]
  accounts: { id: number; account_code: string; account_name: string }[]
  banks: any[]
  projects: { id: number; name: string }[]
  costCenters: { id: number; code: string; name: string }[]
}>()

const { can } = useCan()
const { showConfirmDelete } = useDialog()
const load = (extra: Record<string, unknown>) => router.get('/finance/cheques', { ...props.filters, page: undefined, ...extra } as any, { preserveState: true, preserveScroll: true })
const colors: Record<string, string> = { collected: 'success', cleared: 'success', bounced: 'error', cancelled: 'secondary', deposited: 'info' }
const actions: Record<string, string> = { deposited: 'إيداع للتحصيل', collected: 'تحصيل', cleared: 'صرف', bounced: 'ارتداد', cancelled: 'إلغاء', in_hand: 'إرجاع للخزينة' }
const pending = ['in_hand', 'issued', 'deposited']

const open = ref(false)
const editing = ref<any>(null)
const form = useForm({
  direction: 'incoming',
  number: '',
  bank_name: '' as string | null,
  bank_account_id: null as number | null,
  amount: '' as string | number,
  issue_date: today(),
  due_date: today(),
  client_id: null as number | null,
  invoice_id: null as number | null,
  supplier_id: null as number | null,
  party_name: '' as string | null,
  account_id: null as number | null,
  project_id: null as number | null,
  cost_center_id: null as number | null,
  notes: '' as string | null,
})
const incoming = computed(() => form.direction === 'incoming')
const invoiceItems = computed(() => props.invoices.filter(i => i.client_id === form.client_id).map(i => ({ value: i.id, title: `${i.invoice_number} (${money(i.total)})` })))

function show(row: any = null) {
  editing.value = row
  form.reset()
  form.clearErrors()
  if (row) {
    for (const key of Object.keys(form.data()))
      (form as any)[key] = row[key]
  }
  open.value = true
}

function submit() {
  const options = { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } }
  if (editing.value)
    form.put(`/finance/cheques/${editing.value.id}`, options)
  else
    form.post('/finance/cheques', options)
}

const moving = ref<any>(null)
const move = useForm({ status: '', date: today(), bank_account_id: null as number | null })
const needsBank = computed(() => ['deposited', 'collected', 'cleared'].includes(move.status))

function showMove(cheque: any, status: string) {
  move.reset()
  move.clearErrors()
  move.status = status
  move.bank_account_id = cheque.bank_account_id
  moving.value = cheque
}

// اللوحة: الإفلات يفتح نفس نافذة تأكيد تغيير الحالة، فلا يُرحَّل قيد بالخطأ
const dragged = ref<any>(null)
const over = ref('')
const canDrop = (status: string) => !!dragged.value && props.next[dragged.value.status].includes(status)
function drop(status: string) {
  if (canDrop(status))
    showMove(dragged.value, status)
  dragged.value = null
  over.value = ''
}

async function destroy(id: number) {
  if (await showConfirmDelete('حذف الشيك؟'))
    router.delete(`/finance/cheques/${id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="الشيكات" />

  <div dir="rtl">
    <AppPageHeader title="الشيكات الواردة والصادرة" icon="tabler-checkbox">
      <template #actions>
        <VBtnToggle :model-value="board ? 'board' : 'list'" mandatory density="comfortable" divided class="bg-surface" color="primary" aria-label="طريقة العرض" @update:model-value="load({ view: $event === 'board' ? 'board' : undefined, status: undefined })">
          <VBtn value="list" icon="tabler-list" aria-label="قائمة" title="قائمة" />
          <VBtn value="board" icon="tabler-layout-kanban" aria-label="لوحة" title="لوحة بالسحب والإفلات" />
        </VBtnToggle>
        <ExportButtons path="/finance/cheques/export" :filters="filters" />
        <VBtn v-if="can('finance.cheques.create')" color="primary" prepend-icon="tabler-plus" @click="show()">
          شيك جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards :items="[{ label: 'شيكات واردة لم تُحصّل', value: totals.incoming, color: 'success' }, { label: 'شيكات صادرة لم تُصرف', value: totals.outgoing, color: 'error' }]" />

    <template v-if="board">
      <div class="d-flex flex-wrap align-center gap-3 mb-4">
        <VTabs :model-value="filters.direction === 'outgoing' ? 'outgoing' : 'incoming'" density="compact" @update:model-value="load({ direction: $event })">
          <VTab v-for="(title, key) in directions" :key="key" :value="key">
            {{ title }}
          </VTab>
        </VTabs>
        <span v-if="can('finance.cheques.edit')" class="text-body-2 text-medium-emphasis">اسحب الشيك إلى حالته الجديدة، أو اضغط عليه لاختيارها.</span>
      </div>
      <div class="cheque-board">
        <section
          v-for="column in board"
          :key="column.status"
          class="cheque-column"
          :class="{ 'can-drop': canDrop(column.status), 'is-over': over === column.status && canDrop(column.status), 'no-drop': dragged && !canDrop(column.status) && dragged.status !== column.status }"
          :aria-label="column.label"
          @dragover="event => { if (canDrop(column.status)) { event.preventDefault(); over = column.status } }"
          @dragleave="over = ''"
          @drop.prevent="drop(column.status)"
        >
          <header class="d-flex align-center justify-space-between mb-1">
            <VChip size="small" :color="colors[column.status] ?? 'warning'">
              {{ column.label }}
            </VChip>
            <span class="text-body-2">{{ column.count }}</span>
          </header>
          <div class="text-body-2 text-medium-emphasis mb-3">
            {{ money(column.total) }}
          </div>
          <VMenu v-for="c in column.cheques" :key="c.id" :disabled="!can('finance.cheques.edit') || !next[c.status].length">
            <template #activator="{ props: menu }">
              <VCard
                v-bind="menu"
                variant="outlined"
                class="pa-3 mb-2 cheque-card"
                :draggable="can('finance.cheques.edit') && next[c.status].length > 0"
                @dragstart="dragged = c"
                @dragend="dragged = null; over = ''"
              >
                <div class="d-flex justify-space-between gap-2">
                  <strong>{{ c.party }}</strong>
                  <span class="text-medium-emphasis">{{ c.number }}</span>
                </div>
                <div class="font-weight-bold">
                  {{ money(c.amount) }}
                </div>
                <div class="text-body-2" :class="pending.includes(c.status) && c.due_date < today() ? 'text-error' : 'text-medium-emphasis'">
                  {{ c.settled_at ? '' : 'استحقاق' }} <span dir="ltr">{{ c.settled_at || c.due_date }}</span>
                </div>
              </VCard>
            </template>
            <VList density="compact">
              <VListItem v-for="s in next[c.status]" :key="s" :title="actions[s]" @click="showMove(c, s)" />
            </VList>
          </VMenu>
          <p v-if="!column.cheques.length" class="text-body-2 text-medium-emphasis mb-0">
            لا توجد شيكات
          </p>
          <VBtn v-if="column.count > column.cheques.length" variant="text" size="small" @click="load({ view: undefined, status: column.status })">
            عرض الكل ({{ column.count }})
          </VBtn>
        </section>
      </div>
    </template>

    <DsTableCard v-else title="قائمة الشيكات">
      <template #filters>
        <AppSelect :model-value="filters.direction ?? null" :items="toItems(directions)" placeholder="النوع" aria-label="النوع" clearable hide-details style="min-inline-size: 150px;" @update:model-value="load({ direction: $event })" />
        <AppSelect :model-value="filters.status ?? null" :items="toItems(statuses)" placeholder="الحالة" aria-label="الحالة" clearable hide-details style="min-inline-size: 170px;" @update:model-value="load({ status: $event })" />
        <AppDateTimePicker :model-value="filters.due_to ?? ''" placeholder="مستحق حتى" aria-label="مستحق حتى" clearable hide-details @update:model-value="load({ due_to: $event || undefined })" />
      </template>
      <VTable hover>
        <thead>
          <tr><th>النوع</th><th>الرقم</th><th>الطرف</th><th>البنك</th><th>المبلغ</th><th>الاستحقاق</th><th>الحالة</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="c in cheques.data" :key="c.id">
            <td>{{ c.direction_label }}</td>
            <td>{{ c.number }}</td>
            <td>{{ c.party }}</td>
            <td>{{ c.bank }}</td>
            <td>{{ money(c.amount) }}</td>
            <td>{{ c.due_date }}</td>
            <td>
              <VChip size="small" :color="colors[c.status] ?? 'warning'">
                {{ c.status_label }}
              </VChip>
              <div v-if="c.settled_at" class="text-caption">
                {{ c.settled_at }}
              </div>
            </td>
            <td class="text-no-wrap">
              <VMenu v-if="can('finance.cheques.edit') && next[c.status].length">
                <template #activator="{ props: menu }">
                  <VBtn v-bind="menu" size="small" variant="tonal" append-icon="tabler-chevron-down">
                    تغيير الحالة
                  </VBtn>
                </template>
                <VList density="compact">
                  <VListItem v-for="s in next[c.status]" :key="s" :title="actions[s]" @click="showMove(c, s)" />
                </VList>
              </VMenu>
              <template v-if="pending.includes(c.status)">
                <VBtn v-if="can('finance.cheques.edit')" icon="tabler-edit" size="small" variant="text" aria-label="تعديل" @click="show(c)" />
                <VBtn v-if="can('finance.cheques.delete')" icon="tabler-trash" size="small" variant="text" color="error" aria-label="حذف" @click="destroy(c.id)" />
              </template>
            </td>
          </tr>
          <tr v-if="!cheques.data.length">
            <td colspan="8" class="text-center text-medium-emphasis">
              لا توجد شيكات
            </td>
          </tr>
        </tbody>
      </VTable>
      <CrmPagination v-if="cheques.last_page > 1" class="pa-3" :model-value="cheques.current_page" :length="cheques.last_page" @update:model-value="load({ page: $event })" />
    </DsTableCard>

    <FormDialogShell v-if="open" :title="editing ? 'تعديل الشيك' : 'شيك جديد'" subtitle="الشيك يُسجل في الحسابات يوم تحصيله أو صرفه، لا يوم تحريره" :loading="form.processing" @close="open = false" @submit="submit">
      <FormFeedbackSummary :inertia-form="form" />
      <VRow>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.direction" :items="toItems(directions)" label="النوع *" :disabled="!!editing" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.number" label="رقم الشيك *" :error-messages="form.errors.number" />
        </VCol>
        <VCol v-if="incoming" cols="12" md="6">
          <AppTextField v-model="form.bank_name" label="البنك المسحوب عليه *" :error-messages="form.errors.bank_name" />
        </VCol>
        <VCol cols="12" md="6">
          <AppSelect v-model="form.bank_account_id" :items="banks" :label="incoming ? 'حسابنا للتحصيل' : 'حسابنا المسحوب عليه *'" clearable :error-messages="form.errors.bank_account_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.amount" type="number" step="0.01" min="0.01" label="المبلغ *" :error-messages="form.errors.amount" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.issue_date" label="تاريخ التحرير *" :error-messages="form.errors.issue_date" />
        </VCol>
        <VCol cols="12" md="6">
          <AppDateTimePicker v-model="form.due_date" label="تاريخ الاستحقاق *" :error-messages="form.errors.due_date" />
        </VCol>
        <template v-if="incoming">
          <VCol cols="12" md="6">
            <AppAutocomplete v-model="form.client_id" :items="clients" item-title="name" item-value="id" label="العميل" clearable :error-messages="form.errors.client_id" @update:model-value="form.invoice_id = null" />
          </VCol>
          <VCol v-if="form.client_id" cols="12" md="6">
            <AppSelect v-model="form.invoice_id" :items="invoiceItems" label="الفاتورة" clearable hint="بدونها يُسجل التحصيل دفعة مقدمة من العميل" persistent-hint :error-messages="form.errors.invoice_id" />
          </VCol>
        </template>
        <VCol v-else cols="12" md="6">
          <AppAutocomplete v-model="form.supplier_id" :items="suppliers" item-title="name" item-value="id" label="المورد / المقاول" clearable :error-messages="form.errors.supplier_id" />
        </VCol>
        <template v-if="incoming ? !form.client_id : !form.supplier_id">
          <VCol cols="12" md="6">
            <AppTextField v-model="form.party_name" label="أو اسم طرف آخر *" :error-messages="form.errors.party_name" />
          </VCol>
          <VCol cols="12" md="6">
            <AppAutocomplete v-model="form.account_id" :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))" label="الحساب المقابل للطرف الآخر *" clearable :error-messages="form.errors.account_id" />
          </VCol>
        </template>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.project_id" :items="projects" item-title="name" item-value="id" label="المشروع" clearable :error-messages="form.errors.project_id" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.cost_center_id" :items="costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))" label="مركز التكلفة (بلا مشروع)" :disabled="!!form.project_id" clearable :error-messages="form.errors.cost_center_id" />
        </VCol>
        <VCol cols="12">
          <AppTextarea v-model="form.notes" label="ملاحظات" rows="2" :error-messages="form.errors.notes" />
        </VCol>
      </VRow>
    </FormDialogShell>

    <FormDialogShell v-if="moving" :title="`${actions[move.status]}: شيك ${moving.number}`" submit-label="تأكيد" max-width="520" :loading="move.processing" @close="moving = null" @submit="move.post(`/finance/cheques/${moving.id}/move`, { preserveScroll: true, onSuccess: () => { moving = null; move.reset() } })">
      <FormFeedbackSummary :inertia-form="move" />
      <p v-if="move.status === 'bounced'" class="mb-0">
        {{ moving.settled_at ? 'الارتداد يعكس قيد التحصيل أو الصرف وترجع الذمة كما كانت.' : 'لا أثر محاسبي للشيك قبل تحصيله أو صرفه.' }}
      </p>
      <AppSelect v-if="needsBank" v-model="move.bank_account_id" :items="banks" label="حسابنا البنكي *" class="mb-4" :error-messages="move.errors.bank_account_id" />
      <AppDateTimePicker v-if="['collected', 'cleared'].includes(move.status)" v-model="move.date" label="التاريخ *" :error-messages="move.errors.date" />
    </FormDialogShell>
  </div>
</template>

<style scoped>
.cheque-board {
  display: flex;
  align-items: flex-start;
  gap: 1rem;
  overflow-x: auto;
  padding-block-end: 0.5rem;
}

.cheque-column {
  flex: 1 0 230px;
  padding: 0.75rem;
  border: 1px dashed transparent;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  min-block-size: 220px;
}

.cheque-card[draggable="true"] {
  cursor: grab;
}

.can-drop {
  border-color: rgb(var(--v-theme-primary));
}

.is-over {
  background: rgba(var(--v-theme-primary), 0.12);
}

.no-drop {
  opacity: 0.5;
}
</style>
