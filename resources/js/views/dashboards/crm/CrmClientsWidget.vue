<script setup lang="ts">
import { router } from '@inertiajs/vue3'

const props = defineProps<{
  stats?: {
    total_clients: number
    active_clients: number
    inactive_clients: number
    prospect_clients: number
  }
  recentClients?: Array<{
    id: number
    name: string
    company: string | null
    email: string
    status: string
    initials: string
  }>
}>()

const moreList = [
  { title: 'عرض الكل', value: 'viewAll' },
  { title: 'تحديث', value: 'refresh' },
]

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    pending: 'warning',
    prospect: 'info',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: 'نشط',
    inactive: 'غير نشط',
    pending: 'قيد المراجعة',
    prospect: 'عميل محتمل',
  }
  return labels[status] || 'غير محدد'
}
</script>

<template>
  <VCard dir="rtl">
    <VCardItem>
      <VCardTitle>العملاء</VCardTitle>
      <VCardSubtitle>
        إجمالي {{ stats?.total_clients || 0 }} عميل
      </VCardSubtitle>
      <template #append>
        <div class="mt-n4 me-n2">
          <MoreBtn
            size="small"
            :menu-list="moreList"
          />
        </div>
      </template>
    </VCardItem>

    <VCardText>
      <!-- Statistics -->
      <VRow class="mb-4">
        <VCol
          cols="6"
          sm="3"
        >
          <div class="text-center">
            <VChip
              color="success"
              size="small"
              variant="tonal"
            >
              {{ stats?.active_clients || 0 }}
            </VChip>
            <p class="text-xs mt-1 mb-0">
              نشط
            </p>
          </div>
        </VCol>
        <VCol
          cols="6"
          sm="3"
        >
          <div class="text-center">
            <VChip
              color="error"
              size="small"
              variant="tonal"
            >
              {{ stats?.inactive_clients || 0 }}
            </VChip>
            <p class="text-xs mt-1 mb-0">
              غير نشط
            </p>
          </div>
        </VCol>
        <VCol
          cols="6"
          sm="3"
        >
          <div class="text-center">
            <VChip
              color="info"
              size="small"
              variant="tonal"
            >
              {{ stats?.prospect_clients || 0 }}
            </VChip>
            <p class="text-xs mt-1 mb-0">
              محتمل
            </p>
          </div>
        </VCol>
        <VCol
          cols="6"
          sm="3"
        >
          <div class="text-center">
            <VChip
              color="primary"
              size="small"
              variant="tonal"
            >
              {{ stats?.total_clients || 0 }}
            </VChip>
            <p class="text-xs mt-1 mb-0">
              إجمالي
            </p>
          </div>
        </VCol>
      </VRow>

      <!-- Recent Clients List -->
      <VList
        v-if="recentClients && recentClients.length > 0"
        class="card-list"
      >
        <VListItem
          v-for="client in recentClients.slice(0, 5)"
          :key="client.id"
          @click="router.visit(`/clients/${client.id}`)"
        >
          <template #prepend>
            <VAvatar
              size="34"
              color="primary"
              variant="tonal"
            >
              {{ client.initials }}
            </VAvatar>
          </template>

          <VListItemTitle class="font-weight-medium">
            {{ client.name }}
          </VListItemTitle>
          <VListItemSubtitle class="me-4">
            {{ client.company || client.email }}
          </VListItemSubtitle>

          <template #append>
            <VChip
              :color="getStatusColor(client.status)"
              size="small"
              variant="tonal"
            >
              {{ getStatusLabel(client.status) }}
            </VChip>
          </template>
        </VListItem>
      </VList>

      <div
        v-else
        class="text-center py-4"
      >
        <p class="text-body-2 text-medium-emphasis">
          لا توجد عملاء حديثة
        </p>
      </div>

      <VBtn
        block
        variant="tonal"
        class="mt-4"
        @click="router.visit('/clients')"
      >
        عرض جميع العملاء
      </VBtn>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.card-list {
  --v-card-list-gap: 16px;
}
</style>
