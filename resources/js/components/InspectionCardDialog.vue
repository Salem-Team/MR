<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'
import { useDisplay } from 'vuetify'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'
import { useDialogStore } from '@/stores/dialogStore'
import { toPickerDateTime } from '@/utils/date'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'

const props = defineProps<{ clientId: number }>()

const open = ref(false)
const busy = ref(false)
const error = ref('')
const saved = ref('')
const form = ref<Record<string, string>>({})
const fee = ref('')
const canEdit = ref(false)
const errors = ref<Record<string, string[]>>({})
const bullets = ref<string[]>([])
const defaultBullets = ref('')
const snapshot = ref('')
const { smAndDown } = useDisplay()
const dialogs = useDialogStore()
const MAX_BULLETS = 7 // مساحة القائمة في صفحة البطاقة الواحدة
const base = `/leads/${props.clientId}/inspection-card`
// رابط جديد بعد كل تحميل أو حفظ، حتى لا يعرض المتصفح نسخة PDF قديمة
const version = ref(0)

// ما يحدده المهندس للزيارة أولاً، ثم البيانات المأخوذة من ملف العميل
const sections = [
  {
    title: 'المعاينة',
    icon: 'tabler-map-pin',
    fields: [
      { key: 'visit_at', label: 'موعد المعاينة', sm: 7 },
      { key: 'visit_to', label: 'إلى الساعة', sm: 5 },
      { key: 'location', label: 'مكان المعاينة', sm: 12, max: 2048, placeholder: 'اكتب العنوان أو الصق رابط الخريطة' },
    ],
  },
  {
    title: 'بيانات العميل',
    icon: 'tabler-user',
    fields: [
      { key: 'client_name', label: 'اسم العميل', sm: 7, max: 120 },
      { key: 'client_phone', label: 'رقم العميل', sm: 5, max: 40, type: 'tel' },
      { key: 'address', label: 'العنوان', sm: 7, max: 200 },
      { key: 'area', label: 'مساحة الموقع', sm: 5, max: 60, placeholder: 'مثال: 120 م²' },
    ],
  },
  {
    title: 'المهندس والتسليم',
    icon: 'tabler-user-check',
    fields: [
      { key: 'engineer_name', label: 'المهندس لمناقشة العميل', sm: 7, max: 80 },
      { key: 'engineer_phone', label: 'موبايل المهندس', sm: 5, max: 40, type: 'tel' },
      { key: 'delivery_text', label: 'موعد تسليم الباكج 2D', sm: 7, max: 80 },
      { key: 'delivery_note', label: 'ملاحظة التسليم', sm: 5, max: 80 },
    ],
  },
]

const loaded = computed(() => Object.keys(form.value).length > 0)
const payload = computed(() => ({ ...form.value, bullets: bullets.value.map(b => b.trim()).filter(Boolean).join('\n') }))
const dirty = computed(() => loaded.value && canEdit.value && JSON.stringify(payload.value) !== snapshot.value)
const missing = computed(() => sections.flatMap(s => s.fields).filter(f => !form.value[f.key]?.trim()).map(f => f.label))
const mapUrl = computed(() => /^https?:\/\//i.test(form.value.location ?? '') ? form.value.location : undefined)
const endsBeforeStart = computed(() => {
  const start = form.value.visit_at?.slice(11)

  return !!start && !!form.value.visit_to && form.value.visit_to <= start
})

async function addBullet() {
  if (bullets.value.length >= MAX_BULLETS)
    return
  bullets.value.push('')
  await nextTick()
  document.querySelector<HTMLInputElement>('.inspection-bullets li:last-child input')?.focus()
}

async function close() {
  if (busy.value)
    return
  if (dirty.value && !await dialogs.showConfirm({ title: 'تعديلات غير محفوظة', message: 'لو قفلت البطاقة هتضيع التعديلات.', confirmText: 'إغلاق بدون حفظ', cancelText: 'رجوع للبطاقة', variant: 'warning' }))
    return
  open.value = false
}

async function request(body?: Record<string, unknown>) {
  busy.value = true
  error.value = ''
  saved.value = ''
  errors.value = {}
  try {
    const res = await fetch(base, {
      method: body ? 'POST' : 'GET',
      headers: jsonInertiaFetchHeaders(),
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined,
    })
    const data = await res.json().catch(() => ({}))
    if (!res.ok) {
      errors.value = data.errors ?? {}
      error.value = Object.values<string[]>(data.errors ?? {})[0]?.[0] ?? data.message ?? 'تعذّر تنفيذ الطلب'

      return false
    }
    // الخادم يعيد التواريخ بصيغة العرض، والمنتقي يحتاج صيغته
    const { bullets: lines, ...values } = data.values
    form.value = { ...values, visit_at: toPickerDateTime(values.visit_at) }
    bullets.value = lines ? lines.split('\n') : []
    defaultBullets.value = data.default_bullets
    snapshot.value = JSON.stringify(payload.value)
    fee.value = data.fee
    canEdit.value = data.can_edit
    version.value = Date.now()

    return true
  }
  catch {
    error.value = 'تعذّر الاتصال بالخادم'

    return false
  }
  finally {
    busy.value = false
  }
}

async function show() {
  form.value = {}
  canEdit.value = false
  open.value = true
  await request()
}

async function save(generate: boolean) {
  if (!await request({ ...payload.value, generate }))
    return
  saved.value = generate ? 'تم إنشاء البطاقة وحفظها في ملفات العميل' : 'تم الحفظ'
  if (generate)
    router.reload()
}
</script>

<template>
  <div>
    <VBtn variant="tonal" color="primary" prepend-icon="tabler-clipboard-text" @click="show">
      بطاقة المعاينة
    </VBtn>
    <VDialog :model-value="open" max-width="760" scrollable :fullscreen="smAndDown" @update:model-value="close">
      <VCard>
        <VCardItem title="بطاقة المعاينة" class="py-4">
          <template #subtitle>
            تكلفة المعاينة: <strong class="text-high-emphasis">{{ loaded ? (fee || 'لم تُسجل') : '…' }}</strong>
          </template>
          <template #append>
            <VBtn icon="tabler-x" variant="text" aria-label="إغلاق" @click="close" />
          </template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <VProgressLinear v-if="busy" indeterminate class="mb-4" />
          <template v-if="loaded">
            <VAlert v-if="canEdit" :type="missing.length ? 'warning' : 'success'" variant="tonal" density="compact" class="mb-5">
              {{ missing.length ? `ناقص في البطاقة: ${missing.join('، ')}` : 'كل بيانات البطاقة مكتملة' }}
            </VAlert>
            <section v-for="section in sections" :key="section.title" class="mb-6">
              <h3 class="d-flex align-center gap-2 text-subtitle-1 font-weight-medium mb-3">
                <VIcon :icon="section.icon" size="20" color="primary" />
                {{ section.title }}
              </h3>
              <VRow class="inspection-fields">
                <VCol v-for="f in section.fields" :key="f.key" cols="12" :sm="f.sm">
                  <template v-if="f.key === 'visit_at' || f.key === 'visit_to'">
                    <AppDateTimePicker
                      v-model="form[f.key]"
                      :config="f.key === 'visit_at' ? { enableTime: true, dateFormat: 'Y-m-d H:i' } : { enableTime: true, noCalendar: true }"
                      :label="f.label"
                      :readonly="!canEdit"
                      :clearable="canEdit && f.key === 'visit_to'"
                      hide-details
                    />
                    <FormFieldInlineErrors :messages="errors[f.key]" />
                    <p v-if="f.key === 'visit_to' && endsBeforeStart" class="text-caption text-warning mb-0 mt-1" role="status">
                      وقت النهاية قبل بداية المعاينة
                    </p>
                  </template>
                  <AppTextField
                    v-else
                    v-model="form[f.key]"
                    :label="f.label"
                    :type="f.type"
                    :dir="f.type === 'tel' ? 'ltr' : undefined"
                    :placeholder="f.placeholder"
                    :maxlength="f.max"
                    :readonly="!canEdit"
                    :error-messages="errors[f.key]"
                    hide-details
                  />
                  <VBtn v-if="f.key === 'location' && mapUrl" :href="mapUrl" target="_blank" rel="noopener" size="small" variant="text" prepend-icon="tabler-external-link" class="mt-1">
                    فتح الخريطة
                  </VBtn>
                </VCol>
              </VRow>
            </section>

            <section>
              <div class="d-flex flex-wrap align-center gap-2 mb-1">
                <h3 class="d-flex align-center gap-2 text-subtitle-1 font-weight-medium">
                  <VIcon icon="tabler-list-check" size="20" color="primary" />
                  مقابل المعاينة
                </h3>
                <VSpacer />
                <VBtn v-if="canEdit && payload.bullets !== defaultBullets" size="small" variant="text" prepend-icon="tabler-restore" @click="bullets = defaultBullets.split('\n')">
                  رجوع للبنود الأساسية
                </VBtn>
              </div>
              <p v-if="canEdit" class="text-caption text-medium-emphasis mb-3">
                التعديل هنا لبطاقة هذا العميل فقط.
              </p>
              <ul class="inspection-bullets">
                <li v-for="(_, i) in bullets" :key="i" class="d-flex align-center gap-2 mb-2">
                  <VIcon icon="tabler-circle-check" size="20" color="primary" />
                  <AppTextField v-model="bullets[i]" :aria-label="`البند ${i + 1}`" maxlength="70" :readonly="!canEdit" hide-details @keydown.enter.prevent="addBullet" />
                  <VBtn v-if="canEdit" icon="tabler-trash" variant="text" color="error" :aria-label="`حذف البند ${i + 1}`" @click="bullets.splice(i, 1)" />
                </li>
              </ul>
              <FormFieldInlineErrors :messages="errors.bullets" />
              <VBtn v-if="canEdit" variant="tonal" prepend-icon="tabler-plus" :disabled="bullets.length >= MAX_BULLETS" @click="addBullet">
                إضافة بند ({{ bullets.length }} من {{ MAX_BULLETS }})
              </VBtn>
            </section>

            <p v-if="canEdit" class="text-caption text-medium-emphasis mt-5 mb-0">
              أي حقل تسيبه فاضي يرجع لقيمته الأساسية بعد الحفظ.
            </p>
          </template>
        </VCardText>
        <VDivider />
        <div class="pa-4">
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">
            {{ error }}
          </VAlert>
          <VAlert v-else-if="saved && !dirty" type="success" variant="tonal" density="compact" role="status" class="mb-3">
            {{ saved }}
          </VAlert>
          <p v-else-if="dirty" class="text-caption text-medium-emphasis mb-3" role="status">
            عندك تعديلات غير محفوظة. احفظها الأول عشان تظهر في المعاينة وملف PDF.
          </p>
          <div class="inspection-actions">
            <VBtn :href="`${base}/pdf?v=${version}`" target="_blank" rel="noopener" variant="text" prepend-icon="tabler-eye" :disabled="!loaded || dirty">
              عرض البطاقة
            </VBtn>
            <VBtn :href="`${base}/pdf?download=1&v=${version}`" variant="text" prepend-icon="tabler-download" :disabled="!loaded || dirty">
              تنزيل PDF
            </VBtn>
            <template v-if="canEdit">
              <VBtn variant="outlined" color="primary" class="ms-sm-auto" :disabled="busy || !dirty" @click="save(false)">
                حفظ
              </VBtn>
              <VBtn variant="flat" color="primary" :loading="busy" @click="save(true)">
                حفظ وإنشاء البطاقة
              </VBtn>
            </template>
          </div>
        </div>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
/* القاعدة العامة max-width: 100% على الصفوف بتسيب فراغ زيادة في ناحية واحدة */
.inspection-fields {
  max-width: none;
}

.inspection-bullets {
  padding: 0;
  list-style: none;
}

.inspection-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

@media (max-width: 599px) {
  .inspection-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }
}
</style>
