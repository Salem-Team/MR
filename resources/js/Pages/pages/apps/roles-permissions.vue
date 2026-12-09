<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  roles?: any[]
  permissions?: any[]
  users?: any[]
}>()

const { showConfirmDelete } = useDialog()

const currentTab = ref('roles')

// Roles data
const roles = ref(props.roles || [])
const isAddRoleDialogVisible = ref(false)
const isEditRoleDialogVisible = ref(false)
const selectedRole = ref(null)

// Permissions data
const permissions = ref(props.permissions || [])
const isAddPermissionDialogVisible = ref(false)
const isEditPermissionDialogVisible = ref(false)
const selectedPermission = ref(null)
const searchPermission = ref('')

// Users data
const users = ref(props.users || [])

const modules = ['clients', 'hr', 'inventory', 'work', 'finance', 'reports', 'settings']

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
  users: 'المستخدمين',
  branches: 'الفروع',
  audit_logs: 'سجل التدقيق',
  financial_records: 'السجلات المالية',
  workflow: 'المكتب الفني',
}

function openAddRole() {
  selectedRole.value = null
  isAddRoleDialogVisible.value = true
}

function openEditRole(role: any) {
  selectedRole.value = role
  isEditRoleDialogVisible.value = true
}

function openAddPermission() {
  selectedPermission.value = null
  isAddPermissionDialogVisible.value = true
}

function openEditPermission(permission: any) {
  selectedPermission.value = permission
  isEditPermissionDialogVisible.value = true
}

async function deleteRole(roleId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الدور؟')) {
    router.delete(`/roles/${roleId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['roles'] })
      },
    })
  }
}

async function deletePermission(permissionId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الصلاحية؟')) {
    router.delete(`/permissions/${permissionId}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload({ only: ['permissions'] })
      },
    })
  }
}

const filteredPermissions = computed(() => {
  if (!searchPermission.value)
    return permissions.value
  const q = searchPermission.value.toLowerCase()
  return permissions.value.filter(p =>
    (p.name && p.name.toLowerCase().includes(q))
    || (p.name_ar && p.name_ar.includes(searchPermission.value))
    || (p.slug && p.slug.toLowerCase().includes(q))
    || (p.module && p.module.toLowerCase().includes(q)),
  )
})
</script>

<template>
  <Head title="الأدوار والصلاحيات" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VTabs
          v-model="currentTab"
          class="mb-4"
        >
          <VTab value="roles">
            الأدوار
          </VTab>
          <VTab value="permissions">
            الصلاحيات
          </VTab>
        </VTabs>

        <VWindow v-model="currentTab">
          <!-- Roles Tab -->
          <VWindowItem value="roles">
            <VCardText>
              <div class="d-flex justify-space-between align-center mb-4">
                <div>
                  <h4 class="text-h4 mb-1">
                    قائمة الأدوار
                  </h4>
                  <p class="text-body-1 mb-0">
                    الدور يوفر الوصول إلى القوائم والميزات المحددة مسبقاً بحيث يمكن للمدير الوصول إلى ما يحتاجه حسب الدور المخصص له
                  </p>
                </div>
                <VBtn
                  prepend-icon="tabler-plus"
                  @click="openAddRole"
                >
                  إضافة دور
                </VBtn>
              </div>

              <VRow>
                <VCol
                  v-for="role in roles"
                  :key="role.id"
                  cols="12"
                  sm="6"
                  lg="4"
                >
                  <VCard>
                    <VCardText>
                      <div class="d-flex justify-space-between align-center mb-4">
                        <div>
                          <h5 class="text-h5">
                            {{ role.name_ar || role.name }}
                          </h5>
                          <p class="text-body-2 text-medium-emphasis">
                            {{ role.description_ar || role.description || 'لا يوجد وصف' }}
                          </p>
                        </div>
                        <VChip
                          :color="role.is_active ? 'success' : 'error'"
                          size="small"
                        >
                          {{ role.is_active ? 'نشط' : 'غير نشط' }}
                        </VChip>
                      </div>

                      <div class="d-flex gap-2">
                        <VBtn
                          size="small"
                          variant="outlined"
                          @click="openEditRole(role)"
                        >
                          تعديل
                        </VBtn>
                        <VBtn
                          v-if="!role.is_system"
                          size="small"
                          color="error"
                          variant="outlined"
                          @click="deleteRole(role.id)"
                        >
                          حذف
                        </VBtn>
                      </div>
                    </VCardText>
                  </VCard>
                </VCol>
              </VRow>
            </VCardText>
          </VWindowItem>

          <!-- Permissions Tab -->
          <VWindowItem value="permissions">
            <VCardText>
              <div class="d-flex justify-space-between align-center mb-4">
                <div>
                  <h4 class="text-h4 mb-1">
                    قائمة الصلاحيات
                  </h4>
                  <p class="text-body-1 mb-0">
                    إدارة صلاحيات النظام وتعيينها للأدوار
                  </p>
                </div>
                <VBtn
                  prepend-icon="tabler-plus"
                  @click="openAddPermission"
                >
                  إضافة صلاحية
                </VBtn>
              </div>

              <VCard class="mb-4">
                <VCardText>
                  <AppTextField
                    v-model="searchPermission"
                    placeholder="البحث في الصلاحيات..."
                    prepend-inner-icon="tabler-search"
                    density="compact"
                  />
                </VCardText>
              </VCard>

              <VRow>
                <VCol
                  v-for="module in modules"
                  :key="module"
                  cols="12"
                >
                  <VCard>
                    <VCardTitle>
                      وحدة: {{ moduleLabels[module] || module }}
                    </VCardTitle>
                    <VCardText>
                      <VList>
                        <VListItem
                          v-for="permission in filteredPermissions.filter(p => p.module === module)"
                          :key="permission.id"
                        >
                          <VListItemTitle>
                            {{ permission.name_ar || permission.name }}
                          </VListItemTitle>
                          <VListItemSubtitle>
                            {{ permission.slug }}
                          </VListItemSubtitle>
                          <template #append>
                            <div class="d-flex gap-2">
                              <VBtn
                                icon
                                size="small"
                                variant="text"
                                @click="openEditPermission(permission)"
                              >
                                <VIcon icon="tabler-edit" />
                              </VBtn>
                              <VBtn
                                icon
                                size="small"
                                variant="text"
                                color="error"
                                @click="deletePermission(permission.id)"
                              >
                                <VIcon icon="tabler-trash" />
                              </VBtn>
                            </div>
                          </template>
                        </VListItem>
                      </VList>
                    </VCardText>
                  </VCard>
                </VCol>
              </VRow>
            </VCardText>
          </VWindowItem>
        </VWindow>
      </VCard>
    </VCol>
  </VRow>
</template>
