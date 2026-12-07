<script setup lang="ts">
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { digitsOnly, telUri, whatsappUri } from '@/utils/phone-actions'

const props = defineProps<{
  projectsTabData: {
    projects: Array<{ id: number; name: string; code?: string; status?: string; progress?: number; client?: { id: number; name: string; phone?: string; email?: string } | null }>
    my_tasks: Array<{ id: number; name: string; status?: string; progress?: number; project?: { id: number; name: string; code?: string } | null }>
    team_with_me: Array<{
      user: { id: number; name: string; email?: string; phone?: string | null }
      project_names: string[]
      shared_projects?: Array<{ id: number; name: string; code?: string | null }>
      tasks_in_common: Array<{ task_id: number; task_name: string; project_name: string }>
    }>
    contacts: Array<{ type: string; id: number; name: string; company?: string; phone?: string; email?: string; label?: string }>
    documents: { by_task: any[]; by_project: any[]; by_client: any[] }
  } | null
}>()

const whatsappGreeting = 'مرحباً، تواصل من لوحة النظام — مشروع مشترك.'

const data = computed(() => props.projectsTabData ?? {
  projects: [],
  my_tasks: [],
  team_with_me: [],
  contacts: [],
  documents: { by_task: [], by_project: [], by_client: [] },
})

const summary = computed(() => ({
  projects: data.value.projects.length,
  tasks: data.value.my_tasks.length,
  teammates: data.value.team_with_me.length,
  clients: data.value.contacts.length,
}))

function statusColor(status?: string): string {
  const s = (status || '').toLowerCase()
  if (s.includes('complete') || s.includes('منجز') || s === 'completed')
    return 'success'
  if (s.includes('hold') || s.includes('معلق'))
    return 'warning'
  if (s.includes('active') || s.includes('نشط') || s === 'active')
    return 'primary'
  return 'secondary'
}

function initials(name: string): string {
  const p = (name || '?').trim().split(/\s+/).filter(Boolean)
  if (p.length >= 2)
    return (p[0]![0]! + p[1]![0]!).toUpperCase()
  return (p[0] || '?').slice(0, 2).toUpperCase()
}

function goToProject(id: number) {
  router.visit(`/work/projects/${id}`)
}
function goToTask(id: number) {
  router.visit(`/work/tasks/${id}`)
}
function goToClient(id: number) {
  router.visit(`/clients/${id}`)
}
</script>

<template>
  <div class="user-projects-tab" dir="rtl">
    <!-- ملخص سريع -->
    <section class="projects-summary mb-6" aria-label="ملخص المشاريع">
      <div class="projects-summary-strip">
        <div
          v-for="item in [
            { k: 'projects', label: 'مشاريع', icon: 'tabler-layout-grid', v: summary.projects, c: 'primary' },
            { k: 'tasks', label: 'مهامي', icon: 'tabler-checklist', v: summary.tasks, c: 'info' },
            { k: 'team', label: 'زملاء', icon: 'tabler-users-group', v: summary.teammates, c: 'success' },
            { k: 'clients', label: 'عملاء', icon: 'tabler-building', v: summary.clients, c: 'warning' },
          ]"
          :key="item.k"
          class="summary-tile-wrap"
        >
          <VCard class="summary-tile h-100" variant="tonal" :color="item.c" rounded="xl" elevation="0">
            <VCardText class="pa-3 pa-sm-4 d-flex align-center gap-3">
              <VAvatar :color="item.c" variant="flat" size="40" rounded="lg" class="flex-shrink-0">
                <VIcon :icon="item.icon" size="22" />
              </VAvatar>
              <div class="min-w-0">
                <div class="summary-tile__value font-weight-black leading-none">
                  {{ item.v }}
                </div>
                <div class="text-caption text-medium-emphasis text-truncate">
                  {{ item.label }}
                </div>
              </div>
            </VCardText>
          </VCard>
        </div>
      </div>
    </section>

    <!-- المشاريع -->
    <VCard class="mb-6 section-card" elevation="0" rounded="xl" variant="outlined">
      <VCardItem class="section-card__title pb-2">
        <template #prepend>
          <VAvatar color="primary" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-layout-grid" size="22" />
          </VAvatar>
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          المشاريع التي أعمل عليها
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          بيانات حية من المشاريع التي أنت عضواً أو مديراً فيها
        </VCardSubtitle>
      </VCardItem>
      <VDivider class="mx-4" />
      <VCardText class="pt-4">
        <VRow v-if="data.projects.length">
          <VCol
            v-for="p in data.projects"
            :key="p.id"
            cols="12"
            sm="6"
            lg="4"
          >
            <VCard
              class="project-tile h-100 cursor-pointer"
              variant="outlined"
              rounded="xl"
              elevation="0"
              @click="goToProject(p.id)"
            >
              <VCardText class="pa-4 pa-sm-5">
                <div class="d-flex align-start justify-space-between gap-2 mb-2">
                  <div class="min-w-0">
                    <div class="text-subtitle-1 font-weight-bold text-truncate">
                      {{ p.name }}
                    </div>
                    <div v-if="p.code" class="text-caption text-medium-emphasis font-mono" dir="ltr">
                      {{ p.code }}
                    </div>
                  </div>
                  <VChip v-if="p.status" size="small" :color="statusColor(p.status)" variant="flat">
                    {{ p.status }}
                  </VChip>
                </div>
                <div v-if="p.client" class="d-flex flex-wrap align-center gap-2 mt-2">
                  <VIcon icon="tabler-building" size="18" class="text-medium-emphasis" />
                  <span class="text-body-2">{{ p.client.name }}</span>
                  <template v-if="p.client.phone">
                    <VBtn
                      :href="telUri(p.client.phone) || undefined"
                      icon
                      variant="text"
                      size="x-small"
                      color="primary"
                      :disabled="!digitsOnly(p.client.phone)"
                      @click.stop
                    >
                      <VIcon icon="tabler-phone" size="18" />
                    </VBtn>
                    <VBtn
                      :href="whatsappUri(p.client.phone, whatsappGreeting) || undefined"
                      icon
                      variant="text"
                      size="x-small"
                      color="success"
                      target="_blank"
                      rel="noopener"
                      :disabled="!digitsOnly(p.client.phone)"
                      @click.stop
                    >
                      <VIcon icon="tabler-brand-whatsapp" size="18" />
                    </VBtn>
                  </template>
                </div>
                <div v-if="p.progress != null" class="mt-4">
                  <div class="d-flex justify-space-between text-caption mb-1">
                    <span>التقدم</span>
                    <span class="font-weight-bold">{{ p.progress }}%</span>
                  </div>
                  <VProgressLinear :model-value="p.progress" color="primary" height="8" rounded />
                </div>
                <div class="d-flex align-center justify-end mt-3 text-caption text-primary">
                  <span>فتح المشروع</span>
                  <VIcon icon="tabler-arrow-left" size="16" class="ms-1" />
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
        <div v-else class="empty-hint py-10 text-center">
          <VIcon icon="tabler-folder-off" size="48" class="mb-3 opacity-40" />
          <div class="text-subtitle-1 font-weight-bold mb-1">
            لا توجد مشاريع
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0">
            عند إضافتك لفريق مشروع سيظهر هنا.
          </p>
        </div>
      </VCardText>
    </VCard>

    <!-- المهام -->
    <VCard class="mb-6 section-card" elevation="0" rounded="xl" variant="outlined">
      <VCardItem class="section-card__title pb-2">
        <template #prepend>
          <VAvatar color="info" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-file-text" size="22" />
          </VAvatar>
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          مشاريعي (المهام المعينة لي)
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          اضغط للانتقال إلى تفاصيل المهمة
        </VCardSubtitle>
      </VCardItem>
      <VDivider class="mx-4" />
      <VCardText class="pa-0 pt-2">
        <VList v-if="data.my_tasks.length" class="bg-transparent py-0">
          <VListItem
            v-for="t in data.my_tasks"
            :key="t.id"
            class="task-row px-3 px-sm-4 py-3"
            rounded="lg"
            @click="goToTask(t.id)"
          >
            <template #prepend>
              <VAvatar color="info" variant="tonal" size="44" rounded="lg">
                <VIcon icon="tabler-checkbox" size="22" />
              </VAvatar>
            </template>
            <VListItemTitle class="font-weight-semibold">
              {{ t.name }}
            </VListItemTitle>
            <VListItemSubtitle v-if="t.project" class="mt-1">
              {{ t.project.name }}
              <span v-if="t.status" class="ms-2">· {{ t.status }}</span>
            </VListItemSubtitle>
            <template #append>
              <VIcon icon="tabler-chevron-left" class="text-medium-emphasis" />
            </template>
          </VListItem>
        </VList>
        <div v-else class="empty-hint py-10 text-center">
          <VIcon icon="tabler-list-details" size="48" class="mb-3 opacity-40" />
          <div class="text-subtitle-1 font-weight-bold mb-1">
            لا توجد مهام معينة
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0">
            المهام الموكلة إليك تظهر هنا.
          </p>
        </div>
      </VCardText>
    </VCard>

    <!-- الفريق -->
    <VCard class="mb-6 section-card" elevation="0" rounded="xl" variant="outlined">
      <VCardItem class="section-card__title pb-2">
        <template #prepend>
          <VAvatar color="success" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-users" size="22" />
          </VAvatar>
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          من يعمل معك على نفس المشاريع
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          أرقام واتصال من ملف المستخدمين — بيانات حقيقية من قاعدة البيانات
        </VCardSubtitle>
      </VCardItem>
      <VDivider class="mx-4" />
      <VCardText class="pt-4">
        <VRow v-if="data.team_with_me.length">
          <VCol
            v-for="(member, idx) in data.team_with_me"
            :key="member.user.id || idx"
            cols="12"
            md="6"
          >
            <VCard class="team-card h-100" variant="tonal" color="surface-variant" rounded="xl" elevation="0">
              <VCardText class="pa-4">
                <div class="d-flex align-start gap-3">
                  <VAvatar color="success" variant="flat" size="52" rounded="xl">
                    <span class="text-h6 font-weight-bold">{{ initials(member.user.name) }}</span>
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <div class="text-subtitle-1 font-weight-bold">
                      {{ member.user.name }}
                    </div>
                    <div v-if="member.user.email" class="text-caption text-medium-emphasis text-truncate">
                      {{ member.user.email }}
                    </div>
                    <div v-if="member.user.phone" class="text-body-2 font-weight-medium mt-2" dir="ltr">
                      {{ member.user.phone }}
                    </div>
                    <div v-if="member.project_names?.length" class="text-caption mt-2">
                      <span class="font-weight-medium">مشاريع:</span>
                      {{ member.project_names.join('، ') }}
                    </div>
                    <div v-if="member.shared_projects?.length" class="d-flex flex-wrap gap-1 mt-2">
                      <VChip
                        v-for="sp in member.shared_projects.slice(0, 5)"
                        :key="sp.id"
                        size="x-small"
                        variant="flat"
                        color="success"
                        class="cursor-pointer"
                        @click="goToProject(sp.id)"
                      >
                        {{ sp.name }}
                      </VChip>
                    </div>
                    <div v-if="member.tasks_in_common?.length" class="text-caption text-medium-emphasis mt-2">
                      مهام معينة عليه: {{ member.tasks_in_common.map(t => t.task_name).slice(0, 3).join('، ') }}
                      <span v-if="member.tasks_in_common.length > 3">…</span>
                    </div>
                    <div class="team-actions d-flex flex-wrap gap-2 mt-3">
                      <VBtn
                        :href="telUri(member.user.phone) || undefined"
                        tag="a"
                        size="small"
                        color="primary"
                        variant="flat"
                        prepend-icon="tabler-phone-call"
                        rounded="lg"
                        :disabled="!digitsOnly(member.user.phone)"
                      >
                        اتصال
                      </VBtn>
                      <VBtn
                        :href="whatsappUri(member.user.phone, whatsappGreeting) || undefined"
                        tag="a"
                        target="_blank"
                        rel="noopener noreferrer"
                        size="small"
                        color="success"
                        variant="tonal"
                        prepend-icon="tabler-brand-whatsapp"
                        rounded="lg"
                        :disabled="!digitsOnly(member.user.phone)"
                      >
                        واتساب
                      </VBtn>
                    </div>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
        <div v-else class="empty-hint py-10 text-center">
          <VIcon icon="tabler-users-minus" size="48" class="mb-3 opacity-40" />
          <div class="text-subtitle-1 font-weight-bold mb-1">
            لا يوجد زملاء بعد
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0">
            عند مشاركة مشاريع مع فريقك ستظهر جهات الاتصال هنا.
          </p>
        </div>
      </VCardText>
    </VCard>

    <!-- عملاء المشاريع -->
    <VCard class="mb-6 section-card" elevation="0" rounded="xl" variant="outlined">
      <VCardItem class="section-card__title pb-2">
        <template #prepend>
          <VAvatar color="warning" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-address-book" size="22" />
          </VAvatar>
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          عملاء المشاريع
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          أرقام العملاء المرتبطين بمشاريعك
        </VCardSubtitle>
      </VCardItem>
      <VDivider class="mx-4" />
      <VCardText class="pa-0 pt-2">
        <VList v-if="data.contacts.length" class="bg-transparent py-0">
          <VListItem
            v-for="c in data.contacts"
            :key="c.id"
            class="contact-row client-contact-item px-3 px-sm-4 py-3"
            rounded="lg"
          >
            <template #prepend>
              <VAvatar color="warning" variant="tonal" size="48" rounded="xl">
                <VIcon icon="tabler-building" />
              </VAvatar>
            </template>
            <VListItemTitle class="font-weight-semibold">
              {{ c.name }}
              <span v-if="c.company" class="text-caption text-medium-emphasis"> ({{ c.company }})</span>
            </VListItemTitle>
            <VListItemSubtitle class="d-flex flex-wrap align-center gap-2 mt-2">
              <span v-if="c.phone" dir="ltr" class="text-body-2">{{ c.phone }}</span>
            </VListItemSubtitle>
            <template #append>
              <div class="client-contact-actions d-flex flex-wrap gap-1">
                <VBtn
                  :href="telUri(c.phone) || undefined"
                  tag="a"
                  icon
                  variant="tonal"
                  color="primary"
                  size="default"
                  class="client-action-btn"
                  rounded="lg"
                  :disabled="!digitsOnly(c.phone)"
                >
                  <VIcon icon="tabler-phone" size="22" />
                </VBtn>
                <VBtn
                  :href="whatsappUri(c.phone, whatsappGreeting) || undefined"
                  tag="a"
                  target="_blank"
                  rel="noopener"
                  icon
                  variant="tonal"
                  color="success"
                  size="default"
                  class="client-action-btn"
                  rounded="lg"
                  :disabled="!digitsOnly(c.phone)"
                >
                  <VIcon icon="tabler-brand-whatsapp" size="22" />
                </VBtn>
                <VBtn
                  v-if="c.email"
                  :href="`mailto:${c.email}`"
                  tag="a"
                  icon
                  variant="text"
                  size="default"
                  class="client-action-btn"
                  rounded="lg"
                >
                  <VIcon icon="tabler-mail" size="22" />
                </VBtn>
                <VBtn icon variant="text" size="default" class="client-action-btn" rounded="lg" @click="goToClient(c.id)">
                  <VIcon icon="tabler-external-link" size="22" />
                </VBtn>
              </div>
            </template>
          </VListItem>
        </VList>
        <div v-else class="empty-hint py-10 text-center">
          <VIcon icon="tabler-phone-off" size="48" class="mb-3 opacity-40" />
          <div class="text-subtitle-1 font-weight-bold mb-1">
            لا توجد جهات عملاء
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0">
            لا يوجد عملاء مرتبطون بمشاريعك الحالية.
          </p>
        </div>
      </VCardText>
    </VCard>

    <!-- المستندات -->
    <VCard class="mb-2 section-card" elevation="0" rounded="xl" variant="outlined">
      <VCardItem class="section-card__title pb-2">
        <template #prepend>
          <VAvatar color="secondary" variant="tonal" size="40" rounded="lg">
            <VIcon icon="tabler-folder" size="22" />
          </VAvatar>
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          المستندات
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          من مهامك ومشاريعك وعملائك
        </VCardSubtitle>
      </VCardItem>
      <VDivider class="mx-4" />
      <VCardText>
        <VExpansionPanels v-if="data.documents.by_task.length || data.documents.by_project.length || data.documents.by_client.length" variant="accordion" class="doc-panels" rounded="lg">
          <VExpansionPanel v-if="data.documents.by_task.length" value="task">
            <VExpansionPanelTitle class="font-weight-semibold">
              <VIcon icon="tabler-file-text" start class="me-2" />
              مرفقات المهام ({{ data.documents.by_task.length }})
            </VExpansionPanelTitle>
            <VExpansionPanelText>
              <VList class="bg-transparent">
                <VListItem
                  v-for="d in data.documents.by_task"
                  :key="`t-${d.id}`"
                  :href="d.download_url"
                  target="_blank"
                  rel="noopener"
                  class="rounded-lg mb-1"
                >
                  <template #prepend>
                    <VIcon icon="tabler-file" />
                  </template>
                  <VListItemTitle>{{ d.name }}</VListItemTitle>
                  <VListItemSubtitle>
                    {{ d.project_name }} · {{ d.task_name }}
                    <span v-if="d.is_my_task" class="text-success"> (ملفي)</span>
                    · {{ d.size_formatted }}
                  </VListItemSubtitle>
                </VListItem>
              </VList>
            </VExpansionPanelText>
          </VExpansionPanel>
          <VExpansionPanel v-if="data.documents.by_project.length" value="project">
            <VExpansionPanelTitle class="font-weight-semibold">
              <VIcon icon="tabler-layout-grid" start class="me-2" />
              مرفقات المشاريع ({{ data.documents.by_project.length }})
            </VExpansionPanelTitle>
            <VExpansionPanelText>
              <VList class="bg-transparent">
                <VListItem
                  v-for="d in data.documents.by_project"
                  :key="`p-${d.id}`"
                  :href="d.download_url"
                  target="_blank"
                  rel="noopener"
                  class="rounded-lg mb-1"
                >
                  <template #prepend>
                    <VIcon icon="tabler-file" />
                  </template>
                  <VListItemTitle>{{ d.name }}</VListItemTitle>
                  <VListItemSubtitle>{{ d.project_name }} · {{ d.size_formatted }}</VListItemSubtitle>
                </VListItem>
              </VList>
            </VExpansionPanelText>
          </VExpansionPanel>
          <VExpansionPanel v-if="data.documents.by_client.length" value="client">
            <VExpansionPanelTitle class="font-weight-semibold">
              <VIcon icon="tabler-building" start class="me-2" />
              مستندات العملاء ({{ data.documents.by_client.length }})
            </VExpansionPanelTitle>
            <VExpansionPanelText>
              <VList class="bg-transparent">
                <VListItem
                  v-for="d in data.documents.by_client"
                  :key="`c-${d.id}`"
                  :href="d.download_url"
                  target="_blank"
                  rel="noopener"
                  class="rounded-lg mb-1"
                >
                  <template #prepend>
                    <VIcon icon="tabler-file" />
                  </template>
                  <VListItemTitle>{{ d.name }}</VListItemTitle>
                  <VListItemSubtitle>{{ d.client_name }} · {{ d.size_formatted }}</VListItemSubtitle>
                </VListItem>
              </VList>
            </VExpansionPanelText>
          </VExpansionPanel>
        </VExpansionPanels>
        <div v-else class="empty-hint py-10 text-center">
          <VIcon icon="tabler-files-off" size="48" class="mb-3 opacity-40" />
          <div class="text-subtitle-1 font-weight-bold mb-1">
            لا توجد مستندات
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0">
            المرفقات المرتبطة بمهامك ومشاريعك تظهر هنا.
          </p>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
$proj-bp: 600px;

.user-projects-tab {
  padding: 0 0 max(12px, env(safe-area-inset-bottom, 0px));
  max-width: 1200px;
  margin-inline: auto;
}

.projects-summary-strip {
  display: flex;
  flex-wrap: nowrap;
  gap: 10px;
  overflow-x: auto;
  padding: 4px 2px 8px;
  margin-inline: -4px;
  padding-inline: 6px;
  scroll-snap-type: x mandatory;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: thin;
  overscroll-behavior-x: contain;
  @media (min-width: $proj-bp) {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    overflow: visible;
    margin-inline: 0;
    padding: 0;
    gap: 12px;
    scroll-snap-type: none;
  }
}

.summary-tile-wrap {
  flex: 0 0 auto;
  width: min(48vw, 200px);
  scroll-snap-align: start;
  @media (min-width: $proj-bp) {
    width: auto;
    min-width: 0;
  }
}

.summary-tile__value {
  font-size: 1.35rem;
  @media (min-width: $proj-bp) {
    font-size: 1.5rem;
  }
}

.summary-tile {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.section-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
}

.section-card__title {
  padding-top: 20px !important;
  @media (max-width: #{$proj-bp - 1px}) {
    padding-inline: 12px !important;
  }
}

.section-card :deep(.v-divider) {
  @media (max-width: #{$proj-bp - 1px}) {
    margin-inline: 12px !important;
  }
}

.project-tile {
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
  @media (hover: hover) {
    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.35) !important;
      box-shadow: 0 10px 32px rgba(0, 0, 0, 0.07);
    }
  }
  @media (max-width: #{$proj-bp - 1px}) {
    &:active {
      transform: scale(0.995);
    }
  }
}

.task-row,
.contact-row {
  transition: background 0.15s ease;
  @media (max-width: #{$proj-bp - 1px}) {
    min-height: 56px;
  }
  @media (hover: hover) {
    &:hover {
      background: rgba(var(--v-theme-on-surface), 0.04);
    }
  }
}

.client-contact-item {
  align-items: flex-start;
  @media (max-width: #{$proj-bp - 1px}) {
    flex-direction: column;
    :deep(.v-list-item__prepend) {
      align-self: flex-start;
      margin-bottom: 4px;
    }
    :deep(.v-list-item__append) {
      align-self: stretch;
      margin-inline-start: 0 !important;
      padding-inline-start: 0 !important;
      width: 100%;
      margin-top: 10px;
    }
  }
}

.client-contact-actions {
  width: 100%;
  justify-content: space-between;
  @media (min-width: $proj-bp) {
    width: auto;
    justify-content: flex-end;
    flex-wrap: nowrap;
  }
}

.client-action-btn {
  min-width: 48px !important;
  min-height: 48px !important;
}

.team-actions {
  :deep(.v-btn) {
    min-height: 44px;
    text-transform: none;
    font-weight: 600;
  }
  @media (max-width: #{$proj-bp - 1px}) {
    flex-direction: column;
    :deep(.v-btn) {
      width: 100%;
      min-height: 48px;
      justify-content: center;
    }
  }
}

.team-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.doc-panels :deep(.v-expansion-panel) {
  margin-bottom: 8px;
  border-radius: 12px !important;
  overflow: hidden;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.doc-panels :deep(.v-expansion-panel-title) {
  min-height: 52px;
  font-size: 0.9rem;
  padding-inline: 14px;
  @media (min-width: $proj-bp) {
    font-size: 1rem;
    padding-inline: 16px;
  }
}

.cursor-pointer {
  cursor: pointer;
}

@media (prefers-reduced-motion: reduce) {
  .project-tile:active {
    transform: none;
  }
}
</style>
