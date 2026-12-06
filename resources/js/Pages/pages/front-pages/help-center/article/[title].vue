<script setup lang="ts">
import { computed, ref } from 'vue'
import { useConfigStore } from '@core/stores/config'
import type { HelpCenterArticle } from '@db/pages/help-center/types'
import Footer from '@/views/front-pages/front-page-footer.vue'
import Navbar from '@/views/front-pages/front-page-navbar.vue'
import { sanitizeHtml } from '@/utils/sanitizeHtml'

const store = useConfigStore()

store.skin = 'default'
definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const { data: articleData, error: fetchError, isFetching, execute } = useApi<HelpCenterArticle>(
  '/pages/help-center/article',
  { immediate: true },
)

const sanitizedProductContent = computed(() => sanitizeHtml(articleData.value?.productContent))

/** Sidebar: filter mock article titles (client-side; instant on small lists). */
const articleSidebarQuery = ref('')

const filteredArticleList = computed(() => {
  const list = articleData.value?.articleList ?? []
  const q = articleSidebarQuery.value.trim().toLowerCase()
  if (q === '')
    return list
  return list.filter(title => String(title).toLowerCase().includes(q))
})

/** Split title into text + match runs for <mark> (index-based; no regex on user input). */
function splitTitleByQuery(title: string, rawQuery: string): { text: string; match: boolean }[] {
  const q = rawQuery.trim()
  const s = String(title)
  if (q === '')
    return [{ text: s, match: false }]

  const qLower = q.toLowerCase()
  const lower = s.toLowerCase()
  const out: { text: string; match: boolean }[] = []
  let pos = 0
  while (pos < s.length) {
    const idx = lower.indexOf(qLower, pos)
    if (idx === -1) {
      out.push({ text: s.slice(pos), match: false })
      break
    }
    if (idx > pos)
      out.push({ text: s.slice(pos, idx), match: false })
    const end = idx + q.length
    out.push({ text: s.slice(idx, end), match: true })
    pos = end
  }
  return out
}

const breadcrumbItems = computed(() => {
  const title = articleData.value?.title?.trim()
  return [
    {
      title: 'مركز المساعدة',
      to: { name: 'front-pages-help-center' },
      class: 'text-primary',
    },
    {
      title: title && title.length > 0 ? title : '…',
      disabled: true,
      class: 'text-medium-emphasis',
    },
  ]
})

function retryLoad() {
  void execute()
}
</script>

<template>
  <div class="bg-surface help-center-article">
    <!-- 👉 Navbar  -->
    <Navbar />

    <!-- 👉 Content -->
    <VContainer>
      <div
        v-if="isFetching && !articleData?.title"
        class="article-section article-section--state d-flex flex-column align-center justify-center ga-4"
        role="status"
        aria-live="polite"
      >
        <VProgressCircular
          indeterminate
          color="primary"
          size="48"
        />
        <span class="text-body-2 text-medium-emphasis">جاري تحميل المقال…</span>
      </div>

      <VAlert
        v-else-if="fetchError && !isFetching"
        type="error"
        variant="tonal"
        class="article-section article-section--state"
        border="start"
        role="alert"
        aria-live="assertive"
      >
        <div class="d-flex flex-column flex-sm-row align-sm-center ga-3 justify-space-between">
          <span class="text-body-2">تعذر تحميل المقال. تحقق من الاتصال ثم أعد المحاولة.</span>
          <VBtn
            variant="flat"
            color="primary"
            prepend-icon="tabler-refresh"
            class="align-self-stretch align-sm-auto"
            @click="retryLoad"
          >
            إعادة المحاولة
          </VBtn>
        </div>
      </VAlert>

      <div
        v-else-if="articleData?.title"
        class="article-section"
      >
        <VRow>
          <VCol
            cols="12"
            md="8"
          >
            <div>
              <VBreadcrumbs
                class="px-0 pb-2 pt-0 help-center-breadcrumbs"
                :items="breadcrumbItems"
              />
              <h4 class="text-h4 mb-2">
                {{ articleData?.title }}
              </h4>
              <div class="text-body-1">
                {{ articleData?.lastUpdated }}
              </div>
            </div>
            <VDivider class="my-6" />
            <!-- eslint-disable vue/no-v-html -- sanitized (DOMPurify) -->
            <div
              class="mb-6 text-body-1"
              v-html="sanitizedProductContent"
            />
            <VImg
              class="rounded-lg"
              :src="articleData?.productImg"
            />
            <p class="my-6 text-body-1">
              {{ articleData?.checkoutContent }}
            </p>
            <VImg
              class="rounded-lg"
              :src="articleData?.checkoutImg"
            />
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VTextField
              v-model="articleSidebarQuery"
              prepend-inner-icon="tabler-search"
              placeholder="بحث في المقالات…"
              class="mb-6"
              density="comfortable"
              hide-details="auto"
              clearable
              autocomplete="off"
              aria-label="تصفية قائمة المقالات"
            />
            <div>
              <!-- 👉 Article List  -->
              <h5
                class="text-h5 px-6 py-2 mb-4 rounded"
                style="background: rgba(var(--v-theme-on-surface), var(--v-hover-opacity));"
              >
                مقالات في هذا القسم
              </h5>
              <p
                v-if="articleSidebarQuery.trim() !== '' && filteredArticleList.length === 0"
                class="text-body-2 text-medium-emphasis px-2 py-4 text-center"
              >
                لا توجد مقالات تطابق البحث.
              </p>
              <VList
                v-else
                class="card-list help-center-article__sidebar-list"
              >
                <VListItem
                  v-for="(item, index) in filteredArticleList"
                  :key="`${item}-${index}`"
                  link
                  class="text-disabled"
                >
                  <template #append>
                    <VIcon
                      :icon="$vuetify.locale.isRtl ? 'tabler-chevron-left' : 'tabler-chevron-right'"
                      size="20"
                    />
                  </template>
                  <div class="text-body-1 text-high-emphasis help-center-article__title-line">
                    <template
                      v-for="(seg, si) in splitTitleByQuery(item, articleSidebarQuery)"
                      :key="si"
                    >
                      <mark
                        v-if="seg.match"
                        class="help-center-article__hl"
                      >{{ seg.text }}</mark>
                      <template v-else>
                        {{ seg.text }}
                      </template>
                    </template>
                  </div>
                </VListItem>
              </VList>
            </div>
          </VCol>
        </VRow>
      </div>

      <div
        v-else
        class="article-section article-section--state text-center text-body-1 text-medium-emphasis"
      >
        لا يوجد محتوى متاحًا لهذا المقال.
      </div>
    </VContainer>

    <!-- 👉 Footer  -->
    <Footer />
  </div>
</template>

<style lang="scss" scoped>
.article-section {
  margin-block: 10.5rem 5.25rem;
}

.article-section--state {
  min-height: 40vh;
}

@media (max-width: 600px) {
  .article-section {
    margin-block-start: 6rem;
  }

  .article-section--state {
    min-height: 35vh;
  }
}

.card-list {
  --v-card-list-gap: 1rem;
}

.help-center-article__sidebar-list {
  max-height: min(50dvh, 420px);
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  padding-inline-end: 2px;
}

.help-center-article__title-line {
  word-break: break-word;
}

mark.help-center-article__hl {
  background: rgba(var(--v-theme-primary), 0.22);
  color: inherit;
  font: inherit;
  padding: 0.08em 0.2em;
  border-radius: 4px;
}
</style>

<style lang="scss">
@media (max-width: 960px) and (min-width: 600px) {
  .help-center-article {
    .v-container {
      padding-inline: 2rem !important;
    }
  }
}

.help-center-breadcrumbs {
  &.v-breadcrumbs {
    .v-breadcrumbs-item {
      padding: 0 !important;

      &.v-breadcrumbs-item--disabled {
        opacity: 0.9;
      }
    }
  }
}
</style>
