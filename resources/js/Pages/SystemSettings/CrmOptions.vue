<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { ROUTES } from '@/routes/app-paths'

type Option = { id: number; name: string; sort_order: number; is_active: boolean }

const props = defineProps<{
  type: string
  title: string
  options: Option[]
  canEdit: boolean
  tabs?: Array<{ type: string; title: string }>
}>()

definePage({ meta: { layout: 'default' } })

const { showConfirmDelete } = useDialog()
const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const base = computed(() => `${ROUTES.SYSTEM_SETTINGS}/crm-options/${props.type}`)
const dialog = ref(false)
const editingId = ref<number | null>(null)
const deleteError = ref('')
const form = useForm({ name: '', sort_order: 0, is_active: true })

function open(option?: Option) {
  editingId.value = option?.id ?? null
  form.clearErrors()
  form.name = option?.name ?? ''
  form.sort_order = option?.sort_order ?? Math.max(0, ...props.options.map(o => o.sort_order)) + 1
  form.is_active = option?.is_active ?? true
  deleteError.value = ''
  dialog.value = true
}

function save() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`${base.value}/${editingId.value}`, options)
  else
    form.post(base.value, options)
}

async function remove(option: Option) {
  deleteError.value = ''
  if (await showConfirmDelete(`هل تريد حذف «${option.name}»؟`))
    router.delete(`${base.value}/${option.id}`, { preserveScroll: true, onError: errors => { deleteError.value = errors.name } })
}
</script>

<template>
  <Head :title="title" />
  <div dir="rtl">
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/${tabs?.length ? 'inventory' : 'crm'}`)"
    >
      {{ tabs?.length ? 'إعدادات المخزون' : 'إعدادات CRM' }}
    </VBtn>

    <VAlert
      v-if="deleteError"
      type="error"
      variant="tonal"
      class="mb-4"
    >
      {{ deleteError }}
    </VAlert>
    <VAlert
      v-else-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <VTabs
      v-if="tabs?.length"
      :model-value="type"
      class="mb-4"
    >
      <VTab
        v-for="t in tabs"
        :key="t.type"
        :value="t.type"
        @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/crm-options/${t.type}`)"
      >
        {{ t.title }}
      </VTab>
    </VTabs>

    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
        <span>{{ title }}</span>
        <div
          v-if="canEdit"
          class="d-flex flex-wrap gap-2"
        >
          <VBtn
            variant="tonal"
            prepend-icon="tabler-restore"
            @click="router.post(`${base}/restore-defaults`, {}, { preserveScroll: true })"
          >
            استعادة الافتراضي
          </VBtn>
          <VBtn
            prepend-icon="tabler-plus"
            @click="open()"
          >
            إضافة
          </VBtn>
        </div>
      </VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>الاسم</th>
            <th>الترتيب</th>
            <th>الحالة</th>
            <th v-if="canEdit">
              إجراءات
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="o in options"
            :key="o.id"
          >
            <td>{{ o.name }}</td>
            <td>{{ o.sort_order }}</td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="o.is_active ? 'success' : 'secondary'"
              >
                {{ o.is_active ? 'مفعل' : 'معطل' }}
              </VChip>
            </td>
            <td v-if="canEdit">
              <VBtn
                icon="tabler-edit"
                variant="text"
                size="small"
                aria-label="تعديل"
                @click="open(o)"
              />
              <VBtn
                icon="tabler-trash"
                variant="text"
                size="small"
                color="error"
                aria-label="حذف"
                @click="remove(o)"
              />
            </td>
          </tr>
          <tr v-if="!options.length">
            <td
              :colspan="canEdit ? 4 : 3"
              class="text-center text-medium-emphasis"
            >
              لا توجد عناصر بعد
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VDialog
      v-model="dialog"
      max-width="480"
    >
      <VCard
        dir="rtl"
        :title="editingId ? 'تعديل' : 'إضافة'"
      >
        <VForm @submit.prevent="save">
          <VCardText class="d-flex flex-column gap-4">
            <AppTextField
              v-model="form.name"
              label="الاسم"
              maxlength="50"
              :error-messages="form.errors.name"
            />
            <AppTextField
              v-model="form.sort_order"
              label="الترتيب"
              type="number"
              min="0"
              :error-messages="form.errors.sort_order"
            />
            <VSwitch
              v-model="form.is_active"
              label="مفعل"
              hide-details="auto"
              :error-messages="form.errors.is_active"
            />
          </VCardText>
          <VCardActions class="px-4 pb-4">
            <VBtn
              type="submit"
              color="primary"
              variant="flat"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
            <VBtn @click="dialog = false">
              إلغاء
            </VBtn>
          </VCardActions>
        </VForm>
      </VCard>
    </VDialog>
  </div>
</template>
