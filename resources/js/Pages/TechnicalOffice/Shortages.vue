<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps<{
  shortages: Array<{ id: number; client_id: number; client: string | null; name: string; unit: string; quantity: number; missing: number; order_number: string | null; order_status: string | null }>
  orders: Array<{ id: number; number: string; client: string | null; status: string; materials_count: number; requested_at: string | null }>
  tab: 'shortages' | 'orders'
  clients: Array<{ id: number; name: string }>
}>()

const current = ref(props.tab)

const STATUS: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
  cancelled: { label: 'ملغي', color: 'secondary' },
}

const setStatus = (id: number, status: 'cancelled' | 'received') =>
  router.patch(`/technical-office/supply-orders/${id}`, { status }, { preserveScroll: true })

// إضافة نقص: الحالة تُشتق من الكميات
const shortDialog = ref(false)
const errors = ref<Record<string, string>>({})
const blank = () => ({ client_id: null as number | null, name: '', quantity: 1, available_qty: 0, unit: '' })
const form = ref<Record<string, any>>(blank())
const missing = computed(() => Math.max(0, Number(form.value.quantity || 0) - Number(form.value.available_qty || 0)))
const openShort = () => { form.value = blank(); errors.value = {}; shortDialog.value = true }
const saveShort = () => router.post('/technical-office/shortages', form.value, { preserveScroll: true, onError: (e) => { errors.value = e }, onSuccess: () => { shortDialog.value = false } })

// استيراد Excel: أي صف خاطئ يلغي الاستيراد كله ويُعرض رقم الصف
const fileInput = ref<HTMLInputElement | null>(null)
const importErrors = ref('')
const importFile = (e: Event) => {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  importErrors.value = ''
  router.post('/technical-office/shortages/import', { file }, { forceFormData: true, preserveScroll: true, onError: (err) => { importErrors.value = Object.values(err)[0] as string }, onFinish: () => { if (fileInput.value) fileInput.value.value = '' } })
}

// إضافة أمر توريد: خامات العميل الناقصة بدون أمر (الأمر يغطي كامل الناقص)
const orderDialog = ref(false)
const orderClient = ref<number | null>(null)
const picked = ref<Record<number, boolean>>({})
const orderErrors = ref('')
const clientShortages = computed(() => props.shortages.filter(s => s.client_id === orderClient.value && !s.order_number))
const openOrder = () => { orderClient.value = null; picked.value = {}; orderErrors.value = ''; orderDialog.value = true }
const pickClient = (id: number) => {
  orderClient.value = id
  picked.value = Object.fromEntries(props.shortages.filter(s => s.client_id === id && !s.order_number).map(s => [s.id, true]))
}
const saveOrder = () => router.post(`/technical-office/${orderClient.value}/supply-order`, {
  materials: clientShortages.value.filter(s => picked.value[s.id]).map(s => s.id),
}, { preserveScroll: true, onError: (e) => { orderErrors.value = Object.values(e)[0] as string }, onSuccess: () => { orderDialog.value = false } })
</script>

<template>
  <Head title="النواقص" />

  <div class="premium-page-container" dir="rtl">
    <h1 class="text-h4 font-weight-bold mb-6">النواقص وأوامر التوريد</h1>

    <VTabs v-model="current" class="mb-4">
      <VTab value="shortages">النواقص</VTab>
      <VTab value="orders">أوامر التوريد</VTab>
    </VTabs>

    <VCard v-if="current === 'shortages'">
      <VCardTitle class="d-flex justify-end gap-2">
        <VBtn variant="tonal" prepend-icon="tabler-file-export" href="/technical-office/shortages/export">تصدير Excel</VBtn>
        <VBtn variant="tonal" prepend-icon="tabler-file-import" @click="fileInput?.click()">استيراد Excel</VBtn>
        <VBtn variant="text" prepend-icon="tabler-download" href="/technical-office/shortages/template">نموذج الاستيراد</VBtn>
        <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" hidden @change="importFile">
        <VBtn color="primary" prepend-icon="tabler-plus" @click="openShort">إضافة نقص</VBtn>
      </VCardTitle>
      <VAlert v-if="importErrors" type="error" variant="tonal" class="ma-4" closable style="white-space: pre-line" @click:close="importErrors = ''">{{ importErrors }}</VAlert>
      <VTable>
        <thead>
          <tr><th>العميل</th><th>الخامة</th><th>الوحدة</th><th>المطلوب</th><th>الناقص</th><th>أمر التوريد</th><th>الحالة</th></tr>
        </thead>
        <tbody>
          <tr v-for="s in shortages" :key="s.id">
            <td>{{ s.client }}</td><td>{{ s.name }}</td><td>{{ s.unit }}</td><td>{{ s.quantity }}</td>
            <td><VChip color="error" size="small">{{ s.missing }}</VChip></td>
            <td>{{ s.order_number || '—' }}</td>
            <td><VChip v-if="s.order_status" :color="STATUS[s.order_status]?.color" size="small">{{ STATUS[s.order_status]?.label }}</VChip><span v-else>بدون أمر</span></td>
          </tr>
          <tr v-if="!shortages.length"><td colspan="7" class="text-center text-medium-emphasis pa-6">لا توجد نواقص</td></tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard v-else>
      <VCardTitle class="d-flex justify-end gap-2">
        <VBtn variant="tonal" prepend-icon="tabler-file-export" href="/technical-office/supply-orders/export">تصدير Excel</VBtn>
        <VBtn color="primary" prepend-icon="tabler-plus" @click="openOrder">إضافة أمر توريد</VBtn>
      </VCardTitle>
      <VTable>
        <thead>
          <tr><th>رقم الأمر</th><th>العميل</th><th>عدد الخامات</th><th>تاريخ الطلب</th><th>الحالة</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="o in orders" :key="o.id">
            <td>{{ o.number }}</td><td>{{ o.client }}</td><td>{{ o.materials_count }}</td><td>{{ o.requested_at }}</td>
            <td><VChip :color="STATUS[o.status]?.color" size="small">{{ STATUS[o.status]?.label }}</VChip></td>
            <td class="text-end">
              <VBtn v-if="['requested', 'ordered'].includes(o.status)" size="small" color="success" variant="tonal" class="me-2" @click="setStatus(o.id, 'received')">تم الاستلام</VBtn>
              <VBtn v-if="o.status === 'requested'" size="small" color="error" variant="tonal" @click="setStatus(o.id, 'cancelled')">إلغاء</VBtn>
            </td>
          </tr>
          <tr v-if="!orders.length"><td colspan="6" class="text-center text-medium-emphasis pa-6">لا توجد أوامر توريد</td></tr>
        </tbody>
      </VTable>
    </VCard>

    <VDialog v-model="shortDialog" max-width="520">
      <VCard title="إضافة نقص">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect v-model="form.client_id" label="العميل" :items="clients" item-title="name" item-value="id" no-data-text="لا يوجد عملاء في مرحلة الخامات" :error-messages="errors.client_id" />
          <VTextField v-model="form.name" label="الخامة" :error-messages="errors.name" />
          <VTextField v-model="form.unit" label="الوحدة" :error-messages="errors.unit" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.quantity" type="number" label="المطلوب" :error-messages="errors.quantity" />
            <VTextField v-model="form.available_qty" type="number" label="المتاح" :error-messages="errors.available_qty" />
            <VTextField label="الناقص" :model-value="missing" readonly />
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="shortDialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" @click="saveShort">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="orderDialog" max-width="560">
      <VCard title="إضافة أمر توريد">
        <VCardText class="d-flex flex-column gap-3">
          <VSelect :model-value="orderClient" label="العميل" :items="clients" item-title="name" item-value="id" no-data-text="لا يوجد عملاء في مرحلة الخامات" @update:model-value="pickClient" />
          <VAlert v-if="orderErrors" type="error" variant="tonal" density="compact">{{ orderErrors }}</VAlert>
          <div v-for="s in clientShortages" :key="s.id" class="d-flex align-center gap-3">
            <VCheckbox v-model="picked[s.id]" :label="`${s.name} (${s.unit})`" hide-details class="flex-grow-1" />
            <VTextField label="الناقص" :model-value="s.missing" readonly density="compact" hide-details style="max-inline-size: 120px" />
          </div>
          <div v-if="orderClient && !clientShortages.length" class="text-medium-emphasis">لا توجد خامات ناقصة بدون أمر توريد لهذا العميل</div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="orderDialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :disabled="!clientShortages.some(s => picked[s.id])" @click="saveOrder">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
