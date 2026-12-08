<script setup lang="ts">
import { computed } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  settings: { enabled: boolean; team_ids: number[]; user_ids: number[] }
  teams: Array<{ id: number; name: string; is_active: boolean }>
  users: Array<{ id: number; name: string }>
  canEdit: boolean
}>()

definePage({ meta: { layout: 'default' } })

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string } | undefined)?.success)
const form = useForm({ ...props.settings })
const teamItems = computed(() => props.teams.map(t => ({ id: t.id, name: t.is_active ? t.name : `${t.name} (معطل)` })))

function save() {
  form.put(`${ROUTES.SYSTEM_SETTINGS}/crm-assignment`, { preserveScroll: true })
}
</script>

<template>
  <Head title="التوزيع التلقائي" />
  <div dir="rtl">
    <VBtn
      variant="text"
      prepend-icon="tabler-arrow-right"
      class="mb-2"
      @click="router.visit(`${ROUTES.SYSTEM_SETTINGS}/modules/crm`)"
    >
      إعدادات CRM
    </VBtn>

    <VAlert
      v-if="flashSuccess"
      type="success"
      variant="tonal"
      class="mb-4"
    >
      {{ flashSuccess }}
    </VAlert>

    <VCard title="التوزيع التلقائي للعملاء">
      <VForm @submit.prevent="save">
        <VCardText class="d-flex flex-column gap-4">
          <VSwitch
            v-model="form.enabled"
            label="تفعيل التوزيع التلقائي"
            hide-details="auto"
            :disabled="!canEdit"
            :error-messages="form.errors.enabled"
          />
          <p class="text-medium-emphasis mb-0">
            العميل الجديد بدون مسؤول يُسند بالدور. إذا لم تختر فرقًا أو مستخدمين يشمل التوزيع كل الموظفين النشطين.
          </p>
          <AppSelect
            v-model="form.team_ids"
            :items="teamItems"
            item-title="name"
            item-value="id"
            label="الفرق"
            multiple
            chips
            :disabled="!canEdit"
            :error-messages="form.errors.team_ids"
          />
          <AppSelect
            v-model="form.user_ids"
            :items="users"
            item-title="name"
            item-value="id"
            label="مستخدمون"
            multiple
            chips
            :disabled="!canEdit"
            :error-messages="form.errors.user_ids"
          />
        </VCardText>
        <VCardActions
          v-if="canEdit"
          class="px-4 pb-4"
        >
          <VBtn
            type="submit"
            color="primary"
            variant="flat"
            :loading="form.processing"
          >
            حفظ
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </div>
</template>
