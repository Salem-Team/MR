<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  centers: {
    data: Array<{ id: number; code: string; name: string; project_id: number | null; is_active: boolean }>
    current_page: number
    last_page: number
  }
  filters: { search?: string }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.cost_centers.create',
    edit: 'finance.cost_centers.edit',
    delete: 'finance.cost_centers.delete',
  },
  () => props.can,
)
const { showConfirmDelete } = useDialog()
const page = usePage()
const deleteError = computed(() => (page.props.errors as Record<string, string> | undefined)?.error)
const search = ref(props.filters?.search || '')

function load(pageNumber = 1) {
  router.get('/finance/cost-centers', {
    search: search.value || undefined,
    page: pageNumber,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

async function destroyCenter(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف مركز التكلفة؟'))
    router.delete(`/finance/cost-centers/${id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="مراكز التكلفة" />

  <div dir="rtl">
    <VCard>
      <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-2">
        <span>مراكز التكلفة</span>
        <VBtn
          v-if="canCreate"
          prepend-icon="tabler-plus"
          @click="router.visit('/finance/cost-centers/create')"
        >
          إضافة مركز تكلفة
        </VBtn>
      </VCardTitle>
      <VDivider />
      <VCardText>
        <VAlert
          v-if="deleteError"
          type="error"
          variant="tonal"
          class="mb-4"
        >
          {{ deleteError }}
        </VAlert>
        <AppTextField
          v-model="search"
          placeholder="بحث بالكود أو الاسم"
          class="mb-4"
          clearable
          @keyup.enter="load()"
          @click:clear="search = ''; load()"
        />
        <VTable>
          <thead>
            <tr>
              <th>الكود</th>
              <th>الاسم</th>
              <th>النوع</th>
              <th>الحالة</th>
              <th>الإجراءات</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="center in centers.data"
              :key="center.id"
            >
              <td>{{ center.code }}</td>
              <td>{{ center.name }}</td>
              <td>{{ center.project_id ? 'مشروع' : 'عام' }}</td>
              <td>
                <VChip
                  :color="center.is_active ? 'success' : 'secondary'"
                  size="small"
                  label
                >
                  {{ center.is_active ? 'نشط' : 'موقوف' }}
                </VChip>
              </td>
              <td>
                <VBtn
                  v-if="canEdit"
                  icon
                  size="small"
                  variant="text"
                  aria-label="تعديل"
                  @click="router.visit(`/finance/cost-centers/${center.id}/edit`)"
                >
                  <VIcon icon="tabler-edit" />
                </VBtn>
                <VBtn
                  v-if="canDelete && !center.project_id"
                  icon
                  size="small"
                  variant="text"
                  color="error"
                  aria-label="حذف"
                  @click="destroyCenter(center.id)"
                >
                  <VIcon icon="tabler-trash" />
                </VBtn>
              </td>
            </tr>
            <tr v-if="!centers.data.length">
              <td
                colspan="5"
                class="text-center text-medium-emphasis"
              >
                لا توجد مراكز تكلفة
              </td>
            </tr>
          </tbody>
        </VTable>
        <CrmPagination
          v-if="centers.last_page > 1"
          :model-value="centers.current_page"
          :length="centers.last_page"
          class="mt-4"
          @update:model-value="load"
        />
      </VCardText>
    </VCard>
  </div>
</template>
