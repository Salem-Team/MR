<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import ReceiveOrderDialog from '@/components/inventory/ReceiveOrderDialog.vue'

interface Fee { id: number; field?: string; code: number; phone: string | null; client: string; amount: number; engineer: string | null; label: string; reopened: boolean }

const props = defineProps<{
  visitFees: Fee[]
  /** مبالغ حقول المراحل */
  stageAmounts?: Fee[]
  clients: Array<{
    id: number
    name: string
    stage?: string | null
    phone: string | null
    received_at: string | null
    officer: string | null
    cost_type: string | null
    materials: Array<{ id: number; name: string; unit: string; quantity: number; availability: string }>
    supply_orders: Array<{ id: number; number: string; status: string }>
  }>
  orders: Array<{ id: number; number: string; code: number | null; phone: string | null; client: string | null; status: string; supplier_id: number | null; materials: Array<{ id: number; name: string; unit: string; qty: number }> }>
  suppliers: Array<{ id: number; name: string }>
  canCost: boolean
}>()

const STATUS: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
}

const move = (id: number, action: 'order') =>
  router.patch(`/finance/supply-orders/${id}/${action}`, {}, { preserveScroll: true })

const receiving = ref<(typeof props.orders)[number] | null>(null)

const fees = computed(() => [...props.visitFees, ...(props.stageAmounts ?? [])])

const active = ref<Fee | null>(null)
const form = useForm({ amount: 0, payment_method: 'cash' as string | null, bank_account_id: null as number | null })

const openFee = (f: Fee) => {
  form.clearErrors()
  form.amount = f.amount
  form.payment_method = 'cash'
  form.bank_account_id = null
  active.value = f
}

const confirmFee = () => {
  const f = active.value!
  form.post(f.field ? `/finance/stage-amounts/${f.id}/${f.field}/confirm` : `/finance/visit-fees/${f.id}/confirm`, { preserveScroll: true, onSuccess: () => { active.value = null } })
}
</script>

<template>
  <Head title="طلبات المالية" />

  <div class="premium-page-container" dir="rtl">
    <AppPageHeader title="طلبات المالية" icon="tabler-inbox" />

    <DsTableCard v-if="fees.length" title="مبالغ بانتظار الاستلام" class="mb-6">
      <VTable>
        <thead>
          <tr><th>الكود</th><th>العميل</th><th>رقم التليفون</th><th>المبلغ مع</th><th>المبلغ (ج.م)</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="f in fees" :key="`${f.id}-${f.field ?? ''}`">
            <td>{{ f.code }}</td>
            <td>{{ f.client }} <span class="text-medium-emphasis">({{ f.label }})</span></td>
            <td dir="ltr" class="text-end">{{ f.phone ?? '—' }}</td>
            <td>{{ f.engineer ?? '—' }}</td>
            <td>{{ f.amount }}</td>
            <td class="text-end">
              <VBtn size="small" color="success" variant="tonal" @click="openFee(f)">استلمت المبلغ</VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard title="أوامر التوريد" class="mb-6">
      <VTable>
        <thead>
          <tr><th>رقم الأمر</th><th>الكود</th><th>العميل</th><th>رقم التليفون</th><th>الحالة</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="o in orders" :key="o.id">
            <td>{{ o.number }}</td>
            <td>{{ o.code }}</td>
            <td>{{ o.client }}</td>
            <td dir="ltr" class="text-end">{{ o.phone ?? '—' }}</td>
            <td><VChip :color="STATUS[o.status]?.color" size="small">{{ STATUS[o.status]?.label }}</VChip></td>
            <td class="text-end">
              <VBtn v-if="o.status === 'requested'" size="small" color="primary" variant="tonal" @click="move(o.id, 'order')">بدء الشراء</VBtn>
              <VBtn v-if="o.status === 'ordered'" size="small" color="success" variant="tonal" @click="receiving = o">تم الاستلام</VBtn>
            </td>
          </tr>
          <tr v-if="!orders.length"><td colspan="6" class="text-center text-medium-emphasis pa-6">لا توجد أوامر توريد مفتوحة</td></tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <DsTableCard title="عملاء التسعير والعرض">
      <VTable>
        <thead>
          <tr><th>الكود</th><th>العميل</th><th>المرحلة</th><th>رقم التليفون</th><th>تاريخ الاستلام</th><th>المكتب الفني</th><th>طريقة التسعير</th><th>الخامات</th><th>أوامر التوريد</th></tr>
        </thead>
        <tbody>
          <tr v-for="c in clients" :key="c.id">
            <td>{{ c.id }}</td>
            <td><a :href="`/clients/${c.id}`">{{ c.name }}</a></td>
            <td>{{ c.stage ?? '—' }}</td>
            <td dir="ltr" class="text-end">{{ c.phone ?? '—' }}</td>
            <td>{{ c.received_at }}</td>
            <td>{{ c.officer }}</td>
            <td>{{ c.cost_type ?? '—' }}</td>
            <td>{{ c.materials.map((m) => `${m.name} (${m.quantity} ${m.unit})`).join('، ') }}</td>
            <td>
              <VChip v-for="o in c.supply_orders" :key="o.id" :color="STATUS[o.status]?.color" size="small" class="me-1">{{ o.number }} - {{ STATUS[o.status]?.label }}</VChip>
            </td>
          </tr>
          <tr v-if="!clients.length"><td colspan="9" class="text-center text-medium-emphasis pa-6">لا يوجد عملاء في مرحلتك</td></tr>
        </tbody>
      </VTable>
    </DsTableCard>

    <ReceiveOrderDialog v-if="receiving" :order="receiving" :suppliers="suppliers" :can-cost="canCost" :url="`/finance/supply-orders/${receiving.id}/receive`" @close="receiving = null" />

    <VDialog :model-value="!!active" max-width="460" @update:model-value="active = null">
      <VCard v-if="active" title="استلام مبلغ" :subtitle="`${active.label} - ${active.client}`">
        <VCardText>
          <!-- بعد إلغاء دفعة يمكن تصحيح المبلغ -->
          <AppTextField v-model.number="form.amount" type="number" min="0.01" step="0.01" label="المبلغ (ج.م) *" :readonly="!active.reopened" :error-messages="form.errors.amount" class="mb-3" />
          <PaymentMethodSelect
            v-model="form.payment_method" v-model:bank-account-id="form.bank_account_id"
            :error-messages="form.errors.payment_method" :bank-error-messages="form.errors.bank_account_id"
          />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="active = null">إلغاء</VBtn>
          <VBtn color="success" variant="flat" :loading="form.processing" :disabled="!(form.amount > 0)" @click="confirmFee">استلمت المبلغ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
