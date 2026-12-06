<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { ROUTES } from '@/routes/app-paths'
import { LANDING_TRUST_ICON_OPTIONS } from '@/constants/landingStatsIcons'

interface TrustBarItem { icon: string; text: string }

const props = defineProps<{
  section: {
    is_visible: boolean
    eyebrow: string
    heading: string
    subheading: string | null
    trust_bar_items: TrustBarItem[]
  }
  stats: Array<{
    id: number
    icon: string
    value_prefix: string
    value_number: number | null
    value_suffix: string
    value_static: string | null
    title: string
    description: string | null
    sort_order: number
    is_active: boolean
  }>
  statsTablesReady?: boolean
}>()

definePage({ meta: { layout: 'default' } })

const { hasPermission } = usePermission()
const page = usePage()

const tablesReady = computed(() => props.statsTablesReady !== false)

const defaultTrust: TrustBarItem[] = [
  { icon: 'tabler-shield-check', text: 'معايير مهنية موثوقة' },
  { icon: 'tabler-certificate', text: 'فريق متخصص ومدعوم بالخبرة' },
  { icon: 'tabler-lock', text: 'سرية تامة لبيانات العملاء' },
]

const sectionForm = useForm({
  is_visible: props.section?.is_visible ?? true,
  eyebrow: props.section?.eyebrow ?? '',
  heading: props.section?.heading ?? '',
  subheading: props.section?.subheading ?? '',
  trust_bar_items: (Array.isArray(props.section?.trust_bar_items) && props.section.trust_bar_items.length > 0
    ? props.section.trust_bar_items.map(t => ({ icon: t.icon || '', text: t.text || '' }))
    : [...defaultTrust]) as TrustBarItem[],
})

const flashSuccess = () => (page.props.flash as { success?: string })?.success
const flashError = () => (page.props.flash as { error?: string })?.error

function saveSection() {
  sectionForm.put(`${ROUTES.LANDING_STATS}/section`, { preserveScroll: true })
}

function addTrustRow() {
  if (sectionForm.trust_bar_items.length >= 6)
    return
  sectionForm.trust_bar_items.push({ icon: '', text: '' })
}

function removeTrustRow(i: number) {
  if (sectionForm.trust_bar_items.length <= 1)
    return
  sectionForm.trust_bar_items.splice(i, 1)
}

function displayValue(s: { value_static: string | null; value_prefix: string; value_number: number | null; value_suffix: string }) {
  if (s.value_static)
    return s.value_static
  const n = s.value_number != null ? String(s.value_number) : '—'
  return `${s.value_prefix || ''}${n}${s.value_suffix || ''}`
}

function trustIconPreview(icon: string) {
  return icon || 'tabler-circle-dashed'
}
</script>

<template>
  <Head title="قسم أرقامنا تتحدث — اللاندينغ" />
  <div dir="rtl" class="site-admin-fill">
    <VAlert v-if="flashSuccess()" type="success" variant="tonal" class="mb-4" closable>
      {{ flashSuccess() }}
    </VAlert>
    <VAlert v-if="flashError()" type="error" variant="tonal" class="mb-4" closable>
      {{ flashError() }}
    </VAlert>
    <VAlert
      v-if="!tablesReady"
      type="warning"
      variant="tonal"
      prominent
      class="mb-4"
    >
      <div class="text-body-2">
        <strong>قاعدة البيانات غير مهيأة لهذا القسم.</strong>
        نفّذ:
        <code class="mx-1 px-1 rounded text-caption" style="background: rgba(var(--v-theme-on-surface), 0.08)">php artisan migrate</code>
        ثم (اختياري) تعبئة افتراضية:
        <code class="mx-1 px-1 rounded text-caption" style="background: rgba(var(--v-theme-on-surface), 0.08)">php artisan db:seed --class=SiteContentSeeder</code>
      </div>
    </VAlert>

    <VCard variant="flat" class="mb-6 stats-panel" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VAvatar color="primary" variant="tonal" size="44" rounded="lg">
            <VIcon icon="tabler-chart-infographic" size="26" />
          </VAvatar>
          <div>
            <h1 class="text-h5 font-weight-bold mb-1">
              قسم «أرقامنا تتحدث»
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              العنوان، البطاقات الأربع، وشريط الثقة — يظهر للزوار على الصفحة الرئيسية
            </p>
          </div>
        </div>
        <VBtn
          variant="tonal"
          color="primary"
          prepend-icon="tabler-external-link"
          min-height="44"
          href="/"
          target="_blank"
          rel="noopener"
        >
          عرض الموقع
        </VBtn>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="mb-6 stats-panel" elevation="0">
      <VCardTitle class="text-h6">
        إعدادات القسم وشريط الثقة
      </VCardTitle>
      <VCardText>
        <form class="d-flex flex-column gap-4" @submit.prevent="saveSection">
          <VSwitch
            v-model="sectionForm.is_visible"
            label="إظهار القسم بالكامل في الموقع"
            color="primary"
            inset
            :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
          />
          <AppTextField
            v-model="sectionForm.eyebrow"
            label="الشارة الصغيرة فوق العنوان (مثال: إنجازاتنا بالأرقام)"
            density="comfortable"
            maxlength="120"
            show-counter
            :error-messages="sectionForm.errors.eyebrow"
            :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
          />
          <AppTextField
            v-model="sectionForm.heading"
            label="العنوان الرئيسي"
            density="comfortable"
            maxlength="200"
            show-counter
            :error-messages="sectionForm.errors.heading"
            :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
          />
          <AppTextField
            v-model="sectionForm.subheading"
            label="الوصف تحت العنوان (اختياري)"
            density="comfortable"
            maxlength="500"
            show-counter
            :error-messages="sectionForm.errors.subheading"
            :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
          />

          <div class="text-subtitle-2 font-weight-medium mt-2">
            شريط الثقة (أسفل البطاقات)
          </div>
          <VAlert type="info" variant="tonal" density="compact" class="text-body-2">
            اختر أيقونة مناسبة من القائمة أو اتركها بدون أيقونة، ثم اكتب النص كما يظهر للزائر.
          </VAlert>
          <div
            v-for="(row, i) in sectionForm.trust_bar_items"
            :key="i"
            class="d-flex flex-column flex-md-row gap-3 align-md-end"
          >
            <div class="d-flex flex-column gap-2" style="min-width: 220px;">
              <AppSelect
                v-model="row.icon"
                :items="LANDING_TRUST_ICON_OPTIONS"
                label="أيقونة الشريط (اختياري)"
                density="comfortable"
                class="flex-md-grow-0"
                :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
                clearable
              />
              <VChip size="x-small" variant="tonal" color="info" class="align-self-start">
                <VIcon :icon="trustIconPreview(row.icon)" start size="14" />
                {{ row.icon || 'بدون أيقونة' }}
              </VChip>
            </div>
            <AppTextField
              v-model="row.text"
              label="النص"
              density="comfortable"
              class="flex-grow-1"
              maxlength="200"
              :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
            />
            <VBtn
              v-if="sectionForm.trust_bar_items.length > 1"
              variant="text"
              color="error"
              :disabled="!tablesReady || !hasPermission('landing.stats.edit')"
              @click="removeTrustRow(i)"
            >
              حذف السطر
            </VBtn>
          </div>
          <div>
            <VBtn
              variant="tonal"
              color="primary"
              :disabled="!tablesReady || !hasPermission('landing.stats.edit') || sectionForm.trust_bar_items.length >= 6"
              @click="addTrustRow"
            >
              <VIcon icon="tabler-plus" start /> إضافة سطر
            </VBtn>
          </div>
          <div v-if="sectionForm.errors.trust_bar_items" class="text-error text-body-2">
            {{ sectionForm.errors.trust_bar_items }}
          </div>

          <div>
            <VBtn
              v-if="hasPermission('landing.stats.edit')"
              type="submit"
              color="primary"
              :loading="sectionForm.processing"
              :disabled="!tablesReady"
            >
              حفظ إعدادات القسم
            </VBtn>
          </div>
        </form>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="stats-panel" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4 pb-2">
        <div class="d-flex align-center gap-3">
          <VAvatar color="primary" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-chart-bar" size="22" />
          </VAvatar>
          <span class="text-h6 font-weight-bold">بطاقات الأرقام</span>
        </div>
        <VBtn
          v-if="hasPermission('landing.stats.create')"
          color="primary"
          prepend-icon="tabler-plus"
          min-height="44"
          @click="router.visit(`${ROUTES.LANDING_STATS}/items/create`)"
        >
          إضافة بطاقة
        </VBtn>
      </VCardText>
      <VDivider />
      <div class="landing-stats-table-scroll">
        <VTable class="landing-stats-table" hover>
        <thead>
          <tr>
            <th class="text-subtitle-2">القيمة</th>
            <th class="text-subtitle-2">العنوان</th>
            <th class="text-subtitle-2">الوصف</th>
            <th class="text-subtitle-2">أيقونة</th>
            <th class="text-subtitle-2">ترتيب</th>
            <th class="text-subtitle-2">نشط</th>
            <th class="text-subtitle-2">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!props.stats?.length">
            <td colspan="7" class="pa-0">
              <DsEmptyState
                compact
                title="لا توجد بطاقات إحصائية"
                description="أضف بطاقات الأرقام التي تظهر في القسم الأزرق على الصفحة الرئيسية."
                icon="tabler-chart-infographic"
              >
                <Link
                  v-if="hasPermission('landing.stats.create')"
                  :href="`${ROUTES.LANDING_STATS}/items/create`"
                  class="v-btn v-btn--variant-elevated v-btn--color-primary"
                >
                  <VIcon icon="tabler-plus" start /> إضافة بطاقة
                </Link>              </DsEmptyState>
            </td>
          </tr>
          <tr v-for="s in props.stats" :key="s.id">
            <td class="font-weight-medium text-no-wrap">
              {{ displayValue(s) }}
            </td>
            <td>{{ s.title }}</td>
            <td class="text-medium-emphasis text-body-2">
              {{ s.description || '—' }}
            </td>
            <td>
              <VIcon v-if="s.icon" :icon="s.icon" size="22" />
              <span v-else class="text-medium-emphasis text-caption">افتراضي</span>
            </td>
            <td>{{ s.sort_order }}</td>
            <td>
              <VChip :color="s.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
                {{ s.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </td>
            <td>
              <AppCrudActions
                :edit-url="`${ROUTES.LANDING_STATS}/items/${s.id}/edit`"
                :delete-url="`${ROUTES.LANDING_STATS}/items/${s.id}`"
                permission-edit="landing.stats.edit"
                permission-delete="landing.stats.delete"
                delete-confirm-message="حذف هذه البطاقة من قسم الإحصائيات؟"
                size="small"
              />
            </td>
          </tr>
        </tbody>
        </VTable>
      </div>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.site-admin-fill {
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

.stats-panel {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  overflow: hidden;
  transition: box-shadow 0.2s ease;

  &:hover {
    box-shadow: 0 4px 24px rgba(15, 23, 42, 0.07);
  }
}

.landing-stats-table-scroll {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.landing-stats-table {
  :deep(thead tr th) {
    background: rgba(var(--v-theme-surface-variant), 0.4);
    font-size: 0.8125rem;
    font-weight: 600;
    color: rgba(var(--v-theme-on-surface), 0.7);
    padding-block: 12px;
    letter-spacing: 0.02em;
    text-transform: uppercase;
  }

  :deep(tbody tr:hover) {
    background: rgba(var(--v-theme-primary), 0.04) !important;
  }

  :deep(tbody tr td) {
    padding-block: 12px;
  }
}
</style>
