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

// المكلفون الحاليون أول القائمة، ومن هو خارجها (موقوف مثلاً) يبقى ظاهراً حتى يمكن إلغاؤه
const items = computed(() => [
  ...props.modelValue.map(id => props.users.find(u => u.id === id) ?? { id, name: `موظف #${id}` }),
  ...props.users.filter(u => !props.modelValue.includes(u.id)),
])
const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return q ? items.value.filter(u => u.name.toLowerCase().includes(q)) : items.value
})
const allChecked = computed(() => !!filtered.value.length && filtered.value.every(u => selected.value.includes(u.id)))
const someChecked = computed(() => !allChecked.value && filtered.value.some(u => selected.value.includes(u.id)))
const showPrimary = computed(() => !(props.bulk && selected.value.length > 1 && mode.value === 'distribute'))

// السيرفر يرسل الاسم والأدوار في نص واحد «الاسم — الدور، الدور»
const personName = (name: string) => name.split(' — ')[0]
const personRoles = (name: string) => name.split(' — ').slice(1).join(' — ')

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
  <VCard class="assignee-picker" min-width="300" max-width="460" dir="rtl">
    <div class="px-4 pt-4 pb-2">
      <div class="d-flex align-center justify-space-between mb-3">
        <span class="text-subtitle-1 font-weight-bold">{{ single ? 'اختيار المسؤول' : 'اختيار المسؤولين' }}</span>
        <VChip v-if="selected.length && !single" size="small" color="primary" variant="tonal">
          {{ selected.length }} مختار
        </VChip>
      </div>
      <VTextField v-model="search" variant="outlined" density="comfortable" placeholder="بحث بالاسم أو الدور" aria-label="بحث عن موظف" prepend-inner-icon="tabler-search" hide-details clearable autofocus @keydown.enter.prevent />
      <VCheckbox v-if="!single" class="assignee-picker__all mt-2" :model-value="allChecked" :indeterminate="someChecked" :label="`اختيار الكل (${filtered.length})`" density="compact" hide-details :disabled="!filtered.length" @update:model-value="toggleAll" />
    </div>
    <VDivider />
    <VList class="assignee-picker__list" max-height="320">
      <VListItem v-for="u in filtered" :key="u.id" class="assignee-picker__item" :active="selected.includes(u.id)" @click="toggle(u.id)">
        <template #prepend>
          <VCheckboxBtn :model-value="selected.includes(u.id)" density="compact" tabindex="-1" aria-hidden="true" />
        </template>
        <VListItemTitle><bdi>{{ personName(u.name) }}</bdi></VListItemTitle>
        <VListItemSubtitle v-if="personRoles(u.name)" :title="personRoles(u.name)">
          {{ personRoles(u.name) }}
        </VListItemSubtitle>
        <template v-if="!single && showPrimary && selected.includes(u.id)" #append>
          <VChip v-if="selected[0] === u.id" size="small" color="primary">
            الأساسي
          </VChip>
          <VBtn v-else size="small" variant="text" class="px-2" @click.stop="makePrimary(u.id)">
            اجعله الأساسي
          </VBtn>
        </template>
      </VListItem>
      <VListItem v-if="!filtered.length" title="لا توجد نتائج" class="text-center text-medium-emphasis" />
    </VList>
    <VDivider />
    <VRadioGroup v-if="bulk && selected.length > 1" v-model="mode" density="compact" hide-details class="px-4 pt-3">
      <VRadio value="distribute" label="توزيع بالدور" />
      <VRadio value="all" label="الكل على الكل" />
    </VRadioGroup>
    <VCardActions class="pa-4">
      <VBtn color="primary" variant="elevated" class="px-6" :disabled="!selected.length && !modelValue.length" @click="emit('save', [...selected], mode)">
        حفظ
      </VBtn>
      <VSpacer />
      <VBtn variant="text" color="secondary" prepend-icon="tabler-user-off" @click="emit('save', [], 'all')">
        غير مسند
      </VBtn>
    </VCardActions>
  </VCard>
</template>

<style scoped lang="scss">
// محاذاة مربع «اختيار الكل» مع مربعات الصفوف (حشوة القائمة 8 + حشوة الصف 12 - حشوة الرأس 16)
.assignee-picker__all {
  padding-inline-start: 4px;

  :deep(.v-label) {
    margin: 0;
    padding-inline-start: 12px;
  }

  :deep(.v-selection-control) {
    align-items: center;
  }
}

.assignee-picker__item {
  min-height: 52px;
  padding: 6px 12px !important;
  border-radius: 8px !important;
  margin-block-end: 2px;

  :deep(.v-list-item__prepend) {
    margin-inline: 0 12px;
  }

  :deep(.v-list-item__spacer) {
    display: none;
  }

  :deep(.v-list-item__append) {
    margin-inline: 8px 0;
  }
}
</style>
