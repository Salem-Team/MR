<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import { formatDate } from '@/utils/date'

interface BoqItem {
  group_no: number
  group_name: string
  code: string | null
  sub_statement: string | null
  description: string
  unit: string
  qty: number | string
  unit_price: number | string
  notes: string | null
}

export interface ProjectBoqData {
  canFreeze: boolean
  snapshot: {
    number: string | null
    issued_at: string | null
    total: number
    estimated_cost: number | null
    currency: string
    frozen_by: string | null
    frozen_at: string
    items: BoqItem[]
  } | null
}

const props = defineProps<{ projectId: number; boq: ProjectBoqData }>()

const money = (value: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(value)
const lineTotal = (item: BoqItem) => Number(item.qty) * Number(item.unit_price)

const groups = computed(() => {
  const map = new Map<number, { no: number; name: string; total: number; items: BoqItem[] }>()
  for (const item of props.boq.snapshot?.items ?? []) {
    const group = map.get(item.group_no) ?? { no: item.group_no, name: item.group_name, total: 0, items: [] }
    group.total += lineTotal(item)
    group.items.push(item)
    map.set(item.group_no, group)
  }

  return [...map.values()]
})

const difference = computed(() => {
  const s = props.boq.snapshot

  return s && s.estimated_cost != null ? s.total - s.estimated_cost : null
})

const confirmDialog = ref(false)
const freezeForm = useForm({})

const freeze = () => freezeForm.post(`/projects/${props.projectId}/boq/freeze`, {
  preserveScroll: true,
  onFinish: () => { confirmDialog.value = false },
})

const costForm = useForm<{ estimated_cost: number | string | null }>({ estimated_cost: null })

watch(() => props.boq.snapshot?.estimated_cost, value => { costForm.estimated_cost = value ?? null }, { immediate: true })

const saveCost = () => costForm
  .transform(data => ({ estimated_cost: data.estimated_cost === '' ? null : data.estimated_cost }))
  .patch(`/projects/${props.projectId}/boq/estimated-cost`, { preserveScroll: true })
</script>

<template>
  <VAlert v-if="(freezeForm.errors as Record<string, string>).boq" type="error" variant="tonal" class="mb-3">
    {{ (freezeForm.errors as Record<string, string>).boq }}
  </VAlert>

  <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
    <div class="text-body-2 text-medium-emphasis">
      <template v-if="boq.snapshot">
        مقايسة {{ boq.snapshot.number || '' }}
        <span v-if="boq.snapshot.issued_at">بتاريخ {{ formatDate(boq.snapshot.issued_at) }}</span>
        · جمّدها {{ boq.snapshot.frozen_by || '—' }} يوم {{ formatDate(boq.snapshot.frozen_at) }}
      </template>
      <template v-else>
        لم يتم تجميد المقايسة لهذا المشروع.
      </template>
    </div>
    <VBtn
      v-if="boq.canFreeze"
      color="primary"
      :variant="boq.snapshot ? 'tonal' : 'flat'"
      min-height="44"
      prepend-icon="tabler-lock"
      :loading="freezeForm.processing"
      @click="boq.snapshot ? (confirmDialog = true) : freeze()"
    >
      {{ boq.snapshot ? 'إعادة تجميد المقايسة' : 'تجميد المقايسة' }}
    </VBtn>
  </div>

  <template v-if="boq.snapshot">
    <VRow dense class="mb-3">
      <VCol cols="12" sm="4">
        <VCard variant="outlined" class="fill-height">
          <VCardText>
            <div class="text-body-2 text-medium-emphasis">
              إجمالي المقايسة
            </div>
            <div class="text-h5 ds-number">
              {{ money(boq.snapshot.total) }}
            </div>
            <div class="text-body-2 text-medium-emphasis">
              {{ boq.snapshot.currency }} · شامل الإدارية والضريبة والخصم
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="4">
        <VCard variant="outlined" class="fill-height">
          <VCardText>
            <div class="text-body-2 text-medium-emphasis">
              التكلفة التقديرية
            </div>
            <form v-if="boq.canFreeze" class="d-flex align-start gap-2 mt-1" @submit.prevent="saveCost">
              <VTextField
                v-model="costForm.estimated_cost"
                type="number"
                min="0"
                step="0.01"
                density="comfortable"
                aria-label="التكلفة التقديرية"
                class="flex-grow-1"
                :error-messages="costForm.errors.estimated_cost || (costForm.errors as Record<string, string>).boq"
              />
              <VBtn type="submit" color="primary" variant="tonal" min-height="44" :loading="costForm.processing">
                حفظ
              </VBtn>
            </form>
            <div v-else class="text-h5 ds-number">
              {{ boq.snapshot.estimated_cost != null ? money(boq.snapshot.estimated_cost) : '—' }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="4">
        <VCard variant="outlined" class="fill-height">
          <VCardText>
            <div class="text-body-2 text-medium-emphasis">
              الفرق المتوقع
            </div>
            <div class="text-h5 ds-number" :class="{ 'text-error': difference != null && difference < 0 }">
              {{ difference != null ? money(difference) : '—' }}
            </div>
            <div class="text-body-2 text-medium-emphasis">
              الإجمالي ناقص التكلفة التقديرية
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard v-for="group in groups" :key="group.no" variant="flat" class="glass-card data-table-card mb-3">
      <PmTableToolbar :title="group.name" icon="tabler-list-details">
        <span class="font-weight-bold">{{ money(group.total) }}</span>
      </PmTableToolbar>
      <VTable v-mobile-cards hover>
        <thead>
          <tr>
            <th scope="col">#</th>
            <th scope="col">بيان الأعمال</th>
            <th scope="col">الوحدة</th>
            <th scope="col">الكمية</th>
            <th scope="col">الفئة</th>
            <th scope="col">الإجمالي</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(item, i) in group.items" :key="i">
            <td class="text-medium-emphasis">{{ i + 1 }}</td>
            <td>
              <div v-if="item.sub_statement" class="font-weight-medium">{{ item.sub_statement }}</div>
              {{ item.description }}
              <div v-if="item.notes" class="text-body-2 text-medium-emphasis">{{ item.notes }}</div>
            </td>
            <td class="text-no-wrap">{{ item.unit }}</td>
            <td class="ds-number text-no-wrap">{{ money(Number(item.qty)) }}</td>
            <td class="ds-number text-no-wrap">{{ money(Number(item.unit_price)) }}</td>
            <td class="ds-number text-no-wrap">{{ money(lineTotal(item)) }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </template>

  <VDialog v-model="confirmDialog" max-width="420">
    <VCard>
      <VCardTitle>إعادة تجميد المقايسة</VCardTitle>
      <VCardText>
        ستُنسخ مقايسة العميل الحالية كنسخة جديدة هي المعروضة. النسخة السابقة تبقى محفوظة. تأكد أن المقايسة الحالية تخص هذا المشروع.
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" min-height="44" @click="confirmDialog = false">
          إلغاء
        </VBtn>
        <VBtn color="primary" variant="flat" min-height="44" :loading="freezeForm.processing" @click="freeze">
          إعادة التجميد
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
