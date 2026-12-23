<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  setting: {
    reset_file_numbering_per_branch: boolean
    auto_create_project_from_contract?: boolean
  }
  canEdit: boolean
  tablesReady?: boolean
  numberingPreview?: Array<{
    branch_id: number | null
    branch_name: string
    branch_code?: string | null
    next_settlement: string
    next_project: string
  }>
  numberingYear?: number
}>()

definePage({ meta: { layout: 'default' } })

const { hasPermission } = usePermission()
const page = usePage()
const tablesReady = computed(() => props.tablesReady !== false)
const canEdit = computed(() => props.canEdit && hasPermission('settings.system.edit'))

const settingValues = () => ({
  reset_file_numbering_per_branch: Boolean(props.setting.reset_file_numbering_per_branch),
  auto_create_project_from_contract: Boolean(props.setting.auto_create_project_from_contract),
})

const form = useForm(settingValues())

function syncForm() {
  form.defaults(settingValues())
  form.reset()
}

/** Keep form aligned with server props after save / revisit (fixes sticky isDirty). */
watch(() => JSON.stringify(settingValues()), syncForm)

function save() {
  form
    .transform(data => ({
      reset_file_numbering_per_branch: Boolean(data.reset_file_numbering_per_branch),
      auto_create_project_from_contract: Boolean(data.auto_create_project_from_contract),
    }))
    .put(ROUTES.SYSTEM_SETTINGS, {
      preserveScroll: true,
      onSuccess: syncForm,
    })
}

const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)
const flashError = computed(() => (page.props.flash as { error?: string } | undefined)?.error)
const numberingPreview = computed(() => props.numberingPreview ?? [])
const numberingYear = computed(() => props.numberingYear)

const modeChip = computed(() =>
  form.reset_file_numbering_per_branch
    ? { text: 'يبدأ من الصفر لكل فرع', color: 'warning' as const, icon: 'tabler-refresh' }
    : { text: 'ترقيم موحّد عبر الفروع', color: 'success' as const, icon: 'tabler-list-numbers' },
)
</script>

<template>
  <Head title="إعدادات النظام — ترقيم المشاريع وملفات التسوية" />
  <div
    dir="rtl"
    class="system-settings-page"
  >
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(ROUTES.SYSTEM_SETTINGS)"
    >
      كل الإعدادات
    </VBtn>
    <VAlert
      v-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
      closable
    >
      {{ flashSuccess }}
    </VAlert>
    <VAlert
      v-if="flashError"
      type="error"
      variant="tonal"
      class="mb-4"
      closable
    >
      {{ flashError }}
    </VAlert>
    <VAlert
      v-if="!tablesReady"
      type="warning"
      variant="tonal"
      prominent
      class="mb-4"
    >
      <div class="text-body-2">
        <strong>جدول الإعدادات غير موجود.</strong>
        نفّذ على السيرفر:
        <code
          class="mx-1 px-1 rounded text-caption"
          style="background: rgba(var(--v-theme-on-surface), 0.08)"
        >php artisan migrate</code>
        ثم أعد تحميل الصفحة.
      </div>
    </VAlert>
    <VAlert
      v-else-if="!canEdit"
      type="info"
      variant="tonal"
      class="mb-4"
    >
      يمكنك عرض إعدادات الترقيم فقط. ليس لديك صلاحية التعديل والحفظ.
    </VAlert>

    <VCard
      variant="flat"
      class="mb-6 settings-panel settings-panel--header"
      elevation="0"
    >
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VAvatar
            color="primary"
            variant="tonal"
            size="44"
            rounded="lg"
          >
            <VIcon
              icon="tabler-settings-cog"
              size="26"
            />
          </VAvatar>
          <div>
            <h1 class="text-h5 font-weight-bold mb-1">
              إعدادات النظام
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              تحكم في سياسة ترقيم ملفات التسوية والمشاريع عند وجود أكثر من فرع
            </p>
          </div>
        </div>
        <VChip
          :color="modeChip.color"
          variant="tonal"
          size="small"
          :prepend-icon="modeChip.icon"
          class="font-weight-medium"
        >
          {{ modeChip.text }}
        </VChip>
      </VCardText>
    </VCard>

    <form @submit.prevent="save">
      <VCard
        class="mb-6 settings-panel"
        variant="flat"
      >
        <VCardTitle class="text-h6 d-flex align-center gap-2 pa-5 pb-2">
          <VAvatar
            color="info"
            variant="tonal"
            size="36"
            rounded="lg"
          >
            <VIcon
              icon="tabler-building-community"
              size="20"
            />
          </VAvatar>
          ترقيم المشاريع وملفات التسوية والفروع
        </VCardTitle>
        <VDivider class="mx-4" />
        <VCardText class="d-flex flex-column gap-5 pt-4">
          <div class="d-flex align-start justify-space-between flex-wrap gap-4">
            <div class="flex-grow-1 min-w-0">
              <div class="text-subtitle-1 font-weight-bold mb-1">
                إعادة الترقيم من الصفر مع كل فرع جديد
              </div>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند التعطيل (الافتراضي): يستمر الترقيم عبر كل الفروع لنفس السنة
                (مثال: فرع أ → 2026-0001 ثم فرع ب → 2026-0002).
                عند التفعيل: كل فرع له تسلسل مستقل يبدأ من 0001 من أول مشروع أو ملف لذلك الفرع
                (الفروع الحالية تكمل من آخر رقم لديها — لا يُعاد ضبط الأرقام القديمة).
              </p>
            </div>
            <VSwitch
              v-model="form.reset_file_numbering_per_branch"
              color="primary"
              inset
              hide-details
              density="comfortable"
              class="mt-0 flex-shrink-0"
              :disabled="!canEdit || !tablesReady || form.processing"
              :aria-label="'إعادة الترقيم من الصفر مع كل فرع جديد'"
            />
          </div>

          <VAlert
            type="info"
            variant="tonal"
            density="comfortable"
            class="mb-0"
          >
            ينطبق على ملفات التسوية (مثل 2026-0001) والمشاريع (مثل PRJ-2026-0001)
            عند ترك الرقم فارغاً للإنشاء التلقائي.
            تغيير الإعداد لا يعدّل الأرقام الحالية — يؤثر فقط على المشاريع والملفات الجديدة.
          </VAlert>

          <div
            v-if="(numberingPreview?.length ?? 0) > 0"
            class="preview-box"
          >
            <div class="text-subtitle-2 font-weight-bold mb-2">
              الرقم التالي المتوقع لسنة {{ numberingYear ?? new Date().getFullYear() }}
              <span class="text-medium-emphasis font-weight-regular">
                (حسب الإعداد المحفوظ حالياً — احفظ ثم حدّث الصفحة بعد التغيير)
              </span>
            </div>
            <div
              v-for="row in numberingPreview"
              :key="`${row.branch_id ?? 'all'}-${row.branch_name}`"
              class="d-flex flex-wrap align-center justify-space-between gap-2 py-2 preview-row"
            >
              <span class="text-body-2">
                {{ row.branch_name }}
                <span
                  v-if="row.branch_code"
                  class="text-medium-emphasis"
                > ({{ row.branch_code }})</span>
              </span>
              <div class="d-flex flex-wrap gap-2">
                <VChip
                  size="small"
                  variant="tonal"
                  color="info"
                >
                  تسوية: {{ row.next_settlement }}
                </VChip>
                <VChip
                  size="small"
                  variant="tonal"
                  color="primary"
                >
                  عمل: {{ row.next_project }}
                </VChip>
              </div>
            </div>
          </div>

          <div
            v-if="form.errors.reset_file_numbering_per_branch"
            class="text-error text-caption"
          >
            {{ form.errors.reset_file_numbering_per_branch }}
          </div>
        </VCardText>

        <VDivider class="mx-4" />
        <VCardText class="pt-4">
          <h2 class="text-h6 mb-3">
            إدارة المشاريع
          </h2>
          <div class="d-flex align-start justify-space-between flex-wrap gap-4">
            <div class="flex-grow-1 min-w-0">
              <div class="text-subtitle-1 font-weight-bold mb-1">
                فتح المشروع تلقائياً عند تفعيل عقد تنفيذ
              </div>
              <p class="text-body-2 text-medium-emphasis mb-0">
                عند التعطيل (الافتراضي): يُفتح المشروع من زر «فتح مشروع» في صفحة العقد.
                التفعيل لا يفتح مشاريع للعقود القديمة.
              </p>
            </div>
            <VSwitch
              v-model="form.auto_create_project_from_contract"
              color="primary"
              inset
              hide-details
              density="comfortable"
              class="mt-0 flex-shrink-0"
              :disabled="!canEdit || !tablesReady || form.processing"
              aria-label="فتح المشروع تلقائياً عند تفعيل عقد تنفيذ"
            />
          </div>
        </VCardText>

        <VCardActions
          v-if="canEdit"
          class="pa-5 pt-0"
        >
          <VSpacer />
          <VBtn
            type="submit"
            color="primary"
            min-height="44"
            :loading="form.processing"
            :disabled="!tablesReady || !form.isDirty"
            prepend-icon="tabler-device-floppy"
          >
            حفظ الإعدادات
          </VBtn>
        </VCardActions>
      </VCard>
    </form>
  </div>
</template>

<style scoped>
.settings-panel {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 16px;
}

.settings-panel--header {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    rgba(var(--v-theme-surface), 1) 55%
  );
}

.preview-box {
  border: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  padding: 12px 16px;
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.preview-row + .preview-row {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>
