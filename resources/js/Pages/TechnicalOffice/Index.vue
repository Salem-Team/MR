<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  requests: Array<{ id: number; name: string; phone: string | null; unit_type: string | null; unit_area: string | null; assigned_at: string | null; materials_count: number; shortage_count: number }>
  q: string
}>()

const search = ref(props.q)
const apply = () => router.get('/technical-office', { q: search.value || undefined }, { preserveState: true, replace: true })
</script>

<template>
  <Head title="طلبات الدراسة" />

  <div class="premium-page-container" dir="rtl">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-6">
      <div>
        <h1 class="text-h4 font-weight-bold mb-1">المكتب الفني</h1>
        <p class="text-medium-emphasis mb-0">حصر الخامات ومطابقة التوفر وإعداد الدراسة الفنية للتنفيذ</p>
      </div>
      <VTextField v-model="search" placeholder="بحث عن عميل أو خامة" prepend-inner-icon="tabler-search" density="compact" hide-details style="min-inline-size: 280px" @keyup.enter="apply" />
    </div>

    <VCard>
      <VTable v-if="requests.length">
        <thead>
          <tr>
            <th>العميل</th><th>الموبايل</th><th>الوحدة</th><th>تاريخ الاستلام</th><th>الخامات</th><th>النواقص</th><th />
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in requests" :key="r.id">
            <td class="font-weight-medium">{{ r.name }}</td>
            <td dir="ltr" class="text-end">{{ r.phone || '—' }}</td>
            <td>{{ [r.unit_type, r.unit_area].filter(Boolean).join(' · ') || '—' }}</td>
            <td>{{ r.assigned_at || '—' }}</td>
            <td>{{ r.materials_count }}</td>
            <td><VChip :color="r.shortage_count ? 'error' : 'success'" size="small">{{ r.shortage_count }}</VChip></td>
            <td><VBtn size="small" color="primary" @click="router.visit(`/technical-office/${r.id}`)">فتح الدراسة</VBtn></td>
          </tr>
        </tbody>
      </VTable>
      <DsEmptyState v-else title="لا توجد طلبات دراسة حالياً" />
    </VCard>
  </div>
</template>
