<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = defineProps<{
  users: Array<{ id: number; name: string }>
  /** أول عنصر هو المسؤول الأساسي */
  modelValue: number[]
  /** إسناد جماعي: عند اختيار أكثر من موظف يُختار «توزيع بالدور» أو «الكل على الكل» */
  bulk?: boolean
  /** موظف واحد فقط (بلا صلاحية إضافة مساعدين) */
  single?: boolean
}>()

const emit = defineEmits<{ save: [ids: number[], mode: 'all' | 'distribute'] }>()

const selected = ref<number[]>([...props.modelValue])
watch(() => props.modelValue.join(), () => { selected.value = [...props.modelValue] })

const search = ref('')
const mode = ref<'all' | 'distribute'>('distribute')

// المختارون من خارج القائمة (موقوف مثلاً) يبقون ظاهرين حتى يمكن إلغاؤهم
const items = computed(() => [
  ...props.users,
  ...props.modelValue.filter(id => !props.users.some(u => u.id === id)).map(id => ({ id, name: `موظف #${id}` })),
])
const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return q ? items.value.filter(u => u.name.toLowerCase().includes(q)) : items.value
})
const allChecked = computed(() => !!filtered.value.length && filtered.value.every(u => selected.value.includes(u.id)))
const someChecked = computed(() => !allChecked.value && filtered.value.some(u => selected.value.includes(u.id)))
const showPrimary = computed(() => !(props.bulk && selected.value.length > 1 && mode.value === 'distribute'))

function toggle(id: number) {
  selected.value = selected.value.includes(id) ? selected.value.filter(i => i !== id) : props.single ? [id] : [...selected.value, id]
}
function toggleAll() {
  const ids = filtered.value.map(u => u.id)
  selected.value = allChecked.value
    ? selected.value.filter(i => !ids.includes(i))
    : [...selected.value, ...ids.filter(i => !selected.value.includes(i))]
}
function makePrimary(id: number) {
  selected.value = [id, ...selected.value.filter(i => i !== id)]
}
</script>

<template>
  <VCard min-width="280" max-width="420" dir="rtl">
    <div class="pa-3 pb-1">
      <VTextField v-model="search" density="compact" placeholder="بحث..." aria-label="بحث عن موظف" prepend-inner-icon="tabler-search" hide-details clearable autofocus @keydown.enter.prevent />
      <VCheckbox v-if="!single" :model-value="allChecked" :indeterminate="someChecked" :label="`اختيار الكل (${filtered.length})`" density="compact" hide-details :disabled="!filtered.length" @update:model-value="toggleAll" />
    </div>
    <VDivider />
    <VList density="compact" max-height="260">
      <VListItem v-for="u in filtered" :key="u.id" :title="u.name" :active="selected.includes(u.id)" @click="toggle(u.id)">
        <template #prepend>
          <VCheckboxBtn :model-value="selected.includes(u.id)" density="compact" tabindex="-1" aria-hidden="true" class="me-2" />
        </template>
        <template v-if="!single && showPrimary && selected.includes(u.id)" #subtitle>
          <VChip v-if="selected[0] === u.id" size="x-small" color="primary">
            الأساسي
          </VChip>
          <VBtn v-else size="x-small" variant="text" class="px-0" @click.stop="makePrimary(u.id)">
            اجعله الأساسي
          </VBtn>
        </template>
      </VListItem>
      <VListItem v-if="!filtered.length" title="لا توجد نتائج" />
    </VList>
    <VDivider />
    <VRadioGroup v-if="bulk && selected.length > 1" v-model="mode" density="compact" hide-details class="px-3 pt-2">
      <VRadio value="distribute" label="توزيع بالدور" />
      <VRadio value="all" label="الكل على الكل" />
    </VRadioGroup>
    <VCardActions>
      <VBtn color="primary" variant="elevated" :disabled="!selected.length && !modelValue.length" @click="emit('save', [...selected], mode)">
        حفظ
      </VBtn>
      <VSpacer />
      <VBtn variant="text" color="secondary" @click="emit('save', [], 'all')">
        غير مسند
      </VBtn>
    </VCardActions>
  </VCard>
</template>
