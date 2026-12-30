<script setup lang="ts">
export interface AccountLogRow {
  id: number
  action: string
  action_label: string
  user: string
  at: string
  note: string
  changes: Array<{ label: string; old: string; new: string }>
}

defineProps<{ logs: AccountLogRow[] }>()

const looks: Record<string, [icon: string, color: string]> = {
  created: ['tabler-plus', 'success'],
  updated: ['tabler-edit', 'info'],
  deleted: ['tabler-trash', 'error'],
  restored: ['tabler-restore', 'success'],
  analysis: ['tabler-sitemap', 'warning'],
}
</script>

<template>
  <ol class="log">
    <li v-for="log in logs" :key="log.id">
      <VAvatar :color="looks[log.action]?.[1]" variant="tonal" size="32" aria-hidden="true">
        <VIcon :icon="looks[log.action]?.[0]" size="18" />
      </VAvatar>
      <div class="body">
        <p class="mb-0 font-weight-medium">
          {{ log.note || log.action_label }}
        </p>
        <p class="text-body-2 text-medium-emphasis mb-1">
          {{ log.user }}، <bdi dir="ltr">{{ log.at }}</bdi>
        </p>
        <p v-for="change in log.changes" :key="change.label" class="text-body-2 mb-1">
          {{ change.label }}:
          <template v-if="log.action !== 'created'">
            <span class="d-sr-only">من</span>
            <del class="text-error"><bdi>{{ change.old || 'فارغ' }}</bdi></del>
            <VIcon icon="tabler-arrow-left" size="14" class="mx-1" aria-label="إلى" />
          </template>
          <b><bdi>{{ change.new || 'فارغ' }}</bdi></b>
        </p>
      </div>
    </li>
  </ol>
</template>

<style scoped>
.log {
  padding: 0;
  margin: 0;
  list-style: none;
}

.log li {
  display: flex;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  gap: 12px;
  padding-block: 12px;
}

.log li:last-child {
  border-block-end: 0;
}

.body {
  min-inline-size: 0;
  overflow-wrap: anywhere;
}
</style>
