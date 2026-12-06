<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  rolesCount: number
  permissionsCount: number
}>()

const { hasPermission } = usePermission()

const cards = [
  {
    title: 'إدارة الأدوار',
    description: 'إنشاء وتعديل الأدوار وتعيين المستخدمين',
    icon: 'tabler-shield',
    to: '/roles',
    permission: 'settings.roles.view',
    color: 'primary',
  },
  {
    title: 'قائمة الصلاحيات',
    description: 'عرض وإدارة صلاحيات النظام',
    icon: 'tabler-key',
    to: '/permissions',
    permission: 'settings.permissions.view',
    color: 'secondary',
  },
  {
    title: 'مصفوفة الصلاحيات',
    description: 'ربط الصلاحيات بالأدوار (تفعيل/إلغاء)',
    icon: 'tabler-grid-dots',
    to: '/permissions/matrix',
    permission: 'settings.permissions.view',
    color: 'info',
  },
  {
    title: 'صلاحيات المستخدمين',
    description: 'تعيين صلاحيات إضافية أو إلغاؤها لكل مستخدم',
    icon: 'tabler-user-cog',
    to: '/roles',
    permission: 'settings.roles.view',
    color: 'warning',
  },
  {
    title: 'سجل التدقيق',
    description: 'عرض سجل تغييرات الصلاحيات وتسجيل الدخول',
    icon: 'tabler-file-report',
    to: '/audit-logs',
    permission: 'audit_logs.view',
    color: 'success',
  },
]

function go(to: string) {
  router.visit(to)
}
</script>

<template>
  <Head title="لوحة إدارة الصلاحيات" />
  <div class="permissions-dashboard" dir="rtl">
    <AppPageHeader
      variant="gradient"
      class="mb-6"
      title="لوحة إدارة الصلاحيات"
      subtitle="إدارة الأدوار والصلاحيات وتعيين الصلاحيات للمستخدمين من مكان واحد."
      icon="tabler-shield-lock"
    />
    <VRow>
      <VCol cols="12" sm="6" md="3">
        <VCard class="stat-card h-100" variant="outlined" elevation="0">
          <VCardText class="pa-4 text-center">
            <VIcon icon="tabler-shield" size="32" color="primary" class="mb-2" />
            <p class="text-caption text-medium-emphasis mb-0">
              عدد الأدوار
            </p>
            <p class="text-h4 font-weight-bold mb-0">
              {{ props.rolesCount }}
            </p>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="stat-card h-100" variant="outlined" elevation="0">
          <VCardText class="pa-4 text-center">
            <VIcon icon="tabler-key" size="32" color="secondary" class="mb-2" />
            <p class="text-caption text-medium-emphasis mb-0">
              عدد الصلاحيات
            </p>
            <p class="text-h4 font-weight-bold mb-0">
              {{ props.permissionsCount }}
            </p>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="6" class="d-flex align-center">
        <p class="text-body-2 text-medium-emphasis mb-0 opacity-80">
          استخدم البطاقات أدناه للانتقال إلى إدارة الأدوار، قائمة الصلاحيات، مصفوفة الربط، أو سجل التدقيق.
        </p>
      </VCol>

      <VCol
        v-for="card in cards"
        :key="card.to"
        cols="12"
        sm="6"
        lg="3"
      >
        <VCard
          v-if="hasPermission(card.permission)"
          class="action-card h-100 cursor-pointer"
          variant="outlined"
          elevation="0"
          hover
          @click="go(card.to)"
        >
          <VCardText class="pa-5">
            <div class="icon-wrap rounded-lg pa-3 mb-3" :class="[`bg-${card.color}`]">
              <VIcon :icon="card.icon" size="28" color="white" />
            </div>
            <h3 class="text-h6 font-weight-bold mb-2">
              {{ card.title }}
            </h3>
            <p class="text-body-2 text-medium-emphasis mb-0 opacity-80">
              {{ card.description }}
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.permissions-dashboard {
  padding: 0.5rem 0;
}
.stat-card,
.action-card {
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
}
.action-card:hover {
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}
.icon-wrap {
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
</style>
