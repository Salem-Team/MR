<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  settings: { heading: string }
  partners: Array<{
    id: number
    name: string
    show_name?: boolean
    icon: string
    logo_url?: string | null
    sort_order: number
    is_active: boolean
  }>
  /** false عندما لم تُنفَّذ هجرة جداول قسم الثقة بعد */
  trustTablesReady?: boolean
}>()

definePage({ meta: { layout: 'default' } })

const { hasPermission } = usePermission()
const page = usePage()

const tablesReady = computed(() => props.trustTablesReady !== false)

const headingForm = useForm({
  heading: props.settings?.heading ?? '',
})

const flashSuccess = () => (page.props.flash as { success?: string })?.success
const flashError = () => (page.props.flash as { error?: string })?.error

function saveHeading() {
  headingForm.put('/landing/trust/heading', { preserveScroll: true })
}
</script>

<template>
  <Head title="قسم يثق بنا — اللاندينغ" />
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
        نفّذ على السيرفر أو محلياً:
        <code class="mx-1 px-1 rounded text-caption" style="background: rgba(var(--v-theme-on-surface), 0.08)">php artisan migrate</code>
        ثم أعد تحميل الصفحة. (لا حاجة لتشغيل MySQL يدوياً إذا كانت الجداول فقط غير موجودة.)
      </div>
    </VAlert>

    <VCard variant="flat" class="mb-6 trust-panel" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VIcon icon="tabler-building-community" size="28" color="primary" />
          <div>
            <h1 class="text-h4 font-weight-bold mb-1">
              قسم «يثق بنا»
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              العنوان والشعارات تحت قسم الثقة في الصفحة الرئيسية للموقع — يظهر التعديل فوراً للزوار
            </p>
          </div>
        </div>
        <Link href="/" class="v-btn v-btn--variant-tonal v-btn--rounded-pill">
          <VIcon icon="tabler-external-link" start /> عرض الموقع
        </Link>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="mb-6 trust-panel" elevation="0">
      <VCardTitle class="text-h6">
        عنوان القسم
      </VCardTitle>
      <VCardText>
        <form class="d-flex flex-column gap-3" @submit.prevent="saveHeading">
          <AppTextField
            v-model="headingForm.heading"
            label="النص الظاهر فوق الشعارات (مثال: يثق بنا شركات ومؤسسات رائدة)"
            density="comfortable"
            maxlength="500"
            show-counter
            :error-messages="headingForm.errors.heading"
            :disabled="!hasPermission('landing.trusted.edit')"
          />
          <div>
            <VBtn
              v-if="hasPermission('landing.trusted.edit')"
              type="submit"
              color="primary"
              :loading="headingForm.processing"
            >
              حفظ العنوان
            </VBtn>
          </div>
        </form>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="trust-panel" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4 pb-2">
        <span class="text-h6 font-weight-bold">الشعارات / الجهات</span>
        <Link
          v-if="hasPermission('landing.trusted.create')"
          href="/landing/trust/partners/create"
          class="v-btn v-btn--variant-elevated v-btn--color-primary v-btn--rounded-pill"
        >
          <VIcon icon="tabler-plus" start /> إضافة عنصر
        </Link>
      </VCardText>
      <VTable>
        <thead>
          <tr>
            <th>الاسم</th>
            <th>إظهار الاسم</th>
            <th>اللوجو</th>
            <th>ترتيب</th>
            <th>نشط</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!props.partners?.length">
            <td colspan="6" class="pa-0">
              <DsEmptyState
                compact
                title="لا توجد شعارات أو جهات"
                description="أضف شعارات أو أسماء جهات لتظهر في قسم «يثق بنا» على الصفحة الرئيسية."
                icon="tabler-building-community"
              >
                <Link
                  v-if="hasPermission('landing.trusted.create')"
                  href="/landing/trust/partners/create"
                  class="v-btn v-btn--variant-elevated v-btn--color-primary"
                >
                  <VIcon icon="tabler-plus" start /> إضافة عنصر
                </Link>
              </DsEmptyState>
            </td>
          </tr>
          <tr v-for="p in props.partners" :key="p.id">
            <td class="font-weight-medium">
              {{ p.name }}
            </td>
            <td>
              <VChip :color="p.show_name !== false ? 'info' : 'secondary'" size="small" variant="tonal">
                {{ p.show_name !== false ? 'ظاهر' : 'مخفي' }}
              </VChip>
            </td>
            <td>
              <div class="d-flex align-center gap-2">
                <VAvatar v-if="p.logo_url" rounded size="40" variant="tonal">
                  <VImg :src="p.logo_url" cover>
                    <template #error>
                      <VIcon icon="tabler-photo-off" size="20" />
                    </template>
                  </VImg>
                </VAvatar>
                <VIcon v-else-if="p.icon" :icon="p.icon" size="22" class="me-1" />
                <span class="text-caption text-medium-emphasis">{{ p.logo_url ? 'تم رفع لوجو' : (p.icon || '—') }}</span>
              </div>
            </td>
            <td>{{ p.sort_order }}</td>
            <td>
              <VChip :color="p.is_active ? 'success' : 'secondary'" size="small" variant="tonal">
                {{ p.is_active ? 'نشط' : 'معطّل' }}
              </VChip>
            </td>
            <td>
              <AppCrudActions
                :edit-url="`/landing/trust/partners/${p.id}/edit`"
                :delete-url="`/landing/trust/partners/${p.id}`"
                permission-edit="landing.trusted.edit"
                permission-delete="landing.trusted.delete"
                delete-confirm-message="حذف هذا العنصر من قسم الثقة؟"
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

.trust-panel {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}
</style>
