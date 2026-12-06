<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppCrudActions from '@/components/AppCrudActions.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { ROUTES } from '@/routes/app-paths'

interface ArticleItem {
  id: number
  title: string
  slug: string
  status: 'draft' | 'published' | 'archived'
  published_at: string | null
  cover_image_url: string | null
  show_cta_button: boolean
  cta_button_text: string
  views_count: number
  leads_count: number
  primary_site_service: { id: number; title: string } | null
}

const props = defineProps<{
  items: ArticleItem[]
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
  stats: { total: number; published: number; draft: number; archived: number; views: number }
}>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const sectionDisplay = computed(() => {
  const s = (page.props as { blog_section?: { section_label?: string } }).blog_section?.section_label
  const t = (s && String(s).trim()) || ''
  return t || 'مقالات الموقع'
})

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'site.resource_articles.create',
    edit: 'site.resource_articles.edit',
    delete: 'site.resource_articles.delete',
  },
  () => props.can,
)

function statusColor(status: string) {
  if (status === 'published') return 'success'
  if (status === 'archived') return 'warning'
  return 'secondary'
}

function statusLabel(status: string) {
  if (status === 'published') return 'منشور'
  if (status === 'archived') return 'مؤرشف'
  return 'مسودة'
}
</script>

<template>
  <Head :title="`إدارة ${sectionDisplay}`" />
  <div dir="rtl" class="site-articles-index">
    <!-- ── Page header ──────────────────────────────────────────── -->
    <VCard variant="flat" class="mb-5 articles-header-card">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-3">
            <div class="header-icon-wrap">
              <VIcon icon="tabler-article" size="26" color="white" />
            </div>
            <div>
              <h1 class="text-h5 font-weight-bold mb-0">
                إدارة {{ sectionDisplay }}
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                تظهر المقالات المنشورة على المسار العام /resources
              </p>
            </div>
          </div>
          <div class="d-flex gap-2 flex-wrap">
            <Link
              :href="ROUTES.SITE_BLOG_SETTINGS"
              class="v-btn v-btn--variant-tonal v-btn--rounded-pill v-btn--size-default"
            >
              <VIcon icon="tabler-settings" start size="16" />
              إعدادات القسم
            </Link>
            <Link
              :href="ROUTES.SITE_ARTICLE_LEADS"
              class="v-btn v-btn--variant-tonal v-btn--color-info v-btn--rounded-pill v-btn--size-default"
            >
              <VIcon icon="tabler-users" start size="16" />
              العملاء المحتملين
            </Link>
            <Link
              v-if="canCreate"
              :href="`${ROUTES.SITE_RESOURCE_ARTICLES}/create`"
              class="v-btn v-btn--variant-elevated v-btn--color-primary v-btn--rounded-pill v-btn--size-default"
            >
              <VIcon icon="tabler-plus" start size="16" />
              إضافة مقال
            </Link>
            <Link
              href="/resources"
              class="v-btn v-btn--variant-outlined v-btn--rounded-pill v-btn--size-default"
              target="_blank"
              rel="noopener"
            >
              <VIcon icon="tabler-external-link" start size="16" />
              عرض المدونة
            </Link>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- ── Stats row ──────────────────────────────────────────────── -->
    <VRow class="mb-5" dense>
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--total">
            <VIcon icon="tabler-files" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2">
            {{ stats.total }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            إجمالي
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--published">
            <VIcon icon="tabler-circle-check" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2 text-success">
            {{ stats.published }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            منشور
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--draft">
            <VIcon icon="tabler-pencil" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2">
            {{ stats.draft }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            مسودة
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--archived">
            <VIcon icon="tabler-archive" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2 text-warning">
            {{ stats.archived }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            مؤرشف
          </div>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="2">
        <VCard variant="flat" class="stat-card text-center pa-4">
          <div class="stat-icon stat-icon--views">
            <VIcon icon="tabler-eye" size="20" />
          </div>
          <div class="stat-value text-h5 font-weight-bold mt-2">
            {{ stats.views.toLocaleString('ar-EG') }}
          </div>
          <div class="stat-label text-caption text-medium-emphasis">
            إجمالي المشاهدات
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- ── Articles table ─────────────────────────────────────────── -->
    <VCard variant="flat" class="articles-main-card" elevation="0">
      <VTable class="articles-table" hover>
        <thead>
          <tr>
            <th class="th-image" />
            <th>العنوان</th>
            <th>الحالة</th>
            <th>تاريخ النشر</th>
            <th>المشاهدات</th>
            <th>الخدمة</th>
            <th>CTA</th>
            <th>عملاء</th>
            <th class="th-actions">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!items?.length">
            <td colspan="9" class="pa-0">
              <DsEmptyState
                title="لا توجد مقالات"
                description="أنشئ مقالاتك الأولى لزيادة الزيارات من محركات البحث وجمع العملاء المحتملين."
                icon="tabler-article-off"
              >
                <Link
                  v-if="canCreate"
                  :href="`${ROUTES.SITE_RESOURCE_ARTICLES}/create`"
                  class="v-btn v-btn--color-primary"
                >
                  إضافة مقال
                </Link>
              </DsEmptyState>
            </td>
          </tr>
          <tr v-for="item in items" :key="item.id" class="article-row">
            <td class="td-image">
              <div class="article-thumb">
                <img
                  v-if="item.cover_image_url"
                  :src="item.cover_image_url"
                  :alt="item.title"
                  loading="lazy"
                  class="article-thumb__img"
                />
                <div v-else class="article-thumb__placeholder">
                  <VIcon icon="tabler-photo" size="18" color="medium-emphasis" />
                </div>
              </div>
            </td>
            <td>
              <div class="font-weight-medium article-title">
                {{ item.title }}
              </div>
              <div class="text-caption text-medium-emphasis article-slug">
                /resources/{{ item.slug }}
              </div>
            </td>
            <td>
              <VChip
                size="small"
                :color="statusColor(item.status)"
                variant="tonal"
                class="font-weight-medium"
              >
                {{ statusLabel(item.status) }}
              </VChip>
            </td>
            <td class="text-body-2 text-medium-emphasis">
              {{ item.published_at ? new Date(item.published_at).toLocaleDateString('ar-EG') : '—' }}
            </td>
            <td>
              <div class="d-flex align-center gap-1">
                <VIcon icon="tabler-eye" size="14" color="medium-emphasis" />
                <span class="text-body-2">{{ (item.views_count || 0).toLocaleString('ar-EG') }}</span>
              </div>
            </td>
            <td class="text-body-2">
              {{ item.primary_site_service?.title || '—' }}
            </td>
            <td>
              <VChip
                v-if="item.show_cta_button"
                size="x-small"
                color="primary"
                variant="tonal"
              >
                <VIcon icon="tabler-check" start size="10" />
                فعّال
              </VChip>
              <span v-else class="text-caption text-medium-emphasis">—</span>
            </td>
            <td>
              <Link
                :href="`${ROUTES.SITE_ARTICLE_LEADS}?article_id=${item.id}`"
                class="leads-badge"
              >
                <VIcon icon="tabler-user-plus" size="13" />
                {{ item.leads_count || 0 }}
              </Link>
            </td>
            <td>
              <AppCrudActions
                :edit-url="`${ROUTES.SITE_RESOURCE_ARTICLES}/${item.id}/edit`"
                :delete-url="`${ROUTES.SITE_RESOURCE_ARTICLES}/${item.id}`"
                :can="{ edit: canEdit, delete: canDelete }"
                permission-edit="site.resource_articles.edit"
                permission-delete="site.resource_articles.delete"
                delete-confirm-message="هل تريد حذف هذا المقال؟ سيتم حذف جميع العملاء المحتملين المرتبطين به."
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
.site-articles-index {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  box-sizing: border-box;

  @media (max-width: 1100px) {
    padding: 4px 14px 22px;
  }

  @media (max-width: 680px) {
    padding: 2px 8px 18px;
  }
}

.articles-header-card {
  border-radius: 16px !important;
  overflow: hidden;
  background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-primary) 100%);
  box-shadow: 0 10px 32px rgba(var(--brand-secondary-rgb), 0.22);

  :deep(.text-h5),
  :deep(.v-card-text > .d-flex > .d-flex > div h1) {
    color: #fff !important;
  }

  :deep(.text-medium-emphasis) {
    color: rgba(255, 255, 255, 0.82) !important;
  }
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

    &--total { background: rgba(var(--v-theme-primary), 0.12); color: rgb(var(--v-theme-primary)); }
    &--published { background: rgba(var(--v-theme-success), 0.12); color: rgb(var(--v-theme-success)); }
    &--draft { background: rgba(var(--v-theme-secondary), 0.12); color: rgb(var(--v-theme-secondary)); }
    &--archived { background: rgba(var(--v-theme-warning), 0.12); color: rgb(var(--v-theme-warning)); }
    &--views { background: rgba(var(--v-theme-info), 0.12); color: rgb(var(--v-theme-info)); }
  }
}

.articles-main-card {
  border-radius: 16px !important;
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  overflow: hidden;
}

.articles-table {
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

.th-image { width: 56px; }
.th-actions { width: 100px; }

.td-image { padding: 8px 12px 8px 16px; }

.article-thumb {
  width: 48px;
  height: 40px;
  border-radius: 8px;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  flex-shrink: 0;

  &__img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }

  &__placeholder {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(var(--v-theme-surface-variant), 0.5);
  }
}

.article-title {
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.article-slug {
  font-size: 0.73rem;
  opacity: 0.7;
  direction: ltr;
  text-align: right;
}

.leads-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: 20px;
  background: rgba(var(--v-theme-primary), 0.08);
  color: rgb(var(--v-theme-primary));
  font-size: 0.8rem;
  font-weight: 600;
  text-decoration: none;
  transition: background 0.2s;

  &:hover {
    background: rgba(var(--v-theme-primary), 0.16);
  }
}

.article-row:hover {
  background: rgba(var(--brand-primary-rgb), 0.04) !important;
}
</style>
