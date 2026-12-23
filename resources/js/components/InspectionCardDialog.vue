<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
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
const base = `/leads/${props.clientId}/inspection-card`

const fields = [
  { key: 'client_name', label: 'اسم العميل', md: 6 },
  { key: 'client_phone', label: 'رقم العميل', md: 6 },
  { key: 'address', label: 'العنوان', md: 8 },
  { key: 'area', label: 'مساحة الموقع', md: 4 },
  { key: 'location', label: 'مكان المعاينة (عنوان أو رابط خريطة)', md: 12 },
  { key: 'visit_at', label: 'موعد المعاينة', md: 8 },
  { key: 'visit_to', label: 'إلى الساعة (مثال 14:00)', md: 4 },
  { key: 'engineer_name', label: 'اسم المهندس لمناقشة العميل', md: 6 },
  { key: 'engineer_phone', label: 'موبايل المهندس', md: 6 },
  { key: 'delivery_text', label: 'موعد تسليم الباكج 2D', md: 6 },
  { key: 'delivery_note', label: 'ملاحظة التسليم', md: 6 },
]

async function request(body?: Record<string, unknown>) {
  busy.value = true
  error.value = ''
  saved.value = ''
  try {
    const res = await fetch(base, {
      method: body ? 'POST' : 'GET',
      headers: jsonInertiaFetchHeaders(),
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined,
    })
    const data = await res.json().catch(() => ({}))
    if (!res.ok) {
      error.value = Object.values<string[]>(data.errors ?? {})[0]?.[0] ?? data.message ?? 'تعذّر تنفيذ الطلب'

      return false
    }
    // الخادم يعيد التواريخ بصيغة العرض، والمنتقي يحتاج صيغته
    form.value = { ...data.values, visit_at: toPickerDateTime(data.values.visit_at) }
    fee.value = data.fee
    canEdit.value = data.can_edit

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
  if (!await request({ ...form.value, generate }))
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
    <VDialog v-model="open" max-width="720" scrollable>
      <VCard title="بطاقة المعاينة">
        <VCardText>
          <VAlert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">
            {{ error }}
          </VAlert>
          <VAlert v-if="saved" type="success" variant="tonal" density="compact" role="status" class="mb-3">
            {{ saved }}
          </VAlert>
          <VProgressLinear v-if="busy" indeterminate class="mb-3" />
          <template v-if="Object.keys(form).length">
            <p class="text-body-2 mb-3">
              تكلفة المعاينة: <strong>{{ fee || 'لم تُسجل' }}</strong>
              <span class="text-medium-emphasis"> (تُسجل من رسوم المعاينة في المرحلة)</span>
            </p>
            <VRow dense>
              <VCol v-for="f in fields" :key="f.key" cols="12" :md="f.md">
                <AppDateTimePicker v-if="f.key === 'visit_at'" v-model="form[f.key]" :config="{ enableTime: true, dateFormat: 'Y-m-d H:i' }" :label="f.label" :readonly="!canEdit" />
                <VTextField v-else v-model="form[f.key]" :label="f.label" :readonly="!canEdit" hide-details />
              </VCol>
            </VRow>
            <p v-if="canEdit" class="text-caption text-medium-emphasis mt-2">
              الحقل الفارغ يرجع للقيمة المأخوذة من بيانات العميل.
            </p>
          </template>
        </VCardText>
        <VCardActions class="flex-wrap justify-end">
          <VBtn variant="text" @click="open = false">
            إغلاق
          </VBtn>
          <VBtn :href="`${base}/pdf`" target="_blank" rel="noopener" variant="text" prepend-icon="tabler-eye" :disabled="!Object.keys(form).length">
            معاينة
          </VBtn>
          <VBtn :href="`${base}/pdf?download=1`" variant="text" prepend-icon="tabler-download" :disabled="!Object.keys(form).length">
            تنزيل PDF
          </VBtn>
          <template v-if="canEdit">
            <VBtn variant="outlined" color="primary" :disabled="busy" @click="save(false)">
              حفظ
            </VBtn>
            <VBtn variant="flat" color="primary" :loading="busy" @click="save(true)">
              حفظ وإنشاء البطاقة
            </VBtn>
          </template>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
