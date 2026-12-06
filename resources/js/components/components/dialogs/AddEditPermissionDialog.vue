<script setup lang="ts">
import { VForm } from 'vuetify/components/VForm'
import { useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { requiredValidator } from '@core/utils/validators'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface PermissionPayload {
  id?: number
  name?: string
  name_ar?: string
  slug?: string
  module?: string
  description?: string
  description_ar?: string
  is_active?: boolean
}

interface Props {
  isDialogVisible: boolean
  permission?: PermissionPayload | null
  modules?: Array<{ title: string; value: string }>
  defaultModule?: string
}

interface Emit {
  (e: 'update:isDialogVisible', value: boolean): void
}

const props = withDefaults(defineProps<Props>(), {
  permission: null,
  modules: () => [],
  defaultModule: '',
})

const emit = defineEmits<Emit>()

const refForm = ref<VForm>()

const form = useForm({
  name: '',
  name_ar: '',
  slug: '',
  module: '',
  description: '',
  description_ar: '',
  is_active: true,
})

const isEdit = computed(() => Boolean(props.permission?.id))

function resetForm() {
  form.reset()
  form.clearErrors()
  form.name = ''
  form.name_ar = ''
  form.slug = ''
  form.module = props.defaultModule || props.modules?.[0]?.value || ''
  form.description = ''
  form.description_ar = ''
  form.is_active = true
}

function onClose() {
  emit('update:isDialogVisible', false)
  resetForm()
}

async function onSubmit() {
  const validationResult = await refForm.value?.validate()
  if (!validationResult?.valid)
    return

  if (isEdit.value && props.permission?.id) {
    form.put(`/permissions/${props.permission.id}`, {
      preserveScroll: true,
      onSuccess: () => onClose(),
    })
  }
  else {
    form.post('/permissions', {
      preserveScroll: true,
      onSuccess: () => onClose(),
    })
  }
}

watch(() => props.isDialogVisible, (isVisible) => {
  if (!isVisible)
    return

  if (props.permission) {
    form.name = props.permission.name || ''
    form.name_ar = props.permission.name_ar || ''
    form.slug = props.permission.slug || ''
    form.module = props.permission.module || props.defaultModule || ''
    form.description = props.permission.description || ''
    form.description_ar = props.permission.description_ar || ''
    form.is_active = props.permission.is_active ?? true
  }
  else {
    resetForm()
  }
})

watch(() => form.name, (newName) => {
  if (!isEdit.value && newName && !form.slug) {
    form.slug = newName
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/(^-|-$)/g, '')
  }
})
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 700"
    :model-value="props.isDialogVisible"
    @update:model-value="onClose"
  >
    <DialogCloseBtn @click="onClose" />

    <VCard class="pa-2 pa-sm-8">
      <VCardText>
        <h4 class="text-h4 text-center mb-2">
          {{ isEdit ? 'تعديل الصلاحية' : 'إضافة صلاحية جديدة' }}
        </h4>
        <p class="text-body-1 text-center mb-6">
          {{ isEdit ? 'قم بتحديث بيانات الصلاحية' : 'قم بإضافة صلاحية جديدة للنظام' }}
        </p>

        <VForm ref="refForm" @submit.prevent="onSubmit">
          <FormFeedbackSummary
            title="تعذر حفظ الصلاحية:"
            :inertia-form="form"
          />
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.name"
                label="الاسم التقني (للاستخدام في النظام)"
                placeholder="مثال: View Users"
                :rules="[requiredValidator]"
                :error-messages="form.errors.name"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.name_ar"
                label="الاسم بالعربية"
                placeholder="مثال: عرض المستخدمين"
                :error-messages="form.errors.name_ar"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.slug"
                label="المعرف الفني"
                placeholder="مثال: users.view"
                :rules="[requiredValidator]"
                :error-messages="form.errors.slug"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="form.module"
                :items="props.modules"
                label="الوحدة"
                placeholder="اختر الوحدة"
                :rules="[requiredValidator]"
                :error-messages="form.errors.module"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.description"
                label="الوصف التقني (اختياري)"
                placeholder="وصف تقني للصلاحية..."
                rows="2"
                :error-messages="form.errors.description"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.description_ar"
                label="الوصف بالعربية (اختياري)"
                placeholder="وصف الصلاحية بالعربية..."
                rows="2"
                :error-messages="form.errors.description_ar"
              />
            </VCol>
          </VRow>

          <div class="d-flex align-center justify-center gap-4 mt-6">
            <VBtn type="submit" :loading="form.processing">
              {{ isEdit ? 'تحديث' : 'إضافة' }}
            </VBtn>
            <VBtn color="secondary" variant="tonal" @click="onClose">
              إلغاء
            </VBtn>
          </div>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
