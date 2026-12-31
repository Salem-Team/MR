<script lang="ts">
</script>

<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'

export interface Field {
  name: string
  label: string
  section: string | null
  help: string
  type: 'bool' | 'int' | 'decimal' | 'string' | 'select' | 'multiselect' | 'text' | 'textarea' | 'image'
  options: Array<{ value: string | number; title: string }>
  min: number | null
  max: number | null
  value: any
}

// بطاقة لكل موضوع، وزر حفظ واحد تحتها
const props = defineProps<{
  groups: Array<{ title: string; fields: Field[] }>
  url: string
  canEdit: boolean
  partial?: boolean
  grid?: boolean // الحقول القصيرة جنب بعض، والعنوان فوق الحقل
}>()

const fields = props.groups.flatMap(g => g.fields)

const form = useForm<Record<string, any>>(
  Object.fromEntries(fields.map(f => [f.name, f.type === 'multiselect' ? [...(f.value ?? [])] : f.type === 'image' ? null : f.value])),
)

function save() {
  const data = (values: Record<string, any>) => (props.partial ? { ...values, _partial: true } : values)

  return fields.some(f => f.type === 'image')
    ? form.transform(v => ({ ...data(v), _method: 'put' })).post(props.url, { preserveScroll: true, forceFormData: true }) // PHP لا يقرأ الملفات مع PUT
    : form.transform(data).put(props.url, { preserveScroll: true })
}
</script>

<template>
  <div>
    <VCard
      v-for="g in groups"
      :key="g.title"
      :title="g.title"
      class="mb-4"
    >
      <VCardText>
        <VRow>
          <VCol
            v-for="f in g.fields"
            :key="f.name"
            cols="12"
            :md="grid ? 4 : 12"
          >
            <VRow
              align="center"
              class="py-2"
            >
              <VCol
                cols="12"
                :md="grid ? 12 : 7"
              >
                <div class="font-weight-medium">
                  {{ f.label }}
                </div>
                <div class="text-body-2 text-medium-emphasis">
                  {{ f.help }}
                </div>
              </VCol>
              <VCol
                cols="12"
                :md="grid ? 12 : 5"
              >
                <VSwitch
                  v-if="f.type === 'bool'"
                  v-model="form[f.name]"
                  :disabled="!canEdit"
                  :error-messages="form.errors[f.name]"
                  hide-details="auto"
                />
                <AppSelect
                  v-else-if="f.type === 'select' || f.type === 'multiselect'"
                  v-model="form[f.name]"
                  :items="f.options"
                  :multiple="f.type === 'multiselect'"
                  :chips="f.type === 'multiselect'"
                  :disabled="!canEdit"
                  :error-messages="form.errors[f.name]"
                />
                <template v-else-if="f.type === 'image'">
                  <img
                    v-if="f.value"
                    :src="f.value"
                    :alt="f.label"
                    style="max-block-size: 80px; max-inline-size: 200px;"
                    class="d-block mb-2"
                  >
                  <AppFileInput
                    v-model="form[f.name]"
                    accept="image/png,image/jpeg,image/webp"
                    :label="f.value ? 'تغيير الصورة' : 'اختر صورة'"
                    prepend-icon=""
                    prepend-inner-icon="tabler-photo"
                    :disabled="!canEdit"
                    :error-messages="form.errors[f.name]"
                  />
                </template>
                <AppTextarea
                  v-else-if="f.type === 'textarea'"
                  v-model="form[f.name]"
                  rows="4"
                  auto-grow
                  :disabled="!canEdit"
                  :error-messages="form.errors[f.name]"
                />
                <AppTextField
                  v-else
                  v-model="form[f.name]"
                  :type="['string', 'text'].includes(f.type) ? 'text' : 'number'"
                  :min="f.min ?? undefined"
                  :max="f.max ?? undefined"
                  :step="f.type === 'decimal' ? 0.01 : 1"
                  :disabled="!canEdit"
                  :error-messages="form.errors[f.name]"
                />
              </VCol>
            </VRow>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VBtn
      v-if="canEdit"
      color="primary"
      :loading="form.processing"
      @click="save"
    >
      حفظ
    </VBtn>
  </div>
</template>
