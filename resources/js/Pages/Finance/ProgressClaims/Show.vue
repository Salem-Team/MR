<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import FigureCards from '@/components/finance/FigureCards.vue'
import { money, today } from '@/components/finance/overviewFormat'

const props = defineProps<{ claim: any; summary: any }>()

const { can } = useCan()
const { showConfirm, showConfirmDelete } = useDialog()
const isClient = computed(() => props.claim.direction === 'client')
const base = computed(() => `/finance/progress-claims/${props.claim.id}`)
const party = computed(() => isClient.value ? props.claim.client : props.claim.supplier)

const breakdown = computed(() => [
  ['إجمالي الأعمال', props.claim.gross],
  [`ضريبة القيمة المضافة (${props.claim.tax_percent}%)`, props.claim.tax_amount],
  [`محتجز ضمان الأعمال (${props.claim.retention_percent}%)`, -props.claim.retention_amount],
  [`خصم وإضافة (${props.claim.withholding_percent}%)`, -props.claim.withholding_amount],
  ['استرداد دفعة مقدمة', -props.claim.advance_deduction],
  [`خصومات أخرى${props.claim.deductions_note ? ` - ${props.claim.deductions_note}` : ''}`, -props.claim.other_deductions],
  ['الصافي المستحق', props.claim.net],
] as [string, number][])

async function act(action: string, message: string) {
  if (await showConfirm(message))
    router.post(`${base.value}/${action}`, {}, { preserveScroll: true })
}

async function destroy() {
  if (await showConfirmDelete('حذف مسودة المستخلص؟'))
    router.delete(base.value)
}

const releasing = ref(false)
const release = useForm({ amount: 0, date: today() })

function openRelease() {
  release.amount = props.summary.retention_left
  release.clearErrors()
  releasing.value = true
}
</script>

<template>
  <Head :title="`مستخلص ${claim.number}`" />

  <div dir="rtl">
    <AppPageHeader :title="`مستخلص ${claim.number}`" icon="tabler-file-stack">
      <template #actions>
        <VBtn variant="tonal" prepend-icon="tabler-printer" :href="`${base}/print`">
          PDF
        </VBtn>
        <template v-if="claim.status === 'draft'">
          <VBtn v-if="can('finance.progress_claims.delete')" variant="tonal" color="error" @click="destroy">
            حذف
          </VBtn>
          <VBtn v-if="can('finance.progress_claims.edit')" variant="tonal" @click="router.visit(`${base}/edit`)">
            تعديل
          </VBtn>
          <VBtn v-if="can('finance.progress_claims.edit')" @click="act('submit', 'تقديم المستخلص للاعتماد؟')">
            تقديم للاعتماد
          </VBtn>
        </template>
        <template v-if="can('finance.progress_claims.approve')">
          <template v-if="claim.status === 'submitted'">
            <VBtn variant="tonal" color="warning" @click="act('return', 'إعادة المستخلص للتعديل؟')">
              إعادة للتعديل
            </VBtn>
            <VBtn color="success" @click="act('approve', isClient ? 'الاعتماد يصدر فاتورة بالصافي ويرحّل القيد. متابعة؟' : 'الاعتماد يسجل المستحق للمقاول ويرحّل القيد. متابعة؟')">
              اعتماد
            </VBtn>
          </template>
          <template v-if="claim.status === 'approved'">
            <VBtn v-if="summary.retention_left > 0" variant="tonal" @click="openRelease">
              الإفراج عن المحتجز
            </VBtn>
            <VBtn variant="tonal" color="error" @click="act('cancel', 'إلغاء المستخلص يعكس قيوده ويحذف فاتورته. متابعة؟')">
              إلغاء المستخلص
            </VBtn>
          </template>
        </template>
        <VBtn prepend-icon="tabler-arrow-right" @click="router.visit(`/finance/${claim.direction}-claims`)">
          رجوع
        </VBtn>
      </template>
    </AppPageHeader>

    <FigureCards
      v-if="claim.status === 'approved'"
      :items="[
        { label: 'الصافي المستحق', value: claim.net + claim.retention_released },
        { label: isClient ? 'المحصّل' : 'المسدد', value: summary.paid, color: 'success' },
        { label: 'المتبقي', value: summary.remaining, color: 'error' },
        { label: 'محتجز لم يُفرج عنه', value: summary.retention_left },
      ]"
    />

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              الحالة
            </div>{{ summary.status_label }}<span v-if="claim.approver"> - {{ claim.approver.name }}</span>
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              {{ isClient ? 'العميل' : 'المقاول' }}
            </div>
            <Link v-if="!isClient" :href="`/finance/suppliers/${party?.id}`">
              {{ party?.name }}
            </Link>
            <span v-else>{{ party?.name }}</span>
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              المشروع
            </div>{{ claim.project?.name }}
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              العقد
            </div>{{ claim.contract?.contract_number || claim.contract?.title || '—' }}
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              التاريخ
            </div>{{ summary.claim_date }}
          </VCol>
          <VCol cols="6" md="3">
            <div class="text-medium-emphasis">
              الاستحقاق
            </div>{{ summary.due_date || '—' }}
          </VCol>
          <VCol v-if="claim.invoices?.length" cols="12" md="6">
            <div class="text-medium-emphasis">
              الفواتير (التحصيل من عليها)
            </div>
            <Link v-for="inv in claim.invoices" :key="inv.id" :href="`/finance/invoices/${inv.id}`" class="me-3">
              {{ inv.invoice_number }}
            </Link>
          </VCol>
          <VCol v-if="claim.notes" cols="12">
            <div class="text-medium-emphasis">
              ملاحظات
            </div>{{ claim.notes }}
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <DsTableCard title="البنود">
      <VTable>
        <thead>
          <tr><th>البند</th><th>الوحدة</th><th>كمية العقد</th><th>السابق</th><th>الحالي</th><th>الإجمالي</th><th>الإنجاز</th><th>السعر</th><th>القيمة</th></tr>
        </thead>
        <tbody>
          <tr v-for="(i, index) in claim.items" :key="index">
            <td>{{ i.description }}</td>
            <td>{{ i.unit }}</td>
            <td>{{ i.contract_quantity }}</td>
            <td>{{ i.previous_quantity }}</td>
            <td>{{ i.quantity }}</td>
            <td>{{ Math.round((i.previous_quantity + i.quantity) * 10000) / 10000 }}</td>
            <td>{{ i.contract_quantity > 0 ? `${((i.previous_quantity + i.quantity) / i.contract_quantity * 100).toFixed(1)}%` : '—' }}</td>
            <td>{{ money(i.unit_price) }}</td>
            <td><span dir="ltr">{{ money(i.amount) }}</span></td>
          </tr>
        </tbody>
        <tfoot>
          <tr v-for="[label, value] in breakdown.filter((b, n) => b[1] || n === 0 || n === 6)" :key="label">
            <td colspan="8" class="font-weight-medium">
              {{ label }}
            </td>
            <td class="font-weight-medium">
              <span dir="ltr">{{ money(value) }}</span>
            </td>
          </tr>
        </tfoot>
      </VTable>
    </DsTableCard>

    <FormDialogShell v-if="releasing" title="الإفراج عن محتجز ضمان الأعمال" max-width="520" :loading="release.processing" @close="releasing = false" @submit="release.post(`${base}/release-retention`, { preserveScroll: true, onSuccess: () => { releasing = false; release.reset() } })">
      <FormFeedbackSummary :inertia-form="release" />
      <AppTextField v-model="release.amount" type="number" step="0.01" min="0.01" :max="summary.retention_left" label="المبلغ *" :hint="`المتبقي: ${money(summary.retention_left)}`" persistent-hint class="mb-4" />
      <AppDateTimePicker v-model="release.date" label="التاريخ *" />
    </FormDialogShell>
  </div>
</template>
