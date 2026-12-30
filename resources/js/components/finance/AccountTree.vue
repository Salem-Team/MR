<script setup lang="ts">
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { type AccountRow, isOdd } from './accountRows'
import { accountTypes, money } from './overviewFormat'

/** دليل الحسابات كشجرة بأرصدة مجمّعة؛ سحب الحساب على حساب من نوعه يضعه تحته، وعلى عنوان النوع يجعله رئيسياً. */
const props = defineProps<{
  accounts: AccountRow[]
  children: Map<number, AccountRow[]>
  totals: Map<number, number>
  type: string
  search: string
  selected: number | null
  canAdd?: boolean
  canMove?: boolean
}>()

const emit = defineEmits<{ pick: [id: number]; add: [target: { parent?: AccountRow; type: string }] }>()

const closed = ref(new Set<number>())
const hideZero = ref(false)

function normalize(s: string) {
  return s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
    .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d))).trim()
}

const term = computed(() => normalize(props.search))
const kidsOf = (id: number) => props.children.get(id) ?? []
const isDebit = (type: string) => ['assets', 'expenses'].includes(type)

/** المبلغ في عمود المدين أو الدائن حسب إشارته. */
function sides(type: string, amount: number) {
  const net = isDebit(type) ? amount : -amount

  return { debit: net >= 0.005 ? money(net) : '', credit: net <= -0.005 ? money(-net) : '' }
}

const groups = computed(() => Object.entries(accountTypes).filter(([value]) => !props.type || props.type === value).map(([value, title]) => {
  const rows: { account: AccountRow; depth: number; kids: number; open: boolean; debit: string; credit: string }[] = []
  const hit = (a: AccountRow) => normalize(`${a.account_code} ${a.account_name}`).includes(term.value)
  const below = (a: AccountRow): boolean => hit(a) || kidsOf(a.id).some(below)
  const hasMoney = (a: AccountRow): boolean => Math.abs(a.balance) >= 0.005 || kidsOf(a.id).some(hasMoney)
  const roots = kidsOf(0).filter(a => a.account_type === value)
  const walk = (list: AccountRow[], depth: number, parentHit: boolean) => {
    for (const account of list) {
      const matched = parentHit || (!!term.value && hit(account))
      if ((term.value && !matched && !below(account)) || (hideZero.value && !hasMoney(account)))
        continue
      const kids = kidsOf(account.id)
      const open = !!term.value || !closed.value.has(account.id)
      rows.push({ account, depth, kids: kids.length, open, ...sides(value, props.totals.get(account.id) ?? 0) })
      if (open)
        walk(kids, depth + 1, matched)
    }
  }
  walk(roots, 0, false)

  return { value, title, rows, ...sides(value, roots.reduce((sum, a) => sum + (props.totals.get(a.id) ?? 0), 0)) }
}).filter(group => group.rows.length || (!term.value && !hideZero.value)))

function toggle(id: number) {
  const next = new Set(closed.value)
  if (!next.delete(id))
    next.add(id)
  closed.value = next
}

function closeAll() { closed.value = new Set(props.accounts.filter(a => kidsOf(a.id).length).map(a => a.id)) }

const dragged = ref<AccountRow | null>(null)
const over = ref<number | string | null>(null)
const moving = ref(false)
const lastMove = ref<{ account: AccountRow; from: number | null; to: string } | null>(null)
let opening: ReturnType<typeof setTimeout> | undefined

function canDrop(type: string, target?: AccountRow) {
  const account = dragged.value
  if (!account || account.account_type !== type || (account.parent_account_id ?? null) === (target?.id ?? null))
    return false
  const under = (a: AccountRow): boolean => a.id === target?.id || kidsOf(a.id).some(under)

  return !target || !under(account)
}

function hover(event: DragEvent, type: string, target?: AccountRow) {
  if (canDrop(type, target)) {
    event.preventDefault()
    const id = target?.id ?? type
    if (over.value !== id) {
      over.value = id
      clearTimeout(opening)
      // الوقوف فوق حساب مطوي يفتحه للوصول لما تحته
      if (target && closed.value.has(target.id))
        opening = setTimeout(() => toggle(target.id), 700)
    }
  }
}

function leave() {
  over.value = null
  clearTimeout(opening)
}

function move(account: AccountRow, parentId: number | null, done: () => void) {
  router.patch(`/finance/chart-of-accounts/${account.id}/parent`, { parent_account_id: parentId }, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { moving.value = true },
    onSuccess: done,
    onFinish: () => { moving.value = false },
  })
}

function undo() {
  if (lastMove.value)
    move(lastMove.value.account, lastMove.value.from, () => { lastMove.value = null })
}

function drop(type: string, target?: AccountRow) {
  const account = dragged.value
  if (account && canDrop(type, target)) {
    const from = account.parent_account_id
    move(account, target?.id ?? null, () => {
      lastMove.value = { account, from, to: target ? `تحت «${target.account_name}»` : 'كحساب رئيسي' }
    })
  }
  end()
}

function end() {
  dragged.value = null
  leave()
}
</script>

<template>
  <VCard :loading="moving">
    <div class="d-flex flex-wrap align-center gap-2 px-4 py-2">
      <VBtn variant="text" @click="closed = new Set()">
        فتح الكل
      </VBtn>
      <VBtn variant="text" @click="closeAll">
        طي الكل
      </VBtn>
      <slot name="toolbar" />
      <VSpacer />
      <VCheckbox v-model="hideZero" label="إخفاء الحسابات الصفرية" hide-details density="comfortable" class="flex-grow-0" />
    </div>
    <div v-if="canMove" class="hint px-4" role="status">
      <template v-if="dragged">
        ضع «{{ dragged.account_name }}» على حساب من {{ accountTypes[dragged.account_type] }} ليصبح تحته، أو على عنوان {{ accountTypes[dragged.account_type] }} ليصبح رئيسياً.
      </template>
      <template v-else-if="lastMove">
        تم نقل «{{ lastMove.account.account_name }}» {{ lastMove.to }}.
        <VBtn variant="text" size="small" :disabled="moving" @click="undo">
          تراجع
        </VBtn>
      </template>
      <template v-else>
        اسحب أي حساب وضعه على حساب من نفس النوع لنقله تحته، أو غيّر «يتبع» من التعديل.
      </template>
    </div>
    <VDivider />

    <div class="tree-scroll">
      <table class="tree">
        <thead>
          <tr>
            <th scope="col">
              الحساب
            </th>
            <th scope="col" class="amount">
              مدين (ج.م)
            </th>
            <th scope="col" class="amount">
              دائن (ج.م)
            </th>
            <th v-if="canAdd" scope="col" class="add">
              <span class="d-sr-only">إضافة حساب تحته</span>
            </th>
          </tr>
        </thead>
        <tbody v-for="group in groups" :key="group.value" :class="[`acc-${group.value}`, { 'is-off': dragged && dragged.account_type !== group.value }]">
          <tr
            class="tree-type"
            :class="{ 'is-over': over === group.value }"
            @dragover="hover($event, group.value)"
            @dragleave="leave"
            @drop.prevent="drop(group.value)"
          >
            <th scope="rowgroup" class="ps-4">
              {{ group.title }}
            </th>
            <td class="amount">
              <bdi dir="ltr">{{ group.debit }}</bdi>
            </td>
            <td class="amount">
              <bdi dir="ltr">{{ group.credit }}</bdi>
            </td>
            <td v-if="canAdd" class="add">
              <VBtn icon="tabler-plus" variant="text" size="small" :aria-label="`إضافة حساب رئيسي في ${group.title}`" @click="emit('add', { type: group.value })" />
            </td>
          </tr>
          <tr
            v-for="{ account, depth, kids, open, debit, credit } in group.rows"
            :key="account.id"
            :class="{ 'is-over': over === account.id, 'is-dragged': dragged?.id === account.id, 'is-selected': selected === account.id, 'is-general': kids }"
            :draggable="canMove && !moving"
            @dragstart="dragged = account"
            @dragend="end"
            @dragover="hover($event, group.value, account)"
            @dragleave="leave"
            @drop.prevent="drop(group.value, account)"
          >
            <th scope="row">
              <div class="d-flex align-center" :style="{ paddingInlineStart: `${8 + depth * 24}px` }">
                <VBtn
                  v-if="kids"
                  :icon="open ? 'tabler-chevron-down' : 'tabler-chevron-left'"
                  variant="text"
                  size="small"
                  :aria-label="open ? `طي ${account.account_name}` : `فتح ${account.account_name}`"
                  :aria-expanded="open"
                  @click="toggle(account.id)"
                />
                <span v-else class="leaf" />
                <VIcon v-if="canMove" icon="tabler-grip-vertical" size="16" class="grip" aria-hidden="true" />
                <button type="button" class="pick" :aria-pressed="selected === account.id" @click="emit('pick', account.id)">
                  <span class="code">{{ account.account_code }}</span>
                  <span>{{ account.account_name }}</span>
                  <VChip v-if="!account.is_active" size="x-small">
                    غير نشط
                  </VChip>
                  <VChip v-if="isOdd(account, totals.get(account.id) ?? 0)" size="x-small" color="error">
                    عكس طبيعته
                  </VChip>
                </button>
              </div>
            </th>
            <td class="amount">
              <bdi dir="ltr">{{ debit }}</bdi>
            </td>
            <td class="amount">
              <bdi dir="ltr">{{ credit }}</bdi>
            </td>
            <td v-if="canAdd" class="add">
              <VBtn icon="tabler-plus" variant="text" size="small" :aria-label="`إضافة حساب تحت ${account.account_name}`" @click="emit('add', { parent: account, type: account.account_type })" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="!groups.length" class="text-center pa-8 mb-0">
      {{ term ? 'لا يوجد حساب بهذا الاسم أو الرقم. جرّب كلمة أقصر.' : 'كل الحسابات أرصدتها صفر.' }}
    </p>
    <slot name="footer" />
  </VCard>
</template>

<style scoped>
.tree-scroll {
  overflow-x: auto;
}

.tree {
  border-collapse: collapse;
  inline-size: 100%;
}

.tree th {
  font-weight: 400;
  text-align: start;
}

.tree thead th {
  color: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 0.8125rem;
  padding-block: 10px;
  padding-inline: 16px;
}

.tree tr {
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.tree tbody tr:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

/* الأرقام تتحاذى على خانة الآحاد */
.tree .amount {
  font-variant-numeric: tabular-nums;
  padding-inline: 12px;
  text-align: right;
  white-space: nowrap;
}

.tree .add {
  inline-size: 48px;
  text-align: center;
}

.tree tr[draggable="true"] {
  cursor: grab;
}

.tree .tree-type {
  background: color-mix(in srgb, var(--acc) 10%, transparent);
  block-size: 46px;
}

.tree .tree-type th,
.tree .tree-type td {
  color: var(--acc);
  font-weight: 700;
}

.tree tbody th {
  border-inline-start: 4px solid var(--acc);
}

.is-off {
  opacity: 0.35;
}

.hint {
  overflow: hidden;
  color: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 0.8125rem;
  line-height: 32px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.grip {
  color: rgba(var(--v-theme-on-surface), 0.4);
}

.tree .is-general th,
.tree .is-general td {
  font-weight: 600;
}

.tree tr.is-selected {
  background: color-mix(in srgb, var(--acc) 14%, transparent);
}

.tree tr.is-over {
  background: color-mix(in srgb, var(--acc) 20%, transparent);
  outline: 2px solid var(--acc);
  outline-offset: -2px;
}

/* الموبايل: العمودان بلا سحب أفقي؛ الإضافة من لوحة الحساب */
@media (max-width: 600px) {
  .tree {
    font-size: 0.8125rem;
  }

  .tree .add {
    display: none;
  }

  .tree .amount {
    padding-inline: 5px;
  }

  /* السحب للماوس فقط؛ على الموبايل النقل من التعديل */
  .hint,
  .grip {
    display: none;
  }

  .leaf {
    inline-size: 12px;
  }

  .pick {
    gap: 6px;
  }
}

.is-dragged {
  opacity: 0.4;
}

.leaf {
  flex: none;
  inline-size: 38px;
}

.pick {
  display: flex;
  flex: 1;
  align-items: center;
  font-weight: inherit;
  gap: 10px;
  min-block-size: 46px;
  min-inline-size: 0;
  text-align: start;
}

.pick:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}

.code {
  color: var(--acc);
  font-variant-numeric: tabular-nums;
}
</style>

<!-- لون لكل نوع حساب، مشترك بين الشجرة والبطاقات واللوحة -->
<style>
.acc-assets { --acc: #1d4ed8; }
.acc-liabilities { --acc: #b45309; }
.acc-equity { --acc: #7c3aed; }
.acc-revenue { --acc: #15803d; }
.acc-expenses { --acc: #be123c; }

/* اللون الأساسي أسود فلا يظهر على السطح الداكن */
.v-theme--dark .accounts-page .v-btn--variant-text { color: rgb(var(--v-theme-on-surface)) !important; }

.v-theme--dark .acc-assets { --acc: #60a5fa; }
.v-theme--dark .acc-liabilities { --acc: #fbbf24; }
.v-theme--dark .acc-equity { --acc: #a78bfa; }
.v-theme--dark .acc-revenue { --acc: #4ade80; }
.v-theme--dark .acc-expenses { --acc: #fb7185; }
</style>
