<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps<{
  order: { id: number; number: string; supplier_id: number | null; materials: Array<{ id: number; name: string; unit: string; qty: number }> }
  suppliers: Array<{ id: number; name: string }>
  url: string
  canCost: boolean
  data?: Record<string, string>
}>()
const emit = defineEmits<{ close: [] }>()

const form = useForm({
  ...props.data,
  supplier_id: props.order.supplier_id,
  unit_costs: {} as Record<number, number | string>,
})
const errors = computed(() => form.errors as Record<string, string | undefined>)
const ready = ref(true)
const complete = computed(() => !!form.supplier_id && (!props.canCost || props.order.materials.every(m => Number(form.unit_costs[m.id]) > 0)))
const submit = () => {
  ready.value = complete.value
  if (ready.value)
    form.patch(props.url, { preserveScroll: true, onSuccess: () => emit('close') })
}
</script>

<template>
  <VDialog :model-value="true" max-width="560" @update:model-value="emit('close')">
    <VCard :title="`استلام أمر التوريد ${order.number}`" subtitle="ستدخل الخامات المخزون ويُسجل قيد على المورد">
      <VCardText>
        <VAlert v-if="errors.error || errors.status || errors.unit_costs || (!ready && !complete)" type="error" variant="tonal" class="mb-3">
          {{ errors.error || errors.status || errors.unit_costs || 'اختر المورد وأدخل سعر الوحدة لكل خامة' }}
        </VAlert>
        <VAutocomplete v-model="form.supplier_id" :items="suppliers" item-title="name" item-value="id" label="المورد *" :error-messages="errors.supplier_id" class="mb-3" />
        <div v-for="m in order.materials" :key="m.id" class="d-flex align-center gap-3 mb-2">
          <span class="flex-grow-1">{{ m.name }} ({{ m.qty }} {{ m.unit }})</span>
          <VTextField v-if="canCost" v-model="form.unit_costs[m.id]" type="number" min="0.01" step="0.01" :label="`سعر الوحدة *`" :aria-label="`سعر وحدة ${m.name}`" hide-details density="compact" style="max-width: 180px" />
        </div>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="emit('close')">رجوع</VBtn>
        <VBtn color="success" variant="flat" :loading="form.processing" @click="submit">تأكيد الاستلام</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
