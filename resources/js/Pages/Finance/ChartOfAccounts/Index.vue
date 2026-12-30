<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AccountAnalyses from '@/components/finance/AccountAnalyses.vue'
import AccountForm from '@/components/finance/AccountForm.vue'
import AccountImportDialog from '@/components/finance/AccountImportDialog.vue'
import AccountLogList, { type AccountLogRow } from '@/components/finance/AccountLogList.vue'
import AccountTree from '@/components/finance/AccountTree.vue'
import BranchPicker from '@/components/finance/BranchPicker.vue'
import { type AccountRow, buildTree, isOdd } from '@/components/finance/accountRows'
import { accountTypes, money } from '@/components/finance/overviewFormat'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { activityLabel, analysisTypeOptions, attributeLabel, costCenterPolicyOptions, statementImpactOptions } from '@/utils/accountAttributes'

const props = defineProps<{
  accounts: AccountRow[]
  detail: {
    id: number
    opening: number
    debit: number
    credit: number
    subledger: { title: string; rows: Array<{ name: string; amount: number }> } | null
    analyses: Array<{ id: number; parent_id: number | null; name: string; amount: number }>
    log: AccountLogRow[]
  } | null
  suggestedCode: string | null
  period: { period_name: string; status: string } | null
  trashCount: number
  boqTrades: string[]
  canLedger: boolean
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const URL = '/finance/chart-of-accounts'
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'finance.chart_of_accounts.create', edit: 'finance.chart_of_accounts.edit', delete: 'finance.chart_of_accounts.delete' },
  () => props.can,
)
const { showConfirm } = useDialog()
const page = usePage()
const branchData = computed(() => page.props.finance_branches as { selected: number | null; options: Array<{ id: number; name: string }> } | null)
const branches = computed(() => branchData.value?.options ?? [])

const tree = computed(() => buildTree(props.accounts))
const kidsOf = (id: number) => tree.value.children.get(id) ?? []
const totalOf = (id: number) => tree.value.totals.get(id) ?? 0
const isDebit = (type: string) => ['assets', 'expenses'].includes(type)

const search = ref('')
const type = ref('')
const typeTabs = computed(() => Object.entries(accountTypes).map(([value, title]) => ({
  value, title, total: kidsOf(0).filter(a => a.account_type === value).reduce((sum, a) => sum + totalOf(a.id), 0),
})))

/** كل رصيد في طرفه، بالافتتاحي: نفس ما يعرضه ميزان المراجعة. */
const trial = computed(() => {
  let debit = 0
  let credit = 0
  for (const a of props.accounts) {
    const net = isDebit(a.account_type) ? a.balance : -a.balance
    net > 0 ? debit += net : credit -= net
  }

  return { debit, credit, gap: Math.abs(debit - credit) }
})

const selectedId = ref<number | null>(props.detail?.id ?? null)
// بعد الحفظ أو الحذف يحدد الخادم الحساب المفتوح
watch(() => props.detail?.id, (id) => { selectedId.value = id ?? null })
const selected = computed(() => tree.value.byId.get(selectedId.value ?? 0))
const loaded = computed(() => props.detail?.id === selectedId.value ? props.detail : null)
const query = new URLSearchParams(window.location.search).get('form')
const formTarget = ref<{ key: string; account?: AccountRow; parent?: AccountRow; type?: string } | null>(
  query === 'new' && canCreate.value ? { key: 'new' } : query === 'edit' && canEdit.value && selected.value ? { key: 'edit', account: selected.value } : null,
)

const path = computed(() => {
  const names: string[] = []
  for (let up = selected.value && tree.value.parentOf(selected.value); up; up = tree.value.parentOf(up))
    names.unshift(up.account_name)

  return [accountTypes[selected.value?.account_type ?? ''], ...names].join(' ‹ ')
})
const kids = computed(() => selected.value ? kidsOf(selected.value.id) : [])

const facts = computed(() => {
  const a = selected.value

  return a
    ? [
        ['النوع', `${accountTypes[a.account_type]}، ${kids.value.length ? 'حساب عام' : 'حساب فرعي'}`],
        ...(branches.value.length ? [['الفرع', branches.value.find(b => b.id === a.effective_branch_id)?.name ?? 'كل الفروع']] : []),
        ['يظهر في', attributeLabel(statementImpactOptions, a.statement_impact)],
        ['مركز التكلفة', attributeLabel(costCenterPolicyOptions, a.cost_center_policy)],
        ['نوع النشاط', activityLabel(a)],
        ['نوع التحليل', attributeLabel(analysisTypeOptions, a.analysis_type)],
        ['الحالة', a.is_active ? 'نشط' : 'غير نشط'],
      ]
    : []
})

const calc = computed(() => {
  const [a, d] = [selected.value, loaded.value]
  if (!a || !d)
    return []

  const debit = isDebit(a.account_type)
  const signed = (up: boolean, amount: number) => amount ? `${up ? '+' : '-'}${money(amount)}` : money(0)

  return [
    ['الرصيد الافتتاحي', money(d.opening)],
    [debit ? 'زاد (مدين)' : 'نقص (مدين)', signed(debit, d.debit)],
    [debit ? 'نقص (دائن)' : 'زاد (دائن)', signed(!debit, d.credit)],
  ]
})

/** «مدين» أو «دائن» كما في عمودي الشجرة. */
function side(a: AccountRow) {
  const total = totalOf(a.id)

  return Math.abs(total) < 0.005 ? '' : `، ${(total > 0) === isDebit(a.account_type) ? 'مدين' : 'دائن'}`
}

const panel = ref<HTMLElement | null>(null)

/** على الشاشة الضيقة اللوحة تحت الشجرة: ننزل إليها. */
function reveal() {
  nextTick(() => {
    if (window.innerWidth < 1280)
      panel.value?.scrollIntoView({ behavior: 'smooth' })
  })
}

function pick(id: number) {
  selectedId.value = id
  formTarget.value = null
  router.get(URL, { account: id }, { only: ['detail'], preserveState: true, preserveScroll: true, replace: true })
  reveal()
}

function openForm(target: { account?: AccountRow; parent?: AccountRow; type?: string }) {
  formTarget.value = { ...target, key: `${target.account?.id ?? 'new'}-${target.parent?.id ?? target.type ?? ''}` }
}

const excluded = computed(() => {
  const ids: number[] = []
  const walk = (a: AccountRow) => {
    ids.push(a.id)
    kidsOf(a.id).forEach(walk)
  }
  if (formTarget.value?.account)
    walk(formTarget.value.account)

  return ids
})

async function remove(a: AccountRow) {
  if (await showConfirm(`حذف «${a.account_name}»؟ ينتقل إلى سلة المحذوفات ويمكن استعادته منها.`))
    router.delete(`${URL}/${a.id}`, { preserveScroll: true, preserveState: true })
}

const importOpen = ref(false)
const creatingBoq = ref(false)

async function createBoqAccounts() {
  if (!await showConfirm(`سيتم إنشاء حساب مصروفات لكل حساب في دليل المقايسة (${props.boqTrades.length}) بتحليلاته. الحساب الموجود بنفس الاسم لن يتكرر. متابعة؟`))
    return
  router.post(`${URL}/boq-accounts`, {}, {
    preserveScroll: true,
    onStart: () => { creatingBoq.value = true },
    onFinish: () => { creatingBoq.value = false },
  })
}
</script>

<template>
  <Head :title="t('Chart of Accounts')" />

  <div class="index-page-layout accounts-page" dir="rtl">
    <AppPageHeader title="دليل الحسابات" icon="tabler-list-tree">
      <template #actions>
        <VBtn v-if="canCreate" variant="tonal" prepend-icon="tabler-upload" @click="importOpen = true">
          استيراد
        </VBtn>
        <VMenu>
          <template #activator="{ props: menu }">
            <VBtn v-bind="menu" variant="tonal" prepend-icon="tabler-download">
              تصدير
            </VBtn>
          </template>
          <VList>
            <VListItem title="Excel للتعديل وإعادة الرفع" prepend-icon="tabler-file-spreadsheet" :href="`${URL}/export?format=xlsx`" />
            <VListItem title="PDF للطباعة" prepend-icon="tabler-file-type-pdf" :href="`${URL}/export?format=pdf`" />
          </VList>
        </VMenu>
        <VBtn variant="tonal" prepend-icon="tabler-history" @click="router.visit(`${URL}/log`)">
          السجل
        </VBtn>
        <VBtn v-if="canCreate && boqTrades.length" variant="tonal" prepend-icon="tabler-building" :loading="creatingBoq" @click="createBoqAccounts">
          إنشاء حسابات المقايسة
        </VBtn>
        <VBtn v-if="canCreate" prepend-icon="tabler-plus" @click="openForm({ type: type || 'assets' })">
          إضافة حساب
        </VBtn>
      </template>
    </AppPageHeader>

    <div class="d-flex flex-wrap align-center gap-4 mb-4">
      <AppTextField v-model="search" placeholder="ابحث برقم الحساب أو اسمه" aria-label="ابحث برقم الحساب أو اسمه" prepend-inner-icon="tabler-search" clearable hide-details class="search" @click:clear="search = ''" />
      <BranchPicker />
      <span class="text-medium-emphasis">
        الفترة المالية:
        {{ period ? `${period.period_name}، ${period.status === 'Open' ? 'مفتوحة' : 'مقفلة'}` : 'لا توجد فترة لتاريخ اليوم' }}
      </span>
    </div>

    <div class="types mb-4" role="group" aria-label="نوع الحساب">
      <button type="button" class="type" :class="{ 'is-on': !type }" :aria-pressed="!type" @click="type = ''">
        <span>كل الحسابات</span>
        <b>{{ accounts.length }}</b>
      </button>
      <button v-for="tab in typeTabs" :key="tab.value" type="button" class="type" :class="[`acc-${tab.value}`, { 'is-on': type === tab.value }]" :aria-pressed="type === tab.value" @click="type = tab.value">
        <span>{{ tab.title }}</span>
        <b dir="ltr">{{ money(tab.total) }}</b>
      </button>
    </div>

    <div class="layout">
      <AccountTree
        :accounts="accounts"
        :children="tree.children"
        :totals="tree.totals"
        :type="type"
        :search="search ?? ''"
        :selected="selectedId"
        :can-add="canCreate"
        :can-move="canEdit"
        @pick="pick"
        @add="openForm"
      >
        <template #toolbar>
          <VBtn v-if="trashCount" variant="text" @click="router.visit('/system/trash?type=accounts')">
            المحذوفات ({{ trashCount }})
          </VBtn>
        </template>
        <template #footer>
          <p class="pa-4 mb-0 font-weight-medium" :class="trial.gap < 0.01 ? 'text-success' : branchData?.selected ? '' : 'text-error'">
            <template v-if="trial.gap < 0.01">
              ميزان المراجعة متوازن: مدين <bdi dir="ltr">{{ money(trial.debit) }}</bdi> = دائن <bdi dir="ltr">{{ money(trial.credit) }}</bdi>
            </template>
            <template v-else-if="branchData?.selected">
              الفرق <bdi dir="ltr">{{ money(trial.gap) }}</bdi> جاري مع باقي الفروع، ويتلاشى في عرض كل الفروع.
            </template>
            <template v-else>
              ميزان المراجعة غير متوازن، الفرق <bdi dir="ltr">{{ money(trial.gap) }}</bdi> ج.م. راجع الأرصدة الافتتاحية.
            </template>
          </p>
        </template>
      </AccountTree>

      <div ref="panel" class="panel" :class="selected && `acc-${selected.account_type}`">
        <VCard>
          <VCardText>
            <template v-if="selected">
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ path }}
              </p>
              <h2 class="text-h5 mb-3">
                {{ selected.account_code }} {{ selected.account_name }}
              </h2>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ kids.length ? 'إجمالي الرصيد مع الحسابات الفرعية' : 'الرصيد الحالي' }}{{ side(selected) }} (ج.م)
              </p>
              <p class="balance" :class="{ 'is-odd': isOdd(selected, totalOf(selected.id)) }">
                {{ money(Math.abs(totalOf(selected.id))) }}
              </p>
              <p v-if="isOdd(selected, totalOf(selected.id))" class="text-error">
                الرصيد عكس طبيعة الحساب، راجع حركاته في كشف الحساب.
              </p>
              <div class="d-flex flex-wrap gap-2 mb-5">
                <Link :href="canLedger ? `/finance/reports/general-ledger?account_id=${selected.id}` : `${URL}/${selected.id}`">
                  <VBtn tag="span" prepend-icon="tabler-file-text">
                    كشف الحساب
                  </VBtn>
                </Link>
                <VBtn v-if="canCreate" variant="tonal" prepend-icon="tabler-plus" @click="openForm({ parent: selected })">
                  إضافة حساب تحته
                </VBtn>
                <VBtn v-if="canEdit" variant="tonal" prepend-icon="tabler-edit" @click="openForm({ account: selected })">
                  تعديل
                </VBtn>
                <VBtn v-if="canDelete" variant="tonal" color="error" prepend-icon="tabler-trash" @click="remove(selected)">
                  حذف
                </VBtn>
              </div>

              <section v-if="kids.length">
                <h3>الحسابات الفرعية</h3>
                <div v-if="Math.abs(selected.balance) >= 0.005" class="line">
                  <span>مسجل على الحساب نفسه</span><b dir="ltr">{{ money(selected.balance) }}</b>
                </div>
                <button v-for="kid in kids" :key="kid.id" type="button" class="line" @click="pick(kid.id)">
                  <span>{{ kid.account_name }}</span><b dir="ltr">{{ money(totalOf(kid.id)) }}</b>
                </button>
              </section>
              <section v-else-if="calc.length">
                <h3>من أين جاء الرصيد</h3>
                <div v-for="[label, value] in calc" :key="label" class="line">
                  <span>{{ label }}</span><b dir="ltr">{{ value }}</b>
                </div>
              </section>
              <section v-if="loaded?.subledger">
                <h3>{{ loaded.subledger.title }}</h3>
                <div class="subledger">
                  <div v-for="(row, i) in loaded.subledger.rows" :key="i" class="line">
                    <span>{{ row.name }}</span><b dir="ltr">{{ money(row.amount) }}</b>
                  </div>
                </div>
              </section>
              <AccountAnalyses
                v-if="loaded && (loaded.analyses.length || (canEdit && !kids.length))"
                :key="selected.id"
                :account-id="selected.id"
                :balance="selected.balance"
                :analyses="loaded.analyses"
                :boq-trades="selected.account_type === 'expenses' ? boqTrades : []"
                :can-edit="canEdit"
                :can-ledger="canLedger"
              />
              <section>
                <h3>إعدادات الحساب</h3>
                <div v-for="[label, value] in facts" :key="label" class="line">
                  <span class="text-medium-emphasis">{{ label }}</span><span>{{ value }}</span>
                </div>
              </section>
              <section v-if="loaded">
                <div class="d-flex align-center">
                  <h3 class="mb-0">
                    سجل التعديلات
                  </h3>
                  <VSpacer />
                  <Link v-if="loaded.log.length" :href="`${URL}/log?account=${selected.id}`">
                    السجل كاملاً
                  </Link>
                </div>
                <AccountLogList v-if="loaded.log.length" :logs="loaded.log" />
                <p v-else class="text-body-2 text-medium-emphasis mb-0">
                  لا توجد تعديلات مسجلة.
                </p>
              </section>
            </template>
            <p v-else class="text-center text-medium-emphasis py-8 mb-0">
              اختر حساباً من الشجرة لعرض رصيده وتفاصيله.
            </p>
          </VCardText>
        </VCard>
      </div>
    </div>

    <AccountForm
      v-if="formTarget"
      :key="formTarget.key"
      :accounts="accounts"
      :account="formTarget.account"
      :parent="formTarget.parent"
      :type="formTarget.type"
      :suggested-code="suggestedCode"
      :branches="branches"
      :branch="branchData?.selected ?? null"
      :excluded="excluded"
      @close="formTarget = null"
    />
    <AccountImportDialog v-model="importOpen" />
  </div>
</template>

<style scoped>
.search {
  flex: 0 1 420px;
  min-inline-size: 240px;
}

.types {
  display: grid;
  gap: 10px;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
}

.type {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.14);
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  padding-block: 10px;
  padding-inline: 14px;
  text-align: start;
}

.type span,
.type b {
  display: block;
}

.type b {
  font-size: 1.0625rem;
  font-variant-numeric: tabular-nums;
  text-align: right;
}

.type[class*="acc-"] {
  border-inline-start: 5px solid var(--acc);
}

.type[class*="acc-"] b {
  color: var(--acc);
}

.type.is-on {
  border-color: rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}

.type.is-on[class*="acc-"] {
  border-color: var(--acc);
  background: var(--acc);
}

.type.is-on[class*="acc-"],
.type.is-on[class*="acc-"] b {
  color: rgb(var(--v-theme-surface));
}

.type:focus-visible,
.line:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}

.layout {
  display: grid;
  align-items: start;
  gap: 16px;
}

.layout > * {
  min-inline-size: 0;
}

@media (min-width: 1280px) {
  .layout {
    grid-template-columns: minmax(0, 1fr) 400px;
  }

  .panel {
    position: sticky;
    inset-block-start: 80px;
    max-block-size: calc(100vh - 96px);
    overflow-y: auto;
  }
}

.panel {
  scroll-margin-block-start: 80px;
}

.balance {
  color: var(--acc);
  direction: ltr;
  font-size: 1.875rem;
  font-variant-numeric: tabular-nums;
  font-weight: 700;
  text-align: right;
}

.balance.is-odd {
  color: rgb(var(--v-theme-error));
}

.panel section {
  margin-block-end: 20px;
}

.panel h3 {
  font-size: 1rem;
}

.line {
  display: flex;
  justify-content: space-between;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  gap: 12px;
  inline-size: 100%;
  min-block-size: 42px;
  padding-block: 9px;
  text-align: start;
}

.line b {
  font-variant-numeric: tabular-nums;
  font-weight: 600;
}

.subledger {
  max-block-size: 340px;
  overflow-y: auto;
}
</style>
