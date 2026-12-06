<script setup lang="ts">
/**
 * نقطة دخول «إضافة ملف تسوية»: التوجيه الأساسي يحدث من السيرفر إلى /clients/create أو /clients/{id}/edit.
 * هذه الصفحة تُعرض فقط عندما لا يتوفر لا clients.create ولا clients.edit للمستخدم.
 */
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps<{
  hubOnly?: boolean
  clients: Array<{ id: number; name: string; company: string | null }>
  can_clients_create?: boolean
  can_clients_edit?: boolean
  initialClientId?: number | null
}>()

const hubOnly = computed(() => props.hubOnly !== false)
const selectedClientId = ref<number | null>(props.initialClientId ?? null)

const clientItems = computed(() =>
  (props.clients || []).map(c => ({
    title: c.company ? `${c.name} — ${c.company}` : c.name,
    value: c.id,
  })),
)

function openClientEdit() {
  if (selectedClientId.value)
    router.visit(`/clients/${selectedClientId.value}/edit`)
}
</script>

<template>
  <Head title="إضافة ملف تسوية" />
  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="show-info-card">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
            <span class="text-h5">ملف تسوية عبر بيانات العميل</span>
            <VBtn
              variant="tonal"
              color="primary"
              href="/finance/client-files"
              prepend-icon="tabler-arrow-left"
            >
              رجوع للقائمة
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <template v-if="hubOnly">
              <VAlert type="info" variant="tonal" class="mb-4" border="start">
                بيانات ملف التسوية تُدخل من شاشة <strong>إضافة عميل</strong> أو <strong>تعديل عميل</strong> (قسم ملف التسوية) وليس من هنا، لتفادي تكرار الحقول.
              </VAlert>
              <p class="text-body-2 text-medium-emphasis mb-4">
                يلزم صلاحية <strong>clients.create</strong> أو <strong>clients.edit</strong> مع صلاحيات المالية المناسبة.
                إن وُجد لديك فقط <strong>finance.client_files.create</strong> دون تعديل العملاء، اطلب من المسؤول ضبط الدور أو إدخال الملف نيابة عنك من صفحة العميل.
              </p>
              <div v-if="can_clients_create" class="mb-4">
                <VBtn color="primary" variant="tonal" prepend-icon="tabler-user-plus" href="/clients/create">
                  إضافة عميل جديد (مع ملف تسوية)
                </VBtn>
              </div>
              <VRow v-if="can_clients_edit" class="align-end">
                <VCol cols="12" md="8">
                  <VSelect
                    v-model="selectedClientId"
                    :items="clientItems"
                    item-title="title"
                    item-value="value"
                    label="اختر عميلاً لفتح صفحة تعديله"
                    placeholder="عميل…"
                    clearable
                    density="comfortable"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <VBtn
                    color="primary"
                    block
                    :disabled="!selectedClientId"
                    prepend-icon="tabler-edit"
                    @click="openClientEdit"
                  >
                    فتح تعديل العميل
                  </VBtn>
                </VCol>
              </VRow>
            </template>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
