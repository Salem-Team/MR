<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'

type LeaveType = {
  id: number
  name: string
  name_ar: string | null
  max_days_per_year: number
  is_paid: boolean
  requires_attachment: boolean
  is_active: boolean
}

defineProps<{ types: LeaveType[]; canEdit: boolean; embedded?: boolean }>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)

const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = useForm({ name_ar: '', max_days_per_year: 0, is_paid: true, requires_attachment: false, is_active: true })

function open(type?: LeaveType) {
  editingId.value = type?.id ?? null
  form.clearErrors()
  form.name_ar = type ? (type.name_ar || type.name) : ''
  form.max_days_per_year = type?.max_days_per_year ?? 0
  form.is_paid = type?.is_paid ?? true
  form.requires_attachment = type?.requires_attachment ?? false
  form.is_active = type?.is_active ?? true
  dialog.value = true
}

function save() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/leave-types/${editingId.value}`, options)
  else
    form.post('/hr/leave-types', options)
}
</script>

<template>
  <Head
    v-if="!embedded"
    title="أنواع الإجازات" />
  <div dir="rtl">
    <VBtn
      v-if="!embedded"
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/hr`)"
    >
      إعدادات الموارد البشرية
    </VBtn>

    <VAlert
      v-if="flashSuccess && !embedded"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
        <span>أنواع الإجازات</span>
        <VBtn
          v-if="canEdit"
          prepend-icon="tabler-plus"
          @click="open()"
        >
          إضافة
        </VBtn>
      </VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>النوع</th>
            <th>أيام السنة</th>
            <th>الأجر</th>
            <th>الإثبات</th>
            <th>الحالة</th>
            <th v-if="canEdit">
              إجراءات
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="t in types"
            :key="t.id"
          >
            <td>{{ t.name_ar || t.name }}</td>
            <td>{{ t.max_days_per_year }}</td>
            <td>{{ t.is_paid ? 'مدفوعة' : 'بدون أجر' }}</td>
            <td>{{ t.requires_attachment ? 'مطلوب' : 'غير مطلوب' }}</td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="t.is_active ? 'success' : 'secondary'"
              >
                {{ t.is_active ? 'مفعل' : 'معطل' }}
              </VChip>
            </td>
            <td v-if="canEdit">
              <VBtn
                icon="tabler-edit"
                variant="text"
                size="small"
                aria-label="تعديل"
                @click="open(t)"
              />
            </td>
          </tr>
          <tr v-if="!types.length">
            <td
              :colspan="canEdit ? 6 : 5"
              class="text-center text-medium-emphasis"
            >
              لا توجد أنواع بعد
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
        :title="editingId ? 'تعديل نوع إجازة' : 'إضافة نوع إجازة'"
      >
        <VForm @submit.prevent="save">
          <VCardText class="d-flex flex-column gap-4">
            <AppTextField
              v-model="form.name_ar"
              label="اسم النوع"
              maxlength="100"
              :error-messages="form.errors.name_ar"
            />
            <AppTextField
              v-model="form.max_days_per_year"
              label="عدد الأيام في السنة"
              type="number"
              min="0"
              max="365"
              :error-messages="form.errors.max_days_per_year"
            />
            <VSwitch
              v-model="form.is_paid"
              label="مدفوعة الأجر"
              hide-details="auto"
              :error-messages="form.errors.is_paid"
            />
            <VSwitch
              v-model="form.requires_attachment"
              label="تتطلب إرفاق إثبات"
              hide-details="auto"
              :error-messages="form.errors.requires_attachment"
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
