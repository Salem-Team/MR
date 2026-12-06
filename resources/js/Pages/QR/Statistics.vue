<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

defineProps<{
  statistics: {
    total: number
    active: number
    inactive: number
    expired: number
    totalScans: number
    byType: Record<string, { count: number; scans: number }>
  }
}>()

function typeLabel(t: string) {
  return {
    text: 'نص',
    url: 'رابط',
    wifi: 'واي فاي',
    phone: 'هاتف',
    sms: 'رسالة نصية',
    whatsapp: 'واتساب',
    email: 'بريد',
    vcard: 'بطاقة اتصال',
    location: 'موقع جغرافي',
  }[t] ?? t
}
</script>

<template>
  <Head title="إحصائيات رموز QR" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="qr-stat-page">
          <VCardTitle class="d-flex flex-column flex-sm-row align-sm-center justify-space-between gap-4">
            <h5 class="text-h5 mb-0">
              إحصائيات رموز QR
            </h5>
            <VBtn
              variant="tonal"
              prepend-icon="tabler-arrow-right"
              class="align-self-stretch align-sm-center"
              @click="router.visit('/qr')"
            >
              العودة للقائمة
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow class="mb-6">
              <VCol cols="12" sm="6" md="4">
                <VCard variant="tonal" rounded="lg" class="h-100">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis">
                      الإجمالي
                    </div>
                    <div class="text-h5 mt-1">
                      {{ statistics.total }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <VCard variant="tonal" color="success" rounded="lg" class="h-100">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis">
                      نشط
                    </div>
                    <div class="text-h5 mt-1">
                      {{ statistics.active }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <VCard variant="tonal" rounded="lg" class="h-100">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي المسح
                    </div>
                    <div class="text-h5 mt-1">
                      {{ statistics.totalScans }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="6">
                <VCard variant="tonal" color="secondary" rounded="lg" class="h-100">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis">
                      غير نشط
                    </div>
                    <div class="text-h5 mt-1">
                      {{ statistics.inactive }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="6">
                <VCard variant="tonal" color="error" rounded="lg" class="h-100">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis">
                      منتهي
                    </div>
                    <div class="text-h5 mt-1">
                      {{ statistics.expired }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <h6 class="text-h6 mb-3">
              حسب النوع
            </h6>
            <VTable class="qr-stat-table">
              <thead>
                <tr>
                  <th>النوع</th>
                  <th class="text-center">
                    العدد
                  </th>
                  <th class="text-center">
                    المسح
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, key) in statistics.byType" :key="key">
                  <td>{{ typeLabel(key) }}</td>
                  <td class="text-center">
                    {{ row.count }}
                  </td>
                  <td class="text-center">
                    {{ row.scans ?? 0 }}
                  </td>
                </tr>
                <tr v-if="Object.keys(statistics.byType).length === 0">
                  <td colspan="3" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد بيانات حسب النوع"
                      description="عند إنشاء رموز QR ومسحها ستُجمَّع الإحصائيات هنا حسب نوع الرمز."
                      icon="tabler-qrcode"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.qr-stat-page :deep(.v-card-title) {
  padding-inline: 1.25rem;
  padding-block: 1rem;
}

@media (max-width: 600px) {
  .qr-stat-table {
    display: block;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
}
</style>
