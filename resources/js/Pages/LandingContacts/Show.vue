<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  contact: {
    id: number
    name: string
    email: string | null
    phone: string | null
    message: string
    created_at: string
  }
}>()

definePage({
  meta: { layout: 'default' },
})

const { showConfirmDelete } = useDialog()

async function deleteContact() {
  const confirmed = await showConfirmDelete(
    `هل أنت متأكد من حذف رسالة "${props.contact.name}"؟ لا يمكن التراجع عن هذا الإجراء.`,
  )
  if (!confirmed)
    return
  router.delete(`/landing/contacts/${props.contact.id}`, {
    preserveScroll: false,
    onSuccess: () => router.visit('/landing/contacts'),
  })
}
</script>

<template>
  <Head :title="`رسالة — ${contact.name}`" />
  <div dir="rtl">
    <VCard variant="flat">
      <VCardText>
        <div class="d-flex align-center justify-space-between flex-wrap gap-4 mb-6">
          <h1 class="text-h4 font-weight-bold">
            تفاصيل الرسالة
          </h1>
          <div class="d-flex gap-2">
            <VBtn
              variant="tonal"
              color="primary"
              :href="`/landing/contacts/${contact.id}/edit`"
              :component="Link"
            >
              <VIcon icon="tabler-edit" start />
              تعديل
            </VBtn>
            <VBtn
              variant="tonal"
              color="error"
              @click="deleteContact"
            >
              <VIcon icon="tabler-trash" start />
              حذف
            </VBtn>
          </div>
        </div>
        <VTable density="comfortable">
          <tbody>
            <tr>
              <th class="text-medium-emphasis">
                الاسم
              </th><td>{{ contact.name }}</td>
            </tr>
            <tr>
              <th class="text-medium-emphasis">
                البريد
              </th><td><a v-if="contact.email" :href="`mailto:${contact.email}`" class="text-primary">{{ contact.email }}</a><span v-else class="text-medium-emphasis">—</span></td>
            </tr>
            <tr>
              <th class="text-medium-emphasis">
                الهاتف
              </th><td>{{ contact.phone || '—' }}</td>
            </tr>
            <tr>
              <th class="text-medium-emphasis">
                التاريخ
              </th><td>{{ new Date(contact.created_at).toLocaleString('ar-EG') }}</td>
            </tr>
            <tr>
              <th class="text-medium-emphasis align-top">
                الرسالة
              </th><td class="text-body-2">
                {{ contact.message }}
              </td>
            </tr>
          </tbody>
        </VTable>
        <div class="mt-4">
          <VBtn variant="text" color="secondary" href="/landing/contacts" :component="Link">
            <VIcon icon="tabler-arrow-right" start />
            العودة للقائمة
          </VBtn>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>
