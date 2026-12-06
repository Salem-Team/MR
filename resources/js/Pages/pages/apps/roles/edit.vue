<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

import { computed, ref } from 'vue'
import { requiredValidator } from '@core/utils/validators'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface Permission {
  id: number
  name: string
  name_ar?: string
  slug: string
  module: string
  has_permission?: boolean
}

const props = defineProps<{
  role: {
    id: number
    name: string
    name_ar?: string | null
    slug: string
    description?: string | null
    description_ar?: string | null
    is_active: boolean
    is_system?: boolean
  }
  permissions: Record<string, Permission[]>
}>()

const refRoleForm = ref()

function initialSelectedPermissions() {
  const selected: number[] = []
  Object.values(props.permissions || {}).forEach((modulePerms) => {
    modulePerms.forEach((perm) => {
      if (perm.has_permission)
        selected.push(perm.id)
    })
  })
  return selected
}

const form = useForm({
  name: props.role.name || '',
  name_ar: props.role.name_ar || '',
  slug: props.role.slug || '',
  description: props.role.description || '',
  description_ar: props.role.description_ar || '',
  is_active: props.role.is_active ?? true,
  permissions: initialSelectedPermissions(),
})

const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
}

const permissions = computed(() => props.permissions || {})

function togglePermission(permissionId: number) {
  const index = form.permissions.indexOf(permissionId)
  if (index > -1)
    form.permissions.splice(index, 1)
  else
    form.permissions.push(permissionId)
}

function toggleModulePermissions(module: string) {
  const modulePerms = permissions.value[module] || []
  const modulePermIds = modulePerms.map(p => p.id)
  const allSelected = modulePermIds.every(id => form.permissions.includes(id))

  if (allSelected) {
    form.permissions = form.permissions.filter(id => !modulePermIds.includes(id))
  }
  else {
    modulePermIds.forEach((id) => {
      if (!form.permissions.includes(id))
        form.permissions.push(id)
    })
  }
}

function isModuleFullySelected(module: string) {
  const modulePerms = permissions.value[module] || []
  if (!modulePerms.length)
    return false
  return modulePerms.every(p => form.permissions.includes(p.id))
}

function isModulePartiallySelected(module: string) {
  const modulePerms = permissions.value[module] || []
  if (!modulePerms.length)
    return false
  const selectedCount = modulePerms.filter(p => form.permissions.includes(p.id)).length
  return selectedCount > 0 && selectedCount < modulePerms.length
}

async function submit() {
  const validationResult = await refRoleForm.value?.validate()
  if (!validationResult?.valid)
    return

  form.put(`/roles/${props.role.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="تعديل الدور" />

  <div class="roles-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="mb-6" variant="flat" elevation="0">
          <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
            <div>
              <h4 class="text-h4 mb-1">
                تعديل الدور
              </h4>
              <p class="text-body-1 mb-0 text-medium-emphasis">
                حدّث بيانات الدور وحدد الصلاحيات المناسبة.
              </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
              <VBtn variant="tonal" prepend-icon="tabler-eye" @click="router.visit(`/roles/${props.role.id}`)">
                عرض التفاصيل
              </VBtn>
              <VBtn variant="tonal" prepend-icon="tabler-arrow-right" @click="router.visit('/roles')">
                رجوع للأدوار
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardText>
            <VForm ref="refRoleForm" @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.name"
                    label="اسم الدور (إنجليزي)"
                    :rules="[requiredValidator]"
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.name_ar"
                    label="اسم الدور (عربي)"
                    :error-messages="form.errors.name_ar"
                  />
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.slug"
                    label="المعرف (Slug)"
                    :rules="[requiredValidator]"
                    :error-messages="form.errors.slug"
                  />
                </VCol>

                <VCol cols="12" md="6" class="d-flex align-center">
                  <VCheckbox v-model="form.is_active" label="نشط" />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description"
                    label="الوصف (إنجليزي)"
                    rows="2"
                    :error-messages="form.errors.description"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description_ar"
                    label="الوصف (عربي)"
                    rows="2"
                    :error-messages="form.errors.description_ar"
                  />
                </VCol>

                <VCol cols="12">
                  <VDivider class="my-4" />
                  <h5 class="text-h5 mb-4">
                    الصلاحيات
                  </h5>

                  <VExpansionPanels
                    v-if="Object.keys(permissions).length"
                    variant="accordion"
                    class="mb-4"
                  >
                    <VExpansionPanel
                      v-for="(modulePerms, module) in permissions"
                      :key="module"
                    >
                      <VExpansionPanelTitle>
                        <div class="d-flex align-center justify-space-between w-100">
                          <span class="font-weight-medium">
                            {{ moduleLabels[module] || module }}
                          </span>
                          <VChip
                            size="small"
                            :color="isModuleFullySelected(module) ? 'success' : isModulePartiallySelected(module) ? 'warning' : 'default'"
                          >
                            {{ modulePerms.filter(p => form.permissions.includes(p.id)).length }} / {{ modulePerms.length }}
                          </VChip>
                        </div>
                      </VExpansionPanelTitle>
                      <VExpansionPanelText>
                        <div class="d-flex justify-end mb-2">
                          <VBtn size="small" variant="text" @click="toggleModulePermissions(module)">
                            {{ isModuleFullySelected(module) ? 'إلغاء تحديد الكل' : 'تحديد الكل' }}
                          </VBtn>
                        </div>
                        <VList>
                          <VListItem
                            v-for="perm in modulePerms"
                            :key="perm.id"
                            @click="togglePermission(perm.id)"
                          >
                            <template #prepend>
                              <VCheckbox
                                :model-value="form.permissions.includes(perm.id)"
                                @update:model-value="togglePermission(perm.id)"
                                @click.stop
                              />
                            </template>
                            <VListItemTitle>{{ perm.name_ar || perm.name }}</VListItemTitle>
                            <VListItemSubtitle>{{ perm.slug }}</VListItemSubtitle>
                          </VListItem>
                        </VList>
                      </VExpansionPanelText>
                    </VExpansionPanel>
                  </VExpansionPanels>
                </VCol>
              </VRow>

              <div class="d-flex align-center justify-center gap-4 mt-6">
                <VBtn type="submit" :loading="form.processing">
                  تحديث
                </VBtn>
                <VBtn color="secondary" variant="tonal" @click="router.visit('/roles')">
                  إلغاء
                </VBtn>
              </div>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
