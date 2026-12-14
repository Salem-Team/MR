<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  kpis: { requests: number; not_started: number; shortages: number; open_orders: number }
  waiting: { id: number; name: string; assigned_at: string | null; materials_count: number; shortage_count: number }[]
  topMissing: { name: string; unit: string | null; missing: number; clients: number }[]
}>()

const nf = new Intl.NumberFormat('en-US')

const cards = computed(() => [
  { label: 'طلبات الدراسة المفتوحة', value: props.kpis.requests, icon: 'tabler-clipboard-list', color: 'secondary', href: '/technical-office' },
  { label: 'لم تبدأ بعد', value: props.kpis.not_started, icon: 'tabler-circle-dashed', color: 'warning', href: '/technical-office' },
  { label: 'خامات ناقصة', value: props.kpis.shortages, icon: 'tabler-alert-triangle', color: 'error', href: '/technical-office/shortages' },
  { label: 'أوامر توريد قيد التنفيذ', value: props.kpis.open_orders, icon: 'tabler-truck-delivery', color: 'info', href: '/technical-office/shortages?tab=orders' },
])

// نفس حالات صفحة طلبات الدراسة
const statusOf = (r: { materials_count: number; shortage_count: number }) => !r.materials_count
  ? { title: 'لم تبدأ', color: 'secondary' }
  : r.shortage_count ? { title: `${nf.format(r.shortage_count)} ناقص`, color: 'error' } : { title: 'الخامات متوفرة', color: 'success' }
</script>

<template>
  <Head title="نظرة عامة - المكتب الفني" />

  <div class="to-overview premium-page-container" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" title="نظرة عامة على المكتب الفني" subtitle="الطلبات المنتظرة، الخامات الناقصة، وأوامر التوريد" icon="tabler-layout-dashboard">
        <template #actions>
          <VBtn variant="flat" color="white" prepend-icon="tabler-clipboard-list" @click="router.visit('/technical-office')">طلبات الدراسة</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VRow dense class="mb-3">
      <VCol v-for="c in cards" :key="c.label" cols="6" lg="3">
        <Link :href="c.href" class="text-decoration-none text-high-emphasis d-block h-100">
          <VCard class="h-100" rounded="lg">
            <VCardText class="d-flex align-center justify-space-between gap-2 pa-4">
              <div>
                <div class="text-body-2 text-medium-emphasis">{{ c.label }}</div>
                <div class="text-h5 font-weight-bold mt-1">{{ nf.format(c.value) }}</div>
              </div>
              <VAvatar :color="c.color" variant="tonal" size="40" rounded="lg">
                <VIcon :icon="c.icon" size="20" />
              </VAvatar>
            </VCardText>
          </VCard>
        </Link>
      </VCol>
    </VRow>

    <VRow>
      <VCol cols="12" lg="7">
        <VCard class="h-100" rounded="lg">
          <VCardItem><VCardTitle class="text-h6 font-weight-bold">الأطول انتظاراً</VCardTitle></VCardItem>
          <VTable v-mobile-cards v-if="waiting.length">
            <thead><tr><th>العميل</th><th>تاريخ الاستلام</th><th>الحالة</th><th>الإجراء</th></tr></thead>
            <tbody>
              <tr v-for="r in waiting" :key="r.id">
                <td class="font-weight-medium">{{ r.name }}</td>
                <td class="text-no-wrap">{{ r.assigned_at || '—' }}</td>
                <td><VChip size="small" variant="tonal" :color="statusOf(r).color">{{ statusOf(r).title }}</VChip></td>
                <td><VBtn size="small" variant="outlined" rounded="lg" @click="router.visit(`/technical-office/${r.id}`)">{{ r.materials_count ? 'فتح الدراسة' : 'بدء الدراسة' }}</VBtn></td>
              </tr>
            </tbody>
          </VTable>
          <DsEmptyState v-else title="لا توجد طلبات مفتوحة" description="تظهر هنا العملاء المحوّلون إليك في مرحلة الخامات." icon="tabler-clipboard-check" />
        </VCard>
      </VCol>

      <VCol cols="12" lg="5">
        <VCard class="h-100" rounded="lg">
          <VCardItem><VCardTitle class="text-h6 font-weight-bold">أكثر الخامات نقصاً</VCardTitle></VCardItem>
          <VTable v-mobile-cards v-if="topMissing.length">
            <thead><tr><th>الخامة</th><th>الكمية الناقصة</th><th>عدد العملاء</th></tr></thead>
            <tbody>
              <tr v-for="m in topMissing" :key="`${m.name}|${m.unit}`">
                <td class="font-weight-medium">{{ m.name }}</td>
                <td class="text-no-wrap">{{ nf.format(m.missing) }} {{ m.unit }}</td>
                <td>{{ nf.format(m.clients) }}</td>
              </tr>
            </tbody>
          </VTable>
          <DsEmptyState v-else title="لا توجد نواقص" description="كل الخامات المسجّلة متوفرة." icon="tabler-circle-check" />
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
/* جداول قصيرة: بدون الحد الأدنى العام 640px حتى لا يظهر تمرير أفقي */
.to-overview :deep(.v-table__wrapper > table) { min-inline-size: 100% !important; }
</style>
