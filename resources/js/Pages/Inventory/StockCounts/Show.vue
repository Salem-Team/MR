<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  count: { id: number; warehouse: string | null; count_date: string; status: string; notes: string | null }
  lines: Array<{ id: number; item: string | null; unit: string | null; system_qty: number; counted_qty: number | null }>
}>()

const { hasPermission } = usePermission()
const { showConfirm } = useDialog()
const draft = props.count.status === 'draft'
const canEnter = draft && hasPermission('warehouses.count.create')
const form = useForm({ lines: props.lines.map(l => ({ id: l.id, counted_qty: l.counted_qty as number | string | null })) })
const page = usePage()
const approveError = computed(() => (page.props.errors as Record<string, string>)?.count)

const variance = (i: number) => {
  const v = form.lines[i].counted_qty

  return v === null || v === '' ? null : Number(v) - props.lines[i].system_qty
}

const save = () => form
  .transform(d => ({ lines: d.lines.map(l => ({ ...l, counted_qty: l.counted_qty === '' ? null : l.counted_qty })) }))
  .put(`/inventory/counts/${props.count.id}`, { preserveScroll: true, onSuccess: () => form.defaults() })

const approving = ref(false)

async function approve() {
  if (await showConfirm('اعتماد الجرد يرحّل فروق المخزون وقيودها ولا يمكن التراجع عنه. متابعة؟'))
    router.post(`/inventory/counts/${props.count.id}/approve`, {}, {
      preserveScroll: true,
      onStart: () => { approving.value = true },
      onFinish: () => { approving.value = false },
    })
}
</script>

<template>
  <Head :title="`جرد #${count.id}`" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" :title="`جرد #${count.id} - ${count.warehouse} - ${count.count_date}`" icon="tabler-clipboard-check">
        <template #actions>
          <VBtn v-if="canEnter" variant="flat" color="white" :loading="form.processing" @click="save">حفظ الكميات</VBtn>
          <VBtn v-if="draft && hasPermission('warehouses.count.approve')" variant="tonal" color="white" :loading="approving" :disabled="form.isDirty || approving" @click="approve">اعتماد</VBtn>
          <VBtn variant="text" color="white" prepend-icon="tabler-arrow-right" @click="router.visit('/inventory/counts')">رجوع</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VAlert v-if="approveError" type="error" variant="tonal" class="mb-4">{{ approveError }}</VAlert>

    <VCard>
      <VTable v-mobile-cards>
        <thead>
          <tr><th>الصنف</th><th>الوحدة</th><th>رصيد النظام</th><th>الكمية الفعلية</th><th>الفرق</th></tr>
        </thead>
        <tbody>
          <tr v-for="(l, i) in lines" :key="l.id">
            <td>{{ l.item }}</td><td>{{ l.unit || '—' }}</td><td>{{ l.system_qty }}</td>
            <td>
              <VTextField v-if="canEnter" v-model="form.lines[i].counted_qty" type="number" min="0" step="1" density="compact" hide-details :aria-label="`الكمية الفعلية ${l.item}`" style="max-inline-size: 140px;" />
              <span v-else>{{ l.counted_qty ?? '—' }}</span>
            </td>
            <td :class="(variance(i) ?? 0) < 0 ? 'text-error' : (variance(i) ?? 0) > 0 ? 'text-success' : ''" dir="ltr">{{ variance(i) ?? '—' }}</td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>
