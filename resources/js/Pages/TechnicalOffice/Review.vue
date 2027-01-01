<script setup lang="ts">
import MaterialPicker, { type StockOption, type WarehouseOption, findStock } from '@/components/MaterialPicker.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import StageFields, { type StageField } from '@/components/StageFields.vue'
import StageHandoverDialog, { type NextStage } from '@/components/StageHandoverDialog.vue'
import { useBusy } from '@/composables/useBusy'
import { usePermission } from '@/composables/usePermission'
import { telHref } from '@/utils/phoneLinks'

type Material = { id: number; name: string; spec: string | null; quantity: number; unit: string; availability: string; available_qty: number; missing: number; supply_order_id: number | null; note: string | null; warehouse_id?: number | null; warehouse?: string | null }

const { hasAnyPermission } = usePermission()
const has = (a: string) => hasAnyPermission(['workflow.materials.manage', `workflow.materials.${a}`])
// الإضافة والاستيراد كتابة: الخادم يحدد إن كانت الدراسة قابلة للتعديل الآن
const can = (a: string) => has(a) && (a === 'export' || !!props.canEdit)

const props = defineProps<{
  client: { id: number; name: string; phone: string | null; unit_type: string | null; unit_location: string | null; unit_finishing: string | null; unit_area: string | null }
  engineer: string | null
  costType?: string | null
  visitFiles: Array<{ id: number; name: string; file_type: string | null; url: string }>
  documents: Array<{ id: number; name: string; file_type: string | null; url: string }>
  activities: Array<{ id: number; description: string; created_at: string }>
  materials: Material[]
  stockItems: StockOption[]
  warehouses: WarehouseOption[]
  summary: { total: number; available: number; partial: number; unavailable: number }
  supplyOrders: Array<{ id: number; number: string; status: string; materials_count: number; requested_at: string | null }>
  canComplete: boolean
  canEdit?: boolean
  approved?: boolean
  boqUrl?: string | null
  heldStages?: Array<{ key: string; label: string }>
  canFinishStage?: boolean
  assignee?: { id: number; name: string } | null
  assignCandidates?: Array<{ id: number; name: string }> | null
  nextStage?: NextStage | null
  stageFields?: { stage: string; fields: StageField[]; values: Record<string, any> } | null
  stages: Array<{ key: string; label: string; status: 'done' | 'current' | 'upcoming' }>
}>()

const base = `/technical-office/${props.client.id}`
// جاي من رحلة العميل: الرجوع والاعتماد يعيدانه إليها (back() يحافظ على الـ query بعد كل حفظ)
const fromJourney = usePage().url.includes('return=journey')
const leave = () => router.visit(fromJourney ? `/leads/${props.client.id}?tab=journey` : '/technical-office')
// رفع وملاحظة على المرحلة التي يمسكها المستخدم
const stageKey = ref(props.heldStages?.[0]?.key ?? '')
const stageFile = ref<File | null>(null)
const stageNote = ref('')
const stageErrors = ref<Record<string, string>>({})
const stageBusy = ref(false)
const post = (url: string, data: Record<string, any>, done: () => void) => router.post(url, data, {
  forceFormData: data.file instanceof File,
  preserveScroll: true,
  onStart: () => { stageBusy.value = true; stageErrors.value = {} },
  onSuccess: done,
  onError: (e: Record<string, string>) => { stageErrors.value = e },
  onFinish: () => { stageBusy.value = false },
})
const uploadStageFile = () => post(`/leads/${props.client.id}/documents`, { file: stageFile.value, file_type: props.heldStages?.find(s => s.key === stageKey.value)?.label }, () => { stageFile.value = null })
const saveStageNote = () => post(`/leads/${props.client.id}/workflow/note`, { stage: stageKey.value, note: stageNote.value }, () => { stageNote.value = '' })
// مدير القسم يوزع المرحلة على موظف
const reassignOpen = ref(false)
const newAssignee = ref<number | null>(null)
const openReassign = () => { newAssignee.value = null; stageErrors.value = {}; reassignOpen.value = true }
const reassign = () => post(`/leads/${props.client.id}/workflow/reassign`, { user_id: newAssignee.value }, () => { reassignOpen.value = false })
const fieldsRef = ref<InstanceType<typeof StageFields> | null>(null)
const saveFields = (data: Record<string, unknown>) => new Promise<boolean>((resolve) => {
  let ok = false
  router.post(`/leads/${props.client.id}/workflow/fields`, { stage: props.stageFields?.stage, ...data } as any, {
    preserveScroll: true,
    onStart: () => { stageBusy.value = true; stageErrors.value = {} },
    onSuccess: () => { ok = true },
    onError: (e: Record<string, string>) => { stageErrors.value = e },
    onFinish: () => { stageBusy.value = false; resolve(ok) },
  })
})
// حقول المرحلة تُحفظ قبل الإنهاء
const finishStage = async () => {
  if (await fieldsRef.value?.save() !== false)
    router.post(`/leads/${props.client.id}/workflow/complete`)
}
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
const blank = () => ({ warehouse_id: null as number | null, name: '', spec: '', quantity: 1, unit: '', note: '' })
const form = ref<Record<string, any>>(blank())

// الخامة المختارة من المخزن تحدد الوحدة والمتاح؛ الخادم يعيد الحساب عند الحفظ
const stock = computed(() => form.value.unit ? findStock(props.stockItems, form.value.name, form.value.unit, form.value.warehouse_id) : null)
const pickStock = (o: StockOption | null) => {
  form.value.name = o?.name ?? ''
  form.value.unit = o?.unit ?? ''
  form.value.spec = o?.spec ?? ''
}
// عرض فقط: غير موجود بالمخزن = صفر؛ عند التعديل يُضاف حجز الخامة نفسها للمتاح
const availQty = computed(() => {
  if (!stock.value)
    return 0
  const saved = props.materials.find(m => m.id === editId.value) as any
  const own = saved && saved.name === stock.value.name && saved.warehouse_id === form.value.warehouse_id ? Number(saved.reserved_qty || 0) : 0

  return Math.min(Number(form.value.quantity || 0), stock.value.free + own)
})
const missingQty = computed(() => Math.max(0, Number(form.value.quantity || 0) - availQty.value))
const formStatus = computed(() => availQty.value <= 0 ? 'unavailable' : missingQty.value ? 'partial' : 'available')

const openDialog = (m?: Material) => {
  editId.value = m?.id ?? null
  form.value = m ? { ...m } : blank()
  errors.value = {}
  dialog.value = true
}
const { busy, once } = useBusy()
const save = () => once((done) => {
  const opts = { ...done, preserveScroll: true, onError: (e: Record<string, string>) => { errors.value = e }, onSuccess: () => { dialog.value = false } }
  if (editId.value)
    router.patch(`${base}/materials/${editId.value}`, form.value, opts)
  else
    router.post(`${base}/materials`, form.value, opts)
})

const orderErrors = ref('')
const requestOrder = () => once(done => router.post(`${base}/supply-order`, {}, { ...done, preserveScroll: true, onError: (e) => { orderErrors.value = Object.values(e)[0] as string } }))
const complete = async () => {
  if (await fieldsRef.value?.save() !== false)
    once(done => router.post(`${base}/complete`, fromJourney ? { return: 'journey' } : {}, done)) //يعيد التوجيه للقائمة؛ back() كان يعيد لصفحة لم تعد متاحة (403) بعد إغلاق المرحلة
}
const handoverOpen = ref(false)
const hasShortageWithoutOrder = computed(() => props.materials.some(m => m.availability !== 'available' && !m.supply_order_id))
const stageColor = (s: string) => (s === 'done' ? 'success' : s === 'current' ? 'primary' : 'secondary')
const stageLabel = (s: string) => (s === 'done' ? 'مكتملة' : s === 'current' ? 'جاري العمل' : 'قادم')
const stageIcon = (s: string) => (s === 'done' ? 'tabler-circle-check' : s === 'current' ? 'tabler-progress' : 'tabler-circle-dashed')

const clientFields = computed(() => [
  { key: 'phone', label: 'الهاتف', value: props.client.phone, icon: 'tabler-phone', ltr: true },
  { key: 'location', label: 'الموقع', value: props.client.unit_location, icon: 'tabler-map-pin' },
  { key: 'area', label: 'المساحة', value: props.client.unit_area, icon: 'tabler-ruler-2' },
  { key: 'type', label: 'نوع الوحدة', value: props.client.unit_type, icon: 'tabler-home' },
  { key: 'finishing', label: 'حالة الوحدة', value: props.client.unit_finishing, icon: 'tabler-paint' },
  { key: 'cost', label: 'طريقة التسعير', value: props.costType, icon: 'tabler-calculator' },
].filter(f => f.value))
const figures = computed(() => [
  { label: 'إجمالي الخامات', value: props.summary.total, color: '' },
  { label: 'متوفر', value: props.summary.available, color: 'text-success' },
  { label: 'متوفر جزئياً', value: props.summary.partial, color: 'text-warning' },
  { label: 'غير متوفر', value: props.summary.unavailable, color: 'text-error' },
])
</script>

<template>
  <Head :title="`الدراسة الفنية - ${client.name}`" />

  <div class="premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" :title="client.name" class="review-hero">
        <template #eyebrow>
          <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" class="review-hero__back" @click="leave">{{ fromJourney ? 'رجوع لرحلة العميل' : 'رجوع' }}</VBtn>
        </template>
        <template v-if="assignCandidates || can('add') || can('export') || can('import')" #actions>
          <VBtn v-if="assignCandidates" variant="tonal" color="white" prepend-icon="tabler-user-edit" @click="openReassign">تغيير المسؤول</VBtn>
          <TechnicalOfficeImportButton v-if="can('import')" :url="`${base}/import`" :template-url="`${base}/template`" />
          <VBtn v-if="boqUrl" variant="tonal" color="white" prepend-icon="tabler-file-invoice" :href="boqUrl">المقايسة</VBtn>
          <VBtn v-if="can('export')" variant="tonal" color="white" prepend-icon="tabler-file-export" :href="`${base}/export`">تصدير Excel</VBtn>
          <VBtn v-if="can('add')" variant="outlined" color="white" prepend-icon="tabler-truck-delivery" :disabled="!hasShortageWithoutOrder || busy" @click="requestOrder">طلب أمر توريد</VBtn>
          <VBtn v-if="can('add')" variant="flat" color="white" prepend-icon="tabler-plus" @click="openDialog()">إضافة خامة</VBtn>
        </template>
        <template v-if="clientFields.length" #after>
          <dl class="review-hero__facts" aria-label="بيانات العميل">
            <div v-for="f in clientFields" :key="f.key">
              <dt>
                <VIcon :icon="f.icon" size="14" aria-hidden="true" />
                {{ f.label }}
              </dt>
              <dd>
                <a v-if="f.key === 'phone' && telHref(client.phone)" :href="telHref(client.phone)!" class="review-hero__tel"><bdi dir="ltr">{{ f.value }}</bdi></a>
                <bdi v-else :dir="f.ltr ? 'ltr' : undefined">{{ f.value }}</bdi>
              </dd>
            </div>
          </dl>
        </template>
      </AppPageHeader>
    </div>
    <VAlert v-if="orderErrors" type="error" variant="tonal" class="mb-4" closable @click:close="orderErrors = ''">{{ orderErrors }}</VAlert>

    <VAlert v-if="approved" type="info" variant="tonal" class="mb-4">
      {{ canEdit ? 'الدراسة معتمدة. أي تعديل يُسجَّل في سجل العميل، ولا يغيّر عرض السعر أو المقايسة المالية تلقائياً.' : 'الدراسة معتمدة، وتعديلها يحتاج صلاحية «تعديل الدراسة الفنية بعد الاعتماد».' }}
    </VAlert>

    <VCard class="mb-4 pa-4">
      <ol class="d-flex flex-wrap gap-4 pa-0 ma-0" style="list-style: none" aria-label="مراحل سير العمل">
        <li v-for="s in stages" :key="s.key" class="d-flex align-center gap-2 flex-grow-1" :aria-current="s.status === 'current' ? 'step' : undefined">
          <VIcon :icon="stageIcon(s.status)" :color="stageColor(s.status)" size="28" />
          <div>
            <div class="font-weight-medium">{{ s.label }}</div>
            <div class="text-caption text-medium-emphasis">{{ stageLabel(s.status) }}</div>
          </div>
        </li>
      </ol>
    </VCard>

    <VCard v-if="stageFields" class="mb-4" title="حقول المرحلة">
      <VCardText>
        <StageFields ref="fieldsRef" :fields="stageFields.fields" :values="stageFields.values" editable :busy="stageBusy" :submit="saveFields" />
        <VAlert v-if="Object.keys(stageErrors).length" type="error" variant="tonal" class="mt-3">{{ Object.values(stageErrors)[0] }}</VAlert>
      </VCardText>
    </VCard>
    <VCard v-if="heldStages?.length" class="mb-4" title="ملفات وملاحظات المرحلة">
      <VCardText>
        <VRow dense>
          <VCol v-if="heldStages.length > 1" cols="12">
            <AppSelect v-model="stageKey" label="المرحلة" :items="heldStages" item-title="label" item-value="key" />
          </VCol>
          <VCol cols="12" md="6">
            <AppFileInput v-model="stageFile" label="ملف" :error-messages="stageErrors.file" />
            <VBtn class="mt-2" prepend-icon="tabler-upload" :disabled="!stageFile || stageBusy" @click="uploadStageFile">رفع الملف</VBtn>
          </VCol>
          <VCol cols="12" md="6">
            <AppTextarea v-model="stageNote" label="ملاحظة" rows="2" :error-messages="stageErrors.note" />
            <VBtn class="mt-2" variant="outlined" prepend-icon="tabler-note" :disabled="!stageNote.trim() || stageBusy" @click="saveStageNote">حفظ الملاحظة</VBtn>
          </VCol>
        </VRow>
        <VBtn v-if="canFinishStage" class="mt-4" color="primary" prepend-icon="tabler-check" @click="finishStage">إنهاء المرحلة</VBtn>
      </VCardText>
    </VCard>

    <VRow>
      <VCol cols="12">
        <VTabs v-model="tab" class="mb-4">
          <VTab value="stock">مطابقة المخزون</VTab>
          <VTab value="visit">تفاصيل المعاينة</VTab>
          <VTab value="files">المرفقات</VTab>
          <VTab value="log">سجل العميل</VTab>
        </VTabs>

        <template v-if="tab === 'stock'">
          <VRow dense class="mb-2">
            <VCol v-for="f in figures" :key="f.label" cols="6" sm="3">
              <VCard class="pa-3">
                <div class="text-caption text-medium-emphasis">{{ f.label }}</div>
                <div class="text-h5 font-weight-bold" :class="f.color">{{ f.value }}</div>
              </VCard>
            </VCol>
          </VRow>

          <VCard class="mb-4">
            <VCardTitle>حصر الخامات المطلوبة (BOQ)</VCardTitle>
            <VCardText v-if="materials.length" class="pb-2">
              <VTextField v-model="search" placeholder="بحث داخل الدراسة" aria-label="بحث داخل الدراسة" prepend-inner-icon="tabler-search" density="compact" hide-details clearable @click:clear="search = ''" />
            </VCardText>
            <VTable v-if="shown.length" v-mobile-cards>
              <thead>
                <tr><th>#</th><th>الخامة</th><th>الوحدة</th><th>الكمية المطلوبة</th><th>الكمية المتاحة</th><th>الناقص</th><th>حالة التوفر</th><th /></tr>
              </thead>
              <tbody>
                <tr v-for="(m, i) in shown" :key="m.id">
                  <td>{{ i + 1 }}</td>
                  <td>{{ m.name }}<div v-if="m.spec" class="text-caption text-medium-emphasis">{{ m.spec }}</div><div v-if="m.warehouse" class="text-caption text-medium-emphasis">{{ m.warehouse }}</div></td>
                  <td>{{ m.unit }}</td><td>{{ m.quantity }}</td><td>{{ m.available_qty }}</td>
                  <td><VChip :color="m.missing ? 'error' : 'success'" size="small" variant="tonal">{{ m.missing }}</VChip></td>
                  <td><VChip :color="AVAIL[m.availability]?.color" size="small">{{ AVAIL[m.availability]?.label }}</VChip></td>
                  <td><VBtn v-if="can('add')" icon="tabler-edit" size="small" variant="text" aria-label="تعديل"@click="openDialog(m)" /></td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else-if="materials.length" compact title="لا توجد نتائج مطابقة للبحث" icon="tabler-search-off">
              <VBtn variant="tonal" @click="search = ''">مسح البحث</VBtn>
            </DsEmptyState>
            <DsEmptyState v-else compact title="لا توجد خامات بعد" icon="tabler-package-off">
              <VBtn v-if="can('add')" color="primary" prepend-icon="tabler-plus" @click="openDialog()">إضافة خامة</VBtn>
            </DsEmptyState>
          </VCard>

          <VRow>
            <VCol cols="12">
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
          <VBtn variant="outlined" :prepend-icon="approved ? 'tabler-arrow-right' : 'tabler-device-floppy'" @click="leave">{{ approved ? 'رجوع' : 'حفظ كمسودة' }}</VBtn>
          <div v-if="!approved" class="d-flex flex-wrap align-center justify-end gap-3">
            <div v-if="!canComplete" id="approve-blocked-reason" class="d-flex align-center gap-2 text-body-2 text-error">
              <VIcon icon="tabler-alert-circle" size="20" />
              {{ materials.length ? 'لا يمكن الاعتماد: يوجد خامات ناقصة بدون أمر توريد' : 'لا يمكن الاعتماد: أضف خامة واحدة على الأقل' }}
            </div>
            <VBtn v-if="can('complete')" color="primary" prepend-icon="tabler-check" :disabled="!canComplete || busy" :aria-describedby="canComplete ? undefined : 'approve-blocked-reason'" @click="nextStage ? handoverOpen = true : complete()">{{ fromJourney ? 'إنهاء المرحلة والرجوع للرحلة' : 'اعتماد الدراسة الفنية' }}</VBtn>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <StageHandoverDialog v-model="handoverOpen" :next="nextStage" :loading="busy" @confirm="complete" />

    <VDialog v-model="reassignOpen" max-width="460">
      <VCard title="تغيير المسؤول" :subtitle="`المسؤول الحالي: ${assignee?.name ?? '—'}`">
        <VCardText>
          <AppAutocomplete v-model="newAssignee" :items="assignCandidates ?? []" item-title="name" item-value="id" label="الموظف *" placeholder="ابحث بالاسم" :error-messages="Object.values(stageErrors)[0]" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="reassignOpen = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :loading="stageBusy" :disabled="!newAssignee" @click="reassign">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="dialog" max-width="520">
      <VCard :title="editId ? 'تعديل خامة' : 'إضافة خامة'">
        <VCardText class="d-flex flex-column gap-3">
          <MaterialPicker v-model:warehouse-id="form.warehouse_id" :options="stockItems" :warehouses="warehouses" :warehouse-error="errors.warehouse_id" :name="form.name" :unit="form.unit" :error="errors.name" @select="pickStock" />
          <AppTextField v-model="form.spec" label="المواصفات (اختياري)" placeholder="اللون، المقاس، الماركة" :error-messages="errors.spec" />
          <div class="d-flex gap-3">
            <AppTextField v-model="form.unit" label="الوحدة *" :readonly="!!stock?.unit" :error-messages="errors.unit" />
            <AppTextField v-model="form.quantity" type="number" label="الكمية المطلوبة *" :error-messages="errors.quantity" />
          </div>
          <div v-if="form.name" class="d-flex flex-wrap align-center gap-3 text-body-2" role="status">
            <VChip :color="AVAIL[formStatus].color" size="small">{{ AVAIL[formStatus].label }}</VChip>
            <span>المتاح: {{ availQty }}</span>
            <span>الناقص: {{ missingQty }}</span>
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="dialog = false">إلغاء</VBtn>
          <VBtn color="primary" variant="flat" :loading="busy" @click="save">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.review-hero__facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
  gap: 0.75rem 1.5rem;
  margin: 0;
}

.review-hero__facts dt {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  color: rgba(var(--v-theme-on-surface), 0.65);
  font-size: 0.75rem;
}

.review-hero__facts dd {
  margin: 0.25rem 0 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.review-hero__tel {
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.review-hero__back {
  margin-block-end: 0.25rem;
  margin-inline-start: -0.625rem;
}

/* العنوان والأزرار على صف واحد، محاذاة لأسفل */
.review-hero :deep(.app-page-header__inner) {
  align-items: flex-end;
}

.review-hero::after {
  display: none;
}

/* زر الاستيراد مكوّن متعدد الجذور فلا يقبل color من الخارج */
.review-hero :deep(.app-page-header__actions .v-btn--variant-tonal) {
  color: #fff !important; /* يغلب .text-primary */
}
</style>
