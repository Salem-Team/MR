<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDisplay } from 'vuetify'
import { ROUTES } from '@/routes/app-paths'
import {
  articleHtmlToPlain,
  hasDisallowedArticleTags,
  plainTextToArticleHtml,
} from '@/utils/articleContentPlain'

const props = defineProps<{
  item: any
  services: Array<{ id: number; title: string; slug: string }>
  categories: string[]
}>()

definePage({ meta: { layout: 'default' } })

const { smAndDown } = useDisplay()

const rawInitialContent = String(props.item?.content ?? '')
const legacyHtmlMode = ref(hasDisallowedArticleTags(rawInitialContent))
const contentPlain = ref(
  legacyHtmlMode.value ? '' : articleHtmlToPlain(rawInitialContent),
)
const contentRaw = ref(legacyHtmlMode.value ? rawInitialContent : '')

const title                = ref(props.item?.title ?? '')
const slug                 = ref(props.item?.slug ?? '')
const metaTitle            = ref(props.item?.meta_title ?? '')
const metaDescription      = ref(props.item?.meta_description ?? '')
const keywords             = ref(props.item?.keywords ?? '')
const status               = ref<'draft' | 'published' | 'archived'>((props.item?.status ?? 'draft'))
// flatpickr يتعامل مع صيغة "Y-m-d H:i" (مسافة وليس T)
const publishedAt          = ref(
  props.item?.published_at
    ? String(props.item.published_at).slice(0, 16).replace('T', ' ')
    : '',
)
const primarySiteServiceId = ref<number | null>(props.item?.primary_site_service_id ?? null)
const faqJson              = ref<Array<{ question: string; answer: string }>>(
  Array.isArray(props.item?.faq_json) ? props.item.faq_json : [],
)
const showCtaButton        = ref(!!props.item?.show_cta_button)
const ctaButtonText        = ref(props.item?.cta_button_text ?? 'سجل معانا')
const category             = ref(props.item?.category ?? '')
const tags                 = ref(props.item?.tags ?? '')
const isFree               = ref(props.item?.is_free !== false)
const price                = ref(props.item?.price ? String(props.item.price) : '')
const priceCurrency        = ref(props.item?.price_currency ?? 'EGP')
const priceLabel           = ref(props.item?.price_label ?? '')
const coverImageFile       = ref<File | null>(null)
const coverImagePreview    = ref<string | null>(props.item?.cover_image_url ?? null)
const removeCoverFlag      = ref(false)
const isDragOver           = ref(false)
const processing           = ref(false)
const errors               = ref<Record<string, string>>({})
const imageInputRef        = ref<HTMLInputElement | null>(null)
const seoPanel = ref<number | undefined>(undefined)

const isExistingImage = computed(() =>
  coverImagePreview.value !== null && coverImageFile.value === null && !removeCoverFlag.value,
)

const resolvedContentForSubmit = computed(() => {
  if (legacyHtmlMode.value)
    return contentRaw.value
  return plainTextToArticleHtml(contentPlain.value)
})

const statusItems = [
  { value: 'draft' as const, title: 'مسودة', color: 'secondary', icon: 'tabler-file-pencil' },
  { value: 'published' as const, title: 'منشور', color: 'success', icon: 'tabler-world' },
  { value: 'archived' as const, title: 'مؤرشف', color: 'warning', icon: 'tabler-archive' },
]

const statusMeta = computed(() => statusItems.find(s => s.value === status.value) ?? statusItems[0])

function triggerFileInput() {
  imageInputRef.value?.click()
}

function processFile(file: File | null) {
  if (!file)
    return
  if (!file.type.match(/image\/(png|jpe?g|webp)/)) {
    errors.value = { ...errors.value, cover_image: 'الصيغة غير مدعومة. استخدم PNG أو JPG أو WEBP' }
    return
  }
  if (file.size > 4 * 1024 * 1024) {
    errors.value = { ...errors.value, cover_image: 'الحجم يتجاوز 4MB' }
    return
  }
  const { cover_image: _, ...rest } = errors.value
  errors.value = rest
  removeCoverFlag.value = false
  coverImageFile.value = file
  const reader = new FileReader()
  reader.onload = e => { coverImagePreview.value = e.target?.result as string }
  reader.readAsDataURL(file)
}

function onFileChange(e: Event) {
  processFile((e.target as HTMLInputElement).files?.[0] ?? null)
}

function onDrop(e: DragEvent) {
  isDragOver.value = false
  processFile(e.dataTransfer?.files?.[0] ?? null)
}

function removeCoverImage() {
  coverImageFile.value = null
  coverImagePreview.value = null
  removeCoverFlag.value = true
  if (imageInputRef.value)
    imageInputRef.value.value = ''
}

function addFaq() {
  faqJson.value.push({ question: '', answer: '' })
}

function removeFaq(i: number) {
  faqJson.value.splice(i, 1)
}

function submit() {
  errors.value = {}
  if (!title.value.trim()) {
    errors.value.title = 'العنوان مطلوب'
    return
  }
  const body = resolvedContentForSubmit.value
  if (!body.trim()) {
    errors.value.content = legacyHtmlMode.value ? 'المحتوى مطلوب' : 'نص المقال مطلوب'
    return
  }
  processing.value = true

  const fd = new FormData()
  fd.append('_method', 'PUT')
  fd.append('title',            title.value)
  fd.append('slug',             slug.value)
  fd.append('content',          body)
  fd.append('meta_title',       metaTitle.value)
  fd.append('meta_description', metaDescription.value)
  fd.append('keywords',         keywords.value)
  fd.append('status',           status.value)
  fd.append('published_at',     publishedAt.value)
  fd.append('show_cta_button',  showCtaButton.value ? '1' : '0')
  fd.append('cta_button_text',  ctaButtonText.value || 'سجل معانا')
  fd.append('category',         category.value)
  fd.append('tags',             tags.value)
  fd.append('is_free',          isFree.value ? '1' : '0')
  if (!isFree.value && price.value) {
    fd.append('price',          price.value)
    fd.append('price_currency', priceCurrency.value || 'EGP')
    fd.append('price_label',    priceLabel.value)
  }
  fd.append('remove_cover_image', removeCoverFlag.value ? '1' : '0')
  if (primarySiteServiceId.value !== null)
    fd.append('primary_site_service_id', String(primarySiteServiceId.value))
  if (coverImageFile.value)
    fd.append('cover_image', coverImageFile.value)
  faqJson.value.forEach((r, i) => {
    fd.append(`faq_json[${i}][question]`, r.question)
    fd.append(`faq_json[${i}][answer]`,   r.answer)
  })

  router.post(`/site/resource-articles/${props.item.id}`, fd, {
    onError:  e => { errors.value = e },
    onFinish: () => { processing.value = false },
  })
}
</script>

<template>
  <Head :title="`تعديل: ${item?.title ?? 'مقال'}`" />
  <div dir="rtl" class="resource-article-edit">
    <VContainer fluid class="pa-4 pa-md-6 resource-article-edit__container">
      <!-- Top bar -->
      <VCard rounded="xl" class="mb-4 mb-md-6 border" elevation="0">
        <VCardText class="pa-4 pa-md-5">
          <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center gap-4 justify-space-between">
            <div class="d-flex align-center gap-3 min-w-0">
              <Link
                :href="ROUTES.SITE_RESOURCE_ARTICLES"
                class="text-decoration-none"
              >
                <VBtn variant="tonal" color="primary" icon rounded="lg" size="large">
                  <VIcon icon="tabler-arrow-right" />
                </VBtn>
              </Link>
              <div class="min-w-0">
                <div class="d-flex align-center gap-2 flex-wrap mb-1">
                  <VChip size="small" variant="tonal" color="primary" class="font-weight-bold">
                    تعديل مقال
                  </VChip>
                  <VChip
                    size="small"
                    variant="flat"
                    :color="statusMeta.color"
                    class="font-weight-bold"
                  >
                    {{ statusMeta.title }}
                  </VChip>
                </div>
                <h1 class="text-h6 text-sm-h5 font-weight-bold text-high-emphasis text-truncate">
                  {{ item?.title }}
                </h1>
                <p class="text-caption text-medium-emphasis mb-0 d-none d-sm-block">
                  حدّث المحتوى والنشر دون الحاجة لكتابة HTML يدوياً
                </p>
              </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-center justify-sm-end">
              <VBtn
                :href="`/resources/${item?.slug}`"
                target="_blank"
                rel="noopener"
                variant="tonal"
                color="secondary"
                prepend-icon="tabler-external-link"
                rounded="lg"
              >
                عرض للزائر
              </VBtn>
              <Link :href="ROUTES.SITE_RESOURCE_ARTICLES" class="text-decoration-none">
                <VBtn variant="text" rounded="lg">
                  إلغاء
                </VBtn>
              </Link>
              <VBtn
                color="primary"
                size="large"
                rounded="lg"
                min-width="140"
                :loading="processing"
                prepend-icon="tabler-device-floppy"
                class="d-none d-sm-flex"
                @click="submit"
              >
                حفظ
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>

      <VRow>
        <!-- Main -->
        <VCol cols="12" lg="8">
          <!-- Cover -->
          <VCard rounded="xl" class="mb-4 border" elevation="1">
            <VCardItem class="pb-2">
              <template #prepend>
                <VAvatar color="primary" variant="tonal" rounded="lg" size="44">
                  <VIcon icon="tabler-photo" size="24" />
                </VAvatar>
              </template>
              <VCardTitle class="text-subtitle-1 font-weight-bold ps-0">
                صورة الغلاف
              </VCardTitle>
              <VCardSubtitle class="ps-0 text-wrap">
                PNG أو JPG أو WEBP — حتى 4 ميجابايت
              </VCardSubtitle>
            </VCardItem>
            <VCardText class="pt-0">
              <div
                v-if="coverImagePreview && !removeCoverFlag"
                class="cover-preview rounded-lg overflow-hidden position-relative"
              >
                <VImg :src="coverImagePreview" cover aspect-ratio="16/9" />
                <div class="cover-preview__actions d-flex ga-2 pa-3">
                  <VBtn size="small" variant="flat" color="surface" @click="triggerFileInput">
                    تغيير
                  </VBtn>
                  <VBtn size="small" variant="flat" color="error" @click="removeCoverImage">
                    حذف
                  </VBtn>
                </div>
                <input
                  ref="imageInputRef"
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  class="d-none"
                  @change="onFileChange"
                >
                <VChip
                  v-if="isExistingImage"
                  class="position-absolute ma-3"
                  style="inset: auto auto 0 0;"
                  size="small"
                  color="success"
                  variant="elevated"
                >
                  الصورة الحالية
                </VChip>
              </div>
              <VSheet
                v-else
                rounded="lg"
                border
                class="pa-8 text-center cursor-pointer transition-fast-in-fast-out"
                :class="{ 'is-dragover': isDragOver }"
                @click="triggerFileInput"
                @dragover.prevent="isDragOver = true"
                @dragleave.prevent="isDragOver = false"
                @drop.prevent="onDrop"
              >
                <VIcon icon="tabler-cloud-upload" size="48" class="text-medium-emphasis mb-2" />
                <div class="text-body-1 font-weight-bold mb-1">
                  اسحب الصورة هنا أو اضغط للاختيار
                </div>
                <div class="text-caption text-medium-emphasis">
                  للظهور بشكل مميز في قائمة المقالات والصفحة العامة
                </div>
                <input
                  ref="imageInputRef"
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  class="d-none"
                  @change="onFileChange"
                >
              </VSheet>
              <VAlert
                v-if="errors.cover_image"
                type="error"
                variant="tonal"
                density="compact"
                class="mt-3"
                rounded="lg"
              >
                {{ errors.cover_image }}
              </VAlert>
            </VCardText>
          </VCard>

          <!-- Title & slug -->
          <VCard rounded="xl" class="mb-4 border" elevation="1">
            <VCardText class="pa-4 pa-md-5">
              <AppTextField
                v-model="title"
                label="عنوان المقال"
                variant="outlined"
                density="comfortable"
                hide-details="auto"
                class="mb-4"
                :error-messages="errors.title"
                placeholder="عنوان واضح يصف الموضوع"
              />
              <div class="text-caption text-medium-emphasis mb-2">
                رابط الصفحة العامة (اختياري — يُولَّد تلقائياً إن تُرك فارغاً)
              </div>
              <VTextField
                v-model="slug"
                variant="outlined"
                density="comfortable"
                hide-details="auto"
                placeholder="article-url"
                dir="ltr"
                class="slug-field"
                :error-messages="errors.slug"
              >
                <template #prepend-inner>
                  <span class="text-caption text-medium-emphasis text-no-wrap me-2">/resources/</span>
                </template>
              </VTextField>
            </VCardText>
          </VCard>

          <!-- Body: plain text -->
          <VCard rounded="xl" class="mb-4 border" elevation="1">
            <VCardItem class="pb-2">
              <template #prepend>
                <VAvatar color="success" variant="tonal" rounded="lg" size="44">
                  <VIcon icon="tabler-align-left" size="24" />
                </VAvatar>
              </template>
              <VCardTitle class="text-subtitle-1 font-weight-bold ps-0">
                نص المقال
              </VCardTitle>
              <VCardSubtitle class="ps-0 text-wrap">
                اكتب بشكل عادي — فقرة جديدة بسطرين فارغين. لا حاجة لوسوم HTML.
              </VCardSubtitle>
            </VCardItem>
            <VCardText class="pt-0">
              <VAlert
                v-if="legacyHtmlMode"
                type="warning"
                variant="tonal"
                rounded="lg"
                class="mb-4"
                prominent
              >
                <div class="text-body-2">
                  هذا المقال يحتوي جداول أو صور أو عناصر متقدمة داخل المحتوى.
                  يُعرض محرر HTML مؤقتاً. للتحرير البسيط لاحقاً، انقل المحتوى إلى نص عادي من مكان آخر ثم احفظ.
                </div>
              </VAlert>

              <VTextarea
                v-if="!legacyHtmlMode"
                v-model="contentPlain"
                variant="outlined"
                auto-grow
                :rows="smAndDown ? 14 : 18"
                max-rows="28"
                hide-details="auto"
                :error-messages="errors.content"
                placeholder="ابدأ بمقدمة المقال...

ثم فقرة أخرى بعد سطرين فارغين."
                class="article-body-textarea"
              />
              <VTextarea
                v-else
                v-model="contentRaw"
                variant="outlined"
                auto-grow
                :rows="12"
                max-rows="32"
                hide-details="auto"
                :error-messages="errors.content"
                class="font-monospace text-caption"
              />

              <div v-if="!legacyHtmlMode" class="d-flex flex-wrap align-center gap-2 mt-3">
                <VChip size="small" variant="outlined" prepend-icon="tabler-text-wrap">
                  فقرة جديدة: Enter مرتين
                </VChip>
                <VChip size="small" variant="outlined" prepend-icon="tabler-arrow-back-up">
                  سطر جديد داخل الفقرة: Enter مرة
                </VChip>
              </div>
            </VCardText>
          </VCard>

          <!-- FAQ -->
          <VCard rounded="xl" class="border" elevation="1">
            <VCardItem>
              <template #prepend>
                <VAvatar color="warning" variant="tonal" rounded="lg" size="44">
                  <VIcon icon="tabler-help" size="24" />
                </VAvatar>
              </template>
              <VCardTitle class="text-subtitle-1 font-weight-bold ps-0">
                أسئلة شائعة
              </VCardTitle>
              <template #append>
                <VChip size="small" variant="tonal">
                  {{ faqJson.length }}
                </VChip>
              </template>
            </VCardItem>
            <VCardText class="pt-0">
              <p v-if="!faqJson.length" class="text-body-2 text-medium-emphasis text-center py-4 mb-0">
                أضف أسئلة قصيرة لتحسين الظهور في محركات البحث (اختياري).
              </p>
              <VCard
                v-for="(row, i) in faqJson"
                :key="i"
                variant="outlined"
                rounded="lg"
                class="mb-3 pa-3"
              >
                <div class="d-flex align-start ga-3">
                  <VChip size="x-small" color="primary" variant="flat" class="mt-1">
                    {{ i + 1 }}
                  </VChip>
                  <div class="flex-grow-1 min-w-0">
                    <AppTextField
                      v-model="row.question"
                      label="السؤال"
                      variant="outlined"
                      density="compact"
                      hide-details
                      class="mb-2"
                      placeholder="ماذا يعني...؟"
                    />
                    <AppTextarea
                      v-model="row.answer"
                      label="الإجابة"
                      variant="outlined"
                      density="compact"
                      rows="2"
                      auto-grow
                      max-rows="6"
                      hide-details
                      placeholder="إجابة واضحة ومختصرة..."
                    />
                  </div>
                  <VBtn icon size="small" variant="text" color="error" @click="removeFaq(i)">
                    <VIcon icon="tabler-trash" />
                  </VBtn>
                </div>
              </VCard>
              <VBtn
                block
                variant="tonal"
                color="primary"
                rounded="lg"
                prepend-icon="tabler-plus"
                @click="addFaq"
              >
                إضافة سؤال
              </VBtn>
            </VCardText>
          </VCard>
        </VCol>

        <!-- Side -->
        <VCol cols="12" lg="4">
          <div class="side-stack">
            <VCard rounded="xl" class="mb-4 border" elevation="1">
              <VCardTitle class="text-subtitle-2 font-weight-bold d-flex align-center ga-2 pa-4 pb-2">
                <VIcon icon="tabler-calendar-event" size="20" color="primary" />
                النشر والربط
              </VCardTitle>
              <VCardText>
                <div class="text-caption text-medium-emphasis mb-2">
                  الحالة
                </div>
                <VBtnToggle
                  v-model="status"
                  mandatory
                  divided
                  color="primary"
                  variant="outlined"
                  density="comfortable"
                  class="w-100 mb-4 d-flex"
                >
                  <VBtn
                    v-for="s in statusItems"
                    :key="s.value"
                    :value="s.value"
                    size="small"
                    class="flex-grow-1 text-caption text-sm-body-2"
                  >
                    {{ s.title }}
                  </VBtn>
                </VBtnToggle>
                <AppDateTimePicker
                  :config="{ enableTime: true }"
                  v-if="status === 'published'"
                  v-model="publishedAt"
                  label="تاريخ النشر"
                  variant="outlined"
                  density="compact"
                  hide-details
                  hint="فارغ = وقت الحفظ"
                  persistent-hint
                  class="mb-4"
                />
                <AppSelect
                  v-model="primarySiteServiceId"
                  :items="[{ id: null, title: '— بدون خدمة —' }, ...services.map(s => ({ id: s.id, title: s.title }))]"
                  item-title="title"
                  item-value="id"
                  label="خدمة مرتبطة"
                  variant="outlined"
                  density="compact"
                  hide-details
                />
              </VCardText>
            </VCard>

            <VCard rounded="xl" class="mb-4 border" elevation="1">
              <VCardTitle class="text-subtitle-2 font-weight-bold d-flex align-center ga-2 pa-4 pb-2">
                <VIcon icon="tabler-tag" size="20" color="warning" />
                التصنيف والسعر
              </VCardTitle>
              <VCardText>
                <AppSelect
                  v-model="category"
                  :items="[{ value: '', title: '— بدون تصنيف —' }, ...categories.map(c => ({ value: c, title: c }))]"
                  item-title="title"
                  item-value="value"
                  label="التصنيف"
                  variant="outlined"
                  density="compact"
                  hide-details
                  class="mb-3"
                />
                <AppTextField
                  v-model="tags"
                  label="وسوم (مفصولة بفاصلة)"
                  variant="outlined"
                  density="compact"
                  hide-details
                  class="mb-4"
                  placeholder="ضرائب، محاسبة"
                />
                <div class="d-flex ga-2 mb-3">
                  <VBtn
                    :variant="isFree ? 'flat' : 'outlined'"
                    :color="isFree ? 'primary' : undefined"
                    class="flex-grow-1"
                    @click="isFree = true"
                  >
                    مجاني
                  </VBtn>
                  <VBtn
                    :variant="!isFree ? 'flat' : 'outlined'"
                    :color="!isFree ? 'primary' : undefined"
                    class="flex-grow-1"
                    @click="isFree = false"
                  >
                    بسعر
                  </VBtn>
                </div>
                <template v-if="!isFree">
                  <AppTextField
                    v-model="price"
                    label="السعر"
                    type="number"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-2"
                    dir="ltr"
                  />
                  <AppSelect
                    v-model="priceCurrency"
                    :items="['EGP', 'USD', 'SAR']"
                    label="العملة"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-2"
                  />
                  <AppTextField
                    v-model="priceLabel"
                    label="وصف السعر (اختياري)"
                    variant="outlined"
                    density="compact"
                    hide-details
                    placeholder="لكل شركة"
                  />
                </template>
              </VCardText>
            </VCard>

            <VCard rounded="xl" class="mb-4 border" elevation="1">
              <VCardText>
                <div class="d-flex align-center justify-space-between ga-3 mb-2">
                  <div>
                    <div class="text-subtitle-2 font-weight-bold">
                      زر التسجيل
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      في نهاية المقال للزائر
                    </div>
                  </div>
                  <VSwitch v-model="showCtaButton" color="primary" inset hide-details />
                </div>
                <VExpandTransition>
                  <div v-if="showCtaButton">
                    <VDivider class="my-3" />
                    <AppTextField
                      v-model="ctaButtonText"
                      label="نص الزر"
                      variant="outlined"
                      density="compact"
                      hide-details
                      class="mb-3"
                    />
                    <VSheet rounded="lg" class="pa-4 text-center" color="primary" variant="tonal">
                      <span class="text-caption text-medium-emphasis d-block mb-2">معاينة</span>
                      <VBtn color="primary" size="small" rounded="pill">
                        {{ ctaButtonText || 'سجل معانا' }}
                      </VBtn>
                    </VSheet>
                  </div>
                </VExpandTransition>
              </VCardText>
            </VCard>

            <VExpansionPanels
              v-model="seoPanel"
              variant="accordion"
              rounded="xl"
              class="mb-4 border rounded-xl"
            >
              <VExpansionPanel rounded="xl" class="border-0">
                <VExpansionPanelTitle class="font-weight-bold">
                  <VIcon icon="tabler-seo" start class="me-2" />
                  SEO
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <AppTextField
                    v-model="metaTitle"
                    label="عنوان SEO"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-2"
                  />
                  <div class="text-caption text-end text-medium-emphasis mb-2">
                    {{ metaTitle.length }} / 60
                  </div>
                  <AppTextarea
                    v-model="metaDescription"
                    label="وصف SEO"
                    variant="outlined"
                    density="compact"
                    rows="3"
                    hide-details
                    class="mb-2"
                  />
                  <div class="text-caption text-end text-medium-emphasis mb-2">
                    {{ metaDescription.length }} / 160
                  </div>
                  <AppTextField
                    v-model="keywords"
                    label="كلمات مفتاحية"
                    variant="outlined"
                    density="compact"
                    hide-details
                  />
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>

            <VBtn
              block
              size="x-large"
              color="primary"
              rounded="lg"
              class="d-none d-lg-flex mb-4"
              :loading="processing"
              prepend-icon="tabler-device-floppy"
              @click="submit"
            >
              حفظ التعديلات
            </VBtn>
          </div>
        </VCol>
      </VRow>
    </VContainer>

    <!-- Mobile save -->
    <VSheet
      class="d-lg-none resource-article-edit__mobile-save border-t"
      elevation="8"
    >
      <div class="pa-3 d-flex ga-2">
        <VBtn
          color="primary"
          block
          size="large"
          rounded="lg"
          :loading="processing"
          prepend-icon="tabler-device-floppy"
          @click="submit"
        >
          حفظ التعديلات
        </VBtn>
      </div>
    </VSheet>
  </div>
</template>

<style scoped lang="scss">
.resource-article-edit {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
  box-sizing: border-box;

  @media (min-width: 1280px) {
    padding-bottom: 24px;
  }

  &__container {
    max-width: none !important;
    width: 100%;
    padding-inline: clamp(12px, 2.2vw, 28px) !important;
  }

  &__mobile-save {
    position: fixed;
    inset-inline: 0;
    bottom: 0;
    padding-bottom: env(safe-area-inset-bottom, 0px);
    z-index: 1005;
    background: rgb(var(--v-theme-surface));
  }
}

.is-dragover {
  box-shadow: inset 0 0 0 2px rgba(var(--v-theme-primary), 0.45);
  background: rgba(var(--v-theme-primary), 0.06);
}

.side-stack {
  @media (min-width: 1280px) {
    position: sticky;
    top: 72px;
  }
}

.cover-preview {
  &__actions {
    position: absolute;
    inset: 0;
    align-items: center;
    justify-content: center;
    background: rgba(0, 0, 0, 0);
    opacity: 0;
    transition: opacity 0.2s, background 0.2s;
  }

  &:hover .cover-preview__actions {
    opacity: 1;
    background: rgba(0, 0, 0, 0.45);
  }
}

.article-body-textarea :deep(textarea) {
  line-height: 1.75;
  font-size: 1rem;
}

.slug-field :deep(.v-field__prepend-inner) {
  padding-inline-end: 4px;
}
</style>
