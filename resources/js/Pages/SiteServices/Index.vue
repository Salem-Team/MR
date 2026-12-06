<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useCrudCan } from '@/composables/useCrudCan'

interface ServiceItem {
  id: number
  title: string
  slug: string
  description: string | null
  icon: string | null
  category: string | null
  sort_order: number
  is_active: boolean
}

const props = defineProps<{
  items: ServiceItem[]
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
  stats: { total: number; active: number; inactive: number; with_icon: number }
}>()

definePage({ meta: { layout: 'default' } })

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'site.services.create',
    edit: 'site.services.edit',
    delete: 'site.services.delete',
  },
  () => props.can,
)
</script>

<template>
  <Head title="إدارة خدمات الموقع" />
  <div dir="rtl" class="site-services-index">

    <!-- ── Page header ─────────────────────────────────────────── -->
    <VCard variant="flat" class="mb-5 services-header-card">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-3">
            <div class="header-icon-wrap">
              <VIcon icon="tabler-briefcase" size="26" color="white" />
            </div>
            <div>
              <h1 class="text-h5 font-weight-bold mb-0">
                إدارة خدمات الموقع
              </h1>
              <p class="text-body-2 mb-0" style="color:rgba(255,255,255,.82);">
                تظهر الخدمات النشطة على الموقع العام في قسم «خدماتنا»
              </p>
            </div>
          </div>
          <div class="d-flex gap-2 flex-wrap">
            <Link
              v-if="canCreate"
              href="/site/services/create"
              class="v-btn v-btn--variant-elevated v-btn--color-white v-btn--rounded-pill v-btn--size-default"
            >
              <VIcon icon="tabler-plus" start size="16" />
              إضافة خدمة
            </Link>
            <a
              href="/services"
              target="_blank"
              rel="noopener"
              class="v-btn v-btn--variant-outlined v-btn--rounded-pill v-btn--size-default"
              style="color:rgba(255,255,255,.9);border-color:rgba(255,255,255,.35);"
            >
              <VIcon icon="tabler-external-link" start size="16" />
              عرض الموقع
            </a>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- ── Stats row ──────────────────────────────────────────────── -->
    <VRow class="mb-5" dense>
      <VCol cols="6" sm="3">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--total">
            <VIcon icon="tabler-layout-grid" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2">
            {{ stats.total }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            إجمالي الخدمات
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--active">
            <VIcon icon="tabler-circle-check" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2 text-success">
            {{ stats.active }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            نشط
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--inactive">
            <VIcon icon="tabler-circle-x" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2 text-secondary">
            {{ stats.inactive }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            معطّل
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--icon">
            <VIcon icon="tabler-sparkles" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2">
            {{ stats.with_icon }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            بها أيقونة
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- ── Services table ─────────────────────────────────────────── -->
    <VCard variant="flat" class="services-main-card" elevation="0">
      <VTable class="services-table" hover>
        <thead>
          <tr>
            <th class="th-icon" />
            <th>الخدمة</th>
            <th>التصنيف</th>
            <th>الترتيب</th>
            <th>الحالة</th>
            <th class="th-actions">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!items?.length">
            <td colspan="6" class="pa-0">
              <DsEmptyState
                title="لا توجد خدمات"
                description="أضف خدماتك الأولى لتظهر في قسم «خدماتنا» على الموقع."
                icon="tabler-briefcase-off"
              >
                <Link
                  v-if="canCreate"
                  href="/site/services/create"
                  class="v-btn v-btn--color-primary"
                >
                  إضافة خدمة
                </Link>
              </DsEmptyState>
            </td>
          </tr>
          <tr v-for="item in items" :key="item.id" class="service-row">
            <td class="td-icon">
              <div class="service-icon-wrap">
                <VIcon v-if="item.icon" :icon="item.icon" size="20" color="primary" />
                <VIcon v-else icon="tabler-briefcase" size="20" color="medium-emphasis" />
              </div>
            </td>
            <td>
              <div class="font-weight-medium service-title">
                {{ item.title }}
              </div>
              <div class="text-caption text-medium-emphasis service-slug">
                /services/{{ item.slug }}
              </div>
            </td>
            <td class="text-body-2 text-medium-emphasis">
              {{ item.category || '—' }}
            </td>
            <td>
              <VChip size="x-small" color="primary" variant="tonal">
                {{ item.sort_order }}
              </VChip>
            </td>
            <td>
              <VChip
                size="small"
                :color="item.is_active ? 'success' : 'secondary'"
                variant="tonal"
                class="font-weight-medium"
              >
                {{ item.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </td>
            <td>
              <AppCrudActions
                :edit-url="`/site/services/${item.id}/edit`"
                :delete-url="`/site/services/${item.id}`"
                :can="{ edit: canEdit, delete: canDelete }"
                permission-edit="site.services.edit"
                permission-delete="site.services.delete"
                delete-confirm-message="حذف هذه الخدمة؟"
                size="small"
              />
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.site-services-index {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  box-sizing: border-box;

  @media (max-width: 1100px) { padding: 4px 14px 22px; }
  @media (max-width: 680px)  { padding: 2px 8px 18px; }
}

.services-header-card {
  border-radius: 16px !important;
  overflow: hidden;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-primary) 100%);
  box-shadow: 0 10px 32px rgba(var(--brand-secondary-rgb), 0.22);

  :deep(.text-h5) { color: #fff !important; }
}

.header-icon-wrap {
  width: 52px;
  height: 52px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.2);
  backdrop-filter: blur(6px);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.stat-card {
  border-radius: 16px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
  height: 100%;
  transition: box-shadow 0.2s, transform 0.2s;

  &:hover {
    box-shadow: 0 8px 28px rgba(15, 23, 42, 0.08);
    transform: translateY(-1px);
  }

  .stat-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;

    &--total    { background: rgba(var(--v-theme-primary), 0.12);   color: rgb(var(--v-theme-primary)); }
    &--active   { background: rgba(var(--v-theme-success), 0.12);   color: rgb(var(--v-theme-success)); }
    &--inactive { background: rgba(var(--v-theme-secondary), 0.12); color: rgb(var(--v-theme-secondary)); }
    &--icon     { background: rgba(var(--v-theme-info), 0.12);      color: rgb(var(--v-theme-info)); }
  }
}

.services-main-card {
  border-radius: 16px !important;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  overflow: hidden;
}

.services-table {
  th {
    font-weight: 700;
    white-space: nowrap;
    font-size: 0.8rem;
    letter-spacing: 0.02em;
    color: rgba(var(--v-theme-on-surface), 0.58);
    background: rgba(248, 250, 252, 0.95) !important;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08) !important;
    padding-top: 14px !important;
    padding-bottom: 14px !important;
  }
  td {
    vertical-align: middle;
    padding-top: 12px !important;
    padding-bottom: 12px !important;
  }
}

.th-icon    { width: 52px; }
.th-actions { width: 100px; }
.td-icon    { padding: 8px 12px 8px 16px; }

.service-icon-wrap {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-surface-variant), 0.4);
  display: flex;
  align-items: center;
  justify-content: center;
}

.service-title {
  max-width: 280px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.service-slug {
  font-size: 0.73rem;
  opacity: 0.7;
  direction: ltr;
  text-align: right;
}

.service-row:hover {
  background: rgba(var(--brand-primary-rgb), 0.04) !important;
}
</style>
