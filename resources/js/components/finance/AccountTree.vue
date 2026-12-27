<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { money } from './overviewFormat'

/** دليل الحسابات كشجرة؛ سحب الحساب على حساب آخر من نوعه يضعه تحته، وعلى عنوان النوع يجعله رئيسياً. */
interface Account { id: number; account_code: string; account_name: string; account_type: string; parent_account_id: number | null; current_balance: number; is_active: boolean }

const props = defineProps<{ accounts: Account[]; canMove?: boolean }>()

const types = [
  { value: 'assets', title: 'الأصول' },
  { value: 'liabilities', title: 'الخصوم' },
  { value: 'equity', title: 'حقوق الملكية' },
  { value: 'revenue', title: 'الإيرادات' },
  { value: 'expenses', title: 'المصروفات' },
]

const search = ref('')
const closed = ref(new Set<number>())
const byId = computed(() => new Map(props.accounts.map(a => [a.id, a])))
// حساب أبوه محذوف أو من نوع آخر يظهر كرئيسي بدل أن يختفي
const parentOf = (a: Account) => {
  const parent = a.parent_account_id ? byId.value.get(a.parent_account_id) : undefined

  return parent?.account_type === a.account_type ? parent : undefined
}
const children = computed(() => {
  const map = new Map<number, Account[]>()
  for (const a of props.accounts) {
    const id = parentOf(a)?.id ?? 0
    map.set(id, [...(map.get(id) ?? []), a])
  }

  return map
})

function rows(type: string) {
  const term = search.value?.trim().toLowerCase()
  if (term)
    return props.accounts.filter(a => a.account_type === type && `${a.account_code} ${a.account_name}`.toLowerCase().includes(term)).map(account => ({ account, depth: 0, kids: 0 }))
  const list: { account: Account; depth: number; kids: number }[] = []
  const walk = (parent: number, depth: number) => {
    for (const account of children.value.get(parent) ?? []) {
      if (account.account_type !== type)
        continue
      list.push({ account, depth, kids: children.value.get(account.id)?.length ?? 0 })
      if (!closed.value.has(account.id))
        walk(account.id, depth + 1)
    }
  }
  walk(0, 0)

  return list
}

function toggle(id: number) {
  const next = new Set(closed.value)
  if (!next.delete(id))
    next.add(id)
  closed.value = next
}

const dragged = ref<Account | null>(null)
const over = ref<number | string | null>(null)
const moving = ref(false)

function canDrop(type: string, target?: Account) {
  const account = dragged.value
  if (!account || account.account_type !== type || (parentOf(account)?.id ?? null) === (target?.id ?? null))
    return false
  for (let up = target; up; up = parentOf(up)) {
    if (up.id === account.id)
      return false
  }

  return true
}

function hover(event: DragEvent, type: string, target?: Account) {
  if (canDrop(type, target)) {
    event.preventDefault()
    over.value = target?.id ?? type
  }
}

function drop(type: string, target?: Account) {
  const account = dragged.value
  if (account && canDrop(type, target)) {
    router.patch(`/finance/chart-of-accounts/${account.id}/parent`, { parent_account_id: target?.id ?? null }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => { moving.value = true },
      onFinish: () => { moving.value = false },
    })
  }
  end()
}

function end() {
  dragged.value = null
  over.value = null
}
</script>

<template>
  <VCard :loading="moving">
    <VCardText class="d-flex flex-wrap align-center gap-4">
      <AppTextField
        v-model="search"
        placeholder="ابحث بالرمز أو الاسم"
        aria-label="ابحث بالرمز أو الاسم"
        prepend-inner-icon="tabler-search"
        clearable
        hide-details
        style="max-inline-size: 320px;"
      />
      <span
        v-if="canMove"
        class="text-body-2 text-medium-emphasis"
      >اسحب الحساب وضعه على حساب آخر من نفس النوع ليصبح تحته، أو على عنوان النوع ليصبح رئيسياً.</span>
    </VCardText>
    <section
      v-for="type in types"
      :key="type.value"
      class="pb-3"
    >
      <h3
        class="tree-type text-subtitle-1 font-weight-bold px-4 py-2"
        :class="{ 'is-over': over === type.value }"
        @dragover="hover($event, type.value)"
        @dragleave="over = null"
        @drop.prevent="drop(type.value)"
      >
        {{ type.title }}
      </h3>
      <div
        v-for="{ account, depth, kids } in rows(type.value)"
        :key="account.id"
        class="tree-row d-flex align-center gap-2 pe-4"
        :class="{ 'is-over': over === account.id, 'is-dragged': dragged?.id === account.id }"
        :style="{ paddingInlineStart: `${16 + depth * 28}px` }"
        :draggable="canMove && !moving"
        @dragstart="dragged = account"
        @dragend="end"
        @dragover="hover($event, type.value, account)"
        @dragleave="over = null"
        @drop.prevent="drop(type.value, account)"
      >
        <VBtn
          v-if="kids"
          :icon="closed.has(account.id) ? 'tabler-chevron-left' : 'tabler-chevron-down'"
          variant="text"
          size="x-small"
          :aria-label="closed.has(account.id) ? `فتح ${account.account_name}` : `طي ${account.account_name}`"
          :aria-expanded="!closed.has(account.id)"
          @click="toggle(account.id)"
        />
        <span
          v-else
          class="tree-leaf"
        />
        <span class="text-medium-emphasis">{{ account.account_code }}</span>
        <Link
          :href="`/finance/chart-of-accounts/${account.id}`"
          draggable="false"
          class="text-high-emphasis"
        >
          {{ account.account_name }}
        </Link>
        <VChip
          v-if="!account.is_active"
          size="x-small"
        >
          غير نشط
        </VChip>
        <VSpacer />
        <span dir="ltr">{{ money(account.current_balance) }}</span>
      </div>
    </section>
  </VCard>
</template>

<style scoped>
.tree-row {
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.06);
  min-block-size: 40px;
}

.tree-row[draggable="true"] {
  cursor: grab;
}

.tree-type {
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.tree-leaf {
  inline-size: 28px;
}

.is-over {
  background: rgba(var(--v-theme-primary), 0.14);
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: -2px;
}

.is-dragged {
  opacity: 0.4;
}
</style>
