<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { money, today } from './overviewFormat'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { useDialog } from '@/composables/useDialog'

interface Analysis { id: number; parent_id: number | null; name: string; amount: number }

/** التحليل العام وتحته الخاص بصافي حركته؛ المجموع مع «بدون تحليل» يساوي رصيد الحساب نفسه. */
const props = defineProps<{
  accountId: number
  balance: number
  analyses: Analysis[]
  boqTrades: string[]
  canEdit: boolean
  canLedger: boolean
}>()

const { showConfirm } = useDialog()
const url = computed(() => `/finance/chart-of-accounts/${props.accountId}/analyses`)
const kept = { preserveScroll: true, preserveState: true }

const groups = computed(() => props.analyses.filter(a => !a.parent_id).map((general) => {
  const specials = props.analyses.filter(a => a.parent_id === general.id)

  return { general, specials, total: specials.reduce((sum, a) => sum + a.amount, general.amount) }
}))
const unassigned = computed(() => Math.round((props.balance - props.analyses.reduce((sum, a) => sum + a.amount, 0)) * 100) / 100)
const widest = computed(() => Math.max(...groups.value.map(g => Math.abs(g.total)), Math.abs(unassigned.value), 0.01))
const share = (amount: number) => ({ inlineSize: `${Math.abs(amount) / widest.value * 100}%` })

const opened = ref(new Set<number>())
// القائمة القصيرة مفتوحة من البداية
const isOpen = (id: number) => props.analyses.length <= 12 ? !opened.value.has(id) : opened.value.has(id)
function toggle(id: number) {
  const next = new Set(opened.value)
  if (!next.delete(id))
    next.add(id)
  opened.value = next
}

const ledger = (id: number) => `/finance/reports/general-ledger?account_id=${props.accountId}&analysis_id=${id}&start_date=2000-01-01&end_date=${today()}`

const editing = ref<{ id?: number; title: string; canMove: boolean } | null>(null)
const form = useForm<{ name: string; parent_id: number | null }>({ name: '', parent_id: null })

function open(title: string, analysis?: Analysis, parentId: number | null = null) {
  form.clearErrors()
  form.name = analysis?.name ?? ''
  form.parent_id = analysis?.parent_id ?? parentId
  editing.value = { id: analysis?.id, title, canMove: !!analysis && !props.analyses.some(a => a.parent_id === analysis.id) }
}

function save() {
  const options = { ...kept, onSuccess: () => { editing.value = null } }
  editing.value?.id ? form.patch(`${url.value}/${editing.value.id}`, options) : form.post(url.value, options)
}

async function remove(analysis: Analysis) {
  if (await showConfirm(`حذف تحليل «${analysis.name}»${analysis.parent_id ? '' : ' وكل ما تحته'}؟ لا يمكن التراجع.`))
    router.delete(`${url.value}/${analysis.id}`, { ...kept, onError: (errors) => { error.value = errors.analysis } })
}

const error = ref('')
const trade = ref<string | null>(null)
const importing = ref(false)
const boqOpen = ref(false)

function importTrade() {
  router.post(`${url.value}/from-boq`, { trade: trade.value }, {
    ...kept,
    onStart: () => { importing.value = true },
    onSuccess: () => { boqOpen.value = false },
    onFinish: () => { importing.value = false },
  })
}

const dragged = ref<Analysis | null>(null)
const over = ref<number | null>(null)
const canDrop = (general: Analysis) => !!dragged.value && dragged.value.parent_id !== general.id

function hover(event: DragEvent, general: Analysis) {
  if (canDrop(general)) {
    event.preventDefault()
    over.value = general.id
  }
}

function drop(general: Analysis) {
  if (dragged.value && canDrop(general)) {
    error.value = ''
    router.patch(`${url.value}/${dragged.value.id}`, { name: dragged.value.name, parent_id: general.id }, { ...kept, onError: (errors) => { error.value = errors.name } })
  }
  end()
}

function end() {
  dragged.value = null
  over.value = null
}
</script>

<template>
  <section>
    <div class="d-flex flex-wrap align-center gap-2 mb-1">
      <h3 class="mb-0">
        التحليل العام والخاص
      </h3>
      <VSpacer />
      <template v-if="canEdit">
        <VBtn variant="text" size="small" prepend-icon="tabler-plus" @click="open('تحليل عام جديد')">
          تحليل عام
        </VBtn>
        <VBtn v-if="boqTrades.length" variant="text" size="small" @click="boqOpen = true">
          من المقايسة
        </VBtn>
      </template>
    </div>

    <VAlert v-if="error" type="error" variant="tonal" density="compact" closable class="mb-2" @click:close="error = ''">
      {{ error }}
    </VAlert>

    <FormDialogShell
      v-if="boqOpen"
      title="تحليلات من المقايسة"
      subtitle="كل بيان فرعي يصبح تحليلاً عاماً وتحته أنواع الصرف، والموجود لا يتكرر"
      submit-label="إضافة التحليلات"
      :max-width="520"
      :loading="importing"
      :disabled="!trade"
      @close="boqOpen = false"
      @submit="importTrade"
    >
      <AppSelect v-model="trade" :items="boqTrades" label="بند المقايسة *" />
    </FormDialogShell>

    <FormDialogShell v-if="editing" :title="editing.title" :max-width="520" :loading="form.processing" @close="editing = null" @submit="save">
      <AppTextField v-model="form.name" label="اسم التحليل *" placeholder="مثال: السباكة" maxlength="150" autofocus :error-messages="form.errors.name" />
      <AppSelect
        v-if="editing.canMove"
        v-model="form.parent_id"
        :items="analyses.filter(a => !a.parent_id && a.id !== editing?.id).map(a => ({ title: a.name, value: a.id }))"
        label="يتبع"
        placeholder="تحليل عام"
        persistent-placeholder
        clearable
        class="mt-4"
      />
    </FormDialogShell>

    <p v-if="!analyses.length" class="text-body-2 text-medium-emphasis mb-0">
      لا توجد تحليلات. أضف تحليلاً عاماً مثل «السباكة»، وتحته خاصاً مثل «تركيب»، ثم اختره في القيد أو المصروف.
    </p>
    <div v-else class="list">
      <div v-for="{ general, specials, total } in groups" :key="general.id">
        <div class="row general" :class="{ 'is-over': over === general.id }" @dragover="hover($event, general)" @dragleave="over = null" @drop.prevent="drop(general)">
          <VBtn
            v-if="specials.length"
            :icon="isOpen(general.id) ? 'tabler-chevron-down' : 'tabler-chevron-left'"
            variant="text"
            size="x-small"
            :aria-label="`${isOpen(general.id) ? 'طي' : 'فتح'} ${general.name}`"
            :aria-expanded="isOpen(general.id)"
            @click="toggle(general.id)"
          />
          <span class="name">{{ general.name }}</span>
          <component :is="canLedger ? Link : 'span'" :href="ledger(general.id)" class="amount" dir="ltr">
            {{ money(total) }}
          </component>
          <VMenu v-if="canEdit">
            <template #activator="{ props: menu }">
              <VBtn v-bind="menu" icon="tabler-dots-vertical" variant="text" size="x-small" :aria-label="`خيارات ${general.name}`" />
            </template>
            <VList density="compact">
              <VListItem title="إضافة تحليل خاص تحته" @click="open(`تحليل خاص تحت ${general.name}`, undefined, general.id)" />
              <VListItem title="تعديل" @click="open(`تعديل ${general.name}`, general)" />
              <VListItem title="حذف" base-color="error" @click="remove(general)" />
            </VList>
          </VMenu>
          <span class="bar" :style="share(total)" />
        </div>
        <template v-if="specials.length && isOpen(general.id)">
          <div
            v-for="special in specials"
            :key="special.id"
            class="row special"
            :class="{ 'is-dragged': dragged?.id === special.id }"
            :draggable="canEdit"
            @dragstart="dragged = special"
            @dragend="end"
          >
            <VIcon v-if="canEdit" icon="tabler-grip-vertical" size="16" class="grip" aria-hidden="true" />
            <span class="name">{{ special.name }}</span>
            <component :is="canLedger ? Link : 'span'" :href="ledger(special.id)" class="amount" dir="ltr">
              {{ money(special.amount) }}
            </component>
            <VMenu v-if="canEdit">
              <template #activator="{ props: menu }">
                <VBtn v-bind="menu" icon="tabler-dots-vertical" variant="text" size="x-small" :aria-label="`خيارات ${special.name}`" />
              </template>
              <VList density="compact">
                <VListItem title="تعديل أو نقل" @click="open(`تعديل أو نقل ${special.name}`, special)" />
                <VListItem title="حذف" base-color="error" @click="remove(special)" />
              </VList>
            </VMenu>
          </div>
          <div v-if="Math.abs(general.amount) >= 0.005" class="row special text-medium-emphasis">
            <span class="name">على العام مباشرة</span>
            <span class="amount" dir="ltr">{{ money(general.amount) }}</span>
          </div>
        </template>
      </div>
      <div v-if="Math.abs(unassigned) >= 0.005" class="row text-warning">
        <span class="name">بدون تحليل</span>
        <span class="amount" dir="ltr">{{ money(unassigned) }}</span>
        <span class="bar" :style="share(unassigned)" />
      </div>
      <div class="row font-weight-bold">
        <span class="name">المجموع = رصيد الحساب</span>
        <span class="amount" dir="ltr">{{ money(balance) }}</span>
      </div>
    </div>
  </section>
</template>

<style scoped>
.list {
  max-block-size: 420px;
  overflow-y: auto;
}

.row {
  position: relative;
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  gap: 6px;
  min-block-size: 42px;
  padding-block: 6px;
}

.general {
  font-weight: 600;
}

.special {
  padding-inline-start: 24px;
}

.special[draggable="true"] {
  cursor: grab;
}

.name {
  flex: 1;
  min-inline-size: 0;
  overflow-wrap: anywhere;
}

.amount {
  color: inherit;
  font-variant-numeric: tabular-nums;
}

a.amount:hover {
  text-decoration: underline;
}

.grip {
  color: rgba(var(--v-theme-on-surface), 0.5);
}

.bar {
  position: absolute;
  background: currentcolor;
  block-size: 3px;
  inset-block-end: 0;
  inset-inline-start: 0;
  opacity: 0.7;
}

.general .bar {
  background: var(--acc);
}

.is-over {
  background: color-mix(in srgb, var(--acc) 16%, transparent);
  outline: 2px solid var(--acc);
  outline-offset: -2px;
}

.is-dragged {
  opacity: 0.4;
}
</style>
