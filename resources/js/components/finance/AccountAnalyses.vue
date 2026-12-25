<script setup lang="ts">
import { computed } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  accountId: number
  analyses: Array<{ id: number; parent_id: number | null; name: string }>
}>()

const { showConfirm } = useDialog()
const page = usePage()

const generals = computed(() => props.analyses.filter(a => !a.parent_id))
const specialsOf = (id: number) => props.analyses.filter(a => a.parent_id === id)
const base = computed(() => `/finance/chart-of-accounts/${props.accountId}/analyses`)

const form = useForm({ name: '', parent_id: null as number | null })

function submit() {
  form.post(base.value, {
    preserveScroll: true,
    onSuccess: () => form.reset('name'),
  })
}

async function remove(id: number) {
  if (await showConfirm('حذف هذا التحليل وما تحته؟'))
    router.delete(`${base.value}/${id}`, { preserveScroll: true })
}
</script>

<template>
  <VCard variant="outlined">
    <VCardTitle class="text-h6">
      التحليل العام والخاص
    </VCardTitle>
    <VCardText>
      <VAlert
        v-if="(page.props.errors as any)?.analysis"
        type="error"
        variant="tonal"
        class="mb-4"
      >
        {{ (page.props.errors as any).analysis }}
      </VAlert>

      <VForm @submit.prevent="submit">
        <VRow>
          <VCol
            cols="12"
            md="5"
          >
            <AppTextField
              v-model="form.name"
              label="اسم التحليل"
              :error-messages="form.errors.name"
            />
          </VCol>
          <VCol
            cols="12"
            md="5"
          >
            <AppSelect
              v-model="form.parent_id"
              :items="generals.map(g => ({ title: g.name, value: g.id }))"
              label="تحت تحليل عام (فارغ = تحليل عام جديد)"
              clearable
            />
          </VCol>
          <VCol
            cols="12"
            md="2"
            class="d-flex align-end"
          >
            <VBtn
              type="submit"
              block
              prepend-icon="tabler-plus"
              :loading="form.processing"
              :disabled="!form.name.trim()"
            >
              إضافة
            </VBtn>
          </VCol>
        </VRow>
      </VForm>

      <VTable
        v-if="generals.length"
        class="mt-4"
      >
        <thead>
          <tr>
            <th>تحليل عام</th>
            <th>تحليل خاص</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <template
            v-for="general in generals"
            :key="general.id"
          >
            <tr
              v-for="(row, i) in [general, ...specialsOf(general.id)]"
              :key="row.id"
            >
              <td class="font-weight-medium">
                {{ i === 0 ? general.name : '' }}
              </td>
              <td>{{ i === 0 ? '—' : row.name }}</td>
              <td>
                <VBtn
                  icon
                  size="small"
                  color="error"
                  variant="text"
                  aria-label="حذف"
                  @click="remove(row.id)"
                >
                  <VIcon icon="tabler-trash" />
                </VBtn>
              </td>
            </tr>
          </template>
        </tbody>
      </VTable>
      <p
        v-else
        class="text-medium-emphasis mt-4 mb-0"
      >
        لا يوجد تحليل لهذا الحساب بعد.
      </p>
    </VCardText>
  </VCard>
</template>
