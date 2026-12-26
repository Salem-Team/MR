<script setup lang="ts">
/**
 * مكوّن موحد لأزرار الإجراءات: عرض | تعديل | حذف
 * يُستخدم في كل قوائم البيانات (Index) عبر النظام لضمان تجربة متسقة.
 * صلاحيات: سوبر أدمن يرَى كل الأزرار؛ وإلا من can (من الباكند) أو من permission store.
 */
import { computed, nextTick, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = withDefaults(
  defineProps<{
    showUrl?: string
    editUrl?: string
    /** إن وُجد يُستدعى router.delete(deleteUrl) بعد التأكيد */
    deleteUrl?: string
    permissionShow?: string
    permissionEdit?: string
    permissionDelete?: string
    /** صلاحيات من الباكند (أولوية مع سوبر أدمن) */
    can?: { show?: boolean; edit?: boolean; delete?: boolean }
    size?: 'small' | 'x-small'
    deleteConfirmMessage?: string
    preserveScroll?: boolean
    /** عرض زر الحذف حتى بدون deleteUrl (عندما الأب يمرر @delete فقط) */
    showDeleteButton?: boolean
    /** شريط أيقونات موحّد (خلفية خفيفة + حدود) للجداول والبطاقات */
    toolbar?: boolean
    /** الأب يعرض نافذة التأكيد بنفسه داخل @delete (مع showDeleteButton) */
    externalConfirm?: boolean
  }>(),
  {
    size: 'small',
    deleteConfirmMessage: 'هل أنت متأكد من الحذف؟ لا يمكن التراجع عن هذا الإجراء.',
    preserveScroll: true,
    showDeleteButton: false,
    toolbar: false,
  },
)

const emit = defineEmits<{ delete: [] }>()

const { hasPermission, isSuperAdmin } = usePermission()
const { showConfirmDelete, showAlert } = useDialog()

/** طلب حذف عبر الشبكة جارٍ — زر واحد لكل صف */
const deleteRequestPending = ref(false)

/**
 * أولوية: سوبر أدمن → حقل can من الباكند (إن وُجد كقيمة boolean) → slug الصلاحية.
 * لا نستخدم «عدم تمرير slug» كتصريح ضمني بالسماح — كان يُظهر زر الحذف للجميع ثم 403 من السيرفر.
 */
const canShow = computed(() => {
  if (isSuperAdmin.value)
    return true
  if (props.can && typeof props.can.show === 'boolean')
    return props.can.show
  if (props.permissionShow)
    return hasPermission(props.permissionShow)
  return true
})
const canEdit = computed(() => {
  if (isSuperAdmin.value)
    return true
  if (props.can && typeof props.can.edit === 'boolean')
    return props.can.edit
  if (props.permissionEdit)
    return hasPermission(props.permissionEdit)
  return false
})
/** يطابق useCrudCan: سوبر أدمن / can.delete من السيرفر / صلاحية slug — لا يكفي false من الباكند لإخفاء الزر إن كان slug يسمح (إصلاح انحراف الكاش أو RBAC). */
const canDelete = computed(() => {
  if (isSuperAdmin.value)
    return true
  if (props.can?.delete === true)
    return true
  if (props.permissionDelete && hasPermission(props.permissionDelete))
    return true
  return false
})
const showDelete = computed(() => {
  if (!canDelete.value)
    return false
  const url = String(props.deleteUrl ?? '').trim()
  return url.length > 0 || props.showDeleteButton
})

async function handleDelete(evt?: MouseEvent) {
  // stopPropagation فقط — لا preventDefault على الزر: دمج .prevent مع VBtn داخل VDataTable
  // كان يمنع تنفيذ الحذف/التأكيد في بعض المتصفحات (سلسلة أحداث Vuetify).
  evt?.stopPropagation()
  if (props.externalConfirm) {
    emit('delete')
    return
  }
  const confirmed = await showConfirmDelete(props.deleteConfirmMessage)
  if (!confirmed)
    return
  await nextTick()
  const delUrl = String(props.deleteUrl ?? '').trim()
  if (delUrl.length > 0) {
    deleteRequestPending.value = true
    router.delete(delUrl, {
      preserveScroll: props.preserveScroll,
      preserveState: false,
      onFinish: () => {
        deleteRequestPending.value = false
      },
      onError: (errs) => {
        const flat = errs && typeof errs === 'object'
          ? Object.values(errs as Record<string, unknown>).flat().filter(v => typeof v === 'string').join(' ')
          : ''
        showAlert(
          flat || 'تعذّر إتمام الحذف. قد لا تملك الصلاحية، أو انتهت الجلسة — حدّث الصفحة وحاول مرة أخرى.',
          'error',
        )
      },
    })
    return
  }
  if (props.showDeleteButton)
    emit('delete')
}

const iconPx = computed(() => (props.size === 'x-small' ? 18 : 20))
</script>

<template>
  <div
    class="d-flex gap-1 justify-end align-center flex-nowrap app-crud-actions"
    :class="{ 'app-crud-actions--toolbar': toolbar }"
  >
    <VTooltip v-if="showUrl && canShow" text="عرض" location="top">
      <template #activator="{ props: tProps }">
        <VBtn
          v-bind="tProps"
          icon
          :size="size"
          variant="tonal"
          color="primary"
          class="rounded-lg app-crud-actions__btn"
          aria-label="عرض"
          @click="router.visit(showUrl!)"
        >
          <VIcon :size="iconPx" icon="tabler-eye" />
        </VBtn>
      </template>
    </VTooltip>
    <VTooltip v-if="editUrl && canEdit" text="تعديل" location="top">
      <template #activator="{ props: tProps }">
        <VBtn
          v-bind="tProps"
          icon
          :size="size"
          variant="tonal"
          color="info"
          class="rounded-lg app-crud-actions__btn"
          aria-label="تعديل"
          @click="router.visit(editUrl!)"
        >
          <VIcon :size="iconPx" icon="tabler-edit" />
        </VBtn>
      </template>
    </VTooltip>
    <!-- بدون VTooltip على الحذف: دمج onClick مع التلميح كان يمنع تنفيذ handleDelete في بعض المتصفحات/الجداول -->
    <VBtn
      v-if="showDelete"
      type="button"
      icon
      :size="size"
      variant="tonal"
      color="error"
      class="rounded-lg app-crud-actions__btn"
      aria-label="حذف"
      title="حذف"
      :loading="deleteRequestPending"
      :disabled="deleteRequestPending"
      @click.stop="handleDelete"
    >
      <VIcon :size="iconPx" icon="tabler-trash" />
    </VBtn>
  </div>
</template>

<style scoped lang="scss">
.app-crud-actions--toolbar {
  padding: 6px 8px;
  border-radius: 14px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  width: fit-content;
  max-width: 100%;
  margin-inline-start: auto;
}

.app-crud-actions__btn {
  min-width: 36px !important;
  min-height: 36px !important;
}
</style>
