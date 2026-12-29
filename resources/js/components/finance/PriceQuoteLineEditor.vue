<script setup lang="ts">
import { computed, ref, watch } from 'vue'

export interface PQColumn {
  key: string
  label: string
  kind: 'text' | 'number' | 'currency' | 'percent'
  role: 'none' | 'qty' | 'unit_price' | 'line_total' | 'line_tax'
}

const props = withDefaults(
  defineProps<{
    columns: PQColumn[] | null
    items: Record<string, unknown>[]
    currency: string
    taxEnabled: boolean
    taxMode: 'none' | 'document' | 'per_line'
    documentTaxRate: number
    /** بيانات قديمة بدون أعمدة JSON */
    legacyMode: boolean
    readonly?: boolean
  }>(),
  { readonly: false },
)

const emit = defineEmits<{
  'update:items': [Record<string, unknown>[]]
  'update:columns': [PQColumn[] | null]
  'update:taxEnabled': [boolean]
  'update:taxMode': ['none' | 'document' | 'per_line']
  'update:documentTaxRate': [number]
}>()

const addColOpen = ref(false)
const newColLabel = ref('')
const newColKind = ref<'text' | 'number' | 'currency' | 'percent'>('text')

const legacyCols = computed<PQColumn[]>(() => {
  const cols: PQColumn[] = [
    { key: 'description', label: 'الوصف', kind: 'text', role: 'none' },
    { key: 'quantity', label: 'الكمية', kind: 'number', role: 'qty' },
    { key: 'rate', label: 'سعر الوحدة', kind: 'currency', role: 'unit_price' },
  ]
  if (props.taxEnabled && props.taxMode === 'per_line')
    cols.push({ key: 'line_tax_rate', label: 'ضريبة البند %', kind: 'percent', role: 'line_tax' })

  cols.push({ key: 'amount', label: 'المبلغ', kind: 'currency', role: 'line_total' })
  return cols
})

const activeColumns = computed(() => (props.legacyMode ? legacyCols.value : (props.columns ?? [])))

function qtyRateKeys() {
  const cols = activeColumns.value
  return {
    qty: cols.find(c => c.role === 'qty')?.key,
    rate: cols.find(c => c.role === 'unit_price')?.key,
    amt: cols.find(c => c.role === 'line_total')?.key ?? 'amount',
  }
}

function recalcRow(row: Record<string, unknown>) {
  const { qty, rate, amt } = qtyRateKeys()
  if (!qty || !rate || !amt)
    return row
  const q = Number(row[qty] ?? 0)
  const r = Number(row[rate] ?? 0)
  return { ...row, [amt]: Math.round(q * r * 100) / 100 }
}

function recalcAll(rows: Record<string, unknown>[]) {
  return rows.map(r => recalcRow({ ...r }))
}

function patchItems(updater: (rows: Record<string, unknown>[]) => Record<string, unknown>[]) {
  if (props.readonly)
    return
  emit('update:items', updater([...props.items]))
}

function setCell(rowIndex: number, key: string, value: unknown) {
  patchItems((rows) => {
    const next = [...rows]
    const row = { ...next[rowIndex], [key]: value }
    next[rowIndex] = recalcRow(row)
    return next
  })
}

function addRow() {
  const row: Record<string, unknown> = {}
  for (const c of activeColumns.value) {
    if (c.role === 'line_total')
      continue
    if (c.kind === 'text')
      row[c.key] = ''
    else
      row[c.key] = 0
  }
  const { amt } = qtyRateKeys()
  if (amt)
    row[amt] = 0
  patchItems(rows => [...rows, recalcRow(row)])
}

function removeRow(i: number) {
  patchItems(rows => rows.filter((_, idx) => idx !== i))
}

function canRemoveColumn(c: PQColumn) {
  return !props.readonly && !props.legacyMode && c.role === 'none'
}

function removeColumn(key: string) {
  if (props.readonly || props.legacyMode || !props.columns)
    return
  const nextCols = props.columns.filter(c => c.key !== key)
  emit('update:columns', nextCols.length ? nextCols : null)
  patchItems(rows => rows.map((r) => {
    const copy = { ...r }
    delete copy[key]
    return recalcRow(copy)
  }))
}

function confirmAddColumn() {
  if (!newColLabel.value.trim() || !props.columns)
    return
  const key = `c_${Date.now()}`
  const col: PQColumn = {
    key,
    label: newColLabel.value.trim(),
    kind: newColKind.value,
    role: 'none',
  }
  emit('update:columns', [...props.columns, col])
  patchItems(rows => rows.map(r => ({ ...r, [key]: col.kind === 'text' ? '' : 0 })))
  newColLabel.value = ''
  addColOpen.value = false
}

function addLineTaxColumn() {
  if (props.readonly || props.legacyMode || !props.columns)
    return
  if (props.columns.some(c => c.role === 'line_tax'))
    return
  const col: PQColumn = {
    key: 'line_tax_rate',
    label: 'ضريبة البند %',
    kind: 'percent',
    role: 'line_tax',
  }
  emit('update:columns', [...props.columns, col])
  patchItems(rows => rows.map(r => ({ ...r, line_tax_rate: r.line_tax_rate ?? 0 })))
}

watch(
  () => props.taxMode,
  (mode) => {
    if (mode !== 'per_line' || props.readonly || props.legacyMode || !props.columns)
      return
    if (!props.columns.some(c => c.role === 'line_tax'))
      addLineTaxColumn()
  },
)

const subtotal = computed(() => {
  const { amt } = qtyRateKeys()
  if (!amt)
    return 0
  return props.items.reduce((s, r) => s + (Number(r[amt] ?? 0) || 0), 0)
})

const taxAmountPreview = computed(() => {
  if (!props.taxEnabled)
    return 0
  if (props.taxMode === 'document')
    return Math.round(subtotal.value * (props.documentTaxRate / 100) * 100) / 100
  if (props.taxMode === 'per_line' && !props.legacyMode) {
    const { amt } = qtyRateKeys()
    const taxK = activeColumns.value.find(c => c.role === 'line_tax')?.key
    if (!amt || !taxK)
      return 0
    let t = 0
    for (const r of props.items) {
      const line = Number(r[amt] ?? 0)
      const p = Number(r[taxK] ?? 0)
      t += line * (p / 100)
    }
    return Math.round(t * 100) / 100
  }
  if (props.taxMode === 'per_line' && props.legacyMode) {
    let t = 0
    for (const r of props.items) {
      const line = Number(r.amount ?? 0)
      const p = Number(r.line_tax_rate ?? 0)
      t += line * (p / 100)
    }
    return Math.round(t * 100) / 100
  }
  return 0
})

const totalPreview = computed(() => Math.round((subtotal.value + taxAmountPreview.value) * 100) / 100)
</script>

<template>
  <div class="price-quote-editor" dir="rtl">
    <div
      v-if="!readonly && !legacyMode"
      class="d-flex flex-wrap gap-2 mb-4"
    >
      <VBtn
        color="primary"
        variant="tonal"
        size="small"
        class="pq-add"
        prepend-icon="tabler-row-insert-bottom"
        @click="addRow"
      >
        إضافة صف
      </VBtn>
      <VBtn
        variant="tonal"
        size="small"
        prepend-icon="tabler-column-insert-right"
        @click="addColOpen = true"
      >
        إضافة عمود
      </VBtn>
      <VBtn
        v-if="taxMode === 'per_line' && columns && !columns.some(c => c.role === 'line_tax')"
        color="secondary"
        variant="tonal"
        size="small"
        prepend-icon="tabler-percentage"
        @click="addLineTaxColumn"
      >
        عمود ضريبة للبنود
      </VBtn>
    </div>

    <div
      v-else-if="!readonly && legacyMode"
      class="d-flex flex-wrap gap-2 mb-4"
    >
      <VBtn
        color="primary"
        variant="tonal"
        size="small"
        prepend-icon="tabler-row-insert-bottom"
        @click="addRow"
      >
        إضافة صف
      </VBtn>
    </div>

    <div class="pq-table-scroll">
      <VTable class="pq-table" density="compact">
        <thead>
          <tr>
            <th
              v-for="c in activeColumns"
              :key="c.key"
              class="text-start pq-th"
            >
              <span>{{ c.label }}</span>
              <VBtn
                v-if="canRemoveColumn(c)"
                icon
                size="x-small"
                variant="text"
                color="error"
                class="ms-1"
                @click="removeColumn(c.key)"
              >
                <VIcon icon="tabler-x" size="16" />
              </VBtn>
            </th>
            <th
              v-if="!readonly"
              style="width: 48px"
            />
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, rowIndex) in items"
            :key="rowIndex"
          >
            <td
              v-for="c in activeColumns"
              :key="c.key"
              class="pq-td"
              :data-label="c.label"
              :class="{ 'pq-td--text': c.kind === 'text' }"
            >
              <template v-if="c.role === 'line_total' || (legacyMode && c.key === 'amount')">
                <span class="font-weight-medium">{{ Number(row[c.key] ?? 0).toFixed(2) }}</span>
              </template>
              <template v-else-if="readonly">
                <span v-if="c.kind === 'text'">{{ row[c.key] }}</span>
                <span v-else>{{ Number(row[c.key] ?? 0).toLocaleString('ar-EG') }}</span>
              </template>
              <template v-else-if="c.kind === 'text'">
                <AppTextField
                  :model-value="String(row[c.key] ?? '')"
                  density="compact"
                  hide-details
                  @update:model-value="setCell(rowIndex, c.key, $event)"
                />
              </template>
              <template v-else>
                <AppTextField
                  :model-value="row[c.key]"
                  type="number"
                  step="any"
                  density="compact"
                  hide-details
                  @update:model-value="setCell(rowIndex, c.key, $event === '' || $event === null ? 0 : Number($event))"
                />
              </template>
            </td>
            <td v-if="!readonly">
              <VBtn
                icon
                size="small"
                variant="text"
                color="error"
                @click="removeRow(rowIndex)"
              >
                <VIcon icon="tabler-trash" />
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
    </div>

    <VRow class="mt-4">
      <VCol
        cols="12"
        md="6"
      >
        <VSwitch
          :model-value="taxEnabled"
          :disabled="readonly"
          label="تفعيل الضريبة على هذا العرض"
          color="primary"
          hide-details
          @update:model-value="emit('update:taxEnabled', $event)"
        />
        <VRadioGroup
          v-if="taxEnabled"
          :model-value="taxMode"
          :disabled="readonly"
          class="mt-2"
          hide-details
          @update:model-value="emit('update:taxMode', $event)"
        >
          <VRadio
            label="بدون ضريبة في الإجمالي (للعرض فقط)"
            value="none"
          />
          <VRadio
            label="ضريبة واحدة على إجمالي البنود (نسبة على المجموع الفرعي)"
            value="document"
          />
          <VRadio
            label="ضريبة لكل بند (عمود نسبة لكل سطر)"
            value="per_line"
          />
        </VRadioGroup>
        <AppTextField
          v-if="taxEnabled && taxMode === 'document'"
          :model-value="documentTaxRate"
          :disabled="readonly"
          class="mt-3"
          label="نسبة الضريبة %"
          type="number"
          min="0"
          max="100"
          step="0.01"
          @update:model-value="emit('update:documentTaxRate', Number($event) || 0)"
        />
        <p
          v-if="taxEnabled && taxMode === 'per_line' && legacyMode"
          class="text-caption text-medium-emphasis mt-2"
        >
          يظهر عمود «ضريبة البند %» تلقائياً في الجدول أدناه. للأعمدة الإضافية حوّل إلى «جدول مفصل» من صفحة التعديل.
        </p>
      </VCol>
      <VCol
        cols="12"
        md="6"
      >
        <VCard
          variant="tonal"
          class="pa-4 pq-totals"
        >
          <div class="d-flex justify-space-between mb-2">
            <span>المجموع الفرعي</span>
            <span class="font-weight-bold">{{ subtotal.toFixed(2) }} {{ currency }}</span>
          </div>
          <div
            v-if="taxEnabled && taxMode !== 'none'"
            class="d-flex justify-space-between mb-2"
          >
            <span>الضريبة</span>
            <span>{{ taxAmountPreview.toFixed(2) }} {{ currency }}</span>
          </div>
          <VDivider class="my-2" />
          <div class="d-flex justify-space-between text-h6 font-weight-bold pq-total">
            <span>الإجمالي</span>
            <span>{{ totalPreview.toFixed(2) }} {{ currency }}</span>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <VDialog
      v-model="addColOpen"
      max-width="480"
    >
      <VCard title="عمود جديد">
        <VCardText>
          <AppTextField
            v-model="newColLabel"
            label="عنوان العمود *"
            class="mb-4"
          />
          <AppSelect
            v-model="newColKind"
            label="نوع الحقل"
            :items="[
              { title: 'نص', value: 'text' },
              { title: 'رقم', value: 'number' },
              { title: 'مبلغ', value: 'currency' },
              { title: 'نسبة مئوية', value: 'percent' },
            ]"
          />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn
            variant="text"
            @click="addColOpen = false"
          >
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            :disabled="!newColLabel.trim()"
            @click="confirmAddColumn"
          >
            إضافة
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.pq-table-scroll {
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), 0.28);
  border-radius: 10px;
}
.pq-th,
.pq-td {
  padding-inline: 6px !important;
  vertical-align: middle;
}
.pq-td :deep(.v-field) {
  min-width: 72px;
}
.pq-td--text {
  min-width: 180px;
  width: 45%;
}

/* عمود الوصف الأول فقط هو العريض */
.pq-td--text ~ .pq-td--text {
  min-width: 110px;
  width: auto;
}
</style>
