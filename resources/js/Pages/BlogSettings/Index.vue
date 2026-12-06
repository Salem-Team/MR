<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDisplay } from 'vuetify'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  setting: {
    id: number
    is_visible: boolean
    section_label: string
    section_description: string | null
  }
}>()

definePage({ meta: { layout: 'default' } })

const { smAndDown, mdAndUp } = useDisplay()

const isVisible          = ref(props.setting.is_visible)
const sectionLabel       = ref(props.setting.section_label)
const sectionDescription = ref(props.setting.section_description ?? '')
const processing         = ref(false)
const errors             = ref<Record<string, string>>({})
const successMsg         = ref('')

const DEFAULT_SECTION_LABEL = 'المقالات'

/** عنوان الصفحة والعناوين المرئية — يتبع حقل العنوان أثناء التعديل. */
const settingsHeading = computed(() => {
  const name = String(sectionLabel.value ?? '').trim() || DEFAULT_SECTION_LABEL
  return `إعدادات قسم ${name}`
})

const previewBadgeText = computed(() => {
  const name = String(sectionLabel.value ?? '').trim() || DEFAULT_SECTION_LABEL
  return `قسم ${name}`
})

const visibilityChip = computed(() =>
  isVisible.value
    ? { text: 'ظاهر للزوار', color: 'success' as const, icon: 'tabler-eye' }
    : { text: 'مخفي', color: 'secondary' as const, icon: 'tabler-eye-off' },
)

function save() {
  processing.value = true
  errors.value = {}
  successMsg.value = ''

  router.put('/site/blog-settings', {
    is_visible:          isVisible.value,
    section_label:       sectionLabel.value,
    section_description: sectionDescription.value || null,
  }, {
    onError:   (e) => { errors.value = e; processing.value = false },
    onSuccess: () => { successMsg.value = 'تم حفظ الإعدادات بنجاح.'; processing.value = false },
    onFinish:  () => { processing.value = false },
  })
}
</script>

<template>
  <Head :title="settingsHeading" />
  <div dir="rtl" class="blog-settings-page">
    <!-- Hero -->
    <VCard
      rounded="xl"
      class="blog-settings-page__hero mb-4 mb-md-6 overflow-hidden"
      elevation="0"
    >
      <VCardText class="pa-4 pa-sm-6">
        <div class="hero-inner d-flex flex-column flex-sm-row align-stretch align-sm-center gap-4">
          <div class="d-flex align-start gap-3 flex-grow-1 min-w-0">
            <Link
              :href="ROUTES.SITE_RESOURCE_ARTICLES"
              class="back-link v-btn v-btn--icon v-btn--variant-tonal flex-shrink-0"
              :aria-label="`العودة إلى ${String(sectionLabel).trim() || DEFAULT_SECTION_LABEL}`"
            >
              <VIcon icon="tabler-arrow-right" size="22" />
            </Link>
            <div class="min-w-0">
              <div class="d-flex align-center gap-2 flex-wrap mb-1">
                <div class="settings-icon-wrap flex-shrink-0">
                  <VIcon icon="tabler-layout-collage" size="22" color="primary" />
                </div>
                <VChip
                  size="small"
                  variant="tonal"
                  color="primary"
                  class="font-weight-bold"
                >
                  إعدادات الموقع
                </VChip>
              </div>
              <h1 class="text-h5 text-sm-h4 font-weight-bold mb-1 text-high-emphasis">
                {{ settingsHeading }}
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0 hero-sub">
                تحكم في الظهور على الصفحة العامة واسم القسم كما يراه الزائر.
              </p>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VRow class="blog-settings-page__grid">
      <!-- Main column -->
      <VCol cols="12" lg="8">
        <VAlert
          v-if="successMsg"
          type="success"
          variant="tonal"
          rounded="lg"
          class="mb-4"
          closable
          @click:close="successMsg = ''"
        >
          {{ successMsg }}
        </VAlert>

        <!-- Visibility -->
        <VCard rounded="xl" class="mb-4 settings-card" elevation="1">
          <VCardItem class="pa-4 pa-md-6 pb-2">
            <template #prepend>
              <VAvatar color="primary" variant="tonal" size="44" rounded="lg">
                <VIcon :icon="visibilityChip.icon" size="24" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 text-md-h6 font-weight-bold ps-0 wrap-break-word">
              ظهور القسم على الموقع
            </VCardTitle>
            <VCardSubtitle class="text-wrap ps-0 mt-1 opacity-90">
              <span class="d-none d-sm-inline">عند التعطيل لن يظهر قسم «{{ String(sectionLabel).trim() || DEFAULT_SECTION_LABEL }}» للزوار على المسار العام.</span>
              <span class="d-sm-none">إيقاف إخفاء القسم عن الزوار.</span>
            </VCardSubtitle>
            <template #append>
              <div class="visibility-switch-wrap d-flex flex-column align-center gap-1 flex-shrink-0 ms-2">
                <VSwitch
                  v-model="isVisible"
                  color="primary"
                  inset
                  hide-details
                  density="comfortable"
                  class="mt-0"
                />
                <VChip
                  :color="visibilityChip.color"
                  size="x-small"
                  variant="flat"
                  class="font-weight-bold"
                >
                  {{ visibilityChip.text }}
                </VChip>
              </div>
            </template>
          </VCardItem>
          <VCardText class="pa-4 pa-md-6 pt-0">
            <VExpandTransition>
              <VAlert
                v-if="!isVisible"
                type="warning"
                variant="tonal"
                rounded="lg"
                density="comfortable"
                class="mb-0"
                icon="tabler-alert-triangle"
              >
                القسم مخفي — لن يظهر للزوار حتى تعيد التفعيل.
              </VAlert>
            </VExpandTransition>
          </VCardText>
        </VCard>

        <!-- Title & description -->
        <VCard rounded="xl" class="mb-4 settings-card" elevation="1">
          <VCardText class="pa-4 pa-md-6 d-flex flex-column gap-4 gap-md-6">
            <div>
              <div class="d-flex align-center justify-space-between gap-2 flex-wrap mb-2">
                <h2 class="text-subtitle-1 text-md-h6 font-weight-bold mb-0">
                  عنوان ووصف القسم
                </h2>
                <VTooltip location="bottom" max-width="320">
                  <template #activator="{ props: tipProps }">
                    <VBtn
                      v-bind="tipProps"
                      icon
                      variant="text"
                      size="small"
                      density="comfortable"
                      class="text-medium-emphasis"
                      aria-label="شرح عنوان القسم"
                    >
                      <VIcon icon="tabler-info-circle" size="22" />
                    </VBtn>
                  </template>
                  <span>
                    الاسم يظهر في صفحة المقالات العامة. يمكنك استخدام «المدونة»، «مقالاتنا»، «نصائح الخبراء»، أو أي تسمية تناسب علامتكم.
                  </span>
                </VTooltip>
              </div>
              <p class="text-body-2 text-medium-emphasis mb-3 d-none d-md-block">
                حدّد عنواناً واضحاً ووصفاً اختيارياً يظهر تحت العنوان للزائر.
              </p>

              <VTextField
                v-model="sectionLabel"
                label="عنوان القسم"
                variant="outlined"
                density="comfortable"
                :error-messages="errors.section_label"
                counter="120"
                maxlength="120"
                placeholder="مثال: المقالات"
                hide-details="auto"
                class="mb-1"
              />

              <p class="text-caption text-medium-emphasis mb-0 d-md-none">
                يظهر في صفحة /resources للزوار.
              </p>
            </div>

            <VDivider class="opacity-50" />

            <div>
              <VTextarea
                v-model="sectionDescription"
                label="وصف القسم (اختياري)"
                variant="outlined"
                density="comfortable"
                :rows="smAndDown ? 4 : 3"
                auto-grow
                max-rows="8"
                counter="500"
                maxlength="500"
                placeholder="سطر أو سطران يوضحان للزائر ماذا يجد في هذا القسم..."
                :error-messages="errors.section_description"
                hide-details="auto"
              />
            </div>

            <!-- Mobile / tablet preview inline -->
            <div v-if="!mdAndUp" class="preview-inline">
              <div class="preview-inline__head d-flex align-center justify-space-between gap-2 mb-3">
                <span class="text-caption font-weight-bold text-medium-emphasis">معاينة للزائر</span>
                <VChip size="x-small" variant="outlined" color="primary">
                  مباشرة
                </VChip>
              </div>
              <div class="preview-section preview-section--compact">
                <div class="preview-section__badge">{{ previewBadgeText }}</div>
                <h3 class="preview-section__title">
                  {{ String(sectionLabel).trim() || DEFAULT_SECTION_LABEL }}
                </h3>
                <p v-if="sectionDescription" class="preview-section__desc">
                  {{ sectionDescription }}
                </p>
                <p v-else class="preview-section__desc preview-section__desc--muted">
                  سيظهر الوصف هنا عند إضافته.
                </p>
                <div class="preview-section__cards preview-section__cards--scroll">
                  <div v-for="i in 3" :key="i" class="preview-card">
                    <div class="preview-card__img" />
                    <div class="preview-card__body">
                      <div class="preview-card__title-line" />
                      <div class="preview-card__desc-line" />
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>

        <!-- Desktop save (non-sticky duplicate hidden on xs when sticky shows) -->
        <div class="d-none d-sm-flex gap-3 align-stretch save-row-desktop">
          <VBtn
            color="primary"
            size="large"
            rounded="lg"
            :loading="processing"
            class="flex-grow-1"
            min-height="48"
            @click="save"
          >
            <VIcon icon="tabler-device-floppy" start />
            حفظ الإعدادات
          </VBtn>
          <Link
            :href="ROUTES.SITE_RESOURCE_ARTICLES"
            class="v-btn v-btn--variant-tonal v-btn--size-large v-btn--rounded-lg px-6"
          >
            إلغاء
          </Link>
        </div>
      </VCol>

      <!-- Sticky preview: desktop only (avoids empty column on phones) -->
      <VCol v-if="mdAndUp" cols="12" lg="4">
        <div class="preview-sticky-wrap">
          <VCard rounded="xl" class="preview-sticky-card" elevation="1">
            <VCardText class="pa-4 pa-lg-5">
              <div class="d-flex align-center justify-space-between gap-2 mb-4">
                <span class="text-subtitle-2 font-weight-bold">معاينة الصفحة العامة</span>
                <VChip size="small" variant="tonal" color="primary" prepend-icon="tabler-eye">
                  حي
                </VChip>
              </div>
              <p class="text-caption text-medium-emphasis mb-4">
                تقريب لما يراه الزائر أسفل عنوان القسم.
              </p>
              <div class="preview-section">
                <div class="preview-section__badge">{{ previewBadgeText }}</div>
                <h3 class="preview-section__title">
                  {{ String(sectionLabel).trim() || DEFAULT_SECTION_LABEL }}
                </h3>
                <p v-if="sectionDescription" class="preview-section__desc">
                  {{ sectionDescription }}
                </p>
                <p v-else class="preview-section__desc preview-section__desc--muted">
                  أضف وصفاً اختيارياً ليظهر هنا.
                </p>
                <div class="preview-section__cards preview-section__cards--stack">
                  <div v-for="i in 3" :key="i" class="preview-card">
                    <div class="preview-card__img" />
                    <div class="preview-card__body">
                      <div class="preview-card__title-line" />
                      <div class="preview-card__desc-line" />
                    </div>
                  </div>
                </div>
              </div>
            </VCardText>
          </VCard>
        </div>
      </VCol>
    </VRow>

    <!-- Sticky save bar: phones -->
    <div class="save-bar d-sm-none">
      <div class="save-bar__inner d-flex gap-2">
        <VBtn
          color="primary"
          size="large"
          rounded="lg"
          block
          :loading="processing"
          min-height="48"
          @click="save"
        >
          <VIcon icon="tabler-device-floppy" start />
          حفظ
        </VBtn>
        <Link
          :href="ROUTES.SITE_RESOURCE_ARTICLES"
          class="v-btn v-btn--variant-tonal v-btn--size-large v-btn--rounded-lg save-bar__cancel"
        >
          إلغاء
        </Link>
      </div>
    </div>
  </div>
</template>

<style scoped lang="scss">
.blog-settings-page {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin-inline: 0;
  padding-inline: clamp(12px, 2.2vw, 24px);
  padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
  box-sizing: border-box;

  @media (min-width: 600px) {
    padding-bottom: 24px;
  }

  &__hero {
    border-radius: 16px !important;
    box-shadow: 0 4px 22px rgba(15, 23, 42, 0.06);
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    background: linear-gradient(
      135deg,
      rgba(var(--v-theme-primary), 0.06) 0%,
      rgba(var(--v-theme-surface), 1) 48%,
      rgba(var(--v-theme-surface), 1) 100%
    );
  }

  &__grid {
    margin-inline: 0;
  }
}

.hero-sub {
  max-width: 42rem;
  line-height: 1.5;
}

.back-link {
  border-radius: 12px !important;
}

.settings-icon-wrap {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: rgba(var(--v-theme-primary), 0.12);
  display: flex;
  align-items: center;
  justify-content: center;
}

.settings-card {
  border-radius: 16px !important;
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity) * 0.85));
}

.visibility-switch-wrap {
  min-width: 72px;
}

.preview-sticky-wrap {
  position: sticky;
  top: calc(12px + env(safe-area-inset-top, 0px));
  z-index: 1;
}

.preview-sticky-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-surface-variant), 0.25);
}

.preview-inline {
  padding: 16px;
  border-radius: 16px;
  background: rgba(var(--v-theme-surface-variant), 0.35);
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity) * 0.6));
}

.preview-section {
  --preview-accent: rgb(var(--v-theme-primary));
  --preview-muted: rgba(var(--v-theme-on-surface), 0.55);

  &__badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 999px;
    background: rgba(var(--v-theme-primary), 0.12);
    color: var(--preview-accent);
    font-size: 0.7rem;
    font-weight: 700;
    margin-bottom: 10px;
  }

  &__title {
    font-size: clamp(1.05rem, 2.5vw, 1.25rem);
    font-weight: 800;
    color: rgb(var(--v-theme-on-surface));
    margin: 0 0 8px;
    line-height: 1.35;
    word-break: break-word;
  }

  &__desc {
    font-size: 0.8125rem;
    line-height: 1.55;
    color: rgba(var(--v-theme-on-surface), 0.72);
    margin: 0 0 14px;
    word-break: break-word;

    &--muted {
      color: var(--preview-muted);
      font-style: italic;
    }
  }

  &__cards {
    display: flex;
    gap: 10px;

    &--scroll {
      flex-wrap: nowrap;
      overflow-x: auto;
      padding-bottom: 6px;
      margin-inline: -4px;
      padding-inline: 4px;
      scroll-snap-type: x mandatory;
      -webkit-overflow-scrolling: touch;

      .preview-card {
        flex: 0 0 min(38%, 140px);
        scroll-snap-align: start;
      }
    }

    &--stack {
      flex-direction: column;

      .preview-card {
        flex: none;
      }
    }
  }

  &--compact {
    .preview-section__cards--scroll .preview-card {
      flex-basis: min(32%, 120px);
    }
  }
}

.preview-card {
  flex: 1;
  min-width: 0;
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  overflow: hidden;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);

  &__img {
    height: 56px;
    background: linear-gradient(
      135deg,
      rgba(var(--v-theme-primary), 0.08) 0%,
      rgba(var(--v-theme-surface-variant), 0.6) 100%
    );
  }

  &__body {
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  &__title-line {
    height: 8px;
    background: rgba(var(--v-theme-on-surface), 0.08);
    border-radius: 4px;
    width: 85%;
  }

  &__desc-line {
    height: 6px;
    background: rgba(var(--v-theme-on-surface), 0.05);
    border-radius: 4px;
    width: 65%;
  }
}

.save-row-desktop {
  margin-top: 4px;
}

.save-bar {
  position: fixed;
  inset-inline: 0;
  bottom: 0;
  z-index: 1004;
  padding: 12px clamp(12px, 3vw, 20px);
  padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
  background: linear-gradient(
    180deg,
    transparent 0%,
    rgba(var(--v-theme-surface), 0.92) 28%,
    rgb(var(--v-theme-surface)) 100%
  );
  backdrop-filter: blur(10px);
  border-top: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity) * 0.7));
  pointer-events: none;

  &__inner {
    max-width: none;
    width: 100%;
    margin-inline: 0;
    padding-inline: clamp(12px, 2.2vw, 24px);
    box-sizing: border-box;
    pointer-events: auto;
  }

  &__cancel {
    flex-shrink: 0;
    min-width: 88px;
  }
}

.wrap-break-word {
  overflow-wrap: anywhere;
}
</style>
