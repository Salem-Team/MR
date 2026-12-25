<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AppCrudActions from '@/components/AppCrudActions.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  contacts: PaginatedContacts
}>()

definePage({
  meta: {
    layout: 'default',
  },
})

interface ContactItem {
  id: number
  name: string
  email: string | null
  phone: string | null
  message: string
  created_at: string
}

interface PaginatedContacts {
  data: ContactItem[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  links?: Array<{ url: string | null; label: string; active: boolean }>
}

const list = computed(() => props.contacts?.data ?? [])
const currentPage = computed(() => props.contacts?.current_page ?? 1)
const lastPage = computed(() => props.contacts?.last_page ?? 1)

function visitPage(url: string | null) {
  if (url)
    router.visit(url, { preserveState: true })
}

function toDialLink(phone: string | null): string | null {
  if (!phone)
    return null
  const normalized = phone.replace(/[^\d+]/g, '')
  return normalized ? `tel:${normalized}` : null
}
</script>

<template>
  <Head title="رسائل الموقع — تواصل معنا" />
  <div dir="rtl" class="site-admin-fill">
    <VCard variant="flat" class="mb-6 landing-contacts-hero" elevation="0">
      <VCardText class="d-flex align-center justify-space-between flex-wrap gap-4">
        <div class="d-flex align-center gap-3">
          <VIcon icon="tabler-mail" size="28" color="primary" />
          <div>
            <h1 class="text-h4 font-weight-bold mb-1">
              رسائل الموقع
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              رسائل تواصل معنا من صفحة اللاندينج
            </p>
          </div>
        </div>
        <Link href="/" class="v-btn v-btn--variant-tonal v-btn--size-default v-btn--rounded-pill">
          <VIcon icon="tabler-external-link" start /> عرض الموقع
        </Link>
      </VCardText>
    </VCard>

    <VCard variant="flat" class="landing-contacts-data" elevation="0">
      <VTable class="landing-contacts-table" hover>
        <thead>
          <tr>
            <th>الاسم</th>
            <th>البريد</th>
            <th>الهاتف</th>
            <th>الرسالة</th>
            <th>التاريخ</th>
            <th>الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="list.length === 0">
            <td colspan="6" class="pa-0">
              <DsEmptyState
                compact
                title="لا توجد رسائل"
                description="رسائل «تواصل معنا» من صفحة الهبوط ستظهر هنا عند وصولها."
                icon="tabler-mail"
              />
            </td>
          </tr>
          <tr v-for="c in list" :key="c.id">
            <td>{{ c.name }}</td>
            <td>
              <a v-if="c.email" :href="`mailto:${c.email}`" class="text-primary">{{ c.email }}</a>
              <span v-else class="text-medium-emphasis">—</span>
            </td>
            <td>{{ c.phone || '—' }}</td>
            <td class="text-body-2 landing-contact-message-cell">
              {{ c.message }}
            </td>
            <td class="text-medium-emphasis">
              {{ new Date(c.created_at).toLocaleDateString('ar-EG') }}
            </td>
            <td>
              <div class="d-flex align-center flex-wrap gap-2">
                <VBtn
                  v-if="toDialLink(c.phone)"
                  :href="toDialLink(c.phone)!"
                  icon
                  size="small"
                  color="success"
                  variant="tonal"
                  class="landing-call-btn"
                  title="اتصال هاتفي مباشر"
                >
                  <VIcon icon="tabler-phone-call" />
                </VBtn>
                <AppCrudActions
                  :show-url="`/landing/contacts/${c.id}`"
                  :edit-url="`/landing/contacts/${c.id}/edit`"
                  :delete-url="`/landing/contacts/${c.id}`"
                  permission-edit="landing.contacts.edit"
                  permission-delete="landing.contacts.delete"
                  delete-confirm-message="هل أنت متأكد من حذف هذه الرسالة؟ لا يمكن التراجع عن هذا الإجراء."
                  size="small"
                />
              </div>
            </td>
          </tr>
        </tbody>
      </VTable>
      <VDivider />
      <VCardActions v-if="lastPage > 1" class="justify-center pa-4">
        <CrmPagination
          :model-value="currentPage"
          :length="lastPage"
          @update:model-value="(v: number) => visitPage(`/landing/contacts?page=${v}`)"
        />
      </VCardActions>
    </VCard>
  </div>
</template>

<style lang="scss" scoped>
.site-admin-fill {
  width: 100%;
  max-width: none;
  min-height: calc(100vh - 84px);
  margin: 0;
  padding: 4px 20px 28px;
  box-sizing: border-box;

  @media (max-width: 1100px) {
    padding: 4px 14px 22px;
  }

  @media (max-width: 680px) {
    padding: 2px 8px 18px;
  }
}

.landing-contacts-hero {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  box-shadow: 0 4px 22px rgba(15, 23, 42, 0.05);
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08), rgba(var(--v-theme-info), 0.05));
}

.landing-contacts-data {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}

.landing-contacts-table {
  th {
    font-weight: 700;
    font-size: 0.8rem;
    white-space: nowrap;
    background: rgba(248, 250, 252, 0.95) !important;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08) !important;
    padding-top: 14px !important;
    padding-bottom: 14px !important;
    color: rgba(var(--v-theme-on-surface), 0.58);
  }
  td {
    vertical-align: top;
    padding-top: 12px !important;
    padding-bottom: 12px !important;
  }
}
.landing-contact-message-cell {
  max-width: min(280px, 100%);
  overflow-wrap: break-word;
}
.landing-call-btn {
  min-width: 34px;
  min-height: 34px;
}
</style>
