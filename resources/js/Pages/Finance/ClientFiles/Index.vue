<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = withDefaults(
  defineProps<{
    clientFiles: { data: any[]; total: number; current_page: number; per_page: number; links: any[] }
    clients: Array<{ id: number; name: string; company: string | null }>
    filters: { client_id?: string; search?: string; legal_entity?: string; government_entity?: string }
    governmentEntityFilterOptions?: string[]
    can?: { create?: boolean; edit?: boolean; delete?: boolean }
  }>(),
  { governmentEntityFilterOptions: () => [] },
)
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'finance.client_files.create',
    edit: 'finance.client_files.edit',
    delete: 'finance.client_files.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const search = ref(props.filters?.search || '')
const clientId = ref(props.filters?.client_id || '')
const legalEntity = ref(props.filters?.legal_entity || '')
const filterGovernmentEntity = ref(props.filters?.government_entity || '')

const legalEntityOptions = [
  { title: 'الكل', value: '' },
  { title: 'جمعية', value: 'جمعيه' },
  { title: 'شركة', value: 'شركه' },
  { title: 'فردي', value: 'فردي' },
]

const clientOptions = computed(() => {
  const opts = [{ title: 'الكل', value: '' }]
  props.clients?.forEach(c => opts.push({ title: c.company ? `${c.name} - ${c.company}` : c.name, value: String(c.id) }))
  return opts
})

function applyFilters() {
  router.get('/finance/client-files', {
    search: search.value || undefined,
    client_id: clientId.value || undefined,
    legal_entity: legalEntity.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    page: 1,
  }, { preserveState: true, preserveScroll: true })
}

const debouncedApplyFilters = useDebounceFn(applyFilters, 420)
watch([clientId, legalEntity, filterGovernmentEntity], debouncedApplyFilters)

watch(
  () => props.filters,
  (f) => {
    filterGovernmentEntity.value = (f?.government_entity as string) || ''
  },
  { deep: true },
)

const filesList = computed(() => props.clientFiles?.data ?? [])

function goToClientFilesPage(p: number) {
  router.get('/finance/client-files', {
    page: p,
    search: search.value || undefined,
    client_id: clientId.value || undefined,
    legal_entity: legalEntity.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
  }, { preserveState: true, preserveScroll: true })
}

async function deleteFile(fileId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف ملف التسوية هذا؟'))
    router.delete(`/finance/client-files/${fileId}`, { preserveScroll: true })
}

const hasClientFilesFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || clientId.value
    || legalEntity.value
    || String(filterGovernmentEntity.value || '').trim()
  ),
)

function resetClientFilesFilters() {
  search.value = ''
  clientId.value = ''
  legalEntity.value = ''
  filterGovernmentEntity.value = ''
  applyFilters()
}

const emptyClientFilesDescription = computed(() =>
  hasClientFilesFilters.value
    ? 'لم نجد ملفات تطابق البحث أو العميل أو الكيان أو الجهة. جرّب مسح المرشحات.'
    : 'لا توجد ملفات تسوية بعد. أضف ملف عميل لربط الأتعاب والرسوم والدفعات.',
)

const filterChips = computed(() => [
  search.value && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; applyFilters() } },
  clientId.value && { label: `العميل: ${clientOptions.value.find((o: any) => String(o.value) === String(clientId.value))?.title ?? clientId.value}`, clear: () => { clientId.value = '' } },
  legalEntity.value && { label: `الكيان: ${legalEntityOptions.find((o: any) => String(o.value) === String(legalEntity.value))?.title ?? legalEntity.value}`, clear: () => { legalEntity.value = '' } },
  filterGovernmentEntity.value && { label: `الجهة: ${filterGovernmentEntity.value}`, clear: () => { filterGovernmentEntity.value = '' } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="التسويات - ملفات العملاء" />
  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="التسويات"
        icon="tabler-file-report"
      >
        <template #actions>
          <VBtn
            v-if="canCreate"
            color="white"
            prepend-icon="tabler-plus"
            class="page-header-btn client-files-header-btn"
            href="/finance/client-files/create"
          >
            إضافة ملف تسوية
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <DsTableCard
      title="ملفات التسوية"
      :chips="filterChips"
      @reset="resetClientFilesFilters"
    >
      <template #search>
        <VTextField
          v-model="search"
          aria-label="بحث في ملفات التسوية"
          placeholder="بحث برقم الملف، اسم العميل، النشاط..."
          density="compact"
          variant="outlined"
          hide-details
          clearable
          prepend-inner-icon="tabler-search"
          @keyup.enter="applyFilters"
        />
      </template>
      <template #filters>
        <VSelect
          style="min-inline-size: 180px; max-inline-size: 240px;"
          v-model="clientId"
          :items="clientOptions"
          item-title="title"
          item-value="value"
          label="العميل"
          density="compact"
          variant="outlined"
          hide-details
          prepend-inner-icon="tabler-user"
        />
        <VSelect
          style="min-inline-size: 180px; max-inline-size: 240px;"
          v-model="legalEntity"
          :items="legalEntityOptions"
          item-title="title"
          item-value="value"
          label="الكيان القانوني"
          density="compact"
          variant="outlined"
          hide-details
          prepend-inner-icon="tabler-id"
        />
        <VCombobox
          style="min-inline-size: 180px; max-inline-size: 240px;"
          v-model="filterGovernmentEntity"
          :items="governmentEntityFilterOptions"
          label="الجهة (شركة العميل / الممول)"
          density="compact"
          variant="outlined"
          hide-details
          clearable
          prepend-inner-icon="tabler-building-community"
          placeholder="اكتب أو اختر…"
        />
      </template>
      <template #tools>
        <VBtn color="primary" variant="elevated" prepend-icon="tabler-search" @click="applyFilters">
          بحث
        </VBtn>
      </template>

      <div
        v-if="showMobileCards"
        class="cf-mobile-stack pa-2"
      >
        <template v-if="filesList.length">
          <VCard
            v-for="file in filesList"
            :key="file.id"
            variant="outlined"
            class="cf-mobile-card mb-3"
            elevation="0"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-2 mb-2">
                <VChip
                  color="primary"
                  variant="tonal"
                  size="small"
                  label
                >
                  {{ file.file_number }}
                </VChip>
              </div>
              <div class="text-body-1 font-weight-medium mb-1">
                {{ file.client?.name || file.funder_name || '—' }}
              </div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                الكيان: {{ file.legal_entity || '—' }}
              </div>
              <div class="text-body-2 text-medium-emphasis mb-3">
                النشاط: {{ file.activity || '—' }}
              </div>
              <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-eye"
                  :href="`/finance/client-files/${file.id}`"
                >
                  كشف الحساب
                </VBtn>
                <VBtn
                  v-if="canEdit"
                  size="small"
                  variant="tonal"
                  color="info"
                  prepend-icon="tabler-edit"
                  :href="`/finance/client-files/${file.id}/edit`"
                >
                  تعديل
                </VBtn>
                <VBtn
                  v-if="canDelete"
                  size="small"
                  variant="tonal"
                  color="error"
                  prepend-icon="tabler-trash"
                  @click="deleteFile(file.id)"
                >
                  حذف
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </template>
        <DsEmptyState
          v-else
          compact
          title="لا توجد ملفات"
          :description="emptyClientFilesDescription"
          icon="tabler-file-report"
        >
          <VBtn
            v-if="hasClientFilesFilters"
            variant="tonal"
            color="secondary"
            @click="resetClientFilesFilters"
          >
            إعادة تعيين الفلاتر
          </VBtn>
          <VBtn
            v-else-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            href="/finance/client-files/create"
          >
            إضافة ملف تسوية
          </VBtn>
        </DsEmptyState>
        <div
          v-if="filesList.length && (clientFiles?.last_page ?? 0) > 1"
          class="d-flex justify-center pt-2"
        >
          <CrmPagination
            :model-value="clientFiles?.current_page"
            :length="clientFiles?.last_page"
            @update:model-value="goToClientFilesPage"
          />
        </div>
      </div>
      <DsEmptyState
        v-else-if="!filesList.length"
        compact
        title="لا توجد ملفات"
        :description="emptyClientFilesDescription"
        icon="tabler-file-report"
        class="pa-6"
      >
        <VBtn
          v-if="hasClientFilesFilters"
          variant="tonal"
          color="secondary"
          @click="resetClientFilesFilters"
        >
          إعادة تعيين الفلاتر
        </VBtn>
        <VBtn
          v-else-if="canCreate"
          color="primary"
          prepend-icon="tabler-plus"
          href="/finance/client-files/create"
        >
          إضافة ملف تسوية
        </VBtn>
      </DsEmptyState>
      <VTable
        v-else
        class="data-table-enhanced"
        density="comfortable"
      >
        <thead>
          <tr>
            <th class="text-right">
              رقم الملف
            </th>
            <th class="text-right">
              العميل
            </th>
            <th class="text-right">
              الكيان القانونى
            </th>
            <th class="text-right">
              النشاط
            </th>
            <th class="text-right">
              الإجراءات
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="file in clientFiles?.data ?? []" :key="file.id">
            <td>
              <VChip color="primary" variant="tonal" size="small">
                {{ file.file_number }}
              </VChip>
            </td>
            <td>{{ file.client?.name || file.funder_name || '—' }}</td>
            <td>{{ file.legal_entity || '—' }}</td>
            <td>{{ file.activity || '—' }}</td>
            <td>
              <div class="d-flex gap-1 justify-center align-center actions-cell">
                <VTooltip text="كشف الحساب" location="top">
                  <template #activator="{ props: tProps }">
                    <VBtn
                      v-bind="tProps"
                      icon
                      size="small"
                      variant="tonal"
                      class="rounded-lg"
                      color="primary"
                      :href="`/finance/client-files/${file.id}`"
                    >
                      <VIcon icon="tabler-eye" size="18" />
                    </VBtn>
                  </template>
                </VTooltip>
                <VTooltip v-if="canEdit" text="تعديل" location="top">
                  <template #activator="{ props: tProps }">
                    <VBtn
                      v-bind="tProps"
                      icon
                      size="small"
                      variant="tonal"
                      class="rounded-lg"
                      color="info"
                      :href="`/finance/client-files/${file.id}/edit`"
                    >
                      <VIcon icon="tabler-edit" size="18" />
                    </VBtn>
                  </template>
                </VTooltip>
                <VTooltip v-if="canDelete" text="حذف" location="top">
                  <template #activator="{ props: tProps }">
                    <VBtn
                      v-bind="tProps"
                      icon
                      size="small"
                      variant="tonal"
                      class="rounded-lg"
                      color="error"
                      @click="deleteFile(file.id)"
                    >
                      <VIcon icon="tabler-trash" size="18" />
                    </VBtn>
                  </template>
                </VTooltip>
              </div>
            </td>
          </tr>
        </tbody>
      </VTable>
      <VDivider />
      <div class="d-flex align-center justify-space-between pa-3 flex-wrap gap-2">
        <span class="text-body-2 text-medium-emphasis">إجمالي {{ clientFiles?.total ?? 0 }} ملف</span>
        <CrmPagination
          v-if="!showMobileCards && clientFiles?.last_page > 1"
          :model-value="clientFiles?.current_page"
          :length="clientFiles?.last_page"
          @update:model-value="goToClientFilesPage"
        />
      </div>
    </DsTableCard>
  </div>
</template>

<style lang="scss" scoped>
.client-files-header-btn {
  color: rgb(var(--v-theme-primary)) !important;
  background: rgba(255, 255, 255, 0.95) !important;
}

.cf-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
