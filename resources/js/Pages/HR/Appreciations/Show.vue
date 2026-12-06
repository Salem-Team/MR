<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'

const props = defineProps<{
  appreciation: {
    id: number
    award_name: string
    description: string
    value?: number | null
    award_date: string
    achievement: string
    notes?: string | null
    is_public?: boolean
    user?: { name: string; employee_code?: string | null }
    award_type?: { name: string; icon?: string; color?: string }
    awarded_by?: { name: string }
    certificate_path?: string | null
  }
}>()
</script>

<template>
  <Head :title="(appreciation?.award_name as string) || 'تفاصيل التقدير'" />
  <div class="show-page" dir="rtl">
    <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between mb-5 gap-2">
      <h1 class="text-h5 text-sm-h4 font-weight-bold mb-0">
        شهادة التقدير
      </h1>
      <div class="d-flex flex-wrap gap-2 w-100 w-sm-auto">
        <VBtn variant="tonal" :href="`/hr/appreciations/${appreciation?.id}/edit`" class="flex-grow-1 flex-sm-grow-0">
          تعديل
        </VBtn>
        <VBtn variant="outlined" href="/hr/appreciations" class="flex-grow-1 flex-sm-grow-0">
          العودة للقائمة
        </VBtn>
      </div>
    </div>

    <VCard class="certificate-card mb-4">
      <VCardText class="pa-4 pa-sm-6">
        <div class="certificate-inner">
          <div class="certificate-title">
            شهادة تقدير
          </div>
          <div class="certificate-line">
            تمنح هذه الشهادة إلى
          </div>
          <div class="certificate-recipient">
            {{ appreciation?.user?.name ?? '-' }}
          </div>
          <div class="certificate-line">
            تقديرا لـ <strong>{{ appreciation?.award_name ?? '-' }}</strong>
          </div>
          <div class="certificate-achievement">
            {{ appreciation?.achievement ?? appreciation?.description ?? '-' }}
          </div>
          <div class="certificate-meta mt-4">
            <span>نوع التقدير: {{ appreciation?.award_type?.name ?? '-' }}</span>
            <span>التاريخ: {{ appreciation?.award_date ? new Date(appreciation.award_date).toLocaleDateString('ar-EG') : '-' }}</span>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VCard>
      <VCardText class="pa-4 pa-sm-5">
        <VRow>
          <VCol cols="12" md="6">
            <strong>الموظف:</strong> {{ appreciation?.user?.name ?? '-' }}
          </VCol>
          <VCol cols="12" md="6">
            <strong>مقدم التقدير:</strong> {{ appreciation?.awarded_by?.name ?? '-' }}
          </VCol>
          <VCol cols="12">
            <strong>الوصف:</strong> {{ appreciation?.description ?? '-' }}
          </VCol>
          <VCol cols="12" md="6">
            <strong>القيمة:</strong> {{ appreciation?.value != null ? appreciation.value : '-' }}
          </VCol>
          <VCol v-if="appreciation?.notes" cols="12">
            <strong>ملاحظات:</strong> {{ appreciation.notes }}
          </VCol>
        </VRow>
        <div v-if="appreciation?.certificate_path" class="mt-3">
          <VBtn color="primary" variant="tonal" :href="`/hr/appreciations/${appreciation.id}/download-certificate`" target="_blank">
            تحميل الشهادة
          </VBtn>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.show-page { padding: 16px; max-width: 980px; margin-inline: auto; }

.certificate-card {
  border: 2px solid var(--brand-primary);
  border-radius: 16px;
  background: linear-gradient(180deg, #f8fbff 0%, #fff 100%);
}

.certificate-inner { text-align: center; }
.certificate-title { font-size: 2rem; font-weight: 800; color: var(--brand-primary); margin-bottom: 0.5rem; }
.certificate-line { font-size: 1.1rem; margin-bottom: 0.4rem; }
.certificate-recipient { font-size: 1.8rem; font-weight: 800; color: #0b3d91; margin-bottom: 0.55rem; }
.certificate-achievement { font-size: 1rem; line-height: 1.9; color: rgba(0,0,0,0.75); }
.certificate-meta { display: flex; justify-content: center; gap: 16px; flex-wrap: wrap; font-size: 0.92rem; color: rgba(0,0,0,0.75); }

@media (max-width: 600px) {
  .certificate-title { font-size: 1.45rem; }
  .certificate-recipient { font-size: 1.3rem; }
}
</style>
