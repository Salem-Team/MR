<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { ROUTES } from '@/routes/app-paths'
import { LANDING_STATS_ICON_OPTIONS } from '@/constants/landingStatsIcons'

const props = defineProps<{
  stat: {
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
  }
}>()

definePage({ meta: { layout: 'default' } })

const form = useForm({
  icon: props.stat?.icon ?? 'tabler-chart-bar',
  value_prefix: props.stat?.value_prefix ?? '',
  value_number: props.stat?.value_number != null ? props.stat.value_number : ('' as string | number),
  value_suffix: props.stat?.value_suffix ?? '',
  value_static: props.stat?.value_static ?? '',
  title: props.stat?.title ?? '',
  description: props.stat?.description ?? '',
  sort_order: props.stat?.sort_order ?? 0,
  is_active: props.stat?.is_active ?? true,
})

const previewIcon = computed(() => form.icon || 'tabler-chart-bar')
</script>

<template>
  <Head title="تعديل بطاقة — أرقامنا تتحدث" />
  <div dir="rtl" class="stats-form-page site-admin-fill">
    <VCard variant="flat" class="mb-6 stats-panel" elevation="0">
      <VCardText>
        <div class="d-flex align-center gap-3">
          <Link :href="ROUTES.LANDING_STATS" class="v-btn v-btn--icon v-btn--variant-text">
            <VIcon icon="tabler-arrow-right" />
          </Link>
          <h1 class="text-h4 font-weight-bold">
            تعديل بطاقة إحصائية
          </h1>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="stats-form-card stats-panel" elevation="0">
      <VCardText class="pa-5 pa-md-7">
        <form
          class="d-flex flex-column gap-4"
          @submit.prevent="form.put(`${ROUTES.LANDING_STATS}/items/${props.stat.id}`)"
        >
          <FormFeedbackSummary :inertia-form="form" />
          <AppTextField
            v-model="form.title"
            label="عنوان البطاقة"
            density="comfortable"
            required
            maxlength="200"
            :error-messages="form.errors.title"
          />
          <AppTextField
            v-model="form.description"
            label="الوصف تحت العنوان (اختياري)"
            density="comfortable"
            maxlength="500"
            :error-messages="form.errors.description"
          />
          <div class="d-flex flex-column gap-2">
            <AppSelect
              v-model="form.icon"
              :items="LANDING_STATS_ICON_OPTIONS"
              label="أيقونة البطاقة (اختياري)"
              density="comfortable"
              :error-messages="form.errors.icon"
              clearable
            />
            <VChip size="small" variant="tonal" color="info" class="align-self-start">
              <VIcon :icon="previewIcon" start size="16" />
              {{ form.icon || 'افتراضي' }}
            </VChip>
          </div>
          <VDivider class="my-2" />
          <AppTextField
            v-model="form.value_static"
            label="قيمة نصية ثابتة (تتجاهل الرقم إن وُجدت)"
            density="comfortable"
            maxlength="80"
            :error-messages="form.errors.value_static"
          />
          <div class="d-flex flex-column flex-md-row gap-3">
            <AppTextField
              v-model="form.value_prefix"
              label="قبل الرقم"
              density="comfortable"
              maxlength="20"
              :error-messages="form.errors.value_prefix"
            />
            <AppTextField
              v-model="form.value_number"
              type="number"
              label="الرقم (للعدّ التصاعدي)"
              density="comfortable"
              :error-messages="form.errors.value_number"
            />
            <AppTextField
              v-model="form.value_suffix"
              label="بعد الرقم"
              density="comfortable"
              maxlength="20"
              :error-messages="form.errors.value_suffix"
            />
          </div>
          <AppTextField
            v-model.number="form.sort_order"
            type="number"
            label="ترتيب العرض"
            density="comfortable"
            min="0"
            :error-messages="form.errors.sort_order"
          />
          <VSwitch v-model="form.is_active" label="نشط" color="primary" />
          <div class="d-flex gap-2">
            <VBtn type="submit" color="primary" :loading="form.processing">
              حفظ
            </VBtn>
            <Link :href="ROUTES.LANDING_STATS" class="v-btn v-btn--variant-tonal">
              إلغاء
            </Link>
          </div>
        </form>
      </VCardText>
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
}

.stats-panel {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}

.stats-form-card {
  max-width: 720px;
}
</style>
