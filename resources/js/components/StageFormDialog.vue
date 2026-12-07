<script setup lang="ts">
import { watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'

export type StageRow = {
  id: number
  key: string
  name: string
  name_en?: string | null
  color: string | null
  sort_order: number
  probability?: number
  expected_days?: number
  is_default: boolean
  is_active: boolean
}

const props = defineProps<{ stage: StageRow | null; stages: StageRow[]; pipelineId?: number }>()
const open = defineModel<boolean>({ default: false })

const theme = useTheme()
const form = useForm({ key: '', name: '', name_en: '', color: '', probability: 20, expected_days: 3, sort_order: 0, is_default: false, is_active: true })

// المراحل القديمة تخزن اسم لون من السمة؛ نعرضه بقيمته الست عشرية
const toHex = (color?: string | null) => !color ? '#0284C7' : color.startsWith('#') ? color : String(theme.current.value.colors[color] ?? '#0284C7')

function nextKey() {
  let n = props.stages.length + 1
  while (props.stages.some(s => s.key === `stage_${n}`))
    n++

  return `stage_${n}`
}

watch(open, (isOpen) => {
  if (!isOpen)
    return
  const s = props.stage
  form.clearErrors()
  form.key = s?.key ?? nextKey()
  form.name = s?.name ?? ''
  form.name_en = s?.name_en ?? ''
  form.color = toHex(s?.color)
  form.probability = s?.probability ?? 20
  form.expected_days = s?.expected_days ?? 3
  form.sort_order = s?.sort_order ?? Math.max(0, ...props.stages.map(x => x.sort_order)) + 1
  form.is_default = s?.is_default ?? false
  form.is_active = s?.is_active ?? true
})

function save() {
  const options = { preserveScroll: true, onSuccess: () => { open.value = false } }
  if (props.stage)
    form.transform(({ key, ...data }) => data).put(`/clients/lead-statuses/${props.stage.id}`, options)
  else
    form.transform(data => ({ ...data, pipeline_id: props.pipelineId })).post('/clients/lead-statuses', options)
}
</script>

<template>
  <VDialog
    v-model="open"
    max-width="560"
  >
    <VCard dir="rtl">
      <div class="d-flex align-start justify-space-between gap-4 pa-5">
        <div>
          <h5 class="text-h5">
            {{ stage ? 'تعديل المرحلة' : 'إضافة مرحلة' }}
          </h5>
          <p class="text-body-2 text-medium-emphasis mb-0">
            الأسماء والألوان تظهر في فلاتر الـ CRM ولوحة الكانبان وصفوف العملاء المحتملين.
          </p>
        </div>
        <VBtn
          icon="tabler-x"
          variant="outlined"
          color="secondary"
          size="small"
          aria-label="إغلاق"
          @click="open = false"
        />
      </div>
      <VDivider />
      <VForm @submit.prevent="save">
        <VCardText>
          <VRow>
            <VCol
              cols="12"
              sm="6"
            >
              <AppTextField
                v-model="form.name"
                label="الاسم (AR) *"
                maxlength="255"
                :error-messages="form.errors.name"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
            >
              <AppTextField
                v-model="form.name_en"
                label="الاسم (EN) *"
                maxlength="255"
                :error-messages="form.errors.name_en"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
            >
              <AppTextField
                v-model="form.key"
                label="المفتاح"
                dir="ltr"
                maxlength="50"
                :disabled="!!stage"
                hint="مفتاح تقني ثابت لا يتغير بعد الإنشاء."
                persistent-hint
                :error-messages="form.errors.key"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
            >
              <div class="d-flex align-end gap-2">
                <input
                  v-model="form.color"
                  type="color"
                  aria-label="اختيار اللون"
                  class="stage-swatch"
                >
                <AppTextField
                  v-model="form.color"
                  label="اللون *"
                  dir="ltr"
                  maxlength="7"
                  class="flex-grow-1"
                />
              </div>
              <div
                v-if="form.errors.color"
                class="text-error text-caption mt-1"
              >
                {{ form.errors.color }}
              </div>
            </VCol>
            <VCol
              cols="12"
              sm="6"
            >
              <AppTextField
                v-model="form.probability"
                label="الاحتمالية % *"
                type="number"
                min="0"
                max="100"
                :error-messages="form.errors.probability"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
            >
              <AppTextField
                v-model="form.expected_days"
                label="الأيام المتوقعة *"
                type="number"
                min="0"
                :error-messages="form.errors.expected_days"
              />
            </VCol>
            <template v-if="stage">
              <VCol
                cols="12"
                sm="6"
              >
                <VSwitch
                  v-model="form.is_default"
                  label="المرحلة الافتراضية للعملاء الجدد"
                  hide-details="auto"
                  :error-messages="form.errors.is_default"
                />
              </VCol>
              <VCol
                cols="12"
                sm="6"
              >
                <VSwitch
                  v-model="form.is_active"
                  label="مفعلة"
                  hide-details="auto"
                  :error-messages="form.errors.is_active"
                />
              </VCol>
            </template>
          </VRow>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn
            variant="text"
            color="secondary"
            @click="open = false"
          >
            إلغاء
          </VBtn>
          <VBtn
            type="submit"
            color="primary"
            variant="flat"
            :loading="form.processing"
          >
            حفظ المرحلة
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

<style scoped>
.stage-swatch {
  block-size: 38px;
  inline-size: 44px;
  cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  padding: 4px;
  background: transparent;
}
</style>
