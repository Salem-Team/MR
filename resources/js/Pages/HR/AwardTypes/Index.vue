<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { useBranding } from '@/composables/useBranding'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  awardTypes: Array<{
    id: number
    name: string
    name_ar: string | null
    description: string | null
    type: string
    default_amount: string | number | null
    icon: string | null
    color: string | null
    is_active: boolean
    appreciations_count?: number
  }>
  can?: { create?: boolean; edit?: boolean }
  embedded?: boolean
}>()

const page = usePage()
const { primaryColor } = useBranding()
const { showConfirmDelete } = useDialog()
const showMobileCards = useShowMobileCardsForNav()

const flashSuccess = computed(() => (page.props.flash as { success?: string })?.success)
const flashError = computed(() => (page.props.flash as { error?: string })?.error)

const dialogOpen = ref(false)
const editingId = ref<number | null>(null)

const emptyForm = {
  name: '',
  name_ar: '',
  description: '',
  type: 'recognition',
  default_amount: 0 as number | null,
  icon: 'tabler-heart-handshake',
  color: primaryColor.value,
  is_active: true,
}

const form = useForm({ ...emptyForm })

const existingNameSet = computed(() => {
  const set = new Set<string>()
  props.awardTypes.forEach((row) => {
    if (editingId.value && row.id === editingId.value)
      return
    const n = (row.name || '').trim().toLowerCase()
    if (n)
      set.add(`name:${n}`)
    const ar = (row.name_ar || '').trim().toLowerCase()
    if (ar)
      set.add(`name_ar:${ar}`)
  })
  return set
})

const typeMeta = {
  recognition: { title: 'تقدير / شكر', icon: 'tabler-heart-handshake', color: primaryColor.value },
  achievement: { title: 'إنجاز', icon: 'tabler-rosette-discount-check', color: '#7367F0' },
  performance: { title: 'أداء', icon: 'tabler-chart-line', color: '#0EA5E9' },
  bonus: { title: 'مكافأة مالية', icon: 'tabler-cash', color: '#16A34A' },
  incentive: { title: 'حافز', icon: 'tabler-target-arrow', color: '#10B981' },
  monetary: { title: 'نقدي', icon: 'tabler-currency-dollar', color: '#22C55E' },
  gift: { title: 'هدية', icon: 'tabler-gift', color: '#F59E0B' },
  certificate: { title: 'شهادة', icon: 'tabler-certificate', color: '#F97316' },
  trophy: { title: 'كأس / درع', icon: 'tabler-trophy', color: '#EAB308' },
} as const

const typeOptions = Object.entries(typeMeta).map(([value, meta]) => ({
  title: meta.title,
  value,
  icon: meta.icon,
  color: meta.color,
}))

const stats = computed(() => ({
  total: props.awardTypes.length,
  active: props.awardTypes.filter(a => a.is_active).length,
}))

function applyTypeAppearance(type: string) {
  const meta = (typeMeta as Record<string, { icon: string; color: string }>)[type]
  if (!meta)
    return
  form.icon = meta.icon
  form.color = meta.color
}

function typeLabel(type: string): string {
  return (typeMeta as Record<string, { title: string }>)[type]?.title ?? type
}

function openCreate() {
  editingId.value = null
  form.defaults({ ...emptyForm })
  form.reset()
  applyTypeAppearance(form.type)
  dialogOpen.value = true
}

function openEdit(row: typeof props.awardTypes[0]) {
  editingId.value = row.id
  form.defaults({
    name: row.name,
    name_ar: row.name_ar ?? '',
    description: row.description ?? '',
    type: row.type,
    default_amount: row.default_amount != null ? Number(row.default_amount) : 0,
    icon: row.icon ?? 'tabler-award',
    color: row.color ?? '#F59E0B',
    is_active: row.is_active,
  })
  form.reset()
  applyTypeAppearance(form.type)
  dialogOpen.value = true
}

function saveType() {
  const nameKey = `name:${(form.name || '').trim().toLowerCase()}`
  const nameArValue = (form.name_ar || '').trim().toLowerCase()
  const nameArKey = nameArValue ? `name_ar:${nameArValue}` : ''
  if (existingNameSet.value.has(nameKey)) {
    form.setError('name', 'هذا الاسم موجود بالفعل داخل نفس الشركة.')
    return
  }
  if (nameArKey && existingNameSet.value.has(nameArKey)) {
    form.setError('name_ar', 'الاسم العربي موجود بالفعل داخل نفس الشركة.')
    return
  }
  form.clearErrors('name', 'name_ar')

  if (editingId.value) {
    form.put(`/hr/award-types/${editingId.value}`, {
      preserveScroll: true,
      onSuccess: () => {
        dialogOpen.value = false
      },
    })
  }
  else {
    form.post('/hr/award-types', {
      preserveScroll: true,
      onSuccess: () => {
        dialogOpen.value = false
      },
    })
  }
}

async function confirmDelete(row: typeof props.awardTypes[0]) {
  const ok = await showConfirmDelete(`حذف نوع التقدير «${row.name_ar || row.name}»؟`)
  if (!ok)
    return
  router.delete(`/hr/award-types/${row.id}`, { preserveScroll: true })
}

const headers = [
  { title: 'الاسم', key: 'label', align: 'start' as const, minWidth: '200px' },
  { title: 'التصنيف', key: 'type', align: 'start' as const, minWidth: '120px' },
  { title: 'القيمة الافتراضية', key: 'default_amount', align: 'center' as const, width: '130px' },
  { title: 'الاستخدام', key: 'appreciations_count', align: 'center' as const, width: '100px' },
  { title: 'الحالة', key: 'is_active', align: 'center' as const, width: '100px' },
  { title: 'إجراءات', key: 'actions', sortable: false, align: 'end' as const, width: '160px', minWidth: '160px' },
]
</script>

<template>
  <div class="inertia-hr-page">
    <Head v-if="!embedded" title="أنواع التقدير" />

    <div class="enterprise-dashboard award-types-dashboard" dir="rtl">
      <AppPageHeader
        :variant="embedded ? undefined : 'gradient'"
        title="أنواع التقدير"
        icon="tabler-rosette"
      >
        <template #actions>
          <div class="d-flex flex-wrap gap-2 justify-end">
            <VBtn
              v-if="!embedded"
              variant="flat"
              class="glass-btn-compact"
              prepend-icon="tabler-arrow-right"
              @click="router.visit('/hr/appreciations')"
            >
              العودة للتقديرات
            </VBtn>
            <VBtn
              v-if="can?.create"
              color="primary"
              variant="flat"
              class="enterprise-btn-primary"
              prepend-icon="tabler-plus"
              @click="openCreate"
            >
              نوع جديد
            </VBtn>
          </div>
        </template>
      </AppPageHeader>

      <VAlert v-if="flashSuccess && !embedded" type="success" variant="tonal" class="mb-4" closable>
        {{ flashSuccess }}
      </VAlert>
      <VAlert v-if="flashError && !embedded" type="error" variant="tonal" class="mb-4" closable>
        {{ flashError }}
      </VAlert>

      <VRow v-if="!embedded" class="mb-5 award-types-kpi-row" dense>
        <VCol cols="12" sm="6" md="4">
          <VCard class="award-kpi-card glass-morph" elevation="0" rounded="lg">
            <VCardText class="d-flex align-center gap-3 pa-4">
              <VAvatar color="primary" variant="tonal" size="44" rounded="lg">
                <VIcon icon="tabler-category" size="22" />
              </VAvatar>
              <div>
                <div class="text-caption text-medium-emphasis">
                  إجمالي الأنواع
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ stats.total }}
                </div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="6" md="4">
          <VCard class="award-kpi-card glass-morph" elevation="0" rounded="lg">
            <VCardText class="d-flex align-center gap-3 pa-4">
              <VAvatar color="success" variant="tonal" size="44" rounded="lg">
                <VIcon icon="tabler-circle-check" size="22" />
              </VAvatar>
              <div>
                <div class="text-caption text-medium-emphasis">
                  أنواع نشطة
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ stats.active }}
                </div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VCard class="glass-morph table-card v-card--table-scroll award-types-table-card" elevation="0" rounded="lg">
        <div
          v-if="showMobileCards"
          class="ds-mobile-list-wrap pa-4 pa-sm-5 pb-5"
        >
          <template v-if="awardTypes.length">
            <VCard
              v-for="item in awardTypes"
              :key="item.id"
              variant="outlined"
              class="ds-mobile-list-card award-type-mobile-card mb-3"
              elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex align-start gap-3 mb-3">
                  <VAvatar :color="item.color || 'primary'" size="48" variant="tonal" rounded="lg">
                    <VIcon :icon="item.icon || 'tabler-award'" size="24" />
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <div class="text-body-1 font-weight-bold">
                      {{ item.name_ar || item.name }}
                    </div>
                    <div v-if="item.name_ar" class="text-caption text-medium-emphasis">
                      {{ item.name }}
                    </div>
                  </div>
                  <VChip :color="item.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
                    {{ item.is_active ? 'نشط' : 'موقوف' }}
                  </VChip>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-2">
                  <VChip size="small" variant="tonal">
                    {{ typeLabel(item.type) }}
                  </VChip>
                  <span class="text-body-2 text-medium-emphasis">
                    استخدام: {{ item.appreciations_count ?? 0 }}
                  </span>
                </div>
                <div class="text-body-2 mb-3">
                  <span class="text-medium-emphasis">قيمة افتراضية: </span>
                  {{ item.default_amount != null && Number(item.default_amount) > 0 ? Number(item.default_amount).toLocaleString('ar-EG') : '—' }}
                </div>
                <div class="ds-mobile-list-card__actions d-flex flex-wrap gap-2">
                  <VBtn
                    v-if="can?.edit"
                    size="small"
                    variant="tonal"
                    color="primary"
                    @click="openEdit(item)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="can?.edit"
                    size="small"
                    variant="text"
                    color="error"
                    :disabled="(item.appreciations_count ?? 0) > 0"
                    @click="confirmDelete(item)"
                  >
                    حذف
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد أنواع تقدير"
            description="لم تُعرَّف بعد أي أنواع تقدير. أضف نوعاً لاستخدامه عند تسجيل التقديرات والمكافآت للموظفين."
            icon="tabler-rosette"
          >
            <VBtn
              v-if="can?.create"
              color="primary"
              prepend-icon="tabler-plus"
              @click="openCreate"
            >
              إضافة نوع تقدير
            </VBtn>
          </DsEmptyState>
        </div>

        <VDataTable
          v-else
          :headers="headers"
          :items="awardTypes"
          item-value="id"
          class="enterprise-table award-types-data-table bg-transparent"
          density="comfortable"
          hover
          mobile-breakpoint="0"
        >
          <template #item.label="{ item }">
            <div class="d-flex align-center gap-2 py-1">
              <VAvatar :color="item.color || 'primary'" size="36" variant="tonal">
                <VIcon :icon="item.icon || 'tabler-award'" size="20" />
              </VAvatar>
              <div>
                <div class="font-weight-medium">
                  {{ item.name_ar || item.name }}
                </div>
                <div v-if="item.name_ar" class="text-caption text-medium-emphasis">
                  {{ item.name }}
                </div>
              </div>
            </div>
          </template>
          <template #item.type="{ item }">
            <VChip size="small" variant="tonal">
              {{ typeLabel(item.type) }}
            </VChip>
          </template>
          <template #item.default_amount="{ item }">
            {{ item.default_amount != null && Number(item.default_amount) > 0 ? Number(item.default_amount).toLocaleString('ar-EG') : '—' }}
          </template>
          <template #item.appreciations_count="{ item }">
            {{ item.appreciations_count ?? 0 }}
          </template>
          <template #item.is_active="{ item }">
            <VChip :color="item.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
              {{ item.is_active ? 'نشط' : 'موقوف' }}
            </VChip>
          </template>
          <template #item.actions="{ item }">
            <div class="d-flex gap-1 justify-end flex-wrap">
              <VBtn
                v-if="can?.edit"
                size="small"
                variant="tonal"
                @click="openEdit(item)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="can?.edit"
                size="small"
                variant="text"
                color="error"
                :disabled="(item.appreciations_count ?? 0) > 0"
                @click="confirmDelete(item)"
              >
                حذف
              </VBtn>
            </div>
          </template>
          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد أنواع تقدير"
              description="لم تُعرَّف بعد أي أنواع تقدير. أضف نوعاً لاستخدامه عند تسجيل التقديرات والمكافآت للموظفين."
              icon="tabler-rosette"
            >
              <VBtn
                v-if="can?.create"
                color="primary"
                prepend-icon="tabler-plus"
                @click="openCreate"
              >
                إضافة نوع تقدير
              </VBtn>
            </DsEmptyState>
          </template>
        </VDataTable>
      </VCard>

      <VDialog v-model="dialogOpen" max-width="560" scrollable content-class="rounded-xl">
        <VCard :title="editingId ? 'تعديل نوع التقدير' : 'نوع تقدير جديد'" rounded="xl">
          <VCardText>
            <FormFeedbackSummary
              title="يرجى مراجعة البيانات التالية:"
              :inertia-form="form"
            />
            <div class="d-flex flex-column gap-3">
              <AppTextField
                v-model="form.name_ar"
                label="الاسم بالعربي"
                density="comfortable"
                variant="outlined"
                :error-messages="form.errors.name_ar"
              />
              <AppTextField
                v-model="form.name"
                label="المعرّف بالإنجليزي (داخلي) *"
                density="comfortable"
                variant="outlined"
                required
                :error-messages="form.errors.name"
              />
              <AppSelect
                v-model="form.type"
                :items="typeOptions"
                item-title="title"
                item-value="value"
                label="التصنيف *"
                density="comfortable"
                variant="outlined"
                :error-messages="form.errors.type"
                @update:model-value="applyTypeAppearance"
              />
              <div class="d-flex align-center gap-2">
                <VAvatar :color="form.color || 'primary'" size="34" variant="tonal">
                  <VIcon :icon="form.icon || 'tabler-award'" size="18" />
                </VAvatar>
                <span class="text-body-2 text-medium-emphasis">الأيقونة واللون يتم تعيينهما تلقائياً حسب التصنيف.</span>
              </div>
              <AppTextField
                v-model.number="form.default_amount"
                type="number"
                label="قيمة افتراضية (اختياري)"
                min="0"
                step="0.01"
                density="comfortable"
                variant="outlined"
                :error-messages="form.errors.default_amount"
              />
              <AppTextarea
                v-model="form.description"
                label="وصف"
                rows="2"
                density="comfortable"
                variant="outlined"
                :error-messages="form.errors.description"
              />
              <VSwitch v-model="form.is_active" color="primary" inset label="نشط" />
            </div>
          </VCardText>
          <VCardActions class="px-6 pb-4">
            <VSpacer />
            <VBtn variant="text" @click="dialogOpen = false">
              إلغاء
            </VBtn>
            <VBtn color="primary" :loading="form.processing" @click="saveType">
              حفظ
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>
    </div>
  </div>
</template>

<style scoped lang="scss">
.award-types-dashboard {
  width: 100%;
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding-inline: clamp(0.75rem, 2.5vw, 1.5rem);
  padding-block: clamp(0.5rem, 1.5vw, 1.25rem);
}

.award-types-kpi-row .v-col {
  min-width: 0;
}

.glass-btn-compact {
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  border: 1px solid rgba(255, 255, 255, 0.22);
  backdrop-filter: blur(6px);
}

.enterprise-btn-primary {
  box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.4);
  font-weight: 700;
}

.glass-morph {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 0.94) 0%,
    rgba(var(--v-theme-surface), 0.82) 100%
  );
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), 0.35) !important;
}

.v-theme--dark .glass-morph {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 0.72) 0%,
    rgba(var(--v-theme-surface), 0.52) 100%
  );
}

.award-kpi-card {
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(var(--v-shadow-key-umbra-color), 0.1);
  }
}

.award-types-data-table {
  :deep(th) {
    font-size: 0.75rem;
    font-weight: 700;
    color: rgba(var(--v-theme-on-surface), 0.65);
    white-space: nowrap;
  }
  :deep(.v-data-table__td) {
    vertical-align: middle;
  }
}

.award-type-mobile-card {
  border-color: rgba(var(--v-border-color), 0.4) !important;
}
</style>
