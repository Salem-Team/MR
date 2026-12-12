<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { telHref, whatsappHref } from '@/utils/phoneLinks'

export interface ClientRowActionsClient {
  id: number
  name: string
  phone?: string | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
}

const props = defineProps<{
  client: ClientRowActionsClient
  canEdit?: boolean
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

function assignTo(userId: number | null) {
  router.patch(`/leads/${props.client.id}/assign`, { assigned_to: userId }, {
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
    <VTooltip text="عرض">
      <template #activator="{ props: tip }">
        <VBtn
          v-bind="tip"
          icon
          size="small"
          variant="text"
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
          variant="text"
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
          variant="text"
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

    <VMenu
      v-if="canEdit"
      location="bottom"
    >
      <template #activator="{ props: menuProps }">
        <VTooltip text="إسناد">
          <template #activator="{ props: tip }">
            <VBtn
              v-bind="{ ...tip, ...menuProps }"
              icon
              size="small"
              variant="text"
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
      <VList density="compact" min-width="200">
        <VListItem
          title="غير مسند"
          :active="!client.assigned_to"
          @click="assignTo(null)"
        />
        <VListItem
          v-for="u in (salesUsers ?? [])"
          :key="u.id"
          :title="u.name"
          :active="client.assigned_to === u.id"
          @click="assignTo(u.id)"
        />
      </VList>
    </VMenu>

    <VMenu location="bottom end">
      <template #activator="{ props: menuProps }">
        <VTooltip text="المزيد">
          <template #activator="{ props: tip }">
            <VBtn
              v-bind="{ ...tip, ...menuProps }"
              icon
              size="small"
              variant="text"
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
          v-if="client.phone && whatsappHref(client.phone)"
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

/* dense = كارت الموبايل: كل الإجراءات في صف واحد بمساحة لمس 44px */
.client-row-actions--dense {
  display: flex;
  justify-content: space-around;
}

.client-row-actions--dense .action-btn {
  width: 44px;
  height: 44px;
}

.action-btn:hover {
  opacity: 1;
  background: rgba(var(--v-theme-primary), 0.08) !important;
}
</style>
