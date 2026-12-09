<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  requests: Array<{ id: number; name: string; phone: string | null; unit_type: string | null; unit_area: string | null; assigned_at: string | null; materials_count: number; shortage_count: number }>
  q: string
  eligible: Array<{ id: number; name: string }>
}>()

const { hasAnyPermission } = usePermission()
const can = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])

const search = ref(props.q)
const apply = () => router.get('/technical-office', { q: search.value || undefined }, { preserveState: true, replace: true })

const AVAIL = [{ value: 'available', title: 'متوفر' }, { value: 'partial', title: 'متوفر جزئياً' }, { value: 'unavailable', title: 'غير متوفر' }]
const dialog = ref(false)
const errors = ref<Record<string, string>>({})
const blank = () => ({ client_id: null as number | null, name: '', quantity: 1, unit: '', availability: 'unavailable', available_qty: 0 })
const form = ref<Record<string, any>>(blank())
const openDialog = () => { form.value = blank(); errors.value = {}; dialog.value = true }
const save = () => router.post('/technical-office', form.value, { onError: (e) => { errors.value = e } })
</script>

<template>
  <Head title="طلبات الدراسة" />

  <div class="premium-page-container" dir="rtl">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold mb-1">المكتب الفني</h1>
        <p class="text-medium-emphasis mb-0">حصر الخامات ومطابقة التوفر وإعداد الدراسة الفنية للتنفيذ</p>
      </div>
      <div class="d-flex flex-wrap align-center gap-2">
        <VTextField v-model="search" placeholder="بحث عن عميل أو خامة" prepend-inner-icon="tabler-search" density="compact" hide-details style="min-inline-size: 280px" @keyup.enter="apply" />
        <VBtn v-if="can('export')" variant="tonal" prepend-icon="tabler-file-export" href="/technical-office/export">تصدير Excel</VBtn>
        <TechnicalOfficeImportButton v-if="can('import')" url="/technical-office/import" template-url="/technical-office/template" />
        <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog">إضافة طلب دراسة</VBtn>
      </div>
    </div>

    <VCard>
      <VTable v-if="requests.length">
        <thead>
          <tr>
            <th>العميل</th><th>الموبايل</th><th>الوحدة</th><th>تاريخ الاستلام</th><th>الخامات</th><th>النواقص</th><th />
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in requests" :key="r.id">
            <td class="font-weight-medium">{{ r.name }}</td>
            <td dir="ltr" class="text-end">{{ r.phone || '—' }}</td>
            <td>{{ [r.unit_type, r.unit_area].filter(Boolean).join(' · ') || '—' }}</td>
            <td>{{ r.assigned_at || '—' }}</td>
            <td>{{ r.materials_count }}</td>
            <td><VChip :color="r.shortage_count ? 'error' : 'success'" size="small">{{ r.shortage_count }}</VChip></td>
            <td><VBtn size="small" color="primary" @click="router.visit(`/technical-office/${r.id}`)">فتح الدراسة</VBtn></td>
          </tr>
        </tbody>
      </VTable>
      <DsEmptyState v-else title="لا توجد طلبات دراسة حالياً" />
    </VCard>

    <VDialog v-model="dialog" max-width="520">
      <VCard title="إضافة طلب دراسة">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect v-model="form.client_id" label="العميل" :items="eligible" item-title="name" item-value="id" :no-data-text="'لا يوجد عملاء في مرحلة الخامات بدون خامات'" :error-messages="errors.client_id || errors.materials" />
          <VTextField v-model="form.name" label="الخامة" :error-messages="errors.name" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.unit" label="الوحدة" :error-messages="errors.unit" />
            <VTextField v-model="form.quantity" type="number" label="الكمية المطلوبة" :error-messages="errors.quantity" />
          </div>
          <VSelect v-model="form.availability" label="حالة التوفر" :items="AVAIL" :error-messages="errors.availability" />
          <VTextField v-if="form.availability === 'partial'" v-model="form.available_qty" type="number" label="الكمية المتاحة" :error-messages="errors.available_qty" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="dialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" @click="save">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
