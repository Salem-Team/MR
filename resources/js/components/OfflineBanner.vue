<script setup lang="ts">
/**
 * Phase 11 — UX: offline mode notification, sync pending, sync in progress
 */
import { storeToRefs } from 'pinia'
import { computed } from 'vue'
import { useNetworkStore } from '@/offline/networkStore'
import { isSyncingRef, pendingCount } from '@/offline'

const networkStore = useNetworkStore()
const { status } = storeToRefs(networkStore)

const showOffline = computed(() => status.value === 'offline')
const showUnstable = computed(() => status.value === 'unstable')
const showPending = computed(() => pendingCount.value > 0)
const showSyncing = computed(() => isSyncingRef.value)
</script>

<template>
  <div v-if="showOffline" class="offline-banner offline">
    <span class="offline-banner__icon">📴</span>
    <span>You are offline. Changes will be saved and synced when connection is back.</span>
  </div>
  <div v-else-if="showUnstable" class="offline-banner unstable">
    <span class="offline-banner__icon">⚠️</span>
    <span>Unstable connection. Some requests may be queued.</span>
  </div>
  <div v-else-if="showSyncing" class="offline-banner syncing">
    <span class="offline-banner__icon">🔄</span>
    <span>Syncing your changes...</span>
  </div>
  <div v-else-if="showPending" class="offline-banner pending">
    <span class="offline-banner__icon">📤</span>
    <span>{{ pendingCount }} change(s) will sync when online</span>
  </div>
</template>

<style scoped>
.offline-banner {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 9998;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 10px 16px;
  font-size: 13px;
  font-weight: 500;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.offline-banner.offline {
  background: #b45309;
  color: #fff;
}
.offline-banner.unstable {
  background: #f59e0b;
  color: #fff;
}
.offline-banner.syncing {
  background: var(--ds-accent, var(--brand-accent));
  color: #fff;
}
.offline-banner.pending {
  background: var(--ds-primary, var(--brand-primary));
  color: #fff;
}
.offline-banner__icon {
  font-size: 1.1em;
}
</style>
