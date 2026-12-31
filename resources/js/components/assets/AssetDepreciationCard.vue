<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  assetId: number
  finance: {
    purchase_price: string | null
    scrap_value: string | null
    depreciation_method: string | null
    useful_life_months: number | null
    depreciation_start_date: string | null
    additions: Array<{ id: number; added_on: string; amount: number; description: string }>
    depreciations: Array<{ id: number; period: string; amount: string; journal_entry_id: number | null }>
  }
}>()

const { hasPermission } = usePermission()
const methods = [{ title: 'القسط الثابت', value: 'straight_line' }, { title: 'القسط المتناقص', value: 'declining_balance' }]
const dialog = ref<'data' | 'addition' | null>(null)
const today = new Date().toISOString().slice(0, 10)

const dataForm = useForm({
  purchase_price: props.finance.purchase_price,
  scrap_value: props.finance.scrap_value ?? '0',
  depreciation_method: props.finance.depreciation_method ?? 'straight_line',
  useful_life_months: props.finance.useful_life_months,
  depreciation_start_date: props.finance.depreciation_start_date ?? today,
})
const additionForm = useForm({ added_on: today, amount: null as number | null, description: '' })

const saveData = () => dataForm.put(`/assets/${props.assetId}/depreciation`, { preserveScroll: true, onSuccess: () => { dialog.value = null } })
const saveAddition = () => additionForm.post(`/assets/${props.assetId}/additions`, { preserveScroll: true, onSuccess: () => { dialog.value = null; additionForm.reset() } })
</script>

<template>
  <VCard class="mt-6">
    <VCardTitle class="d-flex align-center flex-wrap gap-2">
      الإهلاك والإضافات
      <VSpacer />
      <template v-if="hasPermission('assets.main.depreciate')">
        <VBtn size="small" variant="tonal" @click="dialog = 'data'">بيانات الإهلاك</VBtn>
        <VBtn size="small" variant="tonal" @click="dialog = 'addition'">إضافة على الأصل</VBtn>
      </template>
    </VCardTitle>
    <VCardText>
      <div v-if="finance.depreciation_method">
        سعر الشراء: {{ finance.purchase_price }} — قيمة الخردة: {{ finance.scrap_value }} —
        {{ methods.find(m => m.value === finance.depreciation_method)?.title }} —
        العمر الإنتاجي: {{ finance.useful_life_months }} شهر — يبدأ من {{ finance.depreciation_start_date }}
      </div>
      <div v-else class="text-medium-emphasis">لم تُسجَّل بيانات الإهلاك بعد</div>

      <VTable v-if="finance.additions.length" class="mt-3">
        <thead><tr><th>تاريخ الإضافة</th><th>البيان</th><th>القيمة</th></tr></thead>
        <tbody><tr v-for="a in finance.additions" :key="a.id"><td>{{ a.added_on }}</td><td>{{ a.description }}</td><td>{{ a.amount }}</td></tr></tbody>
      </VTable>
      <VTable v-if="finance.depreciations.length" class="mt-3">
        <thead><tr><th>الشهر</th><th>قسط الإهلاك</th><th>رقم القيد</th></tr></thead>
        <tbody><tr v-for="d in finance.depreciations" :key="d.id"><td>{{ d.period }}</td><td>{{ d.amount }}</td><td>{{ d.journal_entry_id ?? '—' }}</td></tr></tbody>
      </VTable>
    </VCardText>
  </VCard>

  <FormDialogShell v-if="dialog === 'data'" title="بيانات الإهلاك" :loading="dataForm.processing" :max-width="520" @close="dialog = null" @submit="saveData">
    <div class="d-flex flex-column gap-3">
      <AppTextField v-model="dataForm.purchase_price" type="number" min="0" step="0.01" label="سعر الشراء *" :error-messages="dataForm.errors.purchase_price" />
      <AppTextField v-model="dataForm.scrap_value" type="number" min="0" step="0.01" label="قيمة الخردة *" :error-messages="dataForm.errors.scrap_value" />
      <AppSelect v-model="dataForm.depreciation_method" label="طريقة الإهلاك *" :items="methods" :error-messages="dataForm.errors.depreciation_method" />
      <AppTextField v-model="dataForm.useful_life_months" type="number" min="1" step="1" label="العمر الإنتاجي (بالشهور) *" :error-messages="dataForm.errors.useful_life_months" />
      <AppTextField v-model="dataForm.depreciation_start_date" type="date" label="بداية الإهلاك *" :error-messages="dataForm.errors.depreciation_start_date" />
    </div>
  </FormDialogShell>

  <FormDialogShell v-if="dialog === 'addition'" title="إضافة على الأصل" :loading="additionForm.processing" :max-width="520" @close="dialog = null" @submit="saveAddition">
    <div class="d-flex flex-column gap-3">
      <AppTextField v-model="additionForm.added_on" type="date" label="التاريخ *" :error-messages="additionForm.errors.added_on" />
      <AppTextField v-model="additionForm.amount" type="number" min="0" step="0.01" label="القيمة *" :error-messages="additionForm.errors.amount" />
      <AppTextField v-model="additionForm.description" label="البيان *" :error-messages="additionForm.errors.description" />
    </div>
  </FormDialogShell>
</template>
