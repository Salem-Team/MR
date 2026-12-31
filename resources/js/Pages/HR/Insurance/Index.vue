<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'

type Shares = {
  social_employee: number
  social_employer: number
  medical_employee: number
  medical_employer: number
  employee: number
  employer: number
}

defineProps<{
  rows: Array<{
    id: number
    name: string
    employee_code: string | null
    email: string | null
    phone: string | null
    social_insured: boolean
    social_insurance_number: string | null
    wage: number | null
    medical_insured: boolean
    plan: string | null
    shares: Shares | null
  }>
  totals: Shares | null
  counts: { social: number; medical: number }
}>()

definePage({ meta: { layout: 'default' } })

const money = (n: number | null | undefined) => n ? n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'
</script>

<template>
  <Head title="التأمينات" />
  <div dir="rtl">
    <AppPageHeader
      title="التأمينات"
      icon="tabler-shield-check"
    >
      <template #meta>
        <p>اجتماعي: {{ counts.social }} · طبي: {{ counts.medical }} · من {{ rows.length }} موظف</p>
      </template>
    </AppPageHeader>

    <VCard>
      <VCardSubtitle class="pt-4">
        الحصص الشهرية للشهر الحالي
      </VCardSubtitle>
      <VTable>
        <thead>
          <tr>
            <th>الكود</th>
            <th>الموظف</th>
            <th>الموبايل</th>
            <th>التأمين الاجتماعي</th>
            <th>أجر الاشتراك</th>
            <th>حصة الموظف (اجتماعي)</th>
            <th>حصة الشركة (اجتماعي)</th>
            <th>التأمين الطبي</th>
            <th>حصة الموظف (طبي)</th>
            <th>حصة الشركة (طبي)</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="r in rows"
            :key="r.id"
            class="cursor-pointer"
            @click="router.visit(`/hr/employees/${r.id}`)"
          >
            <td>{{ r.employee_code || '—' }}</td>
            <td>{{ r.name }}<div v-if="r.email" class="text-caption text-medium-emphasis">{{ r.email }}</div></td>
            <td><bdi dir="ltr">{{ r.phone || '—' }}</bdi></td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="r.social_insured ? 'success' : 'secondary'"
              >
                {{ r.social_insured ? (r.social_insurance_number || 'مؤمَّن') : 'غير مؤمَّن' }}
              </VChip>
            </td>
            <td>{{ money(r.wage) }}</td>
            <td>{{ money(r.shares?.social_employee) }}</td>
            <td>{{ money(r.shares?.social_employer) }}</td>
            <td>
              <VChip
                size="small"
                variant="tonal"
                :color="r.medical_insured ? 'success' : 'secondary'"
              >
                {{ r.medical_insured ? (r.plan || 'مؤمَّن') : 'غير مؤمَّن' }}
              </VChip>
            </td>
            <td>{{ money(r.shares?.medical_employee) }}</td>
            <td>{{ money(r.shares?.medical_employer) }}</td>
          </tr>
          <tr v-if="!rows.length">
            <td
              colspan="10"
              class="text-center text-medium-emphasis"
            >
              لا يوجد موظفون
            </td>
          </tr>
        </tbody>
        <tfoot v-if="totals && rows.length">
          <tr class="font-weight-bold">
            <td colspan="5">
              الإجمالي (الموظفين {{ money(totals.employee) }} · الشركة {{ money(totals.employer) }})
            </td>
            <td>{{ money(totals.social_employee) }}</td>
            <td>{{ money(totals.social_employer) }}</td>
            <td />
            <td>{{ money(totals.medical_employee) }}</td>
            <td>{{ money(totals.medical_employer) }}</td>
          </tr>
        </tfoot>
      </VTable>
    </VCard>
  </div>
</template>
