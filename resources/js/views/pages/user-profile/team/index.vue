<script setup lang="ts">
import type { TeamsTabData } from '@db/pages/profile/types'

const props = defineProps<{
  teamData: TeamsTabData
}>()

function digitsOnly(phone: string): string {
  return phone.replace(/\D/g, '')
}

/** واتساب: أرقام مصر المحلية 0XXXXXXXXXX → 20XXXXXXXXXX */
function whatsappUrl(phone: string | null | undefined): string | null {
  if (!phone)
    return null
  let d = digitsOnly(phone)
  if (!d)
    return null
  if (d.startsWith('0') && d.length >= 10)
    d = `20${d.slice(1)}`
  return `https://wa.me/${d}`
}

function telUrl(phone: string | null | undefined): string | null {
  if (!phone)
    return null
  const d = digitsOnly(phone)
  return d ? `tel:${d}` : null
}

/** تحميل كامل لضمان التمرير إلى #project-chat */
function openProjectChat(url: string) {
  window.location.assign(url)
}
</script>

<template>
  <div class="user-profile-teams" dir="rtl">
    <p class="text-body-2 text-medium-emphasis mb-6">
      زملاؤك في كل مشروع تعمل عليه، مع أرقام التواصل. «محادثة المشروع» تفتح نفس شات المهام الموجود في صفحة المشروع.
    </p>

    <VAlert
      v-if="!teamData.projects?.length"
      type="info"
      variant="tonal"
      border="start"
      class="mb-4"
    >
      لا توجد مشاريع مرتبطة بحسابك حالياً، أو لا يوجد زملاء آخرون في هذه المشاريع.
    </VAlert>

    <VRow v-else>
      <VCol
        v-for="proj in teamData.projects"
        :key="proj.id"
        cols="12"
        lg="6"
      >
        <VCard class="team-project-card h-100" elevation="1">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="primary" variant="tonal" size="44">
                <VIcon icon="tabler-layout-kanban" size="24" />
              </VAvatar>
            </template>
            <VCardTitle class="text-wrap">
              {{ proj.name }}
            </VCardTitle>
            <VCardSubtitle v-if="proj.code" class="text-caption" dir="ltr">
              {{ proj.code }}
            </VCardSubtitle>
            <template #append>
              <div class="d-flex flex-wrap gap-1 justify-end">
                <VBtn
                  size="small"
                  variant="text"
                  color="primary"
                  prepend-icon="tabler-external-link"
                  :href="proj.project_url"
                >
                  المشروع
                </VBtn>
                <VBtn
                  v-if="proj.can_open_project_chat"
                  size="small"
                  color="primary"
                  prepend-icon="tabler-messages"
                  @click="openProjectChat(proj.project_chat_url)"
                >
                  محادثة المشروع
                </VBtn>
                <VTooltip v-else location="bottom">
                  <template #activator="{ props: tip }">
                    <VBtn
                      v-bind="tip"
                      size="small"
                      variant="tonal"
                      color="secondary"
                      disabled
                      prepend-icon="tabler-messages-off"
                    >
                      الشات
                    </VBtn>
                  </template>
                  <span>لا تملك صلاحية عرض هذا المشروع أو محادثته.</span>
                </VTooltip>
              </div>
            </template>
          </VCardItem>

          <VDivider />

          <VCardText class="pt-4">
            <div
              v-if="!proj.colleagues.length"
              class="text-body-2 text-medium-emphasis"
            >
              لا يوجد زملاء آخرون في هذا المشروع (أنت العضو الوحيد أو مدير المشروع فقط).
            </div>
            <VList v-else density="compact" class="team-colleague-list bg-transparent pa-0">
              <VListItem
                v-for="c in proj.colleagues"
                :key="c.id"
                class="team-colleague-item px-0 py-3"
                rounded="lg"
              >
                <template #prepend>
                  <VAvatar color="secondary" variant="tonal" size="40">
                    <span class="text-body-2 font-weight-bold">{{ c.name.charAt(0) }}</span>
                  </VAvatar>
                </template>
                <VListItemTitle class="font-weight-medium">
                  {{ c.name }}
                </VListItemTitle>
                <VListItemSubtitle class="d-flex flex-wrap align-center gap-2 mt-1">
                  <VChip size="x-small" variant="outlined" color="primary" label>
                    {{ c.role_label }}
                  </VChip>
                  <span v-if="c.phone" class="text-body-2" dir="ltr">{{ c.phone }}</span>
                  <span v-else class="text-caption text-medium-emphasis">لا يوجد رقم مسجّل</span>
                </VListItemSubtitle>
                <template #append>
                  <div class="d-flex flex-wrap gap-1 align-center">
                    <VBtn
                      v-if="whatsappUrl(c.phone)"
                      size="small"
                      color="success"
                      variant="tonal"
                      icon
                      :href="whatsappUrl(c.phone)!"
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      <VIcon icon="tabler-brand-whatsapp" />
                      <VTooltip activator="parent" location="bottom">
                        واتساب
                      </VTooltip>
                    </VBtn>
                    <VBtn
                      v-if="telUrl(c.phone)"
                      size="small"
                      variant="tonal"
                      icon
                      :href="telUrl(c.phone)!"
                    >
                      <VIcon icon="tabler-phone" />
                      <VTooltip activator="parent" location="bottom">
                        اتصال
                      </VTooltip>
                    </VBtn>
                  </div>
                </template>
              </VListItem>
            </VList>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.user-profile-teams {
  max-width: 100%;
  min-width: 0;
}

.team-project-card {
  border-radius: 14px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.team-colleague-item {
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.team-colleague-item:last-child {
  border-bottom: none;
}

.team-colleague-list :deep(.v-list-item__append) {
  align-self: center;
}
</style>
