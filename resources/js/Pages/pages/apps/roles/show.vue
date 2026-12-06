<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  role: {
    id: number
    name: string
    name_ar?: string | null
    slug: string
    description?: string | null
    description_ar?: string | null
    is_system: boolean
    is_active: boolean
    users_count: number
    permissions_count: number
    users: Array<{ id: number; name: string; email: string }>
  }
  permissions: Record<string, Array<{
    id: number
    name: string
    name_ar?: string | null
    slug: string
    module: string
    has_permission: boolean
  }>>
}>()

const moduleLabels: Record<string, string> = {
  clients: 'العملاء',
  hr: 'الموارد البشرية',
  inventory: 'المخزون',
  work: 'العمل',
  finance: 'المالية',
  reports: 'التقارير',
  settings: 'الإعدادات',
}
</script>

<template>
  <Head :title="`تفاصيل الدور - ${props.role.name_ar || props.role.name}`" />

  <div class="roles-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="mb-6" variant="flat" elevation="0">
          <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
            <div>
              <h4 class="text-h4 mb-1">
                {{ props.role.name_ar || props.role.name }}
              </h4>
              <p class="text-body-1 mb-0 text-medium-emphasis">
                {{ props.role.description_ar || props.role.description || 'لا يوجد وصف' }}
              </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
              <VBtn variant="tonal" prepend-icon="tabler-pencil" @click="router.visit(`/roles/${props.role.id}/edit`)">
                تعديل
              </VBtn>
              <VBtn variant="tonal" prepend-icon="tabler-arrow-right" @click="router.visit('/roles')">
                رجوع للأدوار
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between mb-4">
              <h5 class="text-h5 mb-0">
                ملخص الدور
              </h5>
              <VChip size="small" :color="props.role.is_active ? 'success' : 'error'">
                {{ props.role.is_active ? 'نشط' : 'غير نشط' }}
              </VChip>
            </div>
            <VList density="compact">
              <VListItem>
                <VListItemTitle>المعرف</VListItemTitle>
                <VListItemSubtitle>{{ props.role.slug }}</VListItemSubtitle>
              </VListItem>
              <VListItem>
                <VListItemTitle>عدد الصلاحيات</VListItemTitle>
                <VListItemSubtitle>{{ props.role.permissions_count }}</VListItemSubtitle>
              </VListItem>
              <VListItem>
                <VListItemTitle>عدد المستخدمين</VListItemTitle>
                <VListItemSubtitle>{{ props.role.users_count }}</VListItemSubtitle>
              </VListItem>
              <VListItem>
                <VListItemTitle>نوع الدور</VListItemTitle>
                <VListItemSubtitle>{{ props.role.is_system ? 'نظامي' : 'مخصص' }}</VListItemSubtitle>
              </VListItem>
            </VList>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="8">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <h5 class="text-h5 mb-0">
              الصلاحيات
            </h5>
            <VChip size="small" variant="tonal" color="info">
              {{ props.role.permissions_count }} صلاحية
            </VChip>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VExpansionPanels variant="accordion">
              <VExpansionPanel
                v-for="(modulePerms, module) in permissions"
                :key="module"
              >
                <VExpansionPanelTitle>
                  <div class="d-flex align-center justify-space-between w-100">
                    <span class="font-weight-medium">{{ moduleLabels[module] || module }}</span>
                    <VChip size="x-small" variant="tonal">
                      {{ modulePerms.filter(p => p.has_permission).length }} / {{ modulePerms.length }}
                    </VChip>
                  </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <div class="d-flex flex-wrap gap-2">
                    <VChip
                      v-for="perm in modulePerms"
                      :key="perm.id"
                      size="small"
                      :color="perm.has_permission ? 'success' : 'default'"
                      variant="tonal"
                    >
                      {{ perm.name_ar || perm.name }}
                    </VChip>
                  </div>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <h5 class="text-h5 mb-0">
              المستخدمون المرتبطون
            </h5>
            <VChip size="small" variant="tonal" color="primary">
              {{ props.role.users_count }} مستخدم
            </VChip>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VList v-if="props.role.users.length">
              <VListItem v-for="user in props.role.users" :key="user.id">
                <VListItemTitle>{{ user.name }}</VListItemTitle>
                <VListItemSubtitle>{{ user.email }}</VListItemSubtitle>
              </VListItem>
            </VList>
            <DsEmptyState
              v-else
              compact
              title="لا يوجد مستخدمون"
              description="لم يُسند هذا الدور إلى أي مستخدم بعد — يمكن ربط المستخدمين من إدارة المستخدمين أو الأدوار."
              icon="tabler-users-minus"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
