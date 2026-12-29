<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  reconciliationId: number
  editable: boolean
  statement: {
    lines: Array<{
      id: number
      line_date: string
      description: string | null
      reference: string | null
      amount: number
      matched: { date: string; entry_number: string | null; description: string | null } | null
    }>
    movements: Array<{ id: number; date: string; entry_number: string | null; description: string | null; amount: number }>
    unmatched_statement: number
    unmatched_book: number
    difference: number
  }
}>()

const base = computed(() => `/finance/reconciliations/${props.reconciliationId}`)
const money = (v: number) => new Intl.NumberFormat('ar-EG', { minimumFractionDigits: 2 }).format(v)

const lineForm = useForm({ line_date: '', description: '', reference: '', amount: '' })
function addLine() {
  lineForm.post(`${base.value}/lines`, { preserveScroll: true, onSuccess: () => lineForm.reset() })
}

const importForm = useForm<{ file: File | null }>({ file: null })
function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  importForm.file = input.files?.[0] ?? null
  input.value = ''
  if (importForm.file)
    importForm.post(`${base.value}/lines/import`, { preserveScroll: true, forceFormData: true })
}

const picked = ref<Record<number, number | null>>({})
const movementItems = computed(() => props.statement.movements.map(m => ({
  value: m.id,
  title: `${formatDate(m.date)} | ${money(m.amount)} | ${m.entry_number ?? ''} ${m.description ?? ''}`,
})))
const post = (url: string, data: Record<string, number> = {}) => router.post(base.value + url, data, { preserveScroll: true })
</script>

<template>
  <VCard
    variant="outlined"
    class="mt-4"
  >
    <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
      <span class="text-h6">مطابقة كشف البنك</span>
      <div
        v-if="editable"
        class="d-flex gap-2 flex-wrap"
      >
        <VBtn
          variant="tonal"
          prepend-icon="tabler-file-upload"
          :loading="importForm.processing"
          tag="label"
        >
          استيراد CSV / Excel
          <input
            type="file"
            accept=".csv,.xlsx,.xls"
            hidden
            @change="onFile"
          >
        </VBtn>
        <VBtn
          prepend-icon="tabler-wand"
          @click="post('/auto-match')"
        >
          مطابقة تلقائية
        </VBtn>
      </div>
    </VCardTitle>

    <VCardText>
      <div
        v-if="editable"
        class="text-caption text-medium-emphasis mb-2"
      >
        أعمدة الملف: التاريخ، البيان، المرجع، إيداع، سحب (السطر الأول عناوين).
      </div>
      <VAlert
        v-if="importForm.errors.file"
        type="error"
        variant="tonal"
        class="mb-3"
        style="white-space: pre-line;"
      >
        {{ importForm.errors.file }}
      </VAlert>

      <VRow
        v-if="editable"
        class="mb-2"
      >
        <VCol
          cols="12"
          md="2"
        >
          <AppTextField
            v-model="lineForm.line_date"
            type="date"
            label="التاريخ *"
            :error-messages="lineForm.errors.line_date"
          />
        </VCol>
        <VCol
          cols="12"
          md="4"
        >
          <AppTextField
            v-model="lineForm.description"
            label="البيان"
          />
        </VCol>
        <VCol
          cols="12"
          md="2"
        >
          <AppTextField
            v-model="lineForm.reference"
            label="المرجع"
          />
        </VCol>
        <VCol
          cols="12"
          md="2"
        >
          <AppTextField
            v-model="lineForm.amount"
            type="number"
            step="0.01"
            label="المبلغ (السحب بالسالب) *"
            :error-messages="lineForm.errors.amount"
          />
        </VCol>
        <VCol
          cols="12"
          md="2"
          class="d-flex align-end"
        >
          <VBtn
            block
            :loading="lineForm.processing"
            @click="addLine"
          >
            إضافة
          </VBtn>
        </VCol>
      </VRow>

      <VTable density="comfortable">
        <thead>
          <tr>
            <th>التاريخ</th>
            <th>البيان</th>
            <th>المبلغ</th>
            <th>الحركة المطابقة</th>
            <th v-if="editable" />
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="line in statement.lines"
            :key="line.id"
          >
            <td>{{ formatDate(line.line_date) }}</td>
            <td>{{ line.description }} {{ line.reference }}</td>
            <td>{{ money(line.amount) }}</td>
            <td style="min-inline-size: 320px;">
              <span v-if="line.matched">
                <VChip
                  color="success"
                  size="x-small"
                  class="me-1"
                >مطابق</VChip>
                {{ formatDate(line.matched.date) }} - {{ line.matched.entry_number }} {{ line.matched.description }}
              </span>
              <AppSelect
                v-else-if="editable"
                v-model="picked[line.id]"
                :items="movementItems"
                placeholder="اختر حركة للمطابقة اليدوية"
                density="compact"
                @update:model-value="(id: number) => post(`/lines/${line.id}/match`, { journal_entry_line_id: id })"
              />
              <VChip
                v-else
                color="warning"
                size="x-small"
              >
                غير مطابق
              </VChip>
            </td>
            <td
              v-if="editable"
              class="text-no-wrap"
            >
              <VBtn
                v-if="line.matched"
                icon
                variant="text"
                size="small"
                aria-label="فك المطابقة"
                @click="post(`/lines/${line.id}/unmatch`)"
              >
                <VIcon icon="tabler-unlink" />
              </VBtn>
              <VBtn
                icon
                variant="text"
                size="small"
                color="error"
                aria-label="حذف"
                @click="router.delete(`${base}/lines/${line.id}`, { preserveScroll: true })"
              >
                <VIcon icon="tabler-trash" />
              </VBtn>
            </td>
          </tr>
          <tr v-if="!statement.lines.length">
            <td
              colspan="5"
              class="text-center text-medium-emphasis"
            >
              لا توجد سطور في الكشف بعد
            </td>
          </tr>
        </tbody>
      </VTable>

      <template v-if="statement.movements.length">
        <div class="text-subtitle-1 mt-4 mb-1">
          حركات دفترية غير موجودة في الكشف
        </div>
        <VTable density="compact">
          <tbody>
            <tr
              v-for="m in statement.movements"
              :key="m.id"
            >
              <td>{{ formatDate(m.date) }}</td>
              <td>{{ m.entry_number }} {{ m.description }}</td>
              <td>{{ money(m.amount) }}</td>
            </tr>
          </tbody>
        </VTable>
      </template>

      <VAlert
        :type="Math.abs(statement.difference) > 0.01 ? 'warning' : 'success'"
        variant="tonal"
        class="mt-4"
      >
        غير مطابق بالكشف: {{ money(statement.unmatched_statement) }} | غير مطابق بالدفاتر: {{ money(statement.unmatched_book) }} | الفرق: {{ money(statement.difference) }}
      </VAlert>
    </VCardText>
  </VCard>
</template>
