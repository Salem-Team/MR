<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDisplay } from 'vuetify'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'

interface Lead {
  id: number
  name: string
  email: string | null
  phone: string
  message: string | null
  source_url: string | null
  created_at: string
  article: { id: number; title: string; slug: string } | null
}

interface PaginatedLeads {
  data: Lead[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  links?: Array<{ url: string | null; label: string; active: boolean }>
}

const props = defineProps<{
  leads: PaginatedLeads
  articles: Array<{ id: number; title: string }>
  stats: { total: number; today: number; week: number }
  filters: { search?: string; article_id?: string }
}>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const { width } = useDisplay()
const { showConfirmDelete } = useDialog()

const isMobile = computed(() => width.value < 920)
const deletingLeadId = ref<number | null>(null)

/** يطابق عنوان القسم في السايدبار (HandleInertiaRequests → blog_section). */
const sectionDisplay = computed(() => {
  const s = (page.props as { blog_section?: { section_label?: string } }).blog_section?.section_label
  const t = (s && String(s).trim()) || ''
  return t || 'مقالات الموقع'
})

/** عنوان عمود المحتوى المرتبط — يتبع اسم القسم (مثلاً «الأسعار» بدل «المقال» الثابت). */
const contentColumnLabel = computed(() => `من ${sectionDisplay.value}`)

const list     = computed(() => props.leads?.data ?? [])
const lastPage = computed(() => props.leads?.last_page ?? 1)

const search     = ref(props.filters?.search ?? '')
const articleId  = ref(props.filters?.article_id ?? '')

const showFilters = ref(true)

const hasFilters = computed(() => !!(search.value || articleId.value))

function applyFilters() {
  router.get(ROUTES.SITE_ARTICLE_LEADS, {
    search: search.value || undefined,
    article_id: articleId.value || undefined,
  }, { preserveState: true, replace: true })
}

function clearFilters() {
  search.value = ''
  articleId.value = ''
  router.get(ROUTES.SITE_ARTICLE_LEADS, {}, { preserveState: false })
}

function visitPage(url: string | null) {
  if (url) router.visit(url, { preserveState: true })
}

function dialLink(phone: string): string {
  return `tel:${phone.replace(/[^\d+]/g, '')}`
}

async function deleteLead(id: number) {
  if (deletingLeadId.value !== null)
    return
  const confirmed = await showConfirmDelete('هل تريد حذف هذا السجل نهائياً؟')
  if (!confirmed)
    return
  deletingLeadId.value = id
  router.delete(`${ROUTES.SITE_ARTICLE_LEADS}/${id}`, {
    preserveScroll: true,
    onFinish: () => {
      deletingLeadId.value = null
    },
  })
}

function exportCsv() {
  const rows = list.value.map(l => [
    l.name,
    l.phone,
    l.email ?? '',
    l.article?.title ?? '',
    l.message ?? '',
    new Date(l.created_at).toLocaleDateString('ar-EG'),
  ])
  const header = ['الاسم', 'الهاتف', 'البريد', `من ${sectionDisplay.value}`, 'الرسالة', 'التاريخ']
  const csv = [header, ...rows].map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\n')
  const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `article-leads-${Date.now()}.csv`
  link.click()
}
</script>

<template>
  <Head :title="`العملاء المحتملين — ${sectionDisplay}`" />
  <div dir="rtl" class="premium-page-container article-leads-page">
    <!-- Page Header -->
    <AppPageHeader
      variant="gradient"
      :title="`العملاء المحتملين من «${sectionDisplay}»`"
      :subtitle="`الزوار الذين سجّلوا عبر زر «سجل معانا» في ${sectionDisplay}`"
      icon="tabler-user-plus"
    >
      <template #actions>
        <VBtn
          variant="tonal"
          color="white"
          prepend-icon="tabler-download"
          min-height="44"
          @click="exportCsv"
        >
          تصدير CSV
        </VBtn>
        <Link
          :href="ROUTES.SITE_RESOURCE_ARTICLES"
          class="v-btn v-btn--variant-outlined leads-header__link"
        >
          <VIcon icon="tabler-article" start size="18" />
          {{ sectionDisplay }}
        </Link>
      </template>
    </AppPageHeader>

    <!-- Stats Cards -->
    <div class="leads-stats-scroll-wrap mb-5">
      <VRow class="leads-stats-row" dense>
        <VCol cols="12" sm="4" class="leads-stat-col">
          <VCard class="glass-card stat-card primary-gradient leads-stat-card" elevation="0">
            <VCardText class="d-flex align-center gap-4 pa-5">
              <div class="leads-stat-icon">
                <VIcon icon="tabler-users" size="24" />
              </div>
              <div>
                <div class="text-h4 font-weight-bold leads-stat-number">
                  {{ stats.total }}
                </div>
                <div class="text-caption text-medium-emphasis">إجمالي العملاء</div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="4" class="leads-stat-col">
          <VCard class="glass-card stat-card success-gradient leads-stat-card" elevation="0">
            <VCardText class="d-flex align-center gap-4 pa-5">
              <div class="leads-stat-icon">
                <VIcon icon="tabler-calendar-today" size="24" />
              </div>
              <div>
                <div class="text-h4 font-weight-bold leads-stat-number">
                  {{ stats.today }}
                </div>
                <div class="text-caption text-medium-emphasis">اليوم</div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="4" class="leads-stat-col">
          <VCard class="glass-card stat-card info-gradient leads-stat-card" elevation="0">
            <VCardText class="d-flex align-center gap-4 pa-5">
              <div class="leads-stat-icon">
                <VIcon icon="tabler-calendar-week" size="24" />
              </div>
              <div>
                <div class="text-h4 font-weight-bold leads-stat-number">
                  {{ stats.week }}
                </div>
                <div class="text-caption text-medium-emphasis">آخر 7 أيام</div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>

    <!-- Filters Card -->
    <VCard class="glass-card mb-4" elevation="0">
      <VCardItem>
        <div class="d-flex align-center justify-space-between gap-3">
          <VCardTitle class="d-flex align-center gap-2 text-body-1 font-weight-bold pa-0">
            <VIcon icon="tabler-filter" size="18" class="text-primary" />
            فلاتر البحث
            <VChip v-if="hasFilters" size="x-small" color="primary" variant="tonal" class="ms-1">
              نشط
            </VChip>
          </VCardTitle>
          <div class="d-flex align-center gap-2">
            <span class="text-caption text-medium-emphasis">{{ props.leads.total }} سجل</span>
            <VBtn
              v-if="hasFilters"
              variant="text"
              size="small"
              color="error"
              prepend-icon="tabler-x"
              min-height="36"
              @click="clearFilters"
            >
              مسح
            </VBtn>
            <VBtn
              :icon="showFilters ? 'tabler-chevron-up' : 'tabler-chevron-down'"
              variant="text"
              size="small"
              min-height="36"
              @click="showFilters = !showFilters"
            />
          </div>
        </div>
      </VCardItem>
      <VExpandTransition>
        <div v-show="showFilters">
          <VDivider />
          <VCardText>
            <div class="d-flex align-stretch gap-3 flex-wrap">
              <AppTextField
                v-model="search"
                class="leads-filter-search flex-grow-1"
                density="compact"
                prepend-inner-icon="tabler-search"
                placeholder="بحث بالاسم أو الهاتف أو البريد..."
                hide-details
                @keyup.enter="applyFilters"
              />
              <AppSelect
                v-model="articleId"
                class="leads-filter-select"
                :items="[{ title: `كل ${sectionDisplay}`, value: '' }, ...articles.map(a => ({ title: a.title, value: String(a.id) }))]"
                density="compact"
                hide-details
              />
              <VBtn
                color="primary"
                prepend-icon="tabler-filter"
                min-height="44"
                @click="applyFilters"
              >
                تصفية
              </VBtn>
            </div>
          </VCardText>
        </div>
      </VExpandTransition>
    </VCard>

    <!-- Data: Mobile Cards (< 920px) -->
    <template v-if="isMobile">
      <template v-if="list.length">
        <VCard
          v-for="lead in list"
          :key="lead.id"
          variant="outlined"
          class="mb-3 lead-mobile-card"
          elevation="0"
        >
          <VCardText>
            <div class="d-flex align-start justify-space-between gap-2 mb-2">
              <div class="min-w-0">
                <div class="text-body-1 font-weight-bold mb-0-5 text-wrap-normal">
                  {{ lead.name }}
                </div>
                <a :href="dialLink(lead.phone)" class="phone-link d-flex align-center gap-1 mt-1">
                  <VIcon icon="tabler-phone" size="13" />
                  {{ lead.phone }}
                </a>
              </div>
              <VBtn
                icon
                size="small"
                color="error"
                variant="text"
                :loading="deletingLeadId === lead.id"
                :disabled="deletingLeadId !== null"
                @click="deleteLead(lead.id)"
              >
                <VIcon icon="tabler-trash" size="16" />
              </VBtn>
            </div>
            <div v-if="lead.email" class="mb-1">
              <a :href="`mailto:${lead.email}`" class="email-link text-body-2">
                <VIcon icon="tabler-mail" size="13" class="me-1" />
                {{ lead.email }}
              </a>
            </div>
            <div v-if="lead.article" class="mb-1 text-body-2">
              <Link
                :href="`${ROUTES.SITE_RESOURCE_ARTICLES}/${lead.article.id}/edit`"
                class="article-link"
              >
                <VIcon icon="tabler-article" size="13" class="me-1" />
                {{ lead.article.title }}
              </Link>
            </div>
            <div v-if="lead.message" class="text-body-2 text-medium-emphasis lead-mobile-message mt-1">
              {{ lead.message }}
            </div>
            <div class="text-caption text-medium-emphasis mt-2">
              <VIcon icon="tabler-calendar" size="12" class="me-1" />
              {{ new Date(lead.created_at).toLocaleDateString('ar-EG') }}
            </div>
          </VCardText>
        </VCard>
      </template>
      <DsEmptyState
        v-else
        compact
        title="لا توجد سجلات"
        :description="`سيظهر هنا الزوار الذين ينقرون على زر «سجل معانا» في ${sectionDisplay}.`"
        icon="tabler-user-plus"
      />
    </template>

    <!-- Data: Desktop Table (>= 920px) -->
    <VCard v-else class="glass-card leads-data-card" elevation="0">
      <VTable class="leads-table" hover>
        <thead>
          <tr>
            <th>#</th>
            <th>الاسم</th>
            <th>الهاتف</th>
            <th>البريد</th>
            <th>{{ contentColumnLabel }}</th>
            <th>الرسالة</th>
            <th>التاريخ</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="list.length === 0">
            <td colspan="8" class="pa-0">
              <DsEmptyState
                compact
                title="لا توجد سجلات"
                :description="`سيظهر هنا الزوار الذين ينقرون على زر «سجل معانا» في ${sectionDisplay}.`"
                icon="tabler-user-plus"
              />
            </td>
          </tr>
          <tr v-for="lead in list" :key="lead.id" class="lead-row">
            <td class="text-medium-emphasis text-caption">
              {{ lead.id }}
            </td>
            <td class="font-weight-medium">
              {{ lead.name }}
            </td>
            <td>
              <a :href="dialLink(lead.phone)" class="phone-link">
                <VIcon icon="tabler-phone" size="13" class="me-1" />
                {{ lead.phone }}
              </a>
            </td>
            <td>
              <a v-if="lead.email" :href="`mailto:${lead.email}`" class="email-link">
                {{ lead.email }}
              </a>
              <span v-else class="text-medium-emphasis">—</span>
            </td>
            <td>
              <Link
                v-if="lead.article"
                :href="`${ROUTES.SITE_RESOURCE_ARTICLES}/${lead.article.id}/edit`"
                class="article-link"
              >
                {{ lead.article.title }}
              </Link>
              <span v-else class="text-medium-emphasis">—</span>
            </td>
            <td class="message-cell text-body-2">
              {{ lead.message || '—' }}
            </td>
            <td class="text-medium-emphasis text-body-2 text-nowrap">
              {{ new Date(lead.created_at).toLocaleDateString('ar-EG') }}
            </td>
            <td>
              <VBtn
                icon
                size="small"
                color="error"
                variant="text"
                title="حذف"
                min-height="36"
                :loading="deletingLeadId === lead.id"
                :disabled="deletingLeadId !== null"
                @click="deleteLead(lead.id)"
              >
                <VIcon icon="tabler-trash" size="16" />
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
      <VDivider />
      <VCardActions v-if="lastPage > 1" class="justify-center pa-4">
        <VPagination
          :model-value="props.leads.current_page"
          :length="lastPage"
          :total-visible="7"
          @update:model-value="(v: number) => visitPage(`${ROUTES.SITE_ARTICLE_LEADS}?page=${v}`)"
        />
      </VCardActions>
    </VCard>

    <!-- Mobile Pagination -->
    <VCardActions v-if="isMobile && lastPage > 1" class="justify-center pa-4">
      <VPagination
        :model-value="props.leads.current_page"
        :length="lastPage"
        :total-visible="5"
        @update:model-value="(v: number) => visitPage(`${ROUTES.SITE_ARTICLE_LEADS}?page=${v}`)"
      />
    </VCardActions>
  </div>
</template>

<style scoped lang="scss">
.article-leads-page {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  box-sizing: border-box;
}

/* Stats scroll on mobile */
.leads-stats-scroll-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  padding-bottom: 4px;
}

@media (max-width: 639px) {
  .leads-stats-row {
    flex-wrap: nowrap;
    min-width: max-content;
  }
  .leads-stat-col {
    min-width: 170px;
    flex: 0 0 auto;
  }
}

/* Stat cards */
.leads-stat-card {
  height: 100%;
  transition: transform 0.18s ease, box-shadow 0.2s ease;
  &:hover {
    transform: translateY(-2px);
  }
}

.leads-stat-icon {
  flex-shrink: 0;
  width: 52px;
  height: 52px;
  border-radius: 14px;
  background: var(--stat-icon-bg, rgba(var(--v-theme-primary), 0.12));
  display: flex;
  align-items: center;
  justify-content: center;
}
.leads-stat-icon .v-icon {
  color: var(--stat-text, rgb(var(--v-theme-primary))) !important;
}
.leads-stat-number {
  color: var(--stat-text, rgb(var(--v-theme-on-surface)));
}

/* Gradient tokens */
.primary-gradient { --stat-icon-bg: rgba(var(--v-theme-primary), 0.12); --stat-text: rgb(var(--v-theme-primary)); }
.success-gradient { --stat-icon-bg: rgba(var(--v-theme-success), 0.12); --stat-text: rgb(var(--v-theme-success)); }
.info-gradient    { --stat-icon-bg: rgba(var(--v-theme-info), 0.12); --stat-text: rgb(var(--v-theme-info)); }

/* Filter */
.leads-filter-search {
  min-width: min(100%, 240px);
}
.leads-filter-select {
  min-width: min(100%, 260px);
  max-width: 100%;
  @media (min-width: 960px) {
    width: 280px;
    max-width: 320px;
    flex-shrink: 0;
  }
}

/* Header link override for gradient AppPageHeader */
.leads-header__link {
  color: #fff !important;
  border-color: rgba(255, 255, 255, 0.45) !important;
  text-decoration: none;
  border-radius: 10px;
  padding-inline: 16px !important;
  min-height: 44px;
  display: inline-flex;
  align-items: center;
}

/* Desktop table */
.leads-data-card {
  overflow: hidden;
}

.leads-table {
  th {
    font-weight: 700;
    font-size: 0.8rem;
    letter-spacing: 0.02em;
    color: rgba(var(--v-theme-on-surface), 0.58);
    white-space: nowrap;
    background: rgba(248, 250, 252, 0.95) !important;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08) !important;
    padding-top: 14px !important;
    padding-bottom: 14px !important;
  }

  td {
    vertical-align: middle;
    padding-top: 12px !important;
    padding-bottom: 12px !important;
    font-size: 0.9rem;
  }
}

.lead-row:hover {
  background: rgba(var(--v-theme-primary), 0.03) !important;
}

/* Mobile cards */
.lead-mobile-card {
  border-radius: 14px !important;
}

.lead-mobile-message {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}

/* Links */
.phone-link {
  display: inline-flex;
  align-items: center;
  color: rgb(var(--v-theme-success));
  text-decoration: none;
  font-weight: 600;
  font-size: 0.9rem;
  &:hover { text-decoration: underline; }
}
.email-link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  &:hover { text-decoration: underline; }
}
.article-link {
  color: rgb(var(--v-theme-primary));
  font-size: 0.88rem;
  font-weight: 600;
  text-decoration: none;
  &:hover { text-decoration: underline; }
}

.message-cell {
  max-width: min(360px, 28vw);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;

  @media (max-width: 1280px) { max-width: min(280px, 40vw); }
  @media (max-width: 960px) { max-width: 200px; }
}

.text-nowrap { white-space: nowrap; }
.text-wrap-normal { overflow-wrap: break-word; word-break: normal; }
.mb-0-5 { margin-bottom: 2px; }
</style>
