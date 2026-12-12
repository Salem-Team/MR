<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { usePermission } from '@/composables/usePermission'

type Material = { id: number; name: string; spec: string | null; quantity: number; unit: string; availability: string; available_qty: number; missing: number; supply_order_id: number | null; note: string | null }

const { hasAnyPermission } = usePermission()
const can = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])

const props = defineProps<{
  client: { id: number; name: string; phone: string | null; unit_type: string | null; unit_location: string | null; unit_finishing: string | null; unit_area: string | null }
  engineer: string | null
  visitFiles: Array<{ id: number; name: string; file_type: string | null; url: string }>
  documents: Array<{ id: number; name: string; file_type: string | null; url: string }>
  activities: Array<{ id: number; description: string; created_at: string }>
  materials: Material[]
  summary: { total: number; available: number; partial: number; unavailable: number }
  supplyOrders: Array<{ id: number; number: string; status: string; materials_count: number; requested_at: string | null }>
  canComplete: boolean
  stages: Array<{ key: string; label: string; status: 'done' | 'current' | 'upcoming' }>
}>()

const base = `/technical-office/${props.client.id}`
const tab = ref('stock')
const search = ref('')
const shown = computed(() => props.materials.filter(m => !search.value || `${m.name} ${m.spec ?? ''}`.includes(search.value)))

const AVAIL: Record<string, { label: string; color: string }> = {
  available: { label: 'متوفر', color: 'success' },
  partial: { label: 'متوفر جزئياً', color: 'warning' },
  unavailable: { label: 'غير متوفر', color: 'error' },
}
const ORDER: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
  cancelled: { label: 'ملغي', color: 'secondary' },
}

const dialog = ref(false)
const editId = ref<number | null>(null)
const errors = ref<Record<string, string>>({})
const blank = () => ({ name: '', spec: '', quantity: 1, unit: '', availability: 'unavailable', available_qty: 0, note: '' })
const form = ref<Record<string, any>>(blank())

const availQty = computed(() => form.value.availability === 'available' ? form.value.quantity : form.value.availability === 'unavailable' ? 0 : form.value.available_qty)
const missingQty = computed(() => Math.max(0, Number(form.value.quantity || 0) - Number(availQty.value || 0)))

const openDialog = (m?: Material) => {
  editId.value = m?.id ?? null
  form.value = m ? { ...m } : blank()
  errors.value = {}
  dialog.value = true
}
const save = () => {
  const opts = { preserveScroll: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { dialog.value = false } }
  if (editId.value)
    router.patch(`${base}/materials/${editId.value}`, form.value, opts)
  else
    router.post(`${base}/materials`, form.value, opts)
}

const orderErrors = ref('')
const requestOrder = () => router.post(`${base}/supply-order`, {}, { preserveScroll: true, onError: (e) => { orderErrors.value = Object.values(e)[0] as string } })
const complete = () => router.post(`${base}/complete`) // يعيد التوجيه للقائمة؛ back() كان يعيد لصفحة لم تعد متاحة (403) بعد إغلاق المرحلة
const hasShortageWithoutOrder = computed(() => props.materials.some(m => m.availability !== 'available' && !m.supply_order_id))
const stageColor = (s: string) => (s === 'done' ? 'success' : s === 'current' ? 'primary' : 'secondary')
const stageLabel = (s: string) => (s === 'done' ? 'مكتملة' : s === 'current' ? 'جاري العمل' : 'قادم')
</script>

<template>
  <Head :title="`الدراسة الفنية - ${client.name}`" />

  <div class="premium-page-container" dir="rtl">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-4">
      <div>
        <h1 class="text-h4 font-weight-bold mb-1">المكتب الفني</h1>
        <p class="text-medium-emphasis mb-0">حصر الخامات ومطابقة التوفر وإعداد الدراسة الفنية للتنفيذ</p>
      </div>
      <div class="d-flex flex-wrap align-center gap-2">
        <VTextField v-model="search" placeholder="بحث داخل الدراسة" prepend-inner-icon="tabler-search" density="compact" hide-details style="min-inline-size: 220px" />
        <VTooltip v-for="b in [['طباعة', 'tabler-printer'], ['تصدير', 'tabler-download']]" :key="b[0]" text="قريباً">
          <template #activator="{ props: tip }">
            <span v-bind="tip"><VBtn disabled variant="tonal" :prepend-icon="b[1]">{{ b[0] }}</VBtn></span>
          </template>
        </VTooltip>
        <VBtn v-if="can('export')" variant="tonal" prepend-icon="tabler-file-export" :href="`${base}/export`">تصدير Excel</VBtn>
        <TechnicalOfficeImportButton v-if="can('import')" :url="`${base}/import`" :template-url="`${base}/template`" />
        <VBtn v-if="can('add')" color="primary" variant="tonal" prepend-icon="tabler-truck-delivery" :disabled="!hasShortageWithoutOrder" @click="requestOrder">طلب أمر توريد</VBtn>
        <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog()">إضافة خامة</VBtn>
      </div>
    </div>
    <VAlert v-if="orderErrors" type="error" variant="tonal" class="mb-4" closable @click:close="orderErrors = ''">{{ orderErrors }}</VAlert>

    <VCard class="mb-4 pa-4">
      <div class="d-flex justify-space-between">
        <div v-for="s in stages" :key="s.key" class="text-center flex-grow-1">
          <VAvatar :color="stageColor(s.status)" size="32" variant="tonal">{{ stages.indexOf(s) + 1 }}</VAvatar>
          <div class="font-weight-medium mt-1">{{ s.label }}</div>
          <VChip :color="stageColor(s.status)" size="x-small" variant="tonal">{{ stageLabel(s.status) }}</VChip>
        </div>
      </div>
    </VCard>

    <VRow>
      <VCol cols="12" md="3">
        <VCard class="mb-4">
          <VCardTitle>بيانات العميل</VCardTitle>
          <VCardText>
            <div class="font-weight-bold mb-2">{{ client.name }}</div>
            <div dir="ltr" class="text-end mb-1">{{ client.phone || '—' }}</div>
            <div class="mb-1">الموقع: {{ client.unit_location || '—' }}</div>
            <div class="mb-1">المساحة: {{ client.unit_area || '—' }}</div>
            <div class="mb-1">نوع الوحدة: {{ client.unit_type || '—' }}</div>
            <div>حالة الوحدة: {{ client.unit_finishing || '—' }}</div>
          </VCardText>
        </VCard>
        <VCard>
          <VCardTitle>سير العمل</VCardTitle>
          <VList density="compact">
            <VListItem v-for="s in stages" :key="s.key" :title="s.label">
              <template #prepend><VIcon :color="stageColor(s.status)" :icon="s.status === 'done' ? 'tabler-circle-check' : 'tabler-circle'" /></template>
            </VListItem>
          </VList>
        </VCard>
      </VCol>

      <VCol cols="12" md="9">
        <VTabs v-model="tab" class="mb-4">
          <VTab value="stock">مطابقة المخزون</VTab>
          <VTab value="visit">تفاصيل المعاينة</VTab>
          <VTab value="files">المرفقات</VTab>
          <VTab value="log">سجل العميل</VTab>
        </VTabs>

        <template v-if="tab === 'stock'">
          <VCard class="mb-4">
            <VCardTitle>حصر الخامات المطلوبة (BOQ)</VCardTitle>
            <VTable v-mobile-cards>
              <thead>
                <tr><th>#</th><th>الخامة</th><th>الوحدة</th><th>الكمية المطلوبة</th><th>الكمية المتاحة</th><th>الناقص</th><th>حالة التوفر</th><th /></tr>
              </thead>
              <tbody>
                <tr v-for="(m, i) in shown" :key="m.id">
                  <td>{{ i + 1 }}</td>
                  <td>{{ m.name }}<div v-if="m.spec" class="text-caption text-medium-emphasis">{{ m.spec }}</div></td>
                  <td>{{ m.unit }}</td><td>{{ m.quantity }}</td><td>{{ m.available_qty }}</td>
                  <td><VChip :color="m.missing ? 'error' : 'success'" size="small" variant="tonal">{{ m.missing }}</VChip></td>
                  <td><VChip :color="AVAIL[m.availability]?.color" size="small">{{ AVAIL[m.availability]?.label }}</VChip></td>
                  <td><VBtn icon="tabler-edit" size="small" variant="text" aria-label="تعديل" @click="openDialog(m)" /></td>
                </tr>
                <tr v-if="!shown.length"><td colspan="8" class="text-center text-medium-emphasis pa-6">لا توجد خامات</td></tr>
              </tbody>
            </VTable>
          </VCard>

          <VRow>
            <VCol cols="12" md="6">
              <VCard>
                <VCardTitle>ملخص الدراسة</VCardTitle>
                <VCardText class="d-flex gap-2">
                  <VChip size="large">إجمالي الخامات: {{ summary.total }}</VChip>
                  <VChip size="large" color="success">متوفر: {{ summary.available }}</VChip>
                  <VChip size="large" color="warning">جزئي: {{ summary.partial }}</VChip>
                  <VChip size="large" color="error">غير متوفر: {{ summary.unavailable }}</VChip>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" md="6">
              <VCard>
                <VCardTitle>أوامر التوريد للعميل</VCardTitle>
                <VTable v-mobile-cards v-if="supplyOrders.length">
                  <thead><tr><th>رقم الأمر</th><th>عدد الخامات</th><th>تاريخ الطلب</th><th>الحالة</th></tr></thead>
                  <tbody>
                    <tr v-for="o in supplyOrders" :key="o.id">
                      <td>{{ o.number }}</td><td>{{ o.materials_count }}</td><td>{{ o.requested_at }}</td>
                      <td><VChip :color="ORDER[o.status]?.color" size="small">{{ ORDER[o.status]?.label }}</VChip></td>
                    </tr>
                  </tbody>
                </VTable>
                <VCardText v-else class="text-medium-emphasis">لا توجد أوامر توريد</VCardText>
              </VCard>
            </VCol>
          </VRow>
        </template>

        <VCard v-else-if="tab === 'visit'">
          <VCardText>
            <div class="mb-3">مهندس المعاينة: <strong>{{ engineer || '—' }}</strong></div>
            <VList v-if="visitFiles.length">
              <VListItem v-for="f in visitFiles" :key="f.id" :title="f.name" :subtitle="f.file_type" :href="f.url" target="_blank" prepend-icon="tabler-file" />
            </VList>
            <div v-else class="text-medium-emphasis">لا توجد ملفات معاينة</div>
          </VCardText>
        </VCard>

        <VCard v-else-if="tab === 'files'">
          <VList v-if="documents.length">
            <VListItem v-for="f in documents" :key="f.id" :title="f.name" :subtitle="f.file_type" :href="f.url" target="_blank" prepend-icon="tabler-paperclip" />
          </VList>
          <VCardText v-else class="text-medium-emphasis">لا توجد مرفقات</VCardText>
        </VCard>

        <VCard v-else>
          <VList v-if="activities.length">
            <VListItem v-for="a in activities" :key="a.id" :title="a.description" :subtitle="a.created_at" />
          </VList>
          <VCardText v-else class="text-medium-emphasis">لا يوجد سجل</VCardText>
        </VCard>

        <VCard class="mt-4 pa-4 d-flex flex-wrap align-center justify-space-between gap-3">
          <VBtn variant="outlined" prepend-icon="tabler-device-floppy" @click="router.visit('/technical-office')">حفظ كمسودة</VBtn>
          <VAlert v-if="!canComplete" type="error" variant="tonal" density="compact" class="flex-grow-1">
            {{ materials.length ? 'لا يمكن الاعتماد: يوجد خامات ناقصة بدون أمر توريد' : 'لا يمكن الاعتماد: أضف خامة واحدة على الأقل' }}
          </VAlert>
          <VBtn v-if="can('complete')" color="primary" prepend-icon="tabler-check" :disabled="!canComplete" @click="complete">اعتماد الدراسة الفنية</VBtn>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="dialog" max-width="520">
      <VCard :title="editId ? 'تعديل خامة' : 'إضافة خامة'">
        <VCardText class="d-flex flex-column gap-3">
          <VTextField v-model="form.name" label="الخامة" :error-messages="errors.name" />
          <VTextField v-model="form.spec" label="المواصفات" :error-messages="errors.spec" />
          <div class="d-flex gap-3">
            <VTextField v-model="form.unit" label="الوحدة" :error-messages="errors.unit" />
            <VTextField v-model="form.quantity" type="number" label="الكمية المطلوبة" :error-messages="errors.quantity" />
          </div>
          <VSelect v-model="form.availability" label="حالة التوفر" :items="Object.entries(AVAIL).map(([value, v]) => ({ value, title: v.label }))" :error-messages="errors.availability" />
          <div class="d-flex gap-3">
            <VTextField type="number" label="الكمية المتاحة" :disabled="form.availability !== 'partial'" :model-value="availQty" :error-messages="errors.available_qty" @update:model-value="form.available_qty = $event" />
            <VTextField label="الناقص" :model-value="missingQty" readonly />
          </div>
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
