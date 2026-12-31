<script lang="ts">
export interface StockOption { name: string; unit: string | null; free: number; spec: string; warehouses: Array<{ id: number; name: string; free: number }> }
export interface WarehouseOption { id: number; name: string }

const norm = (s: string | null) => (s ?? '').trim().replace(/\s+/g, ' ').toLowerCase()
const keyOf = (name: string, unit: string | null) => `${norm(name)}|${norm(unit)}`

/** صنف المخزون المطابق، و free = المتاح في المخزن المختار (الإجمالي لو بلا مخزن). */
export const findStock = (options: StockOption[], name: string, unit: string | null, warehouseId?: number | null): StockOption | null => {
  // صنف مسجل بلا وحدة يطابق أي وحدة، ما لم يوجد صنف بنفس الوحدة
  const o = options.find(o => keyOf(o.name, o.unit) === keyOf(name, unit))
    ?? options.find(o => keyOf(o.name, o.unit) === keyOf(name, null))
  if (!o)
    return null

  return warehouseId ? { ...o, free: o.warehouses.find(w => w.id === warehouseId)?.free ?? 0 } : o
}
</script>

<script setup lang="ts">
const props = defineProps<{ options: StockOption[]; warehouses: WarehouseOption[]; warehouseId: number | null; name: string; unit: string; error?: string; warehouseError?: string }>()
const emit = defineEmits<{ select: [option: StockOption | null]; 'update:warehouseId': [id: number | null] }>()

const inWarehouse = (o: StockOption, id: number | null) => o.warehouses.some(w => w.id === id)

const items = computed(() => {
  const list = props.options.filter(o => inWarehouse(o, props.warehouseId)).map(o => ({
    key: keyOf(o.name, o.unit),
    title: o.unit ? `${o.name} (${o.unit})` : o.name,
    subtitle: `المتاح: ${findStock(props.options, o.name, o.unit, props.warehouseId)!.free}`,
  }))

  // خامة محفوظة قبل الربط أو ليست في هذا المخزن تظل ظاهرة عند التعديل
  if (props.name && !list.some(i => i.key === keyOf(props.name, props.unit)))
    list.unshift({ key: keyOf(props.name, props.unit), title: props.name, subtitle: props.warehouseId ? 'غير موجودة في هذا المخزن' : '' })

  return list
})

const hint = computed(() => {
  if (!props.warehouseId)
    return 'اختر المخزن أولاً'
  const o = props.name ? findStock(props.options, props.name, props.unit, props.warehouseId) : null

  return o ? `المتاح في المخزن: ${o.free}` : ''
})

const pick = (key: string | null) => emit('select', props.options.find(o => keyOf(o.name, o.unit) === key) ?? null)

const pickWarehouse = (id: number | null) => {
  emit('update:warehouseId', id)

  // الخامة المختارة لا تنتقل لمخزن لا يحتويها
  if (props.name && !props.options.some(o => keyOf(o.name, o.unit) === keyOf(props.name, props.unit) && inWarehouse(o, id)))
    emit('select', null)
}

// مخزن واحد فقط: لا داعي لسؤال المستخدم
watchEffect(() => {
  if (props.warehouses.length === 1 && !props.warehouseId && !props.name)
    emit('update:warehouseId', props.warehouses[0].id)
})
</script>

<template>
  <AppSelect
    :model-value="warehouseId"
    :items="warehouses"
    item-title="name"
    item-value="id"
    label="المخزن"
    no-data-text="لا يوجد مخزن نشط"
    :error-messages="warehouseError"
    @update:model-value="pickWarehouse"
  />
  <AppAutocomplete
    :model-value="name ? keyOf(name, unit) : null"
    :items="items"
    item-value="key"
    :item-props="true"
    :hint="hint"
    persistent-hint
    :disabled="!warehouseId && !name"
    label="الخامة (من المخزن المختار) *"
    no-data-text="لا يوجد صنف بهذا الاسم في المخزن"
    clearable
    :error-messages="error"
    @update:model-value="pick"
  />
</template>
