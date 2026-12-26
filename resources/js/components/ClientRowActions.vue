<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import AssigneePicker from '@/components/AssigneePicker.vue'
import { assigneeIds, assigneePayload } from '@/utils/assignees'
import { telHref, whatsappHref } from '@/utils/phoneLinks'

export interface ClientRowActionsClient {
  id: number
  name: string
  phone?: string | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
  helper_ids?: number[]
}

const props = defineProps<{
  client: ClientRowActionsClient
  canEdit?: boolean
  canAssign?: boolean
  canDelete?: boolean
  salesUsers?: Array<{ id: number; name: string }>
  dense?: boolean
}>()

const emit = defineEmits<{
  view: []
  edit: []
  delete: []
  addAction: [payload?: { initialType?: string; autoDial?: boolean }]
}>()

function assignTo(ids: number[]) {
  router.patch(`/leads/${props.client.id}/assign`, assigneePayload(ids), {
    preserveScroll: true,
    preserveState: true,
  })
}

function callClient() {
  emit('addAction', { autoDial: true })
}
</script>

<template>
  <div
    class="client-row-actions"
    :class="{ 'client-row-actions--dense': dense }"
  >
    <VTooltip
      v-if="!dense"
      text="عرض"
    >
      <template #activator="{ props: tip }">
        <VBtn
          v-bind="tip"
          icon
          size="small"
          variant="tonal"
          color="primary"
          class="action-btn"
          aria-label="عرض"
          @click="emit('view')"
        >
          <VIcon
            size="18"
            icon="tabler-eye"
          />
        </VBtn>
      </template>
    </VTooltip>

    <VTooltip
      v-if="canEdit"
      text="اتصال"
    >
      <template #activator="{ props: tip }">
        <VBtn
          v-bind="tip"
          icon
          size="small"
          variant="tonal"
          color="secondary"
          class="action-btn"
          aria-label="اتصال"
          :disabled="!telHref(client.phone)"
          @click="callClient"
        >
          <VIcon
            size="18"
            icon="tabler-phone"
          />
        </VBtn>
      </template>
    </VTooltip>

    <VTooltip
      v-if="canEdit"
      text="إضافة إجراء"
    >
      <template #activator="{ props: tip }">
        <VBtn
          v-bind="tip"
          icon
          size="small"
          variant="tonal"
          color="secondary"
          class="action-btn"
          aria-label="إضافة إجراء"
          @click="emit('addAction')"
        >
          <VIcon
            size="18"
            icon="tabler-plus"
          />
        </VBtn>
      </template>
    </VTooltip>

    <VBtn
      v-if="dense"
      icon
      variant="text"
      class="action-btn action-btn--whatsapp"
      color="success"
      aria-label="واتساب"
      :disabled="!whatsappHref(client.phone)"
      :href="whatsappHref(client.phone) ?? undefined"
      target="_blank"
      rel="noopener"
    >
      <VIcon size="22" icon="tabler-brand-whatsapp" />
    </VBtn>

    <VMenu
      v-if="canAssign && !dense"
      location="bottom"
      :close-on-content-click="false"
    >
      <template #activator="{ props: menuProps }">
        <VTooltip text="إسناد">
          <template #activator="{ props: tip }">
            <VBtn
              v-bind="{ ...tip, ...menuProps }"
              icon
              size="small"
              variant="tonal"
          color="secondary"
              class="action-btn"
              aria-label="إسناد"
            >
              <VIcon
                size="18"
                icon="tabler-user-plus"
              />
            </VBtn>
          </template>
        </VTooltip>
      </template>
      <template #default="{ isActive }">
        <AssigneePicker
          :users="salesUsers ?? []"
          :model-value="assigneeIds(client.assigned_to, client.helper_ids)"
          @save="(ids) => { isActive.value = false; assignTo(ids) }"
        />
      </template>
    </VMenu>

    <VMenu location="bottom end">
      <template #activator="{ props: menuProps }">
        <VTooltip text="المزيد">
          <template #activator="{ props: tip }">
            <VBtn
              v-bind="{ ...tip, ...menuProps }"
              icon
              size="small"
              variant="tonal"
          color="secondary"
              class="action-btn"
              aria-label="المزيد"
            >
              <VIcon
                size="18"
                icon="tabler-dots"
              />
            </VBtn>
          </template>
        </VTooltip>
      </template>
      <VList density="compact" min-width="180">
        <VListItem
          v-if="dense"
          prepend-icon="tabler-eye"
          title="عرض"
          @click="emit('view')"
        />
        <VListItem
          v-if="!dense && client.phone && whatsappHref(client.phone)"
          prepend-icon="tabler-brand-whatsapp"
          title="واتساب"
          :href="whatsappHref(client.phone)!"
          target="_blank"
          rel="noopener"
        />
        <VListItem
          v-if="canEdit"
          prepend-icon="tabler-edit"
          title="تعديل"
          @click="emit('edit')"
        />
        <VListItem
          v-if="canDelete"
          prepend-icon="tabler-trash"
          title="حذف"
          class="text-error"
          @click="emit('delete')"
        />
      </VList>
    </VMenu>
  </div>
</template>

<style scoped>
.client-row-actions {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 4px;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 8px 20px -14px rgba(15, 23, 42, 0.35);
}

.action-btn {
  opacity: 0.88;
}

/* dense = كارت الموبايل: أزرار متساوية بعرض الكارت */
.client-row-actions--dense {
  display: flex;
  gap: 8px;
  padding: 0;
  border: 0;
  background: none;
  box-shadow: none;
}

.client-row-actions--dense .action-btn {
  flex: 1;
  width: auto;
  height: 52px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 14px;
}

.client-row-actions--dense .action-btn--whatsapp {
  color: rgb(var(--v-theme-success));
  border-color: rgba(var(--v-theme-success), 0.5);
}

.action-btn:hover {
  opacity: 1;
  background: rgba(var(--v-theme-primary), 0.08) !important;
}
</style>
