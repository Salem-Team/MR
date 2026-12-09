<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { VForm } from 'vuetify/components/VForm'
import { router, usePage } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface Permission {
  id: number
  name: string
  name_ar: string
  slug: string
  module: string
  has_permission?: boolean
}

interface Props {
  role?: {
    id?: number
    name?: string
    name_ar?: string
    slug?: string
    description?: string
    description_ar?: string
    is_active?: boolean
    is_system?: boolean
  }
  permissions?: Record<string, Permission[]>
  initialPermissionIds?: number[]
  cloneFromRole?: { id: number; name: string; name_ar?: string | null; slug: string } | null
  isDialogVisible: boolean
}

interface Emit {
  (e: 'update:isDialogVisible', value: boolean): void
}

const props = withDefaults(defineProps<Props>(), {
  role: undefined,
  permissions: () => ({}),
  initialPermissionIds: () => [],
  cloneFromRole: () => null,
})

const emit = defineEmits<Emit>()

const page = usePage()
const serverErrors = computed(() => {
  const e = (page.props as { errors?: Record<string, string | string[]> }).errors
  if (!e || typeof e !== 'object')
    return {} as Record<string, string>
  const out: Record<string, string> = {}
  for (const [k, v] of Object.entries(e))
    out[k] = Array.isArray(v) ? String(v[0] ?? '') : String(v ?? '')

  return out
})

/** رسائل عربية للحقول المطلوبة */
function fieldRequiredAr(value: unknown) {
  if (value === null || value === undefined || value === false)
    return 'هذا الحقل مطلوب'
  return String(value).trim().length > 0 || 'هذا الحقل مطلوب'
}

function slugFormatAr(value: unknown) {
  const s = String(value ?? '').trim()
  if (!s)
    return true
  return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s)
    || 'المعرف: أحرف إنجليزية صغيرة وأرقام وشرطات (-) فقط، بلا مسافات'
}

const refPermissionForm = ref<VForm>()
const isSubmitting = ref(false)
const isMounted = ref(true)

// Computed permissions with defensive checks
const permissions = computed(() => {
  if (!isMounted.value || !props.permissions || typeof props.permissions !== 'object')
    return {}

  return props.permissions
})

// Form data
const form = ref({
  name: '',
  name_ar: '',
  slug: '',
  description: '',
  description_ar: '',
  is_active: true,
  permissions: [] as number[],
})

// تعريف resetForm قبل أي watch يستدعيها (تجنب "Cannot access before initialization")
function resetForm() {
  form.value = {
    name: '',
    name_ar: '',
    slug: '',
    description: '',
    description_ar: '',
    is_active: true,
    permissions: [],
  }
  refPermissionForm.value?.reset()
}

// Stop watchers on unmount
let roleWatcherStop: (() => void) | null = null
let permissionsWatcherStop: (() => void) | null = null
let nameWatcherStop: (() => void) | null = null

// Initialize form when role changes (لا نستدعي resetForm من هنا لتجنب TDZ؛ نكرر منطق الإعادة داخلياً)
/** تمرير أخطاء التحقق من الخادم إلى الملخص (form-scoped يمنع خلطها مع فلاش الصفحة) */
const feedbackRef = ref<HTMLElement | null>(null)

watch(
  () => ({ open: props.isDialogVisible, keys: Object.keys(serverErrors.value) }),
  ({ open, keys }) => {
    if (!open || keys.length === 0)
      return
    nextTick(() => {
      feedbackRef.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
    })
  },
)

roleWatcherStop = watch(() => props.role, (newRole) => {
  if (!isMounted.value)
    return

  if (newRole) {
    form.value = {
      name: newRole.name || '',
      name_ar: newRole.name_ar || '',
      slug: newRole.slug || '',
      description: newRole.description || '',
      description_ar: newRole.description_ar || '',
      is_active: newRole.is_active ?? true,
      permissions: [],
    }
    if (props.permissions && typeof props.permissions === 'object') {
      const selectedPerms: number[] = []
      Object.values(props.permissions).forEach((modulePerms: any) => {
        if (Array.isArray(modulePerms)) {
          modulePerms.forEach((perm: any) => {
            if (perm && perm.id && perm.has_permission)
              selectedPerms.push(perm.id)
          })
        }
      })
      form.value.permissions = selectedPerms
    }
  }
  else {
    form.value = {
      name: '',
      name_ar: '',
      slug: '',
      description: '',
      description_ar: '',
      is_active: true,
      permissions: [],
    }
    refPermissionForm.value?.reset()
    if (props.initialPermissionIds && props.initialPermissionIds.length > 0)
      form.value.permissions = [...props.initialPermissionIds]
  }
}, { immediate: true })

// Watch permissions prop changes (edit mode)
permissionsWatcherStop = watch(permissions, (newPerms) => {
  if (!isMounted.value)
    return
  if (props.role && newPerms && typeof newPerms === 'object' && Object.keys(newPerms).length > 0) {
    const selectedPerms: number[] = []
    Object.values(newPerms).forEach((modulePerms: any) => {
      if (Array.isArray(modulePerms)) {
        modulePerms.forEach((perm: any) => {
          if (perm && perm.id && perm.has_permission)
            selectedPerms.push(perm.id)
        })
      }
    })
    if (selectedPerms.length > 0)
      form.value.permissions = selectedPerms
  }
}, { deep: true })

// When opening "add" dialog with clone data, apply initial permissions
watch(() => [props.isDialogVisible, props.initialPermissionIds] as const, ([visible, ids]) => {
  if (!isMounted.value || !visible || props.role)
    return
  if (ids && ids.length > 0)
    form.value.permissions = [...ids]
}, { deep: true })

function togglePermission(permissionId: number) {
  if (!isMounted.value || !permissionId)
    return
  const index = form.value.permissions.indexOf(permissionId)
  if (index > -1)
    form.value.permissions.splice(index, 1)
  else
    form.value.permissions.push(permissionId)
}

function toggleModulePermissions(module: string) {
  if (!isMounted.value || !permissions.value || typeof permissions.value !== 'object' || !permissions.value[module])
    return
  const modulePerms = permissions.value[module] || []
  if (!Array.isArray(modulePerms))
    return
  const modulePermIds = modulePerms.map((p: any) => p?.id).filter((id: any) => id != null)
  if (modulePermIds.length === 0)
    return

  const allSelected = modulePermIds.every((id: number) => form.value.permissions.includes(id))

  if (allSelected) {
    // Remove all module permissions
    form.value.permissions = form.value.permissions.filter((id: number) => !modulePermIds.includes(id))
  }
  else {
    // Add all module permissions
    modulePermIds.forEach((id: number) => {
      if (!form.value.permissions.includes(id))
        form.value.permissions.push(id)
    })
  }
}

function isModuleFullySelected(module: string) {
  if (!isMounted.value || !permissions.value || typeof permissions.value !== 'object' || !permissions.value[module])
    return false
  const modulePerms = permissions.value[module] || []
  if (!Array.isArray(modulePerms) || modulePerms.length === 0)
    return false
  return modulePerms.every((p: any) => p && p.id != null && form.value.permissions.includes(p.id))
}

function isModulePartiallySelected(module: string) {
  if (!isMounted.value || !permissions.value || typeof permissions.value !== 'object' || !permissions.value[module])
    return false
  const modulePerms = permissions.value[module] || []
  if (!Array.isArray(modulePerms) || modulePerms.length === 0)
    return false
  const selectedCount = modulePerms.filter((p: any) => p && p.id != null && form.value.permissions.includes(p.id)).length
  return selectedCount > 0 && selectedCount < modulePerms.length
}

async function onSubmit() {
  if (!isMounted.value)
    return

  const validationResult = await refPermissionForm.value?.validate()
  if (!validationResult || !validationResult.valid)
    return

  isSubmitting.value = true

  const url = props.role?.id ? `/roles/${props.role.id}` : '/roles'
  const formData = { ...form.value }

  const visitOpts = {
    preserveScroll: true,
    preserveState: true,
    onSuccess: (pageInertia: { props: { errors?: Record<string, unknown> } }) => {
      if (!isMounted.value)
        return
      const errs = pageInertia?.props?.errors
      if (errs && typeof errs === 'object' && Object.keys(errs).length > 0) {
        isSubmitting.value = false
        return
      }
      emit('update:isDialogVisible', false)
      resetForm()
      isSubmitting.value = false
    },
    onError: () => {
      if (!isMounted.value)
        return
      isSubmitting.value = false
    },
  }

  if (props.role?.id)
    router.put(url, formData, visitOpts)
  else
    router.post(url, formData, visitOpts)
}

function onReset() {
  if (!isMounted.value)
    return
  emit('update:isDialogVisible', false)
  resetForm()
}

function onDialogModelUpdate(open: boolean) {
  if (!open)
    onReset()
}

// Watch dialog visibility to reset on close
watch(() => props.isDialogVisible, (isVisible) => {
  if (!isVisible && isMounted.value) {
    // Reset form when dialog closes
    nextTick(() => {
      if (isMounted.value)
        resetForm()
    })
  }
})

// Generate slug from name
nameWatcherStop = watch(() => form.value.name, (newName) => {
  if (!isMounted.value)
    return

  if (!props.role?.id && newName && !form.value.slug) {
    form.value.slug = newName
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/(^-|-$)/g, '')
  }
})

// Cleanup on unmount
onBeforeUnmount(() => {
  isMounted.value = false
  if (roleWatcherStop)
    roleWatcherStop()
  if (permissionsWatcherStop)
    permissionsWatcherStop()
  if (nameWatcherStop)
    nameWatcherStop()
})

// Module labels in Arabic
const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
  calendar: 'التقويم',
  tickets: 'الشكاوي',
  qr: 'رموز QR',
  kpis: 'مؤشرات الأداء',
  users: 'المستخدمين',
  roles: 'الأدوار',
  permissions: 'الصلاحيات',
  branches: 'الفروع',
  audit_logs: 'سجل التدقيق',
  financial_records: 'السجلات المالية',
  workflow: 'المكتب الفني',
}

// Action column order and labels for permission matrix
const ACTION_COLUMNS = [
  { key: 'view', label: 'عرض' },
  { key: 'create', label: 'إنشاء' },
  { key: 'edit', label: 'تعديل' },
  { key: 'delete', label: 'حذف' },
  { key: 'approve', label: 'موافقة' },
  { key: 'export', label: 'تصدير' },
  { key: 'manage', label: 'إدارة' },
] as const

const permissionMatrix = computed(() => {
  const perms = permissions.value
  if (!perms || typeof perms !== 'object')
    return { columns: [], rows: [] }
  const columns = ACTION_COLUMNS.filter(ac =>
    Object.values(perms).some((arr: any) => Array.isArray(arr) && arr.some((p: any) => p?.action === ac.key)),
  )
  const rows = Object.entries(perms).map(([module, modulePerms]) => {
    const list = (modulePerms || []) as any[]
    const cells: Record<string, number | null> = {}
    ACTION_COLUMNS.forEach((ac) => {
      const p = list.find((x: any) => x?.action === ac.key)
      cells[ac.key] = p?.id ?? null
    })
    return { module, moduleLabel: moduleLabels[module] || module, cells }
  }).filter(r => Object.values(r.cells).some(id => id != null))
  return { columns, rows }
})

const hasPermissionInForm = (id: number) => form.value.permissions.includes(id)
</script>

<template>
  <VDialog
    :key="`dialog-${props.role?.id || 'new'}`"
    :width="$vuetify.display.smAndDown ? '100%' : 1000"
    :max-width="1000"
    :model-value="props.isDialogVisible"
    scrollable
    :persistent="isSubmitting"
    content-class="roles-dialog-content"
    :fullscreen="$vuetify.display.xs"
    @update:model-value="onDialogModelUpdate"
  >
    <DialogCloseBtn @click="onReset" />

    <VCard class="pa-sm-10 pa-4">
      <VCardText>
        <h4 class="text-h4 text-center mb-2">
          {{ props.role?.id ? 'تعديل الدور' : 'إضافة دور جديد' }}
        </h4>
        <p class="text-body-1 text-center mb-6">
          {{ props.role?.id ? 'قم بتعديل معلومات الدور والصلاحيات' : 'قم بإضافة دور جديد وتعيين الصلاحيات' }}
        </p>

        <VForm
          ref="refPermissionForm"
          @submit.prevent="onSubmit"
        >
          <div ref="feedbackRef" class="role-dialog-feedback-anchor">
            <FormFeedbackSummary
              title="لم نتمكن من حفظ الدور — راجع النقاط التالية ثم صحّح الحقول المشار إليها:"
              :local-errors="serverErrors"
              form-scoped
              :max-items="40"
              alert-class="role-dialog-feedback-alert"
            />
          </div>
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.name"
                label="اسم الدور (إنجليزي)"
                placeholder="مثال: Manager"
                :rules="[fieldRequiredAr]"
                :error-messages="serverErrors.name ? [serverErrors.name] : undefined"
              />
            </VCol>

            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.name_ar"
                label="اسم الدور (عربي)"
                placeholder="مثال: مدير"
                :rules="[fieldRequiredAr]"
                :error-messages="serverErrors.name_ar ? [serverErrors.name_ar] : undefined"
              />
            </VCol>

            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.slug"
                label="المعرف (Slug)"
                placeholder="مثال: manager"
                :rules="[fieldRequiredAr, slugFormatAr]"
                hint="يستخدم في النظام (يجب أن يكون فريداً)"
                :error-messages="serverErrors.slug ? [serverErrors.slug] : undefined"
              />
            </VCol>

            <VCol cols="12" md="6">
              <VCheckbox
                v-model="form.is_active"
                label="نشط"
              />
            </VCol>

            <VCol cols="12">
              <AppTextarea
                v-model="form.description"
                label="الوصف (إنجليزي)"
                placeholder="وصف الدور..."
                rows="2"
                :error-messages="serverErrors.description ? [serverErrors.description] : undefined"
              />
            </VCol>

            <VCol cols="12">
              <AppTextarea
                v-model="form.description_ar"
                label="الوصف (عربي)"
                placeholder="وصف الدور..."
                rows="2"
                :error-messages="serverErrors.description_ar ? [serverErrors.description_ar] : undefined"
              />
            </VCol>

            <VCol cols="12">
              <VDivider class="my-4" />
              <h5 class="text-h5 mb-4">
                الصلاحيات
              </h5>
              <VChip v-if="!props.role?.id && props.cloneFromRole" color="primary" variant="tonal" size="small" class="mb-3">
                تم تمهيد الصلاحيات من دور: {{ props.cloneFromRole.name_ar || props.cloneFromRole.name }}
              </VChip>

              <!-- Permission Matrix -->
              <div v-if="permissionMatrix.rows.length > 0 && permissionMatrix.columns.length > 0" class="permission-matrix-wrapper mb-6">
                <p class="text-body-2 text-medium-emphasis mb-3">
                  مصفوفة الصلاحيات — حدد الصلاحيات حسب الوحدة والإجراء
                </p>
                <div class="matrix-scroll">
                  <VTable density="compact" class="permission-matrix-table">
                    <thead>
                      <tr>
                        <th class="text-start font-weight-bold">
                          الوحدة
                        </th>
                        <th v-for="col in permissionMatrix.columns" :key="col.key" class="text-center font-weight-bold">
                          {{ col.label }}
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="row in permissionMatrix.rows" :key="row.module">
                        <td class="font-medium">
                          {{ row.moduleLabel }}
                        </td>
                        <td v-for="col in permissionMatrix.columns" :key="col.key" class="text-center">
                          <VCheckbox
                            v-if="row.cells[col.key]"
                            :model-value="hasPermissionInForm(row.cells[col.key]!)"
                            hide-details
                            density="compact"
                            @update:model-value="togglePermission(row.cells[col.key]!)"
                          />
                          <span v-else class="text-disabled">—</span>
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                </div>
              </div>

              <VExpansionPanels
                v-if="isMounted && permissions && Object.keys(permissions).length > 0"
                variant="accordion"
                class="mb-4"
                :model-value="[]"
              >
                <VExpansionPanel
                  v-for="(modulePerms, module) in permissions"
                  :key="`module-${module}`"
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
                        {{ (modulePerms || []).filter((p: any) => p && p.id && form.permissions.includes(p.id)).length }} / {{ (modulePerms || []).length }}
                      </VChip>
                    </div>
                  </VExpansionPanelTitle>

                  <VExpansionPanelText>
                    <div class="d-flex justify-end mb-2">
                      <VBtn
                        size="small"
                        variant="text"
                        @click="toggleModulePermissions(module)"
                      >
                        {{ isModuleFullySelected(module) ? 'إلغاء تحديد الكل' : 'تحديد الكل' }}
                      </VBtn>
                    </div>

                    <VList>
                      <VListItem
                        v-for="perm in (modulePerms || [])"
                        :key="perm.id || perm.slug"
                        @click="perm.id ? togglePermission(perm.id) : null"
                      >
                        <template #prepend>
                          <VCheckbox
                            v-if="perm.id"
                            :model-value="form.permissions.includes(perm.id)"
                            @update:model-value="togglePermission(perm.id)"
                            @click.stop
                          />
                        </template>

                        <VListItemTitle>
                          {{ perm.name_ar || perm.name }}
                        </VListItemTitle>
                        <VListItemSubtitle>
                          {{ perm.slug }}
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VExpansionPanelText>
                </VExpansionPanel>
              </VExpansionPanels>
            </VCol>
          </VRow>

          <div class="d-flex align-center justify-center gap-4 mt-6">
            <VBtn
              type="submit"
              :loading="isSubmitting"
            >
              {{ props.role?.id ? 'تحديث' : 'إنشاء' }}
            </VBtn>

            <VBtn
              color="secondary"
              variant="tonal"
              @click="onReset"
            >
              إلغاء
            </VBtn>
          </div>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.role-dialog-feedback-anchor {
  scroll-margin-block-start: 12px;
}

:deep(.role-dialog-feedback-alert) {
  border-inline-start-width: 4px !important;
  box-shadow: 0 4px 20px rgba(var(--v-theme-error), 0.1);
}

.matrix-scroll {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-inline: -8px;
  padding-inline: 8px;
}
.permission-matrix-table {
  min-width: 320px;
}
.permission-matrix-table th,
.permission-matrix-table td {
  white-space: nowrap;
  padding: 6px 8px;
}
@media (max-width: 600px) {
  .permission-matrix-table th,
  .permission-matrix-table td {
    padding: 4px 6px;
    font-size: 0.8125rem;
  }
}
</style>
