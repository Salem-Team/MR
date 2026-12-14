<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ROUTES } from '@/routes/app-paths'

defineProps<{
  services: Array<{ id: number; title: string; slug: string }>
  categories: string[]
}>()

definePage({ meta: { layout: 'default' } })

// ── Form state ───────────────────────────────────────────────────────────────
const title                = ref('')
const slug                 = ref('')
const content              = ref('')
const metaTitle            = ref('')
const metaDescription      = ref('')
const keywords             = ref('')
const status               = ref<'draft' | 'published' | 'archived'>('draft')
const publishedAt          = ref('')
const primarySiteServiceId = ref<number | null>(null)
const faqJson              = ref<Array<{ question: string; answer: string }>>([])
const showCtaButton        = ref(false)
const ctaButtonText        = ref('سجل معانا')
const category             = ref('')
const tags                 = ref('')
const isFree               = ref(true)
const price                = ref('')
const priceCurrency        = ref('EGP')
const priceLabel           = ref('')
const coverImageFile       = ref<File | null>(null)
const coverImagePreview    = ref<string | null>(null)
const isDragOver           = ref(false)
const processing           = ref(false)
const errors               = ref<Record<string, string>>({})
const imageInputRef        = ref<HTMLInputElement | null>(null)
const seoOpen              = ref(false)

const statusConfig = computed(() => ({
  draft:     { label: 'مسودة',  color: '#64748b', bg: '#f1f5f9' },
  published: { label: 'منشور',  color: '#16a34a', bg: '#f0fdf4' },
  archived:  { label: 'مؤرشف', color: '#d97706', bg: '#fffbeb' },
}[status.value]))

// ── Image upload ──────────────────────────────────────────────────────────────
function triggerFileInput() { imageInputRef.value?.click() }

function processFile(file: File | null) {
  if (!file) return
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
  if (imageInputRef.value) imageInputRef.value.value = ''
}

// ── FAQ ────────────────────────────────────────────────────────────────────────
function addFaq()             { faqJson.value.push({ question: '', answer: '' }) }
function removeFaq(i: number) { faqJson.value.splice(i, 1) }

// ── Submit ─────────────────────────────────────────────────────────────────────
function submit() {
  errors.value = {}
  if (!title.value.trim())   { errors.value.title = 'العنوان مطلوب';   return }
  if (!content.value.trim()) { errors.value.content = 'المحتوى مطلوب'; return }
  processing.value = true

  const fd = new FormData()
  fd.append('title',           title.value)
  fd.append('slug',            slug.value)
  fd.append('content',         content.value)
  fd.append('meta_title',      metaTitle.value)
  fd.append('meta_description', metaDescription.value)
  fd.append('keywords',        keywords.value)
  fd.append('status',          status.value)
  fd.append('published_at',    publishedAt.value)
  fd.append('show_cta_button', showCtaButton.value ? '1' : '0')
  fd.append('cta_button_text', ctaButtonText.value || 'سجل معانا')
  fd.append('category',        category.value)
  fd.append('tags',            tags.value)
  fd.append('is_free',         isFree.value ? '1' : '0')
  if (!isFree.value && price.value) {
    fd.append('price',          price.value)
    fd.append('price_currency', priceCurrency.value || 'EGP')
    fd.append('price_label',    priceLabel.value)
  }
  if (primarySiteServiceId.value !== null)
    fd.append('primary_site_service_id', String(primarySiteServiceId.value))
  if (coverImageFile.value)
    fd.append('cover_image', coverImageFile.value)
  faqJson.value.forEach((r, i) => {
    fd.append(`faq_json[${i}][question]`, r.question)
    fd.append(`faq_json[${i}][answer]`,   r.answer)
  })

  router.post('/site/resource-articles', fd, {
    onError:  e => { errors.value = e },
    onFinish: () => { processing.value = false },
  })
}
</script>

<template>
  <Head title="إضافة مقال جديد" />
  <div dir="rtl" class="article-editor">

    <!-- ══ Top Bar ══════════════════════════════════════════════════════════ -->
    <div class="editor-topbar">
      <div class="editor-topbar__right">
        <Link :href="ROUTES.SITE_RESOURCE_ARTICLES" class="topbar-back">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M19 12H5M12 19l-7-7 7-7" />
          </svg>
        </Link>
          <div>
          <h1 class="topbar-title">إضافة مقال جديد</h1>
          <p class="topbar-sub">إنشاء مقال جديد على الموقع</p>
        </div>
      </div>
      <div class="editor-topbar__left">
        <div class="status-pill" :style="{ color: statusConfig.color, background: statusConfig.bg }">
          {{ statusConfig.label }}
        </div>
        <Link :href="ROUTES.SITE_RESOURCE_ARTICLES" class="btn btn--ghost">إلغاء</Link>
        <button type="button" class="btn btn--primary" :disabled="processing" @click="submit">
          <span v-if="processing" class="btn-spinner" />
          <svg v-else width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z" />
            <polyline points="17 21 17 13 7 13 7 21" />
          </svg>
          حفظ المقال
        </button>
      </div>
    </div>

    <!-- ══ Editor Layout ═════════════════════════════════════════════════════ -->
    <div class="editor-layout">

      <!-- ── Main Column ──────────────────────────────────────────────────── -->
      <div class="editor-main">

        <!-- Cover Image -->
        <div class="card card--mb">
          <div class="card__header">
            <div class="card-icon card-icon--img">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="8.5" cy="8.5" r="1.5" /><polyline points="21 15 16 10 5 21" />
              </svg>
            </div>
            <h3 class="card__title">صورة الغلاف</h3>
            <span class="card__badge">PNG · JPG · WEBP · 4MB</span>
          </div>
          <div class="card__body">
            <!-- Preview -->
            <div v-if="coverImagePreview" class="img-preview">
              <img :src="coverImagePreview" alt="معاينة" class="img-preview__img" />
              <div class="img-preview__actions">
                <button type="button" class="img-action img-action--change" @click="triggerFileInput">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4" /><polyline points="17 8 12 3 7 8" /><line x1="12" y1="3" x2="12" y2="15" />
                  </svg>
                  تغيير الصورة
                </button>
                <button type="button" class="img-action img-action--delete" @click="removeCoverImage">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6" /><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6" />
                  </svg>
                  حذف
                </button>
              </div>
              <div class="img-preview__filename">{{ coverImageFile?.name }}</div>
            </div>

            <!-- Drop Zone -->
            <label
              v-else
              class="drop-zone"
              :class="{ 'drop-zone--active': isDragOver }"
              @dragover.prevent="isDragOver = true"
              @dragleave.prevent="isDragOver = false"
              @drop.prevent="onDrop"
            >
              <div class="drop-zone__icon-wrap">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4">
                  <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4" /><polyline points="17 8 12 3 7 8" /><line x1="12" y1="3" x2="12" y2="15" />
                </svg>
              </div>
              <p class="drop-zone__title">اسحب وأفلت الصورة هنا</p>
              <p class="drop-zone__or">أو</p>
              <span class="drop-zone__btn">اختر من جهازك</span>
              <p class="drop-zone__hint">PNG · JPG · WEBP · بحد أقصى 4MB · الأبعاد المفضّلة 1200×630</p>
              <input ref="imageInputRef" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="onFileChange" />
            </label>

            <p v-if="errors.cover_image" class="err-msg">{{ errors.cover_image }}</p>
            <input v-if="coverImagePreview" ref="imageInputRef" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="onFileChange" />
          </div>
        </div>

        <!-- Title & Slug -->
        <div class="card card--mb">
          <div class="card__body">
            <div class="field-row">
              <label class="field-label">العنوان <span class="req">*</span></label>
              <input
                v-model="title"
                type="text"
                class="f-input f-input--xl"
                :class="{ 'f-input--err': errors.title }"
                placeholder="اكتب عنواناً واضحاً وجذاباً للمقال..."
              />
              <p v-if="errors.title" class="err-msg">{{ errors.title }}</p>
            </div>

            <div class="field-row">
              <label class="field-label">رابط المقال — Slug <span class="hint-text">يُولَّد تلقائياً إن تُرك فارغاً</span></label>
              <div class="slug-wrap" :class="{ 'slug-wrap--err': errors.slug }">
                <span class="slug-prefix">/resources/</span>
                <input
                  v-model="slug"
                  type="text"
                  class="slug-input"
                  placeholder="article-url-here"
                  dir="ltr"
                />
              </div>
              <p v-if="errors.slug" class="err-msg">{{ errors.slug }}</p>
            </div>
          </div>
        </div>

        <!-- Content -->
        <div class="card card--mb">
          <div class="card__header">
            <div class="card-icon card-icon--content">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" /><polyline points="14 2 14 8 20 8" /><line x1="16" y1="13" x2="8" y2="13" /><line x1="16" y1="17" x2="8" y2="17" />
              </svg>
            </div>
            <h3 class="card__title">محتوى المقال</h3>
            <span class="card__badge">HTML مدعوم</span>
          </div>
          <div class="card__body">
            <textarea
              v-model="content"
              class="f-input f-input--code"
              :class="{ 'f-input--err': errors.content }"
              placeholder="اكتب محتوى المقال هنا...&#10;&#10;يمكنك استخدام HTML:&#10;<h2>عنوان فرعي</h2>&#10;<p>فقرة نصية</p>&#10;<ul><li>نقطة</li></ul>"
              rows="22"
            />
            <p v-if="errors.content" class="err-msg">{{ errors.content }}</p>
          </div>
        </div>

        <!-- FAQ -->
        <div class="card">
          <div class="card__header">
            <div class="card-icon card-icon--faq">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10" /><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3" /><line x1="12" y1="17" x2="12.01" y2="17" />
              </svg>
            </div>
            <h3 class="card__title">أسئلة شائعة</h3>
            <span class="card__badge">اختياري · يُحسّن SEO</span>
          </div>
          <div class="card__body">
            <p v-if="!faqJson.length" class="faq-empty-note">
              أضف أسئلة شائعة لتحسين ظهور المقال في نتائج البحث وتفاعل القراء.
            </p>
            <div v-for="(row, i) in faqJson" :key="i" class="faq-item">
              <div class="faq-num">{{ i + 1 }}</div>
              <div class="faq-fields">
                <div class="field-row field-row--sm">
                  <label class="field-label">السؤال</label>
                  <input v-model="row.question" type="text" class="f-input" placeholder="ما هو...؟" />
                </div>
                <div class="field-row">
                  <label class="field-label">الإجابة</label>
                  <textarea v-model="row.answer" class="f-input f-input--sm-area" rows="3" placeholder="الإجابة التفصيلية..." />
                </div>
              </div>
              <button type="button" class="faq-del" title="حذف" @click="removeFaq(i)">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                  <line x1="18" y1="6" x2="6" y2="18" /><line x1="6" y1="6" x2="18" y2="18" />
                </svg>
              </button>
            </div>
            <button type="button" class="faq-add" @click="addFaq">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" />
              </svg>
              إضافة سؤال وجواب
            </button>
          </div>
        </div>

      </div><!-- /editor-main -->

      <!-- ── Side Panel ───────────────────────────────────────────────────── -->
      <aside class="editor-side">

        <!-- Publish -->
        <div class="card card--mb">
          <div class="card__header">
            <div class="card-icon card-icon--pub">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10" /><polyline points="12 6 12 12 16 14" />
              </svg>
            </div>
            <h3 class="card__title">النشر</h3>
          </div>
          <div class="card__body">
            <div class="field-row field-row--sm">
              <label class="field-label">الحالة</label>
              <div class="status-tabs">
                <button v-for="s in (['draft','published','archived'] as const)" :key="s" type="button" class="stab" :class="[`stab--${s}`, { 'stab--on': status === s }]" @click="status = s">
                  {{ s === 'draft' ? 'مسودة' : s === 'published' ? 'منشور' : 'مؤرشف' }}
                </button>
              </div>
            </div>

            <div v-if="status === 'published'" class="field-row field-row--sm">
              <label class="field-label">تاريخ النشر <span class="hint-text">فارغ = الآن</span></label>
              <AppDateTimePicker
                v-model="publishedAt"
                :config="{ enableTime: true }"
                density="compact"
                placeholder="اختر تاريخ ووقت النشر"
              />
            </div>

            <div class="field-row">
              <label class="field-label">خدمة مرتبطة</label>
              <select v-model="primarySiteServiceId" class="f-input f-input--select">
                <option :value="null">— بدون خدمة —</option>
                <option v-for="s in services" :key="s.id" :value="s.id">{{ s.title }}</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Category & Pricing -->
        <div class="card card--mb">
          <div class="card__header">
            <div class="card-icon" style="background:rgba(234,179,8,0.1);color:#ca8a04">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>
              </svg>
            </div>
            <h3 class="card__title">التصنيف والسعر</h3>
          </div>
          <div class="card__body">
            <div class="field-row field-row--sm">
              <label class="field-label">التصنيف</label>
              <select v-model="category" class="f-input f-input--select f-input--sm">
                <option value="">— بدون تصنيف —</option>
                <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
              </select>
            </div>
            <div class="field-row field-row--sm">
              <label class="field-label">الوسوم (Tags) <span class="hint-text">مفصولة بفاصلة</span></label>
              <input v-model="tags" type="text" class="f-input f-input--sm" placeholder="ضرائب, محاسبة, مصر" />
            </div>
            <!-- Price toggle -->
            <div class="price-toggle">
              <div class="price-toggle__opts">
                <button type="button" class="price-opt" :class="{ 'price-opt--on': isFree }" @click="isFree = true">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                  مجاني
                </button>
                <button type="button" class="price-opt" :class="{ 'price-opt--on': !isFree }" @click="isFree = false">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                  بسعر
                </button>
              </div>
            </div>
            <Transition name="slide">
              <div v-if="!isFree" class="price-fields">
                <div class="field-row field-row--sm">
                  <label class="field-label">السعر <span class="req">*</span></label>
                  <div class="price-input-wrap">
                    <input v-model="price" type="number" min="0" step="0.01" class="f-input f-input--sm" placeholder="0.00" dir="ltr" />
                    <select v-model="priceCurrency" class="price-currency">
                      <option value="EGP">EGP</option>
                      <option value="USD">USD</option>
                      <option value="SAR">SAR</option>
                    </select>
                  </div>
                </div>
                <div class="field-row">
                  <label class="field-label">وصف السعر <span class="hint-text">مثال: لكل شركة / شهرياً</span></label>
                  <input v-model="priceLabel" type="text" class="f-input f-input--sm" placeholder="لكل شركة" />
                </div>
              </div>
            </Transition>
          </div>
        </div>

        <!-- CTA -->
        <div class="card card--mb">
          <div class="card__body card__body--cta">
            <div class="cta-row">
              <div class="cta-info">
                <div class="cta-ico">
                  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75" />
                  </svg>
                </div>
                <div>
                  <p class="cta-name">زر التسجيل</p>
                  <p class="cta-sub">يظهر في نهاية المقال</p>
                </div>
              </div>
              <label class="sw">
                <input v-model="showCtaButton" type="checkbox" class="sw__in" />
                <span class="sw__tr" />
              </label>
          </div>

            <Transition name="slide">
              <div v-if="showCtaButton" class="cta-expand">
                <div class="field-row field-row--sm">
                  <label class="field-label">نص الزر</label>
                  <input v-model="ctaButtonText" type="text" class="f-input" placeholder="سجل معانا" />
                </div>
                <div class="cta-demo">
                  <p class="cta-demo__lbl">معاينة:</p>
                  <span class="cta-demo__btn">{{ ctaButtonText || 'سجل معانا' }}</span>
                </div>
              </div>
            </Transition>
          </div>
        </div>

        <!-- SEO (collapsible) -->
        <div class="card card--mb">
          <button type="button" class="card__header card__header--btn" @click="seoOpen = !seoOpen">
            <div class="card-icon card-icon--seo">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" />
              </svg>
            </div>
            <h3 class="card__title">إعدادات SEO</h3>
            <svg class="chevron" :class="{ 'chevron--open': seoOpen }" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
              <polyline points="6 9 12 15 18 9" />
            </svg>
          </button>
          <Transition name="slide">
            <div v-show="seoOpen" class="card__body">
              <div class="field-row field-row--sm">
                <label class="field-label">عنوان SEO <span class="hint-text">{{ metaTitle.length }}/60</span></label>
                <input v-model="metaTitle" type="text" class="f-input f-input--sm" placeholder="يظهر في نتائج البحث..." />
              </div>
              <div class="field-row field-row--sm">
                <label class="field-label">وصف SEO <span class="hint-text">{{ metaDescription.length }}/160</span></label>
                <textarea v-model="metaDescription" class="f-input f-input--sm-area" rows="3" placeholder="ملخص يظهر في نتائج البحث..." />
              </div>
              <div class="field-row">
                <label class="field-label">كلمات مفتاحية</label>
                <input v-model="keywords" type="text" class="f-input f-input--sm" placeholder="كلمة1, كلمة2, كلمة3" />
              </div>
            </div>
          </Transition>
        </div>

        <!-- Save -->
        <button type="button" class="btn btn--primary btn--full" :disabled="processing" @click="submit">
          <span v-if="processing" class="btn-spinner" />
          <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z" /><polyline points="17 21 17 13 7 13 7 21" />
          </svg>
          {{ processing ? 'جاري الحفظ...' : 'نشر المقال' }}
        </button>

      </aside>
    </div>
  </div>
</template>

<style scoped lang="scss">
$p:    var(--brand-secondary);
$pm:   var(--brand-primary);
$bd:   rgba(15, 23, 42, 0.1);
$tx:   #0f172a;
$mu:   #64748b;
$rd:   14px;
$rds:  10px;

/* Base */
.article-editor {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  font-family: 'Cairo', 'Inter', system-ui, sans-serif;

  @media (max-width: 1100px) { padding: 4px 14px 22px; }
  @media (max-width: 680px)  { padding: 2px 8px 18px; }
}

.sr-only { position: absolute; width: 1px; height: 1px; clip: rect(0,0,0,0); overflow: hidden; }

/* ── Top Bar ──────────────────────────────────────────────────────────────── */
.editor-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 8px 0 20px;
  margin-bottom: 6px;
  flex-wrap: wrap;

  &__right { display: flex; align-items: center; gap: 14px; }
  &__left  { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
}

.topbar-back {
  display: flex; align-items: center; justify-content: center;
  width: 38px; height: 38px;
  border-radius: 11px;
  background: rgba($p, 0.06);
  color: $p;
  text-decoration: none;
  flex-shrink: 0;
  transition: background 0.15s;
  &:hover { background: rgba($p, 0.12); }
}

.topbar-title { font-size: 1.1rem; font-weight: 800; color: $tx; margin: 0 0 2px; }
.topbar-sub   { font-size: 0.78rem; color: $mu; margin: 0; }

.status-pill {
  padding: 4px 12px;
  border-radius: 20px;
  font-size: 0.78rem;
  font-weight: 700;
}

/* ── Buttons ──────────────────────────────────────────────────────────────── */
.btn {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 9px 20px;
  border-radius: 10px;
  font-weight: 700; font-size: 0.88rem; font-family: inherit;
  cursor: pointer; border: none; text-decoration: none;
  transition: filter 0.15s, transform 0.15s;

  &--primary {
    background: linear-gradient(135deg, $p, $pm);
    color: #fff;
    &:hover:not(:disabled) { filter: brightness(1.1); transform: translateY(-1px); }
    &:disabled { opacity: 0.6; cursor: not-allowed; }
  }

  &--ghost {
    background: #f8fafc;
    color: $mu;
    border: 1.5px solid $bd;
    &:hover { background: #f1f5f9; }
  }

  &--full { width: 100%; justify-content: center; padding: 13px; font-size: 0.95rem; }
}

.btn-spinner {
  width: 16px; height: 16px;
  border: 2px solid rgba(255,255,255,0.35);
  border-top-color: #fff;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

/* ── Layout ───────────────────────────────────────────────────────────────── */
.editor-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) clamp(320px, 24vw, 380px);
  gap: clamp(16px, 1.6vw, 30px);
  align-items: start;

  @media (max-width: 960px) { grid-template-columns: 1fr; }
}

.editor-main { min-width: 0; }

.editor-side {
  position: sticky;
  top: 86px;
  @media (max-width: 960px) { position: static; }
}

/* ── Card ─────────────────────────────────────────────────────────────────── */
.card {
  background: #fff;
  border-radius: 16px;
  border: 1px solid $bd;
  box-shadow: 0 8px 26px rgba(15,23,42,0.05);
  overflow: hidden;

  &--mb { margin-bottom: 16px; }

  &__header {
    display: flex; align-items: center; gap: 10px;
    padding: 14px 18px;
    border-bottom: 1px solid $bd;
    background: linear-gradient(180deg, rgba(248,250,252,0.94), rgba(248,250,252,0.72));

    &--btn {
      width: 100%; text-align: right; cursor: pointer;
      background: rgba(248,250,252,0.7);
      border: none; font-family: inherit;
      &:hover { background: rgba(248,250,252,1); }
    }
  }

  &__title { font-size: 0.88rem; font-weight: 700; color: $tx; margin: 0; flex: 1; }

  &__badge {
    font-size: 0.72rem; color: $mu;
    background: rgba(15,23,42,0.06);
    padding: 2px 8px; border-radius: 20px;
  }

  &__body {
    padding: 20px;
    &--cta { padding: 18px 20px; }
  }
}

.card-icon {
  width: 28px; height: 28px;
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;

  &--img     { background: rgba(var(--brand-primary-rgb),0.1); color: #6366f1; }
  &--content { background: rgba(16,185,129,0.1); color: #10b981; }
  &--faq     { background: rgba(245,158,11,0.1); color: #f59e0b; }
  &--pub     { background: rgba(139,92,246,0.1); color: #8b5cf6; }
  &--seo     { background: rgba(var(--brand-primary-rgb),0.1); color: $pm;     }
}

.chevron {
  color: $mu; transition: transform 0.2s; flex-shrink: 0;
  &--open { transform: rotate(180deg); }
}

/* ── Image Drop Zone ──────────────────────────────────────────────────────── */
.drop-zone {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  gap: 6px;
  padding: 50px 20px;
  border: 2px dashed rgba($p, 0.2);
  border-radius: 12px;
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
  text-align: center;

  &:hover, &--active {
    border-color: $pm;
    background: rgba($pm, 0.03);

    .drop-zone__icon-wrap { color: $pm; transform: translateY(-3px); }
  }

  &__icon-wrap {
    color: rgba($p, 0.3);
    margin-bottom: 8px;
    transition: color 0.2s, transform 0.2s;
  }

  &__title { font-size: 0.92rem; font-weight: 700; color: $tx; margin: 0; }

  &__or {
    font-size: 0.78rem; color: $mu; margin: 2px 0;
    position: relative;
    &::before, &::after {
      content: '';
      position: absolute;
      top: 50%;
      width: 40px;
      height: 1px;
      background: $bd;
    }
    &::before { right: calc(100% + 8px); }
    &::after  { left:  calc(100% + 8px); }
  }

  &__btn {
    display: inline-block;
    padding: 7px 18px;
    background: linear-gradient(135deg, $p, $pm);
    color: #fff;
    border-radius: 8px;
    font-size: 0.83rem;
    font-weight: 700;
    margin: 2px 0 8px;
  }

  &__hint { font-size: 0.75rem; color: $mu; margin: 0; }
}

/* ── Image Preview ────────────────────────────────────────────────────────── */
.img-preview {
  position: relative;
  border-radius: 12px;
  overflow: hidden;
  aspect-ratio: 16/9;
  background: #f1f5f9;

  &__img { width: 100%; height: 100%; object-fit: cover; display: block; }

  &__actions {
    position: absolute; inset: 0;
    background: rgba(0,0,0,0);
    display: flex; align-items: center; justify-content: center; gap: 10px;
    transition: background 0.2s;

    .img-preview:hover & { background: rgba(0,0,0,0.45); }
  }

  &__filename {
    position: absolute; bottom: 8px; right: 8px;
    background: rgba(0,0,0,0.6); color: #fff;
    font-size: 0.72rem; padding: 3px 8px; border-radius: 6px;
    max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
  }
}

.img-action {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px;
  border-radius: 8px; font-size: 0.83rem; font-weight: 700; font-family: inherit;
  cursor: pointer; border: none; color: #fff;
  opacity: 0; transform: translateY(6px);
  transition: opacity 0.2s, transform 0.2s;

  .img-preview:hover & { opacity: 1; transform: translateY(0); }

  &--change {
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(4px);
    border: 1px solid rgba(255,255,255,0.3) !important;
    &:hover { background: rgba(255,255,255,0.35); }
  }

  &--delete {
    background: rgba(239,68,68,0.85);
    &:hover { background: #ef4444; }
  }
}

/* ── Fields ───────────────────────────────────────────────────────────────── */
.field-row { margin-bottom: 16px; &--sm { margin-bottom: 12px; } }
.field-label {
  display: flex; align-items: center; gap: 6px;
  font-size: 0.82rem; font-weight: 700; color: #334155;
  margin-bottom: 6px;
}
.hint-text { font-size: 0.73rem; color: $mu; font-weight: 400; }
.req { color: #ef4444; }

.f-input {
  width: 100%; box-sizing: border-box;
  padding: 10px 13px;
  border: 1.5px solid rgba(15,23,42,0.12);
  border-radius: 10px;
  font-size: 0.88rem; font-family: inherit; color: $tx;
  background: #fcfdff;
  outline: none;
  transition: border-color 0.18s, box-shadow 0.18s, background 0.18s;

  &::placeholder { color: #a8b5c8; }

  &:focus {
    border-color: $pm;
    box-shadow: 0 0 0 3px rgba($pm, 0.1);
    background: #fff;
  }

  &--xl { padding: 13px 16px; font-size: 1rem; font-weight: 600; border-radius: 11px; }
  &--sm { font-size: 0.83rem; padding: 8px 12px; }

  &--code {
    resize: vertical;
    min-height: 400px;
    line-height: 1.75;
    font-size: 0.87rem;
    font-family: var(--ds-font-family);
  }

  &--sm-area {
    resize: vertical;
    min-height: 80px;
    line-height: 1.65;
    font-size: 0.85rem;
  }

  &--select {
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'%3E%3Cpath d='M1 1L6 7L11 1' stroke='%2364748b' stroke-width='1.5' stroke-linecap='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: left 12px center;
    padding-left: 34px;
    cursor: pointer;
  }

  &--err {
    border-color: #ef4444 !important;
    background: #fff5f5 !important;
    &:focus { box-shadow: 0 0 0 3px rgba(239,68,68,0.1) !important; }
  }
}

.err-msg {
  font-size: 0.77rem; color: #ef4444;
  margin: 5px 0 0;
  display: flex; align-items: center; gap: 3px;
  &::before { content: '⚠ '; }
}

/* ── Slug ─────────────────────────────────────────────────────────────────── */
.slug-wrap {
  display: flex; align-items: stretch;
  border: 1.5px solid rgba(15,23,42,0.12);
  border-radius: 10px; overflow: hidden;
  background: #fafbfc;
  transition: border-color 0.18s, box-shadow 0.18s;

  &:focus-within {
    border-color: $pm;
    box-shadow: 0 0 0 3px rgba($pm, 0.1);
  }

  &--err { border-color: #ef4444 !important; }
}

.slug-prefix {
  padding: 10px 11px;
  background: rgba(15,23,42,0.04);
  border-left: 1.5px solid rgba(15,23,42,0.1);
  font-size: 0.8rem; color: $mu;
  display: flex; align-items: center;
  white-space: nowrap; direction: ltr; flex-shrink: 0;
}

.slug-input {
  flex: 1; border: none; background: transparent;
  padding: 10px 12px;
  font-size: 0.87rem; font-family: var(--ds-font-family); color: $tx;
  outline: none;
  direction: ltr;
}

/* ── Status Tabs ──────────────────────────────────────────────────────────── */
.status-tabs { display: flex; gap: 6px; }

.stab {
  flex: 1; padding: 7px 4px;
  border: 1.5px solid $bd;
  border-radius: 9px;
  background: #fafbfc;
  font-size: 0.78rem; font-weight: 700; font-family: inherit;
  cursor: pointer; color: $mu;
  transition: all 0.15s;

  &--draft.stab--on     { border-color: #475569; color: #1e293b; background: #f1f5f9; }
  &--published.stab--on { border-color: #16a34a; color: #15803d; background: #f0fdf4; }
  &--archived.stab--on  { border-color: #d97706; color: #92400e; background: #fffbeb; }

  &:hover:not(.stab--on) { border-color: rgba($p,0.3); color: $p; }
}

/* ── CTA ──────────────────────────────────────────────────────────────────── */
.cta-row {
  display: flex; align-items: center; justify-content: space-between; gap: 12px;
}

.cta-info { display: flex; align-items: center; gap: 10px; }

.cta-ico {
  width: 34px; height: 34px;
  border-radius: 9px;
  background: rgba($p, 0.08); color: $p;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}

.cta-name { font-size: 0.86rem; font-weight: 700; color: $tx; margin: 0 0 2px; }
.cta-sub  { font-size: 0.73rem; color: $mu; margin: 0; }

/* ── Toggle Switch ────────────────────────────────────────────────────────── */
.sw {
  position: relative; display: inline-block; cursor: pointer;
  width: 44px; height: 24px; flex-shrink: 0;

  &__in { position: absolute; opacity: 0; width: 0; height: 0; }

  &__tr {
    display: block; width: 44px; height: 24px;
    background: #e2e8f0; border-radius: 12px;
    transition: background 0.2s;
    position: relative;

    &::after {
      content: '';
      position: absolute;
      top: 3px; right: 3px;
      width: 18px; height: 18px;
      background: #fff;
      border-radius: 50%;
      box-shadow: 0 1px 4px rgba(0,0,0,0.15);
      transition: transform 0.2s;
    }
  }

  &__in:checked ~ &__tr {
    background: linear-gradient(135deg, $p, $pm);
    &::after { transform: translateX(-20px); }
  }
}

.cta-expand {
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid $bd;
}

.cta-demo {
  background: rgba($p, 0.04);
  border-radius: 10px;
  padding: 12px;
  text-align: center;
  margin-top: 8px;

  &__lbl { font-size: 0.73rem; color: $mu; margin: 0 0 8px; }

  &__btn {
    display: inline-flex; align-items: center; justify-content: center;
    padding: 9px 22px;
    background: linear-gradient(135deg, $p, $pm);
    color: #fff; border-radius: 9px;
    font-weight: 800; font-size: 0.88rem;
  }
}

/* ── FAQ ──────────────────────────────────────────────────────────────────── */
.faq-empty-note {
  font-size: 0.84rem; color: $mu; text-align: center;
  padding: 12px 0 8px; line-height: 1.6; margin: 0;
}

.faq-item {
  display: flex; align-items: flex-start; gap: 10px;
  padding: 16px;
  background: rgba(248,250,252,0.8);
  border: 1px solid $bd;
  border-radius: 12px;
  margin-bottom: 10px;
}

.faq-num {
  width: 24px; height: 24px;
  border-radius: 7px;
  background: $p; color: #fff;
  font-size: 0.73rem; font-weight: 800;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0; margin-top: 3px;
}

.faq-fields { flex: 1; }

.faq-del {
  width: 26px; height: 26px;
  display: flex; align-items: center; justify-content: center;
  background: rgba(239,68,68,0.08);
  border: none; border-radius: 7px; color: #ef4444;
  cursor: pointer; flex-shrink: 0; margin-top: 3px;
  transition: background 0.15s;
  &:hover { background: rgba(239,68,68,0.18); }
}

.faq-add {
  display: flex; align-items: center; gap: 8px;
  width: 100%; padding: 10px;
  border: 1.5px dashed rgba($p, 0.22);
  border-radius: 10px; background: transparent;
  color: $p; font-size: 0.84rem; font-weight: 700; font-family: inherit;
  cursor: pointer; justify-content: center; margin-top: 4px;
  transition: background 0.15s, border-color 0.15s;
  &:hover { background: rgba($p, 0.04); border-color: rgba($p, 0.4); }
}

/* ── Transition ───────────────────────────────────────────────────────────── */
.slide-enter-active, .slide-leave-active { transition: opacity 0.2s, transform 0.2s; }
.slide-enter-from, .slide-leave-to { opacity: 0; transform: translateY(-6px); }

/* ── Price ────────────────────────────────────────────────────────────────── */
.price-toggle {
  margin: 14px 0 10px;
}

.price-toggle__opts {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
}

.price-opt {
  display: flex; align-items: center; gap: 6px; justify-content: center;
  padding: 8px 10px;
  border: 1.5px solid $bd; border-radius: 9px;
  background: #fafbfc; color: $mu;
  font-size: 0.82rem; font-weight: 700; font-family: inherit;
  cursor: pointer; transition: all 0.15s;

  &--on { border-color: $p; color: $p; background: rgba($p, 0.06); }
  &:hover:not(.price-opt--on) { border-color: rgba($p, 0.3); }
}

.price-fields {
  padding-top: 12px;
  border-top: 1px solid $bd;
  margin-top: 4px;
}

.price-input-wrap {
  display: flex; gap: 6px;

  .f-input { flex: 1; }
}

@media (min-width: 1600px) {
  .editor-layout { gap: 34px; }
  .card__body { padding: 22px; }
}

.price-currency {
  width: 76px; flex-shrink: 0;
  padding: 8px 8px; border: 1.5px solid rgba(15,23,42,0.12);
  border-radius: 10px; font-size: 0.83rem; font-family: inherit;
  background: #fafbfc; color: $tx; outline: none;
  appearance: none; cursor: pointer; text-align: center;

  &:focus { border-color: $pm; }
}
</style>
