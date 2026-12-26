<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useDialog } from '@/composables/useDialog'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { usePermission } from '@/composables/usePermission'

const { hasPermission } = usePermission()

const props = defineProps<{
  asset: {
    id: number
    asset_tag: string
    serial_number: string
    condition: string
    status: string
    location: string | null
    notes: string | null
    assigned_at: string | null
    inventory_item: {
      id: number
      name: string
      category: string
      brand: string | null
      model: string | null
      image: string | null
    }
    assigned_user: {
      id: number
      name: string
      email: string
    } | null
  }
  users: Array<{ id: number; name: string; email: string }>
  custody_logs: Array<{ id: number; action: string; user: string | null; notes: string | null; at: string }>
}>()

// الإجراء يظهر بنص وأيقونة معاً (اللون وحده لا يكفي)
const custodyMeta: Record<string, { label: string; icon: string; color: string }> = {
  assigned: { label: 'تم التسليم', icon: 'tabler-user-plus', color: 'primary' },
  returned: { label: 'تم الإرجاع', icon: 'tabler-arrow-back-up', color: 'success' },
  transferred: { label: 'تم النقل', icon: 'tabler-arrows-exchange', color: 'warning' },
}

const assignForm = useForm({
  user_id: '',
  notes: '',
})

const unassignForm = useForm({
  notes: '',
})

const transferForm = useForm({
  user_id: '',
  notes: '',
})

const isAssignDialogVisible = ref(false)
const isUnassignDialogVisible = ref(false)
const isTransferDialogVisible = ref(false)

const userOptions = props.users.map(user => ({
  title: `${user.name} (${user.email})`,
  value: user.id,
}))

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    available: 'success',
    assigned: 'primary',
    maintenance: 'warning',
    out_of_order: 'error',
    broken: 'error',
    retired: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    available: 'متاح',
    assigned: 'معين',
    maintenance: 'في الصيانة',
    out_of_order: 'متعطل',
    broken: 'تالف',
    retired: 'متقاعد',
  }
  return labels[status] || 'غير محدد'
}

function getConditionColor(condition: string) {
  const colors: Record<string, string> = {
    new: 'success',
    good: 'primary',
    fair: 'warning',
    damaged: 'error',
    retired: 'secondary',
  }
  return colors[condition] || 'secondary'
}

function getConditionLabel(condition: string) {
  const labels: Record<string, string> = {
    new: 'جديد',
    good: 'جيد',
    fair: 'متوسط',
    damaged: 'تالف',
    retired: 'متقاعد',
  }
  return labels[condition] || condition
}

function assignAsset() {
  assignForm.post(`/inventory/assets/${props.asset.id}/assign`, {
    preserveScroll: true,
    onSuccess: () => {
      isAssignDialogVisible.value = false
      assignForm.reset()
      router.reload()
    },
  })
}

function unassignAsset() {
  unassignForm.post(`/inventory/assets/${props.asset.id}/unassign`, {
    preserveScroll: true,
    onSuccess: () => {
      isUnassignDialogVisible.value = false
      unassignForm.reset()
      router.reload()
    },
  })
}

function transferAsset() {
  transferForm.post(`/inventory/assets/${props.asset.id}/transfer`, {
    preserveScroll: true,
    onSuccess: () => {
      isTransferDialogVisible.value = false
      transferForm.reset()
      router.reload()
    },
  })
}

const { showConfirmDelete } = useDialog()

async function deleteAsset() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الأصل؟')) {
    router.delete(`/inventory/assets/${props.asset.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/inventory?tab=assets')
      },
    })
  }
}
</script>

<template>
  <Head :title="asset.asset_tag" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>الأصل: {{ asset.asset_tag }}</span>
            <div class="d-flex gap-2">
              <VBtn
                v-if="asset.status === 'available'"
                color="primary"
                variant="tonal"
                @click="isAssignDialogVisible = true"
              >
                تعيين
              </VBtn>
              <VBtn
                v-if="asset.status === 'assigned'"
                color="warning"
                variant="tonal"
                @click="isUnassignDialogVisible = true"
              >
                إلغاء التعيين
              </VBtn>
              <VBtn
                v-if="asset.status === 'assigned'"
                color="info"
                variant="tonal"
                @click="isTransferDialogVisible = true"
              >
                نقل
              </VBtn>
              <VBtn
                v-if="hasPermission('assets.main.edit')"
                variant="tonal"
                color="info"
                prepend-icon="tabler-edit"
                @click="router.visit(`/inventory/assets/${asset.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                color="error"
                variant="tonal"
                @click="deleteAsset"
              >
                حذف
              </VBtn>
              <VBtn
                variant="tonal"
                @click="router.visit('/inventory?tab=assets')"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol
                v-if="asset.inventory_item.image"
                cols="12"
                md="4"
              >
                <VAvatar
                  size="200"
                  :image="asset.inventory_item.image"
                  class="mb-4"
                />
              </VCol>

              <VCol
                cols="12"
                :md="asset.inventory_item.image ? 8 : 12"
              >
                <VRow>
                  <VCol
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      رقم الأصل
                    </p>
                    <p class="text-body-1 font-weight-medium">
                      {{ asset.asset_tag }}
                    </p>
                  </VCol>

                  <VCol
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      الرقم التسلسلي
                    </p>
                    <p class="text-body-1 font-weight-medium">
                      {{ asset.serial_number }}
                    </p>
                  </VCol>

                  <VCol
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      عنصر المخزون
                    </p>
                    <p class="text-body-1 font-weight-medium">
                      {{ asset.inventory_item.name }} ({{ asset.inventory_item.category }})
                    </p>
                  </VCol>

                  <VCol
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      الحالة الفنية
                    </p>
                    <VChip
                      :color="getConditionColor(asset.condition)"
                      size="small"
                      variant="tonal"
                    >
                      {{ getConditionLabel(asset.condition) }}
                    </VChip>
                  </VCol>

                  <VCol
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      حالة الأصل
                    </p>
                    <VChip
                      :color="getStatusColor(asset.status)"
                      size="small"
                      variant="tonal"
                    >
                      {{ getStatusLabel(asset.status) }}
                    </VChip>
                  </VCol>

                  <VCol cols="12">
                    <p class="text-body-2 mb-1">
                      الموقع/العنوان
                    </p>
                    <p class="text-body-1 font-weight-medium">
                      {{ asset.location || '-' }}
                    </p>
                  </VCol>

                  <VCol
                    v-if="asset.assigned_user"
                    cols="12"
                    md="6"
                  >
                    <p class="text-body-2 mb-1">
                      المعين إلى
                    </p>
                    <div>
                      <p class="text-body-1 font-weight-medium">
                        {{ asset.assigned_user.name }}
                      </p>
                      <p class="text-caption text-medium-emphasis">
                        {{ asset.assigned_user.email }}
                      </p>
                      <p
                        v-if="asset.assigned_at"
                        class="text-caption text-medium-emphasis"
                      >
                        تم التعيين في: {{ asset.assigned_at }}
                      </p>
                    </div>
                  </VCol>

                  <VCol
                    v-if="asset.notes"
                    cols="12"
                  >
                    <p class="text-body-2 mb-1">
                      ملاحظات
                    </p>
                    <p class="text-body-1">
                      {{ asset.notes }}
                    </p>
                  </VCol>
                </VRow>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <VCard class="mt-6">
          <VCardItem title="سجل العهدة" subtitle="من استلم الأصل ومن سلّمه ومتى" />
          <VCardText>
            <p
              v-if="!custody_logs.length"
              class="text-body-1 text-medium-emphasis mb-0"
            >
              لا توجد حركات بعد. أول تسليم لموظف سيظهر هنا.
            </p>
            <VTimeline
              v-else
              side="end"
              density="compact"
              align="start"
              truncate-line="both"
            >
              <VTimelineItem
                v-for="log in custody_logs"
                :key="log.id"
                :dot-color="(custodyMeta[log.action] || custodyMeta.assigned).color"
                size="small"
              >
                <template #icon>
                  <VIcon
                    :icon="(custodyMeta[log.action] || custodyMeta.assigned).icon"
                    size="16"
                  />
                </template>
                <div class="d-flex flex-wrap align-center gap-2">
                  <span class="text-body-1 font-weight-medium">
                    {{ (custodyMeta[log.action] || custodyMeta.assigned).label }}
                  </span>
                  <span
                    v-if="log.user"
                    class="text-body-1"
                  >{{ log.action === 'returned' ? 'من' : 'إلى' }} {{ log.user }}</span>
                </div>
                <p class="text-caption text-medium-emphasis mb-0">
                  {{ log.at }}
                </p>
                <p
                  v-if="log.notes"
                  class="text-body-2 mb-0 mt-1"
                >
                  {{ log.notes }}
                </p>
              </VTimelineItem>
            </VTimeline>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Assign Dialog -->
    <VDialog
      v-model="isAssignDialogVisible"
      max-width="500"
    >
      <VCard>
        <VCardTitle>تعيين الأصل</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="assignAsset">
            <FormFeedbackSummary :inertia-form="assignForm" />
            <VRow>
              <VCol cols="12">
                <AppSelect
                  v-model="assignForm.user_id"
                  :items="userOptions"
                  label="المستخدم"
                  required
                  :error-messages="assignForm.errors.user_id"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="assignForm.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="assignForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="assignForm.processing"
                  >
                    تعيين
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isAssignDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Unassign Dialog -->
    <VDialog
      v-model="isUnassignDialogVisible"
      max-width="500"
    >
      <VCard>
        <VCardTitle>إلغاء تعيين الأصل</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="unassignAsset">
            <FormFeedbackSummary :inertia-form="unassignForm" />
            <VRow>
              <VCol cols="12">
                <AppTextarea
                  v-model="unassignForm.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="unassignForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="unassignForm.processing"
                  >
                    إلغاء التعيين
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isUnassignDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Transfer Dialog -->
    <VDialog
      v-model="isTransferDialogVisible"
      max-width="500"
    >
      <VCard>
        <VCardTitle>نقل الأصل</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="transferAsset">
            <FormFeedbackSummary :inertia-form="transferForm" />
            <VRow>
              <VCol cols="12">
                <AppSelect
                  v-model="transferForm.user_id"
                  :items="userOptions"
                  label="المستخدم الجديد"
                  required
                  :error-messages="transferForm.errors.user_id"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="transferForm.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="transferForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="transferForm.processing"
                  >
                    نقل
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isTransferDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
