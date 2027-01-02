<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { paymentMethodLabel } from '@/constants/paymentMethods'
import { useDialog } from '@/composables/useDialog'
import { useCan } from '@/composables/useCan'

const { can: allowed } = useCan()

const props = defineProps<{
  vouchers: { data: any[]; current_page: number; last_page: number; total: number }
  filters: { type: string | null; search: string }
  can: { edit: boolean }
}>()

const search = ref(props.filters.search)
const type = ref(props.filters.type ?? '')

const typeItems = [
  { title: 'الكل', value: '' },
  { title: 'سند قبض', value: 'receipt' },
  { title: 'سند صرف', value: 'payment' },
]

const load = (page = 1) => router.get('/finance/vouchers', {
  search: search.value || undefined,
  type: type.value || undefined,
  page,
}, { preserveState: true, preserveScroll: true })

const editing = ref<any | null>(null)
const form = useForm({ book_number: '' })

function editBook(voucher: any) {
  editing.value = voucher
  form.book_number = voucher.book_number ?? ''
  form.clearErrors()
}

function saveBook() {
  form.put(`/finance/vouchers/${editing.value.id}`, { preserveScroll: true, onSuccess: () => editing.value = null })
}

const { showConfirmDelete } = useDialog()
// من البيانات الحالية لا من نسخة، فتظهر المرفقات بعد الرفع والحذف
const attachingId = ref<number | null>(null)
const attaching = computed(() => props.vouchers.data.find(v => v.id === attachingId.value))
const upload = useForm({ file: null as File | null })

function openAttachments(voucher: any) {
  attachingId.value = voucher.id
  upload.reset()
  upload.clearErrors()
}

const dropping = ref(false)
function dropFile(event: DragEvent) {
  dropping.value = false
  const file = event.dataTransfer?.files[0]
  if (file && !upload.processing) {
    upload.file = file
    uploadFile()
  }
}

function uploadFile() {
  upload.post(`/finance/vouchers/${attachingId.value}/attachments`, { preserveScroll: true, forceFormData: true, onSuccess: () => upload.reset() })
}

async function removeAttachment(id: number) {
  if (await showConfirmDelete('حذف هذا المرفق؟'))
    router.delete(`/finance/vouchers/${attachingId.value}/attachments/${id}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="سندات القبض والصرف" />

  <div dir="rtl">
    <AppPageHeader
      title="سندات القبض والصرف"
      icon="tabler-receipt"
    >
      <!-- السند يصدر تلقائياً من الحركة المالية، فالأزرار تفتح شاشة تسجيلها -->
      <template #actions>
        <VBtn
          v-if="allowed('finance.payments.create')"
          class="bg-white"
          prepend-icon="tabler-plus"
          @click="router.visit('/finance/payments/create')"
        >
          سند قبض (دفعة عميل)
        </VBtn>
        <VBtn
          v-if="allowed('finance.expenses.create')"
          class="bg-white"
          prepend-icon="tabler-plus"
          @click="router.visit('/finance/expenses/create')"
        >
          سند صرف (مصروف)
        </VBtn>
      </template>
    </AppPageHeader>

    <DsTableCard title="قائمة السندات">
      <template #tools>
      <VForm
        class="d-flex flex-wrap align-end gap-3"
        @submit.prevent="load()"
      >
        <AppTextField
          v-model="search"
          placeholder="بحث برقم السند أو الدفتر أو الطرف أو البيان"
          style="min-inline-size: 280px;"
          density="compact"
          hide-details
        />
        <AppSelect
          v-model="type"
          :items="typeItems"
          style="min-inline-size: 160px;"
          density="compact"
          hide-details
          @update:model-value="load()"
        />
        <VBtn type="submit">
          بحث
        </VBtn>
      </VForm>
      </template>

    <VTable>
      <thead>
        <tr>
          <th>رقم السند</th>
          <th>رقم الدفتر</th>
          <th>التاريخ</th>
          <th>الطرف</th>
          <th>المبلغ</th>
          <th>البيان</th>
          <th>طريقة الدفع</th>
          <th>الإجراءات</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="v in vouchers.data"
          :key="v.id"
        >
          <td>
            <span dir="ltr">{{ v.code }}</span>
            <VChip
              size="x-small"
              class="ms-1"
              :color="v.cancelled ? 'error' : v.type === 'receipt' ? 'success' : 'warning'"
            >
              {{ v.cancelled ? 'ملغى' : v.type_label }}
            </VChip>
          </td>
          <td>{{ v.book_number || '—' }}</td>
          <td>{{ v.date || '—' }}</td>
          <td>{{ v.party || '—' }}</td>
          <td>{{ Number(v.amount).toLocaleString('en-US', { minimumFractionDigits: 2 }) }} {{ v.currency }}</td>
          <td>{{ v.reason }}</td>
          <td>{{ paymentMethodLabel(v.method) }}</td>
          <td class="text-no-wrap">
            <VBtn
              icon="tabler-printer"
              variant="tonal"
              class="rounded-lg me-1"
              size="small"
              aria-label="طباعة"
              :href="`/finance/vouchers/${v.id}/print?autoprint=1`"
              target="_blank"
            />
            <VBtn
              v-if="can.edit"
              icon="tabler-edit"
              variant="tonal"
              color="info"
              class="rounded-lg me-1"
              size="small"
              aria-label="رقم الدفتر"
              @click="editBook(v)"
            />
            <VBtn
              variant="tonal"
              class="rounded-lg"
              size="small"
              prepend-icon="tabler-paperclip"
              aria-label="المرفقات"
              @click="openAttachments(v)"
            >
              {{ v.attachments.length || '' }}
            </VBtn>
          </td>
        </tr>
        <tr v-if="!vouchers.data.length">
          <td
            colspan="8"
            class="text-center text-medium-emphasis"
          >
            لا توجد سندات
          </td>
        </tr>
      </tbody>
    </VTable>

    <CrmPagination
      v-if="vouchers.last_page > 1"
      class="pa-3"
      :model-value="vouchers.current_page"
      :length="vouchers.last_page"
      @update:model-value="load"
    />

    </DsTableCard>

    <VDialog
      :model-value="!!attaching"
      max-width="520"
      @update:model-value="attachingId = null"
    >
      <VCard :title="`مرفقات السند - ${attaching?.code}`">
        <VCardText>
          <VList v-if="attaching?.attachments.length">
            <VListItem
              v-for="a in attaching.attachments"
              :key="a.id"
              :title="a.original_filename"
              :subtitle="`${(a.file_size / 1024).toFixed(0)} KB`"
            >
              <template #append>
                <VBtn
                  icon="tabler-download"
                  variant="text"
                  size="small"
                  aria-label="تنزيل"
                  :href="`/finance/vouchers/${attaching.id}/attachments/${a.id}`"
                />
                <VBtn
                  v-if="can.edit"
                  icon="tabler-trash"
                  variant="text"
                  size="small"
                  color="error"
                  aria-label="حذف"
                  @click="removeAttachment(a.id)"
                />
              </template>
            </VListItem>
          </VList>
          <p
            v-else
            class="text-medium-emphasis"
          >
            لا توجد مرفقات
          </p>

          <VForm
            v-if="can.edit"
            class="mt-4 pa-3 drop-zone"
            :class="{ 'is-over': dropping }"
            @submit.prevent="uploadFile"
            @dragover.prevent="dropping = true"
            @dragleave="dropping = false"
            @drop.prevent="dropFile"
          >
            <AppFileInput
              v-model="upload.file"
              label="اسحب الملف هنا أو اختره (PDF أو صورة، حتى 10 ميجا)"
              accept=".pdf,.jpg,.jpeg,.png,.webp"
              :error-messages="upload.errors.file"
            />
            <VBtn
              type="submit"
              class="mt-2"
              :disabled="!upload.file"
              :loading="upload.processing"
            >
              رفع
            </VBtn>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog
      :model-value="!!editing"
      max-width="400"
      @update:model-value="editing = null"
    >
      <VCard :title="`رقم الدفتر - ${editing?.code}`">
        <VCardText>
          <VForm @submit.prevent="saveBook">
            <AppTextField
              v-model="form.book_number"
              label="رقم الدفتر الورقي"
              :error-messages="form.errors.book_number"
            />
            <VBtn
              type="submit"
              class="mt-4"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.drop-zone {
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.3);
  border-radius: 8px;
}

.drop-zone.is-over {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}
</style>
