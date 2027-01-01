<script setup lang="ts">
import { ref } from 'vue'
import axios from 'axios'

interface Def { key: string; title: string; default_lines: string }
type Perms = Record<'add' | 'edit' | 'delete', boolean>

const props = defineProps<{ defs: Def[]; perms: Perms; manageOnly?: boolean }>()
const emit = defineEmits<{ (e: 'update:defs', v: Def[]): void }>()
const model = defineModel<Record<string, string>>({ required: true })

const open = ref(false)
const draft = ref<Def[]>([])
const error = ref('')
const canManage = () => Object.values(props.perms).some(Boolean)
const isNew = (d: Def) => !props.defs.some(o => o.key === d.key)

function openDlg() { draft.value = props.defs.map(d => ({ ...d })); error.value = ''; open.value = true }
function add() { draft.value.push({ key: `s_${Math.random().toString(36).slice(2, 10)}`, title: '', default_lines: '' }) }
async function save() {
  try {
    const { data } = await axios.put('/finance/price-quote-sections', { sections: draft.value })
    emit('update:defs', data.sections)
    open.value = false
  }
  catch (e: any) { error.value = e?.response?.data?.message ?? 'تعذر الحفظ' }
}
</script>

<template>
  <div v-if="defs.length && !manageOnly" class="pq-grid">
    <section v-for="d in defs" :key="d.key" class="pq-box">
      <h4 class="pq-box__head"><VIcon icon="tabler-list-check" />{{ d.title }}</h4>
      <AppTextarea v-model="model[d.key]" :aria-label="d.title" hint="كل سطر بند" persistent-hint rows="5" auto-grow />
    </section>
  </div>
  <VBtn v-if="canManage()" variant="tonal" size="small" :class="{ 'mt-3': !manageOnly }" prepend-icon="tabler-layout-list" @click="openDlg">إدارة أقسام عرض 3D</VBtn>

  <VDialog v-model="open" max-width="640">
    <VCard>
      <VCardTitle class="font-weight-bold">أقسام عرض 3D</VCardTitle>
      <VCardText>
        <VAlert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</VAlert>
        <div v-for="(d, i) in draft" :key="d.key" class="d-flex align-start ga-2 mb-3">
          <div class="flex-grow-1">
            <AppTextField v-model="d.title" density="compact" hide-details label="عنوان القسم *" :readonly="!(isNew(d) ? perms.add : perms.edit)" class="mb-2" />
            <AppTextarea v-model="d.default_lines" density="compact" hide-details rows="2" label="البنود الافتراضية (سطر لكل بند)" :readonly="!(isNew(d) ? perms.add : perms.edit)" />
          </div>
          <VBtn v-if="perms.delete" icon="tabler-trash" variant="text" size="x-small" color="error" aria-label="حذف القسم" @click="draft.splice(i, 1)" />
        </div>
        <VBtn v-if="perms.add" variant="tonal" size="small" prepend-icon="tabler-plus" @click="add">إضافة قسم</VBtn>
      </VCardText>
      <VCardActions class="pa-4 pt-0">
        <VBtn variant="outlined" @click="open = false">إلغاء</VBtn>
        <VBtn class="flex-grow-1" color="primary" variant="flat" @click="save">حفظ الأقسام</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
