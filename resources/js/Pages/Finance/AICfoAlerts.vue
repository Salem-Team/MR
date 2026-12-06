<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  alerts: Array<{
    code?: string
    severity?: string
    title?: string
    message?: string
    action_url?: string
    action_label?: string
  }>
}>()

const alertsList = Array.isArray(props.alerts) ? props.alerts : []

function visitAction(url: string | undefined, e?: Event) {
  e?.stopPropagation()
  if (!url?.trim())
    return
  const u = url.trim()
  if (/^https?:\/\//i.test(u)) {
    window.location.assign(u)
    return
  }
  router.visit(u)
}
</script>

<template>
  <Head title="تنبيهات الذكاء الاصطناعي المالية" />
  <div class="finance-alerts-page" dir="rtl">
    <div class="finance-alerts-header d-flex flex-wrap align-center justify-space-between gap-3 mb-4 mb-sm-6">
      <h1 class="text-h5 text-sm-h4 font-weight-bold finance-alerts-title">
        تنبيهات الذكاء الاصطناعي المالية
      </h1>
      <VBtn
        variant="tonal"
        color="primary"
        class="flex-shrink-0"
        @click="router.visit('/finance/ai-cfo')"
      >
        العودة للذكاء المالي
      </VBtn>
    </div>
    <VCard class="finance-alerts-card pa-4 pa-sm-6">
      <DsEmptyState
        v-if="alertsList.length === 0"
        compact
        title="لا توجد تنبيهات"
        description="عند اكتشاف المخاطر أو الفرص المالية سيظهر التنبيه هنا من تحليل الذكاء المالي."
        icon="tabler-brain"
      >
        <VBtn variant="tonal" color="primary" @click="router.visit('/finance/ai-cfo')">
          العودة للذكاء المالي
        </VBtn>
      </DsEmptyState>
      <VList v-else class="bg-transparent pa-0">
        <VListItem
          v-for="(alert, idx) in alertsList"
          :key="idx"
          :subtitle="(alert as any).message"
          :title="(alert as any).title"
          class="mb-2 finance-alerts-item"
          rounded
          :color="(alert as any).severity === 'critical' ? 'error' : (alert as any).severity === 'warning' ? 'warning' : 'info'"
          variant="tonal"
          :class="{ 'finance-alerts-item--clickable': !!(alert as any).action_url }"
          @click="visitAction((alert as any).action_url)"
        >
          <template #prepend>
            <VIcon :icon="(alert as any).severity === 'critical' ? 'tabler-alert-circle' : 'tabler-info-circle'" />
          </template>
          <template v-if="(alert as any).action_url" #append>
            <VBtn
              size="small"
              variant="text"
              class="min-touch-target"
              @click.stop="visitAction((alert as any).action_url, $event)"
            >
              {{ (alert as any).action_label || 'عرض' }}
            </VBtn>
          </template>
        </VListItem>
      </VList>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.finance-alerts-page {
  padding: 16px;
  max-width: 800px;
  margin-inline: auto;
  min-height: 100%;
  box-sizing: border-box;
}

@media (min-width: 600px) {
  .finance-alerts-page {
    padding: 24px;
  }
}

.finance-alerts-title {
  min-width: min(100%, 12rem);
  line-height: 1.35;
}

.finance-alerts-card {
  overflow-x: hidden;
}

.finance-alerts-item--clickable {
  cursor: pointer;
}

/* لمس أسهل على الموبايل */
.min-touch-target {
  min-height: 44px;
  min-width: 44px;
}
</style>
