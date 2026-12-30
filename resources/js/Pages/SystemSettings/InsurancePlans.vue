<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'

type Plan = { id: number; name: string; monthly_cost: number; employee_share: number }

withDefaults(defineProps<{ plans: Plan[]; canEdit?: boolean; embedded?: boolean }>(), { canEdit: true })

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flash = computed(() => page.props.flash as { success?: string; error?: string } | undefined)

const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = useForm({ name: '', monthly_cost: 0, employee_share: 0 })

function open(plan?: Plan) {
  editingId.value = plan?.id ?? null
  form.clearErrors()
  form.name = plan?.name ?? ''
  form.monthly_cost = plan?.monthly_cost ?? 0
  form.employee_share = plan?.employee_share ?? 0
  dialog.value = true
}

function save() {
  const options = { preserveScroll: true, onSuccess: () => { dialog.value = false } }
  if (editingId.value)
    form.put(`/hr/insurance-plans/${editingId.value}`, options)
  else
    form.post('/hr/insurance-plans', options)
}

function remove(plan: Plan) {
  if (window.confirm(`حذف الفئة «${plan.name}»؟`))
    router.delete(`/hr/insurance-plans/${plan.id}`, { preserveScroll: true })
}
</script>

<template>
  <Head
    v-if="!embedded"
    title="فئات التأمين الطبي" />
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
      v-if="!embedded && (flash?.success || flash?.error)"
      :type="flash?.error ? 'error' : 'success'"
      variant="tonal"
      class="mb-4"
    >
      {{ flash?.error || flash?.success }}
    </VAlert>

    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
        <span>فئات التأمين الطبي</span>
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
            <th>الفئة</th>
            <th>التكلفة الشهرية</th>
            <th>حصة الموظف</th>
            <th v-if="canEdit">إجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="p in plans"
            :key="p.id"
          >
            <td>{{ p.name }}</td>
            <td>{{ p.monthly_cost }}</td>
            <td>{{ p.employee_share }}</td>
            <td v-if="canEdit">
              <VBtn
                icon="tabler-edit"
                variant="text"
                size="small"
                aria-label="تعديل"
                @click="open(p)"
              />
              <VBtn
                icon="tabler-trash"
                variant="text"
                size="small"
                color="error"
                aria-label="حذف"
                @click="remove(p)"
              />
            </td>
          </tr>
          <tr v-if="!plans.length">
            <td
              colspan="4"
              class="text-center text-medium-emphasis"
            >
              لا توجد فئات بعد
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
        :title="editingId ? 'تعديل فئة' : 'إضافة فئة'"
      >
        <VForm @submit.prevent="save">
          <VCardText class="d-flex flex-column gap-4">
            <AppTextField
              v-model="form.name"
              label="اسم الفئة (أ، ب، ج ...)"
              maxlength="100"
              :error-messages="form.errors.name"
            />
            <AppTextField
              v-model="form.monthly_cost"
              label="التكلفة الشهرية"
              type="number"
              min="0"
              step="0.01"
              :error-messages="form.errors.monthly_cost"
            />
            <AppTextField
              v-model="form.employee_share"
              label="حصة الموظف منها"
              type="number"
              min="0"
              step="0.01"
              :error-messages="form.errors.employee_share"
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
