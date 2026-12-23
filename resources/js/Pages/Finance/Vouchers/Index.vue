<script setup lang="ts">
import { ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { paymentMethodLabel } from '@/constants/paymentMethods'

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
</script>

<template>
  <Head title="سندات القبض والصرف" />

  <VCard dir="rtl">
    <VCardTitle class="text-h5">
      سندات القبض والصرف
    </VCardTitle>
    <VCardText>
      <VForm
        class="d-flex flex-wrap gap-4"
        @submit.prevent="load()"
      >
        <AppTextField
          v-model="search"
          placeholder="بحث برقم السند أو الدفتر أو الطرف أو البيان"
          style="min-inline-size: 280px;"
        />
        <AppSelect
          v-model="type"
          :items="typeItems"
          style="min-inline-size: 160px;"
          @update:model-value="load()"
        />
        <VBtn type="submit">
          بحث
        </VBtn>
      </VForm>
    </VCardText>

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
              variant="text"
              size="small"
              aria-label="طباعة"
              :href="`/finance/vouchers/${v.id}/print?autoprint=1`"
              target="_blank"
            />
            <VBtn
              v-if="can.edit"
              icon="tabler-edit"
              variant="text"
              size="small"
              aria-label="رقم الدفتر"
              @click="editBook(v)"
            />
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

    <VPagination
      v-if="vouchers.last_page > 1"
      class="pa-3"
      :model-value="vouchers.current_page"
      :length="vouchers.last_page"
      :total-visible="5"
      @update:model-value="load"
    />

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
  </VCard>
</template>
