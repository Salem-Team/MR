<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { ROUTES } from '@/routes/app-paths'

definePage({ meta: { layout: 'default' } })

const props = defineProps<{
  accessSlugs?: string[]
}>()

const page = usePage()
const { hasPermission } = usePermission()

const articleSectionLabel = computed(() => {
  const raw = (page.props as { blog_section?: { section_label?: string } }).blog_section?.section_label
  const s = typeof raw === 'string' ? raw.trim() : ''
  return s || 'مقالات الموقع'
})

const accessSlugsResolved = computed(() =>
  Array.isArray(props.accessSlugs) && props.accessSlugs.length > 0
    ? props.accessSlugs
    : [],
)

interface HubCard {
  id: string
  publicSectionId: string
  publicAnchor?: string
  title: string
  description: string
  icon: string
  to: string
  viewPermission: string
  editPermissions?: string[]
}

const baseCards = computed<HubCard[]>(() => {
  const label = articleSectionLabel.value
  return [
    {
      id: 'contact-infos',
      publicSectionId: 'header-footer',
      publicAnchor: '#main-nav',
      title: 'معلومات الاتصال (الهيدر والفوتر)',
      description: 'أرقام الهاتف، واتساب، البريد، العنوان — تظهر في الشريط العلوي وبطاقات التواصل.',
      icon: 'tabler-phone',
      to: ROUTES.SITE_CONTACT_INFOS,
      viewPermission: 'site.contact_infos.view',
      editPermissions: ['site.contact_infos.edit', 'site.contact_infos.create'],
    },
    {
      id: 'site-services',
      publicSectionId: 'services',
      publicAnchor: '#services',
      title: 'خدمات الموقع',
      description: 'قائمة الخدمات في الصفحة الرئيسية وصفحة الخدمات العامة.',
      icon: 'tabler-briefcase',
      to: ROUTES.SITE_SERVICES,
      viewPermission: 'site.services.view',
      editPermissions: ['site.services.edit', 'site.services.create'],
    },
    {
      id: 'resource-articles',
      publicSectionId: 'articles',
      publicAnchor: '#articles',
      title: label,
      description: `المقالات المنشورة المعروضة في قسم «${label}» على الصفحة الرئيسية وصفحة الموارد.`,
      icon: 'tabler-article',
      to: ROUTES.SITE_RESOURCE_ARTICLES,
      viewPermission: 'site.resource_articles.view',
      editPermissions: ['site.resource_articles.edit', 'site.resource_articles.create'],
    },
    {
      id: 'blog-settings',
      publicSectionId: 'articles',
      publicAnchor: '#articles',
      title: `إعدادات قسم ${label}`,
      description: `عنوان القسم والوصف أسفل «${label}» على الصفحة الرئيسية.`,
      icon: 'tabler-settings',
      to: ROUTES.SITE_BLOG_SETTINGS,
      viewPermission: 'site.blog_settings.edit',
      editPermissions: ['site.blog_settings.edit'],
    },
    {
      id: 'article-leads',
      publicSectionId: 'articles',
      publicAnchor: '#articles',
      title: `العملاء المحتملون (${label})`,
      description: 'طلبات التواصل المرتبطة بمقالات الموارد.',
      icon: 'tabler-user-plus',
      to: ROUTES.SITE_ARTICLE_LEADS,
      viewPermission: 'site.article_leads.view',
      editPermissions: ['site.article_leads.delete'],
    },
    {
      id: 'landing-contacts',
      publicSectionId: 'contact',
      publicAnchor: '#contact',
      title: 'رسائل نموذج «تواصل معنا»',
      description: 'الرسائل المرسلة من الصفحة الرئيسية.',
      icon: 'tabler-mail',
      to: ROUTES.LANDING_CONTACTS,
      viewPermission: 'landing.contacts.view',
      editPermissions: ['landing.contacts.edit', 'landing.contacts.delete'],
    },
    {
      id: 'landing-trust',
      publicSectionId: 'trust',
      publicAnchor: '#trust',
      title: 'قسم يثق بنا',
      description: 'العنوان وشعارات الشركات في منتصف الصفحة.',
      icon: 'tabler-building-community',
      to: ROUTES.LANDING_TRUST,
      viewPermission: 'landing.trusted.view',
      editPermissions: ['landing.trusted.edit', 'landing.trusted.create', 'landing.trusted.delete'],
    },
    {
      id: 'landing-about',
      publicSectionId: 'about',
      publicAnchor: '#about',
      title: 'محتوى الصفحة الرئيسية',
      description: 'الهيرو، من نحن، لماذا نحن، عناوين الخدمات والمنهجية، CTA، والتواصل — مع أيقونات قابلة للتعديل.',
      icon: 'tabler-home-edit',
      to: ROUTES.LANDING_ABOUT,
      viewPermission: 'landing.about.view',
      editPermissions: ['landing.about.edit', 'landing.about.create', 'landing.about.delete'],
    },
    {
      id: 'landing-stats',
      publicSectionId: 'stats',
      publicAnchor: '#stats-title',
      title: 'قسم أرقامنا تتحدث',
      description: 'العناوين، شريط الثقة، وبطاقات الإحصاءات.',
      icon: 'tabler-chart-infographic',
      to: ROUTES.LANDING_STATS,
      viewPermission: 'landing.stats.view',
      editPermissions: ['landing.stats.edit', 'landing.stats.create', 'landing.stats.delete'],
    },
    {
      id: 'landing-footer',
      publicSectionId: 'footer',
      publicAnchor: undefined,
      title: 'الفوتر والخريطة',
      description: 'العناوين، النصوص، تضمين الخريطة، والاعتماد.',
      icon: 'tabler-layout-bottombar',
      to: ROUTES.LANDING_FOOTER,
      viewPermission: 'landing.footer.view',
      editPermissions: ['landing.footer.edit'],
    },
  ]
})

const search = ref('')

const filteredCards = computed(() => {
  const q = search.value.trim().toLowerCase()
  const list = baseCards.value
  if (!q)
    return list
  return list.filter(
    c =>
      c.title.toLowerCase().includes(q)
      || c.description.toLowerCase().includes(q)
      || c.publicSectionId.includes(q),
  )
})

const openableCount = computed(() => baseCards.value.filter(c => hasPermission(c.viewPermission)).length)

function canOpen(card: HubCard): boolean {
  return hasPermission(card.viewPermission)
}

function canEditAny(card: HubCard): boolean {
  const slugs = card.editPermissions ?? []
  return slugs.some(s => hasPermission(s))
}
</script>

<template>
  <Head title="مركز محتوى الموقع" />
  <div dir="rtl" class="site-admin-fill">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-5">
      <div>
        <div class="d-flex align-center gap-3 mb-2">
          <VAvatar color="primary" variant="tonal" size="44" rounded="lg">
            <VIcon icon="tabler-layout-dashboard" size="24" />
          </VAvatar>
          <h1 class="text-h5 font-weight-bold mb-0">
            مركز محتوى الموقع
          </h1>
        </div>
        <p class="text-body-2 text-medium-emphasis mb-0" style="max-width: 44rem;">
          خريطة لكل ما يظهر على الصفحة الرئيسية للموقع العام وما يقابله من شاشات الإدارة. الوصول إلى هذه الصفحة يتطلب
          <strong>إحدى</strong>
          صلاحيات المحتوى المذكورة في الأسفل؛ كل بطاقة ما زالت محمية بصلاحيتها الخاصة.
        </p>
      </div>
      <div class="d-flex flex-wrap gap-2 align-center">
        <VChip color="primary" variant="tonal" size="large">
          {{ openableCount }} / {{ baseCards.length }} أدوات متاحة لك
        </VChip>
      </div>
    </div>

    <VTextField
      v-model="search"
      density="comfortable"
      variant="outlined"
      clearable
      hide-details="auto"
      class="mb-4"
      placeholder="بحث في العناوين والوصف…"
      prepend-inner-icon="tabler-search"
    />

    <VAlert type="info" variant="tonal" class="mb-4" border="start">
      <div class="text-body-2">
        <strong>معاينة عامة:</strong>
        <a class="text-primary ms-1" href="/" target="_blank" rel="noopener noreferrer">الصفحة الرئيسية</a>
        ·
        <a class="text-primary" href="/services" target="_blank" rel="noopener noreferrer">الخدمات</a>
        ·
        <a class="text-primary" href="/resources" target="_blank" rel="noopener noreferrer">الموارد</a>
      </div>
    </VAlert>

    <VExpansionPanels variant="accordion" class="mb-6">
      <VExpansionPanel value="static">
        <VExpansionPanelTitle class="text-body-1 font-weight-medium">
          <VIcon icon="tabler-code" size="20" class="me-2" start />
          أقسام النص الثابت (محرّرة من الكود حالياً)
        </VExpansionPanelTitle>
        <VExpansionPanelText class="text-body-2 text-medium-emphasis">
          <p class="mb-2">
            العناوين والفقرات التالية مضمّنة في ملف Vue للّاندينغ ولا تملك بعد جدول إعدادات في لوحة التحكم:
            <strong>الهيرو</strong>
            (<code>#hero</code>)،
            <strong>من نحن</strong>
            (<code>#about</code>)،
            <strong>لماذا نحن</strong>
            (<code>#why-us</code>).
          </p>
          <p class="mb-0">
            المسار في المشروع:
            <code>resources/js/Pages/pages/front-pages/landing-page/index.vue</code>
          </p>
        </VExpansionPanelText>
      </VExpansionPanel>
    </VExpansionPanels>

    <VRow>
      <VCol
        v-for="card in filteredCards"
        :key="card.id"
        cols="12"
        sm="6"
        lg="4"
      >
        <VCard
          :variant="canOpen(card) ? 'elevated' : 'outlined'"
          class="h-100 landing-content-hub-card"
          :class="{ 'opacity-75': !canOpen(card) }"
        >
          <VCardItem>
            <template #prepend>
              <VAvatar color="primary" variant="tonal" size="44" rounded>
                <VIcon :icon="card.icon" size="26" />
              </VAvatar>
            </template>
            <VCardTitle class="text-wrap text-body-1 py-0">
              {{ card.title }}
            </VCardTitle>
            <template #append>
              <VChip v-if="canEditAny(card)" size="small" color="success" variant="tonal">
                تعديل
              </VChip>
              <VChip v-else-if="canOpen(card)" size="small" variant="outlined">
                عرض
              </VChip>
              <VChip v-else size="small" color="error" variant="tonal">
                لا صلاحية
              </VChip>
            </template>
          </VCardItem>
          <VCardText class="text-body-2 text-medium-emphasis">
            {{ card.description }}
            <div class="mt-2 text-caption text-disabled d-flex flex-wrap gap-x-2 gap-y-1">
              <span>مرجع الصفحة: <code>{{ card.publicSectionId }}</code></span>
              <span v-if="card.publicAnchor">· <code>{{ card.publicAnchor }}</code></span>
            </div>
          </VCardText>
          <VCardActions class="px-4 pb-4">
            <VBtn
              v-if="canOpen(card)"
              color="primary"
              variant="flat"
              block
              prepend-icon="tabler-arrow-right"
              @click="router.visit(card.to)"
            >
              فتح الإدارة
            </VBtn>
            <VTooltip v-else location="top">
              <template #activator="{ props: tip }">
                <span v-bind="tip" class="d-block w-100">
                  <VBtn block disabled variant="outlined">
                    يتطلب: {{ card.viewPermission }}
                  </VBtn>
                </span>
              </template>
              <span>اطلب من مدير النظام منح صلاحية العرض أو التعديل المناسبة.</span>
            </VTooltip>
          </VCardActions>
        </VCard>
      </VCol>

      <VCol v-if="filteredCards.length === 0" cols="12">
        <DsEmptyState
          compact
          title="لا توجد نتائج"
          :description="`لا توجد أدوات تطابق «${search}». جرّب البحث بكلمة مختلفة.`"
          icon="tabler-search-off"
        >
          <VBtn variant="tonal" color="secondary" @click="search = ''">
            مسح البحث
          </VBtn>
        </DsEmptyState>
      </VCol>
    </VRow>

    <VExpansionPanels v-if="accessSlugsResolved.length" variant="accordion" class="mt-8">
      <VExpansionPanel value="perms">
        <VExpansionPanelTitle class="text-body-2 text-medium-emphasis">
          صلاحيات فتح هذا المركز (أيّها تكفي)
        </VExpansionPanelTitle>
        <VExpansionPanelText>
          <div class="d-flex flex-wrap gap-1">
            <VChip
              v-for="slug in accessSlugsResolved"
              :key="slug"
              size="small"
              variant="outlined"
              class="font-monospace"
            >
              {{ slug }}
            </VChip>
          </div>
        </VExpansionPanelText>
      </VExpansionPanel>
    </VExpansionPanels>
  </div>
</template>

<style scoped lang="scss">
.landing-content-hub-card {
  transition: box-shadow 0.2s ease, transform 0.2s ease;
}

.landing-content-hub-card:hover:not(.opacity-75) {
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
}
</style>
