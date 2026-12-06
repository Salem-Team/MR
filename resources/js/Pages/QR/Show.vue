<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  qrCode: {
    id: number
    title: string
    content: string
    type: string
    typeLabel: string
    status: string
    statusLabel: string
    statusColor: string
    qrImageUrl: string | null
    scanUrl: string
    scans: number
    lastScanned: string | null
    expiresAt: string | null
    notes: string | null
    createdAt: string
    isExpired: boolean
    user: { id: number; name: string }
  }
  users: Array<{ id: number; name: string; email: string; role: string }>
  clients: Array<{ id: number; name: string; email: string; company?: string }>
}>()

const { showConfirmDelete } = useDialog()

async function deleteQrCode() {
  if (await showConfirmDelete('هل أنت متأكد من حذف رمز QR هذا؟')) {
    router.delete(`/qr/${props.qrCode.id}`, {
      onSuccess: () => {
        router.visit('/qr')
      },
    })
  }
}

function printCard() {
  window.print()
}
</script>

<template>
  <Head :title="qrCode.title" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol
        cols="12"
        md="8"
      >
        <VCard>
          <VCardTitle class="d-flex flex-column flex-md-row align-md-center justify-space-between gap-4">
            <h5 class="text-h5 mb-0 text-wrap">
              {{ qrCode.title }}
            </h5>
            <div class="d-flex flex-column flex-sm-row flex-wrap gap-2 w-100 w-md-auto">
              <VBtn
                variant="tonal"
                class="flex-grow-1 flex-sm-grow-0"
                @click="router.visit(`/qr/${qrCode.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                variant="tonal"
                color="error"
                class="flex-grow-1 flex-sm-grow-0"
                @click="deleteQrCode"
              >
                حذف
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                class="flex-grow-1 flex-sm-grow-0"
                @click="router.visit('/qr')"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol
                cols="12"
                md="6"
                class="text-center"
              >
                <div
                  v-if="qrCode.qrImageUrl"
                  class="mb-4 qr-show-preview-wrap"
                >
                  <img
                    :src="qrCode.qrImageUrl"
                    :alt="qrCode.title"
                    class="qr-show-preview"
                  >
                </div>
                <VAlert
                  v-else
                  type="warning"
                  variant="tonal"
                >
                  صورة رمز QR غير متوفرة
                </VAlert>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="mb-4">
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    النوع
                  </div>
                  <div class="text-body-1">
                    {{ qrCode.typeLabel }}
                  </div>
                </div>

                <div class="mb-4">
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    الحالة
                  </div>
                  <VChip
                    :color="qrCode.statusColor"
                    size="small"
                  >
                    {{ qrCode.statusLabel }}
                  </VChip>
                </div>

                <div class="mb-4">
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    عدد المسح
                  </div>
                  <div class="text-body-1">
                    {{ qrCode.scans }}
                  </div>
                </div>

                <div class="mb-4">
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    آخر مسح
                  </div>
                  <div class="text-body-1">
                    {{ formatDate(qrCode.lastScanned) }}
                  </div>
                </div>

                <div
                  v-if="qrCode.expiresAt"
                  class="mb-4"
                >
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    تاريخ انتهاء الصلاحية
                  </div>
                  <div class="text-body-1">
                    {{ formatDateTime(qrCode.expiresAt) }}
                  </div>
                </div>

                <div class="mb-4">
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    المحتوى
                  </div>
                  <div class="text-body-1 text-break">
                    {{ qrCode.content }}
                  </div>
                </div>

                <div
                  v-if="qrCode.notes"
                  class="mb-4"
                >
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    ملاحظات
                  </div>
                  <div class="text-body-1">
                    {{ qrCode.notes }}
                  </div>
                </div>

                <div class="d-flex flex-column flex-sm-row flex-wrap gap-2">
                  <VBtn
                    :href="qrCode.scanUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    prepend-icon="tabler-qrcode"
                    class="flex-grow-1 flex-sm-grow-0"
                  >
                    تجربة المسح
                  </VBtn>
                  <VBtn
                    :href="`/qr/${qrCode.id}/download`"
                    variant="tonal"
                    prepend-icon="tabler-download"
                    class="flex-grow-1 flex-sm-grow-0"
                  >
                    تحميل PNG
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    prepend-icon="tabler-printer"
                    class="flex-grow-1 flex-sm-grow-0"
                    @click="printCard"
                  >
                    طباعة
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        md="4"
      >
        <VCard variant="tonal">
          <VCardTitle>معلومات إضافية</VCardTitle>
          <VDivider />
          <VCardText>
            <div class="mb-3">
              <div class="text-body-2 text-medium-emphasis mb-1">
                المنشئ
              </div>
              <div class="text-body-1">
                {{ qrCode.user.name }}
              </div>
            </div>

            <div class="mb-3">
              <div class="text-body-2 text-medium-emphasis mb-1">
                تاريخ الإنشاء
              </div>
              <div class="text-body-1">
                {{ formatDateTime(qrCode.createdAt) }}
              </div>
            </div>

            <VAlert
              v-if="qrCode.isExpired"
              type="error"
              variant="tonal"
              class="mt-4"
            >
              رمز QR منتهي الصلاحية
            </VAlert>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.qr-show-preview-wrap {
  display: flex;
  justify-content: center;
  padding: 0.5rem;
  background: rgb(var(--v-theme-surface));
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.qr-show-preview {
  display: block;
  width: 100%;
  max-width: min(280px, 100%);
  height: auto;
  image-rendering: pixelated;
  image-rendering: crisp-edges;
}
</style>
