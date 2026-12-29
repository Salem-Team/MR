<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { computed, ref } from 'vue'
import { useDialog } from '@/composables/useDialog'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsFieldList from '@/components/ds/DsFieldList.vue'
import AssetDepreciationCard from '@/components/assets/AssetDepreciationCard.vue'

const { hasPermission } = usePermission()

const props = defineProps<{
  places: Record<string, string>
  asset: {
    id: number
    asset_tag: string
    serial_number: string
    condition: string
    status: string
    location: string | null
    place: string | null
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
  finance: InstanceType<typeof AssetDepreciationCard>['$props']['finance'] | null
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

const details = computed(() => [
  { key: 'serial', label: 'الرقم التسلسلي', value: props.asset.serial_number, ltr: true },
  { key: 'item', label: 'عنصر المخزون', value: `${props.asset.inventory_item.name} (${props.asset.inventory_item.category})` },
  { key: 'place', label: 'مكان الأصل', value: props.asset.place ? props.places[props.asset.place] : null },
  { key: 'location', label: 'الموقع/العنوان', value: props.asset.location },
  { key: 'assignee', label: 'المعين إلى', value: props.asset.assigned_user?.name },
  { key: 'assigned_at', label: 'تم التعيين في', value: props.asset.assigned_at },
  { key: 'notes', label: 'ملاحظات', value: props.asset.notes, wide: true },
])

function assignAsset() {
  assignForm.post(`/assets/${props.asset.id}/assign`, {
    preserveScroll: true,
    onSuccess: () => {
      isAssignDialogVisible.value = false
      assignForm.reset()
      router.reload()
    },
  })
}

function unassignAsset() {
  unassignForm.post(`/assets/${props.asset.id}/unassign`, {
    preserveScroll: true,
    onSuccess: () => {
      isUnassignDialogVisible.value = false
      unassignForm.reset()
      router.reload()
    },
  })
}

function transferAsset() {
  transferForm.post(`/assets/${props.asset.id}/transfer`, {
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
    router.delete(`/assets/${props.asset.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/assets')
      },
    })
  }
}
</script>

<template>
  <Head :title="asset.asset_tag" />

  <div class="show-page-layout" dir="rtl">
    <AppPageHeader
      :title="`الأصل: ${asset.asset_tag}`"
      icon="tabler-device-desktop"
    >
      <template #title-append>
        <VChip :color="getStatusColor(asset.status)" size="small" variant="tonal">
          {{ getStatusLabel(asset.status) }}
        </VChip>
        <VChip :color="getConditionColor(asset.condition)" size="small" variant="tonal">
          الحالة الفنية: {{ getConditionLabel(asset.condition) }}
        </VChip>
      </template>
      <template #actions>
        <VBtn
          v-if="asset.status === 'available' && hasPermission('assets.main.assign')"
          color="primary"
          prepend-icon="tabler-user-plus"
          @click="isAssignDialogVisible = true"
        >
          تعيين
        </VBtn>
        <VBtn
          v-if="asset.status === 'assigned' && hasPermission('assets.main.assign')"
          color="primary"
          prepend-icon="tabler-transfer"
          @click="isTransferDialogVisible = true"
        >
          نقل
        </VBtn>
        <VBtn
          v-if="asset.status === 'assigned' && hasPermission('assets.main.assign')"
          color="warning"
          variant="tonal"
          @click="isUnassignDialogVisible = true"
        >
          إلغاء التعيين
        </VBtn>
        <VBtn
          v-if="hasPermission('assets.main.edit')"
          variant="tonal"
          prepend-icon="tabler-edit"
          @click="router.visit(`/assets/${asset.id}/edit`)"
        >
          تعديل
        </VBtn>
        <VMenu v-if="hasPermission('assets.main.delete')">
          <template #activator="{ props: menu }">
            <VBtn v-bind="menu" variant="tonal" color="secondary" prepend-icon="tabler-dots-vertical">
              المزيد
            </VBtn>
          </template>
          <VList>
            <VListItem class="text-error" prepend-icon="tabler-trash" title="حذف" @click="deleteAsset" />
          </VList>
        </VMenu>
        <VBtn
          prepend-icon="tabler-arrow-right"
          variant="text"
          color="secondary"
          @click="router.visit('/assets')"
        >
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <VCard>
      <VCardTitle class="pa-4">
        تفاصيل الأصل
      </VCardTitle>
      <VDivider />
      <VCardText>
        <VAvatar
          v-if="asset.inventory_item.image"
          size="160"
          :image="asset.inventory_item.image"
          rounded
          class="mb-4"
        />
        <DsFieldList :items="details">
          <template #assignee>
            <template v-if="asset.assigned_user">
              {{ asset.assigned_user.name }}
              <div class="text-caption text-medium-emphasis">
                {{ asset.assigned_user.email }}
              </div>
            </template>
            <template v-else>
              —
            </template>
          </template>
        </DsFieldList>
      </VCardText>
    </VCard>

    <AssetDepreciationCard v-if="finance" :asset-id="asset.id" :finance="finance" />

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
                  label="المستخدم *"
                  required
                  :error-messages="assignForm.errors.user_id"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="assignForm.notes"
                  label="ملاحظات (اختياري)"
                  rows="3"
                  :error-messages="assignForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex justify-space-between gap-4">
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isAssignDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                  <VBtn
                    type="submit"
                    :loading="assignForm.processing"
                  >
                    تعيين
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
            <VRow>
              <VCol cols="12">
                <AppTextarea
                  v-model="unassignForm.notes"
                  label="ملاحظات (اختياري)"
                  rows="3"
                  :error-messages="unassignForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex justify-space-between gap-4">
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isUnassignDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                  <VBtn
                    type="submit"
                    :loading="unassignForm.processing"
                  >
                    إلغاء التعيين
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
                  label="المستخدم الجديد *"
                  required
                  :error-messages="transferForm.errors.user_id"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="transferForm.notes"
                  label="ملاحظات (اختياري)"
                  rows="3"
                  :error-messages="transferForm.errors.notes"
                />
              </VCol>
              <VCol cols="12">
                <div class="d-flex justify-space-between gap-4">
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="isTransferDialogVisible = false"
                  >
                    إلغاء
                  </VBtn>
                  <VBtn
                    type="submit"
                    :loading="transferForm.processing"
                  >
                    نقل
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

<style scoped>
@media (max-width: 599px) {
  .show-page-layout :deep(.v-btn) {
    min-block-size: 44px;
    min-inline-size: 44px;
  }
}
</style>
