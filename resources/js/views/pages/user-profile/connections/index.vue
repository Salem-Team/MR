<script setup lang="ts">
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { digitsOnly, telUri, whatsappUri } from '@/utils/phone-actions'

interface ProfileConnection {
  id: number
  kind: 'user' | 'client' | 'admin'
  name: string
  subtitle?: string
  phone?: string | null
  email?: string | null
  role_label?: string
  shared_projects?: Array<{ id: number; name: string; code?: string | null }>
  project_names_line?: string
}

interface ConnectionsCategory {
  key: string
  title: string
  subtitle: string
  icon: string
  color: string
  contacts: ProfileConnection[]
}

const props = defineProps<{
  connectionsTabData: {
    categories: ConnectionsCategory[]
    stats: {
      projects_count: number
      colleagues_count: number
      clients_count: number
      admins_count: number
    }
  } | null
}>()

const data = computed(() => props.connectionsTabData)

const statCards = computed(() => {
  const s = data.value?.stats
  if (!s)
    return []
  return [
    { label: 'مشاريعك النشطة', value: s.projects_count, icon: 'tabler-layout-grid', color: 'primary' },
    { label: 'زملاء', value: s.colleagues_count, icon: 'tabler-users-group', color: 'primary' },
    { label: 'عملاء', value: s.clients_count, icon: 'tabler-building', color: 'success' },
    { label: 'إدارة', value: s.admins_count, icon: 'tabler-shield-check', color: 'secondary' },
  ]
})

const categories = computed(() => data.value?.categories ?? [])

function initials(name: string): string {
  const p = (name || '?').trim().split(/\s+/).filter(Boolean)
  if (p.length >= 2)
    return (p[0]![0]! + p[1]![0]!).toUpperCase()
  return (p[0] || '?').slice(0, 2).toUpperCase()
}

function openProject(id: number) {
  router.visit(`/work/projects/${id}`)
}

function openClient(id: number) {
  router.visit(`/clients/${id}`)
}

/** نص افتراضي لرسالة واتساب (يمكن تعديله لاحقاً من الإعدادات) */
const whatsappGreeting = 'مرحباً، تواصل من لوحة النظام.'
</script>

<template>
  <div class="connections-tab" dir="rtl">
    <section v-if="data" class="connections-hero mb-6">
      <div class="connections-hero__inner">
        <div class="connections-hero__text">
          <h2 class="connections-hero__title text-h5 font-weight-bold mb-1">
            دفتر الاتصالات
          </h2>
          <p class="connections-hero__sub text-body-2 text-medium-emphasis mb-0">
            أرقام حقيقية من مشاريعك: الزملاء، عملاء المشاريع، وقنوات الإدارة — اتصال أو واتساب بضغطة.
          </p>
        </div>
        <div class="connections-stats mt-4" role="list" aria-label="ملخص الاتصالات">
          <div
            v-for="card in statCards"
            :key="card.label"
            class="stat-pill-wrap"
            role="listitem"
          >
            <VCard class="stat-pill h-100" variant="tonal" :color="card.color" rounded="xl" elevation="0">
              <VCardText class="pa-3 pa-sm-4 text-center">
                <VIcon :icon="card.icon" size="22" class="mb-1 opacity-90" />
                <div class="stat-pill__value font-weight-black leading-tight">
                  {{ card.value }}
                </div>
                <div class="text-caption text-medium-emphasis stat-pill__label">
                  {{ card.label }}
                </div>
              </VCardText>
            </VCard>
          </div>
        </div>
      </div>
    </section>

    <VAlert
      v-if="!data"
      type="info"
      variant="tonal"
      class="mb-6"
      rounded="lg"
    >
      جاري تحميل جهات الاتصال… إن استمرت المشكلة أعد فتح التبويب.
    </VAlert>

    <VAlert
      v-else-if="data.stats.projects_count === 0"
      type="warning"
      variant="tonal"
      class="mb-6"
      rounded="lg"
      prominent
    >
      لا توجد مشاريع مرتبطة بحسابك حالياً — عند إضافتك كعضو فريق أو مدير ملف ستظهر هنا أرقام الزملاء والعملاء تلقائياً. يمكنك دائماً التواصل مع الإدارة من القسم أدناه إن وُجدت.
    </VAlert>

    <template v-if="data && categories.length">
      <section
        v-for="cat in categories"
        :key="cat.key"
        class="connection-category mb-8"
      >
        <div class="connection-category__head d-flex flex-wrap align-center gap-3 mb-4">
          <VAvatar :color="cat.color" variant="tonal" size="44" rounded="lg" class="category-head-avatar">
            <VIcon :icon="cat.icon" size="24" />
          </VAvatar>
          <div class="flex-grow-1 min-w-0 category-head-text">
            <h3 class="font-weight-bold mb-1 mb-sm-0 category-head-title">
              {{ cat.title }}
            </h3>
            <p class="text-medium-emphasis mb-0 category-head-sub">
              {{ cat.subtitle }}
            </p>
          </div>
          <VChip size="small" variant="outlined" :color="cat.color" class="category-head-chip flex-shrink-0">
            {{ cat.contacts.length }} جهة
          </VChip>
        </div>

        <VRow v-if="cat.contacts.length" dense>
          <VCol
            v-for="c in cat.contacts"
            :key="`${cat.key}-${c.kind}-${c.id}`"
            cols="12"
            sm="6"
            lg="4"
          >
            <VCard class="contact-card h-100" elevation="0" rounded="xl" variant="outlined">
              <VCardText class="pa-4 pa-sm-5">
                <div class="d-flex align-start gap-3">
                  <VAvatar :color="cat.color" variant="tonal" size="52" rounded="lg" class="flex-shrink-0">
                    <span class="text-h6 font-weight-bold">{{ initials(c.name) }}</span>
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <div class="d-flex flex-wrap align-center gap-2 mb-1">
                      <span class="text-subtitle-1 font-weight-bold text-truncate">{{ c.name }}</span>
                      <VChip v-if="c.role_label" size="x-small" variant="flat" :color="cat.color">
                        {{ c.role_label }}
                      </VChip>
                    </div>
                    <p v-if="c.subtitle" class="text-caption text-medium-emphasis text-truncate mb-2">
                      {{ c.subtitle }}
                    </p>
                    <div v-if="c.phone" class="d-flex align-center gap-2 mb-2">
                      <VIcon icon="tabler-phone" size="18" class="text-medium-emphasis flex-shrink-0" />
                      <span class="text-body-2 font-weight-medium" dir="ltr">{{ c.phone }}</span>
                    </div>
                    <div v-if="c.project_names_line && (c.kind === 'user' || c.kind === 'client')" class="text-caption text-medium-emphasis mb-3 shared-projects-line">
                      <span class="font-weight-medium text-high-emphasis">مشاريع مشتركة:</span>
                      {{ c.project_names_line }}
                    </div>

                    <div v-if="c.shared_projects?.length && c.kind === 'client'" class="d-flex flex-wrap gap-1 mb-3">
                      <VChip
                        v-for="p in c.shared_projects.slice(0, 4)"
                        :key="p.id"
                        size="x-small"
                        variant="tonal"
                        color="success"
                        class="cursor-pointer"
                        @click="openProject(p.id)"
                      >
                        {{ p.name }}
                      </VChip>
                      <VChip v-if="c.shared_projects.length > 4" size="x-small" variant="text">
                        +{{ c.shared_projects.length - 4 }}
                      </VChip>
                    </div>

                    <div class="contact-actions d-flex flex-wrap gap-2 mt-2">
                      <VBtn
                        :href="telUri(c.phone) || undefined"
                        tag="a"
                        size="small"
                        color="primary"
                        variant="flat"
                        prepend-icon="tabler-phone-call"
                        rounded="lg"
                        :disabled="!digitsOnly(c.phone)"
                      >
                        اتصال
                      </VBtn>
                      <VBtn
                        :href="whatsappUri(c.phone, whatsappGreeting) || undefined"
                        tag="a"
                        target="_blank"
                        rel="noopener noreferrer"
                        size="small"
                        color="success"
                        variant="tonal"
                        prepend-icon="tabler-brand-whatsapp"
                        rounded="lg"
                        :disabled="!digitsOnly(c.phone)"
                      >
                        واتساب
                      </VBtn>
                      <VBtn
                        v-if="c.email"
                        :href="`mailto:${c.email}`"
                        tag="a"
                        size="small"
                        variant="text"
                        prepend-icon="tabler-mail"
                        rounded="lg"
                      >
                        بريد
                      </VBtn>
                      <VBtn
                        v-if="c.kind === 'client'"
                        size="small"
                        variant="text"
                        prepend-icon="tabler-building"
                        rounded="lg"
                        @click="openClient(c.id)"
                      >
                        ملف العميل
                      </VBtn>
                    </div>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VCard
          v-else
          variant="tonal"
          color="surface-variant"
          class="pa-6 text-center"
          rounded="xl"
          elevation="0"
        >
          <VIcon :icon="cat.icon" size="40" class="mb-2 opacity-40" />
          <p class="text-body-2 text-medium-emphasis mb-0">
            لا توجد جهات في هذه الفئة حالياً.
          </p>
        </VCard>
      </section>
    </template>
  </div>
</template>

<style scoped lang="scss">
$conn-bp: 600px;

.connections-tab {
  padding: 0 0 max(20px, env(safe-area-inset-bottom, 0px));
  max-width: 1200px;
  margin-inline: auto;
}

.connections-hero {
  margin-bottom: 1.25rem !important;
  @media (min-width: $conn-bp) {
    margin-bottom: 1.5rem !important;
  }
}

.connections-hero__inner {
  padding: 16px 14px 10px;
  border-radius: 18px;
  @media (min-width: $conn-bp) {
    padding: 20px 20px 8px;
    border-radius: 20px;
  }
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.12) 0%,
    rgba(var(--v-theme-surface), 1) 48%,
    rgba(var(--v-theme-success), 0.06) 100%
  );
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.connections-hero__title {
  letter-spacing: -0.02em;
  font-size: 1.1rem;
  @media (min-width: $conn-bp) {
    font-size: 1.25rem;
  }
}

.connections-hero__sub {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
  line-height: 1.45;
  @media (min-width: $conn-bp) {
    -webkit-line-clamp: unset;
    display: block;
    overflow: visible;
  }
}

.connections-stats {
  display: flex;
  flex-wrap: nowrap;
  gap: 10px;
  overflow-x: auto;
  overflow-y: hidden;
  padding: 6px 4px 14px;
  margin-inline: -6px;
  padding-inline: 8px;
  scroll-snap-type: x mandatory;
  scroll-padding-inline: 8px;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: thin;
  overscroll-behavior-x: contain;
  @media (min-width: $conn-bp) {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    overflow: visible;
    margin-inline: 0;
    padding: 0 0 4px;
    gap: 12px;
    scroll-snap-type: none;
  }
}

.stat-pill-wrap {
  flex: 0 0 auto;
  width: min(46vw, 168px);
  scroll-snap-align: start;
  @media (min-width: $conn-bp) {
    width: auto;
    min-width: 0;
  }
}

.stat-pill__value {
  font-size: 1.35rem;
  @media (min-width: $conn-bp) {
    font-size: 1.5rem;
  }
}

.stat-pill__label {
  line-height: 1.25;
  display: block;
  margin-top: 2px;
}

.stat-pill {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.connection-category__head {
  padding-bottom: 10px;
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  @media (max-width: #{$conn-bp - 1px}) {
    .category-head-chip {
      width: 100%;
      justify-content: center;
    }
    .category-head-avatar {
      align-self: flex-start;
    }
  }
}

.category-head-title {
  font-size: 1rem;
  line-height: 1.35;
  @media (min-width: $conn-bp) {
    font-size: 1.15rem;
  }
}

.category-head-sub {
  font-size: 0.75rem;
  line-height: 1.4;
  @media (min-width: $conn-bp) {
    font-size: 0.8125rem;
  }
}

.shared-projects-line {
  display: -webkit-box;
  -webkit-line-clamp: 4;
  -webkit-box-orient: vertical;
  overflow: hidden;
  line-height: 1.45;
}

.contact-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  @media (hover: hover) {
    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.25) !important;
      box-shadow: 0 8px 28px rgba(0, 0, 0, 0.06);
    }
  }
  @media (max-width: #{$conn-bp - 1px}) {
    &:active {
      transform: scale(0.992);
    }
  }
}

.contact-actions {
  :deep(.v-btn) {
    text-transform: none;
    font-weight: 600;
    letter-spacing: 0;
    min-height: 44px;
  }
  @media (max-width: #{$conn-bp - 1px}) {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
    :deep(.v-btn) {
      width: 100%;
      min-height: 48px;
      justify-content: center;
    }
  }
}

@media (prefers-reduced-motion: reduce) {
  .contact-card:active {
    transform: none;
  }
}
</style>
